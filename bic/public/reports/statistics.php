<?php
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('captain', 'secretary');

$pdo = db();
$pend = "EXISTS (SELECT 1 FROM blotter_records b WHERE b.respondent_resident_id = r.id AND b.status IN ('open','mediation','escalated'))";
$AGE = 'TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE())';

$dims = [
  'ethnicity'     => ['Ethnicity', "COALESCE(NULLIF(TRIM(r.ethnicity), ''), 'Not specified')"],
  'religion'      => ['Religion', "COALESCE(NULLIF(TRIM(r.religion), ''), 'Not specified')"],
  'income_source' => ['Source of income', "COALESCE(NULLIF(TRIM(r.income_source), ''), 'Not specified')"],
  'profession'    => ['Profession', "COALESCE(NULLIF(TRIM(r.profession), ''), 'None / not specified')"],
  'standing'      => ['Standing in the barangay', "IF($pend, 'Case pending', 'Good standing')"],
  'indigency'     => ['Indigency', "IF(r.is_indigent = 1, 'Indigent', 'Not indigent')"],
  'sex'           => ['Sex', "COALESCE(NULLIF(TRIM(r.sex), ''), 'Not specified')"],
  'age_group'     => ['Age group', "CASE WHEN $AGE < 18 THEN '0-17' WHEN $AGE < 30 THEN '18-29' WHEN $AGE < 45 THEN '30-44' WHEN $AGE < 60 THEN '45-59' ELSE '60+' END"],
];

$purok = trim((string)($_GET['purok'] ?? ''));
$view = ($_GET['view'] ?? 'summary') === 'compare' ? 'compare' : 'summary';
$dim = (string)($_GET['dim'] ?? 'ethnicity');
if (!isset($dims[$dim])) {
    $dim = 'ethnicity';
}

$where = 'r.is_active = 1';
$params = [];
if ($purok !== '') {
    $where .= ' AND r.purok = ?';
    $params[] = $purok;
}

$puroks = $pdo->query('SELECT DISTINCT purok FROM residents WHERE is_active = 1 ORDER BY purok')->fetchAll(PDO::FETCH_COLUMN);
$scope = $purok !== '' ? $purok : 'Whole barangay';

$dist = function (string $expr, int $limit = 0) use ($pdo, $where, $params): array {
    $sql = "SELECT $expr AS label, COUNT(*) AS n FROM residents r WHERE $where GROUP BY label ORDER BY n DESC, label";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit;
    }
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return $s->fetchAll();
};

$collapseTop = function (array $rows, int $topN = 4): array {
    if (count($rows) <= $topN) {
        return array_map(fn($r) => ['label' => (string)($r['label'] ?? ''), 'n' => (int)($r['n'] ?? 0)], $rows);
    }
    $kept = array_slice($rows, 0, $topN);
    $otherSum = 0;
    foreach (array_slice($rows, $topN) as $rest) {
        $otherSum += (int)($rest['n'] ?? 0);
    }
    $out = array_map(fn($r) => ['label' => (string)($r['label'] ?? ''), 'n' => (int)($r['n'] ?? 0)], $kept);
    if ($otherSum > 0) {
        $out[] = ['label' => 'Other', 'n' => $otherSum];
    }
    return $out;
};

$tot = $pdo->prepare("SELECT COUNT(*) FROM residents r WHERE $where");
$tot->execute($params);
$total = (int)$tot->fetchColumn();

$ind = [
  'Indigent'                => 'r.is_indigent = 1',
  '4Ps beneficiaries'       => 'r.is_4ps = 1',
  'Persons with disability' => 'r.is_pwd = 1',
  'Solo parents'            => 'r.is_solo_parent = 1',
  'Senior citizens (60+)'   => "$AGE >= 60",
  'Registered voters'       => 'r.is_voter = 1',
  'Business owners'         => 'r.has_business = 1',
  'Professionals'           => "r.profession IS NOT NULL AND TRIM(r.profession) <> ''",
  'With a case pending'     => $pend,
];

$ir = [];
$hh = ['hh' => 0, 'hh_ind' => 0];
$sections = ['ethnicity' => 0, 'religion' => 0, 'income_source' => 0, 'profession' => 10, 'standing' => 0];
$ageChartRows = [];
$sexChartRows = [];
$incomeChartRows = [];

$cells = [];
$colTotals = [];
$rowTotals = [];
$topCols = [];
$hasOther = false;
$chartSeriesKeys = [];
$chartSeriesMatrix = [];

