<form class="gk-card" style="max-width:720px" method="post" action="<?php echo base_url('superadmin/settings'); ?>"><?php echo $csrf; ?>
  <?php foreach ($keys as $k => $label): ?>
    <div class="gk-field">
      <label for="<?php echo $k; ?>"><?php echo gk_e($label); ?></label>
      <?php if ($k === 'mobile_money_instructions'): ?>
        <textarea id="<?php echo $k; ?>" name="<?php echo $k; ?>" rows="3"><?php echo gk_e($values[$k]); ?></textarea>
      <?php else: ?>
        <input id="<?php echo $k; ?>" type="text" name="<?php echo $k; ?>" value="<?php echo gk_e($values[$k]); ?>">
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <p class="gk-help">The WhatsApp number powers the chat button on the website, the support page and the apps.</p>
  <button class="gk-btn gk-btn-primary">Save settings</button>
</form>
