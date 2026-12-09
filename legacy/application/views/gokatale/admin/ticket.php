<?php $wa = preg_replace('/\D/', '', (string) $t->owner_phone); ?>
<div class="gk-grid-3">
  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:18px"><?php echo gk_e($t->subject); ?></h3>
      <p class="gk-help"><?php echo gk_e($t->business_name); ?> (<?php echo gk_e($t->slug); ?>) &middot; <?php echo gk_e($t->category); ?> &middot; <?php echo gk_e($t->priority); ?> priority &middot; opened <?php echo gk_e($t->created_at); ?></p>
      <?php foreach ($msgs as $m): ?>
        <div class="gk-msg <?php echo $m->is_staff ? 'staff' : ''; ?>">
          <div class="meta"><?php echo $m->is_staff ? 'Support' : gk_e($m->full_name); ?> &middot; <?php echo gk_e($m->created_at); ?></div>
          <?php echo nl2br(gk_e($m->body)); ?>
        </div>
      <?php endforeach; ?>
    </div>
    <form class="gk-card" method="post" action="<?php echo base_url('superadmin/ticket/' . $t->id); ?>"><?php echo $csrf; ?>
      <div class="gk-field"><label>Reply</label><textarea name="body" rows="5"></textarea></div>
      <div style="display:flex;gap:8px;align-items:center">
        <select name="status" style="width:auto"><option value="answered">Mark answered</option><option value="pending">Mark pending</option><option value="closed">Close ticket</option><option value="open">Keep open</option></select>
        <button class="gk-btn gk-btn-primary">Send</button>
      </div>
    </form>
  </div>
  <div class="gk-card">
    <span class="gk-badge <?php echo gk_e($t->status); ?>"><?php echo gk_e(ucfirst($t->status)); ?></span>
    <p style="margin-top:14px"><a href="<?php echo base_url('superadmin/restaurant/' . $t->company_id); ?>">Open restaurant</a></p>
    <?php if ($wa): ?><a class="gk-btn gk-btn-sm" style="background:#25d366;color:#fff!important" target="_blank" rel="noopener" href="https://wa.me/<?php echo $wa; ?>?text=<?php echo rawurlencode('Hello from ' . gk_setting('platform_name', 'Gokatale POS') . ' support about ticket #' . $t->id . ': ' . $t->subject); ?>">Continue on WhatsApp</a><?php endif; ?>
  </div>
</div>
