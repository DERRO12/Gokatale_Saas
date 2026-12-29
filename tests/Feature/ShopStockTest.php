<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureRestaurantUser;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Services\MenuWriter;
use App\Services\Paperwork;
use App\Services\RestaurantProvisioner;
use App\Services\Stock;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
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
        $this->post("/documents/$plural", ['doc_date' => today()->toDateString(), 'customer_name' => 'Kampala Traders', 'item' => $items] + $more)->assertSessionHasNoErrors()->assertRedirect();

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
}
