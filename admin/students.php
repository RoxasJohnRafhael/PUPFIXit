<?php
/** Official list of enrolled PUP student numbers. When it has entries, only listed numbers can register. */
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('admin');
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'delete') {
        q('DELETE FROM enrolled_students WHERE student_id = ?', [$_POST['student_id'] ?? '']);
        flash('success', 'Removed from the list. Existing accounts are not affected.');
        redirect('admin/students.php');
    }
    if (($_POST['action'] ?? '') === 'import') {
        $text = trim($_POST['lines'] ?? '');
        $f = $_FILES['file'] ?? null;
        if ($f && $f['error'] === UPLOAD_ERR_OK) {
            if ($f['size'] > 1048576) $errors[] = 'The file is larger than 1 MB.';
            else $text .= "\n" . file_get_contents($f['tmp_name']);
        }
        $lines = preg_split('/\R/', $text);
        if (count($lines) > 5000) $errors[] = 'Import up to 5000 lines at a time.';
        if (!$errors && trim($text) === '') $errors[] = 'Paste student numbers or choose a file.';
        if (!$errors) {
            $added = $updated = $dupes = $bad = 0;
            foreach ($lines as $line) {
                $line = trim($line); if ($line === '') continue;
                $parts = preg_split('/[,;\t]/', $line, 2);
                $sid = normalize_student_id(trim($parts[0], " \t\"'\xEF\xBB\xBF"));
                $name = trim($parts[1] ?? '', " \t\"'");
                if (!valid_student_id($sid)) { $bad++; continue; }
                $st = q('INSERT INTO enrolled_students (student_id, full_name, added_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE full_name = COALESCE(VALUES(full_name), full_name)', [$sid, $name !== '' ? mb_substr($name, 0, 100) : null, date('Y-m-d H:i:s')]);
                $n = $st->rowCount(); if ($n === 1) $added++; elseif ($n === 2) $updated++; else $dupes++;
            }
            flash($added ? 'success' : 'error', "Added $added new, updated $updated name(s), unchanged $dupes, skipped as invalid $bad.");
            redirect('admin/students.php');
        }
    }
}
$qs = trim($_GET['q'] ?? '');
$w = '1=1'; $p = [];
if ($qs !== '') { $w = '(e.student_id LIKE ? OR e.full_name LIKE ?)'; $p = ["%$qs%", "%$qs%"]; }
$listed = (int)q('SELECT COUNT(*) FROM enrolled_students')->fetchColumn();
$registered = (int)q('SELECT COUNT(*) FROM enrolled_students e JOIN users us ON us.student_id = e.student_id')->fetchColumn();
$total = (int)q("SELECT COUNT(*) FROM enrolled_students e WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, 15);
$rows = q("SELECT e.*, us.full_name AS account FROM enrolled_students e LEFT JOIN users us ON us.student_id = e.student_id WHERE $w ORDER BY e.student_id LIMIT $per OFFSET $off", $p)->fetchAll();
$pageTitle = 'Student IDs'; $active = 'students';
include __DIR__ . '/../includes/header.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="alert alert-info"><?= $listed
    ? 'Only the <strong>' . $listed . '</strong> student numbers below can create an account. Anything else is rejected.'
    : '<strong>Registration is closed.</strong> Import the official list of student numbers so students can register.' ?></div>
<div class="grid-2 asym">
  <div class="stack">
    <form class="filters card" method="get"><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search student number or name"><button class="btn btn-primary">Search</button><a class="btn btn-light" href="?">Clear</a></form>
    <div class="card"><div class="card-head"><h3><?= $listed ?> listed · <?= $registered ?> registered</h3></div><div class="table-wrap"><table>
      <thead><tr><th>Student number</th><th>Name on list</th><th>Account</th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['student_id']) ?></strong></td><td><?= e($r['full_name'] ?: '—') ?></td><td><?= $r['account'] ? badge('Active') . ' ' . e($r['account']) : '<span class="muted">Not registered</span>' ?></td>
        <td><form method="post" data-confirm="Remove this student number from the list?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="student_id" value="<?= e($r['student_id']) ?>"><button class="btn btn-danger btn-sm">Remove</button></form></td></tr>
      <?php endforeach; if (!$rows) echo empty_row(4, $listed ? 'No matches.' : 'Nothing imported yet.'); ?></tbody></table></div></div>
    <?= pager($page, $pages) ?>
  </div>
  <form method="post" enctype="multipart/form-data" class="card" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="import">
    <div class="card-head"><h3>Import student numbers</h3></div>
    <p class="muted">One per line: the student number, a comma, then the name as on the class list (SURNAME, Given names). Registration also checks that the typed name matches. A CSV or text file works too.</p>
    <label for="lines">Paste list</label><textarea id="lines" name="lines" rows="6" placeholder="2024-00000-CL-0, DELA CRUZ, JUAN ANDRES&#10;2024-00001-CL-0, SANTOS, MARIA"></textarea>
    <label for="file">Or upload a .csv / .txt file (up to 1 MB)</label><input type="file" id="file" name="file" accept=".csv,.txt,text/csv,text/plain">
    <button class="btn btn-primary btn-block">Import</button>
  </form>
</div>
<?php include __DIR__ . '/../includes/footer.php';
