<?php
// Gokatale: the same sidebar as the Laravel dashboard, with the restaurant's name on top.
// The older full menu stays reachable from "All features".
$gk_role = $this->session->userdata('role');
$gk_access = (array) $this->session->userdata('function_access');
$gk_can = function ($key) use ($gk_role, $gk_access) { return $gk_role == 'Admin' || in_array($key, $gk_access, true); };
$gk_company = getCompanyInfo();
$gk_name = $gk_company && !empty($gk_company->business_name) ? $gk_company->business_name : 'Gokatale POS';
$gk_seg = strtolower((string) $this->uri->segment(1));
$gk_nav = array(
    array('Dashboard', 'overview', 'view-1', 'M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z', array('overview', 'dashboard')),
    array('POS', 'POSChecker/posAndWaiterMiddleman', 'pos_1-73', 'M4 4h16v12H4zM8 20h8M12 16v4', array('poschecker')),
    array('Sales', 'Sale/sales', 'view-123', 'M3 3v18h18M7 15l4-4 3 3 5-6', array('sale')),
    array('Menu', 'foodMenu/foodMenus', 'view-234', 'M4 6h16M4 12h16M4 18h10', array('foodmenu', 'foodmenucategory', 'modifier', 'ingredient', 'ingredientcategory')),
    array('Purchases', 'Purchase/purchases', 'view-106', 'M6 6h15l-2 9H8zM6 6L5 3H2m6 18a1 1 0 100-2 1 1 0 000 2zm10 0a1 1 0 100-2 1 1 0 000 2z', array('purchase', 'supplier', 'supplierpayment')),
    array('Expenses', 'Expense/expenses', 'view-142', 'M12 1v22M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6', array('expense', 'expenseitems')),
    array('Stock', 'Inventory/index', 'view-129', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8', array('inventory', 'inventory_adjustment', 'waste')),
    array('Customers', 'customer/customers', 'view-249', 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8z', array('customer', 'customer_due_receive')),
    array('Reports', 'Report/dailySummaryReport', 'view-161', 'M9 17v-6m4 6V7m4 10v-3M4 4h16v16H4z', array('report')),
    array('Staff', 'User/users', 'view-291', 'M17 21v-2a4 4 0 00-3-3.87M9 11a4 4 0 100-8 4 4 0 000 8zm14 10v-2a4 4 0 00-3-3.87', array('user', 'role', 'attendance')),
    array('Settings', 'setting/index', 'view-31', 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z', array('setting', 'outlet', 'kitchen', 'counter', 'table', 'paymentmethod', 'whitelabel', 'printer')),
);
?>
<aside class="gk-sidenav" id="gk-sidenav">
    <a class="gk-sidenav-brand" href="<?php echo base_url('overview'); ?>" title="<?php echo escape_output($gk_name); ?>"><span class="gk-logo-mark"><?php echo escape_output(mb_strtoupper(mb_substr($gk_name, 0, 1))); ?></span><span><?php echo escape_output($gk_name); ?></span></a>
    <nav>
        <?php foreach ($gk_nav as $gk_i): if (!$gk_can($gk_i[2])) continue; ?>
        <a href="<?php echo base_url($gk_i[1]); ?>" class="<?php echo in_array($gk_seg, $gk_i[4], true) ? 'on' : ''; ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="<?php echo $gk_i[3]; ?>"/></svg><span><?php echo $gk_i[0]; ?></span></a>
        <?php endforeach; ?>
    </nav>
    <div class="gk-sidenav-foot">
        <?php if ($gk_role == 'Admin'): ?><a href="<?php echo base_url('setup'); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg><span>Getting started</span></a><?php endif; ?>
        <a href="javascript:void(0)" id="gk-more-toggle"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg><span>All features</span></a>
        <a href="<?php echo base_url('Authentication/logOut'); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg><span>Log out</span></a>
    </div>
</aside>
<div class="gk-more-scrim" id="gk-more-scrim"></div>
<script>
(function () {
  var b = document.body;
  function setMore(on) { b.classList.toggle('gk-more', on); if (on) b.classList.remove('sidebar-collapse'); }
  document.getElementById('gk-more-toggle').addEventListener('click', function () { setMore(!b.classList.contains('gk-more')); });
  document.getElementById('gk-more-scrim').addEventListener('click', function () { setMore(false); document.getElementById('gk-sidenav').classList.remove('open'); });
  if (location.hash === '#all') setMore(true);
  // The header's menu button opens this sidebar on small screens and the full menu on large ones.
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
