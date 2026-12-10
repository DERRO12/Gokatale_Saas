<?php $this->load->view('gokatale/site/_head', array('title' => 'Start your free trial | ' . gk_setting('platform_name', 'Gokatale POS'))); $o = $old; $v = function ($k) use ($o) { return isset($o[$k]) ? gk_e($o[$k]) : ''; }; ?>
<div class="gk-auth">
  <aside class="gk-auth-side">
    <a class="gk-logo" href="<?php echo base_url(); ?>"><?php echo gk_brand_mark(gk_icons()); ?> <?php echo gk_e(gk_setting('platform_name', 'Gokatale POS')); ?></a>
    <div>
      <h2>Your restaurant, running smoothly by tonight.</h2>
      <ul style="padding-left:18px;line-height:2">
        <li>Free trial, no card needed</li>
        <li>POS, kitchen display, tables and stock</li>
        <li>Windows till app that works offline</li>
        <li>Help on WhatsApp when you need it</li>
      </ul>
    </div>
    <p style="font-size:13px">Already have an account? <a style="color:#fde68a" href="<?php echo base_url('Authentication/index'); ?>">Log in</a></p>
  </aside>
  <main class="gk-auth-main">
    <div class="gk-auth-box">
      <h1 style="font-size:28px">Create your restaurant account</h1>
      <p class="gk-help" style="margin-bottom:22px">It takes about a minute.</p>
      <?php if ($error): ?><div class="gk-alert gk-alert-error"><?php echo gk_e($error); ?></div><?php endif; ?>
      <form method="post" action="<?php echo base_url('signup'); ?>" autocomplete="on">
        <div class="gk-field">
          <label>Choose a plan</label>
          <div class="gk-plan-pick">
            <?php foreach ($plans as $p): ?>
            <label><input type="radio" name="plan_id" value="<?php echo (int) $p->id; ?>" <?php echo (int) $p->id === (int) $selected_plan ? 'checked' : ''; ?>><span><?php echo gk_e($p->plan_name); ?></span><small><?php echo gk_e(gk_money($p->monthly_cost)); ?>/mo</small></label>
            <?php endforeach; ?>
          </div>
          <div class="gk-help">You won't pay anything during the trial, and you can change plans later.</div>
        </div>
        <div class="gk-field"><label for="business_name">Restaurant name</label><input id="business_name" type="text" name="business_name" value="<?php echo $v('business_name'); ?>" required maxlength="80" placeholder="e.g. Mama's Kitchen"></div>
        <div class="gk-row">
          <div class="gk-field"><label for="owner_name">Your name</label><input id="owner_name" type="text" name="owner_name" value="<?php echo $v('owner_name'); ?>" required maxlength="25"></div>
          <div class="gk-field"><label for="phone">Phone (WhatsApp)</label><input id="phone" type="tel" name="phone" value="<?php echo $v('phone'); ?>" required maxlength="20" placeholder="+256 7XX XXX XXX"></div>
        </div>
        <div class="gk-field"><label for="email">Email</label><input id="email" type="email" name="email" value="<?php echo $v('email'); ?>" required maxlength="50"></div>
        <div class="gk-row">
          <div class="gk-field"><label for="password">Password</label><input id="password" type="password" name="password" required minlength="8" maxlength="25"></div>
          <div class="gk-field"><label for="country">Country</label>
            <select id="country" name="country">
              <?php foreach (array('Uganda', 'Kenya', 'Tanzania', 'Rwanda', 'South Sudan', 'DR Congo', 'Burundi', 'Other') as $c): ?>
              <option <?php echo ($v('country') ?: 'Uganda') === $c ? 'selected' : ''; ?>><?php echo $c; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
        <button class="gk-btn gk-btn-primary gk-btn-block" type="submit">Start my free trial</button>
        <p class="gk-help" style="text-align:center;margin-top:14px">By signing up you agree to our terms of service.</p>
      </form>
    </div>
  </main>
</div>
</body>
</html>
