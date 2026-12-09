<?php $blank = (object) array('id' => 0, 'plan_name' => '', 'monthly_cost' => '', 'price_for_month2' => '', 'number_of_maximum_users' => 5, 'number_of_maximum_outlets' => 1,
    'number_of_maximum_invoices' => 0, 'trail_days' => 14, 'is_recommended' => 'No', 'description' => '', 'restaurants' => 0); ?>
<p class="gk-help" style="margin-top:-10px">Prices show on the marketing site. "Yearly price per month" is what a restaurant pays per month when billed yearly. Separate the plan's selling points with commas. Set max sales to 0 for unlimited.</p>
<div class="gk-grid-2">
<?php foreach (array_merge($plans, array($blank)) as $p): ?>
  <form class="gk-card" method="post" action="<?php echo base_url('superadmin/plans'); ?>"><?php echo $csrf; ?>
    <input type="hidden" name="id" value="<?php echo (int) $p->id; ?>">
    <h3 style="font-size:16px"><?php echo $p->id ? gk_e($p->plan_name) . ' <span class="gk-help">&middot; ' . (int) $p->restaurants . ' restaurants</span>' : 'New plan'; ?></h3>
    <div class="gk-field"><label>Name</label><input type="text" name="plan_name" value="<?php echo gk_e($p->plan_name); ?>" required></div>
    <div class="gk-row">
      <div class="gk-field"><label>Monthly price</label><input type="number" step="any" name="monthly_cost" value="<?php echo gk_e($p->monthly_cost); ?>"></div>
      <div class="gk-field"><label>Yearly price per month</label><input type="number" step="any" name="price_for_month2" value="<?php echo gk_e($p->price_for_month2); ?>"></div>
    </div>
    <div class="gk-row">
      <div class="gk-field"><label>Max outlets</label><input type="number" name="number_of_maximum_outlets" value="<?php echo (int) $p->number_of_maximum_outlets; ?>"></div>
      <div class="gk-field"><label>Max staff</label><input type="number" name="number_of_maximum_users" value="<?php echo (int) $p->number_of_maximum_users; ?>"></div>
    </div>
    <div class="gk-row">
      <div class="gk-field"><label>Max sales a month</label><input type="number" name="number_of_maximum_invoices" value="<?php echo (int) $p->number_of_maximum_invoices; ?>"></div>
      <div class="gk-field"><label>Trial days</label><input type="number" name="trail_days" value="<?php echo (int) $p->trail_days; ?>"></div>
    </div>
    <div class="gk-field"><label>Selling points</label><textarea name="description" rows="2"><?php echo gk_e($p->description); ?></textarea></div>
    <label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" name="is_recommended" value="1" <?php echo $p->is_recommended === 'Yes' ? 'checked' : ''; ?>> Highlight as most popular</label>
    <div style="display:flex;gap:8px;margin-top:14px">
      <button class="gk-btn gk-btn-primary gk-btn-sm" type="submit">Save</button>
      <?php if ($p->id): ?><button class="gk-btn gk-btn-ghost gk-btn-sm" type="submit" name="archive" value="1" onclick="return confirm('Hide this plan from new signups?')">Archive</button><?php endif; ?>
    </div>
  </form>
<?php endforeach; ?>
</div>
