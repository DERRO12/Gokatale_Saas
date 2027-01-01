<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Gokatale POS platform helpers: settings, tenant provisioning and subscription state.
 *
 * Subscription model
 *   tbl_companies.subscription_ends_at is the source of truth. We also keep Restora's own
 *   fields in step (tbl_payment_histories.payment_date + tbl_companies.access_day), so the
 *   unchanged Restora login check blocks a restaurant whose period has ended.
 */

if (!function_exists('gk_setting')) {
    function gk_setting($key, $default = '') {
        static $cache = null;
        $CI =& get_instance();
        if ($cache === null) {
            $cache = array();
            if ((!is_cli() || $CI->db->table_exists('gk_platform_settings'))) {
                foreach ($CI->db->get('gk_platform_settings')->result() as $r) {
                    $cache[$r->setting_key] = $r->setting_value;
                }
            }
        }
        return isset($cache[$key]) && $cache[$key] !== '' ? $cache[$key] : $default;
    }
}

if (!function_exists('gk_save_setting')) {
    function gk_save_setting($key, $value) {
        $CI =& get_instance();
        $CI->db->query("INSERT INTO gk_platform_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=NOW()", array($key, $value));
    }
}

if (!function_exists('gk_e')) {
    function gk_e($s) {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('gk_keep_secrets')) {
    /**
     * Saved passwords and keys are never shown again on a settings page. A box left empty keeps the saved one:
     * it is put back in the form before the page checks and stores it. $saved: the stored settings (object or null).
     */
    function gk_keep_secrets($saved, array $names) {
        foreach ($names as $n) {
            if (isset($_POST['submit']) && (!isset($_POST[$n]) || !is_string($_POST[$n]) || trim($_POST[$n]) === '') && !empty($saved->$n)) {
                $_POST[$n] = htmlspecialchars_decode((string) $saved->$n);   // stored escaped, and the page escapes it again
            }
        }
    }
}

if (!function_exists('gk_secret_attrs')) {
    /** Attributes of the box for a password or key: empty, and it says whether one is saved. */
    function gk_secret_attrs($saved) {
        return 'type="password" autocomplete="new-password" value="" placeholder="' . (!empty($saved) ? 'Saved. Type a new one to replace it' : 'Not set yet') . '"';
    }
}

if (!function_exists('gk_money')) {
    function gk_money($amount, $currency = null) {
        $currency = $currency ?: gk_setting('currency', 'UGX');
        return $currency . ' ' . number_format((float) $amount, 0);
    }
}

if (!function_exists('gk_is_super_admin')) {
    function gk_is_super_admin() {
        $CI =& get_instance();
        $uid = (int) $CI->session->userdata('user_id');
        if (!$uid || (int) $CI->session->userdata('company_id') !== 1) return false;
        $u = $CI->db->select('is_super_admin')->where('id', $uid)->where('del_status', 'Live')->get('tbl_users')->row();
        return $u && (int) $u->is_super_admin === 1;
    }
}

if (!function_exists('gk_slugify')) {
    /** A short unique restaurant code, used for PIN login and the API. */
    function gk_slugify($name) {
        $CI =& get_instance();
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
        $base = substr($base ?: 'restaurant', 0, 40);
        $slug = $base;
        $i = 1;
        while ($CI->db->where('slug', $slug)->count_all_results('tbl_companies') > 0) {
            $i++;
            $slug = $base . '-' . $i;
        }
        return $slug;
    }
}

if (!function_exists('gk_plan_days')) {
    function gk_plan_days($interval) {
        return $interval === 'yearly' ? 365 : 30;
    }
}

if (!function_exists('gk_plan_price')) {
    /** monthly_cost is the monthly price; price_for_month2 is the per-month price when billed yearly. */
    function gk_plan_price($plan, $interval) {
        if ($interval === 'yearly') {
            $per = (float) ($plan->price_for_month2 ?: $plan->monthly_cost);
            return $per * 12;
        }
        return (float) $plan->monthly_cost;
    }
}

if (!function_exists('gk_subscription_state')) {
    /**
     * Returns array(status, ends_at, days_left, can_use) for a company row.
     * status: platform, trial, active, grace, expired, suspended
     */
    function gk_subscription_state($company) {
        if ((int) $company->id === 1) {
            return array('status' => 'platform', 'ends_at' => null, 'days_left' => null, 'can_use' => true);
        }
        if ((int) $company->is_active !== 1 || $company->is_block_all_user === 'Yes' || $company->subscription_status === 'suspended') {
            return array('status' => 'suspended', 'ends_at' => $company->subscription_ends_at, 'days_left' => 0, 'can_use' => false);
        }
        $ends = $company->subscription_ends_at;
        if (!$ends) {
            return array('status' => $company->subscription_status ?: 'trial', 'ends_at' => null, 'days_left' => null, 'can_use' => true);
        }
        $today = new DateTime('today');
        $end = new DateTime($ends);
        $days = (int) $today->diff($end)->format('%r%a');
        $grace = (int) gk_setting('grace_days', 3);
        $was_trial = $company->subscription_status === 'trial';
        if ($days >= 0) {
            $status = $was_trial ? 'trial' : 'active';
            return array('status' => $status, 'ends_at' => $ends, 'days_left' => $days, 'can_use' => true);
        }
        if (!$was_trial && -$days <= $grace) {
            return array('status' => 'grace', 'ends_at' => $ends, 'days_left' => $days, 'can_use' => true);
        }
        return array('status' => 'expired', 'ends_at' => $ends, 'days_left' => $days, 'can_use' => false);
    }
}

if (!function_exists('gk_sync_restora_access')) {
    /** Mirrors subscription_ends_at into the fields Restora's own login check reads. */
    function gk_sync_restora_access($company_id) {
        $CI =& get_instance();
        $c = $CI->db->where('id', $company_id)->get('tbl_companies')->row();
        if (!$c || (int) $c->id === 1 || $c->del_status !== 'Live') return;   // a deleted one keeps its status, for a restore
        $state = gk_subscription_state($c);
        // A trial that ends unpaid carries on with the free plan, so the restaurant keeps selling.
        if ($state['status'] === 'expired' && $c->subscription_status === 'trial') {
            $free = $CI->db->where('monthly_cost <=', 0)->where('del_status', 'Live')->order_by('id')->get('tbl_pricing_plans')->row();
            if ($free) {
                $CI->db->where('id', $company_id)->update('tbl_companies', array(
                    'plan_id' => $free->id, 'monthly_cost' => 0, 'subscription_status' => 'free', 'subscription_ends_at' => null,
                    'number_of_maximum_users' => $free->number_of_maximum_users,
                    'number_of_maximum_outlets' => $free->number_of_maximum_outlets,
                    'number_of_maximum_invoices' => $free->number_of_maximum_invoices,
                    'outlet_qty' => $free->number_of_maximum_outlets,
                ));
                $state['status'] = 'free';
            }
        }
        if ($state['status'] === 'free') { // free plan: no end date
            $CI->db->where('id', $company_id)->update('tbl_companies', array('access_day' => 36500, 'payment_clear' => 'Yes'));
            return;
        }
        $grace =$state['status'] === 'trial' ? 0 : (int) gk_setting('grace_days', 3);
        $ends = $c->subscription_ends_at ?: date('Y-m-d', strtotime('+' . (int) gk_setting('default_trial_days', 14) . ' days'));
        $start = date('Y-m-d', strtotime($c->created_date ?: 'today'));
        $last = $CI->db->where('company_id', $company_id)->where('del_status', 'Live')->order_by('id', 'DESC')->get('tbl_payment_histories')->row();
        if ($last && $last->payment_date) {
            $start = date('Y-m-d', strtotime($last->payment_date));
        }
        // Restora allows access while today < start + access_day, so add one day to include the end date.
        $access_day = max(0, (int) round((strtotime($ends) - strtotime($start)) / 86400) + 1 + $grace);
        $CI->db->where('id', $company_id)->update('tbl_companies', array(
            'access_day' => $access_day,
            'payment_clear' => $state['can_use'] ? 'Yes' : 'No',
            'subscription_status' => in_array($state['status'], array('grace'), true) ? 'active' : $state['status'],
        ));
    }
}

if (!function_exists('gk_refresh_all_subscription_states')) {
    function gk_refresh_all_subscription_states() {
        $CI =& get_instance();
        $changed = 0;
        $rows = $CI->db->select('id, subscription_status')->where('id >', 1)->where('del_status', 'Live')->get('tbl_companies')->result();
        foreach ($rows as $r) {
            $before = $r->subscription_status;
            gk_sync_restora_access($r->id);
            $after = $CI->db->select('subscription_status')->where('id', $r->id)->get('tbl_companies')->row()->subscription_status;
            if ($before !== $after) $changed++;
        }
        return $changed;
    }
}

if (!function_exists('gk_record_subscription_payment')) {
    /**
     * Records a paid period and extends the subscription from the later of today and the
     * current end date. Returns the payment history id.
     */
    function gk_record_subscription_payment($company_id, $plan_id, $interval, $amount, $method, $reference = '', $recorded_by = null, $months = 1) {
        $CI =& get_instance();
        $c = $CI->db->where('id', $company_id)->get('tbl_companies')->row();
        if (!$c) return false;
        $plan = $CI->db->where('id', $plan_id)->get('tbl_pricing_plans')->row();
        $from = date('Y-m-d');
        if ($c->subscription_ends_at && $c->subscription_ends_at >= $from) { // unused trial or paid days carry over
            $from = date('Y-m-d', strtotime($c->subscription_ends_at . ' +1 day'));
        }
        $days = $interval === 'yearly' ? 365 * max(1, (int) $months) : 30 * max(1, (int) $months);
        $to = date('Y-m-d', strtotime("$from +" . ($days - 1) . " days"));
        $CI->db->insert('tbl_payment_histories', array(
            'payment_type' => 'subscription',
            'company_id' => $company_id,
            'payment_date' => $from,
            'amount' => $amount,
            'trans_id' => $reference,
            'json_details' => json_encode(array('plan' => $plan ? $plan->plan_name : null, 'interval' => $interval, 'months' => $months)),
            'plan_id' => $plan_id,
            'period_start' => $from,
            'period_end' => $to,
            'method' => $method,
            'status' => 'paid',
            'currency' => gk_setting('currency', 'UGX'),
            'recorded_by' => $recorded_by,
            'created_at' => date('Y-m-d H:i:s'),
            'del_status' => 'Live',
        ));
        $pid = $CI->db->insert_id();
        $update = array(
            'plan_id' => $plan_id,
            'billing_interval' => $interval,
            'subscription_status' => 'active',
            'subscription_ends_at' => $to,
            'is_active' => 1,
            'is_block_all_user' => 'No',
        );
        if ($plan) {
            $update['monthly_cost'] = $plan->monthly_cost;
            $update['number_of_maximum_users'] = $plan->number_of_maximum_users;
            $update['number_of_maximum_outlets'] = $plan->number_of_maximum_outlets;
            $update['number_of_maximum_invoices'] = $plan->number_of_maximum_invoices;
        }
        $CI->db->where('id', $company_id)->update('tbl_companies', $update);
        gk_sync_restora_access($company_id);
        return $pid;
    }
}

if (!function_exists('gk_provision_restaurant')) {
    /**
     * Creates a restaurant tenant: company (settings cloned from the platform defaults),
     * first outlet, admin user, walk-in customer, payment methods and cash denominations.
     *
     * $d keys: business_name, owner_name, email, phone, password, plan_id, country, address
     * Returns array('company_id'=>, 'user_id'=>, 'outlet_id'=>, 'slug'=>) or throws.
     */
    function gk_provision_restaurant(array $d) {
        $CI =& get_instance();
        $plan = $CI->db->where('id', (int) $d['plan_id'])->where('del_status', 'Live')->get('tbl_pricing_plans')->row();
        if (!$plan) throw new Exception('Please pick a plan.');
        if ($CI->db->where('email_address', $d['email'])->where('del_status', 'Live')->count_all_results('tbl_users') > 0) {
            throw new Exception('An account with this email already exists. Try logging in instead.');
        }

        $template = (array) $CI->db->where('id', 1)->get('tbl_companies')->row();
        $trial_days = (int) ($plan->trail_days ?: gk_setting('default_trial_days', 14));
        $now = date('Y-m-d H:i:s');

        $CI->db->trans_start();

        // Company row: start from the platform company's settings so every Restora feature has sane defaults.
        unset($template['id']);
        // The platform's own mail, SMS, WhatsApp and payment accounts never go into another business.
        $template = array_merge($template, array_intersect_key(require FCPATH . '../resources/gk/private_settings.php', $template));
        $company = array_merge($template, array(
            'business_name' => $d['business_name'],
            'short_name' => substr($d['business_name'], 0, 30),
            'website' => '',
            'address' => isset($d['address']) ? $d['address'] : '',
            'phone' => $d['phone'],
            'invoice_logo' => '',
            'created_date' => $now,
            'plan_id' => $plan->id,
            'monthly_cost' => $plan->monthly_cost,
            'number_of_maximum_users' => $plan->number_of_maximum_users,
            'number_of_maximum_outlets' => $plan->number_of_maximum_outlets,
            'number_of_maximum_invoices' => $plan->number_of_maximum_invoices,
            'outlet_qty' => $plan->number_of_maximum_outlets,
            'access_day' => $trial_days + 1,
            'payment_clear' => 'Yes',
            'is_block_all_user' => 'No',
            'is_active' => 1,
            'del_status' => 'Live',
            'slug' => gk_slugify($d['business_name']),
            'owner_name' => $d['owner_name'],
            'owner_email' => $d['email'],
            'owner_phone' => $d['phone'],
            'country' => isset($d['country']) ? $d['country'] : 'Uganda',
            'subscription_status' => 'trial',
            'subscription_ends_at' => date('Y-m-d', strtotime("+$trial_days days")),
            'billing_interval' => 'monthly',
            'saas_landing_page' => 0,
            'administrator_email' => $d['email'],
        ));
        foreach (array('default_customer', 'default_payment', 'default_waiter', 'last_activity_at') as $k) {
            $company[$k] = null;
        }
        $CI->db->insert('tbl_companies', $company);
        $company_id = $CI->db->insert_id();

        $CI->db->insert('tbl_outlets', array(
            'outlet_name' => $d['business_name'],
            'outlet_code' => str_pad((string) $company_id, 6, '0', STR_PAD_LEFT),
            'address' => isset($d['address']) ? $d['address'] : '',
            'phone' => $d['phone'],
            'email' => $d['email'],
            'company_id' => $company_id,
            'has_kitchen' => 'Yes',
            'active_status' => 'active',
            'del_status' => 'Live',
            'created_date' => date('Y-m-d'),
            'online_order_module' => 2,
        ));
        $outlet_id = $CI->db->insert_id();

        $CI->db->insert('tbl_users', array(
            'full_name' => substr($d['owner_name'], 0, 25),
            'phone' => $d['phone'],
            'email_address' => $d['email'],
            'password' => gk_password_hash($d['password']),
            'designation' => 'Owner',
            'will_login' => 'Yes',
            'role' => 'Admin',
            'outlet_id' => $outlet_id,
            'outlets' => (string) $outlet_id,
            'company_id' => $company_id,
            'account_creation_date' => $now,
            'created_date' => date('Y-m-d'),
            'language' => 'english',
            'active_status' => 'Active',
            'del_status' => 'Live',
        ));
        $user_id = $CI->db->insert_id();

        $CI->db->insert('tbl_customers', array(
            'name' => 'Walk-in Customer', 'phone' => '', 'email' => '', 'address' => '',
            'pre_or_post_payment' => 'Post Payment', 'area_id' => 0,
            'user_id' => $user_id, 'company_id' => $company_id, 'del_status' => 'Live', 'added_date' => $now,
        ));
        $customer_id = $CI->db->insert_id();

        $cash_id = null;
        $order = 1;
        foreach (array('Cash', 'Mobile Money', 'Card') as $pm) {
            $CI->db->insert('tbl_payment_methods', array(
                'name' => $pm, 'description' => '', 'user_id' => $user_id, 'company_id' => $company_id,
                'order_by' => $order++, 'del_status' => 'Live',
            ));
            if ($pm === 'Cash') $cash_id = $CI->db->insert_id();
        }
        foreach (array(1000, 2000, 5000, 10000, 20000, 50000) as $amount) {
            $CI->db->insert('tbl_denominations', array('amount' => $amount, 'description' => '', 'company_id' => $company_id, 'del_status' => 'Live'));
        }

        $CI->db->where('id', $company_id)->update('tbl_companies', array(
            'default_customer' => $customer_id,
            'default_payment' => $cash_id,
        ));

        $CI->db->trans_complete();
        if ($CI->db->trans_status() === false) {
            throw new Exception('Could not create the business, please try again.');
        }
        return array('company_id' => $company_id, 'user_id' => $user_id, 'outlet_id' => $outlet_id, 'slug' => $company['slug']);
    }
}

/* ------------------------------------------------------------------ API tokens */

if (!function_exists('gk_api_bearer')) {
    function gk_api_bearer() {
        $h = '';
        if (!empty($_SERVER['HTTP_AUTHORIZATION'])) $h = $_SERVER['HTTP_AUTHORIZATION'];
        elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) $h = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        elseif (function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strtolower($k) === 'authorization') { $h = $v; break; }
            }
        }
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($h), $m)) return $m[1];
        if (!empty($_SERVER['HTTP_X_GOKATALE_TOKEN'])) return trim($_SERVER['HTTP_X_GOKATALE_TOKEN']);
        return '';
    }
}

