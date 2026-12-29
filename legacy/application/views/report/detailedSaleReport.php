<link rel="stylesheet" href="<?php echo base_url(); ?>assets/dist/css/custom/report.css">
<link rel="stylesheet" href="<?php echo base_url(); ?>assets/bower_components/datetimepicker/css/bootstrap-datetimepicker.css">

<style>
    .date-time-picker-wrapper {
        position: relative;
    }

    .bootstrap-datetimepicker-widget.dropdown-menu {
        z-index: 99999 !important;
        background: #fff;
        border: 1px solid #d2d6de;
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15);
    }

    .bootstrap-datetimepicker-widget table td,
    .bootstrap-datetimepicker-widget table th,
    .bootstrap-datetimepicker-widget .timepicker-hour,
    .bootstrap-datetimepicker-widget .timepicker-minute,
    .bootstrap-datetimepicker-widget .timepicker-second {
        color: #333;
    }

    .bootstrap-datetimepicker-widget .datepicker {
        background: #fff;
    }

    .bootstrap-datetimepicker-widget .datepicker-days,
    .bootstrap-datetimepicker-widget .datepicker-months,
    .bootstrap-datetimepicker-widget .datepicker-years,
    .bootstrap-datetimepicker-widget .datepicker-decades {
        display: block;
    }

    .bootstrap-datetimepicker-widget table thead tr:first-child th,
    .bootstrap-datetimepicker-widget table thead tr:last-child th,
    .bootstrap-datetimepicker-widget table td.day,
    .bootstrap-datetimepicker-widget table td.old,
    .bootstrap-datetimepicker-widget table td.new,
    .bootstrap-datetimepicker-widget table td span,
    .bootstrap-datetimepicker-widget .picker-switch,
    .bootstrap-datetimepicker-widget .picker-switch td span,
    .bootstrap-datetimepicker-widget .prev span,
    .bootstrap-datetimepicker-widget .next span {
        color: #333 !important;
        background: #fff;
    }

    .bootstrap-datetimepicker-widget table td.day:hover,
    .bootstrap-datetimepicker-widget table td span:hover,
    .bootstrap-datetimepicker-widget table thead tr:first-child th:hover {
        background: #f2f4f7 !important;
    }

    .bootstrap-datetimepicker-widget table td.active,
    .bootstrap-datetimepicker-widget table td.active:hover,
    .bootstrap-datetimepicker-widget table td span.active {
        background: #337ab7 !important;
        color: #fff !important;
    }
</style>


<script src="<?php echo base_url(); ?>assets/bower_components/datetimepicker/js/moment.min.js"></script>
<script src="<?php echo base_url(); ?>assets/bower_components/datetimepicker/js/bootstrap-datetimepicker.min.js"></script>

