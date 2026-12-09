<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo gk_e(isset($title) ? $title : gk_setting('platform_name', 'Gokatale POS') . ' | Restaurant POS and management'); ?></title>
<meta name="description" content="Gokatale POS runs your restaurant: point of sale, kitchen display, tables, inventory, reports and an offline Windows till. Mobile money ready. Start a free trial.">
<meta name="theme-color" content="#065f46">
<meta property="og:type" content="website">
<meta property="og:title" content="<?php echo gk_e(gk_setting('platform_name', 'Gokatale POS')); ?>: restaurant POS and management">
<meta property="og:description" content="POS, kitchen display, inventory and reports for restaurants, cafes and bars. Works offline. Free trial.">
<meta property="og:url" content="<?php echo base_url(); ?>">
<link rel="canonical" href="<?php echo base_url(); ?>">
<script type="application/ld+json">{"@context":"https://schema.org","@type":"SoftwareApplication","name":"Gokatale POS","applicationCategory":"BusinessApplication","operatingSystem":"Web, Windows, Android","description":"Restaurant point of sale, kitchen display, inventory and reports.","offers":{"@type":"Offer","price":"0","priceCurrency":"UGX","description":"Free trial"}}</script>
<link rel="stylesheet" href="<?php echo base_url('assets/gokatale/gk.css'); ?>">
</head>
<body class="gk">
<?php $wa = preg_replace('/\D/', '', gk_setting('support_whatsapp')); ?>