if (!function_exists('gk_api_issue_token')) {
    /** Returns the plain token once; only its SHA-256 is stored. */
    function gk_api_issue_token($user, $outlet_id, $device_name, $device_type, $app_version) {
        $CI =& get_instance();
        $plain = 'gk_' . bin2hex(random_bytes(32));
        $CI->db->insert('gk_api_tokens', array(
            'company_id' => (int) $user->company_id,
            'user_id' => (int) $user->id,
            'outlet_id' => $outlet_id ? (int) $outlet_id : null,
            'token_hash' => hash('sha256', $plain),
            'device_name' => substr((string) $device_name, 0, 100) ?: null,
            'device_type' => in_array($device_type, array('desktop', 'android', 'ios', 'web'), true) ? $device_type : 'web',
            'app_version' => substr((string) $app_version, 0, 30) ?: null,
            'ip_address' => $CI->input->ip_address(),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+180 days')),
            'created_at' => date('Y-m-d H:i:s'),
        ));
        return $plain;
    }
}

if (!function_exists('gk_removed_business')) {
    /**
     * The API's answer when the super admin deleted this business, or null. removed: "waiting" while it can still
     * be restored (then its tills go on by themselves), "erased" once its data is gone for good.
     */
    function gk_removed_business($company_id) {
        $CI =& get_instance();
        $c = $CI->db->select('del_status')->where('id', (int) $company_id)->get('tbl_companies')->row();
        if ($c && $c->del_status === 'Live') return null;
        $d = $CI->db->select('started_at')->where('company_id', (int) $company_id)->get('gk_deleted_businesses')->row();
        if (!$d) return null;
        return array('code' => 402, 'removed' => $d->started_at ? 'erased' : 'waiting',
            'error' => 'This business was removed from Gokatale. Sales made here stay on this computer and are not on the website. Please contact Gokatale support.');
    }
}