if ($view === 'summary') {
    $cols = [];
    $i = 0;
    foreach ($ind as $cond) {
        $cols[] = "COALESCE(SUM($cond),0) AS c" . $i++;
    }
    $s = $pdo->prepare('SELECT ' . implode(',', $cols) . ", COALESCE(SUM(TRIM(COALESCE(r.ethnicity,'')) <> ''),0) AS eth_ok FROM residents r WHERE $where");
    $s->execute($params);
    $ir = $s->fetch() ?: [];

    $hhStmt = $pdo->prepare("SELECT COUNT(DISTINCT r.household_id) hh, COUNT(DISTINCT CASE WHEN r.is_indigent = 1 THEN r.household_id END) hh_ind FROM residents r WHERE $where AND r.household_id IS NOT NULL");
    $hhStmt->execute($params);
    $hh = $hhStmt->fetch() ?: ['hh' => 0, 'hh_ind' => 0];

    $ageMap = ['0-17' => 0, '18-29' => 0, '30-44' => 0, '45-59' => 0, '60+' => 0];
    foreach ($dist($dims['age_group'][1]) as $r) {
        $lbl = (string)($r['label'] ?? '');
        if (isset($ageMap[$lbl])) {
            $ageMap[$lbl] = (int)$r['n'];
        }
    }
    $ageChartRows = $ageMap;
    $sexChartRows = $collapseTop($dist($dims['sex'][1]), 3);
    $incomeChartRows = $collapseTop($dist($dims['income_source'][1]), 4);
} else {
    $s = $pdo->prepare("SELECT COALESCE(NULLIF(TRIM(r.purok), ''), 'Unassigned') AS purok, {$dims[$dim][1]} AS label, COUNT(*) AS n FROM residents r WHERE r.is_active = 1 GROUP BY purok, label");
    $s->execute();
    foreach ($s->fetchAll() as $x) {
        $pkLabel = (string)($x['purok'] ?? '');
        $valLabel = (string)($x['label'] ?? '');
        $cntVal = (int)($x['n'] ?? 0);
        $cells[$pkLabel][$valLabel] = $cntVal;
        $colTotals[$valLabel] = ($colTotals[$valLabel] ?? 0) + $cntVal;
        $rowTotals[$pkLabel] = ($rowTotals[$pkLabel] ?? 0) + $cntVal;
    }
    arsort($colTotals);
    $topCols = array_slice(array_keys($colTotals), 0, 8);
    $hasOther = count($colTotals) > 8;
    ksort($cells);

    $maxChartCols = 4;
    $chartTop = array_slice(array_keys($colTotals), 0, $maxChartCols);
    $chartHasOther = count($colTotals) > $maxChartCols;
    $chartSeriesKeys = $chartTop;
    if ($chartHasOther) {
        $chartSeriesKeys[] = 'Other';
    }

    foreach ($cells as $pk => $row) {
        $rt = (int)($rowTotals[$pk] ?? 0);
        $shownTop = 0;
        foreach ($chartTop as $cKey) {
            $cntLead = (int)($row[$cKey] ?? 0);
            $shownTop += $cntLead;
            $chartSeriesMatrix[$cKey][$pk] = [
                'count' => $cntLead,
                'total' => $rt,
                'pct'   => $rt > 0 ? round($cntLead / $rt * 100, 1) : 0.0,
            ];
        }
        if ($chartHasOther) {
            $otherCnt = max(0, $rt - $shownTop);
            $chartSeriesMatrix['Other'][$pk] = [
                'count' => $otherCnt,
                'total' => $rt,
                'pct'   => $rt > 0 ? round($otherCnt / $rt * 100, 1) : 0.0,
            ];
        }
    }
}

$rowsHtml = function (array $rows, int $totVal, string $color): void {
    foreach ($rows as $r) {
        $n = (int)($r['n'] ?? 0);
        $w = $totVal > 0 ? round($n / $totVal * 100, 1) : 0;
        echo '<tr><td>' . e((string)($r['label'] ?? '')) . '</td>'
           . '<td class="text-end">' . number_format($n) . '</td>'
           . '<td class="text-end">' . pct($n, $totVal) . '</td>'
           . '<td style="width:38%"><div class="bar"><span style="width:' . $w . '%;background:' . e($color) . '"></span></div></td></tr>';
    }
};

