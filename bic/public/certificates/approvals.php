<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_role('captain', 'secretary');
$pdo = db(); $canDecide = is_captain();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canDecide) { http_response_code(403); exit('Only the Captain can approve or reject requests.'); }
    $id = (int)$_POST['id']; $approve = ($_POST['action'] ?? '') === 'approve';
    $s = $pdo->prepare("SELECT amount_due FROM certificate_requests WHERE id=? AND status='pending_approval'"); $s->execute([$id]); $row = $s->fetch();
    if (!$row) { flash('That request was already handled.', 'warning'); redirect('certificates/approvals.php'); }
    $new = !$approve ? 'rejected' : ((float)$row['amount_due'] > 0 ? 'pending_payment' : 'paid');
    $pdo->prepare("UPDATE certificate_requests SET status=?, approved_by=?, override_note=COALESCE(NULLIF(?, ''), override_note) WHERE id=? AND status='pending_approval'")
        ->execute([$new, $user['id'], trim($_POST['note'] ?? ''), $id]);
    audit($approve ? 'approved' : 'rejected', 'certificate_requests', $id, "now $new");
    flash($approve ? ($new === 'paid' ? 'Approved. No fee, so it is ready to release.' : 'Approved. It now goes to the Treasurer for payment.') : 'Request rejected.');
    redirect('certificates/approvals.php');
}
$pending = $pdo->query("SELECT c.*, r.first_name, r.middle_name, r.last_name, r.suffix, r.purok, r.photo, u.full_name requester FROM certificate_requests c JOIN residents r ON r.id=c.resident_id JOIN users u ON u.id=c.requested_by WHERE c.status='pending_approval' ORDER BY c.created_at")->fetchAll();
$recent = $pdo->query("SELECT c.control_no, c.cert_type, c.status, c.created_at, c.issued_at, c.amount_due, c.override_note, p.or_number, r.first_name, r.middle_name, r.last_name, r.suffix, u.full_name requester, a.full_name decider
    FROM certificate_requests c JOIN residents r ON r.id=c.resident_id JOIN users u ON u.id=c.requested_by LEFT JOIN users a ON a.id=c.approved_by LEFT JOIN payments p ON p.certificate_request_id=c.id
    WHERE c.status<>'pending_approval' ORDER BY c.id DESC LIMIT 30")->fetchAll();
$waiting = function (string $ts): string {
    $d = (int)floor((time() - strtotime($ts)) / 86400);
    return $d <= 0 ? 'today' : ($d === 1 ? '1 day' : "$d days");
};
/* ---- Graphical overview data ---- */
$since = date('Y-m-d', strtotime('-30 days'));
$flow = ['pending_approval' => [], 'pending_payment' => [], 'paid' => [], 'released' => []];
$fs = $pdo->prepare("SELECT c.status, c.cert_type, c.created_at, r.first_name, r.middle_name, r.last_name, r.suffix
    FROM certificate_requests c JOIN residents r ON r.id=c.resident_id
    WHERE c.status IN ('pending_approval','pending_payment','paid') OR (c.status='released' AND c.issued_at >= ?) ORDER BY c.created_at");
$fs->execute([$since]);
foreach ($fs->fetchAll() as $row) $flow[$row['status']][] = $row;
$rj = $pdo->prepare("SELECT COUNT(*) FROM certificate_requests WHERE status='rejected' AND created_at >= ?"); $rj->execute([$since]);
$rejected30 = (int)$rj->fetchColumn();
$donutData = [count($flow['pending_approval']), count($flow['pending_payment']), count($flow['paid']), count($flow['released']), $rejected30];
$days = []; for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = 0;
$ds = $pdo->prepare('SELECT DATE(created_at) d, COUNT(*) n FROM certificate_requests WHERE created_at >= ? GROUP BY DATE(created_at)');
$ds->execute([array_key_first($days) . ' 00:00:00']);
foreach ($ds->fetchAll() as $r) if (isset($days[$r['d']])) $days[$r['d']] = (int)$r['n'];
$stageDefs = [
    ['pending_approval', 'input', 'Input',      'Waiting for Captain approval'],
    ['pending_payment',  'gears', 'Processing', 'Captain approved, waiting for Treasurer approval (payment)'],
    ['paid',             'check', 'Approved',   'Treasurer approved, ready to release'],
    ['released',         'print', 'Released',   'Printed in the last 30 days'],
];
$maxN = max(1, max(array_map('count', $flow)));
$hotKey = null; $hotN = 0;
foreach (['pending_approval', 'pending_payment', 'paid'] as $k) if (count($flow[$k]) > $hotN) { $hotN = count($flow[$k]); $hotKey = $k; }

$title = $canDecide ? 'Approvals' : 'Approval queue'; require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
  <h3 class="mb-0"><?= $canDecide ? 'Waiting for your approval' : 'Waiting for the Captain\'s approval' ?> <span class="badge bg-secondary fs-6"><?= count($pending) ?></span></h3>
  <div class="legend"><span><i class="l-done"></i>Done</span><span><i class="l-cur"></i>In progress</span><span><i></i>In queue</span></div>
</div>
<?php if (!$canDecide): ?><div class="alert alert-info mt-3">View only. Only the Captain can approve or reject requests.</div><?php endif; ?>

<style>
.docflow{background:linear-gradient(135deg,#0F3D5E,#14213D);border-radius:10px;padding:1.4rem 1rem 1.2rem;color:#fff}
.docflow .row-flow{display:flex;align-items:flex-start;justify-content:center;gap:.25rem}
.docflow .stage-col{flex:1;min-width:0;text-align:center}
.docflow .doc{width:160px;max-width:100%;height:auto}
.docflow .stage-col.hot .doc{filter:drop-shadow(0 0 10px rgba(233,162,59,.85))}
.docflow .lbl{font-weight:700;font-size:1.1rem;margin-top:.1rem}
.docflow .lbl-sub{color:rgba(255,255,255,.72);font-size:.82rem;padding:0 .5rem}
.docflow .flagtxt{display:inline-block;margin-top:.45rem;background:#E9A23B;color:#14213D;font-weight:700;font-size:.72rem;border-radius:99px;padding:.1rem .65rem}
.docflow .who{list-style:none;padding:0;margin:.8rem auto 0;max-width:220px;font-size:.84rem;text-align:left}
.docflow .who li{padding:.28rem 0;border-top:1px dashed rgba(255,255,255,.25)}
.docflow .who small{display:block;color:rgba(255,255,255,.6);font-size:.74rem}
.docflow .who .none{color:rgba(255,255,255,.55);font-size:.8rem}
.docflow .arrow{flex:0 0 56px;margin-top:64px}
.docflow .note{color:rgba(255,255,255,.7);font-size:.82rem;margin-top:1rem;text-align:center}
@media (max-width:768px){.docflow .row-flow{flex-direction:column;align-items:center}.docflow .arrow{margin:.25rem 0;transform:rotate(90deg)}}
</style>
<?php
$page = 'M8 6 H84 L114 36 V150 H8 Z M84 6 V36 H114';
$icons = [
  'input' => '<path d="M26 44 H94 M26 56 H94 M26 68 H82 M26 80 H94 M26 92 H72 M26 104 H94 M26 116 H64" stroke="#fff" stroke-width="3.5" stroke-linecap="round" fill="none"/>',
  'gears' => '<g fill="none" stroke="#4CD08A"><circle cx="56" cy="94" r="17" stroke-width="8" stroke-dasharray="5.34 5.34"/><circle cx="56" cy="94" r="9" stroke-width="3"/><circle cx="90" cy="62" r="8" stroke-width="5" stroke-dasharray="3.14 3.14"/><circle cx="88" cy="122" r="7" stroke-width="5" stroke-dasharray="2.75 2.75"/></g>',
  'check' => '<circle cx="61" cy="92" r="27" fill="rgba(76,208,138,.18)" stroke="#4CD08A" stroke-width="5"/><path d="M47 93 L58 104 L77 80" fill="none" stroke="#C6F26B" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>',
  'print' => '<rect x="45" y="56" width="34" height="26" fill="none" stroke="#fff" stroke-width="3.5"/><rect x="33" y="82" width="58" height="32" rx="5" fill="none" stroke="#fff" stroke-width="3.5"/><rect x="45" y="104" width="34" height="22" fill="rgba(255,255,255,.18)" stroke="#fff" stroke-width="3.5"/><circle cx="82" cy="92" r="2.6" fill="#E9A23B"/>',
];
$docSvg = function (string $icon, int $n) use ($page, $icons): string {
    $bf = $n > 0 ? '#E9A23B' : 'rgba(255,255,255,.28)'; $bt = $n > 0 ? '#14213D' : '#fff';
    return '<svg class="doc" viewBox="0 0 160 175" role="img" aria-label="' . $n . ' request(s)">'
        . '<g transform="translate(6 14)" opacity=".38" fill="none" stroke="#fff" stroke-width="3" stroke-linejoin="round"><path d="' . $page . '"/></g>'
        . '<g transform="translate(22 0)"><path d="' . $page . '" fill="rgba(255,255,255,.07)" stroke="#fff" stroke-width="3.5" stroke-linejoin="round"/>' . $icons[$icon] . '</g>'
        . '<circle cx="142" cy="20" r="16" fill="' . $bf . '"/><text x="142" y="20" text-anchor="middle" dominant-baseline="central" font-size="16" font-weight="700" fill="' . $bt . '">' . $n . '</text></svg>';
};
?>
<div class="docflow mt-3">
  <div class="d-flex flex-wrap justify-content-between mb-3"><strong>Workflow overview</strong><span class="small" style="opacity:.7">Where every certificate request is right now</span></div>
  <div class="row-flow">
  <?php foreach ($stageDefs as $i => [$key, $icon, $name, $sub]):
        $items = $flow[$key]; $n = count($items); $isHot = ($key === $hotKey && $hotN >= 2);
        $list = $key === 'released' ? array_slice(array_reverse($items), 0, 5) : array_slice($items, 0, 5); ?>
    <?php if ($i): ?><svg class="arrow" width="56" height="36" viewBox="0 0 60 36" aria-hidden="true"><path d="M0 12 H36 V2 L58 18 L36 34 V24 H0 Z" fill="rgba(255,255,255,.8)"/></svg><?php endif; ?>
    <div class="stage-col <?= $isHot ? 'hot' : '' ?>">
      <?= $docSvg($icon, $n) ?>
      <div class="lbl"><?= e($name) ?></div>
      <div class="lbl-sub"><?= e($sub) ?></div>
      <?php if ($isHot): ?><span class="flagtxt">Most requests are here</span><?php endif; ?>
      <ul class="who">
        <?php foreach ($list as $it): ?><li><?= e(full_name($it, true)) ?><small><?= e(cert_type_label($it['cert_type'])) ?> &middot; <?= e($waiting($it['created_at'])) ?></small></li><?php endforeach; ?>
        <?php if (!$list): ?><li class="none">None</li><?php endif; ?>
        <?php if ($n > count($list)): ?><li class="none">+ <?= $n - count($list) ?> more</li><?php endif; ?>
      </ul>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if ($rejected30): ?><div class="note"><?= $rejected30 ?> request(s) rejected in the last 30 days (not shown above).</div><?php endif; ?>
</div>
<div class="row g-3 mt-0">
  <div class="col-md-5"><div class="panel h-100"><div class="panel-h">Status split</div><div class="panel-b">
    <?php if (array_sum($donutData) === 0): ?><div class="text-muted text-center py-4">No requests yet.</div><?php else: ?><div class="chart-box"><canvas id="chStatus"></canvas></div><?php endif; ?></div></div></div>
  <div class="col-md-7"><div class="panel h-100"><div class="panel-h">Requests submitted, last 14 days</div><div class="panel-b"><div class="chart-box"><canvas id="chDays"></canvas></div></div></div></div>
</div>
<h5 class="mt-4 mb-0">Requests in detail</h5>

<?php foreach ($pending as $c): ?>
<div class="panel mt-3"><div class="panel-b">
  <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
    <div class="d-flex gap-3 align-items-center"><?= avatar($c, 60, true) ?><div>
      <div class="fw-bold fs-5"><?= e(full_name($c, true)) ?></div>
      <div class="text-muted small"><?= e(cert_type_label($c['cert_type'])) ?> &middot; <?= e($c['purok']) ?> &middot; <?= e($c['control_no']) ?> &middot; requested by <?= e($c['requester']) ?> &middot; waiting <?= e($waiting($c['created_at'])) ?></div>
      <?php if ($c['purpose']): ?><div class="small">Purpose: <?= e($c['purpose']) ?></div><?php endif; ?>
    </div></div>
    <div class="text-end"><div class="fw-bold"><?= (float)$c['amount_due'] > 0 ? e(peso((float)$c['amount_due'])) : 'Free' ?></div>
      <?= $c['blotter_flag'] ? '<span class="badge bg-danger">Unresolved blotter case</span>' : '' ?></div>
  </div>
  <?= cert_stepper($c) ?>
  <?php if ($canDecide): ?>
  <form method="post" class="d-flex flex-wrap gap-2 mt-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
    <input name="note" class="form-control" style="max-width:22rem" placeholder="Note (optional)">
    <button name="action" value="approve" class="btn btn-success">Approve</button>
    <button name="action" value="reject" class="btn btn-outline-danger" onclick="return confirm('Reject this request?')">Reject</button>
  </form>
  <?php endif; ?>
</div></div>
<?php endforeach; if (!$pending): ?><div class="panel panel-b text-center text-muted mt-3">Nothing waiting for approval.</div><?php endif; ?>

<h5 class="mt-4">Recently handled</h5>
<div class="table-responsive"><table class="table bg-white table-sm align-middle"><thead><tr><th>Control No.</th><th>Resident</th><th>Certificate</th><th>Progress</th><th>Requested by</th><th>Decided by</th><th>Note</th></tr></thead><tbody>
<?php foreach ($recent as $c): ?><tr><td><?= e($c['control_no']) ?></td><td><?= e(full_name($c, true)) ?></td><td><?= e(cert_type_label($c['cert_type'])) ?></td>
<td style="min-width:260px"><?= cert_stepper($c, true) ?></td><td><?= e($c['requester']) ?></td><td><?= e($c['decider']) ?: '—' ?></td><td><?= e($c['override_note']) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(() => {
  const css = n => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
  Chart.defaults.font.family = css('--bs-body-font-family'); Chart.defaults.color = css('--muted');
  const d = document.getElementById('chStatus');
  if (d) new Chart(d, { type: 'doughnut',
    data: { labels: ['Waiting for Captain', 'Waiting for payment', 'Ready to release', 'Released', 'Rejected'],
            datasets: [{ data: <?= json_encode($donutData) ?>, backgroundColor: [css('--mango'), css('--sea-2'), css('--leaf'), css('--sea'), css('--brick')], borderWidth: 2 }] },
    options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'bottom' } } } });
  const b = document.getElementById('chDays');
  if (b) new Chart(b, { type: 'bar',
    data: { labels: <?= json_encode(array_map(fn($k) => date('M j', strtotime($k)), array_keys($days))) ?>,
            datasets: [{ data: <?= json_encode(array_values($days)) ?>, backgroundColor: css('--sea-2'), borderRadius: 4, maxBarThickness: 26 }] },
    options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } } });
})();
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