if (!function_exists('gk_api_resolve')) {
    /**
     * Resolves a bearer token to its context, or returns array('error'=>..., 'code'=>...).
     * Context: token, user, company, outlet_id, subscription.
     */
    function gk_api_resolve($plain = null) {
        $CI =& get_instance();
        $plain = $plain === null ? gk_api_bearer() : $plain;
        if ($plain === '') return array('error' => 'Missing API token.', 'code' => 401);
        $t = $CI->db->where('token_hash', hash('sha256', $plain))->get('gk_api_tokens')->row();
        // A deleted business: 402, not 401, so the till says why and keeps its unsent sales instead of asking to sign in.
        if ($t && ($gone = gk_removed_business($t->company_id))) return $gone;
        if (!$t || $t->revoked_at || ($t->expires_at && $t->expires_at < date('Y-m-d H:i:s'))) {
            return array('error' => 'This device is signed out. Please log in again.', 'code' => 401);
        }
        $user = $CI->db->where('id', $t->user_id)->where('company_id', $t->company_id)->where('del_status', 'Live')->get('tbl_users')->row();
        $company = $CI->db->where('id', $t->company_id)->where('del_status', 'Live')->get('tbl_companies')->row();
        if (!$user || !$company || $user->active_status !== 'Active') {
            return array('error' => 'This account is no longer active.', 'code' => 401);
        }
        $sub = gk_subscription_state($company);
        if (!$sub['can_use']) {
            return array('error' => $sub['status'] === 'suspended' ? 'This business is suspended. Please contact support.' : 'Your subscription has ended. Please renew to continue.',
                'code' => 402, 'subscription' => $sub);
        }
        // Throttle the "last used" write to once a minute per token.
        if (!$t->last_used_at || strtotime($t->last_used_at) < time() - 60) {
            $CI->db->where('id', $t->id)->update('gk_api_tokens', array('last_used_at' => date('Y-m-d H:i:s'), 'ip_address' => $CI->input->ip_address()));
            $CI->db->where('id', $company->id)->update('tbl_companies', array('last_activity_at' => date('Y-m-d H:i:s')));
        }
        return array('token' => $t, 'user' => $user, 'company' => $company, 'outlet_id' => (int) $t->outlet_id, 'subscription' => $sub);
    }
}

