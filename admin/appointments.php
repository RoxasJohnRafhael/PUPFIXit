<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    $a = q('SELECT * FROM appointments WHERE id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
    $remarks = trim($_POST['remarks'] ?? '');
    $when = $a ? fdate($a['appt_date']) . ' at ' . slot_label($a['time_slot']) : '';
    if (!$a || !in_array($a['status'], ['Pending', 'Approved', 'Rescheduled'], true)) {
        flash('error', 'That appointment can no longer be changed.');
    } elseif ($act === 'approve') {
        q("UPDATE appointments SET status = 'Approved', admin_remarks = ? WHERE id = ?", [$remarks ?: $a['admin_remarks'], $a['id']]);
        notify((int)$a['user_id'], 'Appointment scheduled', "Your appointment on $when was approved.", 'user/appointments.php');
        flash('success', 'Appointment approved.');
    } elseif ($act === 'reject') {
        if ($remarks === '') flash('error', 'Add a reason so the user knows why it was rejected.');
        else {
            q("UPDATE appointments SET status = 'Rejected', admin_remarks = ? WHERE id = ?", [mb_substr($remarks, 0, 500), $a['id']]);
            notify((int)$a['user_id'], 'Appointment rejected', "Your appointment on $when was rejected. Reason: $remarks", 'user/appointments.php');
            flash('success', 'Appointment rejected.');
        }
    } elseif ($act === 'reschedule') {
        $d = $_POST['appt_date'] ?? ''; $s = $_POST['time_slot'] ?? '';
        if (!valid_appt_date($d, 0) || !in_array($s, SLOTS, true)) flash('error', 'Choose a weekday within 60 days and a time slot.');
        else {
            db()->beginTransaction();
            $clash = (int)q('SELECT COUNT(*) FROM appointments WHERE appt_date = ? AND time_slot = ? AND status IN ' . ACTIVE_APPT . ' AND id <> ? FOR UPDATE', [$d, $s, $a['id']])->fetchColumn();
            if ($clash) { db()->rollBack(); flash('error', 'That slot is already booked. Pick another time.'); }
            else {
                q("UPDATE appointments SET appt_date = ?, time_slot = ?, status = 'Rescheduled', admin_remarks = ? WHERE id = ?", [$d, $s, mb_substr($remarks, 0, 500) ?: null, $a['id']]);
                db()->commit();
                notify((int)$a['user_id'], 'Appointment rescheduled', 'Your appointment moved from ' . $when . ' to ' . fdate($d) . ' at ' . slot_label($s) . '.' . ($remarks ? " Note: $remarks" : ''), 'user/appointments.php');
                flash('success', 'Appointment rescheduled.');
            }
        }
    }
    redirect('admin/appointments.php');
}
$qs = trim($_GET['q'] ?? ''); $status = $_GET['status'] ?? ''; $date = $_GET['date'] ?? ''; $sort = $_GET['sort'] ?? 'soonest';
$where = ['1=1']; $p = [];
if ($qs !== '') { $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR a.details LIKE ?)'; array_push($p, "%$qs%", "%$qs%", "%$qs%"); }
if (in_array($status, ['Pending', 'Approved', 'Rescheduled', 'Rejected', 'Cancelled'], true)) { $where[] = 'a.status = ?'; $p[] = $status; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $where[] = 'a.appt_date = ?'; $p[] = $date; }
$order = $sort === 'latest' ? 'a.appt_date DESC, a.time_slot DESC' : 'a.appt_date ASC, a.time_slot ASC';
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM appointments a JOIN users u ON u.id = a.user_id WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total);
$rows = q("SELECT a.*, u.full_name, r.title AS req_title FROM appointments a JOIN users u ON u.id = a.user_id LEFT JOIN repair_requests r ON r.id = a.request_id WHERE $w ORDER BY $order LIMIT $per OFFSET $off", $p)->fetchAll();
$pageTitle = 'Appointments'; $active = 'appointments';
include __DIR__ . '/../includes/header.php'; ?>
<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search user or details">
  <select name="status"><option value="">All statuses</option><?php foreach (['Pending', 'Approved', 'Rescheduled', 'Rejected', 'Cancelled'] as $x): ?><option <?= $status === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select>
  <input type="date" name="date" value="<?= e($date) ?>" aria-label="Date">
  <select name="sort"><option value="soonest">Soonest first</option><option value="latest" <?= $sort === 'latest' ? 'selected' : '' ?>>Latest first</option></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>
<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>When</th><th>User</th><th>Details</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($rows as $a): $open = in_array($a['status'], ['Pending', 'Approved', 'Rescheduled'], true); ?>
    <tr><td><strong><?= e(fdate($a['appt_date'])) ?></strong><br><small class="muted"><?= e(slot_label($a['time_slot'])) ?></small></td><td><?= e($a['full_name']) ?></td>
    <td><?= e($a['details']) ?><?= $a['req_title'] ? '<br><small class="muted">Request: ' . e($a['req_title']) . '</small>' : '' ?><?= $a['admin_remarks'] ? '<br><small class="muted">Admin: ' . e($a['admin_remarks']) . '</small>' : '' ?></td>
    <td><?= badge($a['status']) ?></td>
    <td class="row-actions"><?php if ($open): ?>
      <?php if ($a['status'] === 'Pending'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-primary btn-sm">Approve</button></form><?php endif; ?>
      <button type="button" class="btn btn-light btn-sm" data-open="dlg-resched" data-id="<?= $a['id'] ?>" data-who="<?= e($a['full_name']) ?>">Reschedule</button>
      <button type="button" class="btn btn-danger btn-sm" data-open="dlg-reject" data-id="<?= $a['id'] ?>" data-who="<?= e($a['full_name']) ?>">Reject</button>
    <?php else: ?><span class="muted">—</span><?php endif; ?></td></tr>
  <?php endforeach; if (!$rows) echo empty_row(5, 'No appointments match these filters.'); ?>
</tbody></table></div></div>
<?= pager($page, $pages) ?>

<dialog id="dlg-resched"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reschedule"><input type="hidden" name="id">
  <h3>Reschedule appointment</h3><p class="muted">For <span data-text="who"></span></p>
  <label for="r_date">New date</label><input type="date" id="r_date" name="appt_date" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" data-slots-for="r_slot" required>
  <label for="r_slot">Time slot</label><select id="r_slot" name="time_slot" required><option value="">Choose a date first</option></select>
  <label for="r_note">Note to the user (optional)</label><textarea id="r_note" name="remarks" rows="2" maxlength="500"></textarea>
  <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Reschedule</button></div></form></dialog>
<dialog id="dlg-reject"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id">
  <h3>Reject appointment</h3><p class="muted">For <span data-text="who"></span></p>
  <label for="j_note">Reason (required)</label><textarea id="j_note" name="remarks" rows="3" maxlength="500" required></textarea>
  <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-danger">Reject appointment</button></div></form></dialog>
<?php include __DIR__ . '/../includes/footer.php';
