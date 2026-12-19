<?php
declare(strict_types=1);

function config(): array {
    static $c = null, $merged = false, $busy = false;
    if ($c === null) $c = require __DIR__ . '/../config/config.php';
    if (!$merged && !$busy) {          // saved Setup values override config.php (guard avoids recursion via db())
        $busy = true;
        try { $c = apply_settings($c, load_settings()); } catch (Throwable $e) { /* settings table not created yet */ }
        $merged = true; $busy = false;
    }
    return $c;
}
date_default_timezone_set(config()['app']['timezone']);
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = config()['db'];
        $pdo = new PDO("mysql:host={$c['host']};dbname={$c['name']};charset={$c['charset']}", $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,   // real prepared statements
        ]);
    }
    return $pdo;
}

function e(?string $v): string { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function url(string $p = ''): string { return rtrim(config()['app']['base_url'], '/') . '/' . ltrim($p, '/'); }
function redirect(string $p): never { header('Location: ' . url($p)); exit; }
function flash(?string $msg = null, string $type = 'success'): ?array {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function csrf_field(): string {
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Invalid CSRF token.'); }
}
function age_of(string $birthdate): int { return (new DateTime($birthdate))->diff(new DateTime('today'))->y; }
function full_name(array $r, bool $lastFirst = false): string {
    $mid = trim((string)($r['middle_name'] ?? ''));
    $suf = trim((string)($r['suffix'] ?? ''));
    return $lastFirst
        ? trim("{$r['last_name']}" . ($suf ? " $suf" : '') . ", {$r['first_name']}" . ($mid ? " $mid" : ''))
        : trim("{$r['first_name']} " . ($mid ? "$mid " : '') . $r['last_name'] . ($suf ? " $suf" : ''));
}

/* ---------- Auth / RBAC ---------- */
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): array {
    if (!current_user()) redirect('login.php');
    return current_user();
}
function require_role(string ...$roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) { http_response_code(403); exit('Access denied for your role.'); }
    return $u;
}
function is_captain(): bool { return (current_user()['role'] ?? '') === 'captain'; }
function needs_approval(string $type, bool $blotter): bool {
    if ((config()['app']['approval_mode'] ?? 'all') === 'all') return true;
    return $blotter || $type === 'business_clearance';
}
function can_approve(): bool { return in_array(current_user()['role'] ?? '', ['captain', 'secretary'], true); }

/* ---------- Audit trail ---------- */
function audit(string $action, string $entity, ?int $entityId, string $details = ''): void {
    $u = current_user();
    db()->prepare('INSERT INTO audit_logs (user_id,user_name,action,entity,entity_id,details,ip_address) VALUES (?,?,?,?,?,?,?)')
        ->execute([$u['id'] ?? null, $u['full_name'] ?? null, $action, $entity, $entityId, mb_substr($details, 0, 500), $_SERVER['REMOTE_ADDR'] ?? null]);
}

/* ---------- Eligibility engine ---------- */
/** Returns [sqlFragment, params] to be AND-ed into a query on `residents r`. Fragment text is from a fixed map (no user input). */
function eligibility_condition(array $program): array {
    $age = 'TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE())';
    $map = [
        'senior' => "$age >= :minage", 'pwd' => 'r.is_pwd = 1', 'solo_parent' => 'r.is_solo_parent = 1',
        'fourps' => 'r.is_4ps = 1', 'indigent' => 'r.is_indigent = 1', 'all' => '1=1',
    ];
    $sql = $map[$program['criteria']] ?? '1=0';
    $params = $program['criteria'] === 'senior' ? [':minage' => (int)($program['min_age'] ?: 60)] : [];
    return [$sql, $params];
}
function has_unresolved_blotter(int $residentId): int {
    $s = db()->prepare("SELECT COUNT(*) FROM blotter_records WHERE respondent_resident_id = ? AND status IN ('open','mediation','escalated')");
    $s->execute([$residentId]);
    return (int)$s->fetchColumn();
}