if (!function_exists('gk_user_outlet_ids')) {
    function gk_user_outlet_ids($user) {
        $CI =& get_instance();
        $q = $CI->db->select('id')->where('company_id', $user->company_id)->where('del_status', 'Live');
        if ($user->role !== 'Admin') {
            $ids = array_filter(array_map('intval', explode(',', (string) $user->outlets)));
            if (!$ids) return array();
            $q->where_in('id', $ids);
        }
        return array_map('intval', array_column($q->get('tbl_outlets')->result_array(), 'id'));
    }
}

if (!function_exists('gk_api_session')) {
    /**
     * Fills the CodeIgniter session (for this request only) the way Restora's login does,
     * so Restora's own controllers can run on behalf of an API device.
     */
    function gk_api_session($ctx, $outlet_id) {
        $CI =& get_instance();
        $u = $ctx['user'];
        $c = $ctx['company'];
        $o = $CI->db->where('id', (int) $outlet_id)->where('company_id', $c->id)->get('tbl_outlets')->row();
        $data = array(
            'user_id' => $u->id, 'language' => $u->language ?: 'english', 'designation' => $u->designation,
            'full_name' => $u->full_name, 'short_name' => strtolower(substr($u->full_name, 0, 1)), 'phone' => $u->phone,
            'email_address' => $u->email_address, 'role' => $u->role, 'company_id' => $c->id, 'session_outlets' => $u->outlets,
            'outlet_id' => $o ? $o->id : null, 'outlet_name' => $o ? $o->outlet_name : '', 'address' => $o ? $o->address : '',
            'outlet_code' => $o ? $o->outlet_code : '', 'has_kitchen' => $o ? $o->has_kitchen : 'Yes',
            'online_order_module' => $o ? $o->online_order_module : '', 'gk_api' => 1,
        );
        // Restora tags payments with the till's counter; default to the outlet's first counter.
        $counter = $CI->db->select('id')->where('outlet_id', (int) $outlet_id)->where('del_status', 'Live')->order_by('id')->limit(1)->get('tbl_counters')->row();
        $data['counter_id'] = $counter ? (int) $counter->id : 0;
        foreach (array('currency', 'zone_name', 'date_format', 'business_name', 'website', 'currency_position', 'precision', 'default_customer',
            'export_daily_sale', 'service_amount', 'take_away_service_charge', 'delivery_amount', 'tax_type', 'decimals_separator', 'thousands_separator',
            'open_cash_drawer_when_printing_invoice', 'when_clicking_on_item_in_pos', 'is_rounding_enable', 'attendance_type', 'default_order_type',
            'is_loyalty_enable', 'pre_or_post_payment', 'minimum_point_to_redeem', 'loyalty_rate', 'split_bill', 'default_waiter', 'default_payment',
            'invoice_footer', 'invoice_logo', 'language_manifesto', 'collect_tax', 'tax_title', 'tax_registration_no', 'tax_is_gst', 'state_code',
            'sms_send_auto', 'email_send_auto', 'whatsapp_send_auto', 'kot_print_online_self_order') as $k) {
            if (property_exists($c, $k)) $data[$k] = $c->$k;
        }
        $CI->session->set_userdata($data);
    }
}

