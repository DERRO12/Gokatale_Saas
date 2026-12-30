<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sign-in rules shared by the website, the POS and the apps (resources/gk/security.php). Changes are rolled back. */
class SecurityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_stored_form_of_a_password_works(): void
    {
        foreach ([md5('Pass&1234'), 'm$'.password_hash(md5('Pass&1234'), PASSWORD_BCRYPT), gk_password_hash('Pass&1234'), md5('Pass&amp;1234')] as $stored) {
            $this->assertTrue(gk_password_verify('Pass&1234', $stored));
            $this->assertFalse(gk_password_verify('Pass&1235', $stored));
        }
        $this->assertFalse(gk_password_verify('', ''));
        $this->assertFalse(gk_password_verify('x', null));
    }

    public function test_guessing_stops_but_the_owner_still_gets_in(): void
    {
        $db = fn ($sql, $v) => str_starts_with($sql, 'SELECT') ? DB::select($sql, $v) : DB::statement($sql, $v);
        gk_login_note($db, 'e:Owner@example.test', '198.51.100.1', true);
        for ($i = 0; $i < 10; $i++) {
            $this->assertFalse(gk_login_blocked($db, 'e:owner@example.test', '203.0.113.5'));
            gk_login_note($db, 'e:owner@example.test', '203.0.113.5', false);
        }
        $this->assertTrue(gk_login_blocked($db, 'e:owner@example.test', '203.0.113.5'));
        for ($i = 0; $i < 30; $i++) {
            gk_login_note($db, 'e:owner@example.test', '203.0.114.'.$i, false);
        }
        $this->assertTrue(gk_login_blocked($db, 'e:owner@example.test', '203.0.115.1'), 'guessing from many places');
        $this->assertFalse(gk_login_blocked($db, 'e:owner@example.test', '198.51.100.1'), 'the place that signed in before');
    }

    public function test_super_admin_sign_in_stores_a_strong_password(): void
    {
        $u = User::where('company_id', 1)->where('role', 'Admin')->where('is_super_admin', 1)->orderByDesc('id')->firstOrFail();
        DB::table('tbl_users')->where('id', $u->id)->update(['password' => 'm$'.password_hash(md5('Right-1234'), PASSWORD_BCRYPT)]);
        $this->post('/superadmin/login', ['email' => $u->email_address, 'password' => 'Wrong-1234'])->assertSessionHasErrors('email');
        $this->post('/superadmin/login', ['email' => $u->email_address, 'password' => 'Right-1234'])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('$2y$', DB::table('tbl_users')->where('id', $u->id)->value('password'));
    }

    public function test_links_never_point_to_a_name_the_visitor_sent(): void
    {
        $this->get('/signup', ['X-Forwarded-Host' => 'evil.example'])->assertDontSee('evil.example');
    }

    public function test_a_new_business_never_gets_the_platforms_own_accounts(): void
    {
        DB::table('tbl_companies')->where('id', 1)->update(['email_settings' => '{"enable_status":"1","password":"HQSECRET"}', 'payment_settings' => '{"field_yopayments_key_2":"HQSECRET"}',
            'sms_details' => '{"field_1_1":"HQSECRET"}', 'whatsapp_settings' => '{"auth_token":"HQSECRET"}', 'whatsapp_authkey' => 'HQSECRET', 'facebook_app_secret' => 'HQSECRET']);
        $c = app(\App\Services\RestaurantProvisioner::class)->create(['business_name' => 'Private Shop', 'owner_name' => 'Own', 'email' => 'private-shop@example.test',
            'phone' => '256772000009', 'password' => 'Pass-1234', 'plan_id' => \App\Models\Plan::live()->firstOrFail()->id])['company'];
        $this->assertStringNotContainsString('HQSECRET', json_encode(DB::table('tbl_companies')->where('id', $c->id)->first()));
    }
}