<section class="main-content-wrapper">
    <section class="content-header">
        <h3 class="top-left-header text-left"><?php echo lang('detailed_sale_report'); ?></h3>
        <input type="hidden" class="datatable_name" data-title="<?php echo lang('detailed_sale_report'); ?>" data-id_name="datatable">

    </section>

    <div>
        <?php
        if(isLMni() && isset($outlet_id)):
            ?>
            <h4 class="txt-color-grey"> <?php echo lang('outlet'); ?>: <?php echo escape_output(getOutletNameById($outlet_id))?></h4>
            <?php
        endif;
        $startDateTimeValue = isset($start_date) && $start_date ? date('Y-m-d H:i', strtotime($start_date)) : '';
        $endDateTimeValue = isset($end_date) && $end_date ? date('Y-m-d H:i', strtotime($end_date)) : '';
        ?>
        <h4 class="txt-color-grey"><?= isset($start_date) && $start_date && isset($end_date) && $end_date ? lang('date').": " . date($this->session->userdata('date_format') . ' H:i', strtotime($start_date)) . " - " . date($this->session->userdata('date_format') . ' H:i', strtotime($end_date)) : '' ?><?= isset($start_date) && $start_date && !$end_date ? lang('date').": " . date($this->session->userdata('date_format') . ' H:i', strtotime($start_date)) : '' ?><?= isset($end_date) && $end_date && !$start_date ? lang('date').": " . date($this->session->userdata('date_format') . ' H:i', strtotime($end_date)) : '' ?>
        </h4>
        <h4 class="txt-color-grey ir_txtCenter_mt0"><?php
            if (isset($user_id) && $user_id):
                echo lang('user').": " . userName($user_id);
            else:
                echo lang('user').": ".lang('all');
            endif;
            ?></h4>
        <h4 class="txt-color-grey ir_txtCenter_mt0"><?php
            if (isset($waiter_id) && $waiter_id):
                echo lang('waiter').": " . userName($waiter_id);
            else:
                echo lang('waiter').": ".lang('all');
            endif;
            ?></h4>

    </div>


    <div class="box-wrapper">
        <div class="row">
            <div class="col-sm-12 mb-3 col-md-4 col-lg-2">
                <?php echo form_open(base_url() . 'Report/detailedSaleReport') ?>
                <div class="form-group date-time-picker-wrapper">
                    <input tabindex="1" type="text" id="startDate" name="startDate" class="form-control customDateTimePicker"
                           placeholder="<?php echo lang('start_date'); ?>" value="<?php echo escape_output(set_value('startDate', $startDateTimeValue)); ?>">
                </div>
            </div>
            <div class="col-sm-12 mb-3 col-md-4 col-lg-2">

                <div class="form-group date-time-picker-wrapper">
                    <input tabindex="2" type="text" id="endDate" name="endDate"
                           class="form-control customDateTimePicker" placeholder="<?php echo lang('end_date'); ?>"
                           value="<?php echo escape_output(set_value('endDate', $endDateTimeValue)); ?>">
                </div>
            </div>
            <div class="col-sm-12 mb-3 col-md-4 col-lg-2">
                <div class="form-group">
                    <select tabindex="2" class="form-control select2 ir_w_100" id="user_id" name="user_id">
                        <option value=""><?php echo lang('user'); ?></option>
                        <option value="<?= escape_output($this->session->userdata['user_id']); ?>">
                            <?= escape_output($this->session->userdata['full_name']); ?></option>
                        <?php
                        foreach ($users as $value) {
                            ?>
                            <option value="<?php echo escape_output($value->id) ?>" <?php echo set_select('user_id', $value->id); ?>>
                                <?php echo escape_output($value->full_name) ?></option>
                        <?php } ?>
                    </select>
                </div>
            </div>
            <div class="col-sm-12 mb-3 col-md-4 col-lg-2">
                <div class="form-group">
                    <select tabindex="2" class="form-control select2 ir_w_100" id="waiter_id" name="waiter_id">
                        <option value=""><?php echo lang('waiter'); ?></option>
                        <?php
                        foreach ($users as $value) {
                            if($value->designation=="Waiter"):
                                ?>
                                <option value="<?php echo escape_output($value->id) ?>" <?php echo set_select('waiter_id', $value->id); ?>>
                                    <?php echo escape_output($value->full_name) ?></option>
                                <?php
                            endif;
                        } ?>
                    </select>
                </div>
            </div>
            <?php
            if(isLMni()):
                ?>
                <div class="col-sm-12 mb-3 col-md-4 col-lg-2">
                    <div class="form-group">
                        <select tabindex="2" class="form-control select2 ir_w_100" id="outlet_id" name="outlet_id">
                            <?php
                            $outlets = getAllOutlestByAssign();
                            foreach ($outlets as $value):
                                ?>
                                <option <?= set_select('outlet_id',$value->id)?>  value="<?php echo escape_output($value->id) ?>"><?php echo escape_output($value->outlet_name) ?></option>
                                <?php
                            endforeach;
                            ?>
                        </select>
                    </div>
                </div>
                <?php
            endif;
            ?>
            <div class="col-sm-12 mb-3 col-md-2 pull-right">
                <div class="form-group">
                    <button type="submit" name="submit" value="submit"
                            class="btn bg-blue-btn w-100"><?php echo lang('submit'); ?></button>
                </div>
            </div>
        </div>

        <div class="table-box">

            <div class="table-responsive">

                <table id="datatable" class="table">
                    <thead>
                    <tr>
                        <th class="ir_w2_txt_center"><?php echo lang('sn'); ?></th>
                        <th><?php echo lang('date'); ?></th>
                        <th><?php echo lang('sale_no'); ?></th>
                        <th><?php echo lang('total_items'); ?></th>
                        <th><?php echo lang('subtotal'); ?></th>
                        <th><?php echo lang('delivery'); ?> <?php echo lang('delivery_charge'); ?></th>
                        <th><?php echo lang('service_charge'); ?></th>
                        <th><?php echo lang('discount'); ?></th>
                        <th><?php echo lang('vat'); ?></th>
                        <th><?php echo lang('g_total'); ?></th>
                        <th><?php echo lang('payment_method'); ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php
                    $pGrandTotal = 0;
                    $subGrandTotal = 0;
                    $itemsGrandTotal = 0;
                    $disGrandTotal = 0;
                    $vatGrandTotal = 0;
                    $deliveryTotal = 0;
                    $serviceTotal = 0;
                    $payments_arr = array();
                    if (isset($detailedSaleReport)):
                        foreach ($detailedSaleReport as $key => $value) {
                            $total_qty = isset($value->gk_invoice) ? $value->gk_invoice->items : getTotalItem($value->id);
                            $pGrandTotal+=$value->total_payable;
                            $subGrandTotal+=$value->sub_total;
                            $itemsGrandTotal+=$total_qty;
                            $disGrandTotal+=$value->total_discount_amount;
                            $vatGrandTotal+=$value->vat;
                            $service_row_total = 0;
                            $delivery_row_total = 0;
                            if($value->charge_type=="service"){
                                $service_row_total = getPercentageValue($value->delivery_charge,$value->sub_total);
                                $serviceTotal+=$service_row_total;

                            }else{
                                $delivery_row_total = getPercentageValue($value->delivery_charge,$value->sub_total);
                                $deliveryTotal+= $delivery_row_total;
                            }
                            $key++;
                            ?>
                            <tr>
                                <td class="ir_txt_center"><?php echo escape_output($key); ?></td>
                                <td><?= escape_output(date($this->session->userdata('date_format'), strtotime($value->sale_date))) ?>
                                </td>
                                <td><?php echo escape_output($value->sale_no) ?></td>
                                <td><?php echo escape_output($total_qty) ?></td>
                                <td><?php echo escape_output(getAmt($value->sub_total)) ?></td>
                                <td><?php echo escape_output(getAmt($delivery_row_total)) ?></td>
                                <td><?php echo escape_output(getAmt($service_row_total)) ?></td>
                                <td><?php echo escape_output(getAmt($value->total_discount_amount)) ?></td>
                                <td><?php echo escape_output(getAmt($value->vat)) ?></td>
                                <td><?php echo escape_output(getAmt($value->total_payable)) ?></td>
                                <td>
                                    <?php
                                    $outlet_id = $this->session->userdata('outlet_id');
                                    $salePaymentDetails = isset($value->gk_invoice) ? array() : salePaymentDetails($value->id,$outlet_id);
                                    if (isset($value->gk_invoice)) {
                                        echo 'Invoice, paid:'.escape_output(getAmtPCustom($value->gk_invoice->paid_all)).' - owed:'.escape_output(getAmtPCustom($value->gk_invoice->owed));
                                    }
                                    if(isset($salePaymentDetails) && $salePaymentDetails):
                                        ?>
                                        <?php foreach ($salePaymentDetails as $ky=>$payment):
                                        $txt_point = '';
                                        if($payment->id==gk_loyalty_payment_id()){
                                            $txt_point = " (Usage Point:".$payment->usage_point.")";
                                        }
                                        echo escape_output($payment->payment_name.$txt_point).":".escape_output(getAmtPCustom($payment->amount));
                                        if($ky<sizeof($salePaymentDetails)-1){
                                            echo " - ";
                                        }
                                        $previous_amount = isset($payments_arr[$payment->payment_name]) && $payments_arr[$payment->payment_name]?$payments_arr[$payment->payment_name]:0;
                                        $payments_arr[$payment->payment_name] = $previous_amount + $payment->amount;

                                    endforeach;
                                    endif;
                                    ?>
                                </td>
                            </tr>
                            <?php
                        }
                    endif;
                    ?>
                    <tr>
                        <td class="ir_w2_txt_center"></td>
                        <td></td>
                        <td class="ir_txt_right"><b><?php echo lang('total'); ?></b> </td>
                        <td><?= escape_output($itemsGrandTotal) ?></td>
                        <td>
                            <?php echo escape_output(getAmt($subGrandTotal)) ?></td>
                        <td><?php echo escape_output(getAmt($deliveryTotal)) ?></td>
                        <td><?php echo escape_output(getAmt($serviceTotal)) ?></td>
                        <td>
                            <?php echo escape_output(getAmt($disGrandTotal)) ?></td>
                        <td>
                            <?php echo escape_output(getAmt($vatGrandTotal)) ?></td>
                        <td>
                            <?php echo escape_output(getAmt($pGrandTotal)) ?></td>
                        <td>
                        <?php  
                            foreach($payments_arr as $key=>$amount){
                                echo "<b>".escape_output($key).":</b>".escape_output(getAmtPCustom($amount))."<br>";
                            }
                        ?>
                        </td>
                    </tr>
                    </tbody>

                </table>
            </div>
            <!-- /.box-body -->
        </div>
    </div>

