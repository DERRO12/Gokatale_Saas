<?php /* Stock in: fill the form from an LPO that is still waiting for goods, or type the goods as usual. $lpos from Purchase::waitingLpos(). */ ?>
<style>
.gk-src{border:1px solid #dfe8e3;border-radius:12px;padding:14px 16px;margin-bottom:18px;background:#f8fbf9}
.gk-src-t{display:inline-flex;border:1px solid #cfdcd5;border-radius:10px;overflow:hidden;background:#fff}
.gk-src-t button{border:0;background:#fff;padding:10px 18px;font-weight:600;font-size:15px;color:#456;cursor:pointer}
.gk-src-t button.on{background:#0b7a4b;color:#fff}
.gk-src-l{margin-top:12px;max-width:620px}
.gk-src p{margin:8px 0 0;font-size:14px;color:#567}
</style>
<div class="gk-src">
    <div class="gk-src-t" role="group"><button type="button" data-src="none" class="on">Without an LPO</button><button type="button" data-src="lpo">From an LPO<?php echo $lpos ? ' (' . count($lpos) . ' waiting)' : ''; ?></button></div>
    <div class="gk-src-l" style="display:none">
        <?php if ($lpos) { ?>
        <select id="gk_lpo" class="form-control"><option value="">Pick the LPO number</option>
            <?php foreach ($lpos as $l) { ?><option value="<?php echo (int) $l['id']; ?>"><?php echo gk_e($l['number'] . ', ' . $l['supplier'] . ', ' . $l['date'] . ', ' . number_format($l['total'])); ?></option><?php } ?>
        </select>
        <?php } else { ?><p>No LPO is waiting for goods.<?php if (checkAccess(910, 'add')) { ?> <a href="<?php echo base_url('documents/lpos/new'); ?>">Make an LPO</a><?php } ?></p><?php } ?>
        <p id="gk_lpo_msg"></p>
    </div>
    <input type="hidden" name="gk_doc_id" id="gk_doc_id" value="">
</div>
<script>
$(function () {
    var L = <?php echo json_encode($lpos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>, box = $('.gk-src'), msg = $('#gk_lpo_msg');
    function clear() {
        window.gkLpoRate = 0; $('#gk_doc_id').val(''); msg.text(''); $('#purchase_cart tbody').empty();
        $('.gk-other').hide(); $('#other').val(''); $('#supplier_id').val('').trigger('change'); $('#paid').val(''); calculateAll();
    }
    function fill(d) {
        clear();
        $('#gk_doc_id').val(d.id);
        var s = $('#supplier_id');
        if (d.supplier_id && s.find('option[value="' + d.supplier_id + '"]').length) s.val(String(d.supplier_id)).trigger('change');
        else s.append(new Option(d.supplier, 'new:' + d.supplier, true, true)).trigger('change');
        d.lines.forEach(function (l) {
            var o = new Option(l.name, [l.id, l.name, l.unit, l.price, l.unit].join('|'), true, true);
            $('#ingredient_id').append(o).trigger('change');   // the page adds the row
            $(o).remove();
            $('.rowCount[data-item_id="' + l.id + '"] [name="quantity_amount[]"]').val(l.qty);
        });
        window.gkLpoRate = Math.abs(d.rate) > 0.000001 ? d.rate : 0;
        $('.gk-other').toggle(!!window.gkLpoRate);
        $('#paid').val(0);
        var pm = $('#payment_id'); if (!pm.val()) pm.val(pm.find('option').eq(1).val()).trigger('change');
        calculateAll();
        msg.text('Filled in from ' + d.number + '. Change a quantity if less arrived; the rest stays waiting on the LPO. Under Paid, type what you paid now. The rest is added to what you owe ' + d.supplier + '.'
            + (d.loose.length ? ' Not in your items, so receive them on the LPO page: ' + d.loose.join(', ') + '.' : ''));
    }
    box.on('click', '[data-src]', function () {
        var lpo = $(this).data('src') === 'lpo', was = $('#gk_doc_id').val();
        box.find('[data-src]').removeClass('on'); $(this).addClass('on');
        box.find('.gk-src-l').toggle(lpo);
        if (!lpo && was) { $('#gk_lpo').val(''); clear(); }
    });
    $('#gk_lpo').on('change', function () { var id = this.value, d = L.filter(function (x) { return x.id == id; })[0]; if (d) fill(d); else clear(); });
    var want = new URLSearchParams(location.search).get('lpo');
    if (want) { box.find('[data-src="lpo"]').click(); $('#gk_lpo').val(want).trigger('change'); }
});
</script>
