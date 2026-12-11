<?php
require_once __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (isset($_GET['open'])) { // mark one as read, then go to its page
    $n = q('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [(int)$_GET['open'], $u['id']])->fetch();
    if ($n) { q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$n['id']]); redirect($n['link'] ?: 'notifications.php'); }
    redirect('notifications.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'read_all') { q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$u['id']]); flash('success', 'All notifications marked as read.'); }
    if (($_POST['action'] ?? '') === 'read_one') q('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [(int)$_POST['id'], $u['id']]);
    redirect('notifications.php');
}
$filter = ($_GET['show'] ?? '') === 'unread' ? 'AND is_read = 0' : '';
$total = (int)q("SELECT COUNT(*) FROM notifications WHERE user_id = ? $filter", [$u['id']])->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, 15);
$rows = q("SELECT * FROM notifications WHERE user_id = ? $filter ORDER BY id DESC LIMIT $per OFFSET $off", [$u['id']])->fetchAll();
$pageTitle = 'Notifications'; $active = 'notifications';
include __DIR__ . '/includes/header.php'; ?>
<div class="toolbar">
  <div class="tabs"><a class="<?= $filter ? '' : 'on' ?>" href="?">All</a><a class="<?= $filter ? 'on' : '' ?>" href="?show=unread">Unread</a></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-light">Mark all as read</button></form>
</div>
<div class="card">
  <?php if (!$rows): ?><p class="empty">No notifications here yet.</p><?php endif; ?>
  <?php foreach ($rows as $n): ?>
    <div class="note <?= $n['is_read'] ? '' : 'unread' ?>">
      <div><strong><?= e($n['title']) ?></strong><p><?= e($n['message']) ?></p><small class="muted"><?= e(fdt($n['created_at'])) ?></small></div>
      <div class="row-actions">
        <?php if ($n['link']): ?><a class="btn btn-light btn-sm" href="<?= url('notifications.php?open=' . $n['id']) ?>">Open</a><?php endif; ?>
        <?php if (!$n['is_read']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_one"><input type="hidden" name="id" value="<?= $n['id'] ?>"><button class="btn btn-light btn-sm">Mark read</button></form><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?= pager($page, $pages) ?>
<?php include __DIR__ . '/includes/footer.php';