/* ---------- Certificate workflow, fees, finance ---------- */
function is_treasurer(): bool { return (current_user()['role'] ?? '') === 'treasurer'; }
function can_view_finance(): bool { return in_array(current_user()['role'] ?? '', ['captain', 'secretary', 'treasurer'], true); }
function peso(float $n): string { return '₱' . number_format($n, 2); }
function fee_for_legacy(string $type): float {
    $defaults = ['barangay_clearance' => 50.0, 'residency' => 50.0, 'indigency' => 0.0, 'business_clearance' => 300.0];
    return (float)(config()['barangay']['fees'][$type] ?? $defaults[$type] ?? 0.0);
}
function cert_type_label_legacy(string $t): string {
    return ['barangay_clearance' => 'Barangay Clearance', 'residency' => 'Certificate of Residency',
            'indigency' => 'Certificate of Indigency', 'business_clearance' => 'Business Clearance'][$t] ?? $t;
}
/** @return array{0:string,1:string} label and Bootstrap badge classes */
function cert_status(string $s): array {
    return ['pending_approval' => ['Waiting for Captain', 'warning text-dark'], 'pending_payment' => ['Waiting for payment', 'info text-dark'],
            'paid' => ['Paid - ready to release', 'success'], 'released' => ['Printed', 'secondary'], 'rejected' => ['Rejected', 'danger']][$s] ?? [$s, 'secondary'];
}

