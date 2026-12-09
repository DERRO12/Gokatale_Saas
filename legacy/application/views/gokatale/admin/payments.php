<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Recorded</th><th>Restaurant</th><th>Plan</th><th>Period</th><th>Amount</th><th>Method</th><th>Reference</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="7" class="gk-help">No payments yet. Record one from a restaurant's page.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?php echo gk_e($r->created_at ?: $r->payment_date); ?></td>
        <td><a href="<?php echo base_url('superadmin/restaurant/' . $r->company_id); ?>"><?php echo gk_e($r->business_name); ?></a></td>
        <td><?php echo gk_e($r->plan_name); ?></td>
        <td><?php echo gk_e($r->period_start ? $r->period_start . ' to ' . $r->period_end : ''); ?></td>
        <td><b><?php echo number_format($r->amount); ?></b> <?php echo gk_e($r->currency); ?></td>
        <td><?php echo gk_e($r->method ?: $r->payment_type); ?></td>
        <td><?php echo gk_e($r->trans_id); ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php $pages = (int) ceil($total / $per); if ($pages > 1): ?>
<div class="gk-pager"><?php for ($p = 1; $p <= min($pages, 50); $p++): ?><a class="gk-btn gk-btn-sm <?php echo $p === $page ? 'gk-btn-primary' : 'gk-btn-ghost'; ?>" href="<?php echo base_url('superadmin/payments?page=' . $p); ?>"><?php echo $p; ?></a><?php endfor; ?></div>
<?php endif; ?>
