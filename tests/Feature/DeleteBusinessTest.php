<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Services\BusinessEraser;
use App\Services\RestaurantProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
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
        Storage::fake('local');
        $this->admin = User::forceCreate(['full_name' => 'Boss', 'email_address' => 'boss-delete@example.test', 'password' => gk_password_hash('RightPass1'), 'role' => 'Admin',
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

    /** Every record as it is, to compare before and after. */
    private function snapshot(Company $c): array
    {
        return collect(app(BusinessEraser::class)->scopes($c->id))->map(fn ($s) => $s()->get()->map(fn ($r) => json_encode($r))->sort()->values()->all())
            ->except(['gk_activity', 'gk_impersonations', 'gk_messages', 'gk_password_resets', 'gk_support_messages', 'gk_support_tickets', 'tbl_user_sessions'])->all();
    }

    private function ask(Company $c, string $what, array $with = [])
    {
        return $this->actingAs($this->admin)->post("/superadmin/businesses/{$c->id}/data/$what", $with + ['code' => $c->slug, 'password' => 'RightPass1']);
    }

    private function backupFile(Company $c): UploadedFile
    {
        $body = $this->ask($c, 'download')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Walk-in', $body, 'the file must not be readable');

        return UploadedFile::fake()->createWithContent('b.gkbackup', $body);
    }

    public function test_reset_sales_keeps_the_rest(): void
    {
        $c = $this->business('Reset Shop');
        $other = $this->business('Next Door');
        $this->fill($c);
        $this->fill($other);
        $id = $c->id;
        $outlet = DB::table('tbl_outlets')->where('company_id', $id)->value('id');
        DB::table('tbl_sales')->insert(['company_id' => $id, 'outlet_id' => $outlet, 'sale_no' => 'S1', 'total_payable' => 9000, 'due_amount' => 9000, 'del_status' => 'Live']);
        $quote = DB::table('gk_docs')->insertGetId(['company_id' => $id, 'outlet_id' => $outlet, 'kind' => 'quote', 'number' => 'Q1', 'status' => 'converted']);
        $invoice = DB::table('gk_docs')->insertGetId(['company_id' => $id, 'outlet_id' => $outlet, 'kind' => 'invoice', 'number' => 'I1', 'from_doc_id' => $quote]);
        DB::table('gk_doc_items')->insert([['doc_id' => $quote, 'name' => 'Radio'], ['doc_id' => $invoice, 'name' => 'Radio']]);
        $made = DB::table('tbl_sale_consumptions_of_menus')->insertGetId(['outlet_id' => $outlet, 'production_id' => 5, 'del_status' => 'Live']);
        $here = DB::table('gk_bookings')->insertGetId(['company_id' => $id, 'outlet_id' => $outlet, 'ref' => 'B1', 'status' => 'in']);
        $left = DB::table('gk_bookings')->insertGetId(['company_id' => $id, 'outlet_id' => $outlet, 'ref' => 'B2', 'status' => 'out']);
        $deposit = DB::table('tbl_customer_due_receives')->insertGetId(['company_id' => $id, 'outlet_id' => $outlet, 'gk_booking_id' => $here, 'amount' => 50]);
        $before = $this->held($c);
        $next = $this->snapshot($other);

        $this->ask($c, 'reset-sales', ['code' => 'nope'])->assertSessionHasErrors('code');
        $this->assertSame($before, $this->held($c));
        $this->ask($c, 'reset-sales')->assertSessionHas('ok');

        $after = $this->held($c);
        foreach (['tbl_sales', 'tbl_sales_details', 'tbl_sale_payments', 'tbl_kitchen_sales', 'tbl_register', 'gk_wa_orders'] as $t) $this->assertSame(0, $after[$t], $t);
        foreach (['tbl_food_menus', 'tbl_ingredients', 'tbl_purchase', 'tbl_purchase_ingredients', 'tbl_expenses', 'tbl_customers', 'tbl_users', 'tbl_suppliers', 'gk_rooms', 'gk_sync_receipts'] as $t) $this->assertSame($before[$t], $after[$t], $t);
        $this->assertNull(DB::table('gk_docs')->find($invoice));
        $this->assertSame('accepted', DB::table('gk_docs')->find($quote)->status);
        $this->assertSame(1, DB::table('gk_doc_items')->where('doc_id', $quote)->count());
        $this->assertNotNull(DB::table('tbl_sale_consumptions_of_menus')->find($made));
        $this->assertNotNull(DB::table('gk_bookings')->find($here));
        $this->assertNull(DB::table('gk_bookings')->find($left));
        $this->assertNotNull(DB::table('tbl_customer_due_receives')->find($deposit));
        $this->assertSame($next, $this->snapshot($other));

        // The copy saved before the reset takes it back.
        $copy = app(\App\Services\BusinessBackup::class)->copies($id)[0]['name'];
        $this->ask($c, 'import', ['copy' => $copy])->assertSessionHas('ok');
        $this->assertSame($before, $this->held($c));
        $this->ask($c, 'import', ['copy' => '../../.env'])->assertNotFound();
        $this->get("/superadmin/businesses/$id/data")->assertOk()->assertSee('Before the sales were reset')->assertSee('Before a backup was imported');
    }

    public function test_an_emptied_business_can_start_again(): void
    {
        $c = $this->business('Empty Shop');
        $this->fill($c);
        $before = $this->held($c);
        $plan = $c->fresh()->only(['plan_id', 'subscription_status', 'default_customer', 'slug']);
        $this->ask($c, 'empty')->assertSessionHas('ok');
        $after = $this->held($c);
        foreach (['tbl_sales', 'tbl_food_menus', 'tbl_ingredients', 'tbl_purchase', 'tbl_expenses', 'tbl_suppliers', 'tbl_tables', 'gk_docs', 'gk_rooms', 'gk_acc_entries'] as $t) $this->assertSame(0, $after[$t], $t);
        foreach (['tbl_users', 'tbl_outlets', 'tbl_roles', 'tbl_role_access', 'tbl_payment_methods', 'tbl_counters', 'tbl_units'] as $t) $this->assertSame($before[$t], $after[$t], $t);
        $this->assertSame([$plan['default_customer']], DB::table('tbl_customers')->where('company_id', $c->id)->pluck('id')->all());
        $this->assertSame($plan, $c->fresh()->only(array_keys($plan)));
        $menu = new \App\Services\MenuWriter($c->id, (int) DB::table('tbl_users')->where('company_id', $c->id)->value('id'));
        $menu->item($menu->category('Tea'), 'Black tea', 2000, 'food');
        $menu->flush();
        $this->assertSame((string) DB::table('tbl_food_menus')->where('company_id', $c->id)->value('id'), DB::table('tbl_outlets')->where('company_id', $c->id)->value('food_menus'));
    }

    public function test_a_backup_puts_everything_back_also_after_erasing(): void
    {
        $c = $this->business('Backup Lodge');
        $other = $this->business('Other Lodge');
        $this->fill($c);
        $pic = 'gktest'.uniqid().'.png';
        file_put_contents(base_path("legacy/images/$pic"), 'picture');
        DB::table('tbl_food_menus')->where('company_id', $c->id)->limit(1)->update(['photo' => $pic, 'name' => "Café \"Ñandú\" 😀 ' x", 'sale_price' => 1234.56]);
        Storage::disk('public')->put("shop/{$c->id}/logo.png", 'logo');
        $c->refresh();
        $was = $this->snapshot($c);
        $row = $c->getAttributes();
        try {
            $file = $this->backupFile($c);

            // Changed since: an item gone, a new sale, a new plan end date.
            DB::table('tbl_food_menus')->where('company_id', $c->id)->limit(1)->delete();
            DB::table('tbl_sales')->insert(['company_id' => $c->id, 'outlet_id' => 1, 'sale_no' => 'NEW', 'del_status' => 'Live']);
            DB::table('tbl_companies')->where('id', $c->id)->update(['subscription_ends_at' => '2030-01-01', 'phone' => '1']);
            $this->ask($other, 'import', ['file' => $file])->assertSessionHas('error');
            $this->ask($c, 'import', ['file' => $file])->assertSessionHas('ok');
            $this->assertSame($was, $this->snapshot($c));
            $this->assertSame('2030-01-01', $c->fresh()->getRawOriginal('subscription_ends_at'));
            $this->assertSame($row['phone'], $c->fresh()->phone);

            $this->remove($c);
            $this->ask($c, 'import', ['file' => $file])->assertRedirect('/superadmin/businesses/deleted');
            app(BusinessEraser::class)->eraseSoon($c);
            app(BusinessEraser::class)->eraseDue();
            $this->assertNull(Company::find($c->id));
            $this->assertFileDoesNotExist(base_path("legacy/images/$pic"));
            $this->assertSame([], Storage::disk('local')->allFiles(), 'copies are erased with the business');

            $send = fn ($f, $pw = 'RightPass1') => $this->actingAs($this->admin)->post('/superadmin/businesses/import', ['file' => $f, 'password' => $pw]);
            $send($file, 'bad')->assertSessionHasErrors('password');
            $new = User::forceCreate(['full_name' => 'New', 'email_address' => $row['owner_email'], 'company_id' => $other->id, 'del_status' => 'Live', 'active_status' => 'Active', 'role' => 'Admin', 'phone' => '']);
            $send($file)->assertSessionHas('error');
            $this->assertNull(Company::find($c->id), 'nothing is put back when the email is taken');
            $new->delete();
            $send($file)->assertSessionHas('ok');
            $this->assertSame($was, $this->snapshot($c));
            $this->assertEquals($row, Company::find($c->id)->getAttributes());
            $this->assertSame('picture', file_get_contents(base_path("legacy/images/$pic")));
            Storage::disk('public')->assertExists("shop/{$c->id}/logo.png");
            $this->assertSame(0, DB::table('gk_deleted_businesses')->where('company_id', $c->id)->count());
            $send($file)->assertSessionHas('error');   // it is live again: import it on its own page
        } finally {
            @unlink(base_path("legacy/images/$pic"));
        }
    }

    public function test_a_damaged_or_foreign_file_changes_nothing(): void
    {
        $c = $this->business('Careful Shop');
        $good = $this->ask($c, 'download')->streamedContent();
        $was = $this->snapshot($c);
        $bad = [substr($good, 0, -40), substr($good, 0, 500), 'hello', '', substr_replace($good, chr(ord($good[900]) ^ 1), 900, 1)];
        foreach ($bad as $i => $body) {
            $this->ask($c, 'import', ['file' => UploadedFile::fake()->createWithContent('b.gkbackup', $body)])->assertSessionHas('error');
            $this->assertSame($was, $this->snapshot($c), "file $i");
        }
        $this->ask($c, 'import')->assertSessionHas('error');
    }

    public function test_backups_are_for_the_super_admin_only(): void
    {
        $c = $this->business('Private Shop');
        $owner = User::where('company_id', $c->id)->first();
        foreach (['download', 'import', 'reset-sales', 'empty'] as $what) {
            $this->actingAs($owner)->post("/superadmin/businesses/{$c->id}/data/$what", ['code' => $c->slug, 'password' => 'secret123'])->assertRedirect('/superadmin/login');
        }
        $this->ask($c, 'download', ['password' => 'bad'])->assertSessionHasErrors('password');
        $this->ask(Company::find(1), 'download')->assertNotFound();
    }
}
