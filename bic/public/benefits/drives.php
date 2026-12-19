<?php
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
$pdo = db();

$programs = $pdo->query('SELECT * FROM benefit_programs WHERE is_active = 1 ORDER BY name')->fetchAll();
$puroks   = $pdo->query("SELECT DISTINCT COALESCE(NULLIF(TRIM(purok), ''), 'Unassigned') AS purok FROM residents WHERE is_active = 1 ORDER BY purok")->fetchAll(PDO::FETCH_COLUMN);

$computeQualified = function (array $program, string $claimBasis, string $purokFilter = '', string $search = '') use ($pdo): array {
    $basis = $claimBasis === 'household' ? 'household' : 'resident';
    $driveCtx = [
        'program_id'  => (int)($program['id'] ?? 0),
        'program'     => (string)($program['name'] ?? ''),
        'criteria'    => (string)($program['criteria'] ?? ''),
        'min_age'     => $program['min_age'] ?? null,
        'claim_basis' => $basis,
    ];

    [$cond, $params] = eligibility_condition($driveCtx);
    $where = "r.is_active = 1 AND ($cond)";

    if ($purokFilter !== '') {
        if ($purokFilter === 'Unassigned') {
            $where .= " AND (r.purok IS NULL OR TRIM(r.purok) = '')";
        } else {
            $where .= " AND r.purok = ?";
            $params[] = $purokFilter;
        }
    }

    $q = trim($search);
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where .= " AND (CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE ? OR COALESCE(NULLIF(TRIM(r.purok), ''), 'Unassigned') LIKE ?)";
        $params[] = $like;
        $params[] = $like;
    }

    $unit = $basis === 'household' ? 'COUNT(DISTINCT r.household_id)' : 'COUNT(*)';
    $countStmt = $pdo->prepare("SELECT $unit FROM residents r WHERE $where");
    $countStmt->execute($params);
    $qualifiedCount = (int)$countStmt->fetchColumn();

    $listStmt = $pdo->prepare(
        "SELECT r.id,
                CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) AS full_name,
                COALESCE(NULLIF(TRIM(r.purok), ''), 'Unassigned') AS purok,
                r.household_id,
                TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) AS age
         FROM residents r
         WHERE $where
         ORDER BY full_name ASC
         LIMIT 200"
    );
    $listStmt->execute($params);
    $rows = $listStmt->fetchAll();

    return [
        'qualified_count' => $qualifiedCount,
        'basis'           => $basis,
        'criteria'        => (string)($program['criteria'] ?? ''),
        'min_age'         => $program['min_age'] ?? null,
        'recipients'      => $rows,
        'list_capped'     => count($rows) < $qualifiedCount,
    ];
};

