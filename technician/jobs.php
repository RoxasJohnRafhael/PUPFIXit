<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('technician');
$tid = technician_id_for($u);
$show = $_GET['show'] ?? 'open'; $qs = trim($_GET['q'] ?? '');
$where = ['r.technician_id = ?']; $p = [(int)$tid];
if ($show === 'open') $where[] = "r.status IN ('Approved','Scheduled','In Progress')";
elseif ($show === 'waiting') $where[] = "EXISTS (SELECT 1 FROM status_updates su WHERE su.request_id = r.id AND su.status = 'Pending')";
elseif ($show === 'done') $where[] = "r.status = 'Completed'";
if ($qs !== '') {
    $idq = preg_match('/^(?:pf-?)?0*(\d+)$/i', $qs, $m) ? (int)$m[1] : 0;
    $where[] = '(r.title LIKE ? OR r.location LIKE ? OR r.id = ?)'; array_push($p, "%$qs%", "%$qs%", $idq);
}
$w = implode(' AND ', $where);
$total = $tid ? (int)q("SELECT COUNT(*) FROM repair_requests r WHERE $w", $p)->fetchColumn() : 0;
[$page, $pages, $off, $per] = paginate($total);
$rows = $tid ? q("SELECT r.*, c.name AS category, (SELECT COUNT(*) FROM status_updates su WHERE su.request_id = r.id AND su.status = 'Pending') AS waiting FROM repair_requests r JOIN categories c ON c.id = r.category_id WHERE $w ORDER BY FIELD(r.priority,'Urgent','High','Medium','Low'), r.id DESC LIMIT $per OFFSET $off", $p)->fetchAll() : [];
$pageTitle = 'My jobs'; $active = 'jobs';
include __DIR__ . '/../includes/header.php'; ?>
<div class="toolbar"><div class="tabs"><?php foreach (['open' => 'Active', 'waiting' => 'Awaiting confirmation', 'done' => 'Completed', 'all' => 'All'] as $k => $l): ?><a class="<?= $show === $k ? 'on' : '' ?>" href="?show=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div>
  <form method="get" class="filters" style="margin:0"><input type="hidden" name="show" value="<?= e($show) ?>"><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search title, location or PF-00012"><button class="btn btn-primary">Search</button></form></div>
<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>Job</th><th>Priority</th><th>Status</th><th>Scheduled</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['title']) ?></strong><br><small class="muted"><?= e(req_code($r['id'])) ?> · <?= e($r['location']) ?></small></td><td><?= badge($r['priority']) ?></td>
  <td><?= badge($r['status']) ?><?= $r['waiting'] ? '<br><small class="muted">Update awaiting confirmation</small>' : '' ?></td><td><?= e(fdate($r['scheduled_date'])) ?></td>
  <td><a class="btn btn-primary btn-sm" href="<?= url('technician/job.php?id=' . $r['id']) ?>">Open</a></td></tr><?php endforeach;
  if (!$rows) echo empty_row(5, 'No jobs here.'); ?></tbody></table></div></div>
<?= pager($page, $pages) ?>
<?php include __DIR__ . '/../includes/footer.php';