</section>
<!-- DataTables -->
<script src="<?php echo base_url(); ?>assets/datatable_custom/jquery-3.3.1.js"></script>
<script src="<?php echo base_url(); ?>frequent_changing/js/dataTable/jquery.dataTables.min.js"></script>
<script src="<?php echo base_url(); ?>assets/bower_components/datatables.net-bs/js/dataTables.bootstrap.min.js">
</script>
<script src="<?php echo base_url(); ?>frequent_changing/js/dataTable/dataTables.bootstrap4.min.js"></script>
<script src="<?php echo base_url(); ?>frequent_changing/js/dataTable/dataTables.buttons.min.js"></script>
<script src="<?php echo base_url(); ?>frequent_changing/js/dataTable/buttons.html5.min.js"></script>
<script src="<?php echo base_url(); ?>frequent_changing/js/dataTable/buttons.print.min.js"></script>
<script src="<?php echo base_url(); ?>frequent_changing/js/dataTable/jszip.min.js"></script>
<script src="<?php echo base_url(); ?>frequent_changing/js/dataTable/pdfmake.min.js"></script>
<script src="<?php echo base_url(); ?>frequent_changing/js/dataTable/vfs_fonts.js"></script>
<script src="<?php echo base_url(); ?>frequent_changing/newDesign/js/forTable.js"></script>

