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
  # This is Purchase Controller
  ###########################################################
 */

defined('BASEPATH') OR exit('No direct script access allowed');

class Purchase extends Cl_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->helper('gk');
         

        $this->load->model('Authentication_model');
        $this->load->model('Purchase_model');
        $this->load->model('Master_model');
        $this->load->model('Common_model');
        $this->Common_model->setDefaultTimezone();
        $this->load->library('form_validation');
        
        if (!$this->session->has_userdata('user_id')) {
            redirect('Authentication/index');
        }
        if (!$this->session->has_userdata('outlet_id')) {
            $this->session->set_flashdata('exception_2', lang('please_click_green_button'));

            $this->session->set_userdata("clicked_controller", $this->uri->segment(1));
            $this->session->set_userdata("clicked_method", $this->uri->segment(2));
            redirect('Outlet/outlets');
        }
        //start check access function
        $segment_2 = $this->uri->segment(2);
        $segment_3 = $this->uri->segment(3);
        $controller = "106";
        $function = "";

        if($segment_2=="purchases" || $segment_2=="barcode"){
            $function = "view";
        }elseif(($segment_2=="addEditPurchase" || $segment_2=="getSupplierList" || $segment_2=="addNewSupplierByAjax") && $segment_3){
            $function = "update";
        }elseif($segment_2=="purchaseDetails" && $segment_3){
            $function = "view_details";
        }elseif($segment_2=="addEditPurchase" || $segment_2=="getSupplierList" || $segment_2=="addNewSupplierByAjax" || $segment_2=="supplierInvoice"){
            $function = "add";
        }elseif($segment_2=="deletePurchase"){
            $function = "delete";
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
     * purchases info
     * @access public
     * @return void
     * @param no
     */
    public function purchases() {
        $outlet_id = $this->session->userdata('outlet_id');
        $data = array();
        $data['purchases'] = gk_outlet_rows_in_range("tbl_purchase", $outlet_id);
        $this->stillOwed($data['purchases'], (int) $outlet_id);
        $data['main_content'] = $this->load->view('purchase/purchases', $data, TRUE);
        $this->load->view('userHome', $data);
    }
    /** What is still owed on each purchase after the payments made to its supplier since. */
    private function stillOwed($purchases, $outlet_id) {
        if (!$purchases) return;
        require_once FCPATH . '../resources/gk/dues.php';
        $debts = $this->db->query("SELECT id, gk_doc_id as doc, supplier_id as who, outlet_id, date as day, due as amount FROM tbl_purchase WHERE outlet_id=? AND del_status='Live' AND due>0 ORDER BY id", array($outlet_id))->result();
        foreach ($this->db->query("SELECT 0 as id, NULL as doc, person_id as who, outlet_id, '' as day, amount FROM gk_opening_balances WHERE " . gk_opening_where('supplier', $outlet_id))->result() as $o) $debts[] = $o;
        gk_dues_share($debts, $this->db->query("SELECT gk_doc_id as doc, supplier_id as who, outlet_id, amount FROM tbl_supplier_payments WHERE outlet_id=? AND del_status='Live'", array($outlet_id))->result());
        $left = array();
        foreach ($debts as $d) $left[$d->id] = $d->left;
        foreach ($purchases as $p) {
            if (!isset($left[$p->id])) continue;
            $p->paid = $p->grand_total - $left[$p->id];
            $p->due = $left[$p->id];
        }
    }
    /** The supplier's invoice number typed on Stock in: was it received before, and with which goods? */
    public function supplierInvoice() {
        $no = trim((string) $this->input->get('no'));
        $rows = $no === '' ? array() : $this->db->query("SELECT p.id, p.reference_no, p.date, p.supplier_id, p.grand_total, s.name FROM tbl_purchase p LEFT JOIN tbl_suppliers s ON s.id=p.supplier_id
            WHERE p.outlet_id=? AND p.gk_supplier_invoice=? AND p.del_status='Live' AND p.id<>? ORDER BY p.id DESC LIMIT 3", array((int) $this->session->userdata('outlet_id'), $no, (int) $this->input->get('not')))->result();
        foreach ($rows as $r) {
            $r->goods = array_map(function ($g) { return $g->name . ' x ' . (float) $g->quantity_amount; }, $this->db->query("SELECT i.name, p.quantity_amount FROM tbl_purchase_ingredients p JOIN tbl_ingredients i ON i.id=p.ingredient_id WHERE p.purchase_id=? AND p.del_status='Live' ORDER BY p.id LIMIT 30", array((int) $r->id))->result());
            $r->text = 'Received before as ' . $r->reference_no . ' from ' . $r->name . ' on ' . date('j M Y', strtotime($r->date)) . ', total ' . number_format((float) $r->grand_total) . ': ' . implode(', ', $r->goods);
        }
        $this->output->set_content_type('application/json')->set_output(json_encode($rows));
    }
    /** LPOs whose goods have not all arrived, with the lines still to come, for "From an LPO" on Stock in. */
    private function waitingLpos() {
        if (!checkAccess(910, 'receive')) return null;
        $out = array();
        $docs = $this->db->query("SELECT id, number, doc_date, supplier_id, customer_name, subtotal, total FROM gk_docs WHERE company_id=? AND outlet_id=? AND kind='lpo' AND del_status='Live' AND status IN ('open','part received') ORDER BY id DESC LIMIT 300",
            array((int) $this->session->userdata('company_id'), (int) $this->session->userdata('outlet_id')))->result();
        foreach ($docs as $d) {
            $lines = array(); $loose = array();
            foreach ($this->db->query("SELECT l.name as typed, l.price, l.qty-l.received_qty as rest, i.id, i.name, i.code, u.unit_name FROM gk_doc_items l
                LEFT JOIN tbl_ingredients i ON i.id=l.food_menu_id AND i.company_id=? AND i.del_status='Live' LEFT JOIN tbl_units u ON u.id=i.purchase_unit_id
                WHERE l.doc_id=? AND l.qty>l.received_qty ORDER BY l.id", array((int) $this->session->userdata('company_id'), (int) $d->id))->result() as $l) {
                if (!$l->id) { $loose[] = $l->typed; continue; }
                if (isset($lines[$l->id])) {   // the same item on two lines: one line here, at the average price
                    $o = &$lines[$l->id];
                    $o['price'] = round(($o['price'] * $o['qty'] + $l->price * $l->rest) / ($o['qty'] + $l->rest), 2); $o['qty'] += (float) $l->rest;
                    unset($o);
                } else $lines[$l->id] = array('id' => (int) $l->id, 'name' => $l->name . ' (' . $l->code . ')', 'unit' => (string) $l->unit_name, 'price' => (float) $l->price, 'qty' => (float) $l->rest);
            }
            $out[] = array('id' => (int) $d->id, 'number' => $d->number, 'date' => date('j M Y', strtotime($d->doc_date)), 'supplier_id' => (int) $d->supplier_id, 'supplier' => $d->customer_name, 'total' => (float) $d->total,
                'rate' => (float) $d->subtotal > 0 ? (float) $d->total / (float) $d->subtotal - 1 : 0, 'lines' => array_values($lines), 'loose' => $loose);
        }
        return $out;
    }
    /** The LPO row, locked, when this purchase may receive it; null when it is not waiting any more. */
    private function lockLpo($doc) {
        if (!checkAccess(910, 'receive')) return null;
        return $this->db->query("SELECT id, number FROM gk_docs WHERE id=? AND company_id=? AND outlet_id=? AND kind='lpo' AND del_status='Live' AND status IN ('open','part received') FOR UPDATE",
            array((int) $doc, (int) $this->session->userdata('company_id'), (int) $this->session->userdata('outlet_id')))->row();
    }
    /** Marks what a purchase brought as received on its LPO. */
    private function fillLpo($doc, $purchase_id) {
        $doc = (int) $doc;
        foreach ($this->db->query("SELECT ingredient_id, SUM(quantity_amount) q FROM tbl_purchase_ingredients WHERE purchase_id=? AND del_status='Live' GROUP BY ingredient_id", array((int) $purchase_id))->result() as $l) {
            $left = (float) $l->q;
            $rows = $this->db->query('SELECT id, qty-received_qty as rest FROM gk_doc_items WHERE doc_id=? AND food_menu_id=? ORDER BY id', array($doc, (int) $l->ingredient_id))->result();
            foreach ($rows as $i => $it) {
                $take = $i === count($rows) - 1 ? $left : min($left, max(0, (float) $it->rest));   // more than ordered goes on the last line
                $left -= $take;
                if ($take > 0) $this->db->query('UPDATE gk_doc_items SET received_qty=received_qty+? WHERE id=?', array($take, (int) $it->id));
            }
        }
        $this->lpoStatus($doc);
    }
    private function lpoStatus($doc) {
        $s = $this->db->query('SELECT COALESCE(SUM(received_qty>0),0) some, COALESCE(SUM(received_qty<qty-0.0005),0) rest FROM gk_doc_items WHERE doc_id=?', array($doc))->row();
        $this->db->query("UPDATE gk_docs SET status=?, updated_at=NOW() WHERE id=? AND kind='lpo'", array(!$s->some ? 'open' : ($s->rest ? 'part received' : 'received'), $doc));
    }
    /** Supplier picked from the list, or a new name typed there ("new:Name"), which is saved as a supplier. */
    private function pickedSupplier($value) {
        $value = trim((string) $value);
        if (strpos($value, 'new:') !== 0) return $value;
        $name = mb_substr(trim(substr($value, 4)), 0, 50);
        if ($name === '') return '';
        $company_id = (int) $this->session->userdata('company_id');
        $old = $this->db->query("SELECT id FROM tbl_suppliers WHERE company_id=? AND del_status='Live' AND name=? LIMIT 1", array($company_id, $name))->row();
        if ($old) return $old->id;
        $this->db->insert('tbl_suppliers', array('name' => $name, 'contact_person' => '', 'phone' => '', 'email' => '', 'address' => '', 'description' => '',
            'user_id' => $this->session->userdata('user_id'), 'company_id' => $company_id, 'del_status' => 'Live'));
        return $this->db->insert_id();
    }
    /** Goods received on an LPO and now removed: the LPO waits for them again. */
    private function reopenLpo($id) {
        $p = $this->db->query("SELECT gk_doc_id, outlet_id FROM tbl_purchase WHERE id=? AND del_status='Live' AND gk_doc_id IS NOT NULL", array($id))->row();
        if (!$p) return;
        $doc = (int) $p->gk_doc_id;   // an LPO line keeps the stock line it is for (tbl_ingredients) in food_menu_id
        foreach ($this->db->query("SELECT ingredient_id, SUM(quantity_amount) q FROM tbl_purchase_ingredients WHERE purchase_id=? AND del_status='Live' GROUP BY ingredient_id", array($id))->result() as $l) {
            $left = (float) $l->q;
            foreach ($this->db->query('SELECT id, received_qty FROM gk_doc_items WHERE doc_id=? AND food_menu_id=? AND received_qty>0', array($doc, (int) $l->ingredient_id))->result() as $it) {
                $take = min($left, (float) $it->received_qty); $left -= $take;
                $this->db->query('UPDATE gk_doc_items SET received_qty=received_qty-? WHERE id=?', array($take, (int) $it->id));
            }
        }
        $this->lpoStatus($doc);
    }
     /**
     * delete Purchase
     * @access public
     * @return void
     * @param int
     */
    public function barcode($id='') {
        if (htmlspecialcharscustom($this->input->post('submit'))) {
            $food_menu_id = $this->input->post($this->security->xss_clean('food_menu_id'));
            $qty = $this->input->post($this->security->xss_clean('qty'));
            $expire_date = $this->input->post($this->security->xss_clean('expire_date'));
            $barcode_width = $this->input->post($this->security->xss_clean('barcode_width'));
            $barcode_height = $this->input->post($this->security->xss_clean('barcode_height'));
            $arr = array();
            if($food_menu_id){
                for ($i=0;$i<sizeof($food_menu_id);$i++){
                    $value = explode("|",$food_menu_id[$i]);
                    $arr[] = array(
                        'id' => $value[0],
                        'item_name' => $value[1],
                        'code' => $value[2],
                        'qty' => $qty[$i],
                        'expire_date' => $value[3]
                    );
                }
            }
            $data = array();
            $data['id'] = $id;
            $data['items'] = $arr;
            $data['barcode_width'] = $barcode_width;
            $data['barcode_height'] = $barcode_height;
            $data['main_content'] = $this->load->view('purchase/barcode_preview', $data, TRUE);
            $this->load->view('userHome', $data);
        } else {
            $data = array();
            $data['id'] = $id;
            $data['purchase_ingredients'] = $this->Purchase_model->getPurchaseIngredients($id);
            $data['main_content'] = $this->load->view('purchase/BarcodeGenerator', $data, TRUE);
            $this->load->view('userHome', $data);
        }

    }
    public function deletePurchase($id) {
        $id = $this->custom->encrypt_decrypt($id, 'decrypt');
        $this->reopenLpo((int) $id);
        $this->Common_model->deleteStatusChangeWithChild($id, $id, "tbl_purchase", "tbl_purchase_ingredients", 'id', 'purchase_id');
        $this->session->set_flashdata('exception', lang('delete_success'));
        redirect('Purchase/purchases');
    }
     /**
     * add/Edit Purchase
     * @access public
     * @return void
     * @param int
     */
    public function addEditPurchase($encrypted_id = "") {

        //check register is open or not
        $is_waiter = $this->session->userdata('is_waiter');
        $designation = $this->session->userdata('designation');
        if($designation!="Waiter" && $this->session->has_userdata('is_online_order')!="Yes" && !isFoodCourt()){
            $user_id = $this->session->userdata('user_id');
            $outlet_id = $this->session->userdata('outlet_id');
            $this->load->helper('gk'); gk_auto_open_register(); // Gokatale: open the till without asking
            if($this->Common_model->isOpenRegister($user_id,$outlet_id)==0){
                $this->session->set_flashdata('exception_3', lang('register_open_msg'));
                if($this->uri->segment(2)=='registerDetailCalculationToShowAjax' || $this->uri->segment(2)=='closeRegister'){
                    redirect('Register/openRegister');
                }else{
                    $this->session->set_userdata("clicked_controller", $this->uri->segment(1));
                    $this->session->set_userdata("clicked_method", $this->uri->segment(2));
                    redirect('Register/openRegister');
                }

            }
        }

        $id = $this->custom->encrypt_decrypt($encrypted_id, 'decrypt');
        $outlet_id = $this->session->userdata('outlet_id');
        $company_id = $this->session->userdata('company_id');

        $purchase_info = array();

        if ($id == "") {
            $purchase_info['reference_no'] = $this->Purchase_model->generatePurRefNo($outlet_id);
        } else {
            $purchase_info['reference_no'] = $this->Common_model->getDataById($id, "tbl_purchase")->reference_no;
        }

        if (htmlspecialcharscustom($this->input->post('submit'))) {

            $this->form_validation->set_rules('reference_no', lang('ref_no'), 'required|max_length[50]');
            $this->form_validation->set_rules('supplier_id', lang('supplier'), 'required|max_length[60]');
            $this->form_validation->set_rules('date', lang('date'), 'required|max_length[50]');
            $this->form_validation->set_rules('note', lang('note'), 'max_length[200]');
            $this->form_validation->set_rules('paid', lang('paid_amount'), 'required|numeric|max_length[50]');
            $this->form_validation->set_rules('payment_id', lang('payment_method'), 'required|numeric|max_length[50]');
           

            if ($this->form_validation->run() == TRUE) {
                $purchase_info['reference_no'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('reference_no')));
                $purchase_info['supplier_id'] = $this->pickedSupplier($this->input->post('supplier_id'));
                $purchase_info['date'] = date('Y-m-d', strtotime($this->input->post($this->security->xss_clean('date'))));
                $purchase_info['note'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('note')));
                $purchase_info['grand_total'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('grand_total')));
                $purchase_info['paid'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('paid')));
                $purchase_info['due'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('due')));
                $purchase_info['payment_id'] =htmlspecialcharscustom($this->input->post($this->security->xss_clean('payment_id')));
                $purchase_info['counter_id'] = $this->session->userdata('counter_id');
                $purchase_info['user_id'] = $this->session->userdata('user_id');
                $purchase_info['outlet_id'] = $this->session->userdata('outlet_id');
                $purchase_info['gk_supplier_invoice'] = mb_substr(trim(strip_tags((string) $this->input->post('gk_supplier_invoice'))), 0, 60) ?: null;
                if (is_numeric($this->input->post('other'))) $purchase_info['other'] = $this->input->post('other');   // discount and tax of an LPO

                $lpo = (int) $this->input->post('gk_doc_id');
                $this->db->trans_start();
                if ($id == "" && $lpo) {
                    $doc = $this->lockLpo($lpo);
                    if (!$doc) {
                        $this->db->trans_complete();
                        $this->session->set_flashdata('exception_er', 'That LPO is not waiting for goods any more, so nothing was saved. Look at Purchases: somebody may have received it already.');
                        redirect('Purchase/purchases');
                    }
                    $purchase_info['gk_doc_id'] = $lpo;
                    $purchase_info['note'] = 'Goods received on ' . $doc->number;
                }
                if ($id == "") {
                    $purchase_info['added_date_time'] = date('Y-m-d H:i:s');
                    $purchase_id = $this->Common_model->insertInformation($purchase_info, "tbl_purchase");
                    $this->savePurchaseIngredients($_POST['ingredient_id'], $purchase_id, 'tbl_purchase_ingredients');
                    if ($lpo) $this->fillLpo($lpo, $purchase_id);
                    $this->session->set_flashdata('exception', lang('insertion_success'));
                } else {
                    $was = $this->Common_model->getDataById($id, "tbl_purchase");
                    if (!empty($was->gk_doc_id)) { $this->reopenLpo((int) $id); $purchase_info['note'] = $was->note; }   // counted again below
                    $this->Common_model->updateInformation($purchase_info, $id, "tbl_purchase");
                    $this->Common_model->deletingMultipleFormData('purchase_id', $id, 'tbl_purchase_ingredients');
                    $this->savePurchaseIngredients($_POST['ingredient_id'], $id, 'tbl_purchase_ingredients');
                    if (!empty($was->gk_doc_id)) $this->fillLpo($was->gk_doc_id, $id);
                    $this->session->set_flashdata('exception',lang('update_success'));
                }
                $this->db->trans_complete();

                redirect('Purchase/purchases');
            } else {
                if ($id == "") {
                    $data = array('lpos' => $this->waitingLpos());
                    $data['payment_methods'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_payment_methods");
                    $data['pur_ref_no'] = $this->Purchase_model->generatePurRefNo($outlet_id);
                    $data['suppliers'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, 'tbl_suppliers');
                    $data['ingredients'] = $this->Purchase_model->getIngredientListWithUnitAndPrice($company_id);
                    $data['main_content'] = $this->load->view('purchase/addPurchase', $data, TRUE);
                    $this->load->view('userHome', $data);
                } else {
                    $data = array();
                    $data['payment_methods'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_payment_methods");
                    $data['encrypted_id'] = $encrypted_id;
                    $data['purchase_details'] = $this->Common_model->getDataById($id, "tbl_purchase");
                    $data['suppliers'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, 'tbl_suppliers');
                    $data['ingredients'] = $this->Purchase_model->getIngredientListWithUnitAndPrice($company_id);
                    $data['purchase_ingredients'] = $this->Purchase_model->getPurchaseIngredients($id);
                    $data['main_content'] = $this->load->view('purchase/editPurchase', $data, TRUE);
                    $this->load->view('userHome', $data);
                }
            }
        } else {
            if ($id == "") {
                $data = array('lpos' => $this->waitingLpos());
                $data['payment_methods'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_payment_methods");
                $data['pur_ref_no'] = $this->Purchase_model->generatePurRefNo($outlet_id);
                $data['suppliers'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, 'tbl_suppliers');
                $data['ingredients'] = $this->Purchase_model->getIngredientListWithUnitAndPrice($company_id);
                $data['main_content'] = $this->load->view('purchase/addPurchase', $data, TRUE);
                $this->load->view('userHome', $data);
            } else {
                $data = array();
                $data['encrypted_id'] = $encrypted_id;
                $data['payment_methods'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, "tbl_payment_methods");
                $data['purchase_details'] = $this->Common_model->getDataById($id, "tbl_purchase");
                $data['suppliers'] = $this->Common_model->getAllByCompanyIdForDropdown($company_id, 'tbl_suppliers');
                $data['ingredients'] = $this->Purchase_model->getIngredientListWithUnitAndPrice($company_id);
                $data['purchase_ingredients'] = $this->Purchase_model->getPurchaseIngredients($id);
                $data['main_content'] = $this->load->view('purchase/editPurchase', $data, TRUE);
                $this->load->view('userHome', $data);
            }
        }
    }
     /**
     * save Purchase Ingredients
     * @access public
     * @return void
     * @param string
     * @param int
     * @param string
     */
    public function savePurchaseIngredients($purchase_ingredients, $purchase_id, $table_name) {
        //This variable could not be escaped because this is array content
        foreach ($purchase_ingredients as $row => $ingredient_id):
            $ingredient = getIngredient($_POST['ingredient_id'][$row]);
            $conversion_rate = isset($ingredient->conversion_rate) && $ingredient->conversion_rate?$ingredient->conversion_rate:1;
            $inline_cost = ($_POST['unit_price'][$row]/$conversion_rate);
            $fmi = array();
            $fmi['ingredient_id'] = $_POST['ingredient_id'][$row];
            $fmi['unit_price'] = $_POST['unit_price'][$row];
            $fmi['quantity_amount'] = $_POST['quantity_amount'][$row];
            $fmi['total'] = $_POST['total'][$row];
            $fmi['cost_per_unit'] = round($inline_cost, 4);
            $fmi['purchase_id'] = $purchase_id;
            $fmi['outlet_id'] = $this->session->userdata('outlet_id');
            $this->Common_model->insertInformation($fmi, "tbl_purchase_ingredients");
            //set average cost for profit loss report
            setAverageCost($_POST['ingredient_id'][$row]);
            //update ingredenits purchase amount
            $data = array();
            $data['consumption_unit_cost'] = $inline_cost;
            $data['purchase_price'] = $fmi['unit_price'];
            $this->db->where('id', $fmi['ingredient_id']);
            $this->db->update("tbl_ingredients", $data);
            
            updatedFoodCost($_POST['ingredient_id'][$row]);
        endforeach;
    }
     /**
     * purchase Details
     * @access public
     * @return void
     * @param int
     */
    public function purchaseDetails($id) {
        $encrypted_id = $id;
        $id = $this->custom->encrypt_decrypt($id, 'decrypt');

        $data = array();
        $data['encrypted_id'] = $encrypted_id;
        $data['purchase_details'] = $this->Common_model->getDataById($id, "tbl_purchase");
        $data['purchase_ingredients'] = $this->Purchase_model->getPurchaseIngredients($id);
        $data['main_content'] = $this->load->view('purchase/purchaseDetails', $data, TRUE);
        $this->load->view('userHome', $data);
    }
     /**
     * add New Supplier By Ajax
     * @access public
     * @return object
     * @param no
     */
    public function addNewSupplierByAjax() {
        $data['name'] = $_GET['name'];
        $data['contact_person'] = (string) $_GET['contact_person'];
        $data['phone'] = $_GET['phone'];
        $data['email'] = $_GET['emailAddress'];
        $data['address'] = $_GET['supAddress'];
        $data['description'] = $_GET['description'];
        $data['user_id'] = $this->session->userdata('user_id');
        $data['company_id'] = $this->session->userdata('company_id');
        $this->db->insert('tbl_suppliers', $data);
        $supplier_id = $this->db->insert_id();
        $data1 = array('supplier_id' => $supplier_id);
        echo json_encode($data1);
    }
     /**
     * get Supplier List
     * @access public
     * @return void
     * @param no
     */
    public function getSupplierList() {
        $company_id = $this->session->userdata('company_id');
        $data1 = $this->db->query("SELECT * FROM tbl_suppliers 
              WHERE company_id=".(int) $company_id)->result();
        //generate html content for view
        echo '<option value="">Select</option>';
        foreach ($data1 as $value) {
            echo '<option value="' . $value->id . '" >' . $value->name . '</option>';
        }
        exit;
    }
}
