<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Gokatale POS public website: landing page, pricing, restaurant signup. */
class Site extends Cl_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->helper('gk');
    }

    private function plans() {
        return $this->db->where('del_status', 'Live')->order_by('monthly_cost', 'ASC')->get('tbl_pricing_plans')->result();
    }

    public function index() {
        $this->load->view('gokatale/site/home', array('plans' => $this->plans()));
    }

    public function pricing() {
        redirect(base_url() . '#pricing');
    }

    public function signup() {
        if (gk_setting('signup_enabled', '1') !== '1') {
            $this->load->view('gokatale/site/signup_closed');
            return;
        }
        $plans = $this->plans();
        $data = array('plans' => $plans, 'error' => '', 'old' => array());
        $data['selected_plan'] = (int) $this->input->get('plan') ?: ($plans ? $plans[min(1, count($plans) - 1)]->id : 0);

        if ($this->input->method() === 'post') {
            $in = array(
                'business_name' => trim((string) $this->input->post('business_name', true)),
                'owner_name' => trim((string) $this->input->post('owner_name', true)),
                'email' => strtolower(trim((string) $this->input->post('email', true))),
                'phone' => trim((string) $this->input->post('phone', true)),
                'password' => (string) $this->input->post('password'),
                'plan_id' => (int) $this->input->post('plan_id'),
                'country' => trim((string) $this->input->post('country', true)) ?: 'Uganda',
            );
            $data['old'] = $in;
            $data['selected_plan'] = $in['plan_id'];
            $error = '';
            if (strlen($in['business_name']) < 2) $error = 'Please enter your restaurant name.';
            elseif (strlen($in['owner_name']) < 2) $error = 'Please enter your name.';
            elseif (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || strlen($in['email']) > 50) $error = 'Please enter a valid email address.';
            elseif (strlen(preg_replace('/\D/', '', $in['phone'])) < 9) $error = 'Please enter a valid phone number.';
            elseif (strlen($in['password']) < 8 || strlen($in['password']) > 25) $error = 'Use a password of 8 to 25 characters.';
            elseif ($this->input->post('website')) $error = 'Something went wrong, please try again.'; // honeypot

            if (!$error) {
                try {
                    $r = gk_provision_restaurant($in);
                    $this->session->set_flashdata('gk_welcome', array('slug' => $r['slug'], 'email' => $in['email'], 'business' => $in['business_name']));
                    redirect('welcome');
                    return;
                } catch (Exception $e) {
                    $error = $e->getMessage();
                }
            }
            $data['error'] = $error;
        }
        $this->load->view('gokatale/site/signup', $data);
    }

    public function welcome() {
        $w = $this->session->flashdata('gk_welcome');
        if (!$w) {
            redirect('Authentication/index');
            return;
        }
        $this->load->view('gokatale/site/welcome', array('w' => $w));
    }
}
