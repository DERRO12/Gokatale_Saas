$(function () {
    "use strict";
    let base_url= $("#base_url_").val();
    function getCounterPrinters(){
        let outlet_id = $("#outlet_id").val();
        $.ajax({
            url:base_url+'counter/get_printers_by_outlet_id',
            method:"POST",
            data: {outlet_id:outlet_id},
            dataType:'json',
            success:function(html_content){
                 $("#invoice_printer_id").html(html_content);
                 $("#bill_printer_id").html(html_content);
                 let hidden_invoice_printer_id = Number($("#hidden_invoice_printer_id").val());
                 let hidden_bill_printer_id = Number($("#hidden_bill_printer_id").val());
                 if(hidden_invoice_printer_id){
                     $("#invoice_printer_id").val(hidden_invoice_printer_id).change();
                 }
                 if(hidden_bill_printer_id){
                    $("#bill_printer_id").val(hidden_bill_printer_id).change();
                 }
                 // Gokatale: preselect the outlet's default receipt printer.
                 let def = $("#invoice_printer_id option[data-default='1']").val();
                 if(def && !hidden_invoice_printer_id){ $("#invoice_printer_id").val(def).change(); }
                 if(def && !hidden_bill_printer_id){ $("#bill_printer_id").val(def).change(); }
            }
        });
    }
    $(document).on("change", "#outlet_id", function (e) {
        getCounterPrinters();
    });
    // Gokatale: with a single outlet, choose it straight away.
    let $outlet = $("select#outlet_id");
    if($outlet.length && !$outlet.val() && $outlet.find("option[value!='']").length === 1){
        $outlet.val($outlet.find("option[value!='']").val()).change();
    }else{
        getCounterPrinters();
    }
});