/* ------------------------------------------------------------- tenant guards */

if (!function_exists('gk_owned')) {
    /** True when row $id of $table belongs to the logged-in restaurant. */
    function gk_owned($table, $id) {
        $CI =& get_instance();
        $cid = (int) $CI->session->userdata('company_id');
        if (!$cid || !(int) $id) return false;
        return $CI->db->where('id', (int) $id)->where('company_id', $cid)->count_all_results($table) > 0;
    }
}

if (!function_exists('gk_deny')) {
    function gk_deny($back, $message = null) {
        $CI =& get_instance();
        $CI->session->set_flashdata('exception_1', $message ?: 'That record does not belong to your business.');
        redirect($back);
        exit;
    }
}

if (!function_exists('gk_user_limit_reached')) {
    /** Plan limit on staff accounts (0 or empty = unlimited). */
    function gk_user_limit_reached($company_id) {
        $CI =& get_instance();
        $c = $CI->db->select('id, number_of_maximum_users')->where('id', (int) $company_id)->get('tbl_companies')->row();
        if (!$c || (int) $c->id === 1 || !(int) $c->number_of_maximum_users) return false;
        $n = $CI->db->where('company_id', (int) $company_id)->where('del_status', 'Live')->count_all_results('tbl_users');
        return $n >= (int) $c->number_of_maximum_users;
    }
}

