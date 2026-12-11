<?php
/** PUPFix core: session, database, security helpers and shared view helpers. */
require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}
date_default_timezone_set('Asia/Manila');

const STATUSES   = ['Submitted', 'Under Review', 'Approved', 'Scheduled', 'In Progress', 'Completed', 'Rejected'];
const PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];
const SLOTS      = ['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
const ACTIVE_APPT = "('Pending','Approved','Rescheduled')";

/* ---------- Database (PDO, prepared statements only) ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            exit('Database connection failed. Start MySQL in XAMPP, import database/pupfix.sql and check config/config.php.');
        }
    }
    return $pdo;
}
function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ---------- Output, routing, flash messages ---------- */
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function url(string $path = ''): string { return BASE_URL . '/' . ltrim($path, '/'); }
function redirect(string $path) { header('Location: ' . url($path)); exit; }
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
function fdate($d): string { return $d ? date('M j, Y', strtotime($d)) : '—'; }
function fdt($d): string { return $d ? date('M j, Y g:i A', strtotime($d)) : '—'; }
function slot_label(string $s): string { return date('g:i A', strtotime($s)); }
function req_code(int $id): string { return 'PF-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT); }
function badge(string $s): string {
    return '<span class="badge b-' . strtolower(trim(preg_replace('/[^a-z]+/i', '-', $s), '-')) . '">' . e($s) . '</span>';
}

/* ---------- CSRF ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_verify(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh the page and try again.');
    }
}

/* ---------- Authentication and role-based access ---------- */
function current_user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = q('SELECT id, full_name, email, student_id, phone, avatar, bio, name_changed_at, role, is_active, created_at FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null;
            if ($u && !$u['is_active']) { $u = null; unset($_SESSION['uid']); }
        }
    }
    return $u;
}
function home_for(array $u): string { return ['admin' => 'admin/dashboard.php', 'technician' => 'technician/dashboard.php'][$u['role']] ?? 'user/dashboard.php'; }
function require_login(?string $role = null): array {
    $u = current_user();
    if ($u && time() - ($_SESSION['last'] ?? time()) > 1800) { // 30 minutes idle
        $_SESSION = []; session_destroy(); session_start(); $u = null;
        flash('error', 'You were signed out after 30 minutes of inactivity.');
    }
    if (!$u) { if (empty($_SESSION['flash'])) flash('error', 'Please sign in to continue.'); redirect('login.php'); }
    $_SESSION['last'] = time();
    if ($role !== null && $u['role'] !== $role) {
        flash('error', 'You do not have access to that page.');
        redirect(home_for($u));
    }
    return $u;
}

