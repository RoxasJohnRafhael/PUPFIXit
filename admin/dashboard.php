<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
$u = require_login('admin');
$s = q("SELECT COUNT(*) total, COALESCE(SUM(status IN ('Submitted','Under Review')),0) pending, COALESCE(SUM(status IN ('Approved','Scheduled')),0) approved,
        COALESCE(SUM(status='In Progress'),0) inprog, COALESCE(SUM(status='Completed'),0) done, COALESCE(SUM(status='Rejected'),0) rejected FROM repair_requests")->fetch();
$users = (int)q("SELECT COUNT(*) FROM users WHERE role='user'")->fetchColumn();
$byCat = array_column(q('SELECT c.name, COUNT(r.id) c FROM categories c LEFT JOIN repair_requests r ON r.category_id = c.id GROUP BY c.id ORDER BY c.name')->fetchAll(), 'c', 'name');
$appt = ['Pending' => 0, 'Approved' => 0, 'Rescheduled' => 0];
foreach (q("SELECT status, COUNT(*) c FROM appointments WHERE appt_date >= CURDATE() AND status IN " . ACTIVE_APPT . " GROUP BY status")->fetchAll() as $r) $appt[$r['status']] = (int)$r['c'];
$activeN = (int)$s['pending'] + (int)$s['approved'] + (int)$s['inprog'];
$week = last7('SELECT DATE(created_at) d, COUNT(*) c FROM repair_requests WHERE created_at >= ? GROUP BY DATE(created_at)');
$recent = q('SELECT r.*, c.name AS category, t.full_name AS tech FROM repair_requests r JOIN categories c ON c.id = r.category_id LEFT JOIN technicians t ON t.id = r.technician_id ORDER BY r.id DESC LIMIT 5')->fetchAll();
$awaiting = q("SELECT su.*, r.title, t.full_name AS tech_name FROM status_updates su JOIN repair_requests r ON r.id = su.request_id JOIN technicians t ON t.id = su.technician_id WHERE su.status = 'Pending' ORDER BY su.id LIMIT 6")->fetchAll();
$upcoming = q("SELECT a.*, u.full_name FROM appointments a JOIN users u ON u.id = a.user_id WHERE a.appt_date >= CURDATE() AND a.status IN " . ACTIVE_APPT . " ORDER BY a.appt_date, a.time_slot LIMIT 5")->fetchAll();
$activity = q('SELECT h.*, r.title, u.full_name AS by_name FROM repair_status_history h JOIN repair_requests r ON r.id = h.request_id LEFT JOIN users u ON u.id = h.changed_by ORDER BY h.id DESC LIMIT 6')->fetchAll();
$pageTitle = 'Admin dashboard'; $active = 'dashboard';
include __DIR__ . '/../includes/header.php'; ?>
<div class="quick"><a class="btn btn-primary" href="<?= url('admin/requests.php?status=Submitted') ?>">Review new requests</a><a class="btn btn-light" href="<?= url('admin/appointments.php?status=Pending') ?>">Pending appointments</a><a class="btn btn-light" href="<?= url('admin/categories.php') ?>">Manage categories</a><a class="btn btn-light" href="<?= url('admin/users.php') ?>">Manage users</a></div>
<div class="stats">
  <?= stat_card('Total requests', $s['total'], 'Requests logged', 'file', 'admin/requests.php') ?>
  <?= stat_card('Active requests', $activeN, 'Needs attention', 'clock', 'admin/requests.php?sort=priority') ?>
  <?= stat_card('Resolved requests', $s['done'], 'Completed successfully', 'check', 'admin/requests.php?status=Completed') ?>
  <?= stat_card('Registered users', $users, 'Students with accounts', 'users', 'admin/users.php') ?>
</div>
<div class="card duo">
  <?= glass_panel('Active requests', $activeN, ['Pending review' => $s['pending'], 'Approved / scheduled' => $s['approved'], 'In progress' => $s['inprog']], 'maroon', 'admin/requests.php') ?>
  <?= glass_panel('Upcoming appointments', array_sum($appt), $appt, 'gold', 'admin/appointments.php') ?>
</div>
<?php if ($awaiting): ?><div class="card" style="border-color:var(--brand)"><div class="card-head"><h3>Repairman updates awaiting confirmation</h3></div>
  <?php foreach ($awaiting as $a): ?><a class="mini-note" href="<?= url('admin/request_view.php?id=' . $a['request_id']) ?>"><strong><?= e(req_code($a['request_id'])) ?> · <?= e($a['title']) ?> <?= badge($a['proposed_status']) ?></strong><span><?= e($a['tech_name']) ?> · <?= e(fdt($a['submitted_at'])) ?></span></a><?php endforeach; ?></div><?php endif; ?>
<div class="chart-grid">
  <?= weekly_chart('Weekly requests', 'requests logged this week', $week) ?>
  <?= donut_card('Request status distribution', ['Active requests' => [$activeN, '#8c1d20'], 'Resolved requests' => [(int)$s['done'], '#d4a72c'], 'Rejected' => [(int)$s['rejected'], '#dcbcb6']]) ?>
</div>
<div class="card"><div class="tbl-head"><h3>Recent requests</h3>
  <form class="search search-sm" method="get" action="<?= url('admin/requests.php') ?>" role="search"><input type="search" name="q" placeholder="Search…" aria-label="Search requests"><button aria-label="Search"><?= icon('search') ?></button></form></div>
  <div class="table-wrap"><table><thead><tr><th>#</th><th>Request</th><th>Issue</th><th>Logged</th><th>Technician</th><th>Category</th><th>Location</th><th>Status</th><th>Action</th></tr></thead><tbody>
  <?php foreach ($recent as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><span class="chip"><?= e(req_code($r['id'])) ?></span></td><td><strong><?= e($r['title']) ?></strong></td><td><?= e(fdate($r['created_at'])) ?></td><td><?= e($r['tech'] ?: '—') ?></td><td><?= e($r['category']) ?></td><td><?= e($r['location']) ?></td><td><?= badge($r['status']) ?></td>
    <td><a class="btn btn-light btn-sm" href="<?= url('admin/request_view.php?id=' . $r['id']) ?>">View</a></td></tr><?php endforeach;
  if (!$recent) echo empty_row(9, 'No requests yet.'); ?></tbody></table></div>
  <div class="tbl-foot"><span>Showing <?= $recent ? 1 : 0 ?> to <?= count($recent) ?> of <?= (int)$s['total'] ?> entries</span><a href="<?= url('admin/requests.php') ?>">View all requests</a></div></div>
<div class="grid-2">
  <div class="card"><div class="card-head"><h3>Requests by category</h3></div><?= bar_chart($byCat) ?></div>
  <div class="stack"><div class="card"><div class="card-head"><h3>Recent activity</h3></div>
    <?php foreach ($activity as $a): ?><a class="mini-note" href="<?= url('admin/request_view.php?id=' . $a['request_id']) ?>"><strong><?= e(req_code($a['request_id'])) ?> · <?= e($a['title']) ?> <?= badge($a['status']) ?></strong><span><?= e($a['by_name'] ?: 'System') ?> · <?= e(fdt($a['created_at'])) ?></span></a><?php endforeach;
    if (!$activity) echo '<p class="empty">No activity yet.</p>'; ?></div>
  <div class="card"><div class="card-head"><h3>Next appointments</h3></div>
    <?php foreach ($upcoming as $a): ?><div class="mini-note"><strong><?= e(fdate($a['appt_date'])) ?> · <?= e(slot_label($a['time_slot'])) ?> <?= badge($a['status']) ?></strong><span><?= e($a['full_name']) ?></span></div><?php endforeach;
    if (!$upcoming) echo '<p class="empty">No upcoming appointments.</p>'; ?></div></div>
</div>
<?php include __DIR__ . '/../includes/footer.php';
