$(document).ready(function(){
	"use strict";
	let baseURL = $("#base_url").val();
	// A name typed here that is not in the list is saved as a new supplier together with the purchase.
	setTimeout(function () {
		let box = $('#supplier_id');
		if (!box.length || !$.fn.select2) return;
		if (box.data('select2')) box.select2('destroy');
		box.select2({
			tags: true, width: '100%', placeholder: 'Pick a supplier or type a new name',
			createTag: function (p) {
				let t = $.trim(p.term).slice(0, 50), same = false;
				box.find('option').each(function () { if ($.trim($(this).text()).toLowerCase() === t.toLowerCase()) same = true; });
				return t === '' || same ? null : { id: 'new:' + t, text: t, isNew: true };
			},
			templateResult: function (d) { return d.isNew ? $('<b>').text('+ New supplier: ' + d.text) : d.text; }
		});
	}, 0);
    $('#supplierModal').on('hidden.bs.modal', function() {
        $(this).find('form').trigger('reset');
    });
    $(document).on('click', '#addSupplier', function() {
		let name = $('input[name=name]').val();
		let contact_person = $('input[name=contact_person]').val();
		let phone = $('input[name=phone]').val();
		let emailAddress = $('input[name=emailAddress]').val();
		let supAddress = $('textarea[name=supAddress]').val();
		let description = $('textarea[name=description]').val();
		let error = 0;
		if(name == '') {
			error = 1;
            let cl1 = ".supplier_err_msg";
            let cl2 = ".supplier_err_msg_contnr";
            $(cl1).text("The Supplier Name field is required!");
            $(cl2).show(200).delay(6000).hide(200,function(){
            });
		} else {
			$('input[name=name]').css('border', '1px solid #ccc');
		}
		if(error == 0) {
			$.ajax({
				url:baseURL+'Purchase/addNewSupplierByAjax',
				method:"GET",
				data: {
                    name:name,
                    contact_person:contact_person,
					phone:phone,
                    emailAddress:emailAddress,
                    supAddress:supAddress,
                    description:description
				},
				success:function(data){
					data=JSON.parse(data);
                    let supplier_id=data.supplier_id;
                    $.ajax({
			                url:baseURL+'Purchase/getSupplierList',
			                method:"GET",
			                data: { },
			                success:function(data){
			                	$("#supplier_id").empty();
                                $("#supplier_id").append(data);
                                $('#supplier_id').val(supplier_id).change();
			                }
			            });
                    $('.btn-close').click();
				}
			});
		}

	});

});



/////////////////////////////////////////////////
/////////////////ADDING FIELD
///////////////////////////////////////////////