/* ---------- Notification bell (computed from pending work, no extra table) ---------- */
function notifications(): array {
    $none = ['count' => 0, 'title' => '', 'url' => '', 'items' => []];
    $u = current_user();
    if (!$u) return $none;
    $cfg = [
        'captain'   => ['pending_approval', 'Waiting for your approval', 'certificates/approvals.php'],
        'treasurer' => ['pending_payment',  'Waiting for your approval (payment)',       'payments/pending.php'],
        'secretary' => ['paid',             'Paid, ready to release',    'certificates/requests.php'],
        'clerk'     => ['paid',             'Your certificates ready to release', 'certificates/requests.php'],
    ];
    if (!isset($cfg[$u['role']])) return $none;
    [$status, $title, $page] = $cfg[$u['role']];
    $own = $u['role'] === 'clerk' ? ' AND c.requested_by = ?' : '';
    $params = $u['role'] === 'clerk' ? [$status, $u['id']] : [$status];
    $pdo = db();
    $n = $pdo->prepare("SELECT COUNT(*) FROM certificate_requests c WHERE c.status = ?$own"); $n->execute($params);
    $s = $pdo->prepare("SELECT c.control_no, c.cert_type, c.amount_due, r.first_name, r.middle_name, r.last_name, r.suffix
                        FROM certificate_requests c JOIN residents r ON r.id = c.resident_id
                        WHERE c.status = ?$own ORDER BY c.created_at DESC LIMIT 5");
    $s->execute($params);
    $items = [];
    foreach ($s->fetchAll() as $r) {
        $extra = $status === 'pending_payment' ? ' - ' . peso((float)$r['amount_due']) : '';
        $items[] = ['text' => $r['control_no'] . ': ' . full_name($r, true) . ' (' . cert_type_label($r['cert_type']) . ')' . $extra, 'url' => url($page)];
    }
    return ['count' => (int)$n->fetchColumn(), 'title' => $title, 'url' => url($page), 'items' => $items];
}

/* ---------- Visual progress tracker for a certificate request ---------- */
function cert_stepper(array $c, bool $small = false): string {
    $st = $c['status'] ?? 'pending_approval';
    $map = [
        'pending_approval' => ['done', 'current', 'queued', 'queued'],
        'pending_payment'  => ['done', 'done', 'current', 'queued'],
        'paid'             => ['done', 'done', 'done', 'current'],
        'released'         => ['done', 'done', 'done', 'done'],
        'rejected'         => ['done', 'rejected', 'queued', 'queued'],
    ];
    $s = $map[$st] ?? $map['pending_approval'];
    if ((float)($c['amount_due'] ?? 0) <= 0) $s[2] = 'skipped';      // free certificate: no payment step
    $stateText = ['done' => 'Done', 'current' => 'In progress', 'queued' => 'In queue', 'rejected' => 'Rejected', 'skipped' => 'No fee'];
    $mark = ['done' => '✓', 'rejected' => '✕', 'skipped' => '–'];
    $decider = $c['decider'] ?? null; $or = $c['or_number'] ?? null; $issued = $c['issued_at'] ?? null;
    $detail = [
        isset($c['created_at']) ? date('M j, g:i A', strtotime($c['created_at'])) : '',
        $s[1] === 'current' ? 'Waiting for the Captain' : ($s[1] === 'done' ? ($decider ? 'by ' . $decider : 'Approved') : ($s[1] === 'rejected' ? 'Not approved' : '')),
        $s[2] === 'current' ? 'Waiting for payment approval' : ($s[2] === 'done' ? ($or ? 'Paid, O.R. ' . $or : 'Paid') : ($s[2] === 'skipped' ? 'No fee for this certificate' : '')),
        $s[3] === 'current' ? 'Ready to print' : ($s[3] === 'done' ? ($issued ? date('M j, Y', strtotime($issued)) : 'Released') : ''),
    ];
    $names = ['Requested', 'Captain approval', 'Treasurer approval', 'Release'];
    if ($small) $names = ['Request', 'Captain', 'Treasurer', 'Release'];
    $html = '<ol class="steps' . ($small ? ' steps-sm' : '') . '" aria-label="Certificate progress">';
    foreach ($s as $i => $state) {
        $label = $names[$i] . ': ' . $stateText[$state] . ($detail[$i] !== '' ? ' (' . $detail[$i] . ')' : '');
        $html .= '<li class="step ' . $state . '" title="' . e($label) . '"><span class="dot">' . ($mark[$state] ?? ($state === 'queued' ? (string)($i + 1) : '')) . '</span>'
              . '<span class="nm">' . e($names[$i]) . '</span><span class="state">' . e($stateText[$state]) . '</span>'
              . ($detail[$i] !== '' ? '<span class="detail">' . e($detail[$i]) . '</span>' : '') . '</li>';
    }
    return $html . '</ol>';
}

/* ---------- Resident photos ---------- */
function resident_photo_dir(): string { return __DIR__ . '/../public/uploads/residents'; }
function delete_resident_photo(?string $rel): void {
    if (!$rel || strpos($rel, 'uploads/residents/') !== 0 || strpos($rel, '..') !== false) return;
    $f = __DIR__ . '/../public/' . $rel;
    if (is_file($f)) @unlink($f);
}
/** Validates, crops to a 3:4 portrait, re-encodes as JPEG and returns the relative path. Throws RuntimeException with a readable message. */
function save_resident_photo(array $f, int $id, ?string $old = null): string {
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException(in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'The photo is larger than the server allows.' : 'The upload did not complete.');
    if (($f['size'] ?? 0) > 5 * 1024 * 1024) throw new RuntimeException('The photo is larger than 5 MB.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Invalid upload.');
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Use a JPG, PNG or WebP image.');
    $dir = resident_photo_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('The uploads folder could not be created.');
    $base = sprintf('r%d_%s', $id, bin2hex(random_bytes(4)));
    if (function_exists('imagecreatetruecolor')) {
        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($f['tmp_name']),
            IMAGETYPE_PNG  => @imagecreatefrompng($f['tmp_name']),
            default        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false,
        };
        if (!$src) throw new RuntimeException('The image could not be read.');
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {      // fix sideways phone photos
            $ex = @exif_read_data($f['tmp_name']);
            $rot = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
            if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) $src = $r; }
        }
        $w = imagesx($src); $h = imagesy($src); $cw = $w; $ch = $h;
        if ($w / $h > 0.75) $cw = (int)round($h * 0.75); else $ch = (int)round($w / 0.75);
        $sx = (int)floor(($w - $cw) / 2); $sy = (int)floor(($h - $ch) * 0.25);
        $dst = imagecreatetruecolor(450, 600);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, 450, 600, $cw, $ch);
        $rel = 'uploads/residents/' . $base . '.jpg';
        if (!imagejpeg($dst, $dir . '/' . $base . '.jpg', 88)) throw new RuntimeException('The photo could not be saved.');
    } else {
        $rel = 'uploads/residents/' . $base . '.' . $types[$info[2]];
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $base . '.' . $types[$info[2]])) throw new RuntimeException('The photo could not be saved.');
    }
    delete_resident_photo($old);
    return $rel;
}
/** Photo (or initials when there is none). $portrait = 3:4 ID-style, otherwise a circle. */
function avatar(array $r, int $size = 40, bool $portrait = false): string {
    $h = $portrait ? (int)round($size * 4 / 3) : $size;
    $radius = $portrait ? '8px' : '50%';
    if (!empty($r['photo'])) {
        return '<img src="' . e(url($r['photo'])) . '" alt="" loading="lazy" width="' . $size . '" height="' . $h . '" style="width:' . $size . 'px;height:' . $h . 'px;object-fit:cover;border-radius:' . $radius . ';background:#E6ECF0;flex:none">';
    }
    $ini = strtoupper(mb_substr((string)($r['first_name'] ?? '?'), 0, 1) . mb_substr((string)($r['last_name'] ?? ''), 0, 1));
    return '<span style="display:inline-flex;align-items:center;justify-content:center;width:' . $size . 'px;height:' . $h . 'px;border-radius:' . $radius . ';background:#DCE8F0;color:#0F3D5E;font-weight:700;font-size:' . (int)round($size * 0.38) . 'px;flex:none" aria-hidden="true">' . e($ini) . '</span>';
}

