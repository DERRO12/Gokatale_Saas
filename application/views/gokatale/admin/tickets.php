<form class="gk-filters" method="get" action="<?php echo base_url('superadmin/tickets'); ?>">
  <select name="status" onchange="this.form.submit()">
    <option value="">Not closed</option>
    <?php foreach (array('open', 'pending', 'answered', 'closed') as $s): ?><option value="<?php echo $s; ?>" <?php echo $status === $s ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option><?php endforeach; ?>
  </select>
</form>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>#</th><th>Subject</th><th>Restaurant</th><th>Category</th><th>Priority</th><th>Status</th><th>Last reply</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="7" class="gk-help">No tickets here.</td></tr><?php endif; ?>
    <?php foreach ($rows as $t): ?>
      <tr>
        <td><?php echo (int) $t->id; ?></td>
        <td><a href="<?php echo base_url('superadmin/ticket/' . $t->id); ?>"><b><?php echo gk_e($t->subject); ?></b></a></td>
        <td><?php echo gk_e($t->business_name); ?></td>
        <td><?php echo gk_e($t->category); ?></td>
        <td><?php echo gk_e($t->priority); ?></td>
        <td><span class="gk-badge <?php echo gk_e($t->status); ?>"><?php echo gk_e(ucfirst($t->status)); ?></span></td>
        <td><?php echo gk_e($t->last_reply_at); ?> <small class="gk-help"><?php echo gk_e($t->last_reply_by); ?></small></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