/* ---- Live AJAX auto-filter endpoint ---- */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'eligible') {
    header('Content-Type: application/json; charset=utf-8');
    $progId = (int)($_GET['program_id'] ?? 0);
    $basis  = (($_GET['claim_basis'] ?? 'resident') === 'household') ? 'household' : 'resident';
    $pkFlt  = trim((string)($_GET['purok'] ?? ''));
    $search = trim((string)($_GET['q'] ?? ''));

    $selectedProg = null;
    foreach ($programs as $p) {
        if ((int)$p['id'] === $progId) {
            $selectedProg = $p;
            break;
        }
    }
    if (!$selectedProg && !empty($programs)) {
        $selectedProg = $programs[0];
    }
    if (!$selectedProg) {
        echo json_encode(['qualified_count' => 0, 'basis' => $basis, 'recipients' => [], 'list_capped' => false]);
        exit;
    }

    echo json_encode($computeQualified($selectedProg, $basis, $pkFlt, $search));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!is_captain()) {
        http_response_code(403);
        exit('Only the Captain can create or close distribution drives.');
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        $programId = (int)($_POST['program_id'] ?? 0);
        $titleVal  = trim((string)($_POST['title'] ?? ''));
        $driveDate = trim((string)($_POST['drive_date'] ?? date('Y-m-d')));
        $basisVal  = (($_POST['claim_basis'] ?? 'resident') === 'household') ? 'household' : 'resident';
        $selectedIds = array_values(array_unique(array_filter(
            array_map('intval', (array)($_POST['selected_recipients'] ?? [])),
            fn(int $id): bool => $id > 0
        )));

        $progRow = null;
        foreach ($programs as $p) {
            if ((int)$p['id'] === $programId) {
                $progRow = $p;
                break;
            }
        }

        if ($progRow && $titleVal !== '') {
            $pdo->prepare('INSERT INTO distribution_drives (program_id,title,drive_date,claim_basis,created_by) VALUES (?,?,?,?,?)')
                ->execute([$programId, $titleVal, $driveDate, $basisVal, $user['id']]);
            $newId = (int)$pdo->lastInsertId();
            $meta = $titleVal . (!empty($selectedIds) ? ' [selected: ' . count($selectedIds) . ']' : '');
            audit('create', 'distribution_drives', $newId, $meta);
        }
    } elseif ($action === 'toggle') {
        $driveId = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE distribution_drives SET status = IF(status='open','closed','open') WHERE id=?")
            ->execute([$driveId]);
        audit('toggle', 'distribution_drives', $driveId);
    }

    redirect('benefits/drives.php');
}

$drives = $pdo->query(
    'SELECT d.*, p.name AS program, p.criteria, p.min_age,
            (SELECT COUNT(*) FROM benefit_claims c WHERE c.drive_id = d.id) AS claims
     FROM distribution_drives d
     JOIN benefit_programs p ON p.id = d.program_id
     ORDER BY d.drive_date DESC, d.id DESC'
)->fetchAll();

$individualDriveCharts = [];

foreach ($drives as &$d) {
    [$cond, $params] = eligibility_condition($d);
    $unit = ($d['claim_basis'] ?? '') === 'household' ? 'COUNT(DISTINCT r.household_id)' : 'COUNT(*)';
    $st = $pdo->prepare("SELECT $unit FROM residents r WHERE r.is_active = 1 AND ($cond)");
    $st->execute($params);
    $qualifiedCnt = (int)$st->fetchColumn();
    $claimedCnt   = (int)($d['claims'] ?? 0);
    $totalPool    = max($qualifiedCnt, $claimedCnt);
    $unclaimedCnt = max(0, $totalPool - $claimedCnt);

    $claimedPct   = $totalPool > 0 ? round($claimedCnt / $totalPool * 100, 1) : 0.0;
    $unclaimedPct = $totalPool > 0 ? round($unclaimedCnt / $totalPool * 100, 1) : 0.0;

    $d['qualified'] = $qualifiedCnt;
    $d['unclaimed'] = $unclaimedCnt;
    $d['claimed_pct'] = $claimedPct;
    $d['unclaimed_pct'] = $unclaimedPct;

    $individualDriveCharts[] = [
        'canvas_id'     => 'chDrive_' . (int)$d['id'],
        'drive_id'      => (int)$d['id'],
        'title'         => (string)($d['title'] ?? ''),
        'program'       => (string)($d['program'] ?? ''),
        'drive_date'    => (string)($d['drive_date'] ?? ''),
        'status'        => (string)($d['status'] ?? ''),
        'claimed'       => $claimedCnt,
        'unclaimed'     => $unclaimedCnt,
        'total'         => $totalPool,
        'claimed_pct'   => $claimedPct,
        'unclaimed_pct' => $unclaimedPct,
    ];
}
unset($d);

$initialProg = $programs[0] ?? null;
$initialAuto = $initialProg ? $computeQualified($initialProg, 'resident', '', '') : [
    'qualified_count' => 0,
    'basis'           => 'resident',
    'criteria'        => '',
    'min_age'         => null,
    'recipients'      => [],
    'list_capped'     => false,
];

