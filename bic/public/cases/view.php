<?php
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('captain', 'secretary', 'clerk');

$canManage = in_array($user['role'], ['captain', 'secretary'], true);
$pdo       = db();
$statuses  = case_statuses();

$s = $pdo->prepare('SELECT b.*, u.full_name AS recorder FROM blotter_records b LEFT JOIN users u ON u.id = b.recorded_by WHERE b.id = ?');
$s->execute([(int)($_GET['id'] ?? 0)]);
$c = $s->fetch();
if (!$c) {
    redirect('cases/index.php');
    exit;
}

$caseId    = (int)($c['id'] ?? 0);
$caseNo    = (string)($c['case_no'] ?? '');
$caseLabel = $caseNo !== '' ? $caseNo : ('#' . $caseId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canManage) {
        http_response_code(403);
        exit('Only the Captain or Secretary can update a case.');
    }

    $new = (string)($_POST['status'] ?? '');
    if (!isset($statuses[$new])) {
        flash('Choose a status.', 'danger');
        redirect('cases/view.php?id=' . $caseId);
        exit;
    }

    $resolution = mb_substr(trim((string)($_POST['resolution'] ?? '')), 0, 255);
    $resolvedAt = null;

    if (!case_is_pending($new)) {
        $resolvedAt = trim((string)($_POST['resolved_at'] ?? ''));
        $d = DateTime::createFromFormat('Y-m-d', $resolvedAt);
        if (!$d || $d->format('Y-m-d') !== $resolvedAt || $resolvedAt > date('Y-m-d') || $resolvedAt < (string)($c['incident_date'] ?? '')) {
            flash('Enter a resolution date between the incident date and today.', 'danger');
            redirect('cases/view.php?id=' . $caseId);
            exit;
        }
    }

    $pdo->prepare('UPDATE blotter_records SET status = ?, resolved_at = ?, resolution = ? WHERE id = ?')
        ->execute([$new, $resolvedAt, $resolution !== '' ? $resolution : null, $caseId]);

    audit('case_status', 'blotter_records', $caseId, $caseLabel . ': ' . ($c['status'] ?? '') . ' to ' . $new);
    flash('Case updated.');
    redirect('cases/view.php?id=' . $caseId);
    exit;
}

$resident = null;
if (!empty($c['respondent_resident_id'])) {
    $r = $pdo->prepare('SELECT * FROM residents WHERE id = ?');
    $r->execute([(int)$c['respondent_resident_id']]);
    $resident = $r->fetch();
}

$currentStatus = (string)($c['status'] ?? '');
[$lbl, $cls] = $statuses[$currentStatus] ?? [$currentStatus, 'secondary'];
$title = 'Case ' . $caseLabel;

require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h3 class="mb-0">Case <?= e($caseLabel) ?> <span class="badge bg-<?= e($cls) ?> fs-6"><?= e($lbl) ?></span></h3>
  <div>
    <a class="btn btn-outline-secondary" href="index.php">Back to cases</a>
    <?php if ($canManage && $caseId > 0): ?>
      <a class="btn btn-outline-primary" href="form.php?id=<?= $caseId ?>">Edit</a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="panel panel-b">
      <table class="table table-sm mb-0">
        <tr><th width="32%">Nature</th><td><?= e((string)($c['nature'] ?? '')) ?></td></tr>
        <tr><th>Incident date</th><td><?= e((string)($c['incident_date'] ?? '')) ?></td></tr>
        <tr><th>Complainant</th><td><?= e((string)($c['complainant_name'] ?? '')) ?></td></tr>
        <tr>
          <th>Respondent</th>
          <td>
            <?php if ($resident): ?>
              <div class="d-flex align-items-center gap-2">
                <?= avatar($resident, 40) ?>
                <a href="<?= url('residents/view.php?id=' . (int)($resident['id'] ?? 0)) ?>"><?= e(full_name($resident)) ?></a>
                <span class="text-muted small"><?= e((string)($resident['purok'] ?? '')) ?></span>
              </div>
            <?php else: ?>
              <?= e((string)($c['respondent_name'] ?? '')) ?> <span class="text-muted small">(not linked to a resident)</span>
            <?php endif; ?>
          </td>
        </tr>
        <tr><th>Details</th><td><?= nl2br(e((string)($c['details'] ?? ''))) ?: '—' ?></td></tr>
        <tr><th>Recorded by</th><td><?= e((string)($c['recorder'] ?? '')) ?: '—' ?> <span class="text-muted small"><?= e((string)($c['created_at'] ?? '')) ?></span></td></tr>
        <?php if (!case_is_pending($currentStatus)): ?>
          <tr>
            <th>Resolved on</th>
            <td>
              <?= e((string)($c['resolved_at'] ?? '')) ?: '—' ?>
              <?php if (!empty($c['resolved_at']) && !empty($c['incident_date'])): ?>
                <span class="text-muted small">(<?= (int)((strtotime((string)$c['resolved_at']) - strtotime((string)$c['incident_date'])) / 86400) ?> days after the incident)</span>
              <?php endif; ?>
            </td>
          </tr>
          <tr><th>Resolution</th><td><?= e((string)($c['resolution'] ?? '')) ?: '—' ?></td></tr>
        <?php endif; ?>
      </table>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="panel">
      <div class="panel-h">Update status</div>
      <?php if ($canManage): ?>
        <form method="post" class="panel-b">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label">Status</label>
            <select name="status" id="st" class="form-select">
              <?php foreach ($statuses as $k => [$l]): ?>
                <option value="<?= e((string)$k) ?>" <?= $currentStatus === (string)$k ? 'selected' : '' ?>><?= e((string)$l) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Open, under mediation and escalated count as <strong>pending</strong>. Settled and dismissed count as <strong>resolved</strong>.</div>
          </div>

          <div class="mb-3" id="resBox">
            <label class="form-label">Date resolved</label>
            <input type="date" name="resolved_at" class="form-control" value="<?= e((string)($c['resolved_at'] ?? date('Y-m-d'))) ?>" max="<?= date('Y-m-d') ?>" min="<?= e((string)($c['incident_date'] ?? '')) ?>">
          </div>

          <div class="mb-3">
            <label class="form-label">Resolution / remarks</label>
            <input name="resolution" class="form-control" maxlength="255" value="<?= e((string)($c['resolution'] ?? '')) ?>" placeholder="e.g. Settled through mediation, agreed to pay in installments">
          </div>

          <button class="btn btn-primary">Save status</button>
        </form>
        <script>
        (() => {
          const st = document.getElementById('st');
          const box = document.getElementById('resBox');
          if (!st || !box) return;
          const sync = () => {
            box.style.display = ['settled', 'dismissed'].includes(st.value) ? 'block' : 'none';
          };
          st.addEventListener('change', sync);
          sync();
        })();
        </script>
      <?php else: ?>
        <div class="panel-b text-muted">Only the Captain or Secretary can update the status of a case.</div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>