/* ------------------------------------------------------------- busy-day list pages */

if (!defined('GK_LIST_CAP')) define('GK_LIST_CAP', 1500);   // most rows one list page shows

if (!function_exists('gk_list_range')) {
    /**
     * Date range for long back-office lists (expenses, purchases, wastes, payments). Lists used to load
     * every row ever recorded; now they show the last 30 days unless another range is picked,
     * and at most GK_LIST_CAP rows. Reports cover any period.
     */
    function gk_list_range() {
        $CI =& get_instance();
        $ok = function ($d) { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false; };
        $from = $CI->input->get('from');
        $to = $CI->input->get('to');
        if (!$ok($to)) $to = date('Y-m-d');
        if (!$ok($from)) $from = date('Y-m-d', strtotime($to . ' -30 days'));
        if ($from > $to) list($from, $to) = array($to, $from);
        return array($from, $to);
    }
}

if (!function_exists('gk_outlet_rows_in_range')) {
    function gk_outlet_rows_in_range($table, $outlet_id) {
        $CI =& get_instance();
        list($from, $to) = gk_list_range();
        $rows = $CI->db->where('outlet_id', (int) $outlet_id)->where('del_status', 'Live')
            ->where('date >=', $from)->where('date <=', $to . ' 23:59:59')
            ->order_by('date', 'DESC')->order_by('id', 'DESC')->limit(GK_LIST_CAP + 1)->get($table)->result();
        $GLOBALS['gk_list_capped'] = count($rows) > GK_LIST_CAP;
        return array_slice($rows, 0, GK_LIST_CAP);
    }
}

if (!function_exists('gk_range_filter')) {
    /** Small "from / to" form shown above those lists. */
    function gk_range_filter() {
        list($from, $to) = gk_list_range();
        $q = function ($d) { return htmlspecialchars($d, ENT_QUOTES); };
        return '<form method="get" class="d-flex gap-2 align-items-center justify-content-end flex-wrap" style="margin:6px 0">'
            . '<label class="mb-0">From</label><input type="date" name="from" class="form-control" style="max-width:170px" value="' . $q($from) . '">'
            . '<label class="mb-0">To</label><input type="date" name="to" class="form-control" style="max-width:170px" value="' . $q($to) . '">'
            . '<button class="btn bg-blue-btn" type="submit">Show</button></form>'
            . (!empty($GLOBALS['gk_list_capped']) ? '<p class="text-end text-danger mb-1">Showing the newest ' . GK_LIST_CAP
                . ' records in these dates. Pick shorter dates to see older ones.</p>' : '');
    }
}

