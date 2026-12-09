<footer class="gk-footer">
  <div class="gk-wrap">
    <div>&copy; <?php echo date('Y'); ?> <?php echo gk_e(gk_setting('platform_name', 'Gokatale POS')); ?>. Restaurant software made for busy kitchens.</div>
    <div>
      <?php if (gk_setting('support_email')): ?><a href="mailto:<?php echo gk_e(gk_setting('support_email')); ?>"><?php echo gk_e(gk_setting('support_email')); ?></a> &middot; <?php endif; ?>
      <?php if (gk_setting('support_phone')): ?><?php echo gk_e(gk_setting('support_phone')); ?> &middot; <?php endif; ?>
      <a href="<?php echo base_url('Authentication/index'); ?>">Log in</a>
    </div>
  </div>
</footer>
<?php if (!empty($wa)): ?>
<a class="gk-wa" href="https://wa.me/<?php echo $wa; ?>?text=<?php echo rawurlencode('Hello, I would like to know more about ' . gk_setting('platform_name', 'Gokatale POS')); ?>" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp">&#9990;</a>
<?php endif; ?>
</body>
</html>
