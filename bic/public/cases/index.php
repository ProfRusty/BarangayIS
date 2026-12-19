<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_role('captain', 'secretary', 'clerk');
$pdo = db(); $statuses = case_statuses();
$q = trim($_GET['q'] ?? ''); $status = $_GET['status'] ?? ''; $nature = trim($_GET['nature'] ?? ''); $year = (int)($_GET['year'] ?? 0);
$PEND = "('open','mediation','escalated')"; $RES = "('settled','dismissed')";

/* ---- list filters ---- */
$where = ['1=1']; $p = [];
if ($q !== '') {
    $where[] = '(b.case_no LIKE :q1 OR b.complainant_name LIKE :q2 OR b.respondent_name LIKE :q3 OR b.nature LIKE :q4)';
    foreach (['q1', 'q2', 'q3', 'q4'] as $k) $p[":$k"] = "%$q%";
}
if ($status === 'pending') $where[] = "b.status IN $PEND"; elseif ($status === 'resolved') $where[] = "b.status IN $RES";
elseif (isset($statuses[$status])) { $where[] = 'b.status = :st'; $p[':st'] = $status; }
if ($nature !== '') { $where[] = 'b.nature = :nat'; $p[':nat'] = $nature; }
if ($year) { $where[] = 'YEAR(b.incident_date) = :yr'; $p[':yr'] = $year; }

