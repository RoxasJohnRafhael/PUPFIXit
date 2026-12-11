<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('admin');
$qs = trim($_GET['q'] ?? ''); $status = $_GET['status'] ?? ''; $prio = $_GET['priority'] ?? ''; $cat = (int)($_GET['category'] ?? 0);
$from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? ''; $sort = $_GET['sort'] ?? 'newest';
$where = ['1=1']; $p = [];
if ($qs !== '') {
    $idq = preg_match('/^(?:pf-?)?0*(\d+)$/i', $qs, $m) ? (int)$m[1] : 0;
    $where[] = '(r.title LIKE ? OR r.location LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR r.id = ?)'; array_push($p, "%$qs%", "%$qs%", "%$qs%", "%$qs%", $idq);
}
if (in_array($status, STATUSES, true)) { $where[] = 'r.status = ?'; $p[] = $status; }
if (in_array($prio, PRIORITIES, true)) { $where[] = 'r.priority = ?'; $p[] = $prio; }
if ($cat) { $where[] = 'r.category_id = ?'; $p[] = $cat; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'DATE(r.created_at) >= ?'; $p[] = $from; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'DATE(r.created_at) <= ?'; $p[] = $to; }
$orders = ['newest' => 'r.id DESC', 'oldest' => 'r.id ASC', 'priority' => "FIELD(r.priority,'Urgent','High','Medium','Low'), r.id DESC", 'status' => 'r.status, r.id DESC'];
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM repair_requests r JOIN users u ON u.id = r.user_id WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total);
$rows = q("SELECT r.*, c.name AS category, u.full_name, t.full_name AS tech, (SELECT COUNT(*) FROM status_updates su WHERE su.request_id = r.id AND su.status = 'Pending') AS pending_updates FROM repair_requests r JOIN users u ON u.id = r.user_id JOIN categories c ON c.id = r.category_id LEFT JOIN technicians t ON t.id = r.technician_id WHERE $w ORDER BY " . ($orders[$sort] ?? $orders['newest']) . " LIMIT $per OFFSET $off", $p)->fetchAll();
$cats = q('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$pageTitle = 'Repair requests'; $active = 'requests';
include __DIR__ . '/../includes/header.php'; ?>
<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search title, location, requester or PF-00012">
  <select name="category"><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <select name="priority"><option value="">All priorities</option><?php foreach (PRIORITIES as $x): ?><option <?= $prio === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select>
  <select name="status"><option value="">All statuses</option><?php foreach (STATUSES as $x): ?><option <?= $status === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select>
  <label class="inline">From <input type="date" name="from" value="<?= e($from) ?>"></label><label class="inline">To <input type="date" name="to" value="<?= e($to) ?>"></label>
  <select name="sort"><?php foreach (['newest' => 'Newest first', 'oldest' => 'Oldest first', 'priority' => 'Priority', 'status' => 'Status'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>
<div class="card"><div class="card-head"><h3><?= $total ?> request<?= $total === 1 ? '' : 's' ?></h3></div><div class="table-wrap"><table>
  <thead><tr><th>Request</th><th>Requester</th><th>Category</th><th>Priority</th><th>Status</th><th>Technician</th><th>Submitted</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><strong><?= e($r['title']) ?></strong><br><small class="muted"><?= e(req_code($r['id'])) ?> · <?= e($r['location']) ?></small></td><td><?= e($r['full_name']) ?></td><td><?= e($r['category']) ?></td><td><?= badge($r['priority']) ?></td><td><?= badge($r['status']) ?><?= $r['pending_updates'] ? '<br><small class="muted">Update awaiting confirmation</small>' : '' ?></td><td><?= e($r['tech'] ?: '—') ?></td><td><?= e(fdate($r['created_at'])) ?></td>
    <td><a class="btn btn-primary btn-sm" href="<?= url('admin/request_view.php?id=' . $r['id']) ?>">Manage</a></td></tr>
  <?php endforeach; if (!$rows) echo empty_row(8, 'No requests match these filters.'); ?>
</tbody></table></div></div>
<?= pager($page, $pages) ?>
<?php include __DIR__ . '/../includes/footer.php';
