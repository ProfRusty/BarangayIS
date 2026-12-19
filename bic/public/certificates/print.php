<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_login();
$s = db()->prepare('SELECT c.*, r.first_name, r.middle_name, r.last_name, r.suffix, r.birthdate, r.civil_status, r.purok, r.resident_code, r.resident_since, r.photo, h.household_no, p.or_number AS pay_or, p.amount AS pay_amount, p.payment_date AS pay_date
                    FROM certificate_requests c JOIN residents r ON r.id=c.resident_id LEFT JOIN households h ON h.id=r.household_id LEFT JOIN payments p ON p.certificate_request_id=c.id WHERE c.id=?');
$s->execute([(int)($_GET['id'] ?? 0)]); $c = $s->fetch();
if (!$c) { http_response_code(404); exit('Not found.'); }
if (!in_array($c['status'], ['paid', 'released'], true)) { flash('This certificate cannot be released yet. It still needs Captain approval and payment at the Treasurer.', 'danger'); redirect('index.php'); }

// First print marks as released; later prints are logged as reprints
if ($c['status'] === 'paid') {
    db()->prepare("UPDATE certificate_requests SET status='released', issued_at=NOW() WHERE id=? AND status='paid'")->execute([$c['id']]);
    audit('issue', 'certificate_requests', (int)$c['id'], $c['cert_type'] . ' ' . $c['control_no']);
} else { audit('reprint', 'certificate_requests', (int)$c['id'], $c['control_no']); }

$b = config()['barangay']; $name = strtoupper(full_name($c)); $age = age_of($c['birthdate']);
$today = date('jS') . ' day of ' . date('F Y');
$purpose = $c['purpose'] ?: 'whatever legal purpose it may serve';
$titles = ['barangay_clearance' => 'BARANGAY CLEARANCE', 'residency' => 'CERTIFICATE OF RESIDENCY', 'indigency' => 'CERTIFICATE OF INDIGENCY', 'business_clearance' => 'BARANGAY BUSINESS CLEARANCE'];
?>
<!doctype html><html><head><meta charset="utf-8"><title><?= e($c['control_no']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= url('assets/css/print.css') ?>" rel="stylesheet"></head><body>
<div class="no-print text-center p-3 bg-light border-bottom">
  <button class="btn btn-primary" onclick="window.print()">🖨 Print</button>
  <a class="btn btn-outline-secondary" href="new.php">New certificate</a>
</div>
<div class="cert">
  <div class="hdr" style="position:relative"><img src="<?= logo_url() ?>" alt="" style="position:absolute;left:0;top:0;width:88px;height:88px;object-fit:contain">Republic of the Philippines<br>Province of <?= e($b['province']) ?><br>Municipality of <?= e($b['municipality']) ?><br><strong><?= e(strtoupper($b['name'])) ?></strong><br><?php if (!empty($b['address'])): ?><small><?= e($b['address']) ?></small><br><?php endif; ?>
    <small>OFFICE OF THE PUNONG BARANGAY</small></div>
  <h1 class="text-center"><?= e($titles[$c['cert_type']] ?? strtoupper(cert_type_label($c['cert_type']))) ?></h1>
  <div class="body">
    <p><strong>TO WHOM IT MAY CONCERN:</strong></p>
<?php if ($c['cert_type'] === 'residency'): ?>
    <p>This is to certify that <strong><?= e($name) ?></strong>, <?= $age ?> years old, <?= e(strtolower($c['civil_status'])) ?>, is a bona fide resident of
       Purok <?= e($c['purok']) ?>, <?= e($b['name']) ?>, <?= e($b['municipality']) ?>, <?= e($b['province']) ?><?= $c['resident_since'] ? ', since ' . (int)$c['resident_since'] : '' ?>.</p>
    <p>This certification is issued upon the request of the above-named person for <strong><?= e($purpose) ?></strong>.</p>
<?php elseif ($c['cert_type'] === 'indigency'): ?>
    <p>This is to certify that <strong><?= e($name) ?></strong>, <?= $age ?> years old, a resident of Purok <?= e($c['purok']) ?>, <?= e($b['name']) ?>, is known to this office as belonging to an
       <strong>indigent family</strong> in this barangay.</p>
    <p>This certification is issued upon request for <strong><?= e($purpose) ?></strong>.</p>
<?php elseif ($c['cert_type'] === 'barangay_clearance'): ?>
    <?php if (!empty($c['photo'])): ?><img src="<?= e(url($c['photo'])) ?>" alt="" style="float:right;width:1.3in;height:1.73in;object-fit:cover;border:1px solid #000;margin:0 0 8px 16px"><?php endif; ?>
    <p>This is to certify that <strong><?= e($name) ?></strong>, <?= $age ?> years old, <?= e(strtolower($c['civil_status'])) ?>, of Purok <?= e($c['purok']) ?>, <?= e($b['name']) ?>,
       is a resident of this barangay and has <strong>no derogatory record</strong> on file in this office as of this date.</p>
    <p>This clearance is issued for <strong><?= e($purpose) ?></strong>.</p>
<?php elseif ($c['cert_type'] === 'business_clearance'): ?>
    <p>This is to certify that <strong><?= e($c['business_name'] ?? '') ?></strong>, located at <?= e($c['business_address'] ?? '') ?>, owned/operated by
       <strong><?= e($name) ?></strong>, is hereby granted clearance to operate within the jurisdiction of <?= e($b['name']) ?>, subject to existing barangay and municipal ordinances.</p>
    <p>This clearance is issued for <strong><?= e($purpose) ?></strong>.</p>
<?php else: ?>
    <p>This is to certify that <strong><?= e($name) ?></strong>, <?= $age ?> years old, <?= e(strtolower($c['civil_status'])) ?>, of Purok <?= e($c['purok']) ?>, <?= e($b['name']) ?>,
       is a resident of this barangay and is known to this office.</p>
    <p>This certification is issued upon request for <strong><?= e($purpose) ?></strong>.</p>
<?php endif; ?>
    <p>Issued this <?= e($today) ?> at <?= e($b['name']) ?>, <?= e($b['municipality']) ?>, <?= e($b['province']) ?>.</p>
  </div>
  <div class="sig"><div class="name"><?= e($b['captain']) ?></div><br>Punong Barangay</div>
  <div class="meta">
    Control No.: <?= e($c['control_no']) ?> &nbsp;|&nbsp; Resident ID: <?= e($c['resident_code']) ?><br>
    <?php if ($c['pay_or']): ?>O.R. No.: <?= e($c['pay_or']) ?> &nbsp;|&nbsp; Amount Paid: <?= e(peso((float)$c['pay_amount'])) ?> &nbsp;|&nbsp; Date: <?= e(date('M j, Y', strtotime($c['pay_date']))) ?><?php else: ?>No fee charged<?php endif; ?><br>
    Processed by: <?= e($user['full_name']) ?>
    <br><em>Not valid without the official dry seal.</em>
  </div>
</div>
</body></html>
