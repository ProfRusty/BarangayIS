<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('benefits/drives.php');
csrf_check();
$driveId = (int)$_POST['drive_id']; $resId = (int)$_POST['resident_id']; $back = 'benefits/eligibility.php?drive_id=' . $driveId;
$pdo = db();
$d = $pdo->prepare('SELECT d.*, p.criteria, p.min_age FROM distribution_drives d JOIN benefit_programs p ON p.id=d.program_id WHERE d.id=?');
$d->execute([$driveId]); $drive = $d->fetch();
if (!$drive || $drive['status'] !== 'open') { flash('Drive is closed or not found.', 'danger'); redirect($back); }

// Re-verify eligibility server-side (never trust the button)
[$cond, $params] = eligibility_condition($drive);
$chk = $pdo->prepare("SELECT r.household_id FROM residents r WHERE r.id = :rid AND r.is_active = 1 AND ($cond)");
$chk->execute($params + [':rid' => $resId]);
$row = $chk->fetch();
if (!$row) { flash('Resident is not eligible for this program.', 'danger'); redirect($back); }

if ($drive['claim_basis'] === 'household' && $row['household_id']) {
    $dup = $pdo->prepare('SELECT COUNT(*) FROM benefit_claims WHERE drive_id=? AND household_id=?');
    $dup->execute([$driveId, $row['household_id']]);
    if ($dup->fetchColumn() > 0) { flash('This household has already claimed.', 'warning'); redirect($back); }
}
try {
    $pdo->prepare('INSERT INTO benefit_claims (drive_id,resident_id,household_id,released_by) VALUES (?,?,?,?)')
        ->execute([$driveId, $resId, $row['household_id'], $user['id']]);
    audit('claim', 'benefit_claims', (int)$pdo->lastInsertId(), "drive=$driveId resident=$resId");
    flash('Claim recorded.');
} catch (PDOException $e) {
    flash($e->getCode() === '23000' ? 'Already claimed — duplicate blocked.' : 'Error recording claim.', 'warning');
}
redirect($back);
