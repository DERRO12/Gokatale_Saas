<?php $act = base_url('superadmin/restaurant_action/' . $c->id); $wa = preg_replace('/\D/', '', (string) $c->owner_phone); ?>
<div class="gk-grid-3">
  <div>
    <div class="gk-card" style="margin-bottom:20px">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
        <div>
          <span class="gk-badge <?php echo gk_e($state['status']); ?>"><?php echo gk_e(ucfirst($state['status'])); ?></span>
          <?php if ($state['ends_at']): ?><span class="gk-help">&nbsp;until <?php echo gk_e(date('j M Y', strtotime($state['ends_at']))); ?><?php if ($state['days_left'] !== null): ?> (<?php echo (int) $state['days_left']; ?> days)<?php endif; ?></span><?php endif; ?>
        </div>
        <?php if ($wa): ?><a class="gk-btn gk-btn-sm" style="background:#25d366;color:#fff!important" target="_blank" rel="noopener" href="https://wa.me/<?php echo $wa; ?>">WhatsApp owner</a><?php endif; ?>
      </div>
      <dl class="gk-dl" style="margin-top:16px">
        <dt>Restaurant code</dt><dd><b><?php echo gk_e($c->slug); ?></b></dd>
        <dt>Owner</dt><dd><?php echo gk_e($c->owner_name); ?> &middot; <?php echo gk_e($c->owner_email); ?> &middot; <?php echo gk_e($c->owner_phone); ?></dd>
        <dt>Country</dt><dd><?php echo gk_e($c->country); ?></dd>
        <dt>Joined</dt><dd><?php echo gk_e($c->created_date); ?></dd>
        <dt>Billing</dt><dd><?php echo gk_e(ucfirst($c->billing_interval)); ?></dd>
        <dt>Last 30 days</dt><dd><?php echo number_format($stats->orders); ?> orders, <?php echo number_format($stats->amount); ?> in sales<?php echo $stats->last_sale ? ', last sale ' . gk_e($stats->last_sale) : ''; ?></dd>
      </dl>
    </div>

    <h3 style="font-size:16px">Payments</h3>
    <div class="gk-table-wrap" style="margin-bottom:20px">
      <table class="gk-table">
        <thead><tr><th>Date</th><th>Period</th><th>Amount</th><th>Method</th><th>Reference</th></tr></thead>
        <tbody>
        <?php if (!$payments): ?><tr><td colspan="5" class="gk-help">No payments yet.</td></tr><?php endif; ?>
        <?php foreach ($payments as $p): ?>
          <tr><td><?php echo gk_e($p->created_at ?: $p->payment_date); ?></td><td><?php echo gk_e($p->period_start . ' to ' . $p->period_end); ?></td>
            <td><?php echo number_format($p->amount); ?></td><td><?php echo gk_e($p->method ?: $p->payment_type); ?></td><td><?php echo gk_e($p->trans_id); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="gk-grid-2">
      <div>
        <h3 style="font-size:16px">Outlets</h3>
        <div class="gk-table-wrap"><table class="gk-table"><tbody>
          <?php foreach ($outlets as $o): ?><tr><td><?php echo gk_e($o->outlet_name); ?><br><small class="gk-help"><?php echo gk_e($o->address); ?></small></td><td><?php echo gk_e($o->active_status); ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      </div>
      <div>
        <h3 style="font-size:16px">Staff (<?php echo count($users); ?>)</h3>
        <div class="gk-table-wrap"><table class="gk-table"><tbody>
          <?php foreach ($users as $u): ?><tr><td><?php echo gk_e($u->full_name); ?><br><small class="gk-help"><?php echo gk_e($u->email_address ?: $u->phone); ?></small></td><td><?php echo gk_e($u->designation ?: $u->role); ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      </div>
    </div>

    <h3 style="font-size:16px;margin-top:20px">Connected devices</h3>
    <div class="gk-table-wrap">
      <table class="gk-table">
        <thead><tr><th>Device</th><th>Type</th><th>App version</th><th>Last seen</th><th></th></tr></thead>
        <tbody>
        <?php if (!$devices): ?><tr><td colspan="5" class="gk-help">No desktop or mobile apps connected.</td></tr><?php endif; ?>
        <?php foreach ($devices as $d): ?>
          <tr><td><?php echo gk_e($d->device_name); ?></td><td><?php echo gk_e($d->device_type); ?></td><td><?php echo gk_e($d->app_version); ?></td><td><?php echo gk_e($d->last_used_at); ?></td>
            <td><form method="post" action="<?php echo $act; ?>"><?php echo $csrf; ?><input type="hidden" name="action" value="revoke_device"><input type="hidden" name="token_id" value="<?php echo (int) $d->id; ?>"><button class="gk-btn gk-btn-ghost gk-btn-sm">Disconnect</button></form></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Record a payment</h3>
      <form method="post" action="<?php echo $act; ?>"><?php echo $csrf; ?><input type="hidden" name="action" value="record_payment">
        <div class="gk-field"><label>Plan</label><select name="plan_id"><?php foreach ($plans as $p): ?><option value="<?php echo (int) $p->id; ?>" <?php echo (int) $p->id === (int) $c->plan_id ? 'selected' : ''; ?>><?php echo gk_e($p->plan_name . ' (' . gk_money($p->monthly_cost) . '/mo)'); ?></option><?php endforeach; ?></select></div>
        <div class="gk-row">
          <div class="gk-field"><label>Billing</label><select name="interval"><option value="monthly">Monthly</option><option value="yearly" <?php echo $c->billing_interval === 'yearly' ? 'selected' : ''; ?>>Yearly</option></select></div>
          <div class="gk-field"><label>Periods</label><input type="number" name="periods" value="1" min="1" max="36"></div>
        </div>
        <div class="gk-row">
          <div class="gk-field"><label>Amount</label><input type="number" name="amount" step="any" min="1" required></div>
          <div class="gk-field"><label>Method</label><select name="method"><option value="mobile_money">Mobile money</option><option value="bank">Bank</option><option value="cash">Cash</option><option value="card">Card</option></select></div>
        </div>
        <div class="gk-field"><label>Reference</label><input type="text" name="reference" placeholder="Transaction ID"></div>
        <button class="gk-btn gk-btn-primary gk-btn-block">Save payment and extend</button>
      </form>
    </div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Extend access for free</h3>
      <form method="post" action="<?php echo $act; ?>" style="display:flex;gap:8px"><?php echo $csrf; ?><input type="hidden" name="action" value="extend">
        <input type="number" name="days" value="7" min="1" max="730"><button class="gk-btn gk-btn-ghost">Add days</button></form>
    </div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Change plan</h3>
      <form method="post" action="<?php echo $act; ?>" style="display:flex;gap:8px"><?php echo $csrf; ?><input type="hidden" name="action" value="change_plan">
        <select name="plan_id"><?php foreach ($plans as $p): ?><option value="<?php echo (int) $p->id; ?>" <?php echo (int) $p->id === (int) $c->plan_id ? 'selected' : ''; ?>><?php echo gk_e($p->plan_name); ?></option><?php endforeach; ?></select>
        <button class="gk-btn gk-btn-ghost">Save</button></form>
    </div>
    <div class="gk-card" style="margin-bottom:16px">
      <h3 style="font-size:16px">Owner password</h3>
      <form method="post" action="<?php echo $act; ?>" style="display:flex;gap:8px"><?php echo $csrf; ?><input type="hidden" name="action" value="reset_owner_password">
        <input type="text" name="password" minlength="8" placeholder="New password" required><button class="gk-btn gk-btn-ghost">Set</button></form>
    </div>
    <div class="gk-card">
      <h3 style="font-size:16px">Access</h3>
      <?php if ($state['status'] === 'suspended'): ?>
        <form method="post" action="<?php echo $act; ?>"><?php echo $csrf; ?><input type="hidden" name="action" value="reactivate"><button class="gk-btn gk-btn-primary gk-btn-block">Reactivate restaurant</button></form>
      <?php else: ?>
        <form method="post" action="<?php echo $act; ?>" onsubmit="return confirm('Suspend this restaurant? All its staff and devices will be logged out.')"><?php echo $csrf; ?><input type="hidden" name="action" value="suspend"><button class="gk-btn gk-btn-danger gk-btn-block">Suspend restaurant</button></form>
      <?php endif; ?>
    </div>
  </div>
</div>