/* ---------- Setup (settings stored in the database) ---------- */
function load_settings(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    try { foreach (db()->query('SELECT skey, svalue FROM settings') as $r) $cache[$r['skey']] = $r['svalue']; }
    catch (Throwable $e) { /* table missing: use config.php defaults */ }
    return $cache;
}
function apply_settings(array $c, array $s): array {
    $map = ['brgy_name' => 'name', 'brgy_municipality' => 'municipality', 'brgy_province' => 'province', 'brgy_address' => 'address',
            'brgy_captain' => 'captain', 'brgy_secretary' => 'secretary', 'brgy_logo' => 'logo'];
    foreach ($map as $k => $f) if (isset($s[$k]) && trim((string)$s[$k]) !== '') $c['barangay'][$f] = $s[$k];
    foreach (['barangay_clearance', 'residency', 'indigency', 'business_clearance'] as $t)
        if (isset($s["fee_$t"]) && is_numeric($s["fee_$t"])) $c['barangay']['fees'][$t] = (float)$s["fee_$t"];
    if (isset($s['approval_mode']) && in_array($s['approval_mode'], ['all', 'sensitive'], true)) $c['app']['approval_mode'] = $s['approval_mode'];
    return $c;
}
function save_setting(string $key, ?string $value, ?int $userId = null): void {
    db()->prepare('INSERT INTO settings (skey, svalue, updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue), updated_by = VALUES(updated_by)')
        ->execute([$key, $value, $userId]);
}
function custom_logo_rel(): ?string {
    $rel = config()['barangay']['logo'] ?? '';
    return ($rel && strpos($rel, 'uploads/branding/') === 0 && strpos($rel, '..') === false && is_file(__DIR__ . '/../public/' . $rel)) ? $rel : null;
}
function logo_url(): string { $r = custom_logo_rel(); return url($r ?? 'assets/img/logo.png'); }
function favicon_url(): string { $r = custom_logo_rel(); return url($r ?? 'assets/img/favicon.png'); }
function delete_branding_file(?string $rel): void {
    if (!$rel || strpos($rel, 'uploads/branding/') !== 0 || strpos($rel, '..') !== false) return;
    $f = __DIR__ . '/../public/' . $rel; if (is_file($f)) @unlink($f);
}
/** Validates and stores the barangay logo (max 400px, transparency kept). Returns the relative path. */
function save_logo(array $f, ?string $old = null): string {
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('The logo upload did not complete.');
    if (($f['size'] ?? 0) > 3 * 1024 * 1024) throw new RuntimeException('The logo is larger than 3 MB.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Invalid upload.');
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Use a JPG, PNG or WebP image.');
    $dir = __DIR__ . '/../public/uploads/branding';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('The uploads folder could not be created.');
    $base = 'logo_' . bin2hex(random_bytes(4));
    if (function_exists('imagecreatetruecolor')) {
        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($f['tmp_name']),
            IMAGETYPE_PNG  => @imagecreatefrompng($f['tmp_name']),
            default        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false,
        };
        if (!$src) throw new RuntimeException('The image could not be read.');
        $w = imagesx($src); $h = imagesy($src); $scale = min(1.0, 400 / max($w, $h));
        $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false); imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $rel = 'uploads/branding/' . $base . '.png';
        if (!imagepng($dst, $dir . '/' . $base . '.png', 6)) throw new RuntimeException('The logo could not be saved.');
    } else {
        $rel = 'uploads/branding/' . $base . '.' . $types[$info[2]];
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $base . '.' . $types[$info[2]])) throw new RuntimeException('The logo could not be saved.');
    }
    delete_branding_file($old);
    return $rel;
}

