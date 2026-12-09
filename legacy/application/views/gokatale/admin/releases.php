<?php
$fmt_size = function ($b) { if (!$b) return ''; $u = array('B','KB','MB','GB'); $i = 0; while ($b >= 1024 && $i < 3) { $b /= 1024; $i++; } return round($b, 1) . ' ' . $u[$i]; };
?>
<div class="gk-card" style="margin-bottom:18px">
  <p class="gk-help" style="margin:0">The Windows till checks this page every 10 minutes and the mobile apps check on start. A new version downloads in the background, is checked against its fingerprint (SHA-256), and installs when the till is idle, keeping all data. "Force" makes it install right away. Use rollout to send a version to a share of devices first.</p>
</div>
<div class="gk-grid-3">
  <div class="gk-table-wrap">
    <table class="gk-table">
      <thead><tr><th>App</th><th>Version</th><th>Source</th><th>Forced</th><th>Rollout</th><th>Status</th><th>Date</th><th></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="8" class="gk-help">No releases yet. Publish one to update every till and phone.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?php echo gk_e(ucfirst($r->platform)); ?><?php if ($r->channel === 'beta'): ?> <span class="gk-badge">beta</span><?php endif; ?></td>
          <td><a href="<?php echo gk_e($r->download_url); ?>" target="_blank" rel="noopener"><b><?php echo gk_e($r->version); ?></b></a>
            <div class="gk-help"><?php echo gk_e($fmt_size($r->file_size)); ?><?php echo $r->sha256 ? ' · checked' : ''; ?></div></td>
          <td><?php echo gk_e(ucfirst($r->source)); ?></td>
          <td><?php echo $r->is_mandatory ? 'Yes' : 'No'; ?></td>
          <td>
            <form method="post" action="<?php echo base_url('superadmin/releases'); ?>" style="display:flex;gap:6px;align-items:center"><?php echo $csrf; ?>
              <input type="number" name="rollout_percent" min="1" max="100" value="<?php echo (int) $r->rollout_percent; ?>" style="width:64px">%
              <button class="gk-btn gk-btn-ghost gk-btn-sm" name="rollout_id" value="<?php echo (int) $r->id; ?>">Set</button>
            </form>
          </td>
          <td><?php echo $r->is_published ? '<span class="gk-badge active">Live</span>' : '<span class="gk-badge">Hidden</span>'; ?></td>
          <td><?php echo gk_e(substr($r->created_at, 0, 16)); ?></td>
          <td><?php if ($r->is_published): ?><form method="post" action="<?php echo base_url('superadmin/releases'); ?>"><?php echo $csrf; ?><button class="gk-btn gk-btn-ghost gk-btn-sm" name="unpublish" value="<?php echo (int) $r->id; ?>">Unpublish</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div>
    <form class="gk-card" method="post" action="<?php echo base_url('superadmin/releases'); ?>" style="margin-bottom:18px"><?php echo $csrf; ?>
      <h3 style="font-size:16px">Windows till: import from GitHub</h3>
      <p class="gk-help">Takes the newest release's Setup .exe, its size and fingerprint.</p>
      <div class="gk-field"><label>GitHub repository</label><input type="text" name="github_repo" value="<?php echo gk_e($github_repo); ?>"></div>
      <div class="gk-row">
        <div class="gk-field"><label>Rollout %</label><input type="number" name="rollout_percent" min="1" max="100" value="100"></div>
        <div class="gk-field"><label>Channel</label><select name="channel"><option value="stable">Stable</option><option value="beta">Beta</option></select></div>
      </div>
      <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin-bottom:14px"><input type="checkbox" name="is_mandatory" value="1"> Force everyone to install it</label>
      <button class="gk-btn gk-btn-primary gk-btn-block" name="from_github" value="1">Import latest and publish</button>
    </form>

    <form class="gk-card" method="post" enctype="multipart/form-data" action="<?php echo base_url('superadmin/releases'); ?>"><?php echo $csrf; ?>
      <h3 style="font-size:16px">Publish an update</h3>
      <div class="gk-row">
        <div class="gk-field"><label>App</label><select name="platform"><option value="windows">Windows till</option><option value="android">Android</option><option value="ios">iOS</option></select></div>
        <div class="gk-field"><label>Version</label><input type="text" name="version" placeholder="2.9.0" required></div>
      </div>
      <div class="gk-field"><label>Upload the file (.exe, .msi, .apk) — up to <?php echo gk_e($upload_limit); ?></label><input type="file" name="package" accept=".exe,.msi,.apk,.aab,.zip"></div>
      <div class="gk-field"><label>…or a download link (Play Store / App Store link for store apps)</label><input type="url" name="download_url" placeholder="https://..."></div>
      <div class="gk-field"><label>SHA-256 (only for links; uploads are measured for you)</label><input type="text" name="sha256"></div>
      <div class="gk-field"><label>What's new</label><textarea name="notes" rows="4"></textarea></div>
      <div class="gk-row">
        <div class="gk-field"><label>Oldest version still allowed</label><input type="text" name="min_supported_version" placeholder="2.7.0"></div>
        <div class="gk-field"><label>Rollout %</label><input type="number" name="rollout_percent" min="1" max="100" value="100"></div>
      </div>
      <div class="gk-field"><label>Channel</label><select name="channel"><option value="stable">Stable (everyone)</option><option value="beta">Beta (devices set to beta)</option></select></div>
      <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin-bottom:14px"><input type="checkbox" name="is_mandatory" value="1"> Force everyone to install it</label>
      <button class="gk-btn gk-btn-primary gk-btn-block">Publish</button>
    </form>
  </div>
</div>
