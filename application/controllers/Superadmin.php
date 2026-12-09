<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Gokatale POS platform owner panel: restaurants, subscriptions, payments, plans,
 * support tickets, app releases and platform settings.
 * Only users of company 1 with tbl_users.is_super_admin = 1 can open it.
 */
class Superadmin extends Cl_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->helper('gk');
        if (!$this->session->userdata('user_id')) {
            redirect('Authentication/index');
        }
        if (!gk_is_super_admin()) {
            show_error('This page is for the platform administrator only.', 403, 'Not allowed');
        }
        if (!$this->session->userdata('gk_csrf')) {
            $this->session->set_userdata('gk_csrf', bin2hex(random_bytes(16)));
        }
        if ($this->input->method() === 'post' && !hash_equals($this->session->userdata('gk_csrf'), (string) $this->input->post('gk_csrf'))) {
            show_error('Your session expired, please go back and try again.', 419, 'Expired');
        }
    }

    private function render($view, $data) {
        $data['csrf'] = '<input type="hidden" name="gk_csrf" value="' . gk_e($this->session->userdata('gk_csrf')) . '">';
        $this->load->view('gokatale/admin/_layout_top', $data);
        $this->load->view('gokatale/admin/' . $view, $data);
        $this->load->view('gokatale/admin/_layout_bottom', $data);
    }

    private function back($msg, $ok = true, $to = null) {
        $this->session->set_flashdata($ok ? 'gk_ok' : 'gk_err', $msg);
        redirect($to ?: ($this->input->server('HTTP_REFERER') ?: 'superadmin'));
    }

    /* ---------------------------------------------------------------- dashboard */

    public function index() {
        gk_refresh_all_subscription_states();
        $db = $this->db;
        $counts = array();
        foreach ($db->query("SELECT subscription_status s, COUNT(*) n FROM tbl_companies WHERE id>1 AND del_status='Live' GROUP BY subscription_status")->result() as $r) {
            $counts[$r->s] = (int) $r->n;
        }
        $mrr = (float) $db->query("SELECT COALESCE(SUM(CASE WHEN c.billing_interval='yearly' THEN COALESCE(NULLIF(p.price_for_month2,0), p.monthly_cost) ELSE p.monthly_cost END),0) v
            FROM tbl_companies c JOIN tbl_pricing_plans p ON p.id=c.plan_id WHERE c.id>1 AND c.del_status='Live' AND c.subscription_status='active'")->row()->v;
        $month_start = date('Y-m-01');
        $revenue_month = (float) $db->query("SELECT COALESCE(SUM(amount),0) v FROM tbl_payment_histories WHERE del_status='Live' AND company_id>1 AND payment_type='subscription' AND created_at>=?", array($month_start))->row()->v;

        $since = date('Y-m-d', strtotime('-29 days'));
        $signups = array();
        for ($i = 29; $i >= 0; $i--) $signups[date('Y-m-d', strtotime("-$i days"))] = 0;
        foreach ($db->query("SELECT DATE(created_date) d, COUNT(*) n FROM tbl_companies WHERE id>1 AND del_status='Live' AND created_date>=? GROUP BY DATE(created_date)", array($since))->result() as $r) {
            if (isset($signups[$r->d])) $signups[$r->d] = (int) $r->n;
        }

        $today = date('Y-m-d');
        $top = $db->query("SELECT c.id, c.business_name, COUNT(s.id) orders, COALESCE(SUM(s.total_payable),0) amount
            FROM tbl_sales s JOIN tbl_companies c ON c.id=s.company_id
            WHERE s.sale_date=? AND s.del_status='Live' AND c.id>1
            GROUP BY c.id, c.business_name ORDER BY amount DESC LIMIT 8", array($today))->result();

        $expiring = $db->query("SELECT id, business_name, subscription_status, subscription_ends_at, owner_phone FROM tbl_companies
            WHERE id>1 AND del_status='Live' AND subscription_ends_at BETWEEN ? AND ? ORDER BY subscription_ends_at LIMIT 10",
            array($today, date('Y-m-d', strtotime('+7 days'))))->result();
        $open_tickets = (int) $db->query("SELECT COUNT(*) n FROM gk_support_tickets WHERE status IN ('open','pending')")->row()->n;

        $this->render('dashboard', array(
            'title' => 'Overview', 'active' => 'dashboard',
            'counts' => $counts, 'mrr' => $mrr, 'revenue_month' => $revenue_month,
            'signups' => $signups, 'top' => $top, 'expiring' => $expiring, 'open_tickets' => $open_tickets,
        ));
    }

    /* -------------------------------------------------------------- restaurants */

    public function restaurants() {
        $q = trim((string) $this->input->get('q', true));
        $status = (string) $this->input->get('status', true);
        $page = max(1, (int) $this->input->get('page'));
        $per = 25;

        $this->db->from('tbl_companies c')->join('tbl_pricing_plans p', 'p.id=c.plan_id', 'left')
            ->where('c.id >', 1)->where('c.del_status', 'Live');
        if ($q !== '') {
            $this->db->group_start()->like('c.business_name', $q)->or_like('c.slug', $q)->or_like('c.owner_email', $q)->or_like('c.owner_phone', $q)->group_end();
        }
        if ($status !== '') $this->db->where('c.subscription_status', $status);
        $total = $this->db->count_all_results('', false);
        $rows = $this->db->select('c.id, c.business_name, c.slug, c.owner_name, c.owner_phone, c.owner_email, c.subscription_status, c.subscription_ends_at, c.created_date, c.last_activity_at, p.plan_name')
            ->order_by('c.id', 'DESC')->limit($per, ($page - 1) * $per)->get()->result();

        $this->render('restaurants', array('title' => 'Restaurants', 'active' => 'restaurants', 'rows' => $rows, 'total' => $total,
            'page' => $page, 'per' => $per, 'q' => $q, 'status' => $status));
    }

    public function restaurant($id = 0) {
        $c = $this->db->where('id', (int) $id)->where('id >', 1)->get('tbl_companies')->row();
        if (!$c) show_404();
        $state = gk_subscription_state($c);
        $plans = $this->db->where('del_status', 'Live')->order_by('monthly_cost')->get('tbl_pricing_plans')->result();
        $payments = $this->db->where('company_id', $c->id)->where('del_status', 'Live')->order_by('id', 'DESC')->limit(20)->get('tbl_payment_histories')->result();
        $users = $this->db->select('id, full_name, email_address, phone, role, designation, active_status, last_login')
            ->where('company_id', $c->id)->where('del_status', 'Live')->get('tbl_users')->result();
        $outlets = $this->db->select('id, outlet_name, address, phone, active_status')->where('company_id', $c->id)->where('del_status', 'Live')->get('tbl_outlets')->result();
        $stats = $this->db->query("SELECT COUNT(*) orders, COALESCE(SUM(total_payable),0) amount, MAX(sale_date) last_sale
            FROM tbl_sales WHERE company_id=? AND del_status='Live' AND sale_date>=?", array($c->id, date('Y-m-d', strtotime('-30 days'))))->row();
        $devices = $this->db->where('company_id', $c->id)->where('revoked_at IS NULL', null, false)->order_by('last_used_at', 'DESC')->get('gk_api_tokens')->result();
        $this->render('restaurant', array('title' => $c->business_name, 'active' => 'restaurants', 'c' => $c, 'state' => $state,
            'plans' => $plans, 'payments' => $payments, 'users' => $users, 'outlets' => $outlets, 'stats' => $stats, 'devices' => $devices));
    }

    public function restaurant_action($id = 0) {
        $c = $this->db->where('id', (int) $id)->where('id >', 1)->get('tbl_companies')->row();
        if (!$c || $this->input->method() !== 'post') show_404();
        $action = $this->input->post('action');
        $to = 'superadmin/restaurant/' . $c->id;

        switch ($action) {
            case 'record_payment':
                $amount = (float) $this->input->post('amount');
                $plan_id = (int) $this->input->post('plan_id');
                $interval = $this->input->post('interval') === 'yearly' ? 'yearly' : 'monthly';
                $months = max(1, min(36, (int) $this->input->post('periods')));
                if ($amount <= 0 || !$plan_id) $this->back('Enter the amount and plan.', false, $to);
                gk_record_subscription_payment($c->id, $plan_id, $interval, $amount, $this->input->post('method', true) ?: 'cash',
                    trim((string) $this->input->post('reference', true)), (int) $this->session->userdata('user_id'), $months);
                $this->back('Payment recorded and subscription extended.', true, $to);
                break;
            case 'extend':
                $days = (int) $this->input->post('days');
                if ($days < 1 || $days > 730) $this->back('Enter between 1 and 730 days.', false, $to);
                $base = ($c->subscription_ends_at && $c->subscription_ends_at >= date('Y-m-d')) ? $c->subscription_ends_at : date('Y-m-d');
                $this->db->where('id', $c->id)->update('tbl_companies', array('subscription_ends_at' => date('Y-m-d', strtotime("$base +$days days"))));
                gk_sync_restora_access($c->id);
                $this->back("Access extended by $days days.", true, $to);
                break;
            case 'change_plan':
                $plan = $this->db->where('id', (int) $this->input->post('plan_id'))->get('tbl_pricing_plans')->row();
                if (!$plan) $this->back('Pick a plan.', false, $to);
                $this->db->where('id', $c->id)->update('tbl_companies', array(
                    'plan_id' => $plan->id, 'monthly_cost' => $plan->monthly_cost,
                    'number_of_maximum_users' => $plan->number_of_maximum_users,
                    'number_of_maximum_outlets' => $plan->number_of_maximum_outlets,
                    'number_of_maximum_invoices' => $plan->number_of_maximum_invoices,
                    'outlet_qty' => $plan->number_of_maximum_outlets,
                ));
                $this->back('Plan changed to ' . $plan->plan_name . '.', true, $to);
                break;
            case 'suspend':
                $this->db->where('id', $c->id)->update('tbl_companies', array('subscription_status' => 'suspended', 'is_block_all_user' => 'Yes', 'payment_clear' => 'No'));
                $this->db->where('company_id', $c->id)->update('gk_api_tokens', array('revoked_at' => date('Y-m-d H:i:s')));
                $this->back('Restaurant suspended. Its users and devices are logged out.', true, $to);
                break;
            case 'reactivate':
                $this->db->where('id', $c->id)->update('tbl_companies', array('subscription_status' => 'active', 'is_block_all_user' => 'No', 'is_active' => 1));
                gk_sync_restora_access($c->id);
                $this->back('Restaurant reactivated.', true, $to);
                break;
            case 'revoke_device':
                $this->db->where('company_id', $c->id)->where('id', (int) $this->input->post('token_id'))->update('gk_api_tokens', array('revoked_at' => date('Y-m-d H:i:s')));
                $this->back('Device disconnected.', true, $to);
                break;
            case 'reset_owner_password':
                $pw = (string) $this->input->post('password');
                if (strlen($pw) < 8) $this->back('Use at least 8 characters.', false, $to);
                $this->db->where('company_id', $c->id)->where('email_address', $c->owner_email)->update('tbl_users', array('password' => md5($pw)));
                $this->back('Owner password changed.', true, $to);
                break;
            default:
                show_404();
        }
    }

    /* ------------------------------------------------------------------ payments */

    public function payments() {
        $page = max(1, (int) $this->input->get('page'));
        $per = 30;
        $total = $this->db->where('del_status', 'Live')->where('company_id >', 1)->count_all_results('tbl_payment_histories');
        $rows = $this->db->select('h.*, c.business_name, p.plan_name')->from('tbl_payment_histories h')
            ->join('tbl_companies c', 'c.id=h.company_id', 'left')->join('tbl_pricing_plans p', 'p.id=h.plan_id', 'left')
            ->where('h.del_status', 'Live')->where('h.company_id >', 1)->order_by('h.id', 'DESC')
            ->limit($per, ($page - 1) * $per)->get()->result();
        $this->render('payments', array('title' => 'Payments', 'active' => 'payments', 'rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per));
    }

    /* --------------------------------------------------------------------- plans */

    public function plans() {
        if ($this->input->method() === 'post') {
            $id = (int) $this->input->post('id');
            $d = array(
                'plan_name' => trim((string) $this->input->post('plan_name', true)),
                'monthly_cost' => (float) $this->input->post('monthly_cost'),
                'price_for_month2' => (float) $this->input->post('price_for_month2'),
                'number_of_maximum_users' => (int) $this->input->post('number_of_maximum_users'),
                'number_of_maximum_outlets' => (int) $this->input->post('number_of_maximum_outlets'),
                'number_of_maximum_invoices' => (int) $this->input->post('number_of_maximum_invoices'),
                'trail_days' => (int) $this->input->post('trail_days'),
                'free_trial_status' => (int) $this->input->post('trail_days') > 0 ? 'Yes' : 'No',
                'is_recommended' => $this->input->post('is_recommended') ? 'Yes' : 'No',
                'description' => trim((string) $this->input->post('description', true)),
                'price_interval' => 'monthly',
                'payment_type' => 1,
                'del_status' => $this->input->post('archive') ? 'Deleted' : 'Live',
            );
            if ($d['plan_name'] === '') $this->back('Give the plan a name.', false, 'superadmin/plans');
            if ($d['is_recommended'] === 'Yes') $this->db->update('tbl_pricing_plans', array('is_recommended' => 'No'));
            if ($id) $this->db->where('id', $id)->update('tbl_pricing_plans', $d);
            else $this->db->insert('tbl_pricing_plans', $d + array('link_for_paypal' => '', 'link_for_stripe' => ''));
            $this->back('Plan saved.', true, 'superadmin/plans');
        }
        $plans = $this->db->query("SELECT p.*, (SELECT COUNT(*) FROM tbl_companies c WHERE c.plan_id=p.id AND c.del_status='Live' AND c.id>1) restaurants
            FROM tbl_pricing_plans p WHERE p.del_status='Live' ORDER BY p.monthly_cost")->result();
        $this->render('plans', array('title' => 'Plans', 'active' => 'plans', 'plans' => $plans));
    }

    /* ------------------------------------------------------------------- tickets */

    public function tickets() {
        $status = (string) $this->input->get('status', true);
        $this->db->select('t.*, c.business_name')->from('gk_support_tickets t')->join('tbl_companies c', 'c.id=t.company_id', 'left');
        if ($status !== '') $this->db->where('t.status', $status);
        else $this->db->where_in('t.status', array('open', 'pending', 'answered'));
        $rows = $this->db->order_by("FIELD(t.status,'open','pending','answered','closed')", '', false)->order_by('t.last_reply_at', 'DESC')->limit(100)->get()->result();
        $this->render('tickets', array('title' => 'Support tickets', 'active' => 'tickets', 'rows' => $rows, 'status' => $status));
    }

    public function ticket($id = 0) {
        $t = $this->db->select('t.*, c.business_name, c.owner_phone, c.slug')->from('gk_support_tickets t')
            ->join('tbl_companies c', 'c.id=t.company_id', 'left')->where('t.id', (int) $id)->get()->row();
        if (!$t) show_404();
        if ($this->input->method() === 'post') {
            $body = trim((string) $this->input->post('body'));
            $status = in_array($this->input->post('status'), array('answered', 'pending', 'closed', 'open'), true) ? $this->input->post('status') : 'answered';
            $now = date('Y-m-d H:i:s');
            if ($body !== '') {
                $this->db->insert('gk_support_messages', array('ticket_id' => $t->id, 'company_id' => $t->company_id,
                    'user_id' => (int) $this->session->userdata('user_id'), 'is_staff' => 1, 'body' => $body, 'created_at' => $now));
            }
            $this->db->where('id', $t->id)->update('gk_support_tickets', array('status' => $status, 'updated_at' => $now) +
                ($body !== '' ? array('last_reply_at' => $now, 'last_reply_by' => 'staff') : array()));
            $this->back('Ticket updated.', true, 'superadmin/ticket/' . $t->id);
        }
        $msgs = $this->db->select('m.*, u.full_name')->from('gk_support_messages m')->join('tbl_users u', 'u.id=m.user_id', 'left')
            ->where('m.ticket_id', $t->id)->order_by('m.id')->get()->result();
        $this->render('ticket', array('title' => 'Ticket #' . $t->id, 'active' => 'tickets', 't' => $t, 'msgs' => $msgs));
    }

    /* ------------------------------------------------------------------ releases */

    public function releases() {
        if ($this->input->method() === 'post') {
            if ($del = (int) $this->input->post('unpublish')) {
                $this->db->where('id', $del)->update('gk_app_releases', array('is_published' => 0));
                $this->back('Release unpublished. Apps stop offering it on their next check.', true, 'superadmin/releases');
            }
            if ($rid = (int) $this->input->post('rollout_id')) {
                $pct = max(1, min(100, (int) $this->input->post('rollout_percent')));
                $this->db->where('id', $rid)->update('gk_app_releases', array('rollout_percent' => $pct, 'is_published' => 1));
                $this->back("Rollout set to $pct%.", true, 'superadmin/releases');
            }
            $platform = in_array($this->input->post('platform'), array('windows', 'android', 'ios'), true) ? $this->input->post('platform') : 'windows';
            $channel = $this->input->post('channel') === 'beta' ? 'beta' : 'stable';
            $version = trim((string) $this->input->post('version', true));
            $url = trim((string) $this->input->post('download_url', true));
            $sha = strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $this->input->post('sha256')));
            $size = null;
            $source = 'link';
            $notes = (string) $this->input->post('notes', true);

            if ($this->input->post('from_github')) {
                // Read the newest GitHub release of the desktop app and take its Setup .exe.
                $repo = preg_replace('/[^A-Za-z0-9_.\/-]/', '', (string) $this->input->post('github_repo')) ?: gk_setting('desktop_github_repo', 'DERRO12/rojey-desktop');
                gk_save_setting('desktop_github_repo', $repo);
                $rel = $this->github_latest($repo);
                if (!$rel) $this->back('Could not read the latest release of ' . $repo . ' from GitHub.', false, 'superadmin/releases');
                $asset = null;
                foreach ((array) $rel['assets'] as $a) {
                    if (preg_match('/Setup.*\.exe$/i', $a['name'])) { $asset = $a; break; }
                }
                if (!$asset) $this->back('That GitHub release has no Setup .exe file.', false, 'superadmin/releases');
                $platform = 'windows';
                $version = ltrim((string) $rel['tag_name'], 'vV');
                $url = $asset['browser_download_url'];
                $size = (int) $asset['size'];
                if (preg_match('/sha256:([a-f0-9]{64})/i', (string) ($asset['digest'] ?? ''), $m)) $sha = strtolower($m[1]);
                $notes = $notes !== '' ? $notes : mb_substr((string) $rel['body'], 0, 4000);
                $source = 'github';
            } elseif (!empty($_FILES['package']['name'])) {
                // Upload the installer itself; it is served from this server.
                $f = $_FILES['package'];
                $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                if ($f['error'] !== UPLOAD_ERR_OK) $this->back('Upload failed (error ' . (int) $f['error'] . '). The file may be bigger than the server allows.', false, 'superadmin/releases');
                if (!in_array($ext, array('exe', 'msi', 'apk', 'aab', 'zip'), true)) $this->back('Upload an .exe, .msi, .apk, .aab or .zip file.', false, 'superadmin/releases');
                if (!preg_match('/^\d+(\.\d+){0,3}$/', $version)) $this->back('Enter the version, like 2.9.0.', false, 'superadmin/releases');
                $dir = FCPATH . 'uploads/releases/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $name = $platform . '-' . $version . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
                if (!move_uploaded_file($f['tmp_name'], $dir . $name)) $this->back('Could not save the file.', false, 'superadmin/releases');
                $sha = hash_file('sha256', $dir . $name);
                $size = filesize($dir . $name);
                $url = base_url('uploads/releases/' . $name);
                $source = 'upload';
            }

            if (!preg_match('/^\d+(\.\d+){0,3}$/', $version) || !filter_var($url, FILTER_VALIDATE_URL)) {
                $this->back('Enter a version like 2.9.0 and a download link, or upload the file.', false, 'superadmin/releases');
            }
            $parts = array_pad(array_map('intval', explode('.', $version)), 4, 0);
            $code = $parts[0] * 1000000 + $parts[1] * 10000 + $parts[2] * 100 + $parts[3];
            $rollout = max(1, min(100, (int) ($this->input->post('rollout_percent') ?: 100)));
            $this->db->query("INSERT INTO gk_app_releases (platform, channel, version, version_code, download_url, source, sha256, file_size, notes, is_mandatory, rollout_percent, min_supported_version, is_published, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,NOW()) ON DUPLICATE KEY UPDATE download_url=VALUES(download_url), source=VALUES(source), sha256=VALUES(sha256), file_size=VALUES(file_size),
                notes=VALUES(notes), is_mandatory=VALUES(is_mandatory), rollout_percent=VALUES(rollout_percent), min_supported_version=VALUES(min_supported_version), is_published=1",
                array($platform, $channel, $version, $code, $url, $source, strlen($sha) === 64 ? $sha : null, $size,
                    $notes, $this->input->post('is_mandatory') ? 1 : 0, $rollout, trim((string) $this->input->post('min_supported_version', true)) ?: null));
            $this->back("Version $version published for " . ucfirst($platform) . ($channel === 'beta' ? ' (beta)' : '') . ". Apps pick it up on their next check.", true, 'superadmin/releases');
        }
        $rows = $this->db->order_by('platform')->order_by('version_code', 'DESC')->get('gk_app_releases')->result();
        $this->render('releases', array('title' => 'App releases', 'active' => 'releases', 'rows' => $rows,
            'github_repo' => gk_setting('desktop_github_repo', 'DERRO12/rojey-desktop'),
            'upload_limit' => ini_get('upload_max_filesize')));
    }

    private function github_latest($repo) {
        $ch = curl_init('https://api.github.com/repos/' . $repo . '/releases/latest');
        $headers = array('User-Agent: GokatalePOS', 'Accept: application/vnd.github+json');
        if ($tok = getenv('GK_GITHUB_TOKEN')) $headers[] = 'Authorization: Bearer ' . $tok;
        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => $headers));
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $j = $code === 200 ? json_decode($body, true) : null;
        return is_array($j) && !empty($j['tag_name']) ? $j : null;
    }

    /* ------------------------------------------------------------- announcements */

    public function announcements() {
        if ($this->input->method() === 'post') {
            if ($off = (int) $this->input->post('deactivate')) {
                $this->db->where('id', $off)->update('gk_announcements', array('is_active' => 0));
            } else {
                $title = trim((string) $this->input->post('title', true));
                if ($title === '') $this->back('Give it a title.', false, 'superadmin/announcements');
                $this->db->insert('gk_announcements', array('title' => $title, 'body' => (string) $this->input->post('body', true),
                    'level' => in_array($this->input->post('level'), array('info', 'warning', 'success'), true) ? $this->input->post('level') : 'info',
                    'starts_at' => $this->input->post('starts_at') ?: null, 'ends_at' => $this->input->post('ends_at') ?: null,
                    'is_active' => 1, 'created_at' => date('Y-m-d H:i:s')));
            }
            $this->back('Announcements updated.', true, 'superadmin/announcements');
        }
        $rows = $this->db->order_by('id', 'DESC')->limit(50)->get('gk_announcements')->result();
        $this->render('announcements', array('title' => 'Announcements', 'active' => 'announcements', 'rows' => $rows));
    }

    /* ------------------------------------------------------------------ settings */

    public function settings() {
        $keys = array(
            'platform_name' => 'Platform name',
            'support_whatsapp' => 'Support WhatsApp number (with country code)',
            'support_phone' => 'Support phone',
            'support_email' => 'Support email',
            'currency' => 'Billing currency',
            'default_trial_days' => 'Default trial days',
            'grace_days' => 'Grace days after a missed payment',
            'signup_enabled' => 'Allow self-signup (1 = yes, 0 = no)',
            'mobile_money_instructions' => 'Mobile money payment instructions shown to restaurants',
        );
        if ($this->input->method() === 'post') {
            foreach ($keys as $k => $label) {
                gk_save_setting($k, trim((string) $this->input->post($k, true)));
            }
            $this->back('Settings saved.', true, 'superadmin/settings');
        }
        $values = array();
        foreach ($keys as $k => $l) $values[$k] = gk_setting($k);
        $this->render('settings', array('title' => 'Platform settings', 'active' => 'settings', 'keys' => $keys, 'values' => $values));
    }
}
