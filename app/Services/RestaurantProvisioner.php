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
use App\Support\BusinessKind;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a restaurant when someone signs up: company (settings copied from the platform
 * company, so every Restora feature has sane defaults), first outlet, owner account, walk-in
 * customer, payment methods and cash denominations.
 */
class RestaurantProvisioner
{
    /** An expense needs a type, so a new business starts with the usual ones. The owner can change them. */
    public const EXPENSE_TYPES = ['Rent', 'Salaries', 'Electricity and water', 'Transport', 'Airtime and internet', 'Repairs', 'Other'];

    public function __construct(private SubscriptionService $subscriptions, private RestaurantSetup $setup) {}

    /**
     * @param  array{business_name:string, owner_name:string, email:string, phone:string, password:string, plan_id:int, country?:string, address?:string, business_type?:string, goal?:string, starter_menu?:bool}  $d
     * @return array{company:Company, user:User, outlet:Outlet}
     */
    public function create(array $d): array
    {
        $plan = Plan::live()->find($d['plan_id']) ?? throw new SignupException('Please pick a plan.');
        if (User::where('email_address', $d['email'])->where('del_status', 'Live')->exists()) {
            throw new SignupException('An account with this email already exists. Try logging in instead.');
        }
        // A free plan (price 0) never ends; every other plan starts with its free trial.
        $free = $plan->isFree();
        $trialDays = (int) ($plan->trail_days ?: PlatformSetting::read('default_trial_days'));

        $country = $d['country'] ?? 'Uganda';
        $money = RestaurantSetup::country($country);
        // $type is the exact kind (pharmacy, bar...); every shop kind is stored as "retail" in gk_business_type.
        $type = BusinessKind::exists($d['business_type'] ?? null) ? $d['business_type'] : RestaurantSetup::detectType($d['business_name']);
        $goal = isset($d['goal']) && config("gokatale.goals.{$d['goal']}") ? $d['goal'] : null;

        $result = DB::transaction(function () use ($d, $plan, $free, $trialDays, $country, $money, $type, $goal) {
            $template = Company::findOrFail(Company::PLATFORM_ID)->getAttributes();
            unset($template['id']);
            foreach (['default_customer', 'default_payment', 'default_waiter', 'last_activity_at'] as $k) {
                $template[$k] = null;
            }
            // The platform's own mail, SMS, WhatsApp and payment accounts never go into another business.
            $template = array_merge($template, array_intersect_key(require resource_path('gk/private_settings.php'), $template));
            $now = now();
            $company = Company::forceCreate(array_merge($template, [
                'business_name' => $d['business_name'],
                'short_name' => $this->initials($d['business_name']),   // the column holds 2 letters
                'website' => '',
                'address' => $d['address'] ?? '',
                'phone' => $d['phone'],
                'invoice_logo' => '',
                'delivery_amount' => '0',   // no delivery fee until the owner sets one
                'created_date' => $now,
                'plan_id' => $plan->id,
                'monthly_cost' => $plan->monthly_cost,
                'number_of_maximum_users' => $plan->number_of_maximum_users,
                'number_of_maximum_outlets' => $plan->number_of_maximum_outlets,
                'number_of_maximum_invoices' => $plan->number_of_maximum_invoices,
                'outlet_qty' => $plan->number_of_maximum_outlets,
                'access_day' => $free ? Plan::FREE_ACCESS_DAYS : $trialDays + 1,
                'payment_clear' => 'Yes',
                'is_block_all_user' => 'No',
                'is_active' => 1,
                'del_status' => 'Live',
                'slug' => $this->uniqueSlug($d['business_name']),
                'owner_name' => $d['owner_name'],
                'owner_email' => $d['email'],
                'owner_phone' => $d['phone'],
                'country' => $country,
                'currency' => $money['currency'],
                'zone_name' => $money['zone'],
                'precision' => $money['round_to'] < 1 ? 2 : 0,
                'subscription_status' => $free ? 'free' : 'trial',
                'subscription_ends_at' => $free ? null : $now->copy()->addDays($trialDays)->toDateString(),
                'billing_interval' => 'monthly',
                'saas_landing_page' => 0,
                'gk_business_type' => BusinessKind::type($type),
                'gk_business_kind' => $type,
                'gk_goal' => $goal,
                'invoice_footer' => BusinessKind::isRetail($type) ? 'Thank you for shopping with us!' : ($template['invoice_footer'] ?? ''),
                'administrator_email' => $d['email'],
            ]));

            $outlet = Outlet::forceCreate([
                'outlet_name' => $d['business_name'],
                'outlet_code' => str_pad((string) $company->id, 6, '0', STR_PAD_LEFT),
                'address' => $d['address'] ?? '',
                'phone' => $d['phone'],
                'email' => $d['email'],
                'company_id' => $company->id,
                'has_kitchen' => BusinessKind::isRetail($type) ? 'No' : 'Yes',
                'active_status' => 'active',
                'del_status' => 'Live',
                'created_date' => $now->toDateString(),
                'online_order_module' => 2,
            ]);

            $user = User::forceCreate([
                'full_name' => Str::limit($d['owner_name'], 25, ''),
                'phone' => $d['phone'],
                'email_address' => $d['email'],
                'password' => gk_password_hash($d['password']),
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
            foreach (self::EXPENSE_TYPES as $name) {
                DB::table('tbl_expense_items')->insert(['name' => $name, 'description' => '', 'user_id' => $user->id, 'company_id' => $company->id, 'del_status' => 'Live']);
            }
            foreach ($money['notes'] as $amount) {
                Denomination::forceCreate(['amount' => $amount, 'description' => '', 'company_id' => $company->id, 'del_status' => 'Live']);
            }
            $company->forceFill(['default_customer' => $customer->id, 'default_payment' => $cashId])->save();

            // Ready to sell on day one: starter menu, kitchen, tables and a till for this kind of business.
            $setup = $this->setup->apply($company->id, $outlet->id, $user->id, $type, $country, (bool) ($d['starter_menu'] ?? true));

            return compact('company', 'user', 'outlet', 'type', 'setup');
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
        $legacy = require base_path('bootstrap/legacy.php');
        if (! $legacy->shopPathFree($slug)) {
            $slug = $base = Str::limit($base, 34, '').'-shop';
        }
        for ($i = 2; Company::where('slug', $slug)->exists() || ! $legacy->shopPathFree($slug); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
