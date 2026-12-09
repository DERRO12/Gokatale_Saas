<?php
// Gokatale: the same sidebar as the dashboard (drawn by resources/gk/sidenav.php for both apps).
require_once FCPATH . '../resources/gk/sidenav.php';
$gk_role = (string) $this->session->userdata('role');
$gk_access = (array) $this->session->userdata('function_access');
$gk_company = getCompanyInfo();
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
)); ?>
<script src="<?php echo base_url('assets/gokatale/gk-sidenav.js'); ?>?v=<?php echo $gk_v('gk-sidenav.js'); ?>"></script>
<script>
(function () {
  var b = document.body, more = document.getElementById('gk-more-toggle');
  function setMore(on) { b.classList.toggle('gk-more', on); if (on) b.classList.remove('sidebar-collapse'); }
  more.addEventListener('click', function (e) { e.preventDefault(); setMore(!b.classList.contains('gk-more')); });
  document.getElementById('gk-more-scrim').addEventListener('click', function () { setMore(false); document.getElementById('gk-sidenav').classList.remove('open'); b.classList.remove('gk-nav-open'); });
  if (location.hash === '#all') setMore(true);
  // The header's menu button opens this sidebar on phones and the full menu on bigger screens.
  document.querySelectorAll('.menu-trigger-box .st').forEach(function (a) {
    a.removeAttribute('data-toggle');
    a.addEventListener('click', function (e) {
      e.preventDefault(); e.stopImmediatePropagation();
      if (window.innerWidth <= 860) { var s = document.getElementById('gk-sidenav'); s.classList.toggle('open'); b.classList.toggle('gk-nav-open', s.classList.contains('open')); }
      else setMore(!b.classList.contains('gk-more'));
    }, true);
  });
})();
</script>
