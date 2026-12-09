<div class="gk-grid-3">
  <div class="gk-table-wrap">
    <table class="gk-table">
      <thead><tr><th>Title</th><th>Level</th><th>Shows</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="5" class="gk-help">No announcements. They show inside every restaurant's back office and apps.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><b><?php echo gk_e($r->title); ?></b><br><small class="gk-help"><?php echo gk_e(mb_strimwidth((string) $r->body, 0, 90, '...')); ?></small></td>
          <td><?php echo gk_e($r->level); ?></td>
          <td><?php echo gk_e(($r->starts_at ?: 'now') . ' to ' . ($r->ends_at ?: 'until hidden')); ?></td>
          <td><?php echo $r->is_active ? '<span class="gk-badge active">Active</span>' : '<span class="gk-badge">Hidden</span>'; ?></td>
          <td><?php if ($r->is_active): ?><form method="post" action="<?php echo base_url('superadmin/announcements'); ?>"><?php echo $csrf; ?><button class="gk-btn gk-btn-ghost gk-btn-sm" name="deactivate" value="<?php echo (int) $r->id; ?>">Hide</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <form class="gk-card" method="post" action="<?php echo base_url('superadmin/announcements'); ?>"><?php echo $csrf; ?>
    <h3 style="font-size:16px">New announcement</h3>
    <div class="gk-field"><label>Title</label><input type="text" name="title" required></div>
    <div class="gk-field"><label>Message</label><textarea name="body" rows="4"></textarea></div>
    <div class="gk-field"><label>Type</label><select name="level"><option value="info">Information</option><option value="warning">Warning</option><option value="success">Good news</option></select></div>
    <div class="gk-row">
      <div class="gk-field"><label>From</label><input type="date" name="starts_at"></div>
      <div class="gk-field"><label>Until</label><input type="date" name="ends_at"></div>
    </div>
    <button class="gk-btn gk-btn-primary gk-btn-block">Publish</button>
  </form>
</div>
