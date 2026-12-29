<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'controllers/Sale.php';

/**
 * API endpoints that store orders and sales. They reuse Restora's own Sale controller code
 * (push_online and add_kitchen_sale_by_ajax), so stock deduction, payments, kitchen tickets,
 * notifications and receipts behave exactly as when a cashier uses the web POS.
 *
 *   POST /api/v1/pos/sales   { "client_uid": "...", "outlet_id": 3, "order": { ...Restora order JSON... } }
 *   POST /api/v1/pos/orders  same body, for a running (unpaid) order sent to the kitchen
 */
class Api_v1_sync extends Sale {

    private $ctx;

    public function __construct() {
        // Skip Sale::__construct (it redirects to the login page); set up the same models ourselves.
        CI_Controller::__construct();
        $this->db->query("SET sql_mode=(SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''));");
        $this->load->helper('gk');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Gokatale-Token');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        if ($this->input->method() === 'options') exit;

        $r = gk_api_resolve();
        if (isset($r['error'])) {
            $this->deny($r['error'], $r['code'], array_intersect_key($r, array('removed' => 1)));
        }
        $this->ctx = $r;
        $this->load->model('Authentication_model');
        $this->load->model('Common_model');
        $this->load->model('Sale_model');
        $this->load->library('zatca_invoice');
        $this->load->model('Kitchen_model');
        $this->load->model('Waiter_model');
        $this->load->model('Master_model');
        $this->load->library('form_validation');
        $this->Common_model->setDefaultTimezone();
    }

    private function deny($msg, $code, $extra = array()) {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode(array('ok' => false, 'error' => $msg) + $extra);
        exit;
    }

    private function payload() {
        $b = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($b)) $b = $_POST;
        $order = isset($b['order']) ? $b['order'] : null;
        if (is_string($order)) $order = json_decode($order, true);
        if (!is_array($order) || empty($order['sale_no'])) {
            $this->deny('Send the order as {"order": {...}} with a sale_no.', 422);
        }
        $allowed = gk_user_outlet_ids($this->ctx['user']);
        $oid = isset($b['outlet_id']) ? (int) $b['outlet_id'] : (int) $this->ctx['outlet_id'];
        if (!in_array($oid, $allowed, true)) $this->deny('You cannot sell in this outlet.', 403);
        $uid = isset($b['client_uid']) ? substr(preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string) $b['client_uid']), 0, 64) : '';
        // The cashier on the device is the token's user, never a user id sent in the body.
        $order['user_id'] = (string) $this->ctx['user']->id;
        $order['user_name'] = $this->ctx['user']->full_name;
        return array($order, $oid, $uid);
    }

    /** Runs a Restora Sale method with a prepared $_POST and returns its decoded JSON output. */
    private function run_restora($method, array $post) {
        $_POST = $post;
        ob_start();
        $this->$method();
        $out = ob_get_clean();
        $final = $this->output->get_output();
        $raw = trim($out . $final);
        $this->output->set_output('');
        $j = json_decode($raw, true);
        return array($j, $raw, http_response_code());
    }

    private function session_for($oid, array $order) {
        gk_api_session($this->ctx, $oid);
        if (!empty($order['counter_id']) && $this->db->where('id', (int) $order['counter_id'])->where('outlet_id', $oid)->count_all_results('tbl_counters')) {
            $this->session->set_userdata('counter_id', (int) $order['counter_id']);
        }
    }

    private function respond($data, $code = 200) {
        $this->output->set_status_header($code)->set_content_type('application/json', 'utf-8')->set_output(json_encode($data));
    }

    public function api_sales() {
        list($order, $oid, $uid) = $this->payload();
        $cid = (int) $this->ctx['company']->id;
        if ($uid !== '') {
            // One request per sale at a time: a retry that arrives while the first try is still
            // saving waits here, then sees the receipt and answers "duplicate".
            $this->db->query('SELECT GET_LOCK(?, 20) AS l', array('gk_uid:' . $cid . ':' . $oid . ':' . md5($uid)));
            $seen = $this->db->where('company_id', $cid)->where('outlet_id', $oid)->where('client_uid', $uid)->get('gk_sync_receipts')->row();
            if ($seen && $seen->sale_id) {
                return $this->respond(array('ok' => true, 'duplicate' => true, 'sale_id' => (int) $seen->sale_id, 'sale_no' => $seen->sale_no));
            }
        }
        $this->session_for($oid, $order);
        list($j, $raw, $status) = $this->run_restora('push_online', array('orders' => json_encode($order), 'sales_id' => $uid));
        $sale = $this->db->select('id, sale_no')->where('company_id', $cid)->where('outlet_id', $oid)->where('sale_no', $order['sale_no'])
            ->where('del_status', 'Live')->order_by('id', 'DESC')->get('tbl_sales')->row();
        if (!$sale) {
            log_message('error', 'api pos/sales failed: ' . substr($raw, 0, 500));
            return $this->respond(array('ok' => false, 'error' => is_array($j) && isset($j['message']) ? $j['message'] : 'The sale could not be saved, please retry.'), $status >= 400 ? $status : 500);
        }
        if ($uid !== '') {
            $this->db->query("INSERT IGNORE INTO gk_sync_receipts (company_id, outlet_id, client_uid, sale_id, sale_no, created_at) VALUES (?,?,?,?,?,NOW())",
                array($cid, $oid, $uid, $sale->id, $sale->sale_no));
        }
        $this->respond(array('ok' => true, 'duplicate' => false, 'sale_id' => (int) $sale->id, 'sale_no' => $sale->sale_no), 201);
    }

    public function api_orders() {
        list($order, $oid, $uid) = $this->payload();
        $this->session_for($oid, $order);
        list($j, $raw, $status) = $this->run_restora('add_kitchen_sale_by_ajax', array('order' => json_encode($order), 'is_self_order' => '', 'close_order' => '0'));
        $row = $this->db->select('id, sale_no')->where('company_id', $this->ctx['company']->id)->where('outlet_id', $oid)
            ->where('sale_no', $order['sale_no'])->order_by('id', 'DESC')->get('tbl_kitchen_sales')->row();
        if (!$row) {
            log_message('error', 'api pos/orders failed: ' . substr($raw, 0, 500));
            return $this->respond(array('ok' => false, 'error' => 'The order could not be sent to the kitchen, please retry.'), 500);
        }
        $this->respond(array('ok' => true, 'kitchen_order_id' => (int) $row->id, 'sale_no' => $row->sale_no, 'restora' => $j), 201);
    }
}
