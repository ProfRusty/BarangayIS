<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_login();

$q        = trim($_GET['q'] ?? '');
$purok    = trim($_GET['purok'] ?? '');
$sector   = $_GET['sector'] ?? '';
$status   = $_GET['status'] ?? '';
$sort     = $_GET['sort'] ?? 'name';
$standing = $_GET['standing'] ?? '';
$layout   = ($_GET['layout'] ?? 'cards') === 'list' ? 'list' : 'cards';

$where = ['r.is_active = 1'];
$p     = [];

if ($q !== '') {
    $where[] = "(r.last_name LIKE :q1 OR r.first_name LIKE :q2 OR r.resident_code LIKE :q3 OR r.contact_no LIKE :q4 OR CONCAT(r.first_name, ' ', r.last_name) LIKE :q5)";
    foreach (['q1', 'q2', 'q3', 'q4', 'q5'] as $k) {
        $p[":$k"] = "%$q%";
    }
}

if ($purok !== '') {
    $where[]    = 'r.purok = :purok';
    $p[':purok'] = $purok;
}

$sectorSql = [
    'senior'      => 'TIMESTAMPDIFF(YEAR,r.birthdate,CURDATE())>=60',
    'pwd'         => 'r.is_pwd=1',
    'solo_parent' => 'r.is_solo_parent=1',
    'fourps'      => 'r.is_4ps=1',
    'indigent'    => 'r.is_indigent=1',
];
if (isset($sectorSql[$sector])) {
    $where[] = $sectorSql[$sector];
}

// Registration status: a profile is "Complete" when it has a photo, a contact number and a household
$complete = "(r.photo IS NOT NULL AND r.photo <> '' AND r.contact_no IS NOT NULL AND r.contact_no <> '' AND r.household_id IS NOT NULL)";
if ($status === 'complete') {
    $where[] = $complete;
} elseif ($status === 'incomplete') {
    $where[] = "NOT $complete";
}

$pendingSql = "EXISTS (SELECT 1 FROM blotter_records b WHERE b.respondent_resident_id = r.id AND b.status IN ('open','mediation','escalated'))";
if ($standing === 'good') {
    $where[] = "NOT $pendingSql";
} elseif ($standing === 'pending') {
    $where[] = $pendingSql;
}

$sorts   = [
    'name'   => 'r.last_name, r.first_name',
    'purok'  => 'r.purok, r.last_name, r.first_name',
    'newest' => 'r.id DESC',
];
$orderBy = $sorts[$sort] ?? $sorts['name'];

/* ---- Pagination: 25 residents per page ---- */
$perPage = 25;
$cnt = db()->prepare('SELECT COUNT(*) FROM residents r WHERE ' . implode(' AND ', $where));
$cnt->execute($p);
$total  = (int)$cnt->fetchColumn();
$pages  = max(1, (int)ceil($total / $perPage));
$page   = min(max(1, (int)($_GET['page'] ?? 1)), $pages);
$offset = ($page - 1) * $perPage;

$sql = "
    SELECT
        r.*,
        h.household_no,
        (
            SELECT COUNT(*)
            FROM blotter_records b
            WHERE b.respondent_resident_id = r.id
              AND b.status IN ('open', 'mediation', 'escalated')
        ) AS pending_cases
    FROM residents r
    LEFT JOIN households h ON h.id = r.household_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY {$orderBy}
    LIMIT :limit OFFSET :offset
";

$st = db()->prepare($sql);
foreach ($p as $key => $value) {
    $st->bindValue($key, $value);
}
$st->bindValue(':limit', $perPage, PDO::PARAM_INT);
$st->bindValue(':offset', $offset, PDO::PARAM_INT);
$st->execute();
$rows = $st->fetchAll();

$keep = fn(array $extra = []) => '?' . http_build_query(array_filter(
    array_merge([
        'q'        => $q,
        'purok'    => $purok,
        'sector'   => $sector,
        'status'   => $status,
        'standing' => $standing,
        'sort'     => $sort !== 'name' ? $sort : '',
        'layout'   => $layout === 'list' ? 'list' : '',
    ], $extra),
    fn($v) => $v !== '' && $v !== null
));
$link = fn(int $n) => $keep(['page' => $n > 1 ? $n : null]);
$show = array_filter([1, $pages, $page - 2, $page - 1, $page, $page + 1, $page + 2], fn($n) => $n >= 1 && $n <= $pages);
$show = array_values(array_unique($show));
sort($show);

$puroks = db()->query('SELECT DISTINCT purok FROM residents ORDER BY purok')->fetchAll(PDO::FETCH_COLUMN);

