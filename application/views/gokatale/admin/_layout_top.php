<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo gk_e($title); ?> | <?php echo gk_e(gk_setting('platform_name', 'Gokatale POS')); ?> Admin</title>
<link rel="icon" href="<?php echo base_url('images/gokatale-icon.svg'); ?>">
<link rel="stylesheet" href="<?php echo base_url('assets/gokatale/gk.css'); ?>">
</head>
<body class="gk">
<div class="gk-admin">
  <aside class="gk-side">
    <a class="gk-logo" href="<?php echo base_url('superadmin'); ?>"><span class="gk-logo-mark">G</span> Admin</a>
    <?php $nav = array(
        'Overview' => array('superadmin', 'dashboard'),
        'Restaurants' => array('superadmin/restaurants', 'restaurants'),
        'Payments' => array('superadmin/payments', 'payments'),
        'Plans' => array('superadmin/plans', 'plans'),
        'Support tickets' => array('superadmin/tickets', 'tickets'),
        'App releases' => array('superadmin/releases', 'releases'),
        'Announcements' => array('superadmin/announcements', 'announcements'),
        'Platform settings' => array('superadmin/settings', 'settings'),
    ); ?>
    <div class="sep">Platform</div>
    <?php foreach ($nav as $label => $n): ?>
      <a class="<?php echo $active === $n[1] ? 'on' : ''; ?>" href="<?php echo base_url($n[0]); ?>"><?php echo $label; ?></a>
    <?php endforeach; ?>
    <div class="sep">Shortcuts</div>
    <a href="<?php echo base_url(); ?>" target="_blank">Marketing site</a>
    <a href="<?php echo base_url('Outlet/outlets'); ?>">Restaurant back office</a>
    <a href="<?php echo base_url('Authentication/logOut'); ?>">Log out</a>
  </aside>
  <main class="gk-main">
    <div class="gk-topbar">
      <h1><?php echo gk_e($title); ?></h1>
      <div><?php if (!empty($actions)) echo $actions; ?></div>
    </div>
    <?php if ($m = $this->session->flashdata('gk_ok')): ?><div class="gk-alert gk-alert-ok"><?php echo gk_e($m); ?></div><?php endif; ?>
    <?php if ($m = $this->session->flashdata('gk_err')): ?><div class="gk-alert gk-alert-error"><?php echo gk_e($m); ?></div><?php endif; ?>
