<?php

namespace Tests\Feature;

use App\Models\PlatformSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Terms, privacy, error pages, and "Forgot password?" while the server cannot send email. */
class SitePagesTest extends TestCase
{
    use DatabaseTransactions;

    private function emailSetUp(bool $reachable): void
    {
        PlatformSetting::write('support_whatsapp', '256768000000');
        PlatformSetting::write('smtp_username', 'sender@example.test');
        PlatformSetting::writeSecret('smtp_password', 'secret');
        Cache::put('gk.mail.reachable', $reachable);
    }

    public function test_terms_and_privacy_open_and_are_linked(): void
    {
        $this->get('/terms')->assertOk()->assertSee('Terms of service')->assertSee(route('privacy'));
        $this->get('/privacy')->assertOk()->assertSee('Data Protection and Privacy Act');
        $this->get('/')->assertSee(route('terms'))->assertSee(route('privacy'));
        $this->get('/signup')->assertSee(route('terms'))->assertSee(route('privacy'));
        $this->get('/sitemap.xml')->assertSee(route('privacy'));
        $legacy = require base_path('bootstrap/legacy.php');
        foreach (['terms', 'privacy', 'help'] as $p) {
            $this->assertTrue($legacy->ownedByLaravel($p));
            $this->assertFalse($legacy->shopPathFree($p), 'no business may take this address');
        }
    }

    public function test_error_pages_look_like_gokatale(): void
    {
        $this->get('/no-such-page-here')->assertNotFound()->assertSee("We can't find this page")->assertSee('/Authentication/index');
        $why = 'Only the owner can remove payments.';   // the reason a page gives must stay visible
        $this->assertStringContainsString($why, view('errors.403', ['exception' => new \Symfony\Component\HttpKernel\Exception\HttpException(403, $why)])->render());
        foreach ([403, 404, 419, 429, 500, 503] as $code) {
            $this->assertStringContainsString("Error $code", view("errors.$code", ['exception' => new \Symfony\Component\HttpKernel\Exception\HttpException($code)])->render());
        }
    }

    public function test_forgotten_password_leads_to_whatsapp_when_no_code_can_be_sent(): void
    {
        $this->emailSetUp(false);
        $this->get('/reset-password')->assertOk()->assertSee('https://wa.me/256768000000', false)->assertDontSee('Send me a code');
        $this->post('/reset-password', ['login' => 'someone@example.test'])->assertRedirect(route('password.request'));
        $this->assertSame(0, DB::table('gk_password_resets')->count());
        $this->assertNotNull(app(\App\Services\Messaging\PlatformMailer::class)->send('a@example.test', 'x', 'y'));
    }

    public function test_the_code_form_stays_when_email_works(): void
    {
        $this->emailSetUp(true);
        $this->get('/reset-password')->assertOk()->assertSee('Send me a code');
        $this->post('/reset-password', ['login' => 'nobody@example.test'])->assertRedirect(route('password.code'));
        $this->get('/reset-password/code')->assertOk()->assertSee('https://wa.me/256768000000', false);
    }
}
