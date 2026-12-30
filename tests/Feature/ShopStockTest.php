<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureRestaurantUser;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Models\PlatformSetting;
use App\Services\Assistant;
use App\Services\DashboardStats;
use App\Services\MenuWriter;
use App\Services\Paperwork;
use App\Services\RestaurantProvisioner;
use App\Services\Stock;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Shops: stock left, LPOs that bring goods in, invoices that take them out, and who may do it. Changes are rolled back. */
class ShopStockTest extends TestCase
{
    use DatabaseTransactions;

    private Company $shop;

    private User $owner;

    private int $outlet;

    private int $cash;

    /** @var array<string, int> item name => id */
    private array $item = [];

    private function signUp(string $kind): Company
    {
        $plan = Plan::live()->get()->first(fn ($p) => ! $p->isFree());

        return app(RestaurantProvisioner::class)->create(['business_name' => 'Test '.$kind, 'owner_name' => 'Owner', 'email' => $kind.uniqid().'@example.test',
            'phone' => '0772123456', 'password' => 'password1', 'plan_id' => $plan->id, 'business_type' => $kind])['company']->fresh();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureRestaurantUser::class);
        $this->shop = $this->signUp('retail');
        $this->owner = User::where('company_id', $this->shop->id)->first();
        $this->outlet = (int) DB::table('tbl_outlets')->where('company_id', $this->shop->id)->value('id');
        $this->cash = (int) DB::table('tbl_payment_methods')->where('company_id', $this->shop->id)->value('id');
        $w = new MenuWriter($this->shop->id, $this->owner->id);
        $cat = $w->category('Computers');
        $this->item = ['Mouse' => $w->product($cat, 'Mouse', 25000, 15000, '6001234567890'), 'Keyboard' => $w->product($cat, 'Keyboard', 40000, 28000, 'KB-1')];
        $w->flush($this->outlet);
        $w->openingStock($this->outlet, [$this->item['Mouse'] => 10]);
        $this->as();
    }

    /** @param  list<string>|null  $rights  null: the owner */
    private function as(?array $rights = null, ?Company $company = null): void
    {
        $company ??= $this->shop->fresh();
        $user = User::where('company_id', $company->id)->first();
        if ($rights !== null) {
            $user->role = 'User';
        }
        auth()->setUser($user);
        $this->app->instance(Tenant::class, new Tenant($company, $user, (int) DB::table('tbl_outlets')->where('company_id', $company->id)->value('id'), $rights ?? []));
    }

    private function left(string $name): float
    {
        return (float) (new Stock($this->shop->id, $this->outlet))->left()[$this->item[$name]]->stock_left;
    }

    private function line(string $name): int
    {
        return (int) DB::table('tbl_ingredients')->where('food_id', $this->item[$name])->value('id');
    }

    private function save(string $plural, array $items, array $more = []): int
    {
        $this->post("/documents/$plural", $more + ['doc_date' => today()->toDateString(), 'customer_name' => 'Kampala Traders', 'item' => $items])->assertSessionHasNoErrors()->assertRedirect();

        return (int) DB::table('gk_docs')->where('company_id', $this->shop->id)->max('id');
    }

    public function test_stock_left_is_shown_with_its_value(): void
    {
        $this->get('/stock/left')->assertOk()->assertJsonPath('sell_zero', true)->assertJsonPath('items.'.$this->item['Mouse'], [10, 5])->assertJsonPath('items.'.$this->item['Keyboard'], [0, 5]);
        $this->get('/stock')->assertOk()->assertSee('Mouse')->assertSee('6001234567890')->assertSee('250,000')->assertSee('150,000');
        $this->get('/stock?export=xlsx')->assertOk();
        $this->get('/manage/menu-items')->assertOk()->assertSee('In stock')->assertSee('Barcode');
    }

    public function test_an_lpo_puts_goods_into_stock_also_in_parts(): void
    {
        $this->get('/documents/lpos/new?items='.$this->line('Keyboard'))->assertOk()->assertSee('Scan a barcode');
        $id = $this->save('lpos', [['name' => 'Keyboard', 'menu' => $this->line('Keyboard'), 'qty' => 20, 'price' => 30000]]);
        $this->assertSame(0.0, $this->left('Keyboard'));
        $it = DB::table('gk_doc_items')->where('doc_id', $id)->value('id');
        $this->get("/documents/$id")->assertOk()->assertSee('Receive them into stock');
        $this->post("/documents/$id/receive", ['got' => [$it => ['qty' => 12, 'price' => 30000]], 'paid' => 100000, 'payment_method_id' => $this->cash])->assertSessionHasNoErrors();
        $this->assertSame(12.0, $this->left('Keyboard'));
        $this->assertDatabaseHas('gk_docs', ['id' => $id, 'status' => 'part received']);
        $this->assertDatabaseHas('tbl_purchase', ['gk_doc_id' => $id, 'grand_total' => 360000, 'due' => 260000]);
        $this->get("/documents/$id/edit")->assertForbidden();
        $this->post("/documents/$id/receive", ['got' => [$it => ['qty' => 8, 'price' => 31000]], 'payment_method_id' => $this->cash])->assertSessionHasNoErrors();
        $this->assertSame(20.0, $this->left('Keyboard'));
        $this->assertDatabaseHas('gk_docs', ['id' => $id, 'status' => 'received']);
        $this->post("/documents/$id/receive", ['got' => [$it => ['qty' => 8, 'price' => 31000]], 'payment_method_id' => $this->cash])->assertForbidden();
        $this->assertSame(20.0, $this->left('Keyboard'));
    }

    public function test_an_invoice_takes_goods_out_and_cancelling_puts_them_back(): void
    {
        $item = [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 4, 'price' => 25000]];
        $id = $this->save('invoices', $item, ['takes_stock' => 1]);
        $this->assertSame(6.0, $this->left('Mouse'));
        $item[0]['qty'] = 3;
        $this->post("/documents/$id", ['doc_date' => today()->toDateString(), 'customer_name' => 'Kampala Traders', 'item' => $item, 'takes_stock' => 1])->assertSessionHasNoErrors();
        $this->assertSame(7.0, $this->left('Mouse'));
        $this->post("/documents/$id/status", ['status' => 'cancelled']);
        $this->assertSame(10.0, $this->left('Mouse'));
        $this->save('invoices', $item);   // unticked: sold on the POS already
        $this->assertSame(10.0, $this->left('Mouse'));
        $q = $this->save('quotes', $item);
        $this->assertSame(10.0, $this->left('Mouse'));
        $this->post("/documents/$q/convert")->assertRedirect();
        $this->assertSame(7.0, $this->left('Mouse'));
    }

    public function test_invoices_count_as_sales(): void
    {
        $stats = new DashboardStats($this->shop->id, [$this->outlet]);
        $day = today()->toDateString();
        $this->assertSame(0.0, (float) $stats->totals($day, $day)->revenue);
        $item = [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 2, 'price' => 25000]];
        $id = $this->save('invoices', $item, ['takes_stock' => 1]);
        $this->save('quotes', $item);   // only an offer: not a sale
        $this->assertSame(50000.0, (float) $stats->totals($day, $day)->revenue);
        $this->assertSame(30000.0, $stats->costOfSales($day, $day));
        $this->assertSame('Mouse', collect($stats->topItems($day, $day))->first()->name);
        $this->assertCount(1, $stats->recent());
        $this->post("/documents/$id/status", ['status' => 'cancelled']);
        $this->assertSame(0.0, (float) $stats->totals($day, $day)->revenue);
        $this->assertCount(0, $stats->recent());
    }

    public function test_deleting_a_paid_invoice_puts_everything_back(): void
    {
        $item = [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 4, 'price' => 25000]];
        $quote = $this->save('quotes', $item);
        $this->post("/documents/$quote/convert")->assertRedirect();
        $id = (int) DB::table('gk_docs')->where('company_id', $this->shop->id)->where('kind', 'invoice')->max('id');
        $this->post("/documents/$id/pay", ['amount' => 30000, 'pay_date' => today()->toDateString(), 'payment_method_id' => $this->cash])->assertSessionHasNoErrors();
        $customer = (int) DB::table('gk_docs')->where('id', $id)->value('customer_id');
        $this->assertSame([6.0, 70000.0], [$this->left('Mouse'), Paperwork::balance($customer, $this->outlet)]);

        $this->as(['view-920', 'delete-920']);
        $this->post("/documents/$id/delete")->assertForbidden();   // money was paid on it: the owner decides
        $this->as();
        $this->get("/documents/$id")->assertOk()->assertSee('Delete invoice');
        $this->post("/documents/$id/delete")->assertRedirect();

        $day = today()->toDateString();
        $this->assertSame([10.0, 0.0], [$this->left('Mouse'), Paperwork::balance($customer, $this->outlet)]);
        $this->assertSame(0.0, (float) (new DashboardStats($this->shop->id, [$this->outlet]))->totals($day, $day)->revenue);
        $this->assertSame('accepted', DB::table('gk_docs')->where('id', $quote)->value('status'));
        $this->assertSame(0, DB::table('tbl_customer_due_receives')->where('gk_doc_id', $id)->where('del_status', 'Live')->count());
    }

    private function ai(string $question): array
    {
        return (new Assistant(app(Tenant::class)))->ask([], $question);
    }

    public function test_the_ai_knows_customers_suppliers_papers_and_goods(): void
    {
        PlatformSetting::write('ai_assistant', '1');
        PlatformSetting::writeSecret('ai_key_gemini', 'test-key');   // even with a free AI, these answers never leave Gokatale
        PlatformSetting::write('ai_engine', 'free');
        Http::preventStrayRequests();
        $inv = $this->save('invoices', [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 4, 'price' => 25000]], ['takes_stock' => 1, 'paid_now' => 40000, 'payment_method_id' => $this->cash]);
        $number = DB::table('gk_docs')->where('id', $inv)->value('number');
        $lpo = $this->save('lpos', [['name' => 'Keyboard', 'menu' => $this->line('Keyboard'), 'qty' => 5, 'price' => 28000]], ['customer_name' => 'Nile Networks']);
        $line = DB::table('gk_doc_items')->where('doc_id', $lpo)->value('id');
        $this->post("/documents/$lpo/receive", ['got' => [$line => ['qty' => 3, 'price' => 28000]], 'paid' => 4000, 'payment_method_id' => $this->cash, 'supplier_invoice' => 'NN/778'])->assertSessionHasNoErrors();

        foreach ([
            'balance of kampala traders' => ['owes you', '60,000', $number, 'Buys most: Mouse (4)'],
            'who owes us money?' => ['60,000', 'Kampala Traders'],
            'how much do we owe Nile Networks?' => ['80,000', 'NN/778', 'Keyboard (3)'],
            $number => ['Mouse: 4 x 25,000', 'Paid: '.$this->shop->currency.' 40,000', '60,000', "/documents/$inv"],
            'invoice NN/778' => ['Goods received', 'Nile Networks', 'Keyboard: 3 x 28,000'],
            'lpos waiting for goods' => ['LPO-0001', 'Nile Networks'],
            'how many mouse are left' => ['6 left in stock'],
            'balance of nobody known' => ['I found no'],
        ] as $question => $expected) {
            $r = $this->ai($question);
            $this->assertTrue($r['private'] ?? false, $question);
            foreach ($expected as $text) $this->assertStringContainsString($text, $r['reply'], $question);
        }

        $this->as(['pos_1-73']);
        $this->assertStringContainsString('6 left', $this->ai('mouse in stock')['reply']);
        foreach (['balance of kampala traders', 'who owes us money', $number, 'we owe nile networks'] as $question) {
            $reply = $this->ai($question)['reply'];
            $this->assertStringContainsString('Your role cannot see', $reply);
            $this->assertStringNotContainsString('0,000', $reply);
        }
        $this->as(null, $this->signUp('hardware'));
        $this->assertStringContainsString('I found no', $this->ai('balance of kampala traders')['reply']);
        $this->assertStringNotContainsString('Mouse', $this->ai($number)['reply']);
    }

    public function test_the_free_ai_is_not_sent_private_answers(): void
    {
        foreach (['ai_assistant' => '1', 'ai_engine' => 'free', 'ai_free_provider' => 'gemini', 'ai_key_groq' => '', 'ai_key_openrouter' => '', 'ai_key_custom' => ''] as $k => $v) PlatformSetting::write($k, $v);
        PlatformSetting::writeSecret('ai_key_gemini', 'test-key');
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Sell more.']]]]]])]);
        $r = (new Assistant(app(Tenant::class)))->ask([['role' => 'user', 'content' => 'balance of Secret Person', 'private' => true], ['role' => 'assistant', 'content' => 'Secret Person owes 5', 'private' => true]], 'Give me one tip to grow my business');
        $this->assertSame('Sell more.', $r['reply']);
        $sent = Http::recorded()[0][0]->body();
        $this->assertStringNotContainsString('Secret Person', $sent);
        $this->assertStringNotContainsString('find_document', $sent);
    }

    public function test_the_owner_decides_on_selling_at_zero_stock(): void
    {
        $sell = fn () => $this->post('/documents/invoices', ['doc_date' => today()->toDateString(), 'customer_name' => 'Kato', 'takes_stock' => 1,
            'item' => [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 12, 'price' => 25000]]]);
        $this->as(['view-129']);
        $this->post('/stock/rule', ['sell_zero' => 0])->assertForbidden();
        $this->as();
        $this->post('/stock/rule', ['sell_zero' => 0])->assertRedirect();
        $this->as();
        $this->get('/stock/left')->assertJsonPath('sell_zero', false);
        $sell()->assertSessionHasErrors('item');
        $this->assertSame(10.0, $this->left('Mouse'));
        $this->assertDatabaseMissing('gk_docs', ['company_id' => $this->shop->id]);
        $this->post('/stock/rule', ['sell_zero' => 1]);
        $this->as();
        $sell()->assertSessionHasNoErrors();
        $this->assertSame(-2.0, $this->left('Mouse'));
    }

    public function test_only_staff_given_the_right_do_lpos_and_invoices(): void
    {
        $lpo = $this->save('lpos', [['name' => 'Keyboard', 'menu' => $this->line('Keyboard'), 'qty' => 5, 'price' => 30000]]);
        $it = DB::table('gk_doc_items')->where('doc_id', $lpo)->value('id');
        $got = ['got' => [$it => ['qty' => 5, 'price' => 30000]], 'payment_method_id' => $this->cash];
        $this->as(['pos_1-73', 'view-123', 'view-106']);
        $this->get('/documents/lpos')->assertForbidden();
        $this->get('/documents/invoices')->assertForbidden();
        $this->get("/documents/$lpo")->assertForbidden();
        $this->as(['view-910']);
        $this->get("/documents/$lpo")->assertOk()->assertDontSee('Receive them into stock')->assertDontSee('Cancel LPO');
        $this->get('/documents/lpos/new')->assertForbidden();
        $this->post("/documents/$lpo/receive", $got)->assertForbidden();
        $this->get('/documents/invoices')->assertForbidden();
        $this->as(['view-910', 'receive-910']);
        $this->post("/documents/$lpo/receive", $got)->assertSessionHasNoErrors();
        $this->assertSame(5.0, $this->left('Keyboard'));
        $this->assertSame(10, DB::table('tbl_access')->whereIn('parent_id', [910, 920])->count());   // boxes on the role page
    }

    public function test_only_staff_with_the_right_give_discounts_on_invoices(): void
    {
        $try = fn ($price, $discount) => $this->post('/documents/invoices', ['doc_date' => today()->toDateString(), 'customer_name' => 'Kato', 'discount' => $discount,
            'item' => [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 1, 'price' => $price]]]);
        $this->as(['view-920', 'add-920']);
        $try(25000, 5000)->assertSessionHasErrors('discount');
        $try(20000, 0)->assertSessionHasErrors('discount');
        $try(25000, 0)->assertSessionHasNoErrors();
        $this->as(['view-920', 'add-920', 'pos_4-73']);
        $try(20000, 1000)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('gk_docs', ['company_id' => $this->shop->id, 'total' => 19000]);
    }

    public function test_other_businesses_stay_apart(): void
    {
        $id = $this->save('invoices', [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 1, 'price' => 25000]], ['takes_stock' => 1]);
        $other = $this->signUp('retail');
        $this->as(null, $other);
        $this->get("/documents/$id")->assertNotFound();
        $this->get('/stock')->assertOk()->assertDontSee('6001234567890');
        // Someone else's item on an invoice moves nobody's stock.
        $this->post('/documents/invoices', ['doc_date' => today()->toDateString(), 'customer_name' => 'X', 'takes_stock' => 1, 'item' => [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 3, 'price' => 1]]]);
        $this->assertSame(9.0, $this->left('Mouse'));
        $this->as(null, $this->signUp('restaurant'));
        $this->get('/stock/left')->assertOk()->assertExactJson(['sell_zero' => true, 'items' => []]);
        $this->get('/documents/invoices/new')->assertOk()->assertDontSee('Take these items out of stock');
    }

    public function test_barcodes_are_unique_in_the_items_list(): void
    {
        $row = ['name' => 'Mouse', 'code' => 'KB-1', 'sale_price' => 25000, 'category_id' => DB::table('tbl_food_menus')->where('id', $this->item['Mouse'])->value('category_id')];
        $this->putJson('/manage/menu-items/'.$this->item['Mouse'], $row)->assertStatus(422)->assertJsonFragment(['message' => '"Keyboard" already has this barcode.']);
        $row['code'] = '111222';
        $this->putJson('/manage/menu-items/'.$this->item['Mouse'], $row)->assertOk()->assertJsonPath('row.stock_left', '10');
        $this->assertDatabaseHas('tbl_food_menus', ['id' => $this->item['Mouse'], 'code' => '111222']);
    }

    public function test_credit_customers_get_receipts(): void
    {
        DB::statement("SET SESSION sql_mode = ''");   // the till writes only some columns, as here
        $c = DB::table('tbl_customers')->insertGetId(['name' => 'Sarah Nakato', 'phone' => '0772123456', 'company_id' => $this->shop->id, 'user_id' => $this->owner->id, 'del_status' => 'Live']);
        $sale = fn ($total, $paid, $at) => DB::table('tbl_sales')->insertGetId(['sale_no' => 'T'.uniqid(), 'customer_id' => (string) $c, 'company_id' => $this->shop->id, 'outlet_id' => $this->outlet, 'user_id' => $this->owner->id,
            'sale_date' => substr($at, 0, 10), 'date_time' => $at, 'sub_total' => $total, 'total_payable' => $total, 'paid_amount' => $paid, 'due_amount' => $total - $paid, 'order_status' => 3, 'del_status' => 'Live']);
        $pay = fn ($amount, $at) => DB::table('tbl_customer_due_receives')->insertGetId(['reference_no' => uniqid(), 'customer_id' => $c, 'amount' => $amount, 'date' => $at, 'only_date' => substr($at, 0, 10), 'payment_id' => $this->cash,
            'company_id' => $this->shop->id, 'outlet_id' => $this->outlet, 'user_id' => $this->owner->id, 'del_status' => 'Live']);
        $s1 = $sale(100000, 20000, '2026-12-01 10:00:00');
        $p1 = $pay(30000, '2026-12-05 10:00:00');
        $sale(50000, 0, '2026-12-10 10:00:00');
        $p2 = $pay(60000, '2026-12-12 10:00:00');
        $row = fn ($id) => DB::table('tbl_customer_due_receives')->find($id);
        $this->assertSame(50000.0, Paperwork::balance($c, $this->outlet, $row($p1)));
        $this->assertSame(40000.0, Paperwork::balance($c, $this->outlet, $row($p2)));
        $this->assertSame(40000.0, Paperwork::balance($c, $this->outlet));
        $this->get('/documents/receipts?credit=1')->assertOk()->assertSee('Sarah Nakato')->assertSee('80,000');
        $this->get('/documents/receipts/payments')->assertOk()->assertSee('Sarah Nakato')->assertSee('60,000');
        $this->assertStringStartsWith('%PDF', $this->get("/documents/receipts/payments/$p1/pdf")->assertOk()->getContent());
        $this->assertStringStartsWith('%PDF', $this->get("/documents/receipts/$s1/pdf")->assertOk()->getContent());
        $this->get(Paperwork::link('due', $p1))->assertOk();
        $this->get("/paper/due/$p1")->assertForbidden();
        $this->as(['view-123']);
        $this->get("/documents/receipts/payments/$p1/pdf")->assertForbidden();
        $this->as(null, $this->signUp('retail'));
        $this->get("/documents/receipts/payments/$p1/pdf")->assertNotFound();
    }

    public function test_the_owner_sees_the_business_code_on_the_dashboard(): void
    {
        $this->get('/overview')->assertOk()->assertSee('Business code for PIN login')->assertSee($this->shop->slug);
        $this->as(['view-1']);
        $this->get('/overview')->assertDontSee('Business code for PIN login');
    }

    private function pay(int $doc, float $amount): \Illuminate\Testing\TestResponse
    {
        return $this->post("/documents/$doc/pay", ['amount' => $amount, 'pay_date' => today()->toDateString(), 'payment_method_id' => $this->cash]);
    }

    /** A document as its page shows it. */
    private function money(int $id): object
    {
        $d = DB::table('gk_docs')->find($id);
        \App\Services\Dues::settle([$d]);

        return $d;
    }

    private function books(string $key): float
    {
        $b = new \App\Services\Accounting\Books($this->shop->fresh(), [$this->outlet]);
        [$dr, $cr] = ($b->totals(null, today()->toDateString())[$b->key($key)] ?? []) + [0, 0];

        return round($dr - $cr, 2);
    }

    public function test_an_lpo_is_followed_from_order_to_payment(): void
    {
        // The supplier is new: saving the LPO saves them. Discount and tax of the LPO are owed too.
        $id = $this->save('lpos', [['name' => 'Keyboard', 'menu' => $this->line('Keyboard'), 'qty' => 10, 'price' => 30000]], ['customer_name' => 'New Supplier', 'customer_phone' => '0772000111', 'tax_percent' => 10]);
        $supplier = (int) DB::table('tbl_suppliers')->where('company_id', $this->shop->id)->where('name', 'New Supplier')->value('id');
        $this->assertDatabaseHas('gk_docs', ['id' => $id, 'supplier_id' => $supplier]);
        $this->get("/documents/$id")->assertOk()->assertSee('Not in stock yet')->assertDontSee('Pay the supplier');
        $it = DB::table('gk_doc_items')->where('doc_id', $id)->value('id');
        $this->post("/documents/$id/receive", ['got' => [$it => ['qty' => 10, 'price' => 30000]], 'paid' => 30000, 'payment_method_id' => $this->cash])->assertSessionHasNoErrors();
        $this->assertEquals(300000, \App\Services\Dues::supplier($supplier, $this->outlet));
        $this->get("/documents/$id")->assertOk()->assertSee('Added to stock')->assertSee('Part paid')->assertSee('300,000 still owed');
        $this->pay($id, 300001)->assertSessionHasErrors('amount');
        $this->pay($id, 100000)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tbl_supplier_payments', ['supplier_id' => $supplier, 'gk_doc_id' => $id, 'amount' => 100000]);
        $this->assertEquals(200000, $this->money($id)->owed);
        // Paying on "Pay a supplier" clears it as well.
        DB::table('tbl_supplier_payments')->insert(['date' => today()->toDateString(), 'supplier_id' => $supplier, 'amount' => 200000, 'outlet_id' => $this->outlet, 'user_id' => $this->owner->id, 'payment_id' => $this->cash, 'del_status' => 'Live']);
        $this->assertEquals(0, $this->money($id)->owed);
        $this->assertEquals(0, \App\Services\Dues::supplier($supplier, $this->outlet));
        $this->get("/documents/$id")->assertOk()->assertSee('came from other payments to this supplier');
        $this->get('/documents/lpos')->assertOk()->assertSee('Received')->assertSee('Paid');
        $this->assertEquals(0.0, $this->books('ap'));
        // The owner can take a payment back; another role cannot.
        $pay = DB::table('tbl_supplier_payments')->where('gk_doc_id', $id)->value('id');
        $this->as(['view-910', 'receive-910']);
        $this->post("/documents/$id/payment/$pay/delete")->assertForbidden();
        $this->as();
        $this->post("/documents/$id/payment/$pay/delete");
        $this->assertEquals(100000, $this->money($id)->owed);
    }

    public function test_a_quotation_is_followed_to_the_invoice_stock_and_payment(): void
    {
        $q = $this->save('quotes', [['name' => 'Mouse', 'menu' => $this->item['Mouse'], 'qty' => 4, 'price' => 25000]], ['customer_name' => 'Clinic', 'customer_phone' => '0701000222']);
        $this->assertDatabaseMissing('tbl_customers', ['company_id' => $this->shop->id, 'name' => 'Clinic']);
        $this->get("/documents/$q")->assertOk()->assertSee('Not made yet');
        $this->post("/documents/$q/convert")->assertRedirect();
        $i = (int) DB::table('gk_docs')->where('from_doc_id', $q)->value('id');
        $c = (int) DB::table('tbl_customers')->where('company_id', $this->shop->id)->where('name', 'Clinic')->value('id');
        $this->assertSame(6.0, $this->left('Mouse'));
        foreach ([$q, $i] as $page) {   // both pages show the whole way
            $this->get("/documents/$page")->assertOk()->assertSee('Items taken out')->assertSee('On credit')->assertSee('100,000 owed');
        }
        $this->assertEquals(100000, Paperwork::balance($c, $this->outlet));
        $this->pay($i, 40000)->assertSessionHasNoErrors();
        $p = DB::table('tbl_customer_due_receives')->where('gk_doc_id', $i)->first();
        $this->assertEquals([$c, 40000], [$p->customer_id, $p->amount]);
        $this->get("/documents/receipts/payments/{$p->id}/pdf")->assertOk();
        $this->assertEquals(60000, Paperwork::balance($c, $this->outlet));
        $this->assertEquals(60000, $this->books('ar'));
        $this->get("/documents/$i/edit")->assertForbidden();
        $this->post("/documents/$i/status", ['status' => 'cancelled'])->assertForbidden();
        // The rest through "Take a customer payment", 5,000 too much: that is kept for the next invoice.
        DB::table('tbl_customer_due_receives')->insert(['reference_no' => 'X', 'customer_id' => $c, 'amount' => 65000, 'date' => now(), 'only_date' => today(), 'payment_id' => $this->cash, 'outlet_id' => $this->outlet, 'company_id' => $this->shop->id, 'del_status' => 'Live']);
        $this->get("/documents/$i")->assertOk()->assertSee('Paid')->assertDontSee('Record payment');
        $n = $this->save('invoices', [['name' => 'Repair', 'qty' => 1, 'price' => 20000]], ['customer_name' => 'Clinic', 'paid_now' => 10000, 'payment_method_id' => $this->cash]);
        $this->assertEquals([15000, 5000, 10000], [$this->money($n)->paid, $this->money($n)->owed, $this->money($n)->paid_here]);
        $this->assertSame(1, DB::table('tbl_customers')->where('company_id', $this->shop->id)->where('name', 'Clinic')->count());
        $this->get('/documents/invoices')->assertOk()->assertSee('Part paid');
        $this->get('/documents/invoices?export=xlsx')->assertOk();
    }

    public function test_credit_sales_and_invoices_share_payments_oldest_first(): void
    {
        $i = $this->save('invoices', [['name' => 'Repair', 'qty' => 1, 'price' => 50000]], ['customer_name' => 'Mixed']);
        $c = (int) DB::table('gk_docs')->where('id', $i)->value('customer_id');
        DB::statement("SET SESSION sql_mode = ''");   // the till writes only some columns, as here
        $old = now()->subDays(3)->toDateTimeString();
        DB::table('tbl_sales')->insert(['company_id' => $this->shop->id, 'outlet_id' => $this->outlet, 'customer_id' => $c, 'user_id' => $this->owner->id, 'sale_no' => uniqid(), 'sale_date' => substr($old, 0, 10), 'date_time' => $old,
            'sub_total' => 30000, 'total_payable' => 30000, 'paid_amount' => 0, 'due_amount' => 30000, 'order_status' => 3, 'del_status' => 'Live']);
        $this->assertEquals(80000, Paperwork::balance($c, $this->outlet));
        DB::table('tbl_customer_due_receives')->insert(['reference_no' => 'Y', 'customer_id' => $c, 'amount' => 45000, 'date' => now(), 'only_date' => today(), 'payment_id' => $this->cash, 'outlet_id' => $this->outlet, 'company_id' => $this->shop->id, 'del_status' => 'Live']);
        $this->assertEquals([15000, 35000], [$this->money($i)->paid, $this->money($i)->owed]);   // the older sale first
        $this->assertEquals(35000, Paperwork::balance($c, $this->outlet));
        $this->pay($i, 35001)->assertSessionHasErrors('amount');
    }

    public function test_a_shop_never_reaches_restaurant_and_hotel_pages(): void
    {
        require_once resource_path('gk/sidenav.php');
        foreach (['hotel/rooms', 'manage/tables', 'Kitchen/kitchens', 'setting/tableQrcodeGenerator', 'PreMadeFood/preMadeFoods', 'Table/tables'] as $path) {
            $this->assertTrue(gk_retail_hides($path), $path);
        }
        foreach (['overview', 'stock', 'manage', 'manage/menu-items', 'documents/invoices', 'setting/index', 'Sale/sales', 'Inventory/index', 'Report/productAnalysisReport', 'Purchase/purchases', 'Outlet/outlets'] as $path) {
            $this->assertFalse(gk_retail_hides($path), $path);
        }
        $labels = [];
        foreach (gk_sidenav_groups(['retail' => true]) as $group => $items) {
            foreach ($items as $it) {
                $labels = array_merge($labels, [$group, $it[0]], array_column($it[5], 0));
            }
        }
        $this->assertDoesNotMatchRegularExpression('/kitchen|tables|waiter|hotel|rooms|modifier|recipe|restaurant|food/i', implode("\n", $labels));
    }

    public function test_help_and_support_opens(): void
    {
        $this->as();
        $this->get('/support')->assertOk()->assertSee('Help');
    }

    public function test_a_new_business_has_expense_types_and_shop_words_on_its_papers(): void
    {
        $this->assertSame(RestaurantProvisioner::EXPENSE_TYPES, DB::table('tbl_expense_items')->where('company_id', $this->shop->id)->where('del_status', 'Live')->orderBy('id')->pluck('name')->all());
        $footer = new \ReflectionMethod(Paperwork::class, 'footer');
        $this->shop->invoice_footer = 'Thank you for dining with us!';
        $this->assertSame('Thank you for shopping with us!', $footer->invoke(null, $this->shop, 'x'));
        $this->shop->gk_business_type = 'restaurant';
        $this->assertSame('Thank you for dining with us!', $footer->invoke(null, $this->shop, 'x'));
        $this->shop->invoice_footer = '';
        $this->assertSame('x', $footer->invoke(null, $this->shop, 'x'));
    }

    /** The Business settings page once offered customer 1 to every business and had no "0 decimals": one Submit stopped the till. */
    public function test_the_settings_page_only_offers_the_business_its_own_customer(): void
    {
        $page = file_get_contents(base_path('legacy/application/views/authentication/setting.php'));
        $this->assertStringNotContainsString('value="1">Walk-in Customer', $page);
        $this->assertStringContainsString('value="0">0 (no decimals)', $page);
        $this->assertStringContainsString('callback_validate_own_customer', file_get_contents(base_path('legacy/application/controllers/Setting.php')));
        $this->assertSame($this->shop->id, (int) DB::table('tbl_customers')->where('id', $this->shop->default_customer)->value('company_id'));
    }
}