/* ---------- Certificate / fee items (built-in + custom, managed in Setup > Fees & rules) ---------- */
function certificate_types(bool $activeOnly = false): array {
    static $all = null;
    if ($all === null) {
        $all = [];
        try { foreach (db()->query('SELECT code, name, fee, is_builtin, is_active, sort_order FROM certificate_types ORDER BY sort_order, name') as $r) $all[$r['code']] = $r; }
        catch (Throwable $e) { /* table not created yet */ }
        if (!$all) {
            $n = 0;
            foreach (['barangay_clearance', 'residency', 'indigency', 'business_clearance'] as $code)
                $all[$code] = ['code' => $code, 'name' => cert_type_label_legacy($code), 'fee' => fee_for_legacy($code), 'is_builtin' => 1, 'is_active' => 1, 'sort_order' => (++$n) * 10];
        }
    }
    return $activeOnly ? array_filter($all, fn($t) => (int)$t['is_active'] === 1) : $all;
}
function fee_for(string $type): float { $t = certificate_types()[$type] ?? null; return $t ? (float)$t['fee'] : fee_for_legacy($type); }
function cert_type_label(string $t): string { return certificate_types()[$t]['name'] ?? cert_type_label_legacy($t); }

/* ---------- Demographics and barangay cases ---------- */
function ethnicity_options(): array { return ['Ilocano', 'Tagalog', 'Ifugao', 'Gaddang', 'Ibanag', 'Isinai', 'Kalanguya', 'Bugkalot (Ilongot)', 'Kankanaey', 'Ibaloi', 'Isneg', 'Ivatan', 'Bisaya / Visayan', 'Cebuano', 'Kapampangan', 'Bicolano', 'Waray', 'Maranao', 'Tausug']; }
function religion_options(): array { return ['Roman Catholic', 'Iglesia ni Cristo', 'Born Again / Evangelical', 'Aglipayan', 'United Church of Christ (UCCP)', 'Seventh-day Adventist', "Jehovah's Witnesses", 'Baptist', 'Islam', 'Other', 'None']; }
function income_options(): array { return ['Employment (private)', 'Employment (government)', 'Self-employed / business', 'Farming', 'Fishing', 'Livestock / poultry', 'Daily wage / labor', 'Remittance (OFW / relatives)', 'Pension', 'No income', 'Other']; }
function profession_options(): array { return ['Teacher', 'Nurse', 'Midwife', 'Engineer', 'Architect', 'Accountant', 'Lawyer', 'Physician', 'Dentist', 'Pharmacist', 'Social Worker', 'Criminologist', 'Agriculturist', 'Police Officer', 'Soldier']; }
function case_natures(): array { return ['Noise complaint', 'Property / boundary dispute', 'Unpaid debt', 'Physical altercation', 'Verbal abuse / slander', 'Threats', 'Theft', 'Trespassing', 'Damage to property', 'Animal / livestock damage', 'Domestic concern (VAWC)', 'Illegal drugs concern', 'Public disturbance', 'Other']; }
/** status => [label, badge classes] */
function case_statuses(): array {
    return ['open' => ['Open', 'danger'], 'mediation' => ['Under mediation', 'warning text-dark'], 'escalated' => ['Escalated', 'dark'],
            'settled' => ['Settled', 'success'], 'dismissed' => ['Dismissed', 'secondary']];
}
function case_is_pending(string $s): bool { return in_array($s, ['open', 'mediation', 'escalated'], true); }
function pct($n, $total): string { return $total > 0 ? number_format($n / $total * 100, 1) . '%' : '0.0%'; }
