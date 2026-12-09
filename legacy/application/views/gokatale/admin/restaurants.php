<form class="gk-filters" method="get" action="<?php echo base_url('superadmin/restaurants'); ?>">
  <input type="text" name="q" value="<?php echo gk_e($q); ?>" placeholder="Name, code, email or phone">
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (array('trial', 'active', 'expired', 'suspended') as $s): ?>
      <option value="<?php echo $s; ?>" <?php echo $status === $s ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option>
    <?php endforeach; ?>
  </select>
  <button class="gk-btn gk-btn-ghost gk-btn-sm" type="submit">Filter</button>
  <span class="gk-help" style="align-self:center"><?php echo number_format($total); ?> restaurants</span>
</form>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Restaurant</th><th>Code</th><th>Owner</th><th>Plan</th><th>Status</th><th>Paid until</th><th>Joined</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="7" class="gk-help">No restaurants match.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?php echo base_url('superadmin/restaurant/' . $r->id); ?>"><b><?php echo gk_e($r->business_name); ?></b></a></td>
        <td><?php echo gk_e($r->slug); ?></td>
        <td><?php echo gk_e($r->owner_name); ?><br><small class="gk-help"><?php echo gk_e($r->owner_phone); ?></small></td>
        <td><?php echo gk_e($r->plan_name ?: '-'); ?></td>
        <td><span class="gk-badge <?php echo gk_e($r->subscription_status); ?>"><?php echo gk_e(ucfirst($r->subscription_status)); ?></span></td>
        <td><?php echo $r->subscription_ends_at ? gk_e(date('j M Y', strtotime($r->subscription_ends_at))) : '-'; ?></td>
        <td><?php echo $r->created_date ? gk_e(date('j M Y', strtotime($r->created_date))) : '-'; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php $pages = (int) ceil($total / $per); if ($pages > 1): ?>
<div class="gk-pager">
  <?php for ($p = max(1, $page - 4); $p <= min($pages, $page + 4); $p++): ?>
    <a class="gk-btn gk-btn-sm <?php echo $p === $page ? 'gk-btn-primary' : 'gk-btn-ghost'; ?>" href="<?php echo base_url('superadmin/restaurants?' . http_build_query(array('q' => $q, 'status' => $status, 'page' => $p))); ?>"><?php echo $p; ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>
