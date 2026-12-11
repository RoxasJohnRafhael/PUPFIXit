<?php
/** Dashboard layout: icon rail + greeting header. Set $pageTitle and $active before including. */
$me = current_user();
$role = $me['role'];
$nav = [
    'admin' => [['dashboard', 'Dashboard', 'admin/dashboard.php', 'grid'], ['requests', 'Repair requests', 'admin/requests.php', 'file'], ['appointments', 'Appointments', 'admin/appointments.php', 'calendar'],
        ['users', 'Users', 'admin/users.php', 'users'], ['students', 'Student IDs', 'admin/students.php', 'award'], ['categories', 'Services & categories', 'admin/categories.php', 'folder'], ['technicians', 'Technicians', 'admin/technicians.php', 'briefcase']],
    'technician' => [['dashboard', 'Dashboard', 'technician/dashboard.php', 'grid'], ['jobs', 'My jobs', 'technician/jobs.php', 'tool'], ['notifications', 'Notifications', 'notifications.php', 'bell']],
    'user' => [['dashboard', 'Dashboard', 'user/dashboard.php', 'grid'], ['new', 'New repair request', 'user/new_request.php', 'plus'], ['requests', 'My requests', 'user/requests.php', 'file'],
        ['appointments', 'Appointments', 'user/appointments.php', 'calendar'], ['notifications', 'Notifications', 'notifications.php', 'bell']],
][$role] ?? [];
$searchTo = ['admin' => 'admin/requests.php', 'technician' => 'technician/jobs.php'][$role] ?? 'user/requests.php';
$isDash = ($active ?? '') === 'dashboard';
$roleLabel = ['admin' => 'Administrator', 'technician' => 'Repairman'][$role] ?? 'Repair requester';
$unread = (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$me['id']])->fetchColumn();
$latest = q('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 5', [$me['id']])->fetchAll();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#4d0d10">
<title><?= e($pageTitle ?? 'PUPFix') ?> – PUPFix</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/css/style.css') ?>?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= url(home_for($me)) ?>"><span class="brand-mark">PF</span><span class="lbl brand-name">PUPFix</span></a>
  <nav>
    <?php foreach ($nav as [$key, $label, $href, $ico]): ?>
      <a href="<?= url($href) ?>" class="<?= ($active ?? '') === $key ? 'active' : '' ?>" data-label="<?= e($label) ?>"><?= icon($ico) ?><span class="lbl"><?= e($label) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div class="side-foot">
    <a href="<?= url('settings.php') ?>" class="rail-btn <?= ($active ?? '') === 'settings' ? 'active' : '' ?>" data-label="Settings"><?= icon('sliders') ?><span class="lbl">Settings</span></a>
    <form method="post" action="<?= url('logout.php') ?>" class="rail-form"><?= csrf_field() ?><button class="rail-btn" data-label="Sign out"><?= icon('logout') ?><span class="lbl">Sign out</span></button></form>
  </div>
</aside>
<div class="scrim"></div>
<div class="main">
  <header class="topbar">
    <button class="menu-btn" type="button" aria-label="Open menu" aria-expanded="false"><?= icon('menu') ?></button>
    <div class="greet"><?= avatar_html($me, 'avatar-md') ?>
      <div><h1><?= $isDash ? 'Welcome, ' . e(strtok($me['full_name'], ' ')) . '!' : e($pageTitle ?? '') ?></h1><small><?= $isDash ? 'Repair Request &amp; Maintenance Management System' : 'PUPFix · ' . e($roleLabel) ?></small></div></div>
    <form class="search" method="get" action="<?= url($searchTo) ?>" role="search">
      <?php if ($role === 'technician'): ?><input type="hidden" name="show" value="all"><?php endif; ?>
      <input type="search" name="q" placeholder="Search requests…" aria-label="Search requests"><button aria-label="Search"><?= icon('search') ?></button></form>
    <div class="pill">
      <div class="bell">
        <button type="button" class="bell-btn" aria-label="Notifications" aria-expanded="false"><?= icon('bell') ?><?php if ($unread): ?><span class="count"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></button>
        <div class="dropdown" hidden>
          <div class="dd-head"><strong>Notifications</strong><a href="<?= url('notifications.php') ?>">View all</a></div>
          <?php if (!$latest): ?><p class="empty">You’re all caught up.</p><?php endif; ?>
          <?php foreach ($latest as $n): ?>
            <a class="dd-item <?= $n['is_read'] ? '' : 'unread' ?>" href="<?= url('notifications.php?open=' . $n['id']) ?>">
              <strong><?= e($n['title']) ?></strong><span><?= e($n['message']) ?></span><small><?= e(fdt($n['created_at'])) ?></small>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
      <a class="who-link" href="<?= url('settings.php') ?>" aria-label="Settings"><?= avatar_html($me, 'avatar-sm') ?></a>
    </div>
  </header>
  <main class="content">
    <?php foreach (flashes() as [$type, $msg]): ?><div class="alert alert-<?= e($type) ?>" role="status"><?= e($msg) ?></div><?php endforeach; ?>
