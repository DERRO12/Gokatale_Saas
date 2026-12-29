<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Services\BusinessEraser;
use App\Services\RestaurantProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Super admin > Businesses: delete, restore and erase one business without touching another. Changes are rolled back. */
class DeleteBusinessTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = User::forceCreate(['full_name' => 'Boss', 'email_address' => 'boss-delete@example.test', 'password' => md5('RightPass1'), 'role' => 'Admin',
            'company_id' => 1, 'outlet_id' => 1, 'outlets' => '1', 'will_login' => 'Yes', 'active_status' => 'Active', 'del_status' => 'Live', 'is_super_admin' => 1, 'phone' => '']);
    }

    private function business(string $name): Company
    {
        return app(RestaurantProvisioner::class)->create(['business_name' => $name, 'owner_name' => 'Owner', 'email' => uniqid('own').'@example.test', 'phone' => '0772000000',
            'password' => 'secret123', 'plan_id' => Plan::live()->orderByDesc('monthly_cost')->value('id'), 'business_type' => 'hotel'])['company'];
    }

    /** Puts a row in every table that can hold a business's data, so a table the eraser misses is noticed. */
    private function fill(Company $c): void
    {
        DB::statement("SET SESSION sql_mode=''");
        $outlet = DB::table('tbl_outlets')->where('company_id', $c->id)->value('id');
        $user = DB::table('tbl_users')->where('company_id', $c->id)->value('id');
        $parents = ['entry_id' => 'gk_acc_entries', 'booking_id' => 'gk_bookings', 'doc_id' => 'gk_docs', 'customer_id' => 'tbl_customers', 'role_id' => 'tbl_roles'];
        $tables = collect(DB::select('SELECT table_name t, column_name c FROM information_schema.columns WHERE table_schema = DATABASE()'))->groupBy('t')->map(fn ($r) => $r->pluck('c')->all());
        $child = ['gk_acc_lines', 'gk_booking_extras', 'gk_booking_rooms', 'gk_doc_items', 'tbl_customer_address', 'tbl_role_access'];
        foreach ($tables->sortBy(fn ($x, $t) => in_array($t, $child, true) ? 1 : 0) as $t => $cols) {
            if (in_array($t, array_merge(BusinessEraser::PLATFORM, ['tbl_companies', 'tbl_outlets', 'tbl_users', 'gk_deleted_businesses']), true)) {
                continue;
            }
            $row = array_intersect_key(['company_id' => $c->id, 'outlet_id' => $outlet, 'user_id' => $user, 'from_outlet_id' => $outlet, 'to_outlet_id' => $outlet], array_flip($cols));
            foreach ($parents as $col => $p) {
                if (in_array($t, $child, true) && in_array($col, $cols, true)) {
                    $row[$col] = DB::table($p)->where('company_id', $c->id)->max('id');
                }
            }
            $unique = ['client_uid', 'token_hash', 'sale_no', 'number', 'ref', 'step', 'code', 'system_key'];
            foreach (array_intersect($unique, $cols) as $u) {
                $row[$u] = substr(md5($t.$c->id.$u), 0, 12);
            }
            $this->assertNotEmpty($row, $t);
            DB::table($t)->insertOrIgnore($row);
        }
    }

    /** Rows per table that belong to the business. */
    private function held(Company $c): array
    {
        return collect(app(BusinessEraser::class)->scopes($c->id))->map(fn ($s) => $s()->count())->all();
    }

    private function remove(Company $c, array $with = [])
    {
        return $this->actingAs($this->admin)->delete("/superadmin/businesses/{$c->id}", $with + ['code' => $c->slug, 'password' => 'RightPass1', 'reason' => 'Test account']);
    }

    public function test_every_table_is_known_to_the_eraser(): void
    {
        $this->assertSame([], app(BusinessEraser::class)->unknownTables(), 'Add these tables to BusinessEraser::CHILDREN or ::PLATFORM.');
    }

    public function test_a_wrong_code_or_password_changes_nothing(): void
    {
        $c = $this->business('Wrong Code Cafe');
        $this->remove($c, ['code' => 'other'])->assertSessionHasErrors('code');
        $this->remove($c, ['password' => 'nope'])->assertSessionHasErrors('password');
        $this->assertSame('Live', $c->fresh()->del_status);
        $this->assertSame(0, DB::table('gk_deleted_businesses')->where('company_id', $c->id)->count());
        $this->actingAs($this->admin)->delete('/superadmin/businesses/1', ['code' => Company::find(1)->slug, 'password' => 'RightPass1'])->assertNotFound();
        $this->assertSame('Live', Company::find(1)->del_status);
    }

    public function test_only_the_super_admin_can_delete(): void
    {
        $c = $this->business('Guarded Cafe');
        $owner = User::where('company_id', $c->id)->first();
        $this->actingAs($owner)->delete("/superadmin/businesses/{$c->id}", ['code' => $c->slug, 'password' => 'secret123'])->assertRedirect('/superadmin/login');
        $this->assertSame('Live', $c->fresh()->del_status);
    }

    public function test_a_deleted_business_can_be_restored_as_it_was(): void
    {
        $c = $this->business('Come Back Cafe');
        $this->fill($c);
        $before = $this->held($c);
        $this->actingAs($this->admin)->get("/superadmin/businesses/{$c->id}/delete")->assertOk()->assertSee($c->slug);
        $this->remove($c)->assertRedirect('/superadmin/businesses/deleted');
        $this->assertFalse(app(\App\Services\SubscriptionService::class)->state($c->fresh())['can_use']);
        $this->get('/superadmin/businesses/deleted')->assertOk()->assertSee('Come Back Cafe')->assertSee('in 30 days');
        $this->get('/superadmin/businesses')->assertOk()->assertDontSee('Come Back Cafe');
        $this->get("/superadmin/businesses/{$c->id}")->assertRedirect('/superadmin/businesses/deleted');
        $this->post("/superadmin/businesses/{$c->id}/reactivate")->assertRedirect('/superadmin/businesses/deleted');
        $this->post("/superadmin/businesses/{$c->id}/impersonate")->assertRedirect('/superadmin/businesses/deleted');
        app(\App\Services\SubscriptionService::class)->syncLegacyAccess($c->fresh());   // someone still logged in opens a page
        $this->assertSame([], app(BusinessEraser::class)->eraseDue(), 'nothing is erased before the waiting time is over');

        $this->post("/superadmin/businesses/{$c->id}/restore")->assertRedirect("/superadmin/businesses/{$c->id}");
        $this->assertSame($before, $this->held($c));
        $this->assertTrue(app(\App\Services\SubscriptionService::class)->state($c->fresh())['can_use']);
    }

    public function test_a_deactivated_business_comes_back_deactivated(): void
    {
        $c = $this->business('Paused Cafe');
        app(\App\Services\SubscriptionService::class)->suspend($c, 'Unpaid');
        $this->remove($c);
        $this->post("/superadmin/businesses/{$c->id}/restore");
        $this->assertSame('suspended', app(\App\Services\SubscriptionService::class)->state($c->fresh())['status']);
    }

    public function test_erasing_removes_everything_of_that_business_only(): void
    {
        $gone = $this->business('Gone Lodge');
        $stays = $this->business('Stays Lodge');
        $this->fill($gone);
        $this->fill($stays);
        DB::table('tbl_companies')->where('id', $stays->id)->update(['gk_referred_by' => $gone->id]);
        DB::table('tbl_payment_histories')->where('company_id', $gone->id)->update(['amount' => 50000, 'del_status' => 'Live', 'payment_type' => 'subscription', 'created_at' => now()]);
        // Pictures: one of its own, one that the other business shows as well.
        $own = 'gktest'.uniqid().'.png';
        $shared = 'gktest'.uniqid().'.png';
        foreach ([$own, $shared] as $f) file_put_contents(base_path("legacy/images/$f"), 'x');
        $menus = DB::table('tbl_food_menus')->where('company_id', $gone->id)->limit(2)->pluck('id');
        DB::table('tbl_food_menus')->where('id', $menus[0])->update(['photo' => $own]);
        DB::table('tbl_food_menus')->where('id', $menus[1])->update(['photo' => $shared]);
        DB::table('tbl_food_menus')->where('company_id', $stays->id)->limit(1)->update(['photo' => $shared]);
        Storage::disk('public')->put("shop/{$gone->id}/a.png", 'x');
        Storage::disk('public')->put("shop/{$stays->id}/a.png", 'x');

        $held = $this->held($gone);
        $this->assertSame([], array_keys(array_filter($held, fn ($n) => $n === 0)), 'the test should fill every table');
        $before = $this->held($stays);
        $platform = DB::table('tbl_users')->where('company_id', 1)->count();

        try {
            $this->remove($gone);
            $this->post("/superadmin/businesses/{$gone->id}/erase", ['code' => $gone->slug, 'password' => 'bad'])->assertSessionHasErrors('password');
            $this->assertSame([], app(BusinessEraser::class)->eraseDue());
            $this->post("/superadmin/businesses/{$gone->id}/erase", ['code' => $gone->slug, 'password' => 'RightPass1'])->assertRedirect('/superadmin/businesses/deleted');
            $scopes = app(BusinessEraser::class)->scopes($gone->id);
            $this->artisan('gk:erase-businesses')->assertSuccessful();

            foreach ($scopes as $table => $scope) $this->assertSame(0, $scope()->count(), $table);
            $this->assertNull(Company::find($gone->id));
            $this->assertSame($before, $this->held($stays));
            $this->assertSame($platform, DB::table('tbl_users')->where('company_id', 1)->count());
            $this->assertNull($stays->fresh()->gk_referred_by);
            $this->assertFileDoesNotExist(base_path("legacy/images/$own"));
            $this->assertFileExists(base_path("legacy/images/$shared"));
            Storage::disk('public')->assertMissing("shop/{$gone->id}/a.png");
            Storage::disk('public')->assertExists("shop/{$stays->id}/a.png");
        } finally {
            foreach ([$own, $shared] as $f) @unlink(base_path("legacy/images/$f"));
        }

        $d = DB::table('gk_deleted_businesses')->where('company_id', $gone->id)->first();
        $this->assertNotNull($d->erased_at);
        $this->assertSame(array_sum($held) + 1, (int) $d->rows_erased);
        $this->get('/superadmin/payments')->assertOk()->assertSee('Gone Lodge')->assertSee('50,000');
        $this->get('/superadmin/businesses/deleted')->assertOk()->assertSee('Gone Lodge');
        $this->post("/superadmin/businesses/{$gone->id}/restore")->assertNotFound();
        foreach (['', '/tickets', '/logs', '/leads', '/messages'] as $page) $this->get('/superadmin'.$page)->assertOk();
    }
}
