<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureRestaurantUser;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Services\Accounting\Books;
use App\Services\Dues;
use App\Services\Paperwork;
use App\Services\RestaurantProvisioner;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** What customers and suppliers owed or were owed before Gokatale. Changes are rolled back. */
class OpeningBalanceTest extends TestCase
{
    use DatabaseTransactions;

    private Company $shop;

    private int $outlet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureRestaurantUser::class);
        $this->shop = $this->signUp();
        $this->outlet = (int) DB::table('tbl_outlets')->where('company_id', $this->shop->id)->value('id');
        $this->as();
    }

    private function signUp(): Company
    {
        $plan = Plan::live()->get()->first(fn ($p) => ! $p->isFree());

        return app(RestaurantProvisioner::class)->create(['business_name' => 'Test shop', 'owner_name' => 'Owner', 'email' => 'ob'.uniqid().'@example.test',
            'phone' => '0772123456', 'password' => 'password1', 'plan_id' => $plan->id, 'business_type' => 'retail'])['company']->fresh();
    }

    private function as(?array $rights = null, ?Company $company = null): void
    {
        $company ??= $this->shop;
        $user = User::where('company_id', $company->id)->first();
        if ($rights !== null) {
            $user->role = 'User';
        }
        auth()->setUser($user);
        $this->app->instance(Tenant::class, new Tenant($company, $user, (int) DB::table('tbl_outlets')->where('company_id', $company->id)->value('id'), $rights ?? []));
    }

    private function add(string $list, array $data): int
    {
        return (int) $this->postJson('/manage/'.$list, $data)->assertOk()->json('rows.0.id');
    }

    private function invoice(int $customer, float $total): int
    {
        return (int) DB::table('gk_docs')->insertGetId(['company_id' => $this->shop->id, 'outlet_id' => $this->outlet, 'kind' => 'invoice', 'number' => 'T1', 'customer_id' => $customer,
            'doc_date' => now()->toDateString(), 'total' => $total, 'status' => 'sent', 'del_status' => 'Live']);
    }

    private function receive(int $customer, float $amount): void
    {
        DB::table('tbl_customer_due_receives')->insert(['customer_id' => $customer, 'amount' => $amount, 'outlet_id' => $this->outlet, 'company_id' => $this->shop->id, 'date' => now(), 'only_date' => now()->toDateString(), 'del_status' => 'Live']);
    }

    public function test_a_customer_starts_with_what_they_already_owed(): void
    {
        $r = $this->postJson('/manage/customers', ['name' => 'Akello', 'phone' => '0700111222', 'opening' => '80000'])->assertOk();
        $r->assertJsonPath('rows.0.owes', '80,000');
        $id = (int) $r->json('rows.0.id');
        $this->assertSame(80000.0, Paperwork::balance($id, $this->outlet));

        // The oldest debt is paid first: 80,000 of the payment is for the opening balance and 10,000 for the invoice.
        $invoice = $this->invoice($id, 30000);
        $this->receive($id, 90000);
        $docs = DB::table('gk_docs')->where('id', $invoice)->get();
        Dues::settle($docs);
        $this->assertSame(10000.0, $docs[0]->paid);
        $this->assertSame(20000.0, $docs[0]->owed);
        $this->assertSame(20000.0, Paperwork::balance($id, $this->outlet));
        $this->assertSame(20000.0, Dues::balances('customer', [$this->outlet])[$id]);

        // A change is one row, kept in the activity log.
        $this->putJson("/manage/customers/$id", ['name' => 'Akello', 'opening' => '50000'])->assertOk()->assertJsonPath('row.owes', '-10,000');
        $this->assertSame(1, DB::table('gk_opening_balances')->where('person_id', $id)->count());
        $this->assertSame(2, DB::table('tbl_audit_logs')->where('event_title', 'Opening balance')->where('outlet_id', $this->outlet)->count());

        $this->deleteJson("/manage/customers/$id")->assertStatus(422);
        $this->putJson("/manage/customers/$id", ['name' => 'Akello', 'opening' => '-5'])->assertStatus(422);
        $this->putJson("/manage/customers/$id", ['name' => 'Akello', 'opening' => ''])->assertOk();
        $this->assertSame(0.0, Dues::opening('customer', $id, $this->outlet));
    }

    public function test_a_supplier_starts_with_what_the_shop_already_owed(): void
    {
        $id = $this->add('suppliers', ['name' => 'Kampala Traders', 'phone' => '0700333444', 'opening' => '200000']);
        $this->assertSame(200000.0, Dues::supplier($id, $this->outlet));
        DB::table('tbl_supplier_payments')->insert(['supplier_id' => $id, 'amount' => 50000, 'outlet_id' => $this->outlet, 'date' => now()->toDateString(), 'del_status' => 'Live']);
        $this->assertSame(150000.0, Dues::supplier($id, $this->outlet));
        $this->assertSame(150000.0, Dues::balances('supplier', [$this->outlet])[$id]);
        $this->get('/manage/suppliers')->assertOk()->assertSee('We owe now')->assertSee('150,000');
    }

    public function test_the_books_stay_balanced(): void
    {
        $this->add('customers', ['name' => 'Akello', 'opening' => '80000']);
        $this->add('suppliers', ['name' => 'Traders', 'opening' => '200000']);
        $books = new Books($this->shop, [$this->outlet]);
        $today = now()->toDateString();
        $lines = collect($books->entries($today, $today))->where('source', 'Opening balance');
        $this->assertCount(2, $lines);
        foreach ($lines as $e) {
            $this->assertSame(array_sum(array_column($e['lines'], 1)), array_sum(array_column($e['lines'], 2)));
        }
        $sum = [0, 0];
        foreach ($books->totals(null, $today) as $t) {
            $t = array_values((array) $t);
            $sum[0] += $t[0];
            $sum[1] += $t[1];
        }
        $this->assertEqualsWithDelta($sum[0], $sum[1], 0.01);
        $this->assertGreaterThanOrEqual(280000, $sum[0]);
    }

    public function test_a_cashier_cannot_see_or_set_it(): void
    {
        $this->as(['add-249', 'update-249', 'view-249']);
        $this->get('/manage/customers')->assertOk()->assertDontSee('data-col="opening"', false);
        $id = $this->add('customers', ['name' => 'Friend', 'opening' => '5000']);
        $this->putJson("/manage/customers/$id", ['name' => 'Friend', 'opening' => '1'])->assertOk();
        $this->assertSame(0, DB::table('gk_opening_balances')->where('person_id', $id)->count());
    }

    public function test_the_walk_in_customer_and_other_businesses_get_none(): void
    {
        $t = app(Tenant::class);
        Dues::setOpening($t, 'customer', (int) DB::table('tbl_customers')->where('company_id', $this->shop->id)->where('name', 'Walk-in Customer')->value('id'), 5000, $this->outlet);
        $other = $this->signUp();
        $theirs = (int) DB::table('tbl_customers')->insertGetId(['name' => 'Theirs', 'company_id' => $other->id, 'user_id' => 1, 'del_status' => 'Live']);
        Dues::setOpening($t, 'customer', $theirs, 5000, $this->outlet);
        $this->assertSame(0, DB::table('gk_opening_balances')->whereIn('company_id', [$this->shop->id, $other->id])->count());
    }
}
