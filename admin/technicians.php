<?php
/** Repairmen: profiles (used for assigning jobs) and their sign-in accounts. */
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('admin');

/** Creates the sign-in account for a technician profile. Returns an error message or null. */
function make_login(int $techId, string $name, string $email, string $pass): ?string {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) return 'Enter a valid login email.';
    if (!strong_password($pass)) return 'The temporary password must be at least 8 characters with a letter and a number.';
    if (q('SELECT id FROM users WHERE email = ?', [$email])->fetch()) return 'That email is already used by another account.';
    db()->beginTransaction();
    q("INSERT INTO users (full_name, email, password_hash, role) VALUES (?,?,?, 'technician')", [$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
    q('UPDATE technicians SET user_id = ? WHERE id = ?', [(int)db()->lastInsertId(), $techId]);
    db()->commit();
    return null;
}
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['full_name'] ?? ''); $spec = trim($_POST['specialty'] ?? ''); $phone = trim($_POST['phone'] ?? '');
    $lemail = trim($_POST['login_email'] ?? ''); $lpass = $_POST['login_password'] ?? '';
    if ($act === 'add' || $act === 'edit') {
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors[] = 'Enter the technician\'s full name.';
        if (mb_strlen($spec) > 100) $errors[] = 'Specialty can be up to 100 characters.';
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) $errors[] = 'Enter a valid phone number.';
        if (!$errors) {
            if ($act === 'add') {
                q('INSERT INTO technicians (full_name, specialty, phone) VALUES (?,?,?)', [$name, $spec, $phone ?: null]);
                $newId = (int)db()->lastInsertId();
                if ($lemail !== '' || $lpass !== '') {
                    if ($err = make_login($newId, $name, $lemail, $lpass)) { flash('error', 'Technician added, but the login was not created: ' . $err . ' Use "Create login" on the list.'); redirect('admin/technicians.php'); }
                }
                flash('success', 'Technician added.');
            } else {
                q('UPDATE technicians SET full_name = ?, specialty = ?, phone = ? WHERE id = ?', [$name, $spec, $phone ?: null, $id]);
                q('UPDATE users us JOIN technicians t ON t.user_id = us.id SET us.full_name = t.full_name WHERE t.id = ?', [$id]);
                flash('success', 'Technician updated.');
            }
            redirect('admin/technicians.php');
        }
    } elseif ($act === 'toggle') {
        q('UPDATE technicians SET is_active = 1 - is_active WHERE id = ?', [$id]);
        q('UPDATE users us JOIN technicians t ON t.user_id = us.id SET us.is_active = t.is_active WHERE t.id = ?', [$id]); // a deactivated technician cannot sign in
        flash('success', 'Technician status updated.');
        redirect('admin/technicians.php');
    } elseif ($act === 'login') {
        $t = q('SELECT full_name, user_id FROM technicians WHERE id = ?', [$id])->fetch();
        if (!$t || $t['user_id']) $errors[] = 'That technician already has a login.';
        elseif ($err = make_login($id, $t['full_name'], $lemail, $lpass)) $errors[] = $err;
        else { flash('success', 'Login created. Give the repairman the email and temporary password and ask them to change it in Settings.'); redirect('admin/technicians.php'); }
    } elseif ($act === 'reset') {
        if (!strong_password($lpass)) $errors[] = 'The new password must be at least 8 characters with a letter and a number.';
        else {
            q('UPDATE users us JOIN technicians t ON t.user_id = us.id SET us.password_hash = ? WHERE t.id = ?', [password_hash($lpass, PASSWORD_DEFAULT), $id]);
            flash('success', 'Password reset. Share the new temporary password with the repairman.');
            redirect('admin/technicians.php');
        }
    }
}
$rows = q("SELECT t.*, us.email AS login_email, (SELECT COUNT(*) FROM repair_requests r WHERE r.technician_id = t.id AND r.status NOT IN ('Completed','Rejected')) AS open_jobs FROM technicians t LEFT JOIN users us ON us.id = t.user_id ORDER BY t.is_active DESC, t.full_name")->fetchAll();
$pageTitle = 'Technicians'; $active = 'technicians';
include __DIR__ . '/../includes/header.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="grid-2 asym">
  <div class="card"><div class="table-wrap"><table><thead><tr><th>Technician</th><th>Login</th><th>Open jobs</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($rows as $t): ?><tr><td><strong><?= e($t['full_name']) ?></strong><br><small class="muted"><?= e(trim($t['specialty'] . ' ' . ($t['phone'] ? '· ' . $t['phone'] : ''))) ?></small></td>
    <td><?= $t['login_email'] ? e($t['login_email']) : '<span class="muted">No login</span>' ?></td><td><?= (int)$t['open_jobs'] ?></td><td><?= $t['is_active'] ? badge('Active') : badge('Deactivated') ?></td>
    <td class="row-actions"><button type="button" class="btn btn-light btn-sm" data-open="dlg-tech" data-id="<?= $t['id'] ?>" data-full_name="<?= e($t['full_name']) ?>" data-specialty="<?= e($t['specialty']) ?>" data-phone="<?= e($t['phone']) ?>">Edit</button>
      <?php if ($t['user_id']): ?><button type="button" class="btn btn-light btn-sm" data-open="dlg-reset" data-id="<?= $t['id'] ?>" data-who="<?= e($t['full_name']) ?>">Reset password</button>
      <?php else: ?><button type="button" class="btn btn-primary btn-sm" data-open="dlg-login" data-id="<?= $t['id'] ?>" data-who="<?= e($t['full_name']) ?>">Create login</button><?php endif; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-light btn-sm"><?= $t['is_active'] ? 'Deactivate' : 'Activate' ?></button></form></td></tr>
    <?php endforeach; if (!$rows) echo empty_row(5, 'No technicians yet. Add one to assign repairs.'); ?></tbody></table></div></div>
  <form method="post" class="card" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="add"><div class="card-head"><h3>Add a technician</h3></div>
    <label for="t_name">Full name</label><input id="t_name" name="full_name" maxlength="100" required>
    <label for="t_spec">Specialty</label><input id="t_spec" name="specialty" maxlength="100" placeholder="e.g. Electrician">
    <label for="t_phone">Phone (optional)</label><input id="t_phone" name="phone" maxlength="20">
    <h4>Sign-in account (optional)</h4><p class="muted">Lets the repairman sign in and report job status. You can also create it later.</p>
    <label for="t_email">Login email</label><input type="email" id="t_email" name="login_email" maxlength="150" autocomplete="off">
    <label for="t_pass">Temporary password</label><input type="text" id="t_pass" name="login_password" autocomplete="off" placeholder="8+ characters, letter and number">
    <button class="btn btn-primary btn-block">Add technician</button></form>
