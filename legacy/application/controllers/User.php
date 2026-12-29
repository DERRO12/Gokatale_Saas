<?php
/*
  ###########################################################
  # PRODUCT NAME: 	iRestora PLUS - Next Gen Restaurant POS
  ###########################################################
  # AUTHER:		Doorsoft
  ###########################################################
  # EMAIL:		info@doorsoft.co
  ###########################################################
  # COPYRIGHTS:		RESERVED BY Door Soft
  ###########################################################
  # WEBSITE:		http://www.doorsoft.co
  ###########################################################
  # This is User Controller
  ###########################################################
 */

defined('BASEPATH') OR exit('No direct script access allowed');

class User extends Cl_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model('Common_model');
         $this->load->model('Authentication_model');
        $this->load->model('User_model');
        $this->User_model->ensureUserScheduleAndSessionSchema();
        $this->Common_model->setDefaultTimezone();
        $this->load->library('form_validation');
        
        if (!$this->session->has_userdata('user_id')) {
            redirect('Authentication/index');
        }

        //start check access function
        $segment_2 = $this->uri->segment(2);
        $segment_3 = $this->uri->segment(3);
        $controller = "291";
        $function = "";
        if($segment_2=="users"){
            $function = "view";
        }elseif($segment_2=="addEditUser" && $segment_3){
            $function = "update";
        }elseif($segment_2=="addEditUser"){
            $function = "add";
        }elseif($segment_2=="deactivateUser"){
            $function = "deactivate";
        }elseif($segment_2=="activateUser"){
            $function = "activate";
        }elseif($segment_2=="deleteUser"){
            $function = "delete";
        }elseif($segment_2=="sessionTracking"){
            $function = "view";
        }else{
            $this->session->set_flashdata('exception_er', lang('menu_not_permit_access'));
            redirect('Authentication/userProfile');
        }

        if(!checkAccess($controller,$function)){
            $this->session->set_flashdata('exception_er', lang('menu_not_permit_access'));
            redirect('Authentication/userProfile');
        }
        //end check access function


        $login_session['active_menu_tmp'] = '';
        $this->session->set_userdata($login_session);
    }


     /**
     * users
     * @access public
     * @return void
     * @param no
     */
    public function users() {
        $company_id = $this->session->userdata('company_id');

        $data = array();
        $data['users'] = $this->User_model->getUsersByCompanyId($company_id, "tbl_users");
        $data['main_content'] = $this->load->view('user/users', $data, TRUE);
        $this->load->view('userHome', $data);
    }
     /**
     * delete User
     * @access public
     * @return void
     * @param int
     */
    /** Gokatale: a restaurant can only manage its own staff, and never the owner or itself. */
    private function gk_guard_user($id, $protect_owner = true) {
        $this->load->helper('gk');
        if (!gk_owned('tbl_users', $id)) gk_deny('User/users');
        $this->gk_guard_admin($id);
        if ($protect_owner) {
            if ((int) $id === (int) $this->session->userdata('user_id')) gk_deny('User/users', 'You cannot do that to your own account.');
            $owner = $this->db->select('owner_email')->where('id', (int) $this->session->userdata('company_id'))->get('tbl_companies')->row();
            $u = $this->db->select('email_address')->where('id', (int) $id)->get('tbl_users')->row();
            if ($owner && $u && $owner->owner_email && strcasecmp($owner->owner_email, $u->email_address) === 0) {
                gk_deny('User/users', 'The business owner account cannot be removed or deactivated.');
            }
        }
    }

    /** Staff who may manage users still cannot change an owner's account (its password would be theirs). */
    private function gk_guard_admin($id) {
        if ($this->session->userdata('role') === 'Admin') return;
        $u = $this->db->select('role')->where('id', (int) $id)->get('tbl_users')->row();
        if ($u && $u->role === 'Admin') gk_deny('User/users', 'Only the business owner can change this account.');
    }

    public function deleteUser($id) {
        $id = $this->custom->encrypt_decrypt($id, 'decrypt');
        $this->gk_guard_user($id);

        $this->Common_model->deleteStatusChange($id, "tbl_users");

        $this->session->set_flashdata('exception',  lang('delete_success'));
        redirect('User/users');
    }
     /**
     * add/Edit User
     * @access public
     * @return void
     * @param int
     */
    public function addEditUser($encrypted_id = "") {
        $str = $this->session->userdata('language_manifesto');
        if($str!="fgjgldkfg"){
            if(isServiceAccessOnly('sGmsJaFJE') && !isFoodCourt()){
                if(!checkCreatePermissionUser()){
                    $this->session->set_flashdata('exception_1',lang('not_permission_user_create_error'));
                    redirect('User/users');
                }
            }
        }

        $id = $this->custom->encrypt_decrypt($encrypted_id, 'decrypt');
        $company_id = $this->session->userdata('company_id');
        $outlet_id = $this->session->userdata('outlet_id');
        $this->load->helper('gk');
        if ($id != '') {
            if (!gk_owned('tbl_users', $id)) gk_deny('User/users');
            $this->gk_guard_admin($id);
            $user_details = $this->Common_model->getDataById($id, "tbl_users");
        } elseif (gk_user_limit_reached($company_id)) {
            gk_deny('User/users', 'Your plan\'s staff limit is reached. Upgrade your plan to add more staff.');
        }
        if (htmlspecialcharscustom($this->input->post('submit'))) {
            // Gokatale: logins are by email across the whole platform, so an email can belong to one user only.
            $gk_email = strtolower(trim((string) $this->input->post('email_address')));
            if ($gk_email !== '') {
                $gk_dup = $this->db->where('LOWER(email_address)', $gk_email)->where('del_status', 'Live');
                if ($id != '') $gk_dup->where('id !=', (int) $id);
                if ($gk_dup->count_all_results('tbl_users') > 0) {
                    gk_deny($id != '' ? 'User/addEditUser/' . $encrypted_id : 'User/addEditUser', 'That email address is already used by another account. Please use a different one.');
                }
            }
            // The role and outlets chosen must be this restaurant's own.
            $gk_role = (int) $this->input->post('role_id');
            if ($gk_role && !gk_owned('tbl_roles', $gk_role)) gk_deny('User/users');
            foreach ((array) $this->input->post('outlets') as $gk_o) {
                if ($gk_o !== '' && !gk_owned('tbl_outlets', $gk_o)) gk_deny('User/users');
            }
            // A PIN must be unique inside the restaurant, or PIN login could open the wrong account.
            $gk_pin = trim((string) $this->input->post('login_pin'));
            if ($gk_pin !== '') {
                $gk_p = $this->db->where('company_id', (int) $company_id)->where('login_pin', $gk_pin)->where('del_status', 'Live');
                if ($id != '') $gk_p->where('id !=', (int) $id);
                if ($gk_p->count_all_results('tbl_users') > 0) {
                    gk_deny($id != '' ? 'User/addEditUser/' . $encrypted_id : 'User/addEditUser', 'Another staff member already uses that PIN. Please choose a different one.');
                }
            }
            $this->form_validation->set_rules('full_name',  lang('name'), 'required|max_length[50]');
            if ($id != '') {
                $post_phone =htmlspecialcharscustom($this->input->post($this->security->xss_clean('phone')));
                $existing_phone = $user_details->phone;
                if ($post_phone != $existing_phone) {
                    $this->form_validation->set_rules('phone',  lang('phone'), "required|numeric");
                } else {
                    $this->form_validation->set_rules('phone',  lang('phone'), "required|numeric");
                }
            } else {
                $this->form_validation->set_rules('phone', lang('phone'), "required|numeric");
            }

            if ($id != '') {
                $post_email_address =htmlspecialcharscustom($this->input->post($this->security->xss_clean('email_address')));
                $post_login_pin =htmlspecialcharscustom($this->input->post($this->security->xss_clean('login_pin')));
                $existing_email_address = $user_details->email_address;
                $existing_login_pin = $user_details->login_pin;
                if ($post_email_address != $existing_email_address) {
                    $this->form_validation->set_rules('email_address',  lang('email_address'), "max_length[50]");
                } else {
                    $this->form_validation->set_rules('email_address',  lang('email_address'), "max_length[50]");
                }

                if ($existing_login_pin != $post_login_pin) {
                    $this->form_validation->set_rules('login_pin',  lang('login_pin'), "required|max_length[4]|min_length[4]|is_unique[tbl_users.login_pin]");
                }

            } else {
                $this->form_validation->set_rules('email_address',  lang('email_address'), "max_length[50]");
            }
            $this->form_validation->set_rules('designation',  lang('designation'), "required|max_length[50]|min_length[3]");

            if($this->input->post($this->security->xss_clean('will_login'))=='Yes' && $id == ""){
                $this->form_validation->set_rules('role_id',  lang('role_id'), "required|max_length[50]");
                $this->form_validation->set_rules('password',  lang('password'), "required|max_length[50]|min_length[6]");
                $this->form_validation->set_rules('confirm_password',  lang('confirm_password'), "required|max_length[50]|min_length[6]|matches[password]");
                $this->form_validation->set_rules('login_pin',  lang('login_pin'), "max_length[4]|min_length[4]|is_unique[tbl_users.login_pin]");
            }
            if ($this->form_validation->run() == TRUE) {
                $ids = '';
                    $language_manifesto = $this->session->userdata('language_manifesto');

                    if(str_rot13($language_manifesto)=="eriutoeri"  && !(isFoodCourt('sGmsJaFJE'))):
                        $outlets =$this->input->post($this->security->xss_clean('outlets'));
                        foreach ($outlets as $k1 => $outlet):
                            $ids.= $outlet;
                            if($k1 < (sizeof($outlets) -1)){
                                $ids.=",";
                            }
                        endforeach;
                      else:
                          $ids = $outlet_id;
                          endif;
                $kitchens = '';
                $kitchens_tmp =$this->input->post($this->security->xss_clean('kitchens'));
                if(isset($kitchens_tmp) && $kitchens_tmp){
                    foreach ($kitchens_tmp as $k1 => $kitchen):
                        $kitchens.= $kitchen;
                        $kitchens.=",";
                    endforeach;
                }

                $user_info = array();
                $user_info['full_name'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('full_name')));
                $user_info['email_address'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('email_address')));
                $user_info['phone'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('phone')));
                $user_info['designation'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('designation')));
                $user_info['login_pin'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('login_pin')));
                $user_info['will_login'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('will_login')));
                $user_info['role_id'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('role_id')));
                $user_info['order_receiving_id'] = '';
                $user_info['kitchens'] = $kitchens;
                $week_days = array('monday','tuesday','wednesday','thursday','friday','saturday','sunday');
                $schedule_starts = $this->input->post('schedule_start');
                $schedule_ends = $this->input->post('schedule_end');
                $schedule_off = $this->input->post('schedule_off');
                $work_schedule = array();
                foreach ($week_days as $day){
                    $is_off = (isset($schedule_off[$day]) && $schedule_off[$day]=='1') ? 1 : 0;
                    $start_time = isset($schedule_starts[$day]) ? htmlspecialcharscustom($schedule_starts[$day]) : '';
                    $end_time = isset($schedule_ends[$day]) ? htmlspecialcharscustom($schedule_ends[$day]) : '';
                    if($is_off){
                        $start_time = '';
                        $end_time = '';
                    }
                    $work_schedule[$day] = array(
                        'off' => $is_off,
                        'start' => $start_time,
                        'end' => $end_time
                    );
                }
                $user_info['work_schedule'] = json_encode($work_schedule);
                if($this->input->post($this->security->xss_clean('will_login'))=='Yes' && $this->input->post($this->security->xss_clean('password'))){
                    $user_info['password'] = gk_password_hash((string) $this->input->post('password'));
                    if($id==''){
                        $user_info['role'] = 'User';   // never from the form: 'Admin' is the business owner
                    }
                }
                if(!isFoodCourt()){
                    $user_info['outlets'] = $ids;
                    $user_info['outlet_id'] = $ids;
                }else{
                    $user_info['outlets'] = $this->session->userdata('outlet_id');;
                    $user_info['outlet_id'] = $this->session->userdata('outlet_id');;
                }
                if ($id == "") {
                    $user_info['company_id'] = $this->session->userdata('company_id');
                    $user_info['created_date'] = date("Y-m-d");
                    $user_info['created_id'] = $this->session->userdata('user_id');
                    $this->Common_model->insertInformation($user_info, "tbl_users");
                    if($this->input->post($this->security->xss_clean('will_login'))=='Yes'){

                    }
                    $this->session->set_flashdata('exception',  lang('insertion_success'));
                } else {
                    $this->Common_model->updateInformation($user_info, $id, "tbl_users");
                    $data['outlets'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_outlets");
                    $this->session->set_flashdata('exception', lang('update_success'));
                }
                redirect('User/users');
            } else {

                if ($id == "") {
                    $data = array();
                    $data['roles'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_roles");
                     $data['waiters'] = $this->Common_model->getAllByCompanyId($company_id, "tbl_users");
                    $data['kitchens'] = $this->Common_model->getAllViaPanel();
                    $data['outlets'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_outlets");
                    $data['main_content'] = $this->load->view('user/addUser', $data, TRUE);
                    $this->load->view('userHome', $data);
                } else {
                    $data = array();
                    $data['encrypted_id'] = $encrypted_id;
                    $data['roles'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_roles");
                    $data['user_details'] = $this->Common_model->getDataById($id, "tbl_users");
                    $data['outlets'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_outlets");
                     $data['waiters'] = $this->Common_model->getAllByCompanyId($company_id, "tbl_users");
                    $data['kitchens'] = $this->Common_model->getAllViaPanel();
                    $data['main_content'] = $this->load->view('user/editUser', $data, TRUE);
                    $this->load->view('userHome', $data);
                }
            }
        } else {
            if ($id == "") {
                $data = array();
                $data['roles'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_roles");
                $data['outlets'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_outlets");
                $data['kitchens'] = $this->Common_model->getAllViaPanel();
                 $data['waiters'] = $this->Common_model->getAllByCompanyId($company_id, "tbl_users");
                $data['main_content'] = $this->load->view('user/addUser', $data, TRUE);
                $this->load->view('userHome', $data);
            } else {
                $data = array();
                $data['encrypted_id'] = $encrypted_id;
                $data['roles'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_roles");
                $data['user_details'] = $this->Common_model->getDataById($id, "tbl_users");
                $data['outlets'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_outlets");
                $data['kitchens'] = $this->Common_model->getAllViaPanel();
                 $data['waiters'] = $this->Common_model->getAllByCompanyId($company_id, "tbl_users");
                $data['main_content'] = $this->load->view('user/editUser', $data, TRUE);
                $this->load->view('userHome', $data);
            }
        }
    }
    /**
     * user session tracking
     * @access public
     * @return void
     * @param string
     */
    public function sessionTracking($encrypted_id='') {
        $company_id = $this->session->userdata('company_id');
        $user_id = '';
        if($encrypted_id!=''){
            $user_id = $this->custom->encrypt_decrypt($encrypted_id, 'decrypt');
        }else{
            $user_id = $this->input->post('user_id');
        }
        $start_date = $this->input->post('start_date');
        $end_date = $this->input->post('end_date');
        if($start_date){
            $start_date = date("Y-m-d",strtotime($start_date));
        }
        if($end_date){
            $end_date = date("Y-m-d",strtotime($end_date));
        }
        $data = array();
        $data['sessions'] = $this->User_model->getUserSessions($company_id,$user_id,$start_date,$end_date);
        $data['users'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_users");
        $data['selected_user_id'] = $user_id;
        $data['start_date'] = $start_date;
        $data['end_date'] = $end_date;
        $data['main_content'] = $this->load->view('user/sessionTracking', $data, TRUE);
        $this->load->view('userHome', $data);
    }
     /**
     * save User Menus Access
     * @access public
     * @return void
     * @param string
     * @param int
     * @param string
     */
     /**
     * deactivate User
     * @access public
     * @return void
     * @param int
     */
    public function deactivateUser($encrypted_id) {
        $id = $this->custom->encrypt_decrypt($encrypted_id, 'decrypt');
        $this->gk_guard_user($id);
        $user_info = array();
        $user_info['active_status'] = 'Inactive';
        $this->Common_model->updateInformation($user_info, $id, "tbl_users");
        $this->session->set_flashdata('exception',lang('user_deactivate'));
        redirect('User/users');
    }
     /**
     * activate User
     * @access public
     * @return void
     * @param int
     */
    public function activateUser($encrypted_id) {
        $id = $this->custom->encrypt_decrypt($encrypted_id, 'decrypt');
        $this->gk_guard_user($id, false);
        $this->load->helper('gk');
        if (gk_user_limit_reached($this->session->userdata('company_id'))) {
            gk_deny('User/users', 'Your plan\'s staff limit is reached. Upgrade your plan to add more staff.');
        }
        $user_info = array();
        $user_info['active_status'] = 'Active';
        $this->Common_model->updateInformation($user_info, $id, "tbl_users");
        $this->session->set_flashdata('exception', lang('user_activate'));
        redirect('User/users');
    }

}
