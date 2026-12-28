<?php
// Gokatale: the same sidebar as the dashboard (drawn by resources/gk/sidenav.php for both apps).
require_once FCPATH . '../resources/gk/sidenav.php';
$gk_role = (string) $this->session->userdata('role');
$gk_access = (array) $this->session->userdata('function_access');
$gk_company = getCompanyInfo();
require_once FCPATH . '../resources/gk/plan_features.php';
$gk_blocked = (array) $this->session->userdata('gk_blocked_modules');
$gk_no_apps = $gk_company && !empty($gk_company->plan_id) && (int) $gk_company->id !== 1
    && !gk_plan_has($this->db->select('gk_features')->where('id', (int) $gk_company->plan_id)->get('tbl_pricing_plans')->row('gk_features'), 'apps');
$gk_v = function ($f) { return @filemtime(FCPATH . '../public/assets/gokatale/' . $f); };
?>
<link rel="stylesheet" href="<?php echo base_url('assets/gokatale/gk-sidenav.css'); ?>?v=<?php echo $gk_v('gk-sidenav.css'); ?>">
<?php echo gk_sidenav_render(array(
    'name' => $gk_company && !empty($gk_company->business_name) ? $gk_company->business_name : '',
    'outlet' => $this->session->userdata('outlet_name'),
    'user' => $this->session->userdata('full_name'),
    'role' => $gk_role == 'Admin' ? 'Owner' : ($this->session->userdata('designation') ?: $gk_role),
    'admin' => $gk_role == 'Admin',
    'can' => function ($k) use ($gk_access) { return in_array($k, $gk_access, true); },
    'url' => function ($p) { return base_url($p); },
    'path' => $this->uri->uri_string(),
    'blocked' => $gk_blocked,
    'no_apps' => $gk_no_apps,
    'retail' => gk_is_retail(),
    'hotel' => $gk_company && $gk_company->gk_business_type === 'hotel',
    'goal' => $gk_company && isset($gk_company->gk_goal) ? $gk_company->gk_goal : '',
    'no_tables' => $gk_company && gk_counter_service($gk_company->gk_business_type)
        && !$this->db->where('company_id', (int) $gk_company->id)->where('del_status', 'Live')->count_all_results('tbl_tables'),
    'support_new' => (int) $this->db->where('company_id', (int) $this->session->userdata('company_id'))->where('status', 'answered')->count_all_results('gk_support_tickets'),
    'assistant' => gk_setting('ai_assistant', '1') === '1' ? base_url('assistant') : '',
    'welcome_video' => gk_setting('howto_video') ? base_url('storage/' . gk_setting('howto_video')) : '',
    'welcome' => !(int) $this->db->select('gk_welcome_seen')->where('id', (int) $this->session->userdata('user_id'))->get('tbl_users')->row('gk_welcome_seen'),
)); ?>
<?php
$gk_chip = $gk_company ? gk_plan_chip($gk_company->plan_id ? $this->db->select('plan_name')->where('id', (int) $gk_company->plan_id)->get('tbl_pricing_plans')->row('plan_name') : null, gk_subscription_state($gk_company)) : array('', false);
$GLOBALS['gk_topbar_html'] = gk_topbar_render(array(
    'plan_chip' => $gk_chip[0],
    'plan_warn' => $gk_chip[1],
    'user' => $this->session->userdata('full_name'),
    'role' => $gk_role == 'Admin' ? 'Owner' : ($this->session->userdata('designation') ?: $gk_role),
    'admin' => $gk_role == 'Admin',
    'can' => function ($k) use ($gk_access) { return in_array($k, $gk_access, true); },
    'url' => function ($p) { return base_url($p); },
    'languages' => array_map('basename', glob(APPPATH . 'language/*', GLOB_ONLYDIR) ?: array()),
    'language' => (string) $this->session->userdata('language'),
    'blocked' => $gk_blocked,
    'no_apps' => $gk_no_apps,
)); ?>
<script src="<?php echo base_url('assets/gokatale/gk-sidenav.js'); ?>?v=<?php echo $gk_v('gk-sidenav.js'); ?>"></script>
<script src="<?php echo base_url('assets/gokatale/gk-welcome.js'); ?>?v=<?php echo $gk_v('gk-welcome.js'); ?>" defer></script>
<script src="<?php echo base_url('assets/gokatale/gk-assistant.js'); ?>?v=<?php echo $gk_v('gk-assistant.js'); ?>" defer></script>
<script>
(function () {
  var b = document.body, s = document.getElementById('gk-sidenav');
  function closeNav() { s.classList.remove('open'); b.classList.remove('gk-nav-open'); }
  document.getElementById('gk-more-scrim').addEventListener('click', closeNav);
  // The header's menu button opens the sidebar on phones and shrinks it to icons on bigger screens.
  document.querySelectorAll('.menu-trigger-box .st').forEach(function (a) {
    a.removeAttribute('data-toggle');
    a.addEventListener('click', function (e) {
      e.preventDefault(); e.stopImmediatePropagation();
      if (window.innerWidth <= 860) { s.classList.toggle('open'); b.classList.toggle('gk-nav-open', s.classList.contains('open')); }
      else s.querySelector('.gk-sn-collapse').click();
    }, true);
  });
})();
</script>
