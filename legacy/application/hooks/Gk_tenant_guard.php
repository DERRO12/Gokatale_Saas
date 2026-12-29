<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Runs after every controller is built. For a logged-in back-office user it:
 *  - reloads the user's permissions from the database, so a change the restaurant admin makes
 *    to a role or a user applies on the user's next click, not at their next login;
 *  - logs the user out straight away if they were deactivated or deleted, or if their
 *    restaurant was suspended or its subscription ended.
 */
require_once __DIR__ . '/Gk_ownership.php';

class Gk_tenant_guard {

    /**
     * What a visitor who is not logged in may open. A controller that is not listed checks the login itself; in the listed
     * ones only these methods answer, because the rest are staff tools that never asked who is calling.
     */
    private static $public = array(
        'authentication' => array('index', 'logincheck', 'forgotpassword', 'sendautopassword', 'forgotpasswordstepone', 'forgotpasswordsteptwo',
            'forgotpasswordstepdone', 'securityquestion', 'logout', 'setlanguage', 'qr_code_invoice', 'is_online', 'check_internet', 'paymentnotclear',
            'app_login', 'app_kitchens', 'impersonate', 'first_login', 'backtomainpage'),
        'frontend' => array(), 'order' => array(), 'paymentcontroller' => array(), 'update' => array(),
    );

    /** Old Restora tools with no page left, or that could change every business at once. Closed for everyone. */
    private static $closed = array(
        'authentication/checkinn', 'authentication/updateordersuccess', 'authentication/redirecturl', 'authentication/hst', 'authentication/mc',
        'authentication/ds', 'authentication/getsaas', 'authentication/signupcompany', 'authentication/active_company', 'authentication/subscribeemail',
        'paymentcontroller/paymentstatus', 'paymentcontroller/updateordersuccess', 'paymentcontroller/payment_saas', 'paymentcontroller/stripepaymentsaas',
        'paymentcontroller/add_kitchen_sale_by_ajax', 'frontend/updateordersuccess',
        // Hands over the database of every business; the server makes its own backup each night (deploy/install.sh).
        'authentication/databasebackup',
    );

    /** Whole controllers closed for everyone: Restora's updater downloads and installs code from outside and can delete folders. */
    private static $closedControllers = array('update');

    /** Settings pages that never asked for a right of their own: the owner, or staff with the right to the settings. */
    private static $settings = array(
        'frontend' => array('apisetting', 'bannersection', 'servicesection', 'exploremenusection', 'socialmedia', 'addeditexplore', 'contactlist', 'deletecontact',
            'explores', 'deleteexplore', 'googlemap', 'aboutuscontent', 'commonmenupage', 'social_login_setting', 'addeditphoto', 'photos', 'deletephoto',
            'paymentsetting', 'emailsetting', 'whatsappsetting', 'websitewhitelabel', 'availableonlinefoods'),
        'authentication' => array('smssetting', 'reservationsetting', 'saveitemimage'),
        'order' => array('onlineandselfordersetting', 'setopeningclosingtime'),
    );

    /** The old single-restaurant website, which showed one site for every business. Each business has its own page now. */
    private static $oldSite = array(
        'frontend' => array('index', 'aboutus', 'contactus', 'oldorders', 'orderdetails', 'ordersuccess', 'reservations', 'forgotpassword', 'menupage',
            'menuitemdetails', 'singleitemorder', 'explores', 'login', 'register', 'checkoutpage'),
        'authentication' => array('frontend', 'landing', 'plan', 'payment', 'singup', 'reservation', 'currentplandetails'),
        'paymentcontroller' => array('paymenterror'),
    );