$title = 'Distribution Drives';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h3 class="mb-0">Distribution Drives</h3>
  <?php if (is_captain()): ?>
    <button type="button" class="btn btn-primary" id="btnToggleNewDrive" aria-expanded="false" aria-controls="newDriveCollapse">
      + New distribution drive
    </button>
  <?php endif; ?>
</div>

<?php if (is_captain()): ?>
<div class="collapse mb-4" id="newDriveCollapse">
  <form method="post" id="createDriveForm" class="card card-body shadow-sm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small mb-1">Benefit program</label>
        <select name="program_id" id="driveProgram" class="form-select" required>
          <?php foreach ($programs as $p): ?>
            <option value="<?= (int)$p['id'] ?>"
                    data-criteria="<?= e((string)($p['criteria'] ?? '')) ?>"
                    data-min-age="<?= e((string)($p['min_age'] ?? '')) ?>">
              <?= e($p['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small mb-1">Drive title</label>
        <input name="title" class="form-control" placeholder="e.g. Relief Goods – Nov 2026" required>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Drive date</label>
        <input type="date" name="drive_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Claim basis</label>
        <select name="claim_basis" id="driveBasis" class="form-select">
          <option value="resident">1 claim per resident</option>
          <option value="household">1 claim per household</option>
        </select>
      </div>
      <div class="col-md-2">
        <button type="submit" class="btn btn-success w-100">Save drive</button>
      </div>
    </div>

    <!-- Auto-filter & Select Qualified Recipients -->
    <div class="mt-3 pt-3 border-top">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
          <strong class="small text-uppercase text-muted">Qualified recipients</strong>
          <span class="badge bg-primary ms-2" id="qualifiedBadge">
            <?= number_format($initialAuto['qualified_count']) ?> qualified <?= $initialAuto['basis'] === 'household' ? 'households' : 'residents' ?>
          </span>
          <span class="badge bg-secondary ms-1" id="selectedCountBadge">
            <?= count($initialAuto['recipients']) ?> selected
          </span>
          <div class="small text-muted mt-1" id="criteriaHint">
            <?php if (!empty($initialAuto['criteria'])): ?>Criteria: <?= e($initialAuto['criteria']) ?><?php endif; ?>
            <?php if ($initialAuto['min_age'] !== null && $initialAuto['min_age'] !== ''): ?> &middot; Min age: <?= (int)$initialAuto['min_age'] ?><?php endif; ?>
          </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
          <input type="search" id="recipientSearch" class="form-control form-control-sm" style="width:170px;" placeholder="Filter name/purok...">
          <select id="previewPurok" class="form-select form-select-sm" style="width:auto;">
            <option value="">All puroks</option>
            <?php foreach ($puroks as $pk): ?>
              <option value="<?= e((string)$pk) ?>"><?= e((string)$pk) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="button" class="btn btn-sm btn-outline-primary" id="btnSelectAll">Select all</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" id="btnClearAll">Clear</button>
        </div>
      </div>

      <div class="table-responsive" style="max-height:240px;overflow-y:auto;">
        <table class="table table-sm table-bordered table-hover mb-0 bg-white">
          <thead class="table-light">
            <tr>
              <th style="width:36px;" class="text-center">
                <input type="checkbox" id="checkAllRecipients" checked title="Select or deselect all">
              </th>
              <th>Qualified recipient</th>
              <th>Purok</th>
              <th>Age</th>
              <th>Household ID</th>
            </tr>
          </thead>
          <tbody id="qualifiedPreviewBody">
            <?php if (empty($initialAuto['recipients'])): ?>
              <tr><td colspan="5" class="text-center text-muted">No qualified recipients match this program.</td></tr>
            <?php else: ?>
              <?php foreach ($initialAuto['recipients'] as $row): ?>
                <tr>
                  <td class="text-center">
                    <input type="checkbox" class="form-check-input recipient-check" name="selected_recipients[]" value="<?= (int)$row['id'] ?>" checked>
                  </td>
                  <td><?= e((string)($row['full_name'] ?? '')) ?></td>
                  <td><?= e((string)($row['purok'] ?? 'Unassigned')) ?></td>
                  <td><?= (int)($row['age'] ?? 0) ?></td>
                  <td><?= $row['household_id'] !== null ? (int)$row['household_id'] : '<span class="text-muted">—</span>' ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <div class="form-text" id="previewCappedNote">
        <?= !empty($initialAuto['list_capped']) ? 'Showing first 200 matches. Refine purok or search to narrow the selection list.' : '' ?>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>

<?php if (!empty($individualDriveCharts)): ?>
<div class="mb-4">
  <h5 class="mb-2">Individual Drive Breakdown (Claimed vs. Unclaimed %)</h5>
  <div class="row g-3">
    <?php foreach ($individualDriveCharts as $dc): ?>
      <div class="col-12 col-md-6 col-xl-4">
        <div class="card card-body shadow-sm h-100">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
            <div>
              <div class="fw-bold"><?= e($dc['title']) ?></div>
              <div class="small text-muted"><?= e($dc['program']) ?> &middot; <?= e($dc['drive_date']) ?></div>
            </div>
            <span class="badge bg-<?= $dc['status'] === 'open' ? 'success' : 'secondary' ?>"><?= e($dc['status']) ?></span>
          </div>

          <div style="height:175px;position:relative;" class="my-2">
            <canvas id="<?= e($dc['canvas_id']) ?>"></canvas>
          </div>

          <div class="d-flex justify-content-between small pt-2 border-top">
            <span class="text-success fw-semibold">
              Claimed: <?= $dc['claimed_pct'] ?>% (<?= number_format($dc['claimed']) ?>)
            </span>
            <span class="text-secondary fw-semibold">
              Unclaimed: <?= $dc['unclaimed_pct'] ?>% (<?= number_format($dc['unclaimed']) ?>)
            </span>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<table class="table bg-white table-sm align-middle">
  <thead>
    <tr>
      <th>Date</th>
      <th>Drive</th>
      <th>Program</th>
      <th>Basis</th>
      <th>Qualified</th>
      <th>Claims</th>
      <th>Claimed %</th>
      <th>Unclaimed %</th>
      <th>Status</th>
      <th></th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($drives as $d): ?>
      <tr>
        <td><?= e($d['drive_date']) ?></td>
        <td><?= e($d['title']) ?></td>
        <td><?= e($d['program']) ?></td>
        <td><?= e($d['claim_basis']) ?></td>
        <td><?= number_format((int)($d['qualified'] ?? 0)) ?></td>
        <td><?= (int)$d['claims'] ?></td>
        <td><?= number_format((float)($d['claimed_pct'] ?? 0), 1) ?>%</td>
        <td><?= number_format((float)($d['unclaimed_pct'] ?? 0), 1) ?>%</td>
        <td><span class="badge bg-<?= $d['status'] === 'open' ? 'success' : 'secondary' ?>"><?= e($d['status']) ?></span></td>
        <td class="text-end">
          <a class="btn btn-sm btn-outline-primary" href="eligibility.php?drive_id=<?= (int)$d['id'] ?>">Open list</a>
          <?php if (is_captain()): ?>
            <form method="post" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
              <button class="btn btn-sm btn-outline-secondary">Open/Close</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<script src="<?= url('assets/js/chart.umd.min.js') ?>"></script>
<script>
(() => {
  const driveChartsData = <?= json_encode($individualDriveCharts) ?>;

  const piePctPlugin = {
    id: 'individualDrivePiePctPlugin',
    afterDatasetsDraw(chart) {
      const { ctx } = chart;
      const meta = chart.getDatasetMeta(0);
      if (!meta || !meta.data) return;

      const values = chart.data.datasets[0].data.map((n) => Number(n ?? 0));
      const sum = values.reduce((acc, v) => acc + v, 0);
      if (sum <= 0) return;

      ctx.save();
      ctx.font = 'bold 11px sans-serif';
      ctx.fillStyle = '#ffffff';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';

      meta.data.forEach((arc, idx) => {
        const val = values[idx] ?? 0;
        const pct = (val / sum) * 100;
        if (val <= 0 || pct < 6) return;
        const pos = arc.tooltipPosition();
        ctx.fillText(pct.toFixed(1) + '%', pos.x, pos.y);
      });

      ctx.restore();
    }
  };

  const renderAllIndividualDriveCharts = () => {
    if (!Array.isArray(driveChartsData) || typeof Chart === 'undefined') return;

    driveChartsData.forEach((item) => {
      const el = document.getElementById(item.canvas_id);
      if (!el) return;

      const existing = Chart.getChart(el);
      if (existing) existing.destroy();

      const claimedVal = Number(item.claimed ?? 0);
      const unclaimedVal = Number(item.unclaimed ?? 0);
      const totalVal = claimedVal + unclaimedVal;

      const fmtPct = (v) => (totalVal > 0 ? ((v / totalVal) * 100).toFixed(1) + '%' : '0.0%');

      new Chart(el, {
        type: 'pie',
        plugins: [piePctPlugin],
        data: {
          labels: [
            `Claimed (${fmtPct(claimedVal)})`,
            `Unclaimed (${fmtPct(unclaimedVal)})`
          ],
          datasets: [{
            data: [claimedVal, unclaimedVal],
            backgroundColor: ['#198754', '#adb5bd'],
            borderWidth: 2
          }]
        },
        options: {
          maintainAspectRatio: false,
          plugins: {
            legend: {
              position: 'bottom',
              labels: { boxWidth: 12, padding: 8, font: { size: 11 } }
            },
            tooltip: {
              callbacks: {
                label: (ctx) => {
                  const val = Number(ctx.parsed ?? 0);
                  return ` ${val.toLocaleString()} (${fmtPct(val)})`;
                }
              }
            }
          }
        }
      });
    });
  };

  const ensureAndRenderCharts = () => {
    if (typeof Chart !== 'undefined') {
      renderAllIndividualDriveCharts();
      return;
    }
    const existingCdn = document.querySelector('script[data-chartjs-cdn="1"]');
    if (existingCdn) {
      existingCdn.addEventListener('load', renderAllIndividualDriveCharts, { once: true });
      return;
    }
    const s = document.createElement('script');
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js';
    s.dataset.chartjsCdn = '1';
    s.onload = renderAllIndividualDriveCharts;
    document.head.appendChild(s);
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', ensureAndRenderCharts, { once: true });
  } else {
    ensureAndRenderCharts();
  }
  window.addEventListener('pageshow', ensureAndRenderCharts);
})();
</script>

<?php if (is_captain()): ?>
<script>
(() => {
  const toggleBtn = document.getElementById('btnToggleNewDrive');
  const collapseEl = document.getElementById('newDriveCollapse');
  const progSel = document.getElementById('driveProgram');
  const basisSel = document.getElementById('driveBasis');
  const purokSel = document.getElementById('previewPurok');
  const searchInp = document.getElementById('recipientSearch');
  const badgeEl = document.getElementById('qualifiedBadge');
  const selBadgeEl = document.getElementById('selectedCountBadge');
  const hintEl = document.getElementById('criteriaHint');
  const tbodyEl = document.getElementById('qualifiedPreviewBody');
  const noteEl = document.getElementById('previewCappedNote');
  const checkAllBox = document.getElementById('checkAllRecipients');
  const btnSelectAll = document.getElementById('btnSelectAll');
  const btnClearAll = document.getElementById('btnClearAll');

  if (toggleBtn && collapseEl) {
    toggleBtn.addEventListener('click', () => {
      if (typeof bootstrap !== 'undefined' && bootstrap.Collapse) {
        bootstrap.Collapse.getOrCreateInstance(collapseEl).toggle();
      } else {
        collapseEl.classList.toggle('show');
      }
      const isShown = collapseEl.classList.contains('show');
      toggleBtn.setAttribute('aria-expanded', isShown ? 'true' : 'false');
    });
  }

  if (!progSel || !basisSel || !tbodyEl) return;

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (m) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[m]));

  const updateSelectedCount = () => {
    const boxes = Array.from(tbodyEl.querySelectorAll('.recipient-check'));
    const checkedCount = boxes.filter((b) => b.checked).length;
    if (selBadgeEl) selBadgeEl.textContent = `${checkedCount.toLocaleString()} selected`;
    if (checkAllBox) {
      checkAllBox.checked = boxes.length > 0 && checkedCount === boxes.length;
      checkAllBox.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
    }
  };

  const setAllChecks = (state) => {
    tbodyEl.querySelectorAll('.recipient-check').forEach((b) => { b.checked = state; });
    updateSelectedCount();
  };

  const refreshAutoFilter = async () => {
    const opt = progSel.options[progSel.selectedIndex];
    const crit = opt?.dataset?.criteria || '';
    const minAge = opt?.dataset?.minAge || '';
    const parts = [];
    if (crit) parts.push('Criteria: ' + crit);
    if (minAge !== '') parts.push('Min age: ' + minAge);
    if (hintEl) hintEl.textContent = parts.join(' · ');

    const params = new URLSearchParams({
      ajax: 'eligible',
      program_id: progSel.value,
      claim_basis: basisSel.value,
      purok: purokSel ? purokSel.value : '',
      q: searchInp ? searchInp.value.trim() : ''
    });

    try {
      const res = await fetch('drives.php?' + params.toString(), { credentials: 'same-origin' });
      if (!res.ok) return;
      const data = await res.json();

      const unitLabel = data.basis === 'household' ? 'households' : 'residents';
      if (badgeEl) {
        badgeEl.textContent = `${Number(data.qualified_count || 0).toLocaleString()} qualified ${unitLabel}`;
      }

      const rows = Array.isArray(data.recipients) ? data.recipients : [];
      if (!rows.length) {
        tbodyEl.innerHTML = '<tr><td colspan="5" class="text-center text-muted">No qualified recipients match this filter.</td></tr>';
      } else {
        tbodyEl.innerHTML = rows.map((r) => `
          <tr>
            <td class="text-center">
              <input type="checkbox" class="form-check-input recipient-check" name="selected_recipients[]" value="${Number(r.id)}" checked>
            </td>
            <td>${esc(r.full_name)}</td>
            <td>${esc(r.purok || 'Unassigned')}</td>
            <td>${Number(r.age || 0)}</td>
            <td>${r.household_id !== null && r.household_id !== undefined ? Number(r.household_id) : '<span class="text-muted">—</span>'}</td>
          </tr>
        `).join('');
      }

      if (noteEl) {
        noteEl.textContent = data.list_capped
          ? 'Showing first 200 matches. Refine purok or search to narrow the selection list.'
          : '';
      }

      updateSelectedCount();
    } catch (_err) {
      // Ignore transient network errors
    }
  };

  progSel.addEventListener('change', refreshAutoFilter);
  basisSel.addEventListener('change', refreshAutoFilter);
  if (purokSel) purokSel.addEventListener('change', refreshAutoFilter);
  if (searchInp) searchInp.addEventListener('input', refreshAutoFilter);

  tbodyEl.addEventListener('change', (e) => {
    if (e.target && e.target.classList.contains('recipient-check')) {
      updateSelectedCount();
    }
  });

  if (checkAllBox) {
    checkAllBox.addEventListener('change', () => setAllChecks(checkAllBox.checked));
  }
  if (btnSelectAll) {
    btnSelectAll.addEventListener('click', () => setAllChecks(true));
  }
  if (btnClearAll) {
    btnClearAll.addEventListener('click', () => setAllChecks(false));
  }

  updateSelectedCount();
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
