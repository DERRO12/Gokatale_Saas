<?php
$wl = getWhiteLabel();
// pre($wl);exit;
$site_name = '';
$footer = '';
$favicon = '';
if($wl){
    if($wl->site_name){
        $site_name = $wl->site_name;
    }
    if($wl->footer){
        $footer = $wl->footer;
    }
    if($wl->system_logo){
        $system_logo = ($wl->system_logo === "gokatale-logo.svg" && gk_logo_url() ? gk_logo_url() : base_url()."images/".$wl->system_logo);
    }
    if(isset($wl->favicon) && $wl->favicon){
        $favicon = ($wl->favicon === "gokatale-icon.svg" ? gk_icons()["ico"] : base_url()."images/".$wl->favicon);
    }else{
        $favicon = gk_icons()["ico"];
    }
}
$company = getMainCompany();
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Log in | <?php echo escape_output($site_name); ?></title>
    <meta name="description" content="Log in to <?php echo escape_output($site_name); ?>, restaurant POS software for Uganda. Owners use email and password; staff use the restaurant code and PIN.">
    <link rel="canonical" href="<?php echo base_url('Authentication/index'); ?>">
    <meta name="robots" content="index, follow">
    <meta name="theme-color" content="#065f46">
    <link rel="manifest" href="<?php echo base_url('site.webmanifest'); ?>">
    <link rel="apple-touch-icon" href="<?php echo gk_icons()["180"]; ?>">
    <!-- Tell the browser to be responsive to screen width -->
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">

    <script src="<?php echo base_url(); ?>assets/bower_components/jquery/dist/jquery.min.js"></script>
    <link rel="stylesheet"
          href="<?php echo base_url(); ?>assets/bower_components/font-awesome/css/font-awesome.min.css">
    <!-- Ionicons -->
    <link rel="stylesheet" href="<?php echo base_url(); ?>assets/bower_components/Ionicons/css/ionicons.min.css">
    <!-- Latest compiled and minified CSS -->
    <!-- Latest compiled and minified JavaScript -->
    <script src="<?php echo base_url(); ?>frequent_changing/js/bootstrap.min.js"></script>
    
    <script src="<?php echo base_url(); ?>assets/pin_login/dist/jquery.pinlogin.min.js"></script>
    <link href="<?php echo base_url(); ?>assets/pin_login/src/jquery.pinlogin.css" rel="stylesheet" type="text/css" />
    
    <script src="<?php echo base_url(); ?>frequent_changing/js/login.js?v=1.1"></script>
    <link rel="icon" href="<?php echo escape_output($favicon) ?>" type="image/x-icon">
    <link href="<?php echo base_url(); ?>frequent_changing/notify/toastr.css" rel="stylesheet" type="text/css" />
<link rel="stylesheet" href="<?php echo base_url('assets/gokatale/gk-login.css'); ?>?v=<?php echo @filemtime(FCPATH.'../public/assets/gokatale/gk-login.css'); ?>">
</head>
<body class="gk-login">
<input type="hidden" value="<?php echo escape_output($company->login_type)?>" id="login_button_type">
<?php
    $active_login_button = $this->session->flashdata('active_login_button'); unset($_SESSION['active_login_button']);
    if(!$active_login_button){ $active_login_button = $company->active_login_button; }
    $show_tabs = ($company->login_type==1);
    $gk_brand = $site_name ?: 'Gokatale POS';
