<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$me = require_login('admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $t = q('SELECT * FROM users WHERE id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
    if (!$t) flash('error', 'User not found.');
    elseif ((int)$t['id'] === (int)$me['id']) flash('error', 'You cannot change your own account here.');
    elseif (($_POST['action'] ?? '') === 'toggle') {
        q('UPDATE users SET is_active = ? WHERE id = ?', [$t['is_active'] ? 0 : 1, $t['id']]);
        flash('success', $t['full_name'] . ($t['is_active'] ? ' was deactivated.' : ' was activated.'));
    } elseif (($_POST['action'] ?? '') === 'role' && $t['role'] !== 'technician') {
        q('UPDATE users SET role = ? WHERE id = ?', [$t['role'] === 'admin' ? 'user' : 'admin', $t['id']]);
        flash('success', $t['full_name'] . ' is now ' . ($t['role'] === 'admin' ? 'a regular user.' : 'an administrator.'));
    }
    redirect('admin/users.php' . (!empty($_GET['page']) ? '?page=' . (int)$_GET['page'] : ''));
}
$qs = trim($_GET['q'] ?? ''); $role = $_GET['role'] ?? ''; $st = $_GET['state'] ?? ''; $sort = $_GET['sort'] ?? 'newest';
$where = ['1=1']; $p = [];
if ($qs !== '') { $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.student_id LIKE ?)'; array_push($p, "%$qs%", "%$qs%", "%$qs%", "%$qs%"); }
if (in_array($role, ['user', 'admin', 'technician'], true)) { $where[] = 'u.role = ?'; $p[] = $role; }
if ($st === 'active' || $st === 'inactive') { $where[] = 'u.is_active = ?'; $p[] = $st === 'active' ? 1 : 0; }
$orders = ['newest' => 'u.id DESC', 'oldest' => 'u.id ASC', 'name' => 'u.full_name ASC', 'requests' => 'reqs DESC, u.id DESC'];
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM users u WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total);
$rows = q("SELECT u.*, (SELECT COUNT(*) FROM repair_requests r WHERE r.user_id = u.id) AS reqs FROM users u WHERE $w ORDER BY " . ($orders[$sort] ?? $orders['newest']) . " LIMIT $per OFFSET $off", $p)->fetchAll();
$pageTitle = 'Users'; $active = 'users';
include __DIR__ . '/../includes/header.php'; ?>
<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search name, email, student number or phone">
  <select name="role"><option value="">All roles</option><option value="user" <?= $role === 'user' ? 'selected' : '' ?>>Users</option><option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admins</option><option value="technician" <?= $role === 'technician' ? 'selected' : '' ?>>Repairmen</option></select>
  <select name="state"><option value="">Any status</option><option value="active" <?= $st === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $st === 'inactive' ? 'selected' : '' ?>>Deactivated</option></select>
  <select name="sort"><?php foreach (['newest' => 'Newest first', 'oldest' => 'Oldest first', 'name' => 'Name A–Z', 'requests' => 'Most requests'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>
<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Requests</th><th>Joined</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $self = (int)$r['id'] === (int)$me['id']; ?>
    <tr><td><strong><?= e($r['full_name']) ?></strong><br><small class="muted"><?= e($r['email']) ?><?= $r['student_id'] ? ' · ' . e($r['student_id']) : '' ?></small></td><td><?= badge(['admin' => 'Admin', 'technician' => 'Repairman'][$r['role']] ?? 'User') ?></td>
    <td><?= $r['is_active'] ? badge('Active') : badge('Deactivated') ?></td><td><?= (int)$r['reqs'] ?></td><td><?= e(fdate($r['created_at'])) ?></td>
    <td class="row-actions"><a class="btn btn-light btn-sm" href="<?= url('admin/user_view.php?id=' . $r['id']) ?>">View</a>
      <?php if (!$self): ?>
      <form method="post" data-confirm="<?= $r['is_active'] ? 'Deactivate' : 'Activate' ?> this account?"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-light btn-sm"><?= $r['is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
      <?php if ($r['role'] !== 'technician'): ?><form method="post" data-confirm="Change this person's role?"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-light btn-sm"><?= $r['role'] === 'admin' ? 'Make user' : 'Make admin' ?></button></form><?php endif; ?>
      <?php endif; ?></td></tr>
  <?php endforeach; if (!$rows) echo empty_row(6, 'No users match these filters.'); ?>
</tbody></table></div></div>
<?= pager($page, $pages) ?>
<?php include __DIR__ . '/../includes/footer.php';