<script src="<?php echo base_url(); ?>frequent_changing/js/custom_report.js"></script>
<script>
    $(function () {
        $('.customDateTimePicker').each(function () {
            $(this).datetimepicker({
                format: 'YYYY-MM-DD HH:mm',
                useCurrent: false,
                sideBySide: true,
                toolbarPlacement: 'bottom',
                showTodayButton: false,
                showClose: false,
                widgetParent: $(this).closest('.date-time-picker-wrapper'),
                widgetPositioning: {
                    horizontal: 'left',
                    vertical: 'bottom'
                },
                icons: {
                    time: 'fa fa-clock',
                    date: 'fa fa-calendar',
                    up: 'fa fa-angle-up',
                    down: 'fa fa-angle-down',
                    previous: 'fa fa-angle-left',
                    next: 'fa fa-angle-right',
                    today: 'fa fa-calendar-check',
                    clear: 'fa fa-trash',
                    close: 'fa fa-xmark'
                }
            });
        });

        $('#startDate').on('dp.change', function (e) {
            $('#endDate').data('DateTimePicker').minDate(e.date || false);
        });

        $('#endDate').on('dp.change', function (e) {
            $('#startDate').data('DateTimePicker').maxDate(e.date || false);
        });

        $('.customDateTimePicker').on('dp.show', function () {
            var picker = $(this).data('DateTimePicker');
            if (picker) {
                picker.widgetPositioning({
                    horizontal: 'left',
                    vertical: 'bottom'
                });
            }
        });
    });
</script>