</div>
<dialog id="dlg-tech"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id"><h3>Edit technician</h3>
  <label for="x_name">Full name</label><input id="x_name" name="full_name" maxlength="100" required>
  <label for="x_spec">Specialty</label><input id="x_spec" name="specialty" maxlength="100">
  <label for="x_phone">Phone</label><input id="x_phone" name="phone" maxlength="20">
  <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Save changes</button></div></form></dialog>
<dialog id="dlg-login"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="login"><input type="hidden" name="id"><h3>Create login</h3><p class="muted">For <span data-text="who"></span></p>
  <label for="l_email">Login email</label><input type="email" id="l_email" name="login_email" maxlength="150" autocomplete="off" required>
  <label for="l_pass">Temporary password</label><input type="text" id="l_pass" name="login_password" autocomplete="off" placeholder="8+ characters, letter and number" required>
  <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Create login</button></div></form></dialog>
<dialog id="dlg-reset"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id"><h3>Reset password</h3><p class="muted">For <span data-text="who"></span></p>
  <label for="r_pass">New temporary password</label><input type="text" id="r_pass" name="login_password" autocomplete="off" placeholder="8+ characters, letter and number" required>
  <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Reset password</button></div></form></dialog>
<?php include __DIR__ . '/../includes/footer.php';
