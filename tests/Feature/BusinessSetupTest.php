<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Plan;
use App\Services\Onboarding;
use App\Services\RestaurantProvisioner;
use App\Services\RestaurantSetup;
use App\Support\BusinessKind;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The visitor questions, the matching sign-up, and what each kind of business sees. Needs the migrated database; changes are rolled back. */
class BusinessSetupTest extends TestCase
{
    use DatabaseTransactions;

    private function signUp(string $kind, ?string $goal = null, bool $free = false): Company
    {
        $plan = Plan::live()->get()->first(fn ($p) => $p->isFree() === $free);

        return app(RestaurantProvisioner::class)->create(['business_name' => 'Test '.$kind, 'owner_name' => 'Owner', 'email' => $kind.uniqid().'@example.test',
            'phone' => '0772123456', 'password' => 'password1', 'plan_id' => $plan->id, 'business_type' => $kind, 'goal' => $goal])['company']->fresh();
    }

    public function test_names_are_guessed_as_the_right_business(): void
    {
        foreach (['Mama Rose Pharmacy Shop' => 'pharmacy', 'Team Hardware' => 'hardware', 'Nakato Coffee Shop' => 'cafe', 'Barbara Boutique' => 'boutique',
            'Kato General Stores' => 'retail', 'Joy Restaurant' => 'restaurant', 'Quality Bakers' => 'bakery', 'The Sports Bar' => 'bar', 'Innovation' => null] as $name => $kind) {
            $this->assertSame($kind, BusinessKind::guess($name), $name);
        }
    }

    public function test_answers_lead_to_the_matching_page_and_sign_up(): void
    {
        $this->get('/start?utm_source=TikTok')->assertOk();
        $this->post('/start', ['need' => 'manage', 'type' => 'hardware', 'problem' => 'losses'])
            ->assertRedirect(route('start.answer', ['need' => 'manage', 'type' => 'hardware', 'problem' => 'losses']));
        $this->get('/start/answer?need=manage&type=hardware&problem=losses')->assertOk()->assertSee('See where your stock and money go')->assertSee('No tables, kitchens or waiters');
        $this->post('/start/contact', ['name' => 'Sarah', 'phone' => '0772 123456', 'need' => 'manage', 'type' => 'hardware', 'problem' => 'losses'])->assertSessionHas('contact_ok');
        $this->assertDatabaseHas('gk_leads', ['goal' => 'manage', 'business_kind' => 'hardware', 'problem' => 'losses', 'source' => 'tiktok', 'contact_phone' => '256772123456']);

        $plan = Plan::live()->get()->first(fn ($p) => ! $p->isFree());
        $this->post('/signup', ['plan_id' => $plan->id, 'business_name' => 'Kato Tools', 'owner_name' => 'Kato', 'email' => 'kato@example.test', 'phone' => '0772123456',
            'password' => 'password1', 'country' => 'Uganda', 'business_type' => 'hardware', 'goal' => 'manage', 'starter_menu' => '1'])->assertRedirect(route('welcome'));
        $company = Company::where('owner_email', 'kato@example.test')->firstOrFail();
        $this->assertSame(['retail', 'hardware', 'manage', 'tiktok'], [$company->gk_business_type, $company->gk_business_kind, $company->gk_goal, $company->gk_source]);
        $this->assertDatabaseHas('gk_leads', ['company_id' => $company->id, 'problem' => 'losses']);
    }

    public function test_bad_answers_are_refused(): void
    {
        $this->post('/start', ['need' => 'x', 'type' => 'hardware'])->assertSessionHasErrors('need');
        $this->post('/start/contact', ['name' => 'Bot', 'phone' => '0772123456', 'need' => 'manage', 'type' => 'retail', 'website' => 'http://spam'])->assertSessionHasErrors('website');
        $this->get('/start/answer?need=manage&type=nope')->assertRedirect(route('start'));
    }

    public function test_every_shop_kind_gets_a_shop_and_no_restaurant_parts(): void
    {
        foreach (BusinessKind::groups()['Shops'] as $kind => $label) {
            $c = $this->signUp($kind);
            $this->assertSame('retail', $c->gk_business_type, $kind);
            $this->assertSame(0, DB::table('tbl_kitchens')->where('company_id', $c->id)->count(), $kind);
            $this->assertSame(0, DB::table('tbl_tables')->where('company_id', $c->id)->count(), $kind);
            $this->assertSame(0, DB::table('tbl_food_menus')->where('company_id', $c->id)->where('product_type', '!=', 3)->count(), $kind);
        }
        require_once resource_path('gk/sidenav.php');
        // What the owner reads: every link and every link under it.
        $words = fn (array $flags) => implode(' | ', collect(gk_sidenav_groups($flags))->flatten(1)->flatMap(fn ($l) => [$l[0], ...array_column($l[5], 0)])->all());
        $menu = $words(['retail' => true]);
        foreach (['itchen', 'aiter', 'able', 'odifier', 'ngredient', 'eservation', 'enu'] as $word) {
            $this->assertStringNotContainsString($word, $menu);
        }
        $this->assertStringContainsString('Kitchen', $words([]));
        $this->assertSame('Online orders', gk_sidenav_groups(['retail' => true, 'goal' => 'online'])['Sell'][0][0]);
    }

    public function test_setup_steps_fit_the_goal_and_the_plan(): void
    {
        $keys = fn (Company $c) => array_column(app(Onboarding::class)->steps($c->id), 'key');
        $this->assertSame(['menu', 'prices', 'online', 'look', 'share', 'order'], $keys($this->signUp('boutique', 'online', true)));
        $this->assertSame(['menu', 'prices', 'stock', 'receipt', 'staff', 'sale', 'apps'], $keys($this->signUp('hardware', 'manage')));
        $this->assertSame(['menu', 'prices', 'receipt', 'staff', 'sale'], $keys($this->signUp('hardware', 'manage', true)));
        $this->assertSame(['menu', 'prices', 'receipt', 'staff', 'sale', 'apps'], $keys($this->signUp('restaurant')));
    }

    public function test_a_business_can_change_its_kind(): void
    {
        $c = $this->signUp('pharmacy');
        $outlet = DB::table('tbl_outlets')->where('company_id', $c->id)->value('id');
        $items = DB::table('tbl_food_menus')->where('company_id', $c->id)->count();
        app(RestaurantSetup::class)->switchKind($c, $outlet, 1, 'restaurant');
        $this->assertSame('restaurant', $c->fresh()->gk_business_type);
        $this->assertSame(1, DB::table('tbl_kitchens')->where('company_id', $c->id)->count());
        $this->assertGreaterThan(0, DB::table('tbl_tables')->where('company_id', $c->id)->count());
        $this->assertSame($items, DB::table('tbl_food_menus')->where('company_id', $c->id)->count());
        app(RestaurantSetup::class)->switchKind($c->fresh(), $outlet, 1, 'cosmetics');
        $this->assertSame(['retail', 'cosmetics'], [$c->fresh()->gk_business_type, $c->fresh()->gk_business_kind]);
    }

    public function test_every_public_page_opens(): void
    {
        foreach (array_merge(['', 'start', 'signup', 'sitemap.xml', 'llms.txt', 'robots.txt', 'llms-full.txt'], array_keys(config('gokatale_seo.pages'))) as $path) {
            $this->get('/'.$path)->assertOk();
        }
        $this->assertStringContainsString('/pharmacy-pos', $this->get('/sitemap.xml')->getContent());
        $routed = (require base_path('bootstrap/legacy.php'))->laravel;
        $this->assertSame([], array_values(array_diff(array_keys(config('gokatale_seo.pages')), $routed)));
    }
}