$title = 'Barangay Statistics';
require __DIR__ . '/../../includes/header.php';
?>
<div id="statsRoot" data-stats-active="true">
<div class="d-none d-print-block text-center mb-3"><strong><?= e(strtoupper((string)(config()['barangay']['name'] ?? ''))) ?></strong><br>Barangay Statistics &middot; <?= e($scope) ?> &middot; <?= date('F j, Y') ?></div>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
  <h3 class="mb-0">Barangay statistics <small class="text-muted fs-6"><?= e($scope) ?> &middot; <?= number_format($total) ?> residents</small></h3>
  <button type="button" class="btn btn-outline-secondary" onclick="window.print()">Print</button>
</div>

<form method="get" class="row g-2 mb-3 no-print align-items-end">
  <div class="col-6 col-md-3">
    <label class="form-label small mb-1">Purok / Zone</label>
    <select name="purok" class="form-select" <?= $view === 'summary' ? 'onchange="this.form.submit()"' : 'disabled' ?>>
      <option value="">Whole barangay</option>
      <?php foreach ($puroks as $pk): ?>
        <option value="<?= e((string)$pk) ?>" <?= (string)$pk === $purok ? 'selected' : '' ?>><?= e((string)$pk) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-6 col-md-3">
    <label class="form-label small mb-1">View</label>
    <select name="view" class="form-select" onchange="this.form.submit()">
      <option value="summary" <?= $view === 'summary' ? 'selected' : '' ?>>Summary</option>
      <option value="compare" <?= $view === 'compare' ? 'selected' : '' ?>>Compare puroks</option>
    </select>
  </div>
  <?php if ($view === 'compare'): ?>
    <div class="col-6 col-md-3">
      <label class="form-label small mb-1">Compare by</label>
      <select name="dim" class="form-select" onchange="this.form.submit()">
        <?php foreach ($dims as $k => [$l]): ?>
          <option value="<?= e($k) ?>" <?= $dim === $k ? 'selected' : '' ?>><?= e($l) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>
</form>

