<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_login();
if ($user['role'] === 'treasurer') redirect('payments/pending.php');
$sql = "SELECT c.id, c.control_no, c.cert_type, c.status, c.created_at, c.issued_at, c.blotter_flag, c.amount_due, p.or_number, r.first_name, r.middle_name, r.last_name, r.suffix, u.full_name requester
        FROM certificate_requests c JOIN residents r ON r.id=c.resident_id JOIN users u ON u.id=c.requested_by
        LEFT JOIN payments p ON p.certificate_request_id = c.id";
$p = [];
if (!can_approve()) { $sql .= ' WHERE c.requested_by = ?'; $p[] = $user['id']; }
$st = db()->prepare($sql . ' ORDER BY c.id DESC LIMIT 50'); $st->execute($p); $rows = $st->fetchAll();
$title = 'Certificate Requests'; require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between mb-3"><h3><?= can_approve() ? 'All certificate requests' : 'My certificate requests' ?></h3>
  <a class="btn btn-primary" href="new.php">New certificate</a></div>
<div class="table-responsive"><table class="table bg-white table-sm align-middle"><thead><tr><th>Control No.</th><th>Resident</th><th>Certificate</th><th>Fee</th><th>O.R. No.</th><th>Requested by</th><th>Progress</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $c): [$lbl, $cls] = cert_status($c['status']); ?><tr><td><?= e($c['control_no']) ?></td><td><?= e(full_name($c, true)) ?></td><td><?= e(cert_type_label($c['cert_type'])) ?></td>
<td><?= (float)$c['amount_due'] > 0 ? e(peso((float)$c['amount_due'])) : 'Free' ?></td><td><?= e($c['or_number']) ?: '—' ?></td><td><?= e($c['requester']) ?></td>
<td style="min-width:270px"><?= cert_stepper($c, true) ?><div class="mt-1"><span class="badge bg-<?= $cls ?>"><?= e($lbl) ?></span><?= $c['blotter_flag'] ? ' <span class="badge bg-danger">Blotter</span>' : '' ?></div></td>
<td class="text-end"><?php if (in_array($c['status'], ['paid', 'released'], true)): ?><a class="btn btn-sm btn-outline-primary" href="print.php?id=<?= $c['id'] ?>"><?= $c['status'] === 'released' ? 'Reprint' : 'Print / Release' ?></a><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="8" class="text-center text-muted">No requests yet.</td></tr><?php endif; ?></tbody></table></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
