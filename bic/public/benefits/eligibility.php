<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_login();

$pdo = db();
$driveId = (int)($_GET['drive_id'] ?? 0);
$showRaw = (string)($_GET['show'] ?? 'unclaimed');
$filter  = in_array($showRaw, ['unclaimed', 'claimed', 'all'], true) ? $showRaw : 'unclaimed';
$purok   = trim((string)($_GET['purok'] ?? ''));
$scanQuery = trim((string)($_GET['scan_code'] ?? ''));
$reportMode = isset($_GET['report']) && $_GET['report'] === '1';

$drives = $pdo->query(
    "SELECT d.*, p.name AS program, p.criteria, p.min_age
     FROM distribution_drives d
     JOIN benefit_programs p ON p.id = d.program_id
     ORDER BY d.status = 'open' DESC, d.drive_date DESC"
)->fetchAll();

$drive = null;
foreach ($drives as $d) {
    if ((int)$d['id'] === $driveId) {
        $drive = $d;
        break;
    }
}

$rows = [];
$claimedRows = [];
$scanLookupResult = null;

if ($drive) {
    [$cond, $condParams] = eligibility_condition($drive);
    $isHouseholdBasis = (($drive['claim_basis'] ?? 'resident') === 'household');

    // Convert any positional '?' placeholders from eligibility_condition() to named ':elig_p#'
    $namedIdx = 0;
    $namedParams = [];
    $safeCond = preg_replace_callback('/\?/', function () use (&$namedIdx, &$namedParams, $condParams): string {
        $key = ':elig_p' . $namedIdx;
        $namedParams[$key] = $condParams[$namedIdx] ?? null;
        $namedIdx++;
        return $key;
    }, $cond);

    $claimJoinCondition = 'bc.drive_id = :drive AND bc.resident_id = r.id';
    if ($isHouseholdBasis) {
        $claimJoinCondition = 'bc.drive_id = :drive AND (bc.resident_id = r.id OR (r.household_id IS NOT NULL AND bc.household_id IS NOT NULL AND bc.household_id = r.household_id))';
    }

    $baseSelect = "SELECT r.id,
                          r.resident_code,
                          r.first_name,
                          r.middle_name,
                          r.last_name,
                          r.suffix,
                          r.purok,
                          r.birthdate,
                          h.household_no,
                          MIN(bc.claimed_at) AS claimed_at
                   FROM residents r
                   LEFT JOIN households h ON h.id = r.household_id
                   LEFT JOIN benefit_claims bc ON $claimJoinCondition
                   WHERE r.is_active = 1 AND ($safeCond)";

    $params = array_merge($namedParams, [
        ':drive' => $driveId,
    ]);

    if ($purok !== '') {
        $baseSelect .= ' AND r.purok = :purok';
        $params[':purok'] = $purok;
    }

    $groupBy = ' GROUP BY r.id, r.resident_code, r.first_name, r.middle_name, r.last_name, r.suffix, r.purok, r.birthdate, h.household_no';
    $orderLimit = ' ORDER BY r.purok, r.last_name, r.first_name LIMIT 500';

    // Filtered main list
    $sql = $baseSelect . $groupBy;
    if ($filter === 'unclaimed') {
        $sql .= ' HAVING claimed_at IS NULL';
    } elseif ($filter === 'claimed') {
        $sql .= ' HAVING claimed_at IS NOT NULL';
    }
    $sql .= $orderLimit;

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    // Dedicated claimed / beneficiaries list for the report
    $claimedSql = $baseSelect . $groupBy . ' HAVING claimed_at IS NOT NULL' . $orderLimit;
    $cst = $pdo->prepare($claimedSql);
    $cst->execute($params);
    $claimedRows = $cst->fetchAll();

    // Exact ID lookup when a scanned/swiped/typed code is submitted via GET
    if ($scanQuery !== '') {
        $normalizedCode = $scanQuery;
        $decoded = json_decode($scanQuery, true);
        if (is_array($decoded) && !empty($decoded['code'])) {
            $normalizedCode = trim((string)$decoded['code']);
        }

        $lookupSql = $baseSelect . ' AND LOWER(r.resident_code) = LOWER(:scan_code)' . $groupBy . ' LIMIT 1';
        $lookupParams = array_merge($params, [':scan_code' => $normalizedCode]);
        $lst = $pdo->prepare($lookupSql);
        $lst->execute($lookupParams);
        $matched = $lst->fetch();

        if ($matched) {
            $scanLookupResult = ['status' => 'found', 'code' => $normalizedCode, 'resident' => $matched];
        } else {
            // Check if resident_code exists at all (e.g., outside current eligibility/purok/filter)
            $anyRes = $pdo->prepare(
                'SELECT r.id, r.resident_code, r.first_name, r.middle_name, r.last_name, r.suffix, r.purok, r.is_active
                 FROM residents r WHERE LOWER(r.resident_code) = LOWER(?) LIMIT 1'
            );
            $anyRes->execute([$normalizedCode]);
            $exists = $anyRes->fetch();
            $scanLookupResult = [
                'status' => $exists ? 'ineligible_or_filtered' : 'not_found',
                'code' => $normalizedCode,
                'resident' => $exists ?: null
            ];
        }
    }
}

