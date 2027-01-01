<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tiny, idempotent schema migrator for Gokatale POS.
 *
 * Each migration is a method named m<YYYYMMDD>_<n>_<name>. They run once, in name order,
 * and are recorded in gk_migrations. Helpers check information_schema first, so a
 * migration can be re-run safely against a database that already has part of it
 * (for example a live Restora database being upgraded in place).
 */
class Gk_migrator {

    /** @var CI_Controller */
    protected $CI;
    protected $db;
    protected $schema;

    public function __construct() {
        $this->CI =& get_instance();
        $this->db = $this->CI->db;
        $this->schema = $this->db->database;
    }

    public function run(callable $log = null) {
        $log = $log ?: function () {};
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_migrations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(120) NOT NULL,
            applied_at DATETIME NOT NULL,
            UNIQUE KEY uq_migration (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $done = array();
        foreach ($this->db->get('gk_migrations')->result() as $r) {
            $done[$r->migration] = true;
        }
        $methods = array_filter(get_class_methods($this), function ($m) { return preg_match('/^m\d{8}_\d+_/', $m); });
        sort($methods);
        $n = 0;
        foreach ($methods as $m) {
            if (isset($done[$m])) continue;
            $log("Migrating: $m");
            if ($this->$m() === false) { $log("Not finished, it is tried again at the next update: $m"); continue; }
            $this->db->insert('gk_migrations', array('migration' => $m, 'applied_at' => date('Y-m-d H:i:s')));
            $n++;
        }
        return $n;
    }

    /* ------------------------------------------------------------------ helpers */

    public function tableExists($table) {
        return (bool) $this->db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=? AND table_name=?", array($this->schema, $table))->row();
    }

    public function columnExists($table, $column) {
        return (bool) $this->db->query("SELECT 1 FROM information_schema.columns WHERE table_schema=? AND table_name=? AND column_name=?", array($this->schema, $table, $column))->row();
    }

    public function indexExists($table, $index) {
        return (bool) $this->db->query("SELECT 1 FROM information_schema.statistics WHERE table_schema=? AND table_name=? AND index_name=?", array($this->schema, $table, $index))->row();
    }

    protected function addColumn($table, $column, $definition) {
        if ($this->tableExists($table) && !$this->columnExists($table, $column)) {
            $this->db->query("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }

    /** Adds an index when the table and every column exist and the index name is free. */
    protected function addIndex($table, $name, array $columns, $unique = false) {
        if (!$this->tableExists($table) || $this->indexExists($table, $name)) return;
        foreach ($columns as $c) {
            $col = preg_replace('/\(\d+\)$/', '', $c);
            if (!$this->columnExists($table, $col)) return;
        }
        $cols = implode(',', array_map(function ($c) {
            return preg_match('/^(\w+)\((\d+)\)$/', $c, $m) ? "`{$m[1]}`({$m[2]})" : "`$c`";
        }, $columns));
        $this->db->query("ALTER TABLE `$table` ADD " . ($unique ? 'UNIQUE ' : '') . "INDEX `$name` ($cols)");
    }

    /* --------------------------------------------------------------- migrations */

    /** SaaS core: platform admins, tenant identity, subscriptions, API tokens. */
    public function m20261209_1_saas_core() {
        $this->addColumn('tbl_users', 'is_super_admin', "TINYINT(1) NOT NULL DEFAULT 0");
        $this->db->query("UPDATE tbl_users SET is_super_admin=1 WHERE id=1 AND company_id=1");

        // Restaurant identity and subscription state on the tenant row.
        $this->addColumn('tbl_companies', 'slug', "VARCHAR(60) NULL");
        $this->addColumn('tbl_companies', 'owner_name', "VARCHAR(100) NULL");
        $this->addColumn('tbl_companies', 'owner_email', "VARCHAR(100) NULL");
        $this->addColumn('tbl_companies', 'owner_phone', "VARCHAR(40) NULL");
        $this->addColumn('tbl_companies', 'country', "VARCHAR(60) NULL");
        $this->addColumn('tbl_companies', 'subscription_status', "VARCHAR(20) NOT NULL DEFAULT 'trial'");
        $this->addColumn('tbl_companies', 'subscription_ends_at', "DATE NULL");
        $this->addColumn('tbl_companies', 'billing_interval', "VARCHAR(10) NOT NULL DEFAULT 'monthly'");
        $this->addColumn('tbl_companies', 'last_activity_at', "DATETIME NULL");
        $this->db->query("UPDATE tbl_companies SET slug='gokatale-hq', subscription_status='platform' WHERE id=1 AND (slug IS NULL OR slug='')");
        $this->db->query("UPDATE tbl_companies SET slug=CONCAT('r', id) WHERE slug IS NULL OR slug=''");
        $this->addIndex('tbl_companies', 'uq_companies_slug', array('slug'), true);
        $this->addIndex('tbl_companies', 'idx_companies_sub', array('subscription_status', 'subscription_ends_at'));

        // Subscription payments reuse Restora's payment history table, with billing period details.
        $this->addColumn('tbl_payment_histories', 'plan_id', "INT NULL");
        $this->addColumn('tbl_payment_histories', 'period_start', "DATE NULL");
        $this->addColumn('tbl_payment_histories', 'period_end', "DATE NULL");
        $this->addColumn('tbl_payment_histories', 'method', "VARCHAR(30) NULL");
        $this->addColumn('tbl_payment_histories', 'status', "VARCHAR(20) NOT NULL DEFAULT 'paid'");
        $this->addColumn('tbl_payment_histories', 'currency', "VARCHAR(10) NULL");
        $this->addColumn('tbl_payment_histories', 'recorded_by', "INT NULL");
        $this->addColumn('tbl_payment_histories', 'created_at', "DATETIME NULL");
        $this->addIndex('tbl_payment_histories', 'idx_payhist_company', array('company_id', 'del_status', 'id'));
        $this->addIndex('tbl_payment_histories', 'idx_payhist_trans', array('trans_id'));

        $this->db->query("CREATE TABLE IF NOT EXISTS gk_api_tokens (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            user_id INT NOT NULL,
            outlet_id INT NULL,
            token_hash CHAR(64) NOT NULL,
            device_name VARCHAR(100) NULL,
            device_type VARCHAR(20) NULL COMMENT 'desktop, android, ios, web',
            app_version VARCHAR(30) NULL,
            ip_address VARCHAR(45) NULL,
            last_used_at DATETIME NULL,
            expires_at DATETIME NULL,
            revoked_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_token_hash (token_hash),
            KEY idx_tokens_company_user (company_id, user_id),
            KEY idx_tokens_revoked (revoked_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Idempotency for offline devices: a sale pushed twice must be stored once.
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_sync_receipts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            outlet_id INT NOT NULL,
            client_uid VARCHAR(64) NOT NULL,
            sale_id BIGINT NULL,
            sale_no VARCHAR(60) NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_sync_client (company_id, outlet_id, client_uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE IF NOT EXISTS gk_platform_settings (
            setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $defaults = array(
            'platform_name' => 'Gokatale POS',
            'support_whatsapp' => '',
            'support_email' => '',
            'support_phone' => '',
            'currency' => 'UGX',
            'default_trial_days' => '14',
            'grace_days' => '3',
            'signup_enabled' => '1',
        );
        foreach ($defaults as $k => $v) {
            $this->db->query("INSERT IGNORE INTO gk_platform_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW())", array($k, $v));
        }
    }

    /** Support desk and app update delivery. */
    public function m20261209_2_support_and_updates() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_support_tickets (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            user_id INT NULL,
            subject VARCHAR(190) NOT NULL,
            category VARCHAR(40) NOT NULL DEFAULT 'general',
            priority VARCHAR(10) NOT NULL DEFAULT 'normal',
            status VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open, pending, answered, closed',
            last_reply_at DATETIME NULL,
            last_reply_by VARCHAR(10) NULL COMMENT 'client or staff',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            KEY idx_tickets_company (company_id, status, id),
            KEY idx_tickets_status (status, last_reply_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE IF NOT EXISTS gk_support_messages (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ticket_id BIGINT UNSIGNED NOT NULL,
            company_id INT NOT NULL,
            user_id INT NULL,
            is_staff TINYINT(1) NOT NULL DEFAULT 0,
            body TEXT NOT NULL,
            attachment VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_msgs_ticket (ticket_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE IF NOT EXISTS gk_app_releases (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            platform VARCHAR(20) NOT NULL COMMENT 'windows, android, ios',
            channel VARCHAR(20) NOT NULL DEFAULT 'stable',
            version VARCHAR(30) NOT NULL,
            version_code INT NOT NULL DEFAULT 0,
            download_url VARCHAR(500) NOT NULL,
            sha256 CHAR(64) NULL,
            notes TEXT NULL,
            is_mandatory TINYINT(1) NOT NULL DEFAULT 0,
            min_supported_version VARCHAR(30) NULL,
            is_published TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_release (platform, channel, version),
            KEY idx_release_latest (platform, channel, is_published, version_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE IF NOT EXISTS gk_announcements (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(190) NOT NULL,
            body TEXT NULL,
            level VARCHAR(10) NOT NULL DEFAULT 'info',
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Gokatale branding inside the Restora back office (white label lives on company 1). */
    public function m20261209_4_branding() {
        $wl = array(
            'site_name' => 'Gokatale POS',
            'phone' => '',
            'email' => '',
            'footer_description' => 'Gokatale POS: point of sale, kitchen display, inventory and reports for restaurants.',
            'support_time' => 'Mon to Sat, 8am to 8pm EAT',
            'whatsapp_number' => '',
            'footer_address' => 'Kampala, Uganda',
            'footer_copy_right_text' => '© ' . date('Y') . ' Gokatale POS. All rights reserved.',
            'google_map' => '',
            'system_logo' => 'gokatale-logo.svg',
            'footer' => 'Gokatale POS',
            'favicon' => 'gokatale-icon.svg',
        );
        $web = array(
            'site_name' => 'Order online',
            'system_logo' => 'gokatale-logo.svg',
            'favicon' => 'gokatale-icon.svg',
            'footer' => 'Powered by Gokatale POS',
            'website_theme_color' => '#059669',
        );
        $this->db->query("UPDATE tbl_companies SET white_label=?, website_white_label=? WHERE id=1 OR white_label LIKE '%iRestora%'",
            array(json_encode($wl), json_encode($web)));
    }

    /**
     * Removes the vendor's demo data from the platform company (which new restaurants are
     * cloned from): demo payment gateway keys, SMS and SMTP credentials, fake testimonials and
     * stats, Indian GST tax fields and the demo website content. Sets Uganda-friendly defaults.
     */
    public function m20261209_5_clean_platform_defaults() {
        $clean = array(
            'payment_settings' => '{}',
            'sms_setting_check' => 'No',
            'sms_enable_status' => 0,
            'sms_details' => '{}',
            'smtp_enable_status' => 0,
            'smtp_details' => '{}',
            'email_settings' => '{"enable_status":"0"}',
            'whatsapp_share_number' => '',
            'whatsapp_settings' => null,
            'invoice_logo' => '',
            'collect_tax' => 'No',
            'tax_title' => 'VAT',
            'tax_registration_no' => '',
            'tax_is_gst' => 'No',
            'state_code' => '',
            'tax_setting' => '[{"id":"1","tax":"VAT","tax_rate":"18"}]',
            'tax_string' => 'VAT:',
            'customer_reviewers' => '[]',
            'counter_details' => '{}',
            'social_link_details' => '{}',
            'social_media' => '{}',
            'google_map' => '',
            'contact_us_des' => '',
            'about_us' => '{}',
            'main_banner_section' => '{}',
            'service_section' => '{}',
            'facebook_app_id' => '',
            'facebook_app_secret' => '',
            'google_client_id' => '',
            'google_client_secret_key' => '',
            'administrator_email' => '',
            'print_server_url_invoice' => '',
            'print_server_url_bill' => '',
            'print_server_url_kot' => '',
            'receipt_printer_invoice' => null,
            'receipt_printer_bill' => null,
            'receipt_printer_kot' => null,
            'invoice_footer' => 'Thank you for dining with us!',
            'date_format' => 'd/m/Y',
            'currency_position' => 'Before Amount',
            'short_name' => 'Gokatale',
        );
        foreach ($clean as $col => $v) {
            if (!$this->columnExists('tbl_companies', $col)) unset($clean[$col]);
        }
        $this->db->where('id', 1)->update('tbl_companies', $clean);
        // Restaurants created before this cleanup inherited the same demo credentials.
        $demo = array('payment_settings', 'sms_details', 'smtp_details', 'email_settings', 'facebook_app_secret', 'google_client_secret_key', 'customer_reviewers', 'counter_details');
        $this->db->query("UPDATE tbl_companies SET " . implode(', ', array_map(function ($c) { return "`$c`=?"; }, $demo)) .
            " WHERE id>1 AND email_settings LIKE '%doorsoft%'", array_map(function ($c) use ($clean) { return isset($clean[$c]) ? $clean[$c] : ''; }, $demo));
    }

    /**
     * Indexes for large tenants. Every hot query filters by tenant (company_id / outlet_id)
     * and a date, so composite indexes lead with the tenant column, then the date.
     */
    public function m20261209_3_scale_indexes() {
        $this->addIndex('tbl_users', 'idx_users_email', array('email_address', 'del_status'));
        $this->addIndex('tbl_users', 'idx_users_company', array('company_id', 'del_status'));
        $this->addIndex('tbl_users', 'idx_users_company_pin', array('company_id', 'login_pin'));
        $this->addIndex('tbl_outlets', 'idx_outlets_company', array('company_id', 'del_status'));

        $this->addIndex('tbl_sales', 'idx_sales_company_outlet_date', array('company_id', 'outlet_id', 'sale_date'));
        $this->addIndex('tbl_sales', 'idx_sales_outlet_date', array('outlet_id', 'sale_date', 'del_status'));
        $this->addIndex('tbl_sales', 'idx_sales_random_code', array('outlet_id', 'random_code'));
        $this->addIndex('tbl_sales_details', 'idx_sd_sales', array('sales_id'));
        $this->addIndex('tbl_sales_details', 'idx_sd_outlet_menu', array('outlet_id', 'food_menu_id'));
        $this->addIndex('tbl_sales_details_modifiers', 'idx_sdm_sales', array('sales_id'));
        $this->addIndex('tbl_sale_payments', 'idx_sp_sale', array('sale_id'));
        $this->addIndex('tbl_sale_payments', 'idx_sp_outlet_date', array('outlet_id', 'date'));
        $this->addIndex('tbl_sale_consumptions', 'idx_sc_sale', array('sale_id'));
        $this->addIndex('tbl_sale_consumptions_of_menus', 'idx_scm_cons', array('sale_consumption_id'));
        $this->addIndex('tbl_sale_consumptions_of_menus', 'idx_scm_outlet', array('outlet_id', 'ingredient_id'));
        $this->addIndex('tbl_orders_table', 'idx_ot_sale', array('sale_id'));
        $this->addIndex('tbl_customers', 'idx_customers_company_phone', array('company_id', 'phone'));
        $this->addIndex('tbl_food_menus', 'idx_menus_company', array('company_id', 'del_status'));
        $this->addIndex('tbl_food_menu_categories', 'idx_cats_company', array('company_id', 'del_status'));
        $this->addIndex('tbl_ingredients', 'idx_ingr_company', array('company_id', 'del_status'));
        $this->addIndex('tbl_audit_logs', 'idx_audit_outlet_date', array('outlet_id', 'date'));
        $this->addIndex('tbl_expenses', 'idx_exp_outlet_date', array('outlet_id', 'date'));
        $this->addIndex('tbl_purchase', 'idx_pur_outlet_date', array('outlet_id', 'date'));
        $this->addIndex('tbl_attendance', 'idx_att_company_date', array('company_id', 'date'));
        $this->addIndex('tbl_register', 'idx_reg_outlet_user', array('outlet_id', 'user_id'));
    }

    /** App auto-update: file size, staged rollout and beta channel. */
    public function m20261209_6_release_rollout() {
        $this->addColumn('gk_app_releases', 'file_size', 'BIGINT UNSIGNED NULL AFTER sha256');
        $this->addColumn('gk_app_releases', 'rollout_percent', 'TINYINT UNSIGNED NOT NULL DEFAULT 100 AFTER is_mandatory');
        $this->addColumn('gk_app_releases', 'source', "VARCHAR(20) NOT NULL DEFAULT 'link' AFTER download_url");
    }
    /** Busy days: index the tables every till hits on each order, and give sessions their primary key. */
    public function m20261209_7_busy_day_indexes() {
        // CodeIgniter looks sessions up by id on every request; without a key that is a full scan.
        $pk = $this->db->query("SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'tbl_sessions' AND index_name = 'PRIMARY'")->row();
        if (!$pk) {
            $this->db->query("DELETE FROM tbl_sessions WHERE `timestamp` < UNIX_TIMESTAMP() - 86400");
            $this->db->query("ALTER IGNORE TABLE tbl_sessions ADD PRIMARY KEY (id)");
        }
        $this->addIndex('tbl_kitchen_sales_details', 'idx_ksd_sale', array('sales_id'));
        $this->addIndex('tbl_kitchen_sales_details', 'idx_ksd_outlet_status', array('outlet_id', 'cooking_status'));
        $this->addIndex('tbl_kitchen_sales_details_modifiers', 'idx_ksdm_detail', array('sales_details_id'));
        $this->addIndex('tbl_kitchen_sales_details_modifiers', 'idx_ksdm_sale', array('sales_id'));
        $this->addIndex('tbl_sales_details_modifiers', 'idx_sdm_detail', array('sales_details_id'));
        $this->addIndex('tbl_purchase_ingredients', 'idx_pi_purchase', array('purchase_id'));
        $this->addIndex('tbl_purchase_ingredients', 'idx_pi_outlet_ing', array('outlet_id', 'ingredient_id'));
        $this->addIndex('tbl_running_order_tables', 'idx_rot_outlet_sale', array('outlet_id', 'sale_no'));
        $this->addIndex('tbl_running_order_tables', 'idx_rot_table', array('table_id'));
        $this->addIndex('tbl_notifications', 'idx_notif_outlet', array('outlet_id', 'push_status'));
        $this->addIndex('tbl_supplier_payments', 'idx_sp_outlet_date', array('outlet_id', 'date'));
        $this->addIndex('tbl_supplier_payments', 'idx_sp_supplier', array('supplier_id'));
        $this->addIndex('tbl_wastes', 'idx_waste_outlet_date', array('outlet_id', 'date'));
        $this->addIndex('tbl_waste_ingredients', 'idx_wi_waste', array('waste_id'));
        $this->addIndex('tbl_purchase', 'idx_pur_supplier', array('supplier_id'));
        $this->addIndex('tbl_user_sessions', 'idx_us_user_status', array('user_id', 'status'));
        $this->addIndex('tbl_user_sessions', 'idx_us_company_login', array('company_id', 'login_at'));
    }
    /** Super admin "log in as owner": one-time hand-off tokens, kept as an audit trail. */
    public function m20261209_8_impersonation() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_impersonations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            token_hash CHAR(64) NOT NULL,
            admin_user_id INT NOT NULL,
            company_id INT NOT NULL,
            target_user_id INT NOT NULL,
            reason VARCHAR(255) NULL,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            UNIQUE KEY uq_imp_token (token_hash),
            KEY idx_imp_company (company_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    /** Getting-started checklist: steps an owner ticked off by hand (the rest are detected). */
    public function m20261209_9_onboarding() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_onboarding_steps (
            company_id INT NOT NULL,
            step VARCHAR(40) NOT NULL,
            done_at DATETIME NOT NULL,
            PRIMARY KEY (company_id, step)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    /** Emails and SMS sent by the platform to restaurants (news, reminders, welcome), one row per recipient. */
    public function m20261209_10_messages() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_messages (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            batch_id CHAR(26) NULL,
            company_id INT NULL,
            channel VARCHAR(10) NOT NULL,
            recipient VARCHAR(150) NOT NULL,
            subject VARCHAR(200) NULL,
            body TEXT NOT NULL,
            kind VARCHAR(30) NOT NULL DEFAULT 'broadcast',
            status VARCHAR(10) NOT NULL,
            error VARCHAR(255) NULL,
            cost DECIMAL(10,2) NULL,
            provider_ref VARCHAR(80) NULL,
            sent_by INT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_msg_company (company_id, created_at),
            KEY idx_msg_batch (batch_id),
            KEY idx_msg_kind (kind, company_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    /** Activate / deactivate clients: why and when an account was switched off, and a history. */
    public function m20261209_11_account_status() {
        $cols = array_column($this->db->query("SHOW COLUMNS FROM tbl_companies")->result_array(), "Field");
        if (!in_array("gk_suspended_at", $cols)) {
            $this->db->query("ALTER TABLE tbl_companies ADD gk_suspended_at DATETIME NULL, ADD gk_suspend_reason VARCHAR(255) NULL, ADD gk_status_before_suspend VARCHAR(20) NULL");
        }
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_account_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            action VARCHAR(20) NOT NULL,
            reason VARCHAR(255) NULL,
            admin_user_id INT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_acc_company (company_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Every outlet gets a browser receipt printer, and tills saved without printers use it. */
    public function m20261209_12_default_printers() {
        $CI =& get_instance();
        $CI->load->helper('gk');
        $outlets = $this->db->query("SELECT id, company_id FROM tbl_outlets WHERE del_status='Live' AND company_id > 1")->result();
        foreach ($outlets as $o) {
            $p = gk_default_printer_id($o->company_id, $o->id);
            if ($p) {
                $this->db->query("UPDATE tbl_counters SET invoice_printer_id=? WHERE company_id=? AND outlet_id=? AND (invoice_printer_id IS NULL OR invoice_printer_id=0)", array($p, $o->company_id, $o->id));
                $this->db->query("UPDATE tbl_counters SET bill_printer_id=? WHERE company_id=? AND outlet_id=? AND (bill_printer_id IS NULL OR bill_printer_id=0)", array($p, $o->company_id, $o->id));
            }
        }
    }
    /** Every outlet gets a "Main till" counter if it has none, so the register can open at once. */
    public function m20261209_13_default_counters() {
        $CI =& get_instance();
        $CI->load->helper('gk');
        $outlets = $this->db->query("SELECT o.id, o.company_id, (SELECT u.id FROM tbl_users u WHERE u.company_id=o.company_id AND u.del_status='Live' ORDER BY u.id LIMIT 1) user_id
            FROM tbl_outlets o WHERE o.del_status='Live' AND o.company_id > 1
            AND NOT EXISTS (SELECT 1 FROM tbl_counters c WHERE c.outlet_id=o.id AND c.company_id=o.company_id AND c.del_status='Live')")->result();
        foreach ($outlets as $o) {
            $p = gk_default_printer_id($o->company_id, $o->id);
            $this->db->insert('tbl_counters', array('name' => 'Main till', 'outlet_id' => (string) $o->id, 'invoice_printer_id' => $p, 'bill_printer_id' => $p,
                'description' => '', 'added_date' => date('Y-m-d H:i:s'), 'user_id' => $o->user_id, 'company_id' => $o->company_id, 'del_status' => 'Live'));
        }
    }
    /** Every restaurant gets the template roles: Admin, Manager, Cashier and Accountant. */
    public function m20261209_14_role_templates() {
        $CI =& get_instance();
        $CI->load->helper('gk');
        foreach ($this->db->query("SELECT id FROM tbl_companies WHERE id > 1 AND del_status='Live'")->result() as $c) {
            gk_seed_role_templates($c->id);
        }
    }

    /** Each user sees the welcome tour of everything they can use once, on their first login. */
    public function m20261210_1_welcome_tour() {
        $this->addColumn('tbl_users', 'gk_welcome_seen', "TINYINT(1) NOT NULL DEFAULT 0");
    }

    /** Website hero slides managed in Super admin, Website. */
    public function m20261210_2_site_slides() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_site_slides (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(160) NOT NULL,
            subtitle VARCHAR(400) NULL,
            image_path VARCHAR(255) NULL,
            btn1_label VARCHAR(40) NULL, btn1_url VARCHAR(255) NULL,
            btn2_label VARCHAR(40) NULL, btn2_url VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            KEY idx_slides (is_active, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Kind of business (restaurant, cafe, bar, retail ...). Retail shops get direct billing and shop-only menus. */
    public function m20261210_3_business_type() {
        $this->addColumn('tbl_companies', 'gk_business_type', "VARCHAR(30) NOT NULL DEFAULT 'restaurant'");
    }

    /** Features each plan includes (JSON list of keys from resources/gk/plan_features.php); NULL = all. */
    public function m20261210_4_plan_features() {
        $this->addColumn('tbl_pricing_plans', 'gk_features', "TEXT NULL");
    }

    /** Each outlet can be a different kind of business (a restaurant company can open a supermarket). NULL = the company's type. */
    public function m20261210_5_outlet_business_type() {
        $this->addColumn('tbl_outlets', 'gk_business_type', "VARCHAR(30) NULL");
    }

    /** Referrals: who invited a business, and whether the inviter got its free month. */
    public function m20261211_2_referrals() {
        $this->addColumn('tbl_companies', 'gk_referred_by', "INT NULL");
        $this->addColumn('tbl_companies', 'gk_referral_rewarded', "TINYINT(1) NOT NULL DEFAULT 0");
    }

    /** The owner's end-of-day summary can be switched off per business. */
    public function m20261211_3_daily_summary() {
        $this->addColumn('tbl_companies', 'gk_daily_summary', "TINYINT(1) NOT NULL DEFAULT 1");
    }

    /** WhatsApp ordering: per-outlet switch and number, and the orders customers send. */
    public function m20261211_1_whatsapp_orders() {
        $this->addColumn('tbl_outlets', 'gk_wa_enabled', "TINYINT(1) NOT NULL DEFAULT 0");
        $this->addColumn('tbl_outlets', 'gk_wa_number', "VARCHAR(30) NULL");
        $this->addColumn('tbl_outlets', 'gk_wa_delivery', "TINYINT(1) NOT NULL DEFAULT 1");
        $this->addColumn('tbl_outlets', 'gk_wa_delivery_fee', "DECIMAL(14,2) NOT NULL DEFAULT 0");
        $this->addColumn('tbl_outlets', 'gk_wa_note', "VARCHAR(255) NULL");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_wa_orders (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            outlet_id INT NOT NULL,
            customer_id INT NULL,
            customer_name VARCHAR(120) NOT NULL,
            customer_phone VARCHAR(30) NOT NULL,
            type VARCHAR(10) NOT NULL DEFAULT 'pickup' COMMENT 'pickup or delivery',
            address VARCHAR(255) NULL,
            note VARCHAR(500) NULL,
            items TEXT NOT NULL COMMENT 'JSON list of id, name, qty, price',
            subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
            delivery_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
            total DECIMAL(14,2) NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'new' COMMENT 'new, accepted, ready, done, cancelled',
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            KEY idx_wa_outlet (outlet_id, status, id),
            KEY idx_wa_company (company_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Clean-up: Restora's OAuth tables are not used by any code (Gokatale apps use gk_api_tokens). Only empty ones are dropped. */
    public function m20261212_1_drop_unused_oauth() {
        foreach (array('oauth_access_tokens', 'oauth_authorization_codes', 'oauth_clients', 'oauth_jwt', 'oauth_refresh_tokens', 'oauth_scopes', 'oauth_users') as $t) {
            if (!$this->db->table_exists($t)) continue;
            if ((int) $this->db->query("SELECT COUNT(*) AS n FROM `$t`")->row()->n === 0) $this->db->query("DROP TABLE `$t`");
        }
    }

    /** Free plan to win new users: no end date, one outlet, the till, kitchen and basic reports. Admins can change it in Super admin > Plans. */
    public function m20261213_1_free_plan() {
        if ($this->db->where('monthly_cost', 0)->where('del_status', 'Live')->count_all_results('tbl_pricing_plans') > 0) return;
        $features = array('m1', 'm98', 'm104', 'm123', 'm151', 'm249', 'm234', 'm229', 'm223', 'm161', 'm314', 'm165', 'm163',
            'm291', 'm285', 'm6', 'm67', 'm353', 'm280', 'm260', 'm265', 'm52', 'm55');
        $this->db->insert('tbl_pricing_plans', array(
            'plan_name' => 'Free', 'monthly_cost' => 0, 'price_for_month2' => 0,
            'number_of_maximum_users' => 2, 'number_of_maximum_outlets' => 1, 'number_of_maximum_invoices' => 1000,
            'trail_days' => 0, 'free_trial_status' => 'No', 'is_recommended' => 'No',
            'description' => 'Till with tables and kitchen tickets, Menu and customers, Daily summary and Z report, No card needed',
            'gk_features' => json_encode($features), 'price_interval' => 'monthly', 'payment_type' => 1,
            'link_for_paypal' => '', 'link_for_stripe' => '', 'del_status' => 'Live',
        ));
    }

    /** Accounting: chart of accounts and manual entries. POS sales, purchases, expenses and payments are read from their own tables. */
    public function m20261213_2_accounting() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_acc_accounts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            code VARCHAR(20) NOT NULL DEFAULT '',
            name VARCHAR(120) NOT NULL,
            type ENUM('asset','liability','equity','income','expense') NOT NULL,
            is_money TINYINT(1) NOT NULL DEFAULT 0,
            payment_method_id INT NULL,
            system_key VARCHAR(40) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NULL,
            UNIQUE KEY uq_acc_key (company_id, system_key),
            KEY idx_acc_company (company_id, type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_acc_entries (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            outlet_id INT NULL,
            entry_date DATE NOT NULL,
            kind VARCHAR(20) NOT NULL,
            reference VARCHAR(60) NOT NULL DEFAULT '',
            party VARCHAR(120) NOT NULL DEFAULT '',
            description VARCHAR(255) NOT NULL DEFAULT '',
            user_id INT NULL,
            created_at DATETIME NULL,
            del_status VARCHAR(10) NOT NULL DEFAULT 'Live',
            KEY idx_acc_entry (company_id, entry_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_acc_lines (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            entry_id INT UNSIGNED NOT NULL,
            account_id INT UNSIGNED NOT NULL,
            debit DECIMAL(16,2) NOT NULL DEFAULT 0,
            credit DECIMAL(16,2) NOT NULL DEFAULT 0,
            KEY idx_acc_line_entry (entry_id),
            KEY idx_acc_line_account (account_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Quotations and invoices: documents for customers outside the till, with payments on invoices. */
    public function m20261213_3_quotes_invoices() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_docs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            outlet_id INT NULL,
            kind ENUM('quote','invoice') NOT NULL,
            number VARCHAR(30) NOT NULL,
            doc_date DATE NOT NULL,
            due_date DATE NULL,
            customer_id INT NULL,
            customer_name VARCHAR(120) NOT NULL DEFAULT '',
            customer_phone VARCHAR(40) NOT NULL DEFAULT '',
            customer_address VARCHAR(255) NOT NULL DEFAULT '',
            notes TEXT NULL,
            subtotal DECIMAL(16,2) NOT NULL DEFAULT 0,
            discount DECIMAL(16,2) NOT NULL DEFAULT 0,
            tax_percent DECIMAL(6,2) NOT NULL DEFAULT 0,
            tax DECIMAL(16,2) NOT NULL DEFAULT 0,
            total DECIMAL(16,2) NOT NULL DEFAULT 0,
            paid DECIMAL(16,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            from_doc_id INT UNSIGNED NULL,
            user_id INT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            del_status VARCHAR(10) NOT NULL DEFAULT 'Live',
            KEY idx_docs (company_id, kind, doc_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_doc_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            doc_id INT UNSIGNED NOT NULL,
            food_menu_id INT NULL,
            name VARCHAR(190) NOT NULL,
            qty DECIMAL(12,3) NOT NULL DEFAULT 1,
            price DECIMAL(16,2) NOT NULL DEFAULT 0,
            total DECIMAL(16,2) NOT NULL DEFAULT 0,
            KEY idx_doc_items (doc_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_doc_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            doc_id INT UNSIGNED NOT NULL,
            company_id INT NOT NULL,
            pay_date DATE NOT NULL,
            amount DECIMAL(16,2) NOT NULL,
            payment_method_id INT NULL,
            note VARCHAR(190) NOT NULL DEFAULT '',
            user_id INT NULL,
            created_at DATETIME NULL,
            del_status VARCHAR(10) NOT NULL DEFAULT 'Live',
            KEY idx_doc_pay (company_id, pay_date),
            KEY idx_doc_pay_doc (doc_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Blog on the website: articles written in the super admin panel; starter articles come from database/blog/*.md. */
    public function m20261214_1_blog() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_blog_posts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(160) NOT NULL,
            title VARCHAR(190) NOT NULL,
            excerpt VARCHAR(400) NOT NULL DEFAULT '',
            body MEDIUMTEXT NOT NULL,
            cover VARCHAR(255) NULL,
            tag VARCHAR(60) NOT NULL DEFAULT '',
            author VARCHAR(80) NOT NULL DEFAULT '',
            is_published TINYINT(1) NOT NULL DEFAULT 1,
            published_at DATETIME NULL,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_blog_slug (slug),
            KEY idx_blog_pub (is_published, published_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if ($this->db->count_all_results('gk_blog_posts') > 0) return;
        $files = glob(FCPATH . '../database/blog/*.md') ?: array();
        sort($files);
        $day = 0;
        foreach ($files as $file) {
            $raw = file_get_contents($file);
            if (!preg_match('/^---\s*\n(.*?)\n---\s*\n(.*)$/s', $raw, $m)) continue;
            $meta = array();
            foreach (explode("\n", $m[1]) as $line) {
                if (strpos($line, ':') !== false) { list($k, $v) = explode(':', $line, 2); $meta[trim($k)] = trim($v); }
            }
            $when = date('Y-m-d H:i:s', strtotime('-' . (count($files) - $day++) * 3 . ' days 09:00'));
            $this->db->insert('gk_blog_posts', array(
                'slug' => preg_replace('/^\d+-/', '', basename($file, '.md')),
                'title' => isset($meta['title']) ? $meta['title'] : basename($file, '.md'),
                'excerpt' => isset($meta['excerpt']) ? $meta['excerpt'] : '',
                'tag' => isset($meta['tag']) ? $meta['tag'] : '',
                'author' => 'Gokatale team',
                'body' => trim($m[2]),
                'is_published' => 1, 'published_at' => $when, 'created_at' => $when, 'updated_at' => $when,
            ));
        }
    }

    /**
     * App versions: the old RojeyPOS Windows app is not Gokatale, so its release rows are hidden. The Android app
     * is small enough to ship with the code (public/downloads), so its latest version is published here.
     * The Windows installer (about 90 MB) is uploaded in Super admin > App releases.
     */
    public function m20261214_2_app_versions() {
        if (!$this->tableExists('gk_app_releases')) return;
        $this->db->like('download_url', 'rojey-desktop')->update('gk_app_releases', array('is_published' => 0));
        $this->db->like('download_url', 'RojeyPOS')->update('gk_app_releases', array('is_published' => 0));
        $apk = FCPATH . '../public/downloads/Gokatale-POS-1.2.0.apk';
        if (is_file($apk) && !$this->db->where('platform', 'android')->where('version', '1.2.0')->count_all_results('gk_app_releases')) {
            $this->db->insert('gk_app_releases', array(
                'platform' => 'android', 'channel' => 'stable', 'version' => '1.2.0', 'version_code' => 3,
                'download_url' => '/downloads/Gokatale-POS-1.2.0.apk', 'source' => 'link',
                'sha256' => hash_file('sha256', $apk), 'file_size' => filesize($apk),
                'notes' => "Fits every phone and tablet size.\nSeveral printers per kitchen; each kitchen ticket prints automatically at its own kitchen.\nUses the network printer set for the kitchen on the website.\nGokatale AI help button.",
                'is_mandatory' => 0, 'rollout_percent' => 100, 'is_published' => 1, 'created_at' => date('Y-m-d H:i:s'),
            ));
        }
    }

    /** Gokatale AI settings get their defaults written down, so the super admin sees them. */
    public function m20261214_3_ai_defaults() {
        if (!$this->tableExists('gk_platform_settings')) return;
        foreach (array('ai_assistant' => '1', 'ai_daily_limit' => '40', 'ai_site' => '1', 'ai_site_visitor_limit' => '10', 'ai_site_daily_limit' => '300') as $k => $v) {
            if (!$this->db->where('setting_key', $k)->count_all_results('gk_platform_settings')) {
                $this->db->insert('gk_platform_settings', array('setting_key' => $k, 'setting_value' => $v, 'updated_at' => date('Y-m-d H:i:s')));
            }
        }
    }

    /** Each business's own order page: logo, cover picture, photos, a few words about it, opening hours and its colour. */
    public function m20261214_4_shop_page() {
        $this->addColumn('tbl_companies', 'gk_shop_logo', "VARCHAR(255) NULL");
        $this->addColumn('tbl_companies', 'gk_shop_cover', "VARCHAR(255) NULL");
        $this->addColumn('tbl_companies', 'gk_shop_photos', "TEXT NULL");
        $this->addColumn('tbl_companies', 'gk_shop_about', "VARCHAR(500) NULL");
        $this->addColumn('tbl_companies', 'gk_shop_hours', "VARCHAR(190) NULL");
        $this->addColumn('tbl_companies', 'gk_shop_color', "VARCHAR(7) NULL");
    }

    /** Android 1.3.0 and Windows 1.2.0: shortcuts to online orders and the QR code. Both files ship in public/downloads. */
    public function m20261214_5_apps_online_orders() {
        if (!$this->tableExists('gk_app_releases')) return;
        $apps = array(
            array('android', '1.3.0', 4, 'Gokatale-POS-1.3.0.apk', "Long-press the app icon for Online orders, Sell and Back office.\nOnline orders page with your logo, photos and QR code."),
            array('windows', '1.2.0', 0, 'Gokatale-POS-Setup-1.2.0.exe', "New menu item: Online orders and QR code (F4).\nOnline orders page with your logo, photos and QR code."),
        );
        foreach ($apps as $a) {
            $file = FCPATH . '../public/downloads/' . $a[3];
            if (!is_file($file) || $this->db->where('platform', $a[0])->where('version', $a[1])->count_all_results('gk_app_releases')) continue;
            $this->db->insert('gk_app_releases', array(
                'platform' => $a[0], 'channel' => 'stable', 'version' => $a[1], 'version_code' => $a[2],
                'download_url' => '/downloads/' . $a[3], 'source' => 'link', 'sha256' => hash_file('sha256', $file), 'file_size' => filesize($file),
                'notes' => $a[4], 'is_mandatory' => 0, 'rollout_percent' => 100, 'is_published' => 1, 'created_at' => date('Y-m-d H:i:s'),
            ));
        }
    }

    /** Logs for the super admin: page visits (website and back office) and saved changes, with who, where from and when. */
    public function m20261215_1_activity_log() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_activity (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME NOT NULL,
            kind VARCHAR(10) NOT NULL,
            area VARCHAR(12) NOT NULL,
            method VARCHAR(8) NOT NULL,
            path VARCHAR(255) NOT NULL,
            status SMALLINT UNSIGNED NULL,
            company_id INT NULL,
            user_id INT NULL,
            user_name VARCHAR(100) NULL,
            ip VARCHAR(45) NULL,
            country CHAR(2) NULL,
            agent VARCHAR(255) NULL,
            referrer VARCHAR(255) NULL,
            is_bot TINYINT(1) NOT NULL DEFAULT 0,
            KEY idx_act_time (created_at),
            KEY idx_act_kind (kind, created_at),
            KEY idx_act_company (company_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Logs: a plain description of what the person did ("Deleted expense #12") and the main values they saved. */
    public function m20261215_2_activity_what() {
        $this->addColumn('gk_activity', 'what', "VARCHAR(150) NULL AFTER path");
        $this->addColumn('gk_activity', 'detail', "VARCHAR(500) NULL AFTER what");
    }

    /** Password reset by a 6-digit code sent by email and SMS (the old question/answer reset is switched off). */
    public function m20261215_3_password_resets() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_password_resets (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            sent_to VARCHAR(255) NULL,
            ip VARCHAR(45) NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            KEY idx_pr_user (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Logs: fast look-up by visitor (repeat check, visitors list). */
    public function m20261215_4_activity_ip_index() {
        if (! $this->db->query("SHOW INDEX FROM gk_activity WHERE Key_name = 'idx_act_ip'")->num_rows()) {
            $this->db->query('ALTER TABLE gk_activity ADD INDEX idx_act_ip (ip, created_at)');
        }
    }

    /** LPOs (purchase orders to suppliers) live with quotations and invoices; documents can be emailed. */
    public function m20261215_5_lpo_email() {
        $this->db->query("ALTER TABLE gk_docs MODIFY kind ENUM('quote','invoice','lpo') NOT NULL");
        $this->addColumn('gk_docs', 'supplier_id', "INT NULL AFTER customer_id");
        $this->addColumn('gk_docs', 'customer_email', "VARCHAR(120) NOT NULL DEFAULT '' AFTER customer_phone");
        $this->addColumn('gk_docs', 'sent_at', "DATETIME NULL");
    }

    /** Windows 1.3.0: settings and printers as in Rojey POS, updates that install by themselves. Replaces 1.2.0 (file removed). */
    public function m20261216_1_windows_130() {
        if (!$this->tableExists('gk_app_releases')) return;
        $name = 'Gokatale-POS-Setup-1.3.0.exe';
        $file = FCPATH . '../public/downloads/' . $name;
        if (is_file($file) && !$this->db->where('platform', 'windows')->where('version', '1.3.0')->count_all_results('gk_app_releases')) {
            $this->db->insert('gk_app_releases', array(
                'platform' => 'windows', 'channel' => 'stable', 'version' => '1.3.0', 'version_code' => 0,
                'download_url' => '/downloads/' . $name, 'source' => 'link', 'sha256' => hash_file('sha256', $file), 'file_size' => filesize($file),
                'notes' => "Settings in steps: website, then printers (cashier, one box per kitchen, default KOT printer).\nPrinter check after sign-in and a red box when a ticket does not print, with Print again.\nNew versions now download and install by themselves when the till is idle.",
                'is_mandatory' => 0, 'rollout_percent' => 100, 'is_published' => 1, 'created_at' => date('Y-m-d H:i:s'),
            ));
        }
        $this->db->where('platform', 'windows')->where('version', '1.2.0')->where('download_url', '/downloads/Gokatale-POS-Setup-1.2.0.exe')->update('gk_app_releases', array('is_published' => 0));
    }

    /**
     * What each business does and wants: its exact kind (pharmacy, hardware...; gk_business_type stays "retail" for every
     * shop, which the till apps check), its goal (manage, online or both) and where it heard of us. gk_leads keeps the
     * answers visitors give on /start, one row per visit, with the business it became, and a
     * WhatsApp number when the visitor asked us to write to them.
     */
    public function m20261228_1_business_kind_and_leads() {
        $this->addColumn('tbl_companies', 'gk_business_kind', "VARCHAR(30) NULL");
        $this->addColumn('tbl_companies', 'gk_goal', "VARCHAR(10) NULL");
        $this->addColumn('tbl_companies', 'gk_source', "VARCHAR(120) NULL");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_leads (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            goal VARCHAR(10) NULL,
            business_kind VARCHAR(30) NULL,
            problem VARCHAR(20) NULL,
            source VARCHAR(120) NULL,
            country CHAR(2) NULL,
            contact_name VARCHAR(60) NULL,
            contact_phone VARCHAR(20) NULL,
            contacted_at DATETIME NULL,
            company_id INT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_leads_time (created_at),
            KEY idx_leads_company (company_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Articles for shop owners and people who want to sell online (database/blog/07 to 10). Ones already there are left alone. */
    public function m20261228_2_shop_articles() {
        if (!$this->tableExists('gk_blog_posts')) return;
        $files = glob(FCPATH . '../database/blog/{07,08,09,10}-*.md', GLOB_BRACE) ?: array();
        sort($files);
        foreach ($files as $n => $file) {
            $slug = preg_replace('/^\d+-/', '', basename($file, '.md'));
            if ($this->db->where('slug', $slug)->count_all_results('gk_blog_posts')) continue;
            if (!preg_match('/^---\s*\n(.*?)\n---\s*\n(.*)$/s', file_get_contents($file), $m)) continue;
            $meta = array();
            foreach (explode("\n", $m[1]) as $line) {
                if (strpos($line, ':') !== false) { list($k, $v) = explode(':', $line, 2); $meta[trim($k)] = trim($v); }
            }
            $when = date('Y-m-d H:i:s', time() - (count($files) - $n) * 60);
            $this->db->insert('gk_blog_posts', array(
                'slug' => $slug, 'title' => $meta['title'], 'excerpt' => isset($meta['excerpt']) ? $meta['excerpt'] : '',
                'tag' => isset($meta['tag']) ? $meta['tag'] : '', 'author' => 'Gokatale team', 'body' => trim($m[2]),
                'is_published' => 1, 'published_at' => $when, 'created_at' => $when, 'updated_at' => $when,
            ));
        }
    }

    /**
     * Hotels: room types, rooms, bookings, extras and payments (App\Services\Hotel). Food charged to a room stays a
     * normal sale on the guest's customer account; what they pay for it at check-out carries the booking's id.
     * Module 900 "Rooms and bookings" is a right like any other; the starter roles get it (it only shows for hotels).
     */
    public function m20261228_3_hotel() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_room_types (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            outlet_id INT NOT NULL,
            name VARCHAR(60) NOT NULL,
            price DECIMAL(14,2) NOT NULL DEFAULT 0,
            sleeps TINYINT UNSIGNED NOT NULL DEFAULT 2,
            about VARCHAR(255) NULL,
            photo VARCHAR(190) NULL,
            del_status VARCHAR(10) NOT NULL DEFAULT 'Live',
            KEY idx_rt_outlet (company_id, outlet_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_rooms (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            outlet_id INT NOT NULL,
            type_id INT UNSIGNED NOT NULL,
            number VARCHAR(20) NOT NULL,
            floor VARCHAR(30) NULL,
            price DECIMAL(14,2) NULL,
            state VARCHAR(10) NOT NULL DEFAULT 'ready',
            note VARCHAR(190) NULL,
            del_status VARCHAR(10) NOT NULL DEFAULT 'Live',
            KEY idx_rm_outlet (company_id, outlet_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_bookings (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            outlet_id INT NOT NULL,
            ref VARCHAR(20) NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'booked',
            source VARCHAR(20) NOT NULL DEFAULT 'desk',
            customer_id INT NULL,
            guest_name VARCHAR(80) NOT NULL,
            guest_phone VARCHAR(30) NOT NULL DEFAULT '',
            guest_email VARCHAR(120) NOT NULL DEFAULT '',
            id_number VARCHAR(60) NOT NULL DEFAULT '',
            nationality VARCHAR(60) NOT NULL DEFAULT '',
            address VARCHAR(190) NOT NULL DEFAULT '',
            car VARCHAR(30) NOT NULL DEFAULT '',
            adults TINYINT UNSIGNED NOT NULL DEFAULT 1,
            children TINYINT UNSIGNED NOT NULL DEFAULT 0,
            arrival DATE NOT NULL,
            departure DATE NOT NULL,
            discount DECIMAL(14,2) NOT NULL DEFAULT 0,
            notes VARCHAR(500) NULL,
            checked_in_at DATETIME NULL,
            closed_at DATETIME NULL,
            closed_on DATE NULL,
            from_sale_id INT NULL,
            to_sale_id INT NULL,
            from_receive_id INT NULL,
            to_receive_id INT NULL,
            user_id INT NULL,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_bk_ref (company_id, ref),
            KEY idx_bk_dates (company_id, outlet_id, status, arrival, departure),
            KEY idx_bk_closed (company_id, closed_on)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_booking_rooms (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id INT UNSIGNED NOT NULL,
            room_id INT UNSIGNED NULL,
            type_id INT UNSIGNED NULL,
            rate DECIMAL(14,2) NOT NULL DEFAULT 0,
            KEY idx_br_booking (booking_id),
            KEY idx_br_room (room_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_booking_extras (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id INT UNSIGNED NOT NULL,
            on_date DATE NOT NULL,
            name VARCHAR(120) NOT NULL,
            qty DECIMAL(10,2) NOT NULL DEFAULT 1,
            price DECIMAL(14,2) NOT NULL DEFAULT 0,
            user_id INT NULL,
            KEY idx_bx_booking (booking_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_booking_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id INT UNSIGNED NOT NULL,
            company_id INT NOT NULL,
            outlet_id INT NOT NULL,
            pay_date DATE NOT NULL,
            amount DECIMAL(14,2) NOT NULL,
            payment_method_id INT NULL,
            note VARCHAR(190) NOT NULL DEFAULT '',
            user_id INT NULL,
            created_at DATETIME NOT NULL,
            del_status VARCHAR(10) NOT NULL DEFAULT 'Live',
            KEY idx_bp_booking (booking_id),
            KEY idx_bp_date (company_id, pay_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->addColumn('tbl_customer_due_receives', 'gk_booking_id', "INT NULL");
        $this->addColumn('tbl_companies', 'gk_hotel_online', "TINYINT(1) NOT NULL DEFAULT 0");
        $this->addColumn('tbl_companies', 'gk_hotel_in', "VARCHAR(5) NOT NULL DEFAULT '14:00'");
        $this->addColumn('tbl_companies', 'gk_hotel_out', "VARCHAR(5) NOT NULL DEFAULT '10:00'");
        $this->addColumn('tbl_companies', 'gk_hotel_note', "VARCHAR(500) NULL");

        if (!$this->db->where('id', 900)->count_all_results('tbl_access')) {
            $this->db->insert_batch('tbl_access', array(
                array('id' => 900, 'module_name' => 'gk_hotel', 'function_name' => '', 'label_name' => 'gk_hotel', 'parent_id' => 0, 'main_module_id' => 6, 'del_status' => 'Live'),
                array('id' => 901, 'module_name' => '', 'function_name' => 'add', 'label_name' => 'add', 'parent_id' => 900, 'main_module_id' => null, 'del_status' => 'Live'),
                array('id' => 902, 'module_name' => '', 'function_name' => 'update', 'label_name' => 'update', 'parent_id' => 900, 'main_module_id' => null, 'del_status' => 'Live'),
                array('id' => 903, 'module_name' => '', 'function_name' => 'view', 'label_name' => 'view', 'parent_id' => 900, 'main_module_id' => null, 'del_status' => 'Live'),
                array('id' => 904, 'module_name' => '', 'function_name' => 'delete', 'label_name' => 'delete', 'parent_id' => 900, 'main_module_id' => null, 'del_status' => 'Live'),
            ));
            foreach (array('Admin' => array(901, 902, 903, 904), 'Manager' => array(901, 902, 903, 904), 'Cashier' => array(901, 902, 903), 'Accountant' => array(903)) as $role => $rights) {
                foreach ($rights as $right) {
                    $this->db->query("INSERT INTO tbl_role_access (role_id, access_parent_id, access_child_id, del_status)
                        SELECT id, 900, ?, 'Live' FROM tbl_roles WHERE role_name = ? AND del_status = 'Live'", array($right, $role));
                }
            }
        }
    }

    /** Requests for custom software from the website (/custom-software), shown in Super admin > Custom software. */
    public function m20261229_5_custom_requests() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_custom_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(20) NOT NULL,
            details TEXT NOT NULL,
            wanted VARCHAR(20) NULL,
            budget VARCHAR(100) NULL,
            name VARCHAR(80) NOT NULL,
            business VARCHAR(120) NULL,
            phone VARCHAR(20) NOT NULL,
            email VARCHAR(120) NULL,
            source VARCHAR(120) NULL,
            country CHAR(2) NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'new',
            note TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_custom_status (status, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Free AI: one key and one model for each service, not one for all. Models that were withdrawn in 2026 are dropped. */
    public function m20261229_1_free_ai_keys() {
        $get = function ($k) {
            $r = $this->db->where('setting_key', $k)->get('gk_platform_settings')->row();
            return $r ? (string) $r->setting_value : '';
        };
        $set = function ($k, $v) {
            $this->db->query("REPLACE INTO gk_platform_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)", array($k, $v, date('Y-m-d H:i:s')));
        };
        $key = $get('ai_free_key');
        if ($key === '') {
            $set('ai_free_provider', 'gemini');   // nothing in use yet: start with the one the guide recommends
        } else {
            $p = $get('ai_free_provider');
            if (!in_array($p, array('groq', 'openrouter', 'gemini', 'custom'), true)) $p = 'groq';
            $set('ai_free_provider', $p);
            $set('ai_key_' . $p, $key);
            $model = $get('ai_free_model');
            $gone = array('llama-3.3-70b-versatile', 'llama-3.1-8b-instant', 'meta-llama/llama-3.3-70b-instruct:free', 'gemini-2.5-flash');
            if ($model !== '' && !in_array($model, $gone, true)) $set('ai_model_' . $p, $model);
        }
        $this->db->where_in('setting_key', array('ai_free_key', 'ai_free_model'))->delete('gk_platform_settings');
    }

    /**
     * Shops: selling at zero stock on or off, purchase orders that add to stock, invoices that take from it, and
     * rights of their own for LPOs and invoices. Roles that could use them before (through Purchases and Sales) keep them.
     */
    public function m20261229_2_shop_stock_docs() {
        $this->addColumn('tbl_companies', 'gk_sell_zero', "TINYINT(1) NOT NULL DEFAULT 1");
        $this->addColumn('gk_docs', 'takes_stock', "TINYINT(1) NOT NULL DEFAULT 0");
        $this->addColumn('gk_doc_items', 'received_qty', "DECIMAL(12,3) NOT NULL DEFAULT 0");
        $this->addColumn('tbl_purchase', 'gk_doc_id', "INT NULL");
        $this->addColumn('tbl_inventory_adjustment', 'gk_doc_id', "INT NULL");

        $modules = array(
            910 => array('gk_lpo', 5, 106, array('view', 'add', 'update', 'receive', 'delete')),
            920 => array('gk_invoices', 6, 123, array('view', 'add', 'update', 'payment', 'delete')),
        );
        foreach ($modules as $id => $m) {
            if ($this->db->where('id', $id)->count_all_results('tbl_access')) continue;
            $this->db->insert('tbl_access', array('id' => $id, 'module_name' => $m[0], 'function_name' => '', 'label_name' => $m[0], 'parent_id' => 0, 'main_module_id' => $m[1], 'del_status' => 'Live'));
            foreach ($m[3] as $i => $fn) {
                $child = $id + $i + 1;
                $this->db->insert('tbl_access', array('id' => $child, 'module_name' => '', 'function_name' => $fn, 'label_name' => in_array($fn, array('receive', 'payment'), true) ? 'gk_right_' . $fn : $fn, 'parent_id' => $id, 'main_module_id' => null, 'del_status' => 'Live'));
                if ($fn === 'delete') continue;   // was, and stays, the owner's unless given
                $this->db->query("INSERT INTO tbl_role_access (role_id, access_parent_id, access_child_id, del_status)
                    SELECT DISTINCT ra.role_id, ?, ?, 'Live' FROM tbl_role_access ra JOIN tbl_access a ON a.id = ra.access_child_id
                    WHERE a.parent_id = ? AND a.function_name = 'view' AND (ra.del_status = 'Live' OR ra.del_status IS NULL)", array($id, $child, $m[2]));
            }
        }
        // Plans that name their modules get the new entry where they had the old one.
        foreach ($this->db->select('id, gk_features')->get('tbl_pricing_plans')->result() as $p) {
            $keys = json_decode((string) $p->gk_features, true);
            if (!is_array($keys)) continue;
            if (in_array('m106', $keys, true)) $keys[] = 'm910';
            if (in_array('m123', $keys, true)) $keys[] = 'm920';
            $this->db->where('id', $p->id)->update('tbl_pricing_plans', array('gk_features' => json_encode(array_values(array_unique($keys)))));
        }
    }

    /**
     * Money follows the documents: payments made on an invoice or LPO are ordinary customer and supplier payments that
     * name the document, and an invoice always has a customer, so that unpaid invoices count in what customers owe.
     */
    public function m20261229_3_document_money() {
        $this->addColumn('tbl_customer_due_receives', 'gk_doc_id', "INT NULL");
        $this->addColumn('tbl_supplier_payments', 'gk_doc_id', "INT NULL");
        if (!$this->db->table_exists('gk_docs')) return;
        $this->db->query("UPDATE gk_docs d SET d.outlet_id=(SELECT MIN(o.id) FROM tbl_outlets o WHERE o.company_id=d.company_id AND o.del_status='Live') WHERE d.outlet_id IS NULL");
        foreach ($this->db->query("SELECT * FROM gk_docs WHERE kind='invoice' AND del_status='Live' AND customer_id IS NULL AND customer_name<>''")->result() as $d) {
            $name = mb_substr(trim($d->customer_name), 0, 50);
            $c = $this->db->query("SELECT id FROM tbl_customers WHERE company_id=? AND del_status='Live' AND name=? ORDER BY (phone=?) DESC, id LIMIT 1", array($d->company_id, $name, $d->customer_phone))->row();
            if (!$c) {
                $this->db->insert('tbl_customers', array('name' => $name, 'phone' => mb_substr($d->customer_phone, 0, 50), 'email' => mb_substr($d->customer_email, 0, 100),
                    'address' => $d->customer_address, 'user_id' => $d->user_id, 'company_id' => $d->company_id, 'del_status' => 'Live'));
            }
            $this->db->query('UPDATE gk_docs SET customer_id=? WHERE id=?', array($c ? $c->id : $this->db->insert_id(), $d->id));
        }
        foreach ($this->db->query("SELECT p.*, d.number, d.customer_id, d.outlet_id FROM gk_doc_payments p JOIN gk_docs d ON d.id=p.doc_id
            WHERE p.del_status='Live' AND d.del_status='Live' AND d.status<>'cancelled' AND d.customer_id IS NOT NULL AND d.outlet_id IS NOT NULL ORDER BY p.id")->result() as $p) {
            $n = $this->db->where('outlet_id', $p->outlet_id)->count_all_results('tbl_customer_due_receives') + 1;
            $this->db->trans_start();
            $this->db->insert('tbl_customer_due_receives', array('reference_no' => str_pad((string) $n, 6, '0', STR_PAD_LEFT), 'payment_id' => $p->payment_method_id, 'only_date' => $p->pay_date,
                'date' => $p->created_at ?: $p->pay_date . ' 12:00:00', 'customer_id' => $p->customer_id, 'amount' => $p->amount, 'note' => mb_substr('Payment on ' . $p->number . ($p->note !== '' ? ': ' . $p->note : ''), 0, 200),
                'user_id' => $p->user_id, 'outlet_id' => $p->outlet_id, 'company_id' => $p->company_id, 'counter_id' => 0, 'gk_doc_id' => $p->doc_id, 'del_status' => 'Live'));
            $this->db->query("UPDATE gk_doc_payments SET del_status='Moved' WHERE id=?", array($p->id));
            $this->db->trans_complete();
        }
    }

    /** The number on the supplier's own invoice, so that a delivery can be found by it. */
    public function m20261229_4_supplier_invoice() {
        $this->addColumn('tbl_purchase', 'gk_supplier_invoice', "VARCHAR(60) NULL");
    }

    /** Many tills and kitchen screens at once: the lookups they repeat all day, and the newest sale of a branch. */
    public function m20261229_6_more_traffic() {
        $this->addIndex('tbl_sales', 'idx_sales_outlet_live', array('outlet_id', 'del_status'));
        // Stock left is counted from every sale of a branch, for every shop till, twice a minute: this index alone answers it.
        $this->addIndex('tbl_sale_consumptions_of_menus', 'idx_scm_left', array('outlet_id', 'del_status', 'ingredient_id', 'consumption'));
        $this->addIndex('tbl_notification_bar_kitchen_panel', 'idx_nbk_outlet_kitchen', array('outlet_id', 'kitchen_id'));
        $this->addIndex('tbl_kitchen_categories', 'idx_kc_kitchen', array('kitchen_id', 'cat_id'));
        $this->addIndex('tbl_kitchen_categories', 'idx_kc_cat', array('cat_id'));
        // Restora added these two columns on every request of the till, if they were missing.
        $this->addColumn('tbl_kitchen_sales_details', 'print_count', 'INT(11) NOT NULL DEFAULT 0 AFTER `is_print`');
        $this->addColumn('tbl_kitchen_sales_details', 'manual_print_confirmed', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `print_count`');
    }

    /** Sign-in tries, to stop guessing, and passwords kept in a form that cannot be guessed quickly from a copy of the database. */
    public function m20261229_9_login_safety() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_login_attempts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account VARCHAR(130) NOT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            ok TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            KEY ix_account (account, ip, ok, id),
            KEY ix_account_time (account, created_at),
            KEY ix_ip (ip, created_at),
            KEY ix_time (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("ALTER TABLE tbl_users MODIFY password VARCHAR(255) NOT NULL DEFAULT ''");
        // The passwords themselves are not known here, so the old MD5 is locked inside a bcrypt; the next sign-in stores the password's own.
        foreach ($this->db->query("SELECT id, password FROM tbl_users WHERE CHAR_LENGTH(password)=32")->result() as $u) {
            if (!preg_match('/^[a-f0-9]{32}$/', $u->password)) continue;
            $this->db->query('UPDATE tbl_users SET password=? WHERE id=? AND password=?', array('m$' . password_hash($u->password, PASSWORD_BCRYPT), $u->id, $u->password));
        }
    }

    /** Businesses the super admin deleted: kept 30 days so they can be restored, then their data is erased and only this row stays. */
    public function m20261229_7_deleted_businesses() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_deleted_businesses (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id INT NOT NULL,
            business_name VARCHAR(255) NOT NULL,
            slug VARCHAR(100) NULL,
            reason VARCHAR(255) NULL,
            was_blocked VARCHAR(10) NULL,
            deleted_by INT NULL,
            deleted_at DATETIME NOT NULL,
            purge_at DATETIME NOT NULL,
            started_at DATETIME NULL,
            erased_at DATETIME NULL,
            rows_erased BIGINT UNSIGNED NOT NULL DEFAULT 0,
            files_erased INT UNSIGNED NOT NULL DEFAULT 0,
            bytes_freed BIGINT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_deleted_company (company_id),
            KEY idx_deleted_purge (erased_at, purge_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Businesses without a single expense type could not record an expense: they get the ones new businesses start with. */
    public function m20261230_1_expense_types() {
        $names = array('Rent', 'Salaries', 'Electricity and water', 'Transport', 'Airtime and internet', 'Repairs', 'Other');
        $none = $this->db->query("SELECT c.id, (SELECT MIN(u.id) FROM tbl_users u WHERE u.company_id=c.id AND u.role='Admin') AS user_id FROM tbl_companies c
            WHERE c.del_status='Live' AND NOT EXISTS (SELECT 1 FROM tbl_expense_items e WHERE e.company_id=c.id AND e.del_status='Live')")->result();
        foreach ($none as $c) {
            foreach ($names as $n) $this->db->insert('tbl_expense_items', array('name' => $n, 'description' => '', 'user_id' => (int) $c->user_id, 'company_id' => $c->id, 'del_status' => 'Live'));
        }
    }

    /** The Business settings page used to save customer 1 (another business's) and 2 decimals. Point each business back to its own walk-in customer. */
    public function m20261230_2_own_default_customer() {
        $wrong = $this->db->query("SELECT c.id, c.currency, c.default_customer, (SELECT MIN(u.id) FROM tbl_users u WHERE u.company_id=c.id AND u.role='Admin') AS user_id FROM tbl_companies c
            WHERE c.del_status='Live' AND NOT EXISTS (SELECT 1 FROM tbl_customers x WHERE x.id=c.default_customer AND x.company_id=c.id AND x.del_status='Live')")->result();
        foreach ($wrong as $c) {
            $own = $this->db->query("SELECT id FROM tbl_customers WHERE company_id=? AND del_status='Live' AND name LIKE 'Walk%in%' ORDER BY id LIMIT 1", array((int) $c->id))->row();
            if ($own) $id = $own->id;
            else {
                $this->db->insert('tbl_customers', array('name' => 'Walk-in Customer', 'phone' => '', 'email' => '', 'address' => '', 'pre_or_post_payment' => 'Post Payment',
                    'area_id' => 0, 'user_id' => (int) $c->user_id, 'company_id' => $c->id, 'del_status' => 'Live', 'added_date' => date('Y-m-d H:i:s')));
                $id = $this->db->insert_id();
            }
            $set = array('default_customer' => $id);
            // The same Submit changed "no decimals" into 2. Only undone where that page is what broke the customer, and the money has no cents.
            if ((int) $c->default_customer === 1 && preg_match('/^(UGX|USh|RWF|FRw|BIF|TZS|TSh)/i', trim((string) $c->currency))) $set['precision'] = 0;
            $this->db->where('id', $c->id)->update('tbl_companies', $set);
        }
    }

    /**
     * denis, Dec 30: Windows 3.0.0 is the only Windows version anyone sees, Android 1.4.0 the only Android one; every
     * other version and its file goes. (Windows "2.9.0" was really 1.3.2, so tills installed it again and again.)
     * The installer (too big for one file in git) is fetched once, in parts, from the branch release-files-300 into this
     * server's storage and must match its fingerprint. Without it the old versions still go, and the next update tries again.
     */
    public function m20261230_3_only_windows_300() {
        if (!$this->tableExists('gk_app_releases')) return;
        $dir = FCPATH . '../storage/app/public/releases/';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $sha = '88b8397b81df629d9876bf0cb33e50b8d5ef3afc25ebc5a6cae9b36f278b42fb';
        $from = 'https://raw.githubusercontent.com/DERRO12/Gokatale_Saas/c340d728f94b51921233efb7721263e677536036/';
        $name = 'Gokatale-POS-Setup-3.0.0.exe';
        $here = is_file($dir . $name) && hash_file('sha256', $dir . $name) === $sha;
        if (!$here) $here = $this->fetchParts(array($from . 'setup.part00', $from . 'setup.part01', $from . 'setup.part02'), $dir . $name, $sha);
        $apk = FCPATH . '../public/downloads/Gokatale-POS-1.4.0.apk';
        $rows = array(array('windows', '3.0.0', 3000000, '/storage/releases/' . $name, 'upload', $sha, 121653668,
            "Sell on credit button for a chosen customer.\nThe open sale is still there after a power cut.\nScanning always adds the scanned item.\nStaff PINs are kept encrypted.\nSales after midnight count on the right day."));
        if (is_file($apk)) $rows[] = array('android', '1.4.0', 1040000, '/downloads/Gokatale-POS-1.4.0.apk', 'link', hash_file('sha256', $apk), filesize($apk),
            "Receipts, bills and kitchen tickets go straight to a Wi-Fi or Bluetooth printer.\nA clear message when a printer does not print.");
        foreach ($rows as $r) {
            $old = $this->db->where('platform', $r[0])->get('gk_app_releases')->result();
            $this->db->where('platform', $r[0])->delete('gk_app_releases');
            if ($r[0] !== 'windows' || $here) $this->db->insert('gk_app_releases', array('platform' => $r[0], 'channel' => 'stable', 'version' => $r[1], 'version_code' => $r[2], 'download_url' => $r[3], 'source' => $r[4],
                'sha256' => $r[5], 'file_size' => $r[6], 'notes' => $r[7], 'is_mandatory' => 0, 'rollout_percent' => 100, 'is_published' => 1, 'created_at' => date('Y-m-d H:i:s')));
            foreach ($old as $o) {
                $file = basename((string) parse_url((string) $o->download_url, PHP_URL_PATH));
                if ($o->source === 'upload' && $file !== '' && $file !== $name && is_file($dir . $file)) @unlink($dir . $file);
            }
        }
        return $here;
    }

    /** Recipes and waste kept only 2 decimals: 5 grams of salt (0.005 Kg) became 0.01. */
    public function m20261230_4_small_quantities() {
        $this->db->query("ALTER TABLE tbl_food_menus_ingredients MODIFY consumption FLOAT NULL");
        $this->db->query("ALTER TABLE tbl_waste_ingredients MODIFY waste_amount FLOAT NULL");
    }

    /** What customers and suppliers were owed or owed before the business started with Gokatale. */
    public function m20261230_5_opening_balances() {
        $this->db->query("CREATE TABLE IF NOT EXISTS gk_opening_balances (id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL, outlet_id INT NOT NULL, kind VARCHAR(10) NOT NULL, person_id INT NOT NULL,
            amount DECIMAL(16,2) NOT NULL DEFAULT 0, as_of DATE NOT NULL, user_id INT NULL, created_at DATETIME NULL, updated_at DATETIME NULL,
            UNIQUE KEY one_each (outlet_id, kind, person_id), KEY by_company (company_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Restaurants had no ready role for waiters and cooks, so owners gave them a cashier's rights. Shops are left alone. */
    public function m20270101_1_waiter_and_kitchen_roles() {
        $CI =& get_instance();
        $CI->load->helper('gk');
        require_once FCPATH . '../resources/gk/role_templates.php';
        foreach ($this->db->query("SELECT id FROM tbl_companies WHERE id>1 AND del_status='Live' AND COALESCE(gk_business_type,'restaurant')<>'retail'")->result() as $c) {
            gk_seed_role_templates($c->id, gk_role_restaurant_only());
        }
    }

    /** Download the parts into one temporary file; it only takes its place when the fingerprint is right. */
    private function fetchParts($urls, $to, $sha) {
        $tmp = $to . '.part';
        $fh = @fopen($tmp, 'w+b');
        if (!$fh) return false;
        foreach ($urls as $url) {
            $start = ftell($fh);
            for ($try = 1, $ok = false; $try <= 3 && !$ok; $try++) {
                ftruncate($fh, $start);
                fseek($fh, $start);
                $ch = curl_init($url);
                curl_setopt_array($ch, array(CURLOPT_WRITEFUNCTION => function ($c, $bytes) use ($fh) { return fwrite($fh, $bytes); },   // CURLOPT_FILE loses the position between parts
                    CURLOPT_FOLLOWLOCATION => true, CURLOPT_FAILONERROR => true, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 240, CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_USERAGENT => 'GokatalePOS'));
                $ok = curl_exec($ch);
                curl_close($ch);
            }
            if (!$ok) break;
        }
        fclose($fh);
        if (!empty($ok) && hash_file('sha256', $tmp) === $sha) return rename($tmp, $to);
        @unlink($tmp);
        return false;
    }
}