/* ---------- Notifications and status history ---------- */
function notify(int $uid, string $title, string $msg, string $link = ''): void {
    q('INSERT INTO notifications (user_id, title, message, link) VALUES (?,?,?,?)', [$uid, $title, $msg, $link]);
}
function notify_admins(string $title, string $msg, string $link = ''): void {
    foreach (q("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll() as $a) notify((int)$a['id'], $title, $msg, $link);
}
function add_history(int $rid, string $status, string $remarks, ?int $by): void {
    q('INSERT INTO repair_status_history (request_id, status, remarks, changed_by) VALUES (?,?,?,?)', [$rid, $status, $remarks, $by]);
}

/* ---------- Pagination ---------- */
function paginate(int $total, int $per = 10): array {
    $pages = max(1, (int)ceil($total / $per));
    $page  = min(max(1, (int)($_GET['page'] ?? 1)), $pages);
    return [$page, $pages, ($page - 1) * $per, $per];
}
function pager(int $page, int $pages): string {
    if ($pages <= 1) return '';
    $h = '<nav class="pager" aria-label="Pages">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($i !== 1 && $i !== $pages && abs($i - $page) > 2) { if (abs($i - $page) === 3) $h .= '<span>…</span>'; continue; }
        $qs = $_GET; $qs['page'] = $i;
        $h .= '<a class="' . ($i === $page ? 'on' : '') . '" href="?' . e(http_build_query($qs)) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}

/* ---------- Appointment slot rules ---------- */
function taken_slots(string $date, int $excludeId = 0): array {
    return array_column(q('SELECT time_slot FROM appointments WHERE appt_date = ? AND status IN ' . ACTIVE_APPT . ' AND id <> ?', [$date, $excludeId])->fetchAll(), 'time_slot');
}
/** Weekday within the next 60 days, at least $minDays from today. */
function valid_appt_date(string $d, int $minDays = 1): bool {
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    if (!$dt || $dt->format('Y-m-d') !== $d) return false;
    $today = new DateTime('today');
    $diff = (int)$today->diff($dt)->format('%r%a');
    return $diff >= $minDays && $diff <= 60 && (int)$dt->format('N') < 6;
}

/* ---------- Image uploads ---------- */
function validate_images(): array {
    $f = $_FILES['images'] ?? null;
    if (!$f || empty($f['name'][0])) return [];
    $errors = []; $n = count($f['name']);
    if ($n > MAX_IMAGES) return ['You can upload up to ' . MAX_IMAGES . ' images.'];
    $fi = new finfo(FILEINFO_MIME_TYPE);
    for ($i = 0; $i < $n; $i++) {
        $name = $f['name'][$i];
        if ($f['error'][$i] === UPLOAD_ERR_INI_SIZE || $f['error'][$i] === UPLOAD_ERR_FORM_SIZE) { $errors[] = "$name is larger than the server allows (upload_max_filesize is " . ini_get('upload_max_filesize') . '). See the README to raise it.'; continue; }
        if ($f['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = "$name could not be uploaded."; continue; }
        if ($f['size'][$i] > MAX_UPLOAD_BYTES) { $errors[] = "$name is larger than " . (int)(MAX_UPLOAD_BYTES / 1048576) . ' MB.'; continue; }
        if (!in_array($fi->file($f['tmp_name'][$i]), ['image/jpeg', 'image/png', 'image/webp'], true) || !@getimagesize($f['tmp_name'][$i])) {
            $errors[] = "$name must be a JPG, PNG or WebP image.";
        }
    }
    return $errors;
}
function store_images(int $rid): void {
    $f = $_FILES['images'] ?? null;
    if (!$f || empty($f['name'][0])) return;
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $fi = new finfo(FILEINFO_MIME_TYPE);
    foreach ($f['tmp_name'] as $i => $tmp) {
        if ($f['error'][$i] !== UPLOAD_ERR_OK) continue;
        $name = bin2hex(random_bytes(16)) . '.' . $ext[$fi->file($tmp)];
        if (move_uploaded_file($tmp, UPLOAD_DIR . $name)) q('INSERT INTO request_images (request_id, filename) VALUES (?,?)', [$rid, $name]);
    }
}

/* ---------- Reusable view pieces ---------- */
function bar_chart(array $data): string {
    $max = max(1, max($data ?: [0]));
    $h = '<div class="bars">';
    foreach ($data as $label => $n) {
        $h .= '<div class="bar-row"><span class="bar-label">' . e($label) . '</span><span class="bar-track"><span class="bar-fill" style="width:' . round($n / $max * 100) . '%"></span></span><span class="bar-n">' . (int)$n . '</span></div>';
    }
    return $h . '</div>';
}
function stepper(string $status): string {
    if ($status === 'Rejected') return '<div class="stepper"><div class="step done">Submitted</div><div class="step bad">Rejected</div></div>';
    $flow = ['Submitted', 'Under Review', 'Approved', 'Scheduled', 'In Progress', 'Completed'];
    $idx = array_search($status, $flow, true);
    $h = '<div class="stepper">';
    foreach ($flow as $i => $s) {
        $cls = ($status === 'Completed' || $i < $idx) ? 'done' : ($i === $idx ? 'now' : '');
        $h .= '<div class="step ' . $cls . '">' . e($s) . '</div>';
    }
    return $h . '</div>';
}
function render_timeline(array $rows): string {
    if (!$rows) return '<p class="muted">No updates yet.</p>';
    $h = '<ol class="timeline">';
    foreach (array_reverse($rows) as $i => $r) {
        $h .= '<li class="' . ($i === 0 ? 'current' : '') . '"><div class="tl-head">' . badge($r['status']) . '<time>' . e(fdt($r['created_at'])) . '</time></div>';
        if (trim((string)$r['remarks']) !== '') $h .= '<p>' . nl2br(e($r['remarks'])) . '</p>';
        if (!empty($r['by_name'])) $h .= '<small class="muted">Updated by ' . e($r['by_name']) . '</small>';
        $h .= '</li>';
    }
    return $h . '</ol>';
}
function history_for(int $rid): array {
    return q('SELECT h.*, u.full_name AS by_name FROM repair_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.request_id = ? ORDER BY h.id', [$rid])->fetchAll();
}
function empty_row(int $cols, string $msg): string { return '<tr><td colspan="' . $cols . '" class="empty">' . e($msg) . '</td></tr>'; }

/* ---------- Accounts: settings, avatars, password reset email ---------- */
defined('MAIL_DRIVER') || define('MAIL_DRIVER', 'dev');
defined('APP_URL') || define('APP_URL', 'http://localhost' . BASE_URL);
defined('SMTP_HOST') || define('SMTP_HOST', 'smtp.gmail.com');
defined('SMTP_PORT') || define('SMTP_PORT', 587);
defined('SMTP_USER') || define('SMTP_USER', '');
defined('SMTP_PASS') || define('SMTP_PASS', '');
defined('MAIL_FROM') || define('MAIL_FROM', 'no-reply@pupfix.local');
defined('MAIL_FROM_NAME') || define('MAIL_FROM_NAME', 'PUPFix');
const MAX_AVATAR_BYTES = 5 * 1024 * 1024;
const NAME_COOLDOWN_DAYS = 90;

function strong_password(string $p): bool { return strlen($p) >= 8 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p); }
/** Checks the signed-in user's current password, with a one-minute lock after 5 wrong tries. */
function password_ok(int $uid, string $pw): bool {
    if (($_SESSION['pw_lock'] ?? 0) > time()) return false;
    $hash = q('SELECT password_hash FROM users WHERE id = ?', [$uid])->fetchColumn();
    if ($hash && password_verify($pw, $hash)) { unset($_SESSION['pw_fails']); return true; }
    $_SESSION['pw_fails'] = ($_SESSION['pw_fails'] ?? 0) + 1;
    if ($_SESSION['pw_fails'] >= 5) { $_SESSION['pw_lock'] = time() + 60; $_SESSION['pw_fails'] = 0; }
    return false;
}
function avatar_html(array $u, string $cls = ''): string {
    if (!empty($u['avatar'])) return '<img class="avatar ' . $cls . '" src="' . url('avatar.php?id=' . (int)$u['id'] . '&v=' . substr($u['avatar'], 0, 8)) . '" alt="">';
    return '<span class="avatar avatar-ph ' . $cls . '">' . e(mb_strtoupper(mb_substr($u['full_name'], 0, 1))) . '</span>';
}
function delete_avatar_file(?string $name): void {
    if ($name) @unlink(UPLOAD_DIR . 'avatars/' . basename($name));
}
function send_mail(string $to, string $subject, string $body): bool {
    return MAIL_DRIVER === 'smtp' ? smtp_send($to, $subject, $body) : false;
}
/** Minimal SMTP client (STARTTLS on 587, SSL on 465, AUTH LOGIN). */
function smtp_send(string $to, string $subject, string $body): bool {
    $port = (int)SMTP_PORT;
    $fp = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . $port, $errno, $errstr, 15);
    if (!$fp) return false;
    stream_set_timeout($fp, 15);
    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 515)) !== false) { $out .= $line; if (strlen($line) < 4 || $line[3] === ' ') break; }
        return $out;
    };
    $send = function (string $cmd, string $expect) use ($fp, $read): bool {
        if ($cmd !== '') fwrite($fp, $cmd . "\r\n");
        return strncmp($read(), $expect, 3) === 0;
    };
    $ok = $send('', '220') && $send('EHLO localhost', '250');
    if ($ok && $port !== 465) $ok = $send('STARTTLS', '220') && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) && $send('EHLO localhost', '250');
    $ok = $ok && $send('AUTH LOGIN', '334') && $send(base64_encode(SMTP_USER), '334') && $send(base64_encode(SMTP_PASS), '235')
        && $send('MAIL FROM:<' . MAIL_FROM . '>', '250') && $send('RCPT TO:<' . $to . '>', '250') && $send('DATA', '354');
    if ($ok) {
        $head = 'Date: ' . date('r') . "\r\nFrom: " . MAIL_FROM_NAME . ' <' . MAIL_FROM . ">\r\nTo: <$to>\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n";
        $body = str_replace("\n", "\r\n", preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $body)));
        fwrite($fp, $head . $body . "\r\n.\r\n");
        $ok = strncmp($read(), '250', 3) === 0;
    }
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}

