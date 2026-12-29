<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Assistant;
use App\Services\FreeAi;
use App\Services\RestaurantProvisioner;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The free AI services: order, limits, reading figures, and the admin page with the keys. */
class FreeAiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        foreach (['ai_key_gemini', 'ai_key_groq', 'ai_key_openrouter', 'ai_key_custom', 'anthropic_api_key', 'ai_model_gemini', 'ai_model_groq'] as $k) PlatformSetting::write($k, '');
        foreach (['ai_engine' => 'auto', 'ai_free_provider' => 'gemini', 'ai_assistant' => '1', 'ai_site' => '1'] as $k => $v) PlatformSetting::write($k, $v);
        config(['services.anthropic.key' => '']);
        Http::preventStrayRequests();
    }

    private function key(string $id): void
    {
        PlatformSetting::writeSecret('ai_key_'.$id, 'test-key-'.$id);
    }

    private function owner(): Assistant
    {
        $plan = Plan::live()->get()->first(fn ($p) => ! $p->isFree());
        $c = app(RestaurantProvisioner::class)->create(['business_name' => 'Test AI', 'owner_name' => 'Owner', 'email' => uniqid().'@example.test',
            'phone' => '0772123456', 'password' => 'password1', 'plan_id' => $plan->id, 'business_type' => 'restaurant'])['company'];

        return new Assistant(new Tenant(Company::find($c->id), User::where('company_id', $c->id)->first(), null, []));
    }

    public function test_gemini_reads_figures_and_gets_its_own_turn_back_unchanged(): void
    {
        $this->key('gemini');
        Http::fakeSequence('generativelanguage.googleapis.com/*')
            ->push('{"candidates":[{"content":{"role":"model","parts":[{"functionCall":{"name":"menu_items","args":{},"id":"c1"},"thoughtSignature":"SIG"}]}}]}')
            ->push('{"candidates":[{"content":{"role":"model","parts":[{"text":"hidden","thought":true},{"text":"You have no items yet."}]}}]}');

        $r = $this->owner()->ask([['role' => 'user', 'content' => 'hi'], ['role' => 'assistant', 'content' => 'Hello']], 'What do I sell?');

        $this->assertSame('You have no items yet.', $r['reply']);
        $sent = Http::recorded()->map(fn ($p) => $p[0]);
        $this->assertSame('test-key-gemini', $sent[0]->header('x-goog-api-key')[0]);
        $this->assertStringContainsString('gemini-3.5-flash-lite:generateContent', $sent[0]->url());
        $this->assertSame(['user', 'model', 'user'], array_column($sent[0]->data()['contents'], 'role'));
        $this->assertStringContainsString('{"functionCall":{"name":"menu_items","args":{},"id":"c1"},"thoughtSignature":"SIG"}', $sent[1]->body());
        $this->assertStringContainsString('"functionResponse":{"id":"c1","name":"menu_items"', $sent[1]->body());
    }

    public function test_groq_reads_figures(): void
    {
        $this->key('groq');
        Http::fakeSequence('api.groq.com/*')
            ->push(['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => 'x', 'type' => 'function', 'function' => ['name' => 'sales_summary', 'arguments' => '{"from":"2026-12-01","to":"2026-12-02"}']]]]]]])
            ->push(['choices' => [['message' => ['content' => 'No sales.']]]]);

        $this->assertSame('No sales.', $this->owner()->ask([], 'sales?')['reply']);
        $last = Http::recorded()[1][0]->data();
        $this->assertSame('openai/gpt-oss-120b', $last['model']);
        $this->assertSame('tool', end($last['messages'])['role']);
        $this->assertStringContainsString('"sales":0', end($last['messages'])['content']);
    }

    public function test_the_next_service_answers_when_one_is_used_up_and_the_built_in_answers_come_last(): void
    {
        $this->key('gemini');
        $this->key('groq');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            'api.groq.com/*' => Http::sequence()->push(['choices' => [['message' => ['content' => 'From Groq']]]])->push(['error' => ['message' => 'gone']], 404),
        ]);
        $ai = new Assistant(null, '1.2.3.4');
        $before = $ai->left();
        $this->assertSame('From Groq', $ai->ask([], 'What is Gokatale?')['reply']);
        $this->assertSame($before - 1, $ai->left());

        $r = $ai->ask([], 'What does it cost?');   // Gemini is left alone for a while, Groq fails
        $this->assertTrue($r['basic']);
        $this->assertSame($before - 1, $ai->left());   // built-in answers are free
        Http::assertSentCount(3);
        $this->assertStringContainsString('no longer has the model', FreeAi::last('groq')['text']);
    }

    public function test_a_model_without_tools_is_told_not_to_state_figures(): void
    {
        $this->key('openrouter');
        Http::fakeSequence('openrouter.ai/*')->push(['error' => ['message' => 'no tools']], 400)->push(['choices' => [['message' => ['content' => 'See the report.']]]]);
        $this->assertSame('See the report.', $this->owner()->ask([], 'sales?')['reply']);
        $sent = Http::recorded()[1][0]->data();
        $this->assertArrayNotHasKey('tools', $sent);
        $this->assertStringContainsString('Never state a figure', $sent['messages'][0]['content']);
    }

    public function test_an_unknown_answer_does_not_break_the_chat(): void
    {
        $this->key('gemini');
        Http::fake(['*' => Http::response('<html>', 200)]);
        $this->assertTrue((new Assistant(null, '1.2.3.4'))->ask([], 'price?')['basic']);
    }

    public function test_the_admin_page_shows_the_guide_and_saves_tests_and_removes_a_key(): void
    {
        $this->get('/superadmin/ai')->assertRedirect();
        $admin = User::where('is_super_admin', 1)->first();
        $this->actingAs($admin)->get('/superadmin/ai')->assertOk()->assertSee('https://aistudio.google.com/apikey')->assertSee('https://console.groq.com/keys')->assertSee('No key yet');
        $this->get('/superadmin/settings')->assertOk()->assertDontSee('ai_free');

        $form = ['ai_assistant' => '1', 'ai_site' => '1', 'ai_engine' => 'auto', 'ai_free_provider' => 'gemini', 'ai_daily_limit' => '40', 'ai_site_visitor_limit' => '10', 'ai_site_daily_limit' => '300'];
        Http::fakeSequence('generativelanguage.googleapis.com/*')->push(['error' => ['message' => 'API key not valid. Please pass a valid API key.']], 400)
            ->push(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Ready to help.']]]]]]);
        $this->put('/superadmin/ai', $form + ['ai_key_gemini' => ' AQ.Ab8_secret-1 ', 'test' => 'gemini'])->assertSessionHas('error', fn ($m) => str_contains($m, 'did not accept the key'));
        $this->assertSame('AQ.Ab8_secret-1', PlatformSetting::readSecret('ai_key_gemini'));
        $this->put('/superadmin/ai', $form + ['test' => 'gemini'])->assertSessionHas('ok', fn ($m) => str_contains($m, 'Google Gemini works'));   // an empty box keeps the key
        $this->get('/superadmin/ai')->assertSee('Working')->assertDontSee('secret-1');
        $this->put('/superadmin/ai', $form + ['ai_key_groq' => 'my key "x"'])->assertSessionHasErrors('ai_key_groq');
        $this->put('/superadmin/ai', $form + ['remove' => 'gemini'])->assertSessionHas('ok');
        $this->assertNull(FreeAi::service('gemini'));
    }

    public function test_a_blocked_server_is_not_mistaken_for_a_wrong_key_or_a_slow_service(): void
    {
        $this->key('gemini');
        foreach ([[['errno' => 28, 'appconnect_time' => 0], 'cannot open a connection'], [['errno' => 28, 'appconnect_time' => 0.2], 'did not answer in time'],
            [['errno' => 6], 'DNS problem'], [[], 'No secure connection']] as [$context, $says]) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(fn () => throw new \GuzzleHttp\Exception\ConnectException('curl', new \GuzzleHttp\Psr7\Request('POST', 'https://x'), null, $context));
            try {
                FreeAi::test(FreeAi::service('gemini'));
                $this->fail('Should have failed');
            } catch (\App\Services\FreeAiException $e) {
                $this->assertStringContainsString($says, $e->getMessage());
                $this->assertStringNotContainsString('test-key', $e->getMessage());
            }
        }
    }
}