$title = 'Resident Profiling';
require __DIR__ . '/../../includes/header.php';
?>
<style>
.rcard{display:flex;gap:.9rem;background:#fff;border:1px solid var(--line);border-radius:12px;padding:.9rem;position:relative;height:100%}
.rcard:hover{box-shadow:0 4px 14px rgba(20,33,61,.08);border-color:#C7D3DB}
.rcard .body{min-width:0;flex:1;display:flex;flex-direction:column}
.rcard .name{font-weight:700;line-height:1.25;color:var(--ink);text-decoration:none;padding-right:5.6rem;display:block}
.rcard .meta{font-size:.85rem;color:var(--muted);margin-top:.35rem;line-height:1.5}
.rcard .meta b{color:var(--ink);font-weight:700}
.rcard .pill{position:absolute;top:.8rem;right:.8rem;font-size:.72rem;font-weight:700;border-radius:99px;padding:.1rem .65rem}
.pill.ok{background:#DDF3E6;color:#1E6B45}.pill.warn{background:#FFEFCC;color:#8A5A00}
.rcard .acts{margin-top:auto;padding-top:.6rem;position:relative;z-index:2}
.search-wrap{position:relative}.search-wrap svg{position:absolute;left:.9rem;top:50%;transform:translateY(-50%);color:var(--muted)}
.seg a{padding:.3rem .8rem;font-size:.85rem}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h3 class="mb-0">Resident Profiling <span class="badge bg-secondary fs-6"><?= number_format($total) ?></span></h3>
  <div class="d-flex align-items-center gap-2">
    <div class="btn-group seg" role="group" aria-label="Layout">
      <a class="btn btn-outline-secondary <?= $layout === 'cards' ? 'active' : '' ?>" href="<?= e($keep(['layout' => null, 'page' => null])) ?>">Cards</a>
      <a class="btn btn-outline-secondary <?= $layout === 'list' ? 'active' : '' ?>" href="<?= e($keep(['layout' => 'list', 'page' => null])) ?>">List</a>
    </div>
    <a class="btn btn-primary" href="form.php">+ Add Profile</a>
  </div>
</div>

<form method="get" id="filters" class="mb-3">
  <input type="hidden" name="layout" value="<?= e($layout === 'list' ? 'list' : '') ?>">
  <div class="search-wrap mb-3">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <input type="search" id="q" name="q" value="<?= e($q) ?>" class="form-control form-control-lg ps-5" placeholder="Search by name, Resident ID or phone" autocomplete="off">
  </div>
  <div class="row g-2">
    <div class="col-6 col-md"><label class="form-label small mb-1">Sort by</label>
      <select name="sort" class="form-select" onchange="this.form.submit()">
        <?php foreach (['name' => 'Name (A–Z)', 'purok' => 'Zone / Purok', 'newest' => 'Newest first'] as $k => $v): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md"><label class="form-label small mb-1">Zone / Purok</label>
      <select name="purok" class="form-select" onchange="this.form.submit()"><option value="">All zones</option>
        <?php foreach ($puroks as $pk): ?><option <?= $pk === $purok ? 'selected' : '' ?>><?= e($pk) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md"><label class="form-label small mb-1">Registration status</label>
      <select name="status" class="form-select" onchange="this.form.submit()">
        <?php foreach (['' => 'All profiles', 'complete' => 'Complete', 'incomplete' => 'Incomplete'] as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md"><label class="form-label small mb-1">Sector</label>
      <select name="sector" class="form-select" onchange="this.form.submit()"><option value="">All sectors</option>
        <?php foreach (['senior' => 'Senior Citizen', 'pwd' => 'PWD', 'solo_parent' => 'Solo Parent', 'fourps' => '4Ps', 'indigent' => 'Indigent'] as $k => $v): ?>
          <option value="<?= $k ?>" <?= $k === $sector ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md"><label class="form-label small mb-1">Standing</label>
      <select name="standing" class="form-select" onchange="this.form.submit()">
        <?php foreach (['' => 'All residents', 'good' => 'Good standing', 'pending' => 'Case pending'] as $k => $v): ?><option value="<?= $k ?>" <?= $standing === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
  </div>
</form>

<?php if (!$rows): ?>
  <div class="panel panel-b text-center text-muted">No residents found.</div>
<?php elseif ($layout === 'cards'): ?>
<div class="row g-3 row-cols-1 row-cols-sm-2 row-cols-xxl-3">
<?php foreach ($rows as $r):
    $age = age_of($r['birthdate']);
    $missing = [];
    if (empty($r['photo'])) $missing[] = 'photo';
    if (empty($r['contact_no'])) $missing[] = 'contact number';
    if (empty($r['household_id'])) $missing[] = 'household';
    $ok = !$missing; ?>
  <div class="col"><div class="rcard">
    <?= avatar($r, 92, true) ?>
    <div class="body">
      <a class="name stretched-link" href="view.php?id=<?= $r['id'] ?>"><?= e(full_name($r, true)) ?></a>
      <span class="pill <?= $ok ? 'ok' : 'warn' ?>" title="<?= $ok ? 'Profile is complete' : 'Missing: ' . e(implode(', ', $missing)) ?>"><?= $ok ? 'Complete' : 'Incomplete' ?></span>
      <div class="meta">
        <div><b>ID:</b> <?= e($r['resident_code']) ?><?= $r['is_head'] ? ' &middot; <b>Head of family</b>' : '' ?></div>
        <div><b>Zone:</b> <?= e($r['purok']) ?><?= $r['household_no'] ? ' &middot; ' . e($r['household_no']) : '' ?></div>
        <div><b>Phone:</b> <?= e($r['contact_no']) ?: '—' ?></div>
        <div><b>Age:</b> <?= $age ?> &middot; <?= e($r['sex']) ?> &middot; <?= e($r['civil_status']) ?></div>
        <div><b>Standing:</b> <?php if ((int)($r['pending_cases'] ?? 0) > 0): ?><span style="color:#B8433B;font-weight:700">Case pending</span><?php else: ?><span style="color:#1E6B45;font-weight:700">Good standing</span><?php endif; ?></div>
      </div>
      <div class="mt-2 d-flex flex-wrap gap-1">
        <?php if ($age >= 60) echo '<span class="badge bg-info text-dark">Senior</span>';
              if ($r['is_pwd']) echo '<span class="badge bg-warning text-dark">PWD</span>';
              if ($r['is_solo_parent']) echo '<span class="badge bg-success">Solo Parent</span>';
              if ($r['is_4ps']) echo '<span class="badge bg-primary">4Ps</span>';
              if ($r['is_indigent']) echo '<span class="badge bg-danger">Indigent</span>'; ?>
      </div>
      <div class="acts"><a class="btn btn-sm btn-outline-primary" href="form.php?id=<?= $r['id'] ?>">Edit</a></div>
    </div>
  </div></div>
<?php endforeach; ?>
</div>
<?php else: ?>
<div class="table-responsive"><table class="table table-sm table-hover bg-white align-middle">
<thead><tr><th>ID</th><th>Name</th><th>Age</th><th>Sex</th><th>Zone</th><th>HH #</th><th>Phone</th><th>Standing</th><th>Sectors</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $age = age_of($r['birthdate']); ?>
<tr><td><?= e($r['resident_code']) ?></td><td><div class="d-flex align-items-center gap-2"><?= avatar($r, 36) ?><span><?= e(full_name($r, true)) ?><?= $r['is_head'] ? ' <span class="badge bg-secondary">Head</span>' : '' ?></span></div></td>
<td><?= $age ?></td><td><?= e($r['sex']) ?></td><td><?= e($r['purok']) ?></td><td><?= e($r['household_no']) ?></td><td><?= e($r['contact_no']) ?></td>
<td><?= (int)($r['pending_cases'] ?? 0) > 0 ? '<span class="badge bg-danger">Case pending</span>' : '<span class="badge bg-success">Good</span>' ?></td>
<td><?php if ($age >= 60) echo '<span class="badge bg-info">Senior</span> ';
  if ($r['is_pwd']) echo '<span class="badge bg-warning text-dark">PWD</span> ';
  if ($r['is_solo_parent']) echo '<span class="badge bg-success">Solo Parent</span> ';
  if ($r['is_4ps']) echo '<span class="badge bg-primary">4Ps</span> ';
  if ($r['is_indigent']) echo '<span class="badge bg-danger">Indigent</span>'; ?></td>
<td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="view.php?id=<?= $r['id'] ?>">View</a>
<a class="btn btn-sm btn-outline-primary" href="form.php?id=<?= $r['id'] ?>">Edit</a></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
  <div class="text-muted small"><?= $total ? 'Showing ' . ($offset + 1) . '–' . ($offset + count($rows)) . ' of ' . number_format($total) . ' residents' : 'No residents to show' ?></div>
  <?php if ($pages > 1): ?>
  <nav aria-label="Resident pages"><ul class="pagination pagination-sm mb-0">
    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($link(max(1, $page - 1))) ?>">Previous</a></li>
    <?php $prev = 0; foreach ($show as $n): if ($n - $prev > 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
    <li class="page-item <?= $n === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e($link($n)) ?>"<?= $n === $page ? ' aria-current="page"' : '' ?>><?= $n ?></a></li>
    <?php $prev = $n; endforeach; ?>
    <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($link(min($pages, $page + 1))) ?>">Next</a></li>
  </ul></nav>
  <?php endif; ?>
</div>
<script>
(() => {   // search as you type (waits for a short pause), keeps the cursor in the box
  const q = document.getElementById('q'), form = document.getElementById('filters'); let t;
  q.addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => form.submit(), 600); });
  if (q.value) { q.focus(); q.setSelectionRange(q.value.length, q.value.length); }
})();
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>