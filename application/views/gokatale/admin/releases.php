<div class="gk-grid-3">
  <div class="gk-table-wrap">
    <table class="gk-table">
      <thead><tr><th>Platform</th><th>Version</th><th>Mandatory</th><th>Published</th><th>Date</th><th></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="6" class="gk-help">No releases yet. Desktop and mobile apps check here for updates.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?php echo gk_e(ucfirst($r->platform)); ?></td>
          <td><a href="<?php echo gk_e($r->download_url); ?>" target="_blank" rel="noopener"><b><?php echo gk_e($r->version); ?></b></a></td>
          <td><?php echo $r->is_mandatory ? 'Yes' : 'No'; ?></td>
          <td><?php echo $r->is_published ? '<span class="gk-badge active">Live</span>' : '<span class="gk-badge">Hidden</span>'; ?></td>
          <td><?php echo gk_e($r->created_at); ?></td>
          <td><?php if ($r->is_published): ?><form method="post" action="<?php echo base_url('superadmin/releases'); ?>"><?php echo $csrf; ?><button class="gk-btn gk-btn-ghost gk-btn-sm" name="unpublish" value="<?php echo (int) $r->id; ?>">Unpublish</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <form class="gk-card" method="post" action="<?php echo base_url('superadmin/releases'); ?>"><?php echo $csrf; ?>
    <h3 style="font-size:16px">Publish an update</h3>
    <div class="gk-row">
      <div class="gk-field"><label>App</label><select name="platform"><option value="windows">Windows till</option><option value="android">Android</option><option value="ios">iOS</option></select></div>
      <div class="gk-field"><label>Version</label><input type="text" name="version" placeholder="2.9.0" required></div>
    </div>
    <div class="gk-field"><label>Download link</label><input type="url" name="download_url" placeholder="https://..." required></div>
    <div class="gk-field"><label>SHA-256 (optional)</label><input type="text" name="sha256"></div>
    <div class="gk-field"><label>What's new</label><textarea name="notes" rows="4"></textarea></div>
    <div class="gk-field"><label>Oldest version still allowed (optional)</label><input type="text" name="min_supported_version" placeholder="2.7.0"></div>
    <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin-bottom:14px"><input type="checkbox" name="is_mandatory" value="1"> Force everyone to install it</label>
    <button class="gk-btn gk-btn-primary gk-btn-block">Publish</button>
  </form>
</div>
