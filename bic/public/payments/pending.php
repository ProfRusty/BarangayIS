<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_role('treasurer', 'captain', 'secretary');
$pdo = db(); $isT = is_treasurer();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); require_role('treasurer');
    $id = (int)($_POST['id'] ?? 0); $or = trim($_POST['or_number'] ?? ''); $date = $_POST['payment_date'] ?? '';
    $remarks = mb_substr(trim($_POST['remarks'] ?? ''), 0, 200);
    $amount = round((float)str_replace(',', '', $_POST['amount'] ?? '0'), 2);
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if ($or === '' || mb_strlen($or) > 30) { flash('Enter the Official Receipt number (up to 30 characters).', 'danger'); redirect('payments/pending.php'); }
    if (!$dt || $dt->format('Y-m-d') !== $date || $date > date('Y-m-d')) { flash('Enter a valid payment date that is not in the future.', 'danger'); redirect('payments/pending.php'); }
    try {
        $pdo->beginTransaction();
        $c = $pdo->prepare("SELECT id, control_no, amount_due FROM certificate_requests WHERE id = ? AND status = 'pending_payment' FOR UPDATE");
        $c->execute([$id]); $req = $c->fetch();
        if (!$req) { $pdo->rollBack(); flash('That request is no longer waiting for payment.', 'warning'); redirect('payments/pending.php'); }
        if ($amount + 0.001 < (float)$req['amount_due']) { $pdo->rollBack(); flash('The amount is less than the fee of ' . peso((float)$req['amount_due']) . '.', 'danger'); redirect('payments/pending.php'); }
        $pdo->prepare('INSERT INTO payments (certificate_request_id, or_number, amount, payment_date, received_by, remarks) VALUES (?,?,?,?,?,?)')
            ->execute([$id, $or, $amount, $date, $user['id'], $remarks ?: null]);
        $pdo->prepare("UPDATE certificate_requests SET status='paid' WHERE id = ?")->execute([$id]);
        $pdo->commit();
        audit('payment', 'certificate_requests', $id, "{$req['control_no']} OR $or " . peso($amount));
        flash('Payment received and approved. The certificate is now ready to release.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($e->getCode() === '23000' ? 'That O.R. number has already been used.' : 'Could not save the payment.', 'danger');
    }
    redirect('payments/pending.php');
}
$pending = $pdo->query("SELECT c.id, c.control_no, c.cert_type, c.purpose, c.status, c.amount_due, c.created_at, r.first_name, r.middle_name, r.last_name, r.suffix, r.purok, r.photo,
        u.full_name requester, a.full_name decider
    FROM certificate_requests c JOIN residents r ON r.id=c.resident_id JOIN users u ON u.id=c.requested_by LEFT JOIN users a ON a.id=c.approved_by
    WHERE c.status='pending_payment' ORDER BY c.created_at")->fetchAll();
$recent = $pdo->query("SELECT p.payment_date, p.or_number, p.amount, c.control_no, c.cert_type, r.first_name, r.middle_name, r.last_name, r.suffix, u.full_name receiver
    FROM payments p JOIN certificate_requests c ON c.id=p.certificate_request_id JOIN residents r ON r.id=c.resident_id JOIN users u ON u.id=p.received_by
    ORDER BY p.id DESC LIMIT 10")->fetchAll();
$title = $isT ? 'Payment approval' : 'Payments'; require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <h3 class="mb-0"><?= $isT ? 'Waiting for your approval (payment)' : 'Waiting for Treasurer approval (payment)' ?> <span class="badge bg-secondary fs-6"><?= count($pending) ?></span></h3>
  <div class="d-flex align-items-center gap-3"><div class="legend"><span><i class="l-done"></i>Done</span><span><i class="l-cur"></i>In progress</span><span><i></i>In queue</span></div>
    <a class="btn btn-outline-primary" href="<?= url('reports/payments.php') ?>">Collection reports</a></div>
</div>
<p class="text-muted">These certificates were already approved by the Captain. Receive the payment, enter the Official Receipt number, and approve to release.</p>
<?php if (!$isT): ?><div class="alert alert-info">View only. Only the Treasurer can receive and approve payments.</div><?php endif; ?>

<?php foreach ($pending as $c): ?>
<div class="panel mt-3"><div class="panel-b">
  <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
    <div class="d-flex gap-3 align-items-center"><?= avatar($c, 60, true) ?><div>
      <div class="fw-bold fs-5"><?= e(full_name($c, true)) ?></div>
      <div class="text-muted small"><?= e(cert_type_label($c['cert_type'])) ?> &middot; <?= e($c['purok']) ?> &middot; <?= e($c['control_no']) ?> &middot; requested by <?= e($c['requester']) ?><?= $c['decider'] ? ' &middot; approved by ' . e($c['decider']) : '' ?></div>
      <?php if ($c['purpose']): ?><div class="small">Purpose: <?= e($c['purpose']) ?></div><?php endif; ?>
    </div></div>
    <div class="text-end"><div class="text-muted small">Amount due</div><div class="fw-bold fs-4"><?= e(peso((float)$c['amount_due'])) ?></div></div>
  </div>
  <?= cert_stepper($c) ?>
  <?php if ($isT): ?>
  <form method="post" class="row g-2 mt-3 align-items-end"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
    <div class="col-md-2"><label class="form-label small mb-0">O.R. No.</label><input name="or_number" class="form-control" maxlength="30" required></div>
    <div class="col-md-2"><label class="form-label small mb-0">Amount received</label><input name="amount" type="number" step="0.01" min="0" class="form-control" value="<?= number_format((float)$c['amount_due'], 2, '.', '') ?>" required></div>
    <div class="col-md-2"><label class="form-label small mb-0">Date</label><input name="payment_date" type="date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
    <div class="col-md-3"><label class="form-label small mb-0">Remarks (optional)</label><input name="remarks" class="form-control" maxlength="200"></div>
    <div class="col-md-3"><button class="btn btn-success w-100" onclick="return confirm('Receive this payment and approve the certificate for release?')">Receive payment &amp; approve</button></div>
  </form>
  <?php endif; ?>
</div></div>
<?php endforeach; if (!$pending): ?><div class="panel panel-b text-center text-muted mt-3">No certificates are waiting for payment. They appear here after the Captain approves them.</div><?php endif; ?>

<h5 class="mt-4">Recently received</h5>
<div class="table-responsive"><table class="table bg-white table-sm"><thead><tr><th>Date</th><th>O.R. No.</th><th>Control No.</th><th>Payor</th><th>Certificate</th><th class="text-end">Amount</th><th>Received by</th></tr></thead><tbody>
<?php foreach ($recent as $r): ?><tr><td><?= e($r['payment_date']) ?></td><td><?= e($r['or_number']) ?></td><td><?= e($r['control_no']) ?></td><td><?= e(full_name($r, true)) ?></td>
<td><?= e(cert_type_label($r['cert_type'])) ?></td><td class="text-end"><?= e(peso((float)$r['amount'])) ?></td><td><?= e($r['receiver']) ?></td></tr>
<?php endforeach; if (!$recent): ?><tr><td colspan="7" class="text-center text-muted">No payments recorded yet.</td></tr><?php endif; ?></tbody></table></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
