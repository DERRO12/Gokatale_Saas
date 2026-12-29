<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Payments extends Cl_Controller {

    private $debug_log_dir;

    public function __construct() {
        parent::__construct();
        $this->load->library('YoPaymentsService');
        $this->debug_log_dir = APPPATH . 'cache' . DIRECTORY_SEPARATOR . 'yopayments_logs';
    }

    public function initiate_mobile_money() {
        if (!$this->input->is_ajax_request()) {
            exit('No direct script access allowed');
        }
        if (!$this->session->userdata('user_id')) {
            echo json_encode(array('status' => 'error', 'message' => 'Unauthorized request'));
            return;
        }
        $this->release_session_lock();

        $order_id = trim((string)$this->input->post('order_id'));
        $amount = trim((string)$this->input->post('amount'));
        $phone = trim((string)$this->input->post('phone_number'));

        if ($phone === '' || $amount === '') {
            echo json_encode(array('status' => 'error', 'message' => 'Phone and amount are required'));
            return;
        }

        $response = $this->yopaymentsservice->initiate_payment($phone, $amount, 'POS Order #' . ($order_id ? $order_id : time()));
        $this->write_debug_log('initiate', array(
            'order_id' => $order_id,
            'amount' => $amount,
            'phone' => $phone,
            'response' => $response
        ));

        if (isset($response['Status']) && strtoupper((string)$response['Status']) === 'OK') {
            echo json_encode(array(
                'status' => 'success',
                'transaction_reference' => isset($response['TransactionReference']) ? $response['TransactionReference'] : '',
                'private_transaction_reference' => isset($response['ExternalReference']) ? $response['ExternalReference'] : '',
                'yo_response' => $response
            ));
            return;
        }

        $message = $this->extract_yo_message($response, 'Payment initiation failed');

        echo json_encode(array('status' => 'error', 'message' => $message, 'yo_response' => $response));
    }

    public function check_status($ref = '') {
        if (!$this->input->is_ajax_request()) {
            exit('No direct script access allowed');
        }
        if (!$this->session->userdata('user_id')) {
            echo json_encode(array('status' => 'failed', 'message' => 'Unauthorized request'));
            return;
        }
        $this->release_session_lock();

        $ref = trim((string)$ref);
        if ($ref === '') {
            echo json_encode(array('status' => 'failed', 'message' => 'Missing transaction reference'));
            return;
        }

        $private_ref = trim((string) $this->input->get('private_ref'));
        // Only the payment company's own answer counts. Anyone can call yo_callback, so what arrives there proves nothing.
        $response_source = 'status_poll';
        $response = $this->yopaymentsservice->check_status($ref, $private_ref !== '' ? $private_ref : null);
        $gateway_status = isset($response['Status']) ? strtoupper(trim((string)$response['Status'])) : '';
        $gateway_status_code = isset($response['StatusCode']) ? trim((string)$response['StatusCode']) : '';
        $gateway_status_code_int = is_numeric($gateway_status_code) ? (int) $gateway_status_code : null;
        $status = isset($response['TransactionStatus']) ? strtoupper(trim((string)$response['TransactionStatus'])) : '';
        $message = $this->extract_yo_message($response, '');
        $status_message = strtoupper($message);
        $error_message = isset($response['ErrorMessage']) ? strtoupper(trim((string)$response['ErrorMessage'])) : '';
        $error_code = isset($response['ErrorMessageCode']) ? trim((string)$response['ErrorMessageCode']) : '';
        $final_status = 'pending';

        $success_statuses = array('SUCCEEDED', 'SUCCESSFUL', 'COMPLETE', 'COMPLETED', 'PAID');
        $has_success_keyword = preg_match('/\b(SUCCEEDED|SUCCESSFUL|COMPLETED|COMPLETE|PAID)\b/', $status_message) === 1;
        $has_failure_keyword = preg_match('/\b(FAILED|FAIL|ERROR|UNSUCCESSFUL|DECLINED|CANCELLED|CANCELED|REJECTED)\b/', $status_message) === 1;
        if ((in_array($status, $success_statuses, true) || $has_success_keyword) && !$has_failure_keyword) {
            $final_status = 'success';
            $this->write_debug_log('check_status', array(
                'ref' => $ref,
                'private_ref' => $private_ref,
                'source' => $response_source,
                'final_status' => $final_status,
                'response' => $response
            ));
            echo json_encode(array(
                'status' => 'success',
                'message' => $message,
                'yo_status' => $status,
                'yo_response' => $response
            ));
            return;
        }

        if ($gateway_status_code === 'TRANSPORT_ERROR') {
            $final_status = 'pending';
            $this->write_debug_log('check_status', array(
                'ref' => $ref,
                'private_ref' => $private_ref,
                'source' => $response_source,
                'final_status' => $final_status,
                'response' => $response
            ));
            echo json_encode(array(
                'status' => 'pending',
                'message' => $message !== '' ? $message : 'Payment status could not be verified yet. Retrying...',
                'yo_status' => 'PENDING',
                'yo_response' => $response
            ));
            return;
        }

        $explicit_failed_status_codes = array(
            2, 3, 7, 8, 10, 11, 14, 15, 16, 18, 19, 22, 24, 26, 28
        );
        if ($gateway_status_code_int !== null && in_array($gateway_status_code_int, $explicit_failed_status_codes, true)) {
            $final_status = 'failed';
            $this->write_debug_log('check_status', array(
                'ref' => $ref,
                'private_ref' => $private_ref,
                'source' => $response_source,
                'final_status' => $final_status,
                'response' => $response
            ));
            echo json_encode(array(
                'status' => 'failed',
                'message' => $message,
                'yo_status' => $status,
                'yo_response' => $response
            ));
            return;
        }

        $explicit_pending_status_codes = array(1, 27);
        if ($gateway_status_code_int !== null && in_array($gateway_status_code_int, $explicit_pending_status_codes, true)) {
            $final_status = 'pending';
            $this->write_debug_log('check_status', array(
                'ref' => $ref,
                'private_ref' => $private_ref,
                'source' => $response_source,
                'final_status' => $final_status,
                'response' => $response
            ));
            echo json_encode(array(
                'status' => 'pending',
                'message' => $message,
                'yo_status' => $status !== '' ? $status : 'PENDING',
                'yo_response' => $response
            ));
            return;
        }

        $explicit_indeterminate_status_codes = array(4, 5, 6, 9, 12, 13, 20, 21, 23, 25);
        if ($gateway_status_code_int !== null && in_array($gateway_status_code_int, $explicit_indeterminate_status_codes, true)) {
            $final_status = 'pending';
            $this->write_debug_log('check_status', array(
                'ref' => $ref,
                'private_ref' => $private_ref,
                'source' => $response_source,
                'final_status' => $final_status,
                'response' => $response
            ));
            echo json_encode(array(
                'status' => 'pending',
                'message' => $message !== '' ? $message : 'Payment status is indeterminate. Please verify before retrying.',
                'yo_status' => $status !== '' ? $status : 'INDETERMINATE',
                'yo_response' => $response
            ));
            return;
        }

        $is_failed = false;
        $failed_tokens = array('FAIL', 'ERROR', 'REJECT', 'DECLIN', 'CANCEL', 'EXPIRE', 'TIMEOUT', 'REVERS', 'UNSUCCESS', 'INVALID', 'INTERRUPT', 'ABORT', 'DENIED', 'NOT APPROVED', 'NOT AUTHORISED', 'NOT AUTHORIZED', 'INSUFFICIENT');
        foreach ($failed_tokens as $token) {
            if (
                (strpos($status, $token) !== false) ||
                (strpos($status_message, $token) !== false) ||
                (strpos($error_message, $token) !== false)
            ) {
                $is_failed = true;
                break;
            }
        }
        if (!$is_failed && $gateway_status === 'ERROR') {
            $is_failed = true;
        }
        if (!$is_failed && ($error_code !== '' || $error_message !== '')) {
            $is_failed = true;
        }
        if (!$is_failed && $gateway_status_code !== '' && $gateway_status_code !== '0' && $status === '') {
            $is_failed = true;
        }
        if ($is_failed) {
            $final_status = 'failed';
            $this->write_debug_log('check_status', array(
                'ref' => $ref,
                'private_ref' => $private_ref,
                'source' => $response_source,
                'final_status' => $final_status,
                'response' => $response
            ));
            echo json_encode(array(
                'status' => 'failed',
                'message' => $message,
                'yo_status' => $status,
                'yo_response' => $response
            ));
            return;
        }

        $this->write_debug_log('check_status', array(
            'ref' => $ref,
            'private_ref' => $private_ref,
            'source' => $response_source,
            'final_status' => $final_status,
            'response' => $response
        ));
        echo json_encode(array(
            'status' => 'pending',
            'message' => $message,
            'yo_status' => $status,
            'yo_response' => $response
        ));
    }

    /** The payment company calls this when a payment ends. The till asks the company itself (check_status), so nothing is kept from here. */
    public function yo_callback($type = 'success') {
        $this->output->set_content_type('text/plain')->set_status_header(200)->set_output('OK');
    }

    private function extract_yo_message($response, $default = '') {
        if (isset($response['ErrorMessage']) && trim((string)$response['ErrorMessage']) !== '') {
            return trim((string)$response['ErrorMessage']);
        }

        if (isset($response['StatusMessage']) && trim((string)$response['StatusMessage']) !== '') {
            return trim((string)$response['StatusMessage']);
        }

        return $default;
    }

    private function write_debug_log($type, $data) {
        $dir = $this->debug_log_dir;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $line = json_encode(array(
            'timestamp' => date('c'),
            'type' => $type,
            'data' => $data
        )) . PHP_EOL;

        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'yopayments.log', $line, FILE_APPEND);
    }

    private function release_session_lock() {
        if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
            return;
        }

        if (function_exists('session_id') && session_id() !== '') {
            @session_write_close();
        }
    }
}