/* ---------- Repair locations (edit config/locations.php) ---------- */
function locations(): array { return require __DIR__ . '/../config/locations.php'; }
function flat_locations(): array {
    $all = [];
    foreach (locations() as $group) { foreach ((array)$group as $room) $all[] = (string)$room; }
    return $all;
}

/* ---------- PUP student number (format: 2024-00000-CL-0) ---------- */
function normalize_student_id(string $s): string { return strtoupper(preg_replace('/\s+/', '', str_replace(["\u{2013}", "\u{2014}", "\u{2212}"], '-', $s))); }
function valid_student_id(string $s): bool {
    return preg_match('/^\d{4}-\d{5}-[A-Z]{2}-\d$/', $s) === 1 && (int)substr($s, 0, 4) >= 1970 && (int)substr($s, 0, 4) <= (int)date('Y');
}
/** Error message, or null when this student number may be used. It must be on the official list and not used by another account. */
function student_id_error(string $sid, int $exceptUserId = 0, ?string $fullName = null): ?string {
    if (!valid_student_id($sid)) return 'Enter your PUP student number exactly as printed on your ID (example: 2024-00000-CL-0).';
    if ((int)q('SELECT COUNT(*) FROM enrolled_students')->fetchColumn() === 0) return 'Registration is closed until the administrator loads the official student list.';
    $row = q('SELECT full_name FROM enrolled_students WHERE student_id = ?', [$sid])->fetch();
    if (!$row) return 'This student number is not on the official class list, so the account cannot be created. Check the number or contact the administrator.';
    if ($fullName !== null && trim((string)$row['full_name']) !== '' && !name_matches($fullName, (string)$row['full_name'])) return 'The name does not match the class list for this student number. Enter your name as it appears on your school ID.';
    if (q('SELECT id FROM users WHERE student_id = ? AND id <> ?', [$sid, $exceptUserId])->fetch()) return 'An account already uses this student number.';
    return null;
}