if (!function_exists('gk_onboarding_progress')) {
    /** Getting-started progress for the back office pill; same rules as App\Services\Onboarding (keep in step). */
    function gk_onboarding_progress($company_id) {
        $CI =& get_instance();
        $q = function ($sql) use ($CI, $company_id) { return (int) $CI->db->query($sql, array($company_id))->row()->n; };
        $ticked = array();
        foreach ($CI->db->query('SELECT step FROM gk_onboarding_steps WHERE company_id=?', array($company_id))->result() as $r) $ticked[$r->step] = 1;
        $done = array(
            'menu' => $q("SELECT COUNT(*) n FROM tbl_food_menus WHERE company_id=? AND del_status='Live'") > 0,
            'prices' => isset($ticked['prices']),
            'receipt' => isset($ticked['receipt']),
            'staff' => $q("SELECT COUNT(*) n FROM tbl_users WHERE company_id=? AND del_status='Live'") > 1,
            'sale' => $q('SELECT COUNT(*) n FROM (SELECT 1 FROM tbl_sales WHERE company_id=? LIMIT 1) x') > 0,
            'apps' => $q('SELECT COUNT(*) n FROM gk_api_tokens WHERE company_id=?') > 0 || isset($ticked['apps']),
        );
        $co = $CI->db->query("SELECT c.gk_business_type t, c.gk_goal g, c.gk_shop_logo l, c.gk_shop_cover v, p.gk_features f FROM tbl_companies c LEFT JOIN tbl_pricing_plans p ON p.id=c.plan_id WHERE c.id=?", array($company_id))->row();
        if ($co && in_array($co->g, array('online', 'both'), true)) {
            $done['online'] = $q("SELECT COUNT(*) n FROM tbl_outlets WHERE company_id=? AND del_status='Live' AND gk_wa_enabled=1") > 0;
            $done['look'] = $co->l || $co->v;
            $done['share'] = isset($ticked['share']);
        }
        if ($co && $co->g === 'online') {
            $done['order'] = $q('SELECT COUNT(*) n FROM (SELECT 1 FROM gk_wa_orders WHERE company_id=? LIMIT 1) x') > 0;
            foreach (array('receipt', 'staff', 'sale', 'apps') as $k) unset($done[$k], $ticked[$k]);
        }
        require_once FCPATH . '../resources/gk/plan_features.php';
        if ($co && !gk_plan_has($co->f, 'apps')) unset($done['apps']);
        if ($co && $co->t === 'retail' && gk_plan_has($co->f, 'm106')) {
            $done['stock'] = $q("SELECT COUNT(*) n FROM tbl_purchase p JOIN tbl_outlets o ON o.id=p.outlet_id WHERE o.company_id=? AND p.del_status='Live'") > 0;
        }
        if ($co && $co->t === 'hotel' && gk_plan_has($co->f, 'm900')) {
            $done['rooms'] = $q("SELECT COUNT(*) n FROM gk_rooms WHERE company_id=? AND del_status='Live'") > 0;
            $done['booking'] = $q('SELECT COUNT(*) n FROM (SELECT 1 FROM gk_bookings WHERE company_id=? LIMIT 1) x') > 0;
        }
        foreach (array('menu', 'staff', 'sale') as $k) { if (isset($ticked[$k])) $done[$k] = true; }
        return array('done' => count(array_filter($done)), 'total' => count($done));
    }
}

if (!function_exists('gk_default_printer_id')) {
    /**
     * The outlet's receipt printer, creating a browser-print one (80mm, prints through the
     * browser's print dialog, works with any printer the till computer has) when the outlet has
     * none. Counters fall back to it so a new till can print receipts and bills straight away.
     */
    function gk_default_printer_id($company_id, $outlet_id) {
        $CI =& get_instance();
        $company_id = (int) $company_id;
        $outlet_id = (int) $outlet_id;
        if (!$company_id || !$outlet_id) {
            return 0;
        }
        $owns = $CI->db->query("SELECT id FROM tbl_outlets WHERE id=? AND company_id=? AND del_status='Live'", array($outlet_id, $company_id))->row();
        if (!$owns) {
            return 0;
        }
        $row = $CI->db->query("SELECT id FROM tbl_printers WHERE company_id=? AND outlet_id=? AND del_status='Live' ORDER BY id LIMIT 1", array($company_id, $outlet_id))->row();
        if ($row) {
            return (int) $row->id;
        }
        $CI->db->insert('tbl_printers', array(
            'title' => 'Receipt printer (browser)', 'path' => '', 'type' => '', 'profile_' => '', 'characters_per_line' => null,
            'printer_ip_address' => '', 'printer_port' => '', 'ipvfour_address' => '', 'company_id' => $company_id, 'outlet_id' => $outlet_id,
            'printing_choice' => 'web_browser_popup', 'print_format' => '80mm', 'inv_qr_code_enable_status' => 'Disable',
            'open_cash_drawer_when_printing_invoice' => 'No', 'del_status' => 'Live',
        ));
        return (int) $CI->db->insert_id();
    }
}

