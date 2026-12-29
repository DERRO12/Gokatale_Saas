<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CustomRequest;
use App\Models\Plan;
use App\Models\User;
use App\Services\RestaurantProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The custom software form, its page in the super admin panel, and a panel that fits every kind of business. Changes are rolled back. */
class CustomSoftwareTest extends TestCase
{
    use DatabaseTransactions;

    private const FORM = ['kind' => 'mobile', 'details' => 'Parents see school fees and results on their phones.', 'wanted' => 'months', 'budget' => 'UGX 3,000,000',
        'name' => 'Sarah', 'business' => 'Hill School', 'phone' => '0772 123456', 'email' => 'sarah@example.test'];

    private function admin(): User
    {
        return User::where('company_id', 1)->where('role', 'Admin')->orderByDesc('id')->firstOrFail();
    }

    public function test_a_request_reaches_the_super_admin(): void
    {
        $this->get('/custom-software?kind=mobile')->assertOk()->assertSee('Need software made for you?');
        $this->post('/custom-software', self::FORM)->assertRedirect('/custom-software')->assertSessionHas('sent', 'Sarah');
        $this->post('/custom-software', self::FORM);   // pressed twice
        $this->assertSame(1, CustomRequest::where('phone', '256772123456')->count());
        $r = CustomRequest::where('phone', '256772123456')->firstOrFail();

        $this->actingAs($this->admin());
        $this->get('/superadmin/custom-software')->assertOk()->assertSee('Hill School')->assertSee('Parents see school fees')->assertSee('wa.me/256772123456', false);
        $this->post("/superadmin/custom-software/{$r->id}", ['status' => 'quoted', 'note' => 'Offered 2.5m'])->assertSessionHasNoErrors();
        $this->assertSame(['quoted', 'Offered 2.5m'], [$r->fresh()->status, $r->fresh()->note]);
        $this->get('/superadmin/custom-software?status=new')->assertOk()->assertDontSee('Hill School');
    }

    public function test_bad_requests_are_refused(): void
    {
        foreach (['phone' => '12', 'details' => 'app', 'kind' => 'car', 'email' => 'nope', 'website' => 'http://spam.test'] as $k => $v) {
            $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class)
                ->post('/custom-software', [$k => $v] + self::FORM)->assertSessionHasErrors($k);
        }
        $this->assertDatabaseMissing('gk_custom_requests', ['email' => 'sarah@example.test']);
    }

    public function test_only_the_super_admin_sees_requests(): void
    {
        $this->get('/superadmin/custom-software')->assertRedirect();
        $plan = Plan::live()->firstOrFail();
        $c = app(RestaurantProvisioner::class)->create(['business_name' => 'Kato Shop', 'owner_name' => 'Kato', 'email' => 'katoshop@example.test', 'phone' => '0772123456',
            'password' => 'password1', 'plan_id' => $plan->id, 'business_type' => 'retail'])['company'];
        $this->actingAs(User::where('company_id', $c->id)->firstOrFail());
        $this->assertNotSame(200, $this->get('/superadmin/custom-software')->status());
    }

    public function test_businesses_are_listed_by_kind_and_old_links_work(): void
    {
        $plan = Plan::live()->firstOrFail();
        $new = fn ($kind, $name) => app(RestaurantProvisioner::class)->create(['business_name' => $name, 'owner_name' => 'Owner', 'email' => "$kind-list@example.test", 'phone' => '0772123456',
            'password' => 'password1', 'plan_id' => $plan->id, 'business_type' => $kind])['company'];
        $p = $new('pharmacy', 'Zed Care Chemist');
        $new('bar', 'Zed Lounge');
        Company::whereKey($new('hotel', 'Zed Old Hotel')->id)->update(['gk_business_kind' => null]);   // from before kinds were kept
        $this->actingAs($this->admin());
        $this->get('/superadmin/businesses?kind=pharmacy&q=Zed')->assertOk()->assertSee('Zed Care Chemist')->assertDontSee('Zed Lounge');
        $this->get('/superadmin/businesses?kind=hotel&q=Zed')->assertSee('Zed Old Hotel')->assertDontSee('Zed Care Chemist');
        $this->get("/superadmin/restaurants/{$p->id}")->assertRedirect("/superadmin/businesses/{$p->id}");
        $this->get('/superadmin/restaurants?q=Zed')->assertRedirect('/superadmin/businesses?q=Zed');
        $this->get('/superadmin')->assertOk()->assertSee('Kinds of business')->assertDontSee('restaurants live');
    }
}