/* ---------- Matching a typed name against the class list ("SURNAME, Given names") ---------- */
function name_key(string $s): string {
    $s = strtr(mb_strtolower($s, 'UTF-8'), ['ñ' => 'n', 'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u']);
    return trim(preg_replace('/[^a-z]+/', ' ', $s));
}
/** Accent, case, punctuation and middle-initial tolerant. Needs the surname, at least one given name, and no word that is not on the list. */
function name_matches(string $typed, string $listed): bool {
    $parts = explode(',', $listed, 2);
    $surname = name_key($parts[0]); $given = name_key($parts[1] ?? '');
    $known = [str_replace(' ', '', $surname) => true];
    foreach (explode(' ', $surname . ' ' . $given) as $t) if ($t !== '') $known[$t] = true;
    $typedKey = name_key($typed);
    $words = array_filter(explode(' ', $typedKey), fn($t) => strlen($t) >= 2 && !in_array($t, ['jr', 'sr', 'ii', 'iii', 'iv'], true));
    if (!$words) return false;
    foreach ($words as $w) if (!isset($known[$w])) return false;                                   // every typed word must be on the list
    if ($surname !== '' && strpos(str_replace(' ', '', $typedKey), str_replace(' ', '', $surname)) === false) return false; // surname present
    $givenWords = array_filter(explode(' ', $given), fn($t) => strlen($t) >= 2);
    foreach ($givenWords as $g) if (in_array($g, $words, true)) return true;                         // at least one given name
    return !$givenWords;
}