    /** Closed tools for everyone; staff tools for visitors. */
    private function closedToVisitors($CI, $uid) {
        $c = strtolower((string) $CI->uri->rsegment(1));
        $m = strtolower((string) $CI->uri->rsegment(2));
        if (in_array($c, self::$closedControllers, true) || in_array("$c/$m", self::$closed, true)) show_404();
        if ($uid && isset(self::$oldSite[$c]) && in_array($m, self::$oldSite[$c], true)) redirect('overview');
        if ($uid || !isset(self::$public[$c]) || in_array($m, self::$public[$c], true)) return;
        if ($CI->input->is_ajax_request() || $CI->input->method() === 'post') {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(array('status' => false, 'logged_out' => true, 'message' => 'Please log in again.'));
            exit;
        }
        if ($c === 'frontend' && $m === 'register') redirect('signup');
        if ($c === 'frontend' && $m === 'forgotpassword') redirect('reset-password');
        // The old single-restaurant website: each business has its own page now.
        if ($c === 'frontend' && $m !== 'login' || $c === 'paymentcontroller' || $c === 'authentication' && $m === 'frontend') redirect(base_url());
        redirect('Authentication/index');
    }

    public function refresh() {
        $CI =& get_instance();
        if (is_cli() || !isset($CI->session) || !isset($CI->db)) return;
        $uid = (int) $CI->session->userdata('user_id');
        if ($CI->session->userdata('gk_api')) return;
        $this->closedToVisitors($CI, $uid);
        if (!$uid) return;
        $CI->load->helper('gk');

        $user = $CI->db->select('id, company_id, role, role_id, designation, active_status, del_status, outlets, is_super_admin')
            ->where('id', $uid)->get('tbl_users')->row();
        $company = $user ? $CI->db->where('id', $user->company_id)->get('tbl_companies')->row() : null;
        $reason = '';
        if (!$user || $user->del_status !== 'Live' || $user->active_status !== 'Active') {
            $reason = 'Your account was changed by your administrator. Please log in again.';
        } elseif ((int) $user->company_id !== (int) $CI->session->userdata('company_id')) {
            $reason = 'Please log in again.';
        } elseif (!$company || $company->del_status !== 'Live') {
            $reason = 'This business was removed from Gokatale. Please contact support.';
        } elseif ($company && (int) $company->id !== 1 && !$CI->session->userdata('gk_impersonated_by')) {
            // Support sessions from the super admin can open an expired or suspended restaurant.
            $state = gk_subscription_state($company);
            if (!$state['can_use']) {
                $reason = $state['status'] === 'suspended'
                    ? 'This business is suspended. Please contact support.'
                    : 'Your subscription has ended. Please renew to continue.';
            }
        }
        if ($reason !== '') {
            $this->logout($CI, $reason);
            return;
        }

        // The chosen outlet must belong to this restaurant; otherwise forget it so it is chosen again.
        $sessOutlet = (int) $CI->session->userdata('outlet_id');
        if ($sessOutlet && !$CI->db->where('id', $sessOutlet)->where('company_id', (int) $user->company_id)->count_all_results('tbl_outlets')) {
            $CI->session->unset_userdata(array('outlet_id', 'outlet_name', 'register_status', 'counter_id', 'counter_name'));
            if ($CI->uri->segment(1) !== 'Outlet' && !$CI->input->is_ajax_request()) {
                redirect('Outlet/outlets');
            }
        }

        // A record number of another business, in the address or in a form: nothing is read or changed.
        $foreign = Gk_ownership::foreign($CI);
        if ($foreign !== '') {
            log_message('error', 'Refused: user ' . $uid . ' of business ' . (int) $user->company_id . ' asked for a ' . $foreign . ' record of another business at ' . $CI->uri->uri_string());
            if ($CI->input->is_ajax_request()) {
                http_response_code(404);
                header('Content-Type: application/json');
                echo json_encode(array('status' => false, 'message' => 'This record was not found.'));
                exit;
            }
            $CI->session->set_flashdata('exception_er', 'This record was not found.');
            redirect('Authentication/userProfile');
        }

        // Same rules as Restora's login: admins get every function, others get their role's list.
        if ($user->role === 'Admin') {
            $rows = $CI->db->select('function_name, parent_id')->get('tbl_access')->result();
        } else {
            $rows = $CI->db->select('a.function_name, a.parent_id')->from('tbl_role_access ra')
                ->join('tbl_access a', 'a.id = ra.access_child_id')
                ->join('tbl_roles r', 'r.id = ra.role_id')
                ->where('ra.role_id', (int) $user->role_id)
                ->where('r.company_id', (int) $user->company_id)
                ->where("(ra.del_status='Live' OR ra.del_status IS NULL)", null, false)
                ->get()->result();
        }
        // Features the restaurant's plan leaves out are taken out of everyone's rights, the owner's too.
        require_once FCPATH . '../resources/gk/plan_features.php';
        $blocked = array();
        if ($company && (int) $company->id !== 1 && !empty($company->plan_id)) {
            $plan = $CI->db->select('gk_features')->where('id', (int) $company->plan_id)->get('tbl_pricing_plans')->row();
            $blocked = gk_plan_blocked_modules($plan ? $plan->gk_features : null);
        }
        // Platform-only tools: the software updater, licence uninstall and plugin installer change
        // the whole server, so restaurants never get them, whatever their plan.
        if ($company && (int) $company->id !== 1) $blocked = array_values(array_unique(array_merge($blocked, array(60, 62, 316))));
        $access = array();
        foreach ($rows as $r) {
            if (!in_array((int) $r->parent_id, $blocked, true)) $access[] = $r->function_name . '-' . $r->parent_id;
        }
        $CI->session->set_userdata('gk_blocked_modules', $blocked);
        $c = strtolower((string) $CI->uri->rsegment(1));
        $m = strtolower((string) $CI->uri->rsegment(2));
        if ($user->role !== 'Admin' && isset(self::$settings[$c]) && in_array($m, self::$settings[$c], true)
            && !in_array('all_setting-358', $access, true) && !($m === 'whatsappsetting' && in_array('view-332', $access, true))) {
            if ($CI->input->is_ajax_request()) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(array('status' => false, 'message' => 'You do not have the right to do this.'));
                exit;
            }
            $CI->session->set_flashdata('exception_er', lang('menu_not_permit_access'));
            redirect('Authentication/userProfile');
        }
        // A page of a left-out feature, opened by its address: explain instead of showing it.
        $module = $blocked ? gk_plan_path_module($CI->uri->uri_string()) : 0;
        if ($module && in_array($module, $blocked, true)) {
            $feature = gk_plan_feature_of_module($module);
            if ($CI->input->is_ajax_request()) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(array('status' => false, 'message' => 'This feature is not in your plan.'));
                exit;
            }
            redirect('upgrade?feature=' . urlencode((string) $feature));
        }
        // A shop has no kitchens, waiters, tables or modifiers: an old link or bookmark to them opens the dashboard,
        // and the shared pages, exports and receipts use shop words.
        if (function_exists('gk_is_retail') && gk_is_retail()) {
            require_once FCPATH . '../resources/gk/sidenav.php';
            if ($CI->input->method() === 'get' && !$CI->input->is_ajax_request() && gk_retail_hides($CI->uri->uri_string())) redirect('overview');
            if (($CI->session->userdata('language') ?: 'english') === 'english') {
                $CI->lang->language = array_merge($CI->lang->language, array('dine' => 'Counter sale', 'take_away' => 'Counter sale', 'waiter' => 'Served by',
                    'order_type' => 'Sale type', 'No_Print' => 'Do not print by itself', 'order_type_details' => '', 'DI' => '', 'TA' => '', 'De' => ''));
            }
        }
        $CI->session->set_userdata(array(
            'function_access' => $access,
            'role' => $user->role,
            'designation' => $user->designation,
            'session_outlets' => $user->outlets,
        ));
    }

    private function logout($CI, $message) {
        // Clear the login but keep the session alive long enough to carry the message.
        $keys = array_diff(array_keys((array) $CI->session->userdata()), array('__ci_last_regenerate', '__ci_vars'));
        $CI->session->unset_userdata($keys);
        $CI->session->sess_regenerate(true);
        $is_ajax = $CI->input->is_ajax_request();
        if ($is_ajax) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(array('status' => false, 'logged_out' => true, 'message' => $message));
            exit;
        }
        $CI->session->set_flashdata('exception_1', $message);
        $seg = strtolower((string) $CI->uri->segment(1));
        if (!in_array($seg, array('authentication', 'site', 'signup', 'welcome', ''), true)) {
            redirect('Authentication/index');
        }
    }
}
