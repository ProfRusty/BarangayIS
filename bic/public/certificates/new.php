<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_login();
if ($user['role'] === 'treasurer') { http_response_code(403); exit('The Treasurer records payments and does not encode certificate requests.'); }
$types = array_map(fn($t) => $t['name'], certificate_types(true));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rid = (int)($_POST['resident_id'] ?? 0); $type = $_POST['cert_type'] ?? '';
    $s = db()->prepare('SELECT * FROM residents WHERE id=? AND is_active=1'); $s->execute([$rid]); $res = $s->fetch();
    if (!$res || !isset($types[$type])) { flash('Select a registered resident and a certificate type.', 'danger'); redirect('certificates/new.php'); }

    $blotter = in_array($type, ['barangay_clearance', 'business_clearance'], true) && has_unresolved_blotter($rid) > 0;
    $override = trim($_POST['override_note'] ?? '');
    if ($blotter && is_captain() && $override === '') { flash('Resident has an unresolved blotter case. Enter an override note to proceed.', 'warning'); redirect('certificates/new.php'); }

    // Workflow: Captain approval -> Treasurer payment -> release. The Captain's own requests skip the approval step.
    $fee = fee_for($type);
    $needsApproval = needs_approval($type, $blotter) && !is_captain();
    $status = $needsApproval ? 'pending_approval' : ($fee > 0 ? 'pending_payment' : 'paid');
    $approvedBy = (!$needsApproval && needs_approval($type, $blotter) && is_captain()) ? $user['id'] : null;

    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO certificate_requests (resident_id,cert_type,purpose,business_name,business_address,amount_due,status,blotter_flag,override_note,requested_by,approved_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$rid, $type, trim($_POST['purpose'] ?? '') ?: null, trim($_POST['business_name'] ?? '') ?: null, trim($_POST['business_address'] ?? '') ?: null,
                   $fee, $status, $blotter ? 1 : 0, $override ?: null, $user['id'], $approvedBy]);
    $cid = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE certificate_requests SET control_no=? WHERE id=?')->execute([sprintf('CERT-%s-%05d', date('Y'), $cid), $cid]);
    $pdo->commit();
    audit('request', 'certificate_requests', $cid, "$type resident=$rid status=$status blotter=" . (int)$blotter);
    flash(match ($status) {
        'pending_approval' => 'Request saved. It now waits for the Captain\'s approval.',
        'pending_payment'  => 'Request saved. Send the resident to the Treasurer to pay ' . peso($fee) . '.',
        default            => 'No fee for this certificate. It is ready to release.',
    }, 'success');
    redirect('certificates/requests.php');
}
$fees = []; foreach (array_keys($types) as $t) $fees[$t] = fee_for($t);
$title = 'New Certificate'; require __DIR__ . '/../../includes/header.php';
?>
<h3 class="mb-3">Request a Certificate</h3>
<form method="post" class="card card-body shadow-sm"><?= csrf_field() ?>
<div class="row g-3">
  <div class="col-md-8"><label class="form-label">Find resident (name or Resident ID)</label>
    <input type="text" id="resident_q" class="form-control" autocomplete="off" data-resident-search data-target="#resident_id" data-url="<?= url('residents/api_search.php') ?>" placeholder="Start typing…">
    <input type="hidden" name="resident_id" id="resident_id"></div>
  <div class="col-md-4"><label class="form-label">Certificate type</label>
    <select name="cert_type" id="cert_type" class="form-select"><?php foreach ($types as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select>
    <div class="form-text" id="feeHint"></div></div>
  <div class="col-12" id="blotterWarn" style="display:none">
    <div class="alert alert-danger mb-0"><strong>⚠ Unresolved blotter case on record.</strong>
      <?= is_captain() ? 'Enter an override note to proceed.' : 'The Captain will review this case when approving.' ?>
      <?php if (is_captain()): ?><input name="override_note" class="form-control mt-2" placeholder="Reason for override"><?php endif; ?></div></div>
  <div class="col-md-6"><label class="form-label">Purpose</label><input name="purpose" class="form-control" placeholder="e.g. Employment, Scholarship"></div>
  <div class="col-md-6 biz" style="display:none"><label class="form-label">Business name</label><input name="business_name" class="form-control"></div>
  <div class="col-md-6 biz" style="display:none"><label class="form-label">Business address</label><input name="business_address" class="form-control"></div>
</div>
<p class="text-muted small mt-3 mb-0">Process: Captain approval, then payment at the Treasurer, then release. Free certificates skip the payment step.</p>
<div class="mt-3"><button class="btn btn-primary">Submit request</button></div>
</form>
<script>
const FEES = <?= json_encode($fees) ?>;
const sel = document.getElementById('cert_type'), hint = document.getElementById('feeHint');
function sync() {
  const f = FEES[sel.value];
  hint.textContent = f > 0 ? 'Fee: ₱' + f.toLocaleString(undefined, {minimumFractionDigits: 2}) : 'No fee';
  document.querySelectorAll('.biz').forEach(el => el.style.display = sel.value === 'business_clearance' ? 'block' : 'none');
}
sel.addEventListener('change', sync); sync();
document.addEventListener('resident:selected', e => document.getElementById('blotterWarn').style.display = e.detail.blotter ? 'block' : 'none');
document.addEventListener('resident:cleared', () => document.getElementById('blotterWarn').style.display = 'none');
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
