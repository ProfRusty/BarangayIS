<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();

$pdo  = db();
$role = (string)($user['role'] ?? '');
$one  = fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();
$AGE  = 'TIMESTAMPDIFF(YEAR, birthdate, CURDATE())';

/* ---- Population snapshot ---- */
$total      = $one('SELECT COUNT(*) FROM residents WHERE is_active = 1');
$households = $one('SELECT COUNT(*) FROM households');
$voters     = $one('SELECT COUNT(*) FROM residents WHERE is_active = 1 AND is_voter = 1');
$males      = $one("SELECT COUNT(*) FROM residents WHERE is_active = 1 AND sex = 'Male'");
$females    = max(0, $total - $males);

$completeExpr = "(photo IS NOT NULL AND photo <> '' AND contact_no IS NOT NULL AND contact_no <> '' AND household_id IS NOT NULL)";
$completeCnt  = $total > 0 ? $one("SELECT COUNT(*) FROM residents WHERE is_active = 1 AND $completeExpr") : 0;
$completePct  = $total > 0 ? round($completeCnt / $total * 100, 1) : 0.0;

$sectors = [
  'Senior citizens' => ['count' => $one("SELECT COUNT(*) FROM residents WHERE is_active = 1 AND $AGE >= 60"), 'filter' => 'senior'],
  'PWD'             => ['count' => $one('SELECT COUNT(*) FROM residents WHERE is_active = 1 AND is_pwd = 1'), 'filter' => 'pwd'],
  'Solo parents'    => ['count' => $one('SELECT COUNT(*) FROM residents WHERE is_active = 1 AND is_solo_parent = 1'), 'filter' => 'solo_parent'],
  '4Ps members'     => ['count' => $one('SELECT COUNT(*) FROM residents WHERE is_active = 1 AND is_4ps = 1'), 'filter' => 'fourps'],
  'Indigent'        => ['count' => $one('SELECT COUNT(*) FROM residents WHERE is_active = 1 AND is_indigent = 1'), 'filter' => 'indigent'],
];

$byPurok = $pdo->query("SELECT COALESCE(NULLIF(TRIM(purok), ''), 'Unassigned') AS purok, COUNT(*) AS n FROM residents WHERE is_active = 1 GROUP BY purok ORDER BY purok")->fetchAll();

