<?php
require __DIR__ . '/../../includes/bootstrap.php'; require_login();
$s = db()->prepare('SELECT r.*, h.household_no FROM residents r LEFT JOIN households h ON h.id=r.household_id WHERE r.id=?');
$s->execute([(int)($_GET['id'] ?? 0)]); $r = $s->fetch() ?: redirect('residents/index.php');
$mem = db()->prepare('SELECT * FROM residents WHERE household_id=? AND id<>? AND is_active=1 ORDER BY birthdate');
$mem->execute([$r['household_id'], $r['id']]); $members = $r['household_id'] ? $mem->fetchAll() : [];
$cs = db()->prepare('SELECT id, case_no, nature, status, incident_date, resolved_at FROM blotter_records WHERE respondent_resident_id = ? ORDER BY incident_date DESC');
$cs->execute([$r['id']]); $cases = $cs->fetchAll();
$pendingCases = count(array_filter($cases, fn($c) => case_is_pending($c['status'])));
$title = 'Resident Profile'; require __DIR__ . '/../../includes/header.php';

$residentCode = (string)($r['resident_code'] ?? '');
$fullName = (string)full_name($r);
$barangayName = (string)(config()['barangay']['name'] ?? 'Barangay Information Center');
$standingLabel = $pendingCases ? 'PENDING CASE (' . $pendingCases . ')' : 'GOOD STANDING';
?>

