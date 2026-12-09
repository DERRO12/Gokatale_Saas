<?php
$c = function ($k) use ($counts) { return isset($counts[$k]) ? $counts[$k] : 0; };
$total = array_sum($counts);
$max = max(1, max($signups));
?>
<div class="gk-kpis">
  <div class="gk-kpi"><span>Restaurants</span><b><?php echo number_format($total); ?></b><small><?php echo $c('active'); ?> paying &middot; <?php echo $c('trial'); ?> on trial</small></div>
  <div class="gk-kpi"><span>Monthly recurring revenue</span><b><?php echo gk_e(gk_money($mrr)); ?></b><small>from active subscriptions</small></div>
  <div class="gk-kpi"><span>Collected this month</span><b><?php echo gk_e(gk_money($revenue_month)); ?></b><small>since <?php echo date('j M'); ?></small></div>
  <div class="gk-kpi"><span>Needs attention</span><b><?php echo $c('expired') + $c('suspended'); ?></b><small><?php echo $c('expired'); ?> expired &middot; <a href="<?php echo base_url('superadmin/tickets'); ?>"><?php echo $open_tickets; ?> open tickets</a></small></div>
</div>

<div class="gk-grid-3">
  <div class="gk-card">
    <h3 style="font-size:16px">New restaurants, last 30 days</h3>
    <div class="gk-bars" style="margin-bottom:26px">
      <?php $i = 0; foreach ($signups as $d => $n): ?>
        <div style="height:<?php echo max(2, round($n / $max * 100)); ?>%" title="<?php echo gk_e(date('j M', strtotime($d)) . ': ' . $n); ?>"><?php if ($i++ % 5 === 0): ?><span><?php echo date('j M', strtotime($d)); ?></span><?php endif; ?></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="gk-card">
    <h3 style="font-size:16px">Renewals due in 7 days</h3>
    <?php if (!$expiring): ?><p class="gk-help">Nothing due this week.</p><?php endif; ?>
    <?php foreach ($expiring as $e): ?>
      <div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--gk-line)">
        <a href="<?php echo base_url('superadmin/restaurant/' . $e->id); ?>"><?php echo gk_e($e->business_name); ?></a>
        <span class="gk-badge <?php echo gk_e($e->subscription_status); ?>"><?php echo gk_e(date('j M', strtotime($e->subscription_ends_at))); ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<h3 style="font-size:16px;margin:28px 0 12px">Busiest restaurants today</h3>
<div class="gk-table-wrap">
  <table class="gk-table">
    <thead><tr><th>Restaurant</th><th>Orders</th><th>Sales</th></tr></thead>
    <tbody>
      <?php if (!$top): ?><tr><td colspan="3" class="gk-help">No sales recorded today yet.</td></tr><?php endif; ?>
      <?php foreach ($top as $t): ?>
      <tr><td><a href="<?php echo base_url('superadmin/restaurant/' . $t->id); ?>"><?php echo gk_e($t->business_name); ?></a></td><td><?php echo number_format($t->orders); ?></td><td><?php echo number_format($t->amount); ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