?>
<div class="gkl">
  <aside class="gkl-brand" aria-hidden="true">
    <a class="gkl-logo" href="<?php echo base_url(); ?>"><?php echo gk_brand_logo(gk_icons(), gk_logo_url(true), $gk_brand, 40); ?></a>
    <div class="gkl-hero">
      <p class="gkl-kicker">Restaurant point of sale</p>
      <h2>Every order, table and shilling, <em>in one place.</em></h2>
      <p class="gkl-sub">Sell fast at the till, send tickets to the kitchen, and see today's money the moment it comes in.</p>
    </div>
    <div class="gkl-board">
      <div class="gkl-tile gkl-t1"><span>Today</span><b data-gkl-count="1284500">0</b><small>UGX in sales</small></div>
      <div class="gkl-tile gkl-t2"><span>Tables</span><div class="gkl-tables"><i class="on"></i><i></i><i class="on"></i><i></i><i class="on"></i><i class="on"></i><i></i><i></i></div><small>5 busy, 3 free</small></div>
      <div class="gkl-tile gkl-t3"><span>Kitchen</span><div class="gkl-ticket"><em>T4</em> Luwombo x2</div><div class="gkl-ticket late"><em>T7</em> Goat ribs</div></div>
      <svg class="gkl-spark" viewBox="0 0 220 60" preserveAspectRatio="none"><path d="M0 50 L25 42 L50 46 L75 30 L100 34 L125 20 L150 26 L175 12 L200 16 L220 6" /></svg>
    </div>
    <p class="gkl-foot">Works on the web, on the Windows till and on phones.</p>
  </aside>

  <main class="gkl-panel">
    <div class="gkl-card">
      <a class="gkl-logo gkl-logo-sm" href="<?php echo base_url(); ?>"><?php echo gk_brand_logo(gk_icons(), gk_logo_url(false), $gk_brand, 38); ?></a>
      <p class="gkl-greet" id="gkl-greet">Welcome back</p>
      <h1>Sign in to your restaurant</h1>

      <?php if ($this->session->flashdata('exception_1')) { ?>
        <p class="gkl-alert bad" role="alert"><?php echo escape_output($this->session->flashdata('exception_1')); unset($_SESSION['exception_1']); ?></p>
      <?php } ?>
      <?php if ($this->session->flashdata('exception')) { ?>
        <p class="gkl-alert good" role="status"><?php echo escape_output($this->session->flashdata('exception')); unset($_SESSION['exception']); ?></p>
      <?php } ?>

      <div class="gkl-switch btn_login_pin_table" role="tablist" <?php echo $show_tabs ? '' : 'hidden'; ?>>
        <a href="#" role="tab" class="btn_login_pin_type active_login_button <?php echo $active_login_button==1?'active_login_btn':''?>" data-id="1">Email and password</a>
        <a href="#" role="tab" class="btn_pin_trigger btn_login_pin_type active_login_button <?php echo $active_login_button==2?'active_login_btn':''?>" data-id="2">Staff PIN</a>
      </div>

      <?php echo form_open(base_url() . 'Authentication/loginCheck', array('novalidate' => 'novalidate', 'id' => 'gkl-form', 'class' => 'gkl-form')) ?>
        <div class="gkl-field div_1 display_none_login">
          <label for="restaurant_code">Restaurant code</label>
          <input name="restaurant_code" type="text" id="restaurant_code" autocomplete="organization" placeholder="e.g. quick-start-diner" value="<?php echo escape_output(set_value('restaurant_code')); ?>"/>
        </div>
        <div class="div_1 display_none_login gkl-pin">
          <label>Your 4-digit PIN</label>
          <div id="loginpin"></div>
          <div class="gkl-keypad" aria-label="PIN keypad">
            <?php foreach ([1,2,3,4,5,6,7,8,9] as $d): ?><button type="button" data-key="<?php echo $d; ?>"><?php echo $d; ?></button><?php endforeach; ?>
            <button type="button" data-key="clear" class="soft">Clear</button><button type="button" data-key="0">0</button><button type="button" data-key="back" class="soft" aria-label="Delete">&#9003;</button>
          </div>
        </div>
        <input type="hidden" name="login_pin" id="login_pin" value="">
        <input type="hidden" name="active_login_button_hidden" id="active_login_button_hidden" value="<?php echo $active_login_button?>">

        <div class="gkl-field div_2">
          <label for="email_address"><?php echo lang('email_address'); ?></label>
          <input name="email_address" type="email" autocomplete="username" inputmode="email" placeholder="you@restaurant.com" value="<?php echo escape_output(set_value('email_address')); ?>" id="email_address" required="required"/>
          <?php if (form_error('email_address')) { ?><span class="gkl-err"><?php echo strip_tags(form_error('email_address')); ?></span><?php } ?>
        </div>
        <div class="gkl-field div_2">
          <div class="gkl-row"><label for="password"><?php echo lang('password'); ?></label><a class="gkl-link" href="<?php echo base_url()?>forgot-password-step-one">Forgot password?</a></div>
          <div class="gkl-pass">
            <input id="password" type="password" name="password" autocomplete="current-password" placeholder="Your password" required="required"/>
            <button type="button" class="gkl-eye" id="gkl-eye" aria-label="Show password">Show</button>
          </div>
          <span class="gkl-caps" id="gkl-caps" hidden>Caps Lock is on</span>
          <?php if (form_error('password')) { ?><span class="gkl-err"><?php echo strip_tags(form_error('password')); ?></span><?php } ?>
        </div>
        <label class="gkl-remember div_2"><input type="checkbox" id="gkl-remember" checked> Remember my email on this device</label>
        <div class="div_2">
          <button type="submit" class="submit_login gkl-submit" name="submit" value="submit"><span><?php echo lang('login'); ?></span></button>
        </div>
      <?php echo form_close();?>

      <p class="gkl-new">New here? <a href="<?php echo base_url()?>signup">Start a free trial</a></p>
      <?php $system_version_number = $this->session->userdata('system_version_number'); ?>
      <p class="gkl-meta"><span class="gkl-dot"></span> Secure sign in<?php echo $system_version_number ? ' · v'.escape_output($system_version_number) : ''; ?></p>
    </div>
  </main>
</div>
<script src="<?php echo base_url(); ?>frequent_changing/notify/toastr.js"></script>
<script src="<?php echo base_url('assets/gokatale/gk-login.js'); ?>?v=<?php echo @filemtime(FCPATH.'../public/assets/gokatale/gk-login.js'); ?>"></script>
</body>
</html>