<style>
  .resident-id-card {
    width: 100%;
    max-width: 360px;
    aspect-ratio: 85.6 / 54;
    border: 1.5px solid #0f172a;
    border-radius: 10px;
    background: #ffffff;
    color: #0f172a;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    text-align: left;
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.12);
    margin: 0 auto;
    font-family: 'Segoe UI', Arial, sans-serif;
  }

  .id-card-header {
    background: #0f172a;
    color: #ffffff;
    padding: 5px 10px;
    display: flex;
    align-items: center;
    gap: 8px;
  }

  .id-card-header img {
    width: 24px;
    height: 24px;
    object-fit: contain;
    background: #ffffff;
    border-radius: 50%;
    padding: 1px;
    flex-shrink: 0;
  }

  .id-card-org {
    line-height: 1.1;
  }

  .id-card-org-title {
    font-size: 9.5px;
    font-weight: 700;
    letter-spacing: 0.4px;
    text-transform: uppercase;
  }

  .id-card-org-sub {
    font-size: 8px;
    color: #cbd5e1;
  }

  .id-card-body {
    padding: 7px 10px;
    display: flex;
    gap: 9px;
    align-items: center;
    flex: 1;
  }

  .id-photo-box {
    width: 72px;
    height: 84px;
    border: 1.5px solid #334155;
    border-radius: 6px;
    overflow: hidden;
    background: #f8fafc;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }

  .id-photo-box img,
  .id-photo-box svg {
    width: 100% !important;
    height: 100% !important;
    object-fit: cover;
    border-radius: 0 !important;
  }

  .id-details {
    flex: 1;
    min-width: 0;
    font-size: 9.2px;
    line-height: 1.28;
  }

  .id-name {
    font-size: 11.2px;
    font-weight: 800;
    text-transform: uppercase;
    color: #0f172a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .id-code {
    font-family: Consolas, 'Courier New', monospace;
    font-size: 9.5px;
    font-weight: 700;
    color: #1d4ed8;
    margin-bottom: 2px;
  }

  .id-meta-row {
    color: #334155;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .id-standing {
    display: inline-block;
    margin-top: 3px;
    padding: 1px 6px;
    border-radius: 4px;
    font-size: 7.5px;
    font-weight: 700;
    letter-spacing: 0.3px;
  }

  .id-standing.ok {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #86efac;
  }

  .id-standing.warn {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fca5a5;
  }

  .id-codes-col {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 3px;
    flex-shrink: 0;
  }

  #qr img,
  #qr canvas {
    width: 56px !important;
    height: 56px !important;
    display: block;
  }

  #barcode {
    width: 64px;
    height: 22px;
    display: block;
  }

  .id-card-footer {
    background: #f1f5f9;
    border-top: 1px solid #cbd5e1;
    padding: 3px 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 7.5px;
    color: #475569;
  }

  @media print {
    body * {
      visibility: hidden !important;
    }
    .printable-id-zone,
    .printable-id-zone * {
      visibility: visible !important;
    }
    .printable-id-zone {
      position: fixed !important;
      left: 0 !important;
      top: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
    }
    .resident-id-card {
      width: 85.6mm !important;
      height: 54mm !important;
      max-width: none !important;
      aspect-ratio: auto !important;
      box-shadow: none !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
    .no-print {
      display: none !important;
    }
  }
</style>

<div class="row g-4">
  <div class="col-md-8 no-print"><div class="card shadow-sm"><div class="card-body">
    <div class="d-flex justify-content-between"><h4><?= e(full_name($r)) ?></h4><a href="form.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a></div>
    <table class="table table-sm mb-0">
      <tr><th width="30%">Resident ID</th><td><?= e($r['resident_code']) ?></td></tr>
      <tr><th>Birthdate / Age</th><td><?= e($r['birthdate']) ?> (<?= age_of($r['birthdate']) ?> yrs)</td></tr>
      <tr><th>Sex / Civil status</th><td><?= e($r['sex']) ?> / <?= e($r['civil_status']) ?></td></tr>
      <tr><th>Purok / Household</th><td><?= e($r['purok']) ?> / <?= e($r['household_no']) ?></td></tr>
      <tr><th>Contact / Occupation</th><td><?= e($r['contact_no']) ?> / <?= e($r['occupation']) ?></td></tr>
      <tr><th>Voter</th><td><?= $r['is_voter'] ? 'Yes' : 'No' ?></td></tr>
      <tr><th>Ethnicity / Religion</th><td><?= e($r['ethnicity'] ?? '') ?: '—' ?> / <?= e($r['religion'] ?? '') ?: '—' ?></td></tr>
      <tr><th>Profession</th><td><?= e($r['profession'] ?? '') ?: '—' ?></td></tr>
      <tr><th>Source of income</th><td><?= e($r['income_source'] ?? '') ?: '—' ?><?= !empty($r['has_business']) ? ' &middot; <span class="badge bg-info text-dark">Business owner</span>' : '' ?></td></tr>
      <tr><th>Standing in the barangay</th><td><?= $pendingCases ? '<span class="badge bg-danger">Case pending (' . $pendingCases . ')</span>' : '<span class="badge bg-success">Good standing</span>' ?></td></tr>
    </table>
    <?php if ($cases): ?><h6 class="mt-4">Case record</h6>
    <table class="table table-sm mb-0"><thead><tr><th>Case no.</th><th>Date</th><th>Nature</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($cases as $cs): [$cl, $cc] = case_statuses()[$cs['status']] ?? [$cs['status'], 'secondary']; ?>
      <tr><td><a href="<?= url('cases/view.php?id=' . $cs['id']) ?>"><?= e($cs['case_no']) ?></a></td><td><?= e($cs['incident_date']) ?></td><td><?= e($cs['nature']) ?></td><td><span class="badge bg-<?= $cc ?>"><?= e($cl) ?></span></td></tr>
      <?php endforeach; ?></tbody></table><?php endif; ?>
    <?php if ($members): ?><h6 class="mt-4">Household members</h6><ul class="mb-0">
      <?php foreach ($members as $m): ?><li><a href="view.php?id=<?= $m['id'] ?>"><?= e(full_name($m)) ?></a> (<?= age_of($m['birthdate']) ?>)<?= $m['is_head'] ? ' — Head' : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
  </div></div></div>

  <div class="col-md-4">
    <div class="card shadow-sm text-center">
      <div class="card-body">
        <div class="printable-id-zone">
          <div class="resident-id-card">
            <div class="id-card-header">
              <img src="<?= logo_url() ?>" alt="Barangay seal">
              <div class="id-card-org">
                <div class="id-card-org-title">Resident &amp; Benefit Claim ID</div>
                <div class="id-card-org-sub"><?= e($barangayName) ?></div>
              </div>
            </div>

            <div class="id-card-body">
              <div class="id-photo-box">
                <?= avatar($r, 120, false) ?>
              </div>

              <div class="id-details">
                <div class="id-name"><?= e($fullName) ?></div>
                <div class="id-code"><?= e($residentCode) ?></div>
                <div class="id-meta-row"><strong>Purok:</strong> <?= e($r['purok'] ?? '—') ?> &bull; <strong>HH:</strong> <?= e($r['household_no'] ?? '—') ?></div>
                <div class="id-meta-row"><strong>B-Day:</strong> <?= e($r['birthdate'] ?? '—') ?> (<?= age_of($r['birthdate']) ?>y)</div>
                <div class="id-meta-row"><strong>Sex:</strong> <?= e($r['sex'] ?? '—') ?> &bull; <strong>Voter:</strong> <?= !empty($r['is_voter']) ? 'Yes' : 'No' ?></div>
                <span class="id-standing <?= $pendingCases ? 'warn' : 'ok' ?>"><?= e($standingLabel) ?></span>
              </div>

              <div class="id-codes-col">
                <div id="qr"></div>
                <svg id="barcode"></svg>
              </div>
            </div>

            <div class="id-card-footer">
              <span>Scan / Swipe for Benefit Claim</span>
              <span>BIC Registry</span>
            </div>
          </div>
        </div>

        <button type="button" class="btn btn-sm btn-primary mt-3 no-print" onclick="window.print()">Print Resident ID</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>
  const residentCode = <?= json_encode($residentCode) ?>;
  const qrPayload = JSON.stringify({
    code: residentCode,
    id: <?= (int)$r['id'] ?>,
    purok: <?= json_encode((string)($r['purok'] ?? '')) ?>
  });

  if (residentCode) {
    new QRCode(document.getElementById('qr'), {
      text: qrPayload,
      width: 64,
      height: 64,
      correctLevel: QRCode.CorrectLevel.M
    });

    JsBarcode('#barcode', residentCode, {
      format: 'CODE128',
      displayValue: false,
      margin: 1,
      width: 1.2,
      height: 22
    });
  }
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>