/* ---- summary (follows the year filter) ---- */
$yw = $year ? 'WHERE YEAR(incident_date) = ?' : ''; $yp = $year ? [$year] : [];
$q1 = function (string $sql, array $params) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($params); return $s->fetch(); };
$qa = function (string $sql, array $params) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($params); return $s->fetchAll(); };
$sum = $q1("SELECT COUNT(*) total, COALESCE(SUM(status IN $PEND),0) pending, COALESCE(SUM(status IN $RES),0) resolved, COALESCE(SUM(status='open'),0) s_open,
    COALESCE(SUM(status='mediation'),0) s_med, COALESCE(SUM(status='escalated'),0) s_esc, COALESCE(SUM(status='settled'),0) s_set, COALESCE(SUM(status='dismissed'),0) s_dis,
    AVG(CASE WHEN status IN $RES AND resolved_at IS NOT NULL THEN DATEDIFF(resolved_at, incident_date) END) avg_days FROM blotter_records $yw", $yp);
$total = (int)$sum['total']; $pendingN = (int)$sum['pending']; $resolvedN = (int)$sum['resolved'];
$byNature = $qa("SELECT nature, COUNT(*) n, SUM(status IN $PEND) pending, SUM(status IN $RES) resolved FROM blotter_records $yw GROUP BY nature ORDER BY n DESC", $yp);
$byPurok = $qa("SELECT COALESCE(r.purok, 'Not linked to a resident') purok, COUNT(*) n, SUM(b.status IN $PEND) pending, SUM(b.status IN $RES) resolved
    FROM blotter_records b LEFT JOIN residents r ON r.id = b.respondent_resident_id " . ($year ? 'WHERE YEAR(b.incident_date) = ?' : '') . ' GROUP BY purok ORDER BY n DESC', $yp);

/* ---- list + pagination (25 per page) ---- */
$perPage = 25;
$cnt = $pdo->prepare('SELECT COUNT(*) FROM blotter_records b WHERE ' . implode(' AND ', $where)); $cnt->execute($p);
$listTotal = (int)$cnt->fetchColumn(); $pages = max(1, (int)ceil($listTotal / $perPage));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $pages); $offset = ($page - 1) * $perPage;
$st = $pdo->prepare('SELECT b.*, r.purok FROM blotter_records b LEFT JOIN residents r ON r.id = b.respondent_resident_id WHERE ' . implode(' AND ', $where) .
    ' ORDER BY b.incident_date DESC, b.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
$st->execute($p); $rows = $st->fetchAll();
$keep = fn(array $x = []) => '?' . http_build_query(array_filter(array_merge(['q' => $q, 'status' => $status, 'nature' => $nature, 'year' => $year ?: ''], $x), fn($v) => $v !== '' && $v !== null));
$years = $pdo->query('SELECT DISTINCT YEAR(incident_date) y FROM blotter_records ORDER BY y DESC')->fetchAll(PDO::FETCH_COLUMN);
$natures = $pdo->query('SELECT DISTINCT nature FROM blotter_records ORDER BY nature')->fetchAll(PDO::FETCH_COLUMN);
$show = array_values(array_unique(array_filter([1, $pages, $page - 2, $page - 1, $page, $page + 1, $page + 2], fn($n) => $n >= 1 && $n <= $pages))); sort($show);

$title = 'Barangay Cases'; require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h3 class="mb-0">Barangay cases <span class="badge bg-secondary fs-6"><?= number_format($total) ?></span><?= $year ? ' <small class="text-muted fs-6">in ' . $year . '</small>' : '' ?></h3>
  <a class="btn btn-primary" href="form.php">+ Add case</a>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([['Total cases', $total, ''], ['Pending', $pendingN, pct($pendingN, $total) . ' of all cases'], ['Resolved', $resolvedN, pct($resolvedN, $total) . ' resolution rate'],
                  ['Avg. days to resolve', $sum['avg_days'] !== null ? number_format((float)$sum['avg_days'], 1) : '—', 'from incident to resolution']] as [$l, $v, $sub]): ?>
  <div class="col-6 col-lg-3"><div class="panel panel-b h-100"><div class="text-muted small"><?= e($l) ?></div><div class="fs-2 fw-bold"><?= is_numeric($v) ? number_format((float)$v) : e((string)$v) ?></div><div class="text-muted small"><?= e($sub) ?></div></div></div>
  <?php endforeach; ?>
</div>

<?php if ($total): ?>
<div class="row g-3 mb-3">
  <div class="col-lg-4"><div class="panel h-100"><div class="panel-h">Status</div><div class="panel-b"><div class="chart-box"><canvas id="chStatus"></canvas></div></div></div></div>
  <div class="col-lg-8"><div class="panel h-100"><div class="panel-h">What the cases are about <small class="text-muted fw-normal">pending vs resolved</small></div><div class="panel-b"><div class="chart-box"><canvas id="chNature"></canvas></div></div></div></div>
</div>
<div class="row g-3 mb-3">
  <div class="col-lg-7"><div class="panel"><div class="panel-h">By nature of case</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Nature</th><th class="text-end">Cases</th><th class="text-end">Pending</th><th class="text-end">Resolved</th><th class="text-end">Resolved %</th></tr></thead><tbody>
    <?php foreach ($byNature as $n): ?><tr><td><?= e($n['nature']) ?></td><td class="text-end"><?= (int)$n['n'] ?></td><td class="text-end"><?= (int)$n['pending'] ?></td><td class="text-end"><?= (int)$n['resolved'] ?></td><td class="text-end"><?= pct((int)$n['resolved'], (int)$n['n']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div></div>
  <div class="col-lg-5"><div class="panel"><div class="panel-h">By purok of the respondent</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Purok</th><th class="text-end">Cases</th><th class="text-end">Pending</th><th class="text-end">Resolved</th></tr></thead><tbody>
    <?php foreach ($byPurok as $n): ?><tr><td><?= e($n['purok']) ?></td><td class="text-end"><?= (int)$n['n'] ?></td><td class="text-end"><?= (int)$n['pending'] ?></td><td class="text-end"><?= (int)$n['resolved'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div></div>
</div>
<?php endif; ?>

<form method="get" class="row g-2 mb-3">
  <div class="col-md-4"><input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Search case no., names or nature"></div>
  <div class="col-6 col-md-2"><select name="status" class="form-select" onchange="this.form.submit()"><option value="">All statuses</option>
    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>All pending</option><option value="resolved" <?= $status === 'resolved' ? 'selected' : '' ?>>All resolved</option>
    <?php foreach ($statuses as $k => [$l]): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-3"><select name="nature" class="form-select" onchange="this.form.submit()"><option value="">All natures</option>
    <?php foreach ($natures as $nt): ?><option <?= $nature === $nt ? 'selected' : '' ?>><?= e($nt) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><select name="year" class="form-select" onchange="this.form.submit()"><option value="">All years</option>
    <?php foreach ($years as $y): ?><option <?= $year === (int)$y ? 'selected' : '' ?>><?= (int)$y ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-1"><button class="btn btn-outline-primary w-100">Go</button></div>
</form>

<div class="table-responsive"><table class="table table-sm table-hover bg-white align-middle">
<thead><tr><th>Case no.</th><th>Incident</th><th>Nature</th><th>Complainant</th><th>Respondent</th><th>Purok</th><th>Status</th><th>Resolved</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $c): [$lbl, $cls] = $statuses[$c['status']] ?? [$c['status'], 'secondary']; ?>
<tr><td><?= e($c['case_no']) ?></td><td><?= e($c['incident_date']) ?></td><td><?= e($c['nature']) ?></td><td><?= e($c['complainant_name']) ?></td><td><?= e($c['respondent_name']) ?></td>
<td><?= e($c['purok'] ?? '') ?: '—' ?></td><td><span class="badge bg-<?= $cls ?>"><?= e($lbl) ?></span></td><td><?= e($c['resolved_at'] ?? '') ?: '—' ?></td>
<td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="view.php?id=<?= $c['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="9" class="text-center text-muted">No cases found.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div class="text-muted small"><?= $listTotal ? 'Showing ' . ($offset + 1) . '–' . ($offset + count($rows)) . ' of ' . number_format($listTotal) : 'No cases to show' ?></div>
  <?php if ($pages > 1): ?><nav><ul class="pagination pagination-sm mb-0">
    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($keep(['page' => max(1, $page - 1) > 1 ? max(1, $page - 1) : null])) ?>">Previous</a></li>
    <?php $prev = 0; foreach ($show as $n): if ($n - $prev > 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
    <li class="page-item <?= $n === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e($keep(['page' => $n > 1 ? $n : null])) ?>"><?= $n ?></a></li><?php $prev = $n; endforeach; ?>
    <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($keep(['page' => min($pages, $page + 1)])) ?>">Next</a></li>
  </ul></nav><?php endif; ?>
</div>
<?php if ($total): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(() => {
  const css = n => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
  Chart.defaults.font.family = css('--bs-body-font-family'); Chart.defaults.color = css('--muted');
  new Chart(document.getElementById('chStatus'), { type: 'doughnut',
    data: { labels: ['Open', 'Under mediation', 'Escalated', 'Settled', 'Dismissed'],
            datasets: [{ data: <?= json_encode([(int)$sum['s_open'], (int)$sum['s_med'], (int)$sum['s_esc'], (int)$sum['s_set'], (int)$sum['s_dis']]) ?>,
                         backgroundColor: [css('--brick'), css('--mango'), '#14213D', css('--leaf'), '#9AA8B3'], borderWidth: 2 }] },
    options: { maintainAspectRatio: false, cutout: '60%', plugins: { legend: { position: 'bottom' } } } });
  const nat = <?= json_encode(array_slice($byNature, 0, 10)) ?>;
  new Chart(document.getElementById('chNature'), { type: 'bar',
    data: { labels: nat.map(n => n.nature), datasets: [
      { label: 'Pending',  data: nat.map(n => +n.pending),  backgroundColor: css('--mango'), borderRadius: 3 },
      { label: 'Resolved', data: nat.map(n => +n.resolved), backgroundColor: css('--leaf'),  borderRadius: 3 } ] },
    options: { indexAxis: 'y', maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } },
               scales: { x: { stacked: true, ticks: { precision: 0 } }, y: { stacked: true, grid: { display: false } } } } });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