$ageRow = $pdo->query("SELECT
   COALESCE(SUM($AGE < 18), 0) AS a,
   COALESCE(SUM($AGE BETWEEN 18 AND 29), 0) AS b,
   COALESCE(SUM($AGE BETWEEN 30 AND 44), 0) AS c,
   COALESCE(SUM($AGE BETWEEN 45 AND 59), 0) AS d,
   COALESCE(SUM($AGE >= 60), 0) AS e
   FROM residents WHERE is_active = 1")->fetch() ?: [];

$ageGroups = [
  '0–17'  => (int)($ageRow['a'] ?? 0),
  '18–29' => (int)($ageRow['b'] ?? 0),
  '30–44' => (int)($ageRow['c'] ?? 0),
  '45–59' => (int)($ageRow['d'] ?? 0),
  '60+'   => (int)($ageRow['e'] ?? 0),
];

/* ---- Certificate pipeline & drives ---- */
$pending     = $one("SELECT COUNT(*) FROM certificate_requests WHERE status = 'pending_approval'");
$toPay       = $one("SELECT COUNT(*) FROM certificate_requests WHERE status = 'pending_payment'");
$toRelease   = $one("SELECT COUNT(*) FROM certificate_requests WHERE status = 'paid'");
$blotter     = $one("SELECT COUNT(*) FROM blotter_records WHERE status IN ('open', 'mediation', 'escalated')");
$issuedMonth = $one("SELECT COUNT(*) FROM certificate_requests WHERE status = 'released' AND issued_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");

$drives = $pdo->query("SELECT d.*, p.name AS program, p.criteria, p.min_age FROM distribution_drives d JOIN benefit_programs p ON p.id = d.program_id WHERE d.status = 'open' ORDER BY d.drive_date")->fetchAll();
foreach ($drives as &$d) {
    [$cond, $params] = eligibility_condition($d);
    $unit = ($d['claim_basis'] ?? '') === 'household' ? 'COUNT(DISTINCT r.household_id)' : 'COUNT(*)';
    $st = $pdo->prepare("SELECT $unit FROM residents r WHERE r.is_active = 1 AND ($cond)");
    $st->execute($params);
    $d['eligible'] = (int)$st->fetchColumn();

    $c = $pdo->prepare('SELECT COUNT(*) FROM benefit_claims WHERE drive_id = ?');
    $c->execute([(int)$d['id']]);
    $d['claimed'] = (int)$c->fetchColumn();
    $d['pct'] = $d['eligible'] > 0 ? min(100, (int)round($d['claimed'] / $d['eligible'] * 100)) : 0;
}
unset($d);

$attention = [
  ['Certificates waiting for Captain approval', 'The Captain reviews these first.', $pending, $pending ? 'warn' : 'ok', in_array($role, ['captain', 'secretary'], true) ? url('certificates/approvals.php') : null],
  ['Waiting for Treasurer approval (payment)', 'The resident pays at the Treasurer and gets an O.R.', $toPay, $toPay ? 'warn' : 'ok', in_array($role, ['treasurer', 'captain', 'secretary'], true) ? url('payments/pending.php') : null],
  ['Paid, ready to release', 'Print and hand over the certificate.', $toRelease, $toRelease ? 'warn' : 'ok', in_array($role, ['secretary', 'clerk', 'captain'], true) ? url('certificates/requests.php') : null],
  ['Unresolved blotter cases', 'Residents with these cases trigger a warning on clearances.', $blotter, $blotter ? 'bad' : 'ok', $role !== 'treasurer' ? url('cases/index.php?status=pending') : null],
];

/* ---- Collections (Captain, Secretary, Treasurer) ---- */
$fin = null;
$monthly = [];
if (can_view_finance()) {
    $sumBetween = function (string $from, string $to) use ($pdo): float {
        $s = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_date BETWEEN ? AND ?');
        $s->execute([$from, $to]);
        return (float)$s->fetchColumn();
    };
    $y  = (int)date('Y');
    $m  = (int)date('n');
    $qs = intdiv($m - 1, 3) * 3 + 1;
    $fin = [
      'Today'                  => $sumBetween(date('Y-m-d'), date('Y-m-d')),
      'This month'             => $sumBetween(date('Y-m-01'), date('Y-m-t')),
      'This quarter'           => $sumBetween(sprintf('%04d-%02d-01', $y, $qs), date('Y-m-t', mktime(0, 0, 0, $qs + 2, 1, $y))),
      "Year $y"                => $sumBetween("$y-01-01", "$y-12-31"),
      'Accumulated (all time)' => $sumBetween('2000-01-01', '2100-12-31'),
    ];
    $monthly = array_fill(1, 12, 0.0);
    $s = $pdo->prepare('SELECT MONTH(payment_date) AS m, SUM(amount) AS t FROM payments WHERE payment_date BETWEEN ? AND ? GROUP BY MONTH(payment_date)');
    $s->execute(["$y-01-01", "$y-12-31"]);
    foreach ($s->fetchAll() as $x) {
        $monthly[(int)$x['m']] = (float)$x['t'];
    }
}

/* ---- Recent activity ---- */
$phrases = [
  'create.residents'               => 'registered a resident',
  'update.residents'               => 'updated a resident record',
  'claim.benefit_claims'           => 'recorded a benefit claim',
  'request.certificate_requests'   => 'requested a certificate',
  'issue.certificate_requests'     => 'released a certificate',
  'reprint.certificate_requests'   => 'reprinted a certificate',
  'approved.certificate_requests'  => 'approved a certificate',
  'rejected.certificate_requests'  => 'rejected a certificate',
  'payment.certificate_requests'   => 'received a payment',
  'create.distribution_drives'     => 'created a distribution drive',
  'login.users'                    => 'signed in',
];
$recent = $pdo->query("SELECT user_name, action, entity, created_at FROM audit_logs WHERE action <> 'logout' ORDER BY id DESC LIMIT 8")->fetchAll();

$hour  = (int)date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$roles = [
  'captain'   => 'Punong Barangay',
  'secretary' => 'Barangay Secretary',
  'clerk'     => 'Barangay Clerk',
  'treasurer' => 'Barangay Treasurer',
];
$title = 'Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div id="dashboardRoot" data-dashboard-active="true">
<section class="dash-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
  <div>
    <h1><?= e($greet) ?>, <?= e($roles[$role] ?? ($user['full_name'] ?? '')) ?></h1>
    <p class="sub"><?= e((string)(config()['barangay']['name'] ?? '')) ?> &middot; <?= date('l, F j, Y') ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
  <?php if ($role === 'treasurer'): ?>
    <a class="btn btn-mango" href="<?= url('payments/pending.php') ?>">Approve payments</a>
    <a class="btn btn-ghost" href="<?= url('reports/payments.php') ?>">Collection reports</a>
  <?php elseif ($role === 'captain'): ?>
    <a class="btn btn-mango" href="<?= url('certificates/approvals.php') ?>">Review approvals</a>
    <a class="btn btn-ghost" href="<?= url('reports/payments.php') ?>">Collection reports</a>
    <a class="btn btn-ghost" href="<?= url('certificates/new.php') ?>">Issue certificate</a>
  <?php else: ?>
    <a class="btn btn-mango" href="<?= url('residents/form.php') ?>">Register resident</a>
    <a class="btn btn-ghost" href="<?= url('certificates/new.php') ?>">Request certificate</a>
    <a class="btn btn-ghost" href="<?= url('benefits/eligibility.php') ?>">Check claims</a>
  <?php endif; ?>
  </div>
</section>

<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="panel h-100">
      <div class="panel-h">Needs attention</div>
      <?php foreach ($attention as [$label, $sub, $count, $dot, $link]): ?>
        <<?= $link ? 'a href="' . e($link) . '"' : 'div' ?> class="todo">
          <span class="dot dot-<?= e($dot) ?>"></span>
          <div><?= e($label) ?><br><small><?= e($sub) ?></small></div>
          <span class="count"><?= (int)$count ?></span>
        </<?= $link ? 'a' : 'div' ?>>
      <?php endforeach; ?>

      <?php foreach ($drives as $d): ?>
        <a class="todo" href="<?= url('benefits/eligibility.php?drive_id=' . (int)$d['id']) ?>">
          <span class="dot dot-ok"></span>
          <div class="flex-grow-1">
            <?= e((string)($d['title'] ?? '')) ?><br>
            <small><?= e((string)($d['program'] ?? '')) ?> &middot; <?= (int)$d['claimed'] ?> of <?= (int)$d['eligible'] ?> <?= ($d['claim_basis'] ?? '') === 'household' ? 'households' : 'residents' ?> claimed</small>
            <div class="bar" role="progressbar" aria-valuenow="<?= (int)$d['pct'] ?>" aria-valuemin="0" aria-valuemax="100">
              <span style="width:<?= (int)$d['pct'] ?>%"></span>
            </div>
          </div>
          <span class="count"><?= (int)$d['pct'] ?>%</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="panel h-100">
      <div class="panel-h">Barangay at a glance</div>
      <div class="panel-b">
        <dl class="facts">
          <div><dt>Residents</dt><dd><?= number_format($total) ?></dd></div>
          <div><dt>Households</dt><dd><?= number_format($households) ?></dd></div>
          <div><dt>Registered voters</dt><dd><?= number_format($voters) ?></dd></div>
          <div><dt>Certificates released this month</dt><dd><?= (int)$issuedMonth ?></dd></div>
        </dl>

        <?php if ($total > 0): ?>
          <div class="mt-3 small text-muted">Male <?= (int)$males ?> &middot; Female <?= (int)$females ?></div>
          <div class="split" aria-hidden="true">
            <span class="m" style="width:<?= round($males / $total * 100) ?>%"></span>
            <span class="f" style="width:<?= round($females / $total * 100) ?>%"></span>
          </div>

          <div class="mt-3">
            <div class="d-flex justify-content-between small mb-1">
              <span class="text-muted">Complete profiles</span>
              <strong><?= $completePct ?>%</strong>
            </div>
            <div class="bar" role="progressbar" aria-valuenow="<?= $completePct ?>" aria-valuemin="0" aria-valuemax="100">
              <span style="width:<?= $completePct ?>%"></span>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($fin): ?>
<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="panel h-100">
      <div class="panel-h">Collections per month, <?= date('Y') ?></div>
      <div class="panel-b"><div class="chart-box"><canvas id="chPay"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="panel h-100">
      <div class="panel-h">Payments received <a class="small fw-normal" href="<?= url('reports/payments.php') ?>">Full report</a></div>
      <div class="panel-b">
        <dl class="facts">
          <?php foreach ($fin as $label => $amt): ?>
            <div><dt><?= e($label) ?></dt><dd><?= e(peso($amt)) ?></dd></div>
          <?php endforeach; ?>
        </dl>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($total === 0): ?>
<div class="panel panel-b text-center py-5">
  <h5>No residents yet</h5>
  <p class="text-muted mb-3">Register the first resident to start building the masterlist.</p>
  <?php if ($role !== 'treasurer'): ?>
    <a class="btn btn-primary" href="<?= url('residents/form.php') ?>">Register resident</a>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="row g-3 mb-3">
  <div class="col-md-4">
    <div class="panel h-100">
      <div class="panel-h">Residents per purok <small class="text-muted fw-normal">click to filter</small></div>
      <div class="panel-b"><div class="chart-box"><canvas id="chPurok"></canvas></div></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="panel h-100">
      <div class="panel-h">Age groups</div>
      <div class="panel-b"><div class="chart-box"><canvas id="chAge"></canvas></div></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="panel h-100">
      <div class="panel-h">Special sectors <small class="text-muted fw-normal">click to filter</small></div>
      <div class="panel-b"><div class="chart-box"><canvas id="chSector"></canvas></div></div>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="panel">
  <div class="panel-h">Recent activity</div>
  <ul class="activity">
    <?php foreach ($recent as $a): $k = ($a['action'] ?? '') . '.' . ($a['entity'] ?? ''); ?>
      <li>
        <strong><?= e((string)($a['user_name'] ?? 'System')) ?></strong>
        <?= e($phrases[$k] ?? (($a['action'] ?? '') . ' ' . str_replace('_', ' ', (string)($a['entity'] ?? '')))) ?>
        <span class="when"><?= !empty($a['created_at']) ? date('M j, g:i A', strtotime((string)$a['created_at'])) : '' ?></span>
      </li>
    <?php endforeach; ?>
    <?php if (!$recent): ?>
      <li class="text-muted">Nothing has happened yet.</li>
    <?php endif; ?>
  </ul>
</div>
</div>

<script src="<?= url('assets/js/chart.umd.min.js') ?>"></script>
<script>
(() => {
  const dashRoot = document.getElementById('dashboardRoot');
  const charts = new Map();
  let chartsBuilt = false;

  const isDashboardActive = () => {
    if (!dashRoot) return true;
    const style = getComputedStyle(dashRoot);
    const hiddenByClass = dashRoot.classList.contains('d-none') || dashRoot.classList.contains('hidden');
    const hiddenByAttr = dashRoot.hasAttribute('hidden') || dashRoot.getAttribute('aria-hidden') === 'true';
    const inactiveFlag = dashRoot.dataset.dashboardActive === 'false';
    return !hiddenByClass && !hiddenByAttr && !inactiveFlag && style.display !== 'none' && style.visibility !== 'hidden';
  };

  const buildCharts = () => {
    if (typeof Chart === 'undefined' || !isDashboardActive()) return;

    const css = (n) => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
    const totalResidents = <?= (int)$total ?>;

    Chart.defaults.font.family = css('--bs-body-font-family');
    Chart.defaults.color = css('--muted');

    const countTooltip = {
      callbacks: {
        label: (ctx) => {
          const val = Number(ctx.parsed.x ?? ctx.parsed.y ?? 0);
          const pctStr = totalResidents > 0 ? ` (${(val / totalResidents * 100).toFixed(1)}%)` : '';
          return ` ${val.toLocaleString()} residents${pctStr}`;
        }
      }
    };

    const barOpts = (horizontal, onClickFn) => ({
      indexAxis: horizontal ? 'y' : 'x',
      maintainAspectRatio: false,
      onClick: onClickFn,
      plugins: {
        legend: { display: false },
        tooltip: countTooltip
      },
      scales: {
        x: {
          grid: { display: !horizontal },
          ticks: horizontal ? { precision: 0 } : {}
        },
        y: {
          grid: { display: !horizontal },
          ticks: horizontal ? {} : { precision: 0 }
        }
      }
    });

    const mountChart = (id, config) => {
      const el = document.getElementById(id);
      if (!el) return;
      if (charts.has(id)) {
        charts.get(id).resize();
        return;
      }
      charts.set(id, new Chart(el, config));
    };

    const makeBar = (id, labels, data, color, horizontal, onClickFn) => {
      mountChart(id, {
        type: 'bar',
        data: {
          labels,
          datasets: [{
            data,
            backgroundColor: color,
            borderRadius: 4,
            maxBarThickness: 28
          }]
        },
        options: barOpts(horizontal, onClickFn)
      });
    };

    const purokLabels = <?= json_encode(array_column($byPurok, 'purok')) ?>;
    const purokCounts = <?= json_encode(array_map('intval', array_column($byPurok, 'n'))) ?>;
    makeBar('chPurok', purokLabels, purokCounts, css('--sea-2'), true, (_evt, elements) => {
      if (!elements.length) return;
      const pk = purokLabels[elements[0].index];
      if (pk) window.location.href = `<?= url('residents/index.php') ?>?purok=${encodeURIComponent(pk)}`;
    });

    makeBar(
      'chAge',
      <?= json_encode(array_keys($ageGroups)) ?>,
      <?= json_encode(array_values($ageGroups)) ?>,
      css('--sea'),
      false
    );

    const sectorLabels = <?= json_encode(array_keys($sectors)) ?>;
    const sectorCounts = <?= json_encode(array_column($sectors, 'count')) ?>;
    const sectorFilters = <?= json_encode(array_column($sectors, 'filter')) ?>;
    makeBar('chSector', sectorLabels, sectorCounts, css('--mango'), true, (_evt, elements) => {
      if (!elements.length) return;
      const flt = sectorFilters[elements[0].index];
      if (flt) window.location.href = `<?= url('residents/index.php') ?>?sector=${encodeURIComponent(flt)}`;
    });

    const payEl = document.getElementById('chPay');
    if (payEl) {
      const leaf = css('--leaf');
      mountChart('chPay', {
        type: 'line',
        data: {
          labels: ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
          datasets: [{
            data: <?= json_encode(array_values($monthly)) ?>,
            borderColor: leaf,
            backgroundColor: 'rgba(30, 107, 69, 0.12)',
            fill: true,
            tension: 0.3,
            pointRadius: 3,
            pointHoverRadius: 5
          }]
        },
        options: {
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false },
            tooltip: {
              callbacks: {
                label: (ctx) => ' ₱' + Number(ctx.parsed.y ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
              }
            }
          },
          scales: {
            x: { grid: { display: false } },
            y: {
              ticks: {
                callback: (v) => '₱' + Number(v).toLocaleString()
              }
            }
          }
        }
      });
    }

    chartsBuilt = true;
  };

  const ensureChartJsAndInit = () => {
    if (typeof Chart !== 'undefined') {
      buildCharts();
      return;
    }

    const existingCdn = document.querySelector('script[data-chartjs-cdn="1"]');
    if (existingCdn) {
      existingCdn.addEventListener('load', buildCharts, { once: true });
      return;
    }

    const s = document.createElement('script');
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js';
    s.dataset.chartjsCdn = '1';
    s.onload = buildCharts;
    document.head.appendChild(s);
  };

  const triggerActivation = () => {
    if (!chartsBuilt) {
      ensureChartJsAndInit();
    } else if (isDashboardActive()) {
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

  if (dashRoot && typeof MutationObserver !== 'undefined') {
    new MutationObserver(triggerActivation).observe(dashRoot, {
      attributes: true,
      attributeFilter: ['class', 'style', 'hidden', 'aria-hidden', 'data-dashboard-active']
    });
  }
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>