<?php
require __DIR__ . '/../../includes/bootstrap.php'; require_role('treasurer', 'captain', 'secretary');
$pdo = db();
$views = ['daily' => 'Daily', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'annual' => 'Annual', 'ledger' => 'All receipts'];
$view = $_GET['view'] ?? 'daily'; if (!isset($views[$view])) $view = 'daily';
$year = (int)($_GET['year'] ?? date('Y')); if ($year < 2000 || $year > 2100) $year = (int)date('Y');
$month = (int)($_GET['month'] ?? date('n')); if ($month < 1 || $month > 12) $month = (int)date('n');
$validDate = fn($d) => is_string($d) && ($x = DateTime::createFromFormat('Y-m-d', $d)) && $x->format('Y-m-d') === $d;
$from = $validDate($_GET['from'] ?? null) ? $_GET['from'] : date('Y-m-01');
$to   = $validDate($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-t');

switch ($view) {
    case 'daily':   $start = sprintf('%04d-%02d-01', $year, $month); $end = date('Y-m-t', strtotime($start)); $period = date('F Y', strtotime($start)); break;
    case 'monthly': case 'quarterly': $start = "$year-01-01"; $end = "$year-12-31"; $period = "Year $year"; break;
    case 'annual':  $start = '2000-01-01'; $end = '2100-12-31'; $period = 'All years'; break;
    default:        $start = $from; $end = $to; $period = date('M j, Y', strtotime($from)) . ' to ' . date('M j, Y', strtotime($to));
}
$rows = []; $ledger = [];
$q = function (string $sql, array $p) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
if ($view === 'daily') {
    foreach ($q('SELECT payment_date k, COUNT(*) n, SUM(amount) t FROM payments WHERE payment_date BETWEEN ? AND ? GROUP BY payment_date ORDER BY payment_date', [$start, $end]) as $r)
        $rows[] = [date('D, M j, Y', strtotime($r['k'])), (int)$r['n'], (float)$r['t']];
} elseif ($view === 'monthly') {
    $by = []; foreach ($q('SELECT MONTH(payment_date) k, COUNT(*) n, SUM(amount) t FROM payments WHERE payment_date BETWEEN ? AND ? GROUP BY MONTH(payment_date)', [$start, $end]) as $r) $by[(int)$r['k']] = $r;
    for ($m = 1; $m <= 12; $m++) $rows[] = [date('F', mktime(0, 0, 0, $m, 1)), (int)($by[$m]['n'] ?? 0), (float)($by[$m]['t'] ?? 0)];
} elseif ($view === 'quarterly') {
    $by = []; foreach ($q('SELECT QUARTER(payment_date) k, COUNT(*) n, SUM(amount) t FROM payments WHERE payment_date BETWEEN ? AND ? GROUP BY QUARTER(payment_date)', [$start, $end]) as $r) $by[(int)$r['k']] = $r;
    $names = [1 => 'Q1 (Jan to Mar)', 2 => 'Q2 (Apr to Jun)', 3 => 'Q3 (Jul to Sep)', 4 => 'Q4 (Oct to Dec)'];
    foreach ($names as $k => $label) $rows[] = [$label, (int)($by[$k]['n'] ?? 0), (float)($by[$k]['t'] ?? 0)];
} elseif ($view === 'annual') {
    foreach ($q('SELECT YEAR(payment_date) k, COUNT(*) n, SUM(amount) t FROM payments GROUP BY YEAR(payment_date) ORDER BY k DESC', []) as $r)
        $rows[] = [(string)$r['k'], (int)$r['n'], (float)$r['t']];
} else {
    $ledger = $q('SELECT p.payment_date, p.or_number, p.amount, c.control_no, c.cert_type, r.first_name, r.middle_name, r.last_name, r.suffix, u.full_name receiver
        FROM payments p JOIN certificate_requests c ON c.id=p.certificate_request_id JOIN residents r ON r.id=c.resident_id JOIN users u ON u.id=p.received_by
        WHERE p.payment_date BETWEEN ? AND ? ORDER BY p.payment_date, p.id', [$start, $end]);
}
$src = $view === 'ledger' ? array_map(fn($l) => [null, 1, (float)$l['amount']], $ledger) : $rows;
$totN = array_sum(array_column($src, 1)); $totAmt = array_sum(array_column($src, 2));
$byType = $q('SELECT c.cert_type, COUNT(*) n, SUM(p.amount) t FROM payments p JOIN certificate_requests c ON c.id=p.certificate_request_id WHERE p.payment_date BETWEEN ? AND ? GROUP BY c.cert_type ORDER BY t DESC', [$start, $end]);
$all = $pdo->query('SELECT COALESCE(SUM(amount),0) t, COUNT(*) n FROM payments')->fetch();
$years = $pdo->query('SELECT DISTINCT YEAR(payment_date) y FROM payments')->fetchAll(PDO::FETCH_COLUMN);
$years = array_unique(array_merge($years, [(int)date('Y'), (int)date('Y') - 1])); rsort($years);
$tab = fn($v) => '?view=' . $v . '&year=' . $year . '&month=' . $month;

$title = 'Collection Report'; require __DIR__ . '/../../includes/header.php';
?>
<div class="d-none d-print-block text-center mb-3"><strong><?= e(strtoupper(config()['barangay']['name'])) ?></strong><br>Report of Collections: <?= e($views[$view]) ?> &middot; <?= e($period) ?></div>
<div class="d-flex justify-content-between align-items-center mb-3 no-print"><h3 class="mb-0">Collection report</h3>
  <button class="btn btn-outline-secondary" onclick="window.print()">Print report</button></div>
<ul class="nav nav-pills mb-3 no-print"><?php foreach ($views as $v => $label): ?>
  <li class="nav-item"><a class="nav-link <?= $v === $view ? 'active' : '' ?>" href="<?= $tab($v) ?>"><?= e($label) ?></a></li><?php endforeach; ?></ul>

<form method="get" class="row g-2 mb-3 no-print"><input type="hidden" name="view" value="<?= e($view) ?>">
<?php if ($view === 'daily'): ?>
  <div class="col-auto"><select name="month" class="form-select"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option><?php endfor; ?></select></div>
<?php endif; ?>
<?php if (in_array($view, ['daily', 'monthly', 'quarterly'], true)): ?>
  <div class="col-auto"><select name="year" class="form-select"><?php foreach ($years as $y): ?><option <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></div>
<?php endif; ?>
<?php if ($view === 'ledger'): ?>
  <div class="col-auto"><input type="date" name="from" value="<?= e($from) ?>" class="form-control"></div>
  <div class="col-auto"><input type="date" name="to" value="<?= e($to) ?>" class="form-control"></div>
<?php endif; ?>
<?php if ($view !== 'annual'): ?><div class="col-auto"><button class="btn btn-primary">Show</button></div><?php endif; ?>
</form>

<div class="row g-3 mb-3">
  <div class="col-md-6"><div class="panel panel-b"><div class="text-muted small"><?= e($period) ?></div>
    <div class="fs-3 fw-bold"><?= e(peso((float)$totAmt)) ?></div><div class="text-muted"><?= (int)$totN ?> receipt(s)</div></div></div>
  <div class="col-md-6"><div class="panel panel-b"><div class="text-muted small">Accumulated, all time</div>
    <div class="fs-3 fw-bold"><?= e(peso((float)$all['t'])) ?></div><div class="text-muted"><?= (int)$all['n'] ?> receipt(s)</div></div></div>
</div>

<div class="table-responsive"><table class="table bg-white table-sm align-middle">
<?php if ($view === 'ledger'): ?>
<thead><tr><th>Date</th><th>O.R. No.</th><th>Control No.</th><th>Payor</th><th>Certificate</th><th>Received by</th><th class="text-end">Amount</th></tr></thead><tbody>
<?php foreach ($ledger as $l): ?><tr><td><?= e($l['payment_date']) ?></td><td><?= e($l['or_number']) ?></td><td><?= e($l['control_no']) ?></td><td><?= e(full_name($l, true)) ?></td>
<td><?= e(cert_type_label($l['cert_type'])) ?></td><td><?= e($l['receiver']) ?></td><td class="text-end"><?= e(peso((float)$l['amount'])) ?></td></tr>
<?php endforeach; if (!$ledger): ?><tr><td colspan="7" class="text-center text-muted">No payments in this range.</td></tr><?php endif; ?>
</tbody><tfoot><tr class="fw-bold"><td colspan="6">Total</td><td class="text-end"><?= e(peso((float)$totAmt)) ?></td></tr></tfoot>
<?php else: ?>
<thead><tr><th><?= e($views[$view]) ?></th><th class="text-end">Receipts</th><th class="text-end">Amount collected</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e((string)$r[0]) ?></td><td class="text-end"><?= $r[1] ?></td><td class="text-end"><?= e(peso($r[2])) ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="3" class="text-center text-muted">No payments recorded for this period.</td></tr><?php endif; ?>
</tbody><tfoot><tr class="fw-bold"><td>Total</td><td class="text-end"><?= (int)$totN ?></td><td class="text-end"><?= e(peso((float)$totAmt)) ?></td></tr></tfoot>
<?php endif; ?></table></div>

<h5 class="mt-4">By certificate type (<?= e($period) ?>)</h5>
<div class="table-responsive"><table class="table bg-white table-sm"><thead><tr><th>Certificate</th><th class="text-end">Receipts</th><th class="text-end">Amount</th></tr></thead><tbody>
<?php foreach ($byType as $b): ?><tr><td><?= e(cert_type_label($b['cert_type'])) ?></td><td class="text-end"><?= (int)$b['n'] ?></td><td class="text-end"><?= e(peso((float)$b['t'])) ?></td></tr>
<?php endforeach; if (!$byType): ?><tr><td colspan="3" class="text-center text-muted">Nothing to show.</td></tr><?php endif; ?></tbody></table></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