<?php if ($view === 'summary'): ?>
  <?php if ($total === 0): ?>
    <div class="panel panel-b text-center text-muted">No residents to count.</div>
  <?php else: ?>
    <?php
      $hhTotal = (int)($hh['hh'] ?? 0);
      $hhInd = (int)($hh['hh_ind'] ?? 0);
      $ethOk = (int)($ir['eth_ok'] ?? 0);
    ?>
    <div class="row g-3 mb-3">
      <?php $i = 0; foreach ($ind as $label => $_): $n = (int)($ir['c' . $i++] ?? 0); ?>
        <div class="col-6 col-md-4 col-xl-3">
          <div class="panel panel-b h-100">
            <div class="text-muted small"><?= e($label) ?></div>
            <div class="d-flex align-items-baseline gap-2">
              <span class="fs-3 fw-bold"><?= number_format($n) ?></span>
              <span class="text-muted"><?= pct($n, $total) ?></span>
            </div>
            <div class="bar"><span style="width:<?= $total > 0 ? round($n / $total * 100, 1) : 0 ?>%"></span></div>
          </div>
        </div>
      <?php endforeach; ?>

      <div class="col-6 col-md-4 col-xl-3">
        <div class="panel panel-b h-100">
          <div class="text-muted small">Indigent households</div>
          <div class="d-flex align-items-baseline gap-2">
            <span class="fs-3 fw-bold"><?= number_format($hhInd) ?></span>
            <span class="text-muted"><?= pct($hhInd, $hhTotal) ?> of <?= number_format($hhTotal) ?> households</span>
          </div>
          <div class="bar"><span style="width:<?= $hhTotal > 0 ? round($hhInd / $hhTotal * 100, 1) : 0 ?>%"></span></div>
        </div>
      </div>
    </div>

    <?php if ($ethOk < $total): ?>
      <div class="alert alert-warning py-2 no-print">
        Ethnicity is recorded for <?= number_format($ethOk) ?> of <?= number_format($total) ?> residents (<?= pct($ethOk, $total) ?>). The percentages below improve as the <em>Background &amp; livelihood</em> fields are filled in on resident profiles.
      </div>
    <?php endif; ?>

    <div class="row g-3 mb-3">
      <div class="col-md-4">
        <div class="panel h-100">
          <div class="panel-h">Residents by age group <small class="text-muted fw-normal">columns</small></div>
          <div class="panel-b"><div class="chart-box" style="height:245px"><canvas id="chStatAge"></canvas></div></div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="panel h-100">
          <div class="panel-h">Residents by sex <small class="text-muted fw-normal">share</small></div>
          <div class="panel-b"><div class="chart-box" style="height:245px"><canvas id="chStatSex"></canvas></div></div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="panel h-100">
          <div class="panel-h">Main income sources <small class="text-muted fw-normal">top 4 + other</small></div>
          <div class="panel-b"><div class="chart-box" style="height:245px"><canvas id="chStatIncome"></canvas></div></div>
        </div>
      </div>
    </div>

    <div class="row g-3">
      <?php
        $colors = [
          'ethnicity'     => 'var(--sea-2)',
          'religion'      => 'var(--mango)',
          'income_source' => 'var(--leaf)',
          'profession'    => 'var(--sea)',
          'standing'      => 'var(--brick)',
        ];
        foreach ($sections as $key => $limit):
          $rows = $dist($dims[$key][1], $limit);
      ?>
        <div class="col-lg-6">
          <div class="panel h-100">
            <div class="panel-h"><?= e($dims[$key][0]) ?><?= $limit > 0 ? ' <small class="text-muted fw-normal">top ' . $limit . '</small>' : '' ?></div>
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead><tr><th><?= e($dims[$key][0]) ?></th><th class="text-end">Residents</th><th class="text-end">%</th><th></th></tr></thead>
                <tbody><?php $rowsHtml($rows, $total, $colors[$key] ?? 'var(--sea)'); ?></tbody>
              </table>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php else: /* ---------- compare puroks ---------- */ ?>
  <?php if (!empty($chartSeriesKeys) && !empty($cells)): ?>
  <div class="panel mb-3">
    <div class="panel-h">
      <?= e($dims[$dim][0]) ?> breakdown per purok
      <small class="text-muted fw-normal">% of each purok's residents &middot; top <?= count($chartSeriesKeys) ?> groups</small>
    </div>
    <div class="panel-b">
      <div class="chart-box" style="height:290px">
        <canvas id="chStatCompare"></canvas>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="panel">
    <div class="panel-h">Share of residents by <?= e(strtolower($dims[$dim][0])) ?>, purok by purok <small class="text-muted fw-normal">each row adds up to 100%</small></div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead>
          <tr>
            <th>Purok</th>
            <th class="text-end">Residents</th>
            <?php foreach ($topCols as $col): ?><th class="text-end"><?= e($col) ?></th><?php endforeach; ?>
            <?php if ($hasOther): ?><th class="text-end">Others</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($cells as $pk => $row): $rt = (int)($rowTotals[$pk] ?? 0); $shown = 0; ?>
            <tr>
              <td><strong><?= e($pk) ?></strong></td>
              <td class="text-end"><?= number_format($rt) ?></td>
              <?php foreach ($topCols as $col): $n = (int)($row[$col] ?? 0); $shown += $n; ?>
                <td class="text-end"><?= $n > 0 ? pct($n, $rt) . ' <span class="text-muted small">(' . $n . ')</span>' : '<span class="text-muted">—</span>' ?></td>
              <?php endforeach; ?>
              <?php if ($hasOther): $o = max(0, $rt - $shown); ?>
                <td class="text-end"><?= $o > 0 ? pct($o, $rt) . ' <span class="text-muted small">(' . $o . ')</span>' : '<span class="text-muted">—</span>' ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <?php $all = array_sum($rowTotals); $shownAll = 0; ?>
          <tr class="fw-bold">
            <td>Whole barangay</td>
            <td class="text-end"><?= number_format($all) ?></td>
            <?php foreach ($topCols as $col): $n = (int)($colTotals[$col] ?? 0); $shownAll += $n; ?>
              <td class="text-end"><?= pct($n, $all) ?> <span class="text-muted small fw-normal">(<?= $n ?>)</span></td>
            <?php endforeach; ?>
            <?php if ($hasOther): $otherAll = max(0, $all - $shownAll); ?>
              <td class="text-end"><?= pct($otherAll, $all) ?> <span class="text-muted small fw-normal">(<?= $otherAll ?>)</span></td>
            <?php endif; ?>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
  <p class="text-muted small mt-2">Shows the eight most common values. Everything else is grouped under "Others".</p>
<?php endif; ?>
</div>