$title = 'Eligibility & Claims';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h3 class="mb-0">Eligibility &amp; Claim Verification</h3>
  <?php if ($drive): ?>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-success"
         href="?drive_id=<?= (int)$driveId ?>&amp;show=<?= urlencode($filter) ?>&amp;purok=<?= urlencode($purok) ?>&amp;report=<?= $reportMode ? '0' : '1' ?>">
        <?= $reportMode ? 'Back to verification list' : 'Claimed / Beneficiaries Report (' . count($claimedRows) . ')' ?>
      </a>
      <?php if ($reportMode): ?>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print report</button>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<form class="row g-2 mb-3" method="get" id="filterForm">
  <div class="col-md-5">
    <select name="drive_id" class="form-select" onchange="this.form.submit()">
      <option value="">— Select a distribution drive —</option>
      <?php foreach ($drives as $d): ?>
        <option value="<?= (int)$d['id'] ?>" <?= (int)$d['id'] === $driveId ? 'selected' : '' ?>>
          <?= e($d['drive_date'] . ' | ' . $d['title'] . ' (' . $d['status'] . ')') ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <select name="show" class="form-select">
      <?php foreach (['unclaimed' => 'Not yet claimed', 'claimed' => 'Already claimed', 'all' => 'All eligible'] as $k => $v): ?>
        <option value="<?= $k ?>" <?= $k === $filter ? 'selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-3">
    <input name="purok" class="form-control" placeholder="Purok (optional)" value="<?= e($purok) ?>">
  </div>
  <div class="col-md-2">
    <button class="btn btn-outline-primary w-100">Apply</button>
  </div>
</form>