if (!function_exists('gk_auto_open_register')) {
    /**
     * Opens the till without asking: when the user has no open register, it reuses one already
     * open on this outlet by the same user, or opens one on the outlet's first till with a zero
     * float for each payment method. Staff can still count a float later from Register details.
     * Sets the till and printer session data the POS needs, as Register::addBalance does.
     */
    function gk_auto_open_register() {
        $CI =& get_instance();
        $user_id = (int) $CI->session->userdata('user_id');
        $outlet_id = (int) $CI->session->userdata('outlet_id');
        $company_id = (int) $CI->session->userdata('company_id');
        if (!$user_id || !$outlet_id || !$company_id) {
            return false;
        }
        $counter_id = (int) $CI->session->userdata('counter_id');
        if ($counter_id && $CI->db->where(array('counter_id' => $counter_id, 'outlet_id' => $outlet_id, 'register_status' => 1))->count_all_results('tbl_register')) {
            return true;
        }
        $open = $CI->db->query("SELECT counter_id FROM tbl_register WHERE user_id=? AND outlet_id=? AND company_id=? AND register_status=1 ORDER BY id DESC LIMIT 1", array($user_id, $outlet_id, $company_id))->row();
        if ($open) {
            $counter_id = (int) $open->counter_id;
        } else {
            $counter = $CI->db->query("SELECT id FROM tbl_counters WHERE company_id=? AND outlet_id=? AND del_status='Live' ORDER BY id LIMIT 1", array($company_id, $outlet_id))->row();
            if ($counter) {
                $counter_id = (int) $counter->id;
            } else {
                $p = gk_default_printer_id($company_id, $outlet_id);
                $CI->db->insert('tbl_counters', array('name' => 'Main till', 'outlet_id' => (string) $outlet_id, 'invoice_printer_id' => $p, 'bill_printer_id' => $p,
                    'description' => '', 'added_date' => date('Y-m-d H:i:s'), 'user_id' => $user_id, 'company_id' => $company_id, 'del_status' => 'Live'));
                $counter_id = (int) $CI->db->insert_id();
            }
            $details = array();
            foreach ((array) getAllPaymentMethods(5) as $m) {
                $details[] = $m->id.'||'.$m->name.'||0';
            }
            $CI->db->insert('tbl_register', array(
                'opening_balance' => 0, 'closing_balance' => 0, 'counter_id' => $counter_id,
                'opening_balance_date_time' => date('Y-m-d H:i:s'), 'register_status' => 1,
                'user_id' => $user_id, 'outlet_id' => $outlet_id, 'company_id' => $company_id,
                'opening_details' => json_encode($details),
            ));
        }

        $counter = $CI->db->query("SELECT * FROM tbl_counters WHERE id=?", array($counter_id))->row();
        $p = array('counter_id' => $counter_id, 'counter_name' => $counter ? $counter->name : '');
        foreach (array('' => 'invoice_printer_id', '_bill' => 'bill_printer_id') as $sfx => $col) {
            $pid = $counter ? (int) $counter->$col : 0;
            if (!$pid && $counter) {
                $pid = gk_default_printer_id($company_id, $outlet_id);
            }
            $p[$sfx === '' ? 'printer_id' : 'bill_printer_id'] = $pid;
            $pr = $pid ? $CI->db->query("SELECT * FROM tbl_printers WHERE id=?", array($pid))->row() : null;
            if ($pr) {
                foreach (array('path', 'title', 'type', 'characters_per_line', 'printer_ip_address', 'printer_port', 'printing_choice', 'ipvfour_address', 'print_format', 'inv_qr_code_enable_status') as $f) {
                    $p[$f.$sfx] = $pr->$f;
                }
            }
        }
        $CI->session->set_userdata($p);
        return true;
    }
}

if (!function_exists('gk_opening_register')) {
    /** The till this user opened in the last 16 hours that has no opening cash yet, or null. */
    function gk_opening_register() {
        $CI =& get_instance();
        return $CI->db->query("SELECT id, opening_details FROM tbl_register WHERE user_id=? AND outlet_id=? AND company_id=? AND counter_id=? AND register_status=1
            AND COALESCE(opening_balance,0)=0 AND opening_balance_date_time>=? ORDER BY id DESC LIMIT 1", array((int) $CI->session->userdata('user_id'), (int) $CI->session->userdata('outlet_id'),
            (int) $CI->session->userdata('company_id'), (int) $CI->session->userdata('counter_id'), date('Y-m-d H:i:s', time() - 57600)))->row();
    }
}

if (!function_exists('gk_seed_role_templates')) {
    /** Gokatale: give a business the template roles it doesn't have yet; $only names the roles to look at (all when left out). */
    function gk_seed_role_templates($company_id, $only = null) {
        $company_id = (int) $company_id;
        if ($company_id <= 1) return 0;
        require_once FCPATH . '../resources/gk/role_templates.php';
        $CI =& get_instance();
        $access = $CI->db->query("SELECT id, parent_id, function_name FROM tbl_access")->result();
        $made = 0;
        foreach (gk_role_template_rows($access) as $role => $rows) {
            if ($only !== null && !in_array($role, $only, true)) continue;
            $exists = $CI->db->query("SELECT id FROM tbl_roles WHERE company_id=? AND role_name=? AND del_status='Live' LIMIT 1", array($company_id, $role))->row();
            if ($exists) continue;
            $CI->db->insert('tbl_roles', array('role_name' => $role, 'company_id' => $company_id, 'del_status' => 'Live'));
            $role_id = $CI->db->insert_id();
            $batch = array();
            foreach ($rows as $r) $batch[] = array('role_id' => $role_id, 'access_parent_id' => $r[0], 'access_child_id' => $r[1], 'del_status' => 'Live');
            if ($batch) $CI->db->insert_batch('tbl_role_access', $batch);
            $made++;
        }
        return $made;
    }
}

if (!function_exists('gk_ai_tag')) {
    /** Gokatale AI chat button for full-screen pages without the sidebar (POS, kitchen and waiter screens). */
    function gk_ai_tag($place = 'edge') {
        if (gk_setting('ai_assistant', '1') !== '1') return '';
        $f = FCPATH . '../public/assets/gokatale/gk-assistant.js';
        return '<script src="' . base_url('assets/gokatale/gk-assistant.js') . '?v=' . @filemtime($f) . '" data-assistant="' . htmlspecialchars(base_url('assistant'), ENT_QUOTES) . '" data-place="' . htmlspecialchars($place, ENT_QUOTES) . '" defer></script>';
    }
}