<script src="<?= url('assets/js/chart.umd.min.js') ?>"></script>
<script>
(() => {
  const statsRoot = document.getElementById('statsRoot');
  const charts = new Map();
  let chartsBuilt = false;

  const isStatsActive = () => {
    if (!statsRoot) return true;
    const style = getComputedStyle(statsRoot);
    const hiddenByClass = statsRoot.classList.contains('d-none') || statsRoot.classList.contains('hidden');
    const hiddenByAttr = statsRoot.hasAttribute('hidden') || statsRoot.getAttribute('aria-hidden') === 'true';
    const inactiveFlag = statsRoot.dataset.statsActive === 'false';
    return !hiddenByClass && !hiddenByAttr && !inactiveFlag && style.display !== 'none' && style.visibility !== 'hidden';
  };

  const mountChart = (id, config) => {
    const el = document.getElementById(id);
    if (!el) return;
    if (charts.has(id)) {
      charts.get(id).resize();
      return;
    }
    charts.set(id, new Chart(el, config));
  };

  const buildStatsCharts = () => {
    if (typeof Chart === 'undefined' || !isStatsActive()) return;

    const css = (n) => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
    const totalResidents = <?= (int)$total ?>;

    Chart.defaults.font.family = css('--bs-body-font-family');
    Chart.defaults.color = css('--muted');

    const palette = [
      css('--sea') || '#1D4ED8',
      css('--leaf') || '#1E6B45',
      css('--mango') || '#D97706',
      css('--brick') || '#B8433B',
      '#9CA3AF'
    ];

    const topValueLabels = (mode) => ({
      id: 'topValueLabels',
      afterDatasetsDraw(chart) {
        const { ctx } = chart;
        ctx.save();
        ctx.font = '600 10px ' + Chart.defaults.font.family;
        ctx.fillStyle = css('--ink') || '#111827';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'bottom';

        chart.data.datasets.forEach((dataset, dsIdx) => {
          const meta = chart.getDatasetMeta(dsIdx);
          meta.data.forEach((bar, i) => {
            const rawVal = Number(dataset.data[i] ?? 0);
            if (!rawVal) return;
            let text = '';
            if (mode === 'pct') {
              text = rawVal.toFixed(1) + '%';
            } else {
              const pctStr = totalResidents > 0 ? ` (${Math.round(rawVal / totalResidents * 100)}%)` : '';
              text = `${rawVal.toLocaleString()}${pctStr}`;
            }
            ctx.fillText(text, bar.x, bar.y - 3);
          });
        });
        ctx.restore();
      }
    });

    /* 1. Age Distribution */
    const ageEl = document.getElementById('chStatAge');
    if (ageEl) {
      const ageVals = <?= json_encode(array_values($ageChartRows)) ?>;
      const ageMax = Math.max(1, ...ageVals);
      mountChart('chStatAge', {
        type: 'bar',
        plugins: [topValueLabels('count')],
        data: {
          labels: <?= json_encode(array_keys($ageChartRows)) ?>,
          datasets: [{
            data: ageVals,
            backgroundColor: css('--sea') || '#1D4ED8',
            borderRadius: 4,
            categoryPercentage: 0.88,
            barPercentage: 0.9,
            maxBarThickness: 46
          }]
        },
        options: {
          maintainAspectRatio: false,
          layout: { padding: { top: 20 } },
          plugins: { legend: { display: false }, tooltip: { enabled: false } },
          scales: {
            x: { grid: { display: false } },
            y: {
              beginAtZero: true,
              suggestedMax: Math.ceil(ageMax * 1.18),
              ticks: { precision: 0 }
            }
          }
        }
      });
    }

    /* 2. Sex Ratio */
    const sexEl = document.getElementById('chStatSex');
    if (sexEl) {
      const sexLabels = <?= json_encode(array_column($sexChartRows, 'label')) ?>;
      const sexCounts = <?= json_encode(array_map('intval', array_column($sexChartRows, 'n'))) ?>;
      mountChart('chStatSex', {
        type: 'doughnut',
        data: {
          labels: sexLabels.map((lbl, idx) => {
            const n = sexCounts[idx] ?? 0;
            const p = totalResidents > 0 ? ` — ${n.toLocaleString()} (${(n / totalResidents * 100).toFixed(1)}%)` : ` — ${n}`;
            return lbl + p;
          }),
          datasets: [{
            data: sexCounts,
            backgroundColor: [css('--sea-2') || '#0284C7', css('--brick') || '#B8433B', '#9CA3AF'],
            borderWidth: 2
          }]
        },
        options: {
          maintainAspectRatio: false,
          cutout: '58%',
          plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 12, padding: 10 } }
          }
        }
      });
    }

    /* 3. Main Income Sources */
    const incEl = document.getElementById('chStatIncome');
    if (incEl) {
      const incLabels = <?= json_encode(array_column($incomeChartRows, 'label')) ?>;
      const incVals = <?= json_encode(array_column($incomeChartRows, 'n')) ?>;
      const incMax = Math.max(1, ...incVals);
      mountChart('chStatIncome', {
        type: 'bar',
        plugins: [topValueLabels('count')],
        data: {
          labels: incLabels,
          datasets: [{
            data: incVals,
            backgroundColor: css('--leaf') || '#1E6B45',
            borderRadius: 4,
            categoryPercentage: 0.88,
            barPercentage: 0.9,
            maxBarThickness: 46
          }]
        },
        options: {
          maintainAspectRatio: false,
          layout: { padding: { top: 20 } },
          plugins: { legend: { display: false }, tooltip: { enabled: false } },
          scales: {
            x: {
              grid: { display: false },
              ticks: {
                maxRotation: 25,
                minRotation: 0,
                callback: function(val) {
                  const s = String(this.getLabelForValue(val) ?? '');
                  return s.length > 14 ? s.slice(0, 13) + '…' : s;
                }
              }
            },
            y: {
              beginAtZero: true,
              suggestedMax: Math.ceil(incMax * 1.18),
              ticks: { precision: 0 }
            }
          }
        }
      });
    }

    /* 4. Compare Puroks: Tight bars inside each purok, wider gaps between puroks */
    const cmpEl = document.getElementById('chStatCompare');
    if (cmpEl) {
      const purokLabels = <?= json_encode(array_keys($cells)) ?>;
      const seriesKeys = <?= json_encode($chartSeriesKeys) ?>;
      const seriesMatrix = <?= json_encode($chartSeriesMatrix) ?>;

      let maxPct = 10;
      const datasets = seriesKeys.map((sKey, idx) => {
        const items = purokLabels.map((pk) => {
          const entry = (seriesMatrix[sKey] && seriesMatrix[sKey][pk]) || { count: 0, total: 0, pct: 0 };
          const pVal = Number(entry.pct ?? 0);
          if (pVal > maxPct) maxPct = pVal;
          return entry;
        });

        return {
          label: sKey,
          data: items.map((it) => Number(it.pct ?? 0)),
          rawItems: items,
          backgroundColor: sKey === 'Other' ? '#9CA3AF' : palette[idx % palette.length],
          borderRadius: 3,
          categoryPercentage: 0.58,
          barPercentage: 0.98,
          maxBarThickness: 32
        };
      });

      mountChart('chStatCompare', {
        type: 'bar',
        plugins: [topValueLabels('pct')],
        data: {
          labels: purokLabels,
          datasets
        },
        options: {
          maintainAspectRatio: false,
          layout: { padding: { top: 22 } },
          plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 12, padding: 10 } },
            tooltip: {
              callbacks: {
                label: (ctx) => {
                  const it = (ctx.dataset.rawItems && ctx.dataset.rawItems[ctx.dataIndex]) || { count: 0, total: 0, pct: 0 };
                  return ` ${ctx.dataset.label}: ${Number(it.pct).toFixed(1)}% (${Number(it.count).toLocaleString()} of ${Number(it.total).toLocaleString()})`;
                }
              }
            }
          },
          scales: {
            x: { grid: { display: false } },
            y: {
              beginAtZero: true,
              suggestedMax: Math.min(100, Math.ceil(maxPct * 1.22)),
              ticks: { callback: (v) => v + '%' }
            }
          }
        }
      });
    }

    chartsBuilt = true;
  };

  const ensureChartJsAndInit = () => {
    if (typeof Chart !== 'undefined') {
      buildStatsCharts();
      return;
    }

    const existingCdn = document.querySelector('script[data-chartjs-cdn="1"]');
    if (existingCdn) {
      existingCdn.addEventListener('load', buildStatsCharts, { once: true });
      return;
    }

    const s = document.createElement('script');
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js';
    s.dataset.chartjsCdn = '1';
    s.onload = buildStatsCharts;
    document.head.appendChild(s);
  };

  const triggerActivation = () => {
    if (!chartsBuilt) {
      ensureChartJsAndInit();
    } else if (isStatsActive()) {
      charts.forEach((chart) => chart.resize());
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', triggerActivation, { once: true });
  } else {
    triggerActivation();
  }

  window.addEventListener('pageshow', triggerActivation);
  document.addEventListener('shown.bs.tab', triggerActivation);

  if (statsRoot && typeof MutationObserver !== 'undefined') {
    new MutationObserver(triggerActivation).observe(statsRoot, {
      attributes: true,
      attributeFilter: ['class', 'style', 'hidden', 'aria-hidden', 'data-stats-active']
    });
  }
})();
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>