<?php if ($drive): ?>
  <?php if (!$reportMode): ?>
    <!-- Swipe / Scan / Type ID Claim Verification Panel -->
    <div class="card shadow-sm mb-3 border-primary-subtle">
      <div class="card-body py-3">
        <div class="row g-2 align-items-end">
          <div class="col-lg-5">
            <label for="idScanInput" class="form-label small fw-semibold mb-1">
              Swipe / Scan Resident ID (QR / Barcode) or Type ID / Name
            </label>
            <div class="input-group">
              <input
                type="text"
                id="idScanInput"
                class="form-control"
                placeholder="Scan ID or type Resident ID / Name..."
                value="<?= e($scanQuery) ?>"
                autocomplete="off"
                autofocus
              >
              <button type="button" class="btn btn-outline-secondary" id="clearScanBtn" title="Clear">Clear</button>
            </div>
          </div>

          <div class="col-lg-4 d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" id="verifyIdBtn">Verify &amp; Locate ID</button>
            <button type="button" class="btn btn-outline-dark" id="toggleQrBtn">Scan QR Camera</button>
          </div>

          <div class="col-lg-3">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" id="autoClaimToggle">
              <label class="form-check-label small" for="autoClaimToggle">
                Auto-submit claim on exact scan
              </label>
            </div>
            <div class="form-text mt-0" style="font-size:0.75rem;">
              USB barcode/swipe scanners work automatically.
            </div>
          </div>
        </div>

        <!-- Collapsible QR Camera Reader -->
        <div id="qrReaderWrap" class="mt-3 d-none">
          <div class="border rounded p-2 bg-light" style="max-width: 380px;">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="small fw-semibold">Point camera at Resident ID QR Code</span>
              <button type="button" class="btn-close btn-sm" id="closeQrBtn" aria-label="Close"></button>
            </div>
            <div id="qr-reader"></div>
          </div>
        </div>

        <!-- Instant Lookup Feedback -->
        <?php if ($scanLookupResult !== null): ?>
          <?php if ($scanLookupResult['status'] === 'found'): ?>
            <?php $mr = $scanLookupResult['resident']; ?>
            <div class="alert <?= $mr['claimed_at'] ? 'alert-warning' : 'alert-success' ?> mt-3 mb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
              <div>
                <strong><?= e($mr['resident_code']) ?></strong> &mdash; <?= e(full_name($mr, true)) ?>
                <span class="small">(Purok: <?= e($mr['purok']) ?>, HH #: <?= e($mr['household_no'] ?? '—') ?>)</span>
                <?php if ($mr['claimed_at']): ?>
                  <div class="small mt-1">Already claimed on <strong><?= e($mr['claimed_at']) ?></strong>.</div>
                <?php else: ?>
                  <div class="small mt-1">Eligible for <strong><?= e($drive['title']) ?></strong>.</div>
                <?php endif; ?>
              </div>
              <?php if (!$mr['claimed_at'] && $drive['status'] === 'open'): ?>
                <form method="post" action="claim.php" id="scannedClaimForm" onsubmit="return confirm('Record claim for <?= e(addslashes(full_name($mr, true))) ?> (<?= e($mr['resident_code']) ?>)?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="drive_id" value="<?= (int)$driveId ?>">
                  <input type="hidden" name="resident_id" value="<?= (int)$mr['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-success">Confirm &amp; Mark Claimed</button>
                </form>
              <?php endif; ?>
            </div>
          <?php elseif ($scanLookupResult['status'] === 'ineligible_or_filtered'): ?>
            <?php $ex = $scanLookupResult['resident']; ?>
            <div class="alert alert-warning mt-3 mb-0">
              ID <strong><?= e($scanLookupResult['code']) ?></strong> belongs to <strong><?= e(full_name($ex, true)) ?></strong>, but is not currently shown under this drive's eligibility rules, status filter (<em><?= e($filter) ?></em>), or Purok filter.
            </div>
          <?php else: ?>
            <div class="alert alert-danger mt-3 mb-0">
              No resident found matching ID <strong><?= e($scanLookupResult['code']) ?></strong>.
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($reportMode): ?>
    <div class="card card-body shadow-sm mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
          <h5 class="mb-1">Beneficiaries / Claimed Report — <?= e($drive['title']) ?></h5>
          <div class="text-muted small">
            Program: <strong><?= e($drive['program']) ?></strong>
            &middot; Drive Date: <strong><?= e($drive['drive_date']) ?></strong>
            &middot; Basis: <strong><?= e($drive['claim_basis']) ?></strong>
            <?php if ($purok !== ''): ?>&middot; Purok: <strong><?= e($purok) ?></strong><?php endif; ?>
          </div>
        </div>
        <span class="badge bg-success fs-6"><?= count($claimedRows) ?> claimed</span>
      </div>

      <?php if (empty($claimedRows)): ?>
        <p class="text-muted mb-0">No residents have claimed under this drive yet<?= $purok !== '' ? ' for purok ' . e($purok) : '' ?>.</p>
      <?php else: ?>
        <table class="table table-sm table-bordered bg-white align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>#</th>
              <th>ID</th>
              <th>Name</th>
              <th>Purok</th>
              <th>HH #</th>
              <th>Age</th>
              <th>Claimed At</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($claimedRows as $idx => $cr): ?>
              <tr>
                <td><?= $idx + 1 ?></td>
                <td><?= e($cr['resident_code']) ?></td>
                <td><?= e(full_name($cr, true)) ?></td>
                <td><?= e($cr['purok']) ?></td>
                <td><?= e($cr['household_no']) ?></td>
                <td><?= age_of($cr['birthdate']) ?></td>
                <td><?= e($cr['claimed_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <p class="text-muted"><?= e($drive['program']) ?> — <span id="visibleCount"><?= count($rows) ?></span> record(s) shown. Basis: <strong><?= e($drive['claim_basis']) ?></strong></p>
    <table class="table table-sm bg-white align-middle" id="claimsTable">
      <thead>
        <tr>
          <th>ID</th>
          <th>Name</th>
          <th>Purok</th>
          <th>HH #</th>
          <th>Age</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <?php $rowFullName = full_name($r, true); ?>
          <tr
            class="claim-row <?= $r['claimed_at'] ? 'table-secondary' : '' ?>"
            data-code="<?= e(strtolower((string)$r['resident_code'])) ?>"
            data-search="<?= e(strtolower((string)$r['resident_code'] . ' ' . $rowFullName . ' ' . (string)$r['purok'] . ' ' . (string)$r['household_no'])) ?>"
          >
            <td class="fw-semibold"><?= e($r['resident_code']) ?></td>
            <td><?= e($rowFullName) ?></td>
            <td><?= e($r['purok']) ?></td>
            <td><?= e($r['household_no']) ?></td>
            <td><?= age_of($r['birthdate']) ?></td>
            <td><?= $r['claimed_at'] ? '<span class="badge bg-secondary">Claimed ' . e($r['claimed_at']) . '</span>' : '<span class="badge bg-success">Eligible</span>' ?></td>
            <td class="text-end">
              <?php if (!$r['claimed_at'] && $drive['status'] === 'open'): ?>
                <form method="post" action="claim.php" class="row-claim-form" onsubmit="return confirm('Record claim for this resident?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="drive_id" value="<?= (int)$driveId ?>">
                  <input type="hidden" name="resident_id" value="<?= (int)$r['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-success">Mark claimed</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
<?php endif; ?>


<?php if ($drive && !$reportMode): ?>
<script src="<?= e(url('assets/js/html5-qrcode.min.js')) ?>"></script>
<!-- <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script> -->
<script>
(() => {
  const scanInput = document.getElementById('idScanInput');
  const clearBtn = document.getElementById('clearScanBtn');
  const verifyBtn = document.getElementById('verifyIdBtn');
  const autoClaimToggle = document.getElementById('autoClaimToggle');
  const toggleQrBtn = document.getElementById('toggleQrBtn');
  const closeQrBtn = document.getElementById('closeQrBtn');
  const qrWrap = document.getElementById('qrReaderWrap');
  const visibleCountEl = document.getElementById('visibleCount');
  const claimRows = Array.from(document.querySelectorAll('#claimsTable tbody tr.claim-row'));

  let html5QrCode = null;
  let qrRunning = false;
  let lastScanTime = 0;

  function extractResidentCode(rawText) {
    const trimmed = (rawText || '').trim();
    if (!trimmed) return '';
    try {
      const parsed = JSON.parse(trimmed);
      if (parsed && typeof parsed === 'object' && parsed.code) {
        return String(parsed.code).trim();
      }
    } catch (_) {
      // Not JSON; treat plain text as resident_code
    }
    return trimmed;
  }

  function filterTable(query) {
    const q = (query || '').trim().toLowerCase();
    let shown = 0;
    claimRows.forEach((tr) => {
      const match = !q || (tr.dataset.search || '').includes(q);
      tr.classList.toggle('d-none', !match);
      if (match) shown++;
    });
    if (visibleCountEl) visibleCountEl.textContent = String(shown);
  }

  function submitExactCodeLookup(rawCode, fromScanner = false) {
    const code = extractResidentCode(rawCode);
    if (!code) return;
    scanInput.value = code;
    filterTable(code);

    const exactRow = claimRows.find((tr) => (tr.dataset.code || '') === code.toLowerCase());
    if (fromScanner && autoClaimToggle && autoClaimToggle.checked && exactRow) {
      const form = exactRow.querySelector('form.row-claim-form');
      if (form) {
        // Bypass confirm() only when user explicitly enabled auto-submit on scan
        form.onsubmit = null;
        form.submit();
        return;
      }
    }

    const url = new URL(window.location.href);
    url.searchParams.set('drive_id', <?= json_encode((string)$driveId) ?>);
    url.searchParams.set('show', <?= json_encode($filter) ?>);
    url.searchParams.set('purok', <?= json_encode($purok) ?>);
    url.searchParams.set('scan_code', code);
    window.location.href = url.toString();
  }

  scanInput.addEventListener('input', () => {
    filterTable(scanInput.value);
  });

  scanInput.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      submitExactCodeLookup(scanInput.value, false);
    }
  });

  verifyBtn.addEventListener('click', () => {
    submitExactCodeLookup(scanInput.value, false);
  });

  clearBtn.addEventListener('click', () => {
    scanInput.value = '';
    filterTable('');
    scanInput.focus();
  });

  async function stopQrScanner() {
    if (html5QrCode && qrRunning) {
      try {
        await html5QrCode.stop();
        html5QrCode.clear();
      } catch (_) {}
    }
    qrRunning = false;
    qrWrap.classList.add('d-none');
  }

  toggleQrBtn.addEventListener('click', async () => {
    if (qrRunning) {
      await stopQrScanner();
      return;
    }
    qrWrap.classList.remove('d-none');
    if (!html5QrCode) {
      html5QrCode = new Html5Qrcode('qr-reader');
    }
    try {
      await html5QrCode.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 220, height: 220 } },
        (decodedText) => {
          const now = Date.now();
          if (now - lastScanTime < 1500) return;
          lastScanTime = now;
          const code = extractResidentCode(decodedText);
          stopQrScanner().then(() => submitExactCodeLookup(code, true));
        },
        () => {}
      );
      qrRunning = true;
    } catch (err) {
      alert('Unable to start camera scanner: ' + (err && err.message ? err.message : err));
      qrWrap.classList.add('d-none');
    }
  });

  closeQrBtn.addEventListener('click', stopQrScanner);

  // Run initial filter if scan_code is present
  if (scanInput.value.trim() !== '') {
    filterTable(scanInput.value);
  }
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>