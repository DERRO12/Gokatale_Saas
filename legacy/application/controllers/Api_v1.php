<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Gokatale POS public API, version 1. Used by the Windows till app and the mobile app.
 * JSON in, JSON out. Authenticate with  Authorization: Bearer <token>  from POST auth/login.
 * See docs/API.md for the full reference.
 */
class Api_v1 extends Cl_Controller {

    /** @var array resolved token context */
    private $ctx;

    public function __construct() {
        parent::__construct();
        $this->load->helper('gk');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Gokatale-Token');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        if ($this->input->method() === 'options') exit;
    }

    /* ------------------------------------------------------------------ plumbing */

    private function json($data, $code = 200) {
        $this->output->set_status_header($code)->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function fail($message, $code = 400, $extra = array()) {
        $this->json(array('ok' => false, 'error' => $message) + $extra, $code);
    }

    private function body() {
        static $b = null;
        if ($b === null) {
            $j = json_decode((string) file_get_contents('php://input'), true);
            $b = is_array($j) ? $j : $_POST;
        }
        return $b;
    }

    private function in($key, $default = null) {
        $b = $this->body();
        if (array_key_exists($key, $b)) return $b[$key];
        $g = $this->input->get($key);
        return $g !== null ? $g : $default;
    }

    private function auth() {
        $r = gk_api_resolve();
        if (isset($r['error'])) {
            $this->fail($r['error'], $r['code'], array_intersect_key($r, array('subscription' => 1, 'removed' => 1)));
            return false;
        }
        $this->ctx = $r;
        return true;
    }

    /** Outlet for this request: ?outlet_id= if the user may use it, else the token's outlet. */
    private function outlet_id() {
        $allowed = gk_user_outlet_ids($this->ctx['user']);
        $want = (int) $this->in('outlet_id', 0);
        if ($want && in_array($want, $allowed, true)) return $want;
        if ($this->ctx['outlet_id'] && in_array($this->ctx['outlet_id'], $allowed, true)) return $this->ctx['outlet_id'];
        return $allowed ? $allowed[0] : 0;
    }

    /** Front controller for api/v1/<path>. */
    public function route() {
        $segs = array_slice($this->uri->segment_array(), 2); // drop "api", "v1"
        $path = implode('/', $segs);
        $m = $this->input->method();
        $routes = array(
            'post auth/login' => 'auth_login',
            'post auth/logout' => 'auth_logout',
            'get me' => 'me',
            'get app/config' => 'app_config',
            'get app/update' => 'app_update',
            'post app/session' => 'app_session',
            'get announcements' => 'announcements',
            'get pos/bootstrap' => 'pos_bootstrap',
            'get pos/stock' => 'pos_stock',
            'get customers' => 'customers',
            'post customers' => 'customer_create',
            'get sales' => 'sales',
            'get reports/summary' => 'report_summary',
            'get support/tickets' => 'tickets',
            'post support/tickets' => 'ticket_create',
            'get subscription' => 'subscription',
        );
        if (isset($routes["$m $path"])) {
            $fn = $routes["$m $path"];
            $this->$fn();
            return;
        }
        if (preg_match('#^support/tickets/(\d+)$#', $path, $mm)) {
            $m === 'post' ? $this->ticket_reply((int) $mm[1]) : $this->ticket_show((int) $mm[1]);
            return;
        }
        $this->fail('Unknown endpoint: ' . strtoupper($m) . ' /api/v1/' . $path, 404);
    }

    /* ----------------------------------------------------------------------- auth */

    private function auth_login() {
        $email = strtolower(trim((string) $this->in('email', '')));
        $password = (string) $this->in('password', '');
        $code = strtolower(trim((string) $this->in('restaurant_code', '')));
        $pin = trim((string) $this->in('pin', ''));
        $user = null;
        $db = function ($sql, $v) { $q = $this->db->query($sql, $v); return is_object($q) ? $q->result_array() : array(); };
        $account = $email !== '' && $password !== '' ? 'e:' . $email : 'b:' . $code;
        if (gk_login_blocked($db, $account, gk_client_ip())) return $this->fail(GK_LOGIN_BLOCKED, 429);
        if ($email !== '' && $password !== '') {
            $this->load->model('Authentication_model');
            $user = $this->Authentication_model->userByPassword($email, $password);
        } elseif ($code !== '' && $pin !== '') {
            $c = $this->db->select('id')->where('slug', $code)->where('del_status', 'Live')->get('tbl_companies')->row();
            if ($c) $user = $this->db->where('company_id', $c->id)->where('login_pin', $pin)->where('del_status', 'Live')->get('tbl_users')->row();
        } else {
            return $this->fail('Send email and password, or restaurant_code and pin.', 422);
        }
        gk_login_note($db, $account, gk_client_ip(), (bool) $user);
        if (!$user || $user->active_status !== 'Active') {
            usleep(300000);
            return $this->fail('Wrong login details.', 401);
        }
        if ((int) $user->company_id === 1 && !(int) $user->is_super_admin) {
            return $this->fail('This account cannot use the apps.', 403);
        }
        if (gk_removed_business($user->company_id)) {
            return $this->fail('This business was removed from Gokatale. Please contact Gokatale support.', 403);
        }
        $company = $this->db->where('id', $user->company_id)->get('tbl_companies')->row();
        $sub = gk_subscription_state($company);
        if (!$sub['can_use']) {
            return $this->fail('Your subscription has ended. Please renew to continue.', 402, array('subscription' => $sub));
        }
        require_once FCPATH . '../resources/gk/plan_features.php';
        if (!empty($company->plan_id) && !gk_plan_has($this->db->select('gk_features')->where('id', (int) $company->plan_id)->get('tbl_pricing_plans')->row('gk_features'), 'apps')) {
            return $this->fail('The Windows and phone apps are not in your plan. Upgrade your plan to use them.', 403);
        }
        $outlets = gk_user_outlet_ids($user);
        $outlet_id = (int) $this->in('outlet_id', 0);
        if (!in_array($outlet_id, $outlets, true)) $outlet_id = $user->outlet_id && in_array((int) $user->outlet_id, $outlets, true) ? (int) $user->outlet_id : ($outlets ? $outlets[0] : 0);
        $token = gk_api_issue_token($user, $outlet_id, $this->in('device_name'), $this->in('device_type', 'web'), $this->in('app_version'));
        $this->db->where('id', $user->id)->update('tbl_users', array('last_login' => date('Y-m-d H:i:s')));
        $this->ctx = array('user' => $user, 'company' => $company, 'outlet_id' => $outlet_id, 'subscription' => $sub);
        $this->json(array('ok' => true, 'token' => $token, 'token_type' => 'Bearer') + $this->profile());
    }

    private function auth_logout() {
        $plain = gk_api_bearer();
        if ($plain !== '') {
            $this->db->where('token_hash', hash('sha256', $plain))->update('gk_api_tokens', array('revoked_at' => date('Y-m-d H:i:s')));
        }
        $this->json(array('ok' => true));
    }

    private function profile() {
        $u = $this->ctx['user'];
        $c = $this->ctx['company'];
        $outlets = $this->db->select('id, outlet_name, outlet_code, address, phone, email, has_kitchen')
            ->where_in('id', gk_user_outlet_ids($u) ?: array(0))->get('tbl_outlets')->result();
        return array(
            'user' => array('id' => (int) $u->id, 'name' => $u->full_name, 'email' => $u->email_address, 'phone' => $u->phone,
                'role' => $u->role, 'designation' => $u->designation, 'outlet_id' => (int) $this->ctx['outlet_id'], 'language' => $u->language),
            'restaurant' => array('id' => (int) $c->id, 'name' => $c->business_name, 'code' => $c->slug, 'currency' => $c->currency,
                'precision' => (int) $c->precision, 'timezone' => $c->zone_name, 'phone' => $c->phone, 'address' => $c->address),
            'outlets' => $outlets,
            'subscription' => $this->ctx['subscription'],
            // "function-parentId" strings, the same list the back office checks, so apps can hide what a role may not do.
            'permissions' => $u->role === 'Admin' ? array('*') : array_map(function ($r) { return $r->function_name . '-' . $r->parent_id; },
                $this->db->select('a.function_name, a.parent_id')->from('tbl_role_access ra')->join('tbl_access a', 'a.id = ra.access_child_id')
                    ->join('tbl_roles r', 'r.id = ra.role_id')->where('ra.role_id', (int) $u->role_id)->where('r.company_id', (int) $u->company_id)->get()->result()),
        );
    }

    private function me() {
        if (!$this->auth()) return;
        $this->json(array('ok' => true) + $this->profile());
    }

    private function subscription() {
        if (!$this->auth()) return;
        $c = $this->ctx['company'];
        $plan = $this->db->where('id', $c->plan_id)->get('tbl_pricing_plans')->row();
        $this->json(array('ok' => true, 'subscription' => $this->ctx['subscription'],
            'plan' => $plan ? array('id' => (int) $plan->id, 'name' => $plan->plan_name, 'monthly_price' => (float) $plan->monthly_cost,
                'max_outlets' => (int) $plan->number_of_maximum_outlets, 'max_users' => (int) $plan->number_of_maximum_users) : null,
            'billing_interval' => $c->billing_interval,
            'payment_instructions' => gk_setting('mobile_money_instructions')));
    }

    /* ----------------------------------------------------------------- app public */

    private function app_config() {
        $this->json(array('ok' => true, 'platform_name' => gk_setting('platform_name', 'Gokatale POS'),
            'support' => array('whatsapp' => gk_setting('support_whatsapp'), 'phone' => gk_setting('support_phone'), 'email' => gk_setting('support_email')),
            'currency' => gk_setting('currency', 'UGX'), 'server_time' => date('c')));
    }

    /**
     * Update check for the Windows till and the mobile apps (no login needed).
     * ?platform=windows|android|ios&version=2.7.0&device_id=...&channel=stable|beta
     * Staged rollout: each device falls in a fixed bucket 0-99 per version, and gets the version
     * when its bucket is below the release's rollout percent. Beta devices also see stable releases.
     */
    private function app_update() {
        $platform = in_array($this->in('platform'), array('windows', 'android', 'ios'), true) ? $this->in('platform') : 'windows';
        $current = preg_replace('/[^0-9.]/', '', (string) $this->in('version', '0')) ?: '0';
        $device = substr((string) $this->in('device_id', $this->input->ip_address()), 0, 100);
        $channels = $this->in('channel') === 'beta' ? array('stable', 'beta') : array('stable');
        $rows = $this->db->where('platform', $platform)->where_in('channel', $channels)->where('is_published', 1)
            ->order_by('version_code', 'DESC')->limit(10)->get('gk_app_releases')->result();
        $pick = null;
        foreach ($rows as $r) {
            if ((int) $r->rollout_percent >= 100 || (crc32($device . '|' . $r->version) % 100) < (int) $r->rollout_percent) { $pick = $r; break; }
        }
        // Too old to keep running? Judge by the newest release, even one this device isn't in the rollout for yet.
        $min = null;
        foreach ($rows as $r) if ($r->min_supported_version) { $min = $r->min_supported_version; break; }
        if (!$pick) return $this->json(array('ok' => true, 'update_available' => false, 'current' => $current));
        $available = version_compare($pick->version, $current, '>');
        $forced = $available && ($pick->is_mandatory || ($min && version_compare($current, $min, '<')));
        $this->json(array('ok' => true, 'update_available' => $available, 'mandatory' => (bool) $forced, 'current' => $current,
            'latest' => array('version' => $pick->version, 'channel' => $pick->channel, 'download_url' => (strpos($pick->download_url, '/') === 0 ? rtrim(base_url(), '/') . $pick->download_url : $pick->download_url),
                'sha256' => $pick->sha256, 'size' => $pick->file_size ? (int) $pick->file_size : null,
                'notes' => $pick->notes, 'published_at' => $pick->created_at)));
    }

    /**
     * One-time link that opens the website (back office, reports) in the app already signed in as the
     * app's user, on its outlet. Valid 2 minutes, once. (gk_impersonations row with reason 'app';
     * admin_user_id holds the outlet id for these rows.)
     */
    private function app_session() {
        if (!$this->auth()) return;
        $token = bin2hex(random_bytes(32));
        // Times from the database clock, the same clock app_login compares with.
        $this->db->query('INSERT INTO gk_impersonations (token_hash, admin_user_id, company_id, target_user_id, reason, ip, created_at, expires_at) VALUES (?, ?, ?, ?, \'app\', ?, NOW(), NOW() + INTERVAL 2 MINUTE)',
            array(hash('sha256', $token), $this->outlet_id(), (int) $this->ctx['company']->id, (int) $this->ctx['user']->id, $this->input->ip_address()));
        $this->json(array('ok' => true, 'url' => base_url('Authentication/app_login/' . $token)));
    }

    private function announcements() {
        if (!$this->auth()) return;
        $now = date('Y-m-d H:i:s');
        $rows = $this->db->select('id, title, body, level, starts_at, ends_at')->where('is_active', 1)
            ->group_start()->where('starts_at IS NULL', null, false)->or_where('starts_at <=', $now)->group_end()
            ->group_start()->where('ends_at IS NULL', null, false)->or_where('ends_at >=', $now)->group_end()
            ->order_by('id', 'DESC')->limit(10)->get('gk_announcements')->result();
        $this->json(array('ok' => true, 'announcements' => $rows));
    }

    /* ------------------------------------------------------------------------ POS */

    /** Everything a till needs to sell offline for one outlet. */
    private function pos_bootstrap() {
        if (!$this->auth()) return;
        $cid = (int) $this->ctx['company']->id;
        $oid = $this->outlet_id();
        if (!$oid) return $this->fail('This user has no outlet.', 403);
        $db = $this->db;

        $company = $db->select('id, business_name, short_name, address, phone, currency, currency_position, `precision`, zone_name, date_format, default_customer, default_waiter, default_payment,
            collect_tax, tax_title, tax_registration_no, tax_is_gst, tax_setting, tax_string, tax_type, invoice_footer, invoice_logo, is_rounding_enable, service_type, service_amount,
            take_away_service_charge, delivery_type, delivery_amount, print_format_invoice, print_format_bill, print_format_kot, printing_invoice, receipt_printer_invoice,
            printing_bill, receipt_printer_bill, printing_kot, receipt_printer_kot, print_kot_when_placing_order, open_cash_drawer_when_printing_invoice, split_bill,
            pre_or_post_payment, is_loyalty_enable, loyalty_rate, minimum_point_to_redeem, decimals_separator, thousands_separator, default_order_type, gk_business_type', false)
            ->where('id', $cid)->get('tbl_companies')->row();
        $outlet = $db->select('id, outlet_name, outlet_code, address, phone, email, default_waiter, food_menus, food_menu_prices, delivery_price, has_kitchen')
            ->where('id', $oid)->where('company_id', $cid)->get('tbl_outlets')->row();

        $menu_ids = array_values(array_filter(array_map('intval', explode(',', (string) $outlet->food_menus))));
        $menus = $db->select('id, code, name, alternative_name, category_id, description, sale_price, sale_price_take_away, sale_price_delivery, delivery_price,
                tax_information, tax_string, photo, veg_item, beverage_item, bar_item, parent_id, product_type, combo_ids, is_variation, show_online')
            ->where('company_id', $cid)->where('del_status', 'Live');
        if ($menu_ids) $menus->group_start()->where_in('id', $menu_ids)->or_where_in('parent_id', $menu_ids)->group_end();
        $menus = $menus->order_by('name')->get('tbl_food_menus')->result();

        $since = $this->in('customers_since');
        $cust = $db->select('id, name, phone, email, address, gst_number, default_discount, date_of_birth, added_date')->where('company_id', $cid)->where('del_status', 'Live');
        if ($since) $cust->where('added_date >=', $since);
        $customers = $cust->order_by('id', 'DESC')->limit(5000)->get('tbl_customers')->result();

        $this->json(array(
            'ok' => true,
            'generated_at' => date('c'),
            'company' => $company,
            'outlet' => $outlet,
            'categories' => $db->select('id, category_name, description, order_by, category_image')->where('company_id', $cid)->where('del_status', 'Live')->order_by('order_by')->get('tbl_food_menu_categories')->result(),
            'menus' => $menus,
            'modifiers' => $db->select('id, name, price, description, tax_information, tax_string')->where('company_id', $cid)->where('del_status', 'Live')->order_by('name')->get('tbl_modifiers')->result(),
            'menu_modifiers' => $db->select('modifier_id, food_menu_id')->where('company_id', $cid)->where('del_status', 'Live')->get('tbl_food_menus_modifiers')->result(),
            'kitchens' => $db->select('id, name, printer_id, print_server_url')->where('company_id', $cid)->where('outlet_id', $oid)->where('del_status', 'Live')->get('tbl_kitchens')->result(),
            'kitchen_categories' => $db->select('kitchen_id, cat_id')->where('outlet_id', $oid)->where('del_status', 'Live')->get('tbl_kitchen_categories')->result(),
            'printers' => $db->select('id, title, type, path, profile_, characters_per_line, printer_ip_address, printer_port, printing_choice, ipvfour_address, print_format, inv_qr_code_enable_status, open_cash_drawer_when_printing_invoice')
                ->where('company_id', $cid)->where('outlet_id', $oid)->where('del_status', 'Live')->get('tbl_printers')->result(),
            'areas' => $db->select('id, area_name')->where('outlet_id', $oid)->where('del_status', 'Live')->get('tbl_areas')->result(),
            'tables' => $db->select('id, name, area, table_type, sit_capacity, position, description')->where('company_id', $cid)->where('outlet_id', $oid)->where('del_status', 'Live')->order_by('name')->get('tbl_tables')->result(),
            'payment_methods' => $db->select('id, name, description, order_by')->where('company_id', $cid)->where('del_status', 'Live')->order_by('order_by')->get('tbl_payment_methods')->result(),
            'counters' => $db->select('id, name')->where('outlet_id', $oid)->where('del_status', 'Live')->get('tbl_counters')->result(),
            'denominations' => $db->select('id, amount')->where('company_id', $cid)->where('del_status', 'Live')->order_by('amount')->get('tbl_denominations')->result(),
            // may_discount: the "give discount" right of the person's role, which the till keeps to.
            'staff' => $db->query("SELECT u.id, u.full_name, u.designation, u.role, u.outlets, u.login_pin, IF(u.role='Admin' OR EXISTS (SELECT 1 FROM tbl_role_access ra JOIN tbl_access a ON a.id=ra.access_child_id
                WHERE ra.role_id=u.role_id AND (ra.del_status='Live' OR ra.del_status IS NULL) AND a.parent_id=73 AND a.function_name='pos_4'),1,0) may_discount
                FROM tbl_users u WHERE u.company_id=? AND u.del_status='Live' AND u.active_status='Active'", array($cid))->result(),
            'customers' => $customers,
            'stock' => $this->stock_left($cid, $oid),
        ));
    }

    /** What a shop's till shows on each item and keeps to while selling: {sell_zero, items: {id: [left, warn below]}}. */
    private function pos_stock() {
        if (!$this->auth()) return;
        $cid = (int) $this->ctx['company']->id;
        $oid = $this->outlet_id();
        $this->json(array('ok' => true, 'stock' => $this->stock_left($cid, $oid), 'version' => $this->catalog_version($cid, $oid)));
    }

    /** Changes when an item, price, customer, right or setting the till uses changes, so the till copies everything again only then. */
    private function catalog_version($cid, $oid) {
        $one = function ($table, $cols, $where) {
            $r = $this->db->query("SELECT COUNT(*) n, COALESCE(SUM(CRC32(CONCAT_WS('|', $cols))),0) c FROM $table WHERE $where")->row();
            return $r->n . '.' . $r->c;
        };
        $c = "company_id=".(int) $cid." AND del_status='Live'";
        $o = "outlet_id=" . (int) $oid . " AND del_status='Live'";
        return md5(implode(',', array(
            $one('tbl_companies', 'id, business_name, phone, address, currency, `precision`, currency_position, default_customer, default_payment, collect_tax, tax_title, tax_registration_no, tax_setting, tax_type, service_amount, take_away_service_charge, delivery_amount, invoice_footer, invoice_logo, is_rounding_enable, default_order_type, gk_business_type', "id=$cid"),
            $one('tbl_outlets', 'id, outlet_name, address, phone, food_menus, food_menu_prices, delivery_price', 'id=' . (int) $oid),
            $one('tbl_food_menus', 'id, code, name, alternative_name, category_id, sale_price, sale_price_take_away, sale_price_delivery, delivery_price, tax_information, photo, parent_id', $c),
            $one('tbl_food_menu_categories', 'id, category_name, order_by', $c), $one('tbl_modifiers', 'id, name, price, tax_information', $c), $one('tbl_food_menus_modifiers', 'modifier_id, food_menu_id', $c),
            $one('tbl_customers', 'id, name, phone', $c), $one('tbl_payment_methods', 'id, name, order_by', $c), $one('tbl_denominations', 'id, amount', $c), $one('tbl_tables', 'id, name, area', $c),
            $one('tbl_kitchens', 'id, name, printer_id', $o), $one('tbl_kitchen_categories', 'kitchen_id, cat_id', $o), $one('tbl_printers', 'id, title, path, printer_ip_address, printing_choice, print_format', $c), $one('tbl_counters', 'id, name', $o),
            $one('tbl_users', 'id, full_name, designation, role, role_id, outlets, login_pin, active_status', $c),
            $one('tbl_role_access', 'role_id, access_child_id', "(del_status='Live' OR del_status IS NULL) AND role_id IN (SELECT id FROM tbl_roles WHERE company_id=".(int) $cid.")"),
        )));
    }

    private function stock_left($cid, $oid) {
        $c = $this->db->select('gk_business_type, gk_sell_zero')->where('id', $cid)->get('tbl_companies')->row();
        if (!$oid || $c->gk_business_type !== 'retail') return null;
        require_once FCPATH . '../resources/gk/stock.php';
        $items = array();
        foreach ($this->db->query('SELECT s.* FROM (' . gk_stock_sql($cid, (int) $oid) . ') s JOIN tbl_food_menus m ON m.id=s.food_id AND COALESCE(m.is_variation,0)<>1')->result() as $r) $items[$r->food_id] = array((float) $r->stock_left, (float) $r->alert);
        return array('sell_zero' => (int) $c->gk_sell_zero === 1, 'items' => (object) $items);
    }

    private function customers() {
        if (!$this->auth()) return;
        $q = trim((string) $this->in('q', ''));
        $page = max(1, (int) $this->in('page', 1));
        $b = $this->db->select('id, name, phone, email, address, added_date')->where('company_id', $this->ctx['company']->id)->where('del_status', 'Live');
        if ($q !== '') $b->group_start()->like('name', $q)->or_like('phone', $q)->group_end();
        $rows = $b->order_by('id', 'DESC')->limit(50, ($page - 1) * 50)->get('tbl_customers')->result();
        $this->json(array('ok' => true, 'page' => $page, 'customers' => $rows));
    }

    private function customer_create() {
        if (!$this->auth()) return;
        $name = trim((string) $this->in('name', ''));
        $phone = trim((string) $this->in('phone', ''));
        if ($name === '') return $this->fail('Customer name is required.', 422);
        $cid = (int) $this->ctx['company']->id;
        if ($phone !== '') {
            $dup = $this->db->select('id')->where('company_id', $cid)->where('phone', $phone)->where('del_status', 'Live')->get('tbl_customers')->row();
            if ($dup) return $this->json(array('ok' => true, 'id' => (int) $dup->id, 'existing' => true));
        }
        $this->db->insert('tbl_customers', array('name' => substr($name, 0, 50), 'phone' => $phone, 'email' => (string) $this->in('email', ''),
            'address' => (string) $this->in('address', ''), 'pre_or_post_payment' => 'Post Payment', 'area_id' => 0,
            'user_id' => $this->ctx['user']->id, 'company_id' => $cid, 'del_status' => 'Live', 'added_date' => date('Y-m-d H:i:s')));
        $this->json(array('ok' => true, 'id' => (int) $this->db->insert_id(), 'existing' => false), 201);
    }

    /* -------------------------------------------------------------------- reports */

    private function sales() {
        if (!$this->auth()) return;
        if (!$this->can_see_reports()) return $this->fail('Your role does not include reports.', 403);
        $oid = $this->outlet_id();
        $from = $this->in('from', date('Y-m-d'));
        $to = $this->in('to', $from);
        $page = max(1, (int) $this->in('page', 1));
        $rows = $this->db->select('id, sale_no, sale_date, date_time, customer_id, order_type, total_items, sub_total, vat, total_discount_amount, total_payable, paid_amount, due_amount, payment_method_id, user_id, waiter_id, order_status')
            ->where('company_id', $this->ctx['company']->id)->where('outlet_id', $oid)->where('del_status', 'Live')
            ->where('sale_date >=', $from)->where('sale_date <=', $to)
            ->order_by('id', 'DESC')->limit(100, ($page - 1) * 100)->get('tbl_sales')->result();
        $this->json(array('ok' => true, 'outlet_id' => $oid, 'from' => $from, 'to' => $to, 'page' => $page, 'sales' => $rows));
    }

    /** Reports follow the restaurant's roles: admins, or roles given any report (main module 8). */
    private function can_see_reports() {
        $u = $this->ctx['user'];
        if ($u->role === 'Admin') return true;
        return $this->db->query("SELECT 1 FROM tbl_role_access ra JOIN tbl_access a ON a.id=ra.access_parent_id
            JOIN tbl_roles r ON r.id=ra.role_id WHERE ra.role_id=? AND r.company_id=? AND a.main_module_id=8 LIMIT 1",
            array((int) $u->role_id, (int) $u->company_id))->row() ? true : false;
    }

    /** Owner's day at a glance (for the mobile app). */
    private function report_summary() {
        if (!$this->auth()) return;
        if (!$this->can_see_reports()) return $this->fail('Your role does not include reports.', 403);
        $cid = (int) $this->ctx['company']->id;
        $date = $this->in('date', date('Y-m-d'));
        $outlet = (int) $this->in('outlet_id', 0);
        $allowed = gk_user_outlet_ids($this->ctx['user']);
        $ids = $outlet && in_array($outlet, $allowed, true) ? array($outlet) : ($allowed ?: array(0));

        $tot = $this->db->query("SELECT COUNT(*) orders, COALESCE(SUM(total_payable),0) sales, COALESCE(SUM(vat),0) tax,
                COALESCE(SUM(total_discount_amount),0) discounts, COALESCE(SUM(due_amount),0) due
            FROM tbl_sales WHERE company_id=? AND outlet_id IN ? AND sale_date=? AND del_status='Live' AND order_status=3", array($cid, $ids, $date))->row();
        $pay = $this->db->query("SELECT p.payment_name name, COALESCE(SUM(p.amount),0) amount FROM tbl_sale_payments p
            JOIN tbl_sales s ON s.id=p.sale_id WHERE s.company_id=? AND s.outlet_id IN ? AND s.sale_date=? AND s.del_status='Live'
            GROUP BY p.payment_name ORDER BY amount DESC", array($cid, $ids, $date))->result();
        $items = $this->db->query("SELECT d.menu_name name, SUM(d.qty) qty, SUM(d.menu_price_with_discount) amount FROM tbl_sales_details d
            JOIN tbl_sales s ON s.id=d.sales_id WHERE s.company_id=? AND s.outlet_id IN ? AND s.sale_date=? AND s.del_status='Live'
            GROUP BY d.menu_name ORDER BY qty DESC LIMIT 10", array($cid, $ids, $date))->result();
        $hours = $this->db->query("SELECT HOUR(date_time) h, COUNT(*) orders, COALESCE(SUM(total_payable),0) sales FROM tbl_sales
            WHERE company_id=? AND outlet_id IN ? AND sale_date=? AND del_status='Live' GROUP BY HOUR(date_time) ORDER BY h", array($cid, $ids, $date))->result();
        $this->json(array('ok' => true, 'date' => $date, 'outlets' => $ids, 'totals' => $tot, 'payments' => $pay, 'top_items' => $items, 'by_hour' => $hours));
    }

    /* -------------------------------------------------------------------- support */

    private function tickets() {
        if (!$this->auth()) return;
        $rows = $this->db->where('company_id', $this->ctx['company']->id)->order_by('id', 'DESC')->limit(50)->get('gk_support_tickets')->result();
        $this->json(array('ok' => true, 'tickets' => $rows, 'whatsapp' => gk_setting('support_whatsapp')));
    }

    private function ticket_create() {
        if (!$this->auth()) return;
        $subject = trim((string) $this->in('subject', ''));
        $body = trim((string) $this->in('message', ''));
        if ($subject === '' || $body === '') return $this->fail('Subject and message are required.', 422);
        $now = date('Y-m-d H:i:s');
        $this->db->insert('gk_support_tickets', array('company_id' => $this->ctx['company']->id, 'user_id' => $this->ctx['user']->id,
            'subject' => substr($subject, 0, 190), 'category' => substr((string) $this->in('category', 'general'), 0, 40),
            'priority' => in_array($this->in('priority'), array('low', 'normal', 'high', 'urgent'), true) ? $this->in('priority') : 'normal',
            'status' => 'open', 'last_reply_at' => $now, 'last_reply_by' => 'client', 'created_at' => $now));
        $id = $this->db->insert_id();
        $this->db->insert('gk_support_messages', array('ticket_id' => $id, 'company_id' => $this->ctx['company']->id, 'user_id' => $this->ctx['user']->id,
            'is_staff' => 0, 'body' => $body, 'created_at' => $now));
        $this->json(array('ok' => true, 'id' => (int) $id), 201);
    }

    private function ticket_row($id) {
        return $this->db->where('id', $id)->where('company_id', $this->ctx['company']->id)->get('gk_support_tickets')->row();
    }

    private function ticket_show($id) {
        if (!$this->auth()) return;
        $t = $this->ticket_row($id);
        if (!$t) return $this->fail('Ticket not found.', 404);
        $msgs = $this->db->select('id, is_staff, body, created_at')->where('ticket_id', $id)->order_by('id')->get('gk_support_messages')->result();
        $this->json(array('ok' => true, 'ticket' => $t, 'messages' => $msgs));
    }

    private function ticket_reply($id) {
        if (!$this->auth()) return;
        $t = $this->ticket_row($id);
        if (!$t) return $this->fail('Ticket not found.', 404);
        $body = trim((string) $this->in('message', ''));
        if ($body === '') return $this->fail('Message is required.', 422);
        $now = date('Y-m-d H:i:s');
        $this->db->insert('gk_support_messages', array('ticket_id' => $id, 'company_id' => $t->company_id, 'user_id' => $this->ctx['user']->id,
            'is_staff' => 0, 'body' => $body, 'created_at' => $now));
        $this->db->where('id', $id)->update('gk_support_tickets', array('status' => 'open', 'last_reply_at' => $now, 'last_reply_by' => 'client', 'updated_at' => $now));
        $this->json(array('ok' => true));
    }
}
