<?php
/** Gokatale: the end of a receipt for a sale on credit: what was paid, what is owed and where the customer signs. */
$gk_owed = (float) $sale_object->due_amount;
if ($gk_owed > 0):
    $gk_total = (float) getCustomerDue($sale_object->customer_id);
    $gk_name = getCustomerName($sale_object->customer_id);
?>
<table class="table">
    <tbody>
        <?php if (empty($salePaymentDetails)): ?>
        <tr><th><?php echo lang('paid'); ?></th><th class="text-right"><?php echo escape_output(getAmtCustom($sale_object->paid_amount)); ?></th></tr>
        <?php endif; ?>
        <tr><th><?php echo lang('due_amount'); ?></th><th class="text-right"><?php echo escape_output(getAmtCustom($gk_owed)); ?></th></tr>
        <?php if ($gk_total > $gk_owed + 0.005): ?>
        <tr><th><?php echo escape_output($gk_name); ?>: total balance</th><th class="text-right"><?php echo escape_output(getAmtCustom($gk_total)); ?></th></tr>
        <?php endif; ?>
    </tbody>
</table>
<p style="margin:26px 0 4px;border-top:1px solid #000;padding-top:3px;text-align:center;font-size:11px">Customer's name and signature</p>
<?php endif; ?>
