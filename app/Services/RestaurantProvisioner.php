<?php

namespace App\Services;

use App\Exceptions\SignupException;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Denomination;
use App\Models\Outlet;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a restaurant when someone signs up: company (settings copied from the platform
 * company, so every Restora feature has sane defaults), first outlet, owner account, walk-in
 * customer, payment methods and cash denominations.
 */
class RestaurantProvisioner
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /**
     * @param  array{business_name:string, owner_name:string, email:string, phone:string, password:string, plan_id:int, country?:string, address?:string}  $d
     * @return array{company:Company, user:User, outlet:Outlet}
     */
    public function create(array $d): array
    {
        $plan = Plan::live()->find($d['plan_id']) ?? throw new SignupException('Please pick a plan.');
        if (User::where('email_address', $d['email'])->where('del_status', 'Live')->exists()) {
            throw new SignupException('An account with this email already exists. Try logging in instead.');
        }
        $trialDays = (int) ($plan->trail_days ?: PlatformSetting::read('default_trial_days'));

        $result = DB::transaction(function () use ($d, $plan, $trialDays) {
            $template = Company::findOrFail(Company::PLATFORM_ID)->getAttributes();
            unset($template['id']);
            foreach (['default_customer', 'default_payment', 'default_waiter', 'last_activity_at'] as $k) {
                $template[$k] = null;
            }
            $now = now();
            $company = Company::forceCreate(array_merge($template, [
                'business_name' => $d['business_name'],
                'short_name' => $this->initials($d['business_name']),   // the column holds 2 letters
                'website' => '',
                'address' => $d['address'] ?? '',
                'phone' => $d['phone'],
                'invoice_logo' => '',
                'created_date' => $now,
                'plan_id' => $plan->id,
                'monthly_cost' => $plan->monthly_cost,
                'number_of_maximum_users' => $plan->number_of_maximum_users,
                'number_of_maximum_outlets' => $plan->number_of_maximum_outlets,
                'number_of_maximum_invoices' => $plan->number_of_maximum_invoices,
                'outlet_qty' => $plan->number_of_maximum_outlets,
                'access_day' => $trialDays + 1,
                'payment_clear' => 'Yes',
                'is_block_all_user' => 'No',
                'is_active' => 1,
                'del_status' => 'Live',
                'slug' => $this->uniqueSlug($d['business_name']),
                'owner_name' => $d['owner_name'],
                'owner_email' => $d['email'],
                'owner_phone' => $d['phone'],
                'country' => $d['country'] ?? 'Uganda',
                'subscription_status' => 'trial',
                'subscription_ends_at' => $now->copy()->addDays($trialDays)->toDateString(),
                'billing_interval' => 'monthly',
                'saas_landing_page' => 0,
                'administrator_email' => $d['email'],
            ]));

            $outlet = Outlet::forceCreate([
                'outlet_name' => $d['business_name'],
                'outlet_code' => str_pad((string) $company->id, 6, '0', STR_PAD_LEFT),
                'address' => $d['address'] ?? '',
                'phone' => $d['phone'],
                'email' => $d['email'],
                'company_id' => $company->id,
                'has_kitchen' => 'Yes',
                'active_status' => 'active',
                'del_status' => 'Live',
                'created_date' => $now->toDateString(),
                'online_order_module' => 2,
            ]);

            $user = User::forceCreate([
                'full_name' => Str::limit($d['owner_name'], 25, ''),
                'phone' => $d['phone'],
                'email_address' => $d['email'],
                'password' => md5($d['password']),   // Restora's login (legacy/) checks MD5
                'designation' => 'Owner',
                'will_login' => 'Yes',
                'role' => 'Admin',
                'outlet_id' => $outlet->id,
                'outlets' => (string) $outlet->id,
                'company_id' => $company->id,
                'account_creation_date' => $now,
                'created_date' => $now->toDateString(),
                'language' => 'english',
                'active_status' => 'Active',
                'del_status' => 'Live',
            ]);

            $customer = Customer::forceCreate([
                'name' => 'Walk-in Customer', 'phone' => '', 'email' => '', 'address' => '',
                'pre_or_post_payment' => 'Post Payment', 'area_id' => 0,
                'user_id' => $user->id, 'company_id' => $company->id, 'del_status' => 'Live', 'added_date' => $now,
            ]);

            $cashId = null;
            foreach (['Cash', 'Mobile Money', 'Card'] as $i => $name) {
                $m = PaymentMethod::forceCreate(['name' => $name, 'description' => '', 'user_id' => $user->id,
                    'company_id' => $company->id, 'order_by' => $i + 1, 'del_status' => 'Live']);
                $cashId ??= $m->id;
            }
            foreach ([1000, 2000, 5000, 10000, 20000, 50000] as $amount) {
                Denomination::forceCreate(['amount' => $amount, 'description' => '', 'company_id' => $company->id, 'del_status' => 'Live']);
            }
            $company->forceFill(['default_customer' => $customer->id, 'default_payment' => $cashId])->save();

            return compact('company', 'user', 'outlet');
        });

        $this->subscriptions->syncLegacyAccess($result['company']);

        return $result;
    }

    private function initials(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $letters = mb_substr($words[0] ?? 'R', 0, 1).mb_substr($words[1] ?? ($words[0] ?? 'R'), count($words) > 1 ? 0 : 1, 1);

        return mb_strtoupper($letters);
    }

    /** A short unique restaurant code, used for PIN login and the apps. */
    public function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'restaurant', 40, '');
        $slug = $base;
        for ($i = 2; Company::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
