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
  # This is POSChecker Controller
  ###########################################################
 */
defined('BASEPATH') OR exit('No direct script access allowed');

class POSChecker extends Cl_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model('Authentication_model');
        $this->load->model('Common_model');
        $this->load->model('Attendance_model');
        $this->load->library('form_validation');
        $this->Common_model->setDefaultTimezone();
    }
    /**
     * "Open POS": sends the person who is logged in to the till of the outlet they chose. It never signs anyone in:
     * the user, outlet and business always come from the session, never from the address.
     */
    public function posAndWaiterMiddleman() {
        $user_id = (int) $this->session->userdata('user_id');
        if (!$user_id) {
            redirect('Authentication/index');
        }
        $outlet_id = (int) $this->session->userdata('outlet_id');
        if (!$outlet_id) {
            $this->session->set_flashdata('exception_2', 'Please click on green Enter button of an outlet');
            redirect('Outlet/outlets');
        }
        $this->session->set_userdata('is_waiter', 'No');
        redirect('Sale/POS/' . $user_id . '/' . $outlet_id);
    }

    /** QR codes on the tables (self-order/<table>/<outlet>/...): the business's own order page, for that table. */
    public function posAndSelfOrderMiddleman($table_id = '', $outlet_id = '') {
        $this->orderPage((int) $outlet_id, (int) $table_id);
    }

    /** Old online-order links: the business's own order page. */
    public function posAndOnlineOrderMiddleman($outlet_id = '') {
        $this->orderPage((int) $outlet_id);
    }

    private function orderPage($outlet_id, $table_id = 0) {
        $row = $this->db->select('o.id, o.gk_wa_enabled, c.slug')->from('tbl_outlets o')->join('tbl_companies c', 'c.id = o.company_id')
            ->where('o.id', $outlet_id)->where('o.del_status', 'Live')->where('c.del_status', 'Live')->get()->row();
        if (!$row || !$row->slug) {
            show_404();
        }
        if (!$row->gk_wa_enabled) redirect('order/' . $row->slug);   // says that orders are closed
        $table = $table_id ? $this->db->select('id')->where('id', $table_id)->where('outlet_id', $outlet_id)->where('del_status', 'Live')->get('tbl_tables')->row() : null;
        redirect('order/' . $row->slug . '/' . $row->id . ($table ? '?table=' . (int) $table->id : ''));
    }
}