/* ---------- Repairman (technician) accounts: they report, the admin confirms ---------- */
function technician_id_for(array $u): ?int {
    static $cache = [];
    if (!isset($cache[$u['id']])) { $v = q('SELECT id FROM technicians WHERE user_id = ?', [$u['id']])->fetchColumn(); $cache[$u['id']] = $v ? (int)$v : 0; }
    return $cache[$u['id']] ?: null;
}
function notify_status(int $userId, int $rid, string $status, ?string $sched = null): void {
    $code = req_code($rid);
    $m = [
        'Submitted' => ['Request updated', "$code was moved back to Submitted."], 'Under Review' => ['Request under review', "$code is now being reviewed."],
        'Approved' => ['Request approved', "$code was approved."], 'Scheduled' => ['Repair scheduled', "$code is scheduled" . ($sched ? ' for ' . fdate($sched) : '') . '.'],
        'In Progress' => ['Repair in progress', "Work on $code has started."], 'Completed' => ['Repair completed', "$code has been completed."],
        'Rejected' => ['Request rejected', "$code was rejected. Open it to see the remarks."],
    ];
    notify($userId, $m[$status][0], $m[$status][1], 'user/track.php?id=' . $rid);
}
/** Admin confirms (applies the repairman's status to the request) or returns it. Returns an error message or null. */
function review_status_update(int $updateId, bool $confirm, string $remarks, array $admin): ?string {
    $su = q("SELECT su.*, t.user_id AS tech_user, t.full_name AS tech_name, r.user_id AS req_user, r.status AS cur, r.scheduled_date FROM status_updates su JOIN technicians t ON t.id = su.technician_id JOIN repair_requests r ON r.id = su.request_id WHERE su.id = ? AND su.status = 'Pending'", [$updateId])->fetch();
    if (!$su) return 'That update was already reviewed.';
    $rid = (int)$su['request_id']; $code = req_code($rid); $now = date('Y-m-d H:i:s'); $remarks = mb_substr(trim($remarks), 0, 500);
    if (!$confirm) {
        if ($remarks === '') return 'Add a reason so the repairman knows what to fix or add.';
        q("UPDATE status_updates SET status = 'Rejected', admin_remarks = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?", [$remarks, $admin['id'], $now, $updateId]);
        if ($su['tech_user']) notify((int)$su['tech_user'], 'Update returned', "$code: $remarks", 'technician/job.php?id=' . $rid);
        return null;
    }
    db()->beginTransaction();
    q("UPDATE status_updates SET status = 'Confirmed', admin_remarks = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?", [$remarks ?: null, $admin['id'], $now, $updateId]);
    $note = trim((string)$su['note']);
    if ($note !== '') q('UPDATE repair_requests SET admin_remarks = ? WHERE id = ?', [$note, $rid]);
    if ($su['cur'] !== $su['proposed_status']) q('UPDATE repair_requests SET status = ? WHERE id = ?', [$su['proposed_status'], $rid]);
    add_history($rid, $su['proposed_status'], trim('Reported by ' . $su['tech_name'] . ' and confirmed by admin. ' . $note), (int)$admin['id']);
    if ($su['cur'] !== $su['proposed_status']) notify_status((int)$su['req_user'], $rid, $su['proposed_status'], $su['scheduled_date']);
    db()->commit();
    if ($su['tech_user']) notify((int)$su['tech_user'], 'Update confirmed', "$code was confirmed as {$su['proposed_status']}.", 'technician/job.php?id=' . $rid);
    return null;
}

/* ---------- Icons and chart data ---------- */
function icon(string $name): string {
    static $p = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>',
        'tool' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'award' => '<circle cx="12" cy="8" r="7"/><path d="M8.21 13.89L7 23l5-3 5 3-1.21-9.12"/>',
        'folder' => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'briefcase' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'sliders' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>',
        'arrow' => '<path d="M7 17L17 7M7 7h10v10"/>',
        'menu' => '<path d="M3 12h18M3 6h18M3 18h18"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'check' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/>',
        'pin' => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
    ];
    return '<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}
/** Counts per day for the last 7 days. $sql must select DATE(x) d, COUNT(*) c with "x >= ?" first; $params follow the start date. */
function last7(string $sql, array $params = []): array {
    $rows = array_column(q($sql, array_merge([date('Y-m-d', strtotime('-6 days'))], $params))->fetchAll(), 'c', 'd');
    $out = [];
    for ($i = 6; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i days")); $out[date('D', strtotime($d))] = (int)($rows[$d] ?? 0); }
    return $out;
}
