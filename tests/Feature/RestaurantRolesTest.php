<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Services\RestaurantProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The ready roles a new business gets. Changes are rolled back. */
class RestaurantRolesTest extends TestCase
{
    use DatabaseTransactions;

    private function signUp(string $type): int
    {
        $plan = Plan::live()->get()->first(fn ($p) => ! $p->isFree());

        return app(RestaurantProvisioner::class)->create(['business_name' => 'Test '.$type, 'owner_name' => 'Owner', 'email' => 'rr'.uniqid().'@example.test',
            'phone' => '0772123456', 'password' => 'password1', 'plan_id' => $plan->id, 'business_type' => $type])['company']->id;
    }

    private function rights(int $company, string $role): array
    {
        return DB::table('tbl_role_access as ra')->join('tbl_roles as r', 'r.id', '=', 'ra.role_id')->join('tbl_access as a', 'a.id', '=', 'ra.access_child_id')
            ->where('r.company_id', $company)->where('r.role_name', $role)->get()->map(fn ($x) => $x->function_name.'-'.$x->parent_id)->all();
    }

    public function test_a_restaurant_gets_waiter_and_kitchen_roles_with_only_the_rights_they_need(): void
    {
        $id = $this->signUp('restaurant');

        $waiter = $this->rights($id, 'Waiter');
        $this->assertContains('pos_1-73', $waiter);      // place an order
        $this->assertContains('view-104', $waiter);      // waiter screen
        foreach (['pos_2-73', 'pos_4-73', 'pos_11-73', 'pos_21-73', 'pos_24-73', 'refund-123'] as $no) {   // cancel, discount, invoice, close till, quick invoice, refund
            $this->assertNotContains($no, $waiter);
        }

        $kitchen = $this->rights($id, 'Kitchen');
        $this->assertContains('view-98', $kitchen);
        $this->assertContains('enter-98', $kitchen);
        $this->assertNotContains('delete-98', $kitchen);
        $this->assertSame([], array_filter($kitchen, fn ($r) => str_ends_with($r, '-73')));
    }

    public function test_a_shop_does_not_get_them(): void
    {
        $roles = DB::table('tbl_roles')->where('company_id', $this->signUp('retail'))->pluck('role_name')->all();
        $this->assertContains('Cashier', $roles);
        $this->assertNotContains('Waiter', $roles);
        $this->assertNotContains('Kitchen', $roles);
    }
}
