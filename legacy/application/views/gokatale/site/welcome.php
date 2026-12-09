<?php $this->load->view('gokatale/site/_head', array('title' => 'Welcome | ' . gk_setting('platform_name', 'Gokatale POS'))); ?>
<?php $this->load->view('gokatale/site/_nav'); ?>
<section class="gk-section">
  <div class="gk-wrap" style="max-width:640px">
    <div class="gk-card" style="text-align:center;padding:40px">
      <div class="gk-logo-mark" style="width:56px;height:56px;margin:0 auto 18px;font-size:28px">&#10003;</div>
      <h1 style="font-size:30px">Welcome to <?php echo gk_e(gk_setting('platform_name', 'Gokatale POS')); ?>!</h1>
      <p style="color:var(--gk-ink-2)"><b><?php echo gk_e($w['business']); ?></b> is ready, and your free trial has started.</p>
      <dl class="gk-dl" style="text-align:left;max-width:380px;margin:24px auto">
        <dt>Login email</dt><dd><?php echo gk_e($w['email']); ?></dd>
        <dt>Restaurant code</dt><dd><b><?php echo gk_e($w['slug']); ?></b></dd>
      </dl>
      <p class="gk-help">Keep the restaurant code. Staff use it with their PIN, and the Windows and mobile apps ask for it when you connect them.</p>
      <a class="gk-btn gk-btn-primary" style="margin-top:12px" href="<?php echo base_url('Authentication/index'); ?>">Log in and set up my menu</a>
    </div>
  </div>
</section>
<?php $this->load->view('gokatale/site/_foot'); ?>
