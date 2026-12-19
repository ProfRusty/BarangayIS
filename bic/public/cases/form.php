<?php
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('captain', 'secretary', 'clerk');

$canManage = in_array($user['role'], ['captain', 'secretary'], true);
$pdo       = db();
$id        = (int)($_GET['id'] ?? 0);

$c = [
    'complainant_name'       => '',
    'respondent_resident_id' => '',
    'respondent_name'        => '',
    'incident_date'          => date('Y-m-d'),
    'nature'                 => '',
    'details'                => '',
];
$respLabel = '';

if ($id > 0) {
    if (!$canManage) {
        http_response_code(403);
        exit('Only the Captain or Secretary can edit a case.');
    }

    $s = $pdo->prepare('SELECT * FROM blotter_records WHERE id = ?');
    $s->execute([$id]);
    $found = $s->fetch();
    if (!$found) {
        redirect('cases/index.php');
        exit;
    }
    $c = array_merge($c, $found);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $c['complainant_name']       = mb_substr(trim((string)($_POST['complainant_name'] ?? '')), 0, 150);
    $c['respondent_name']        = mb_substr(trim((string)($_POST['respondent_name'] ?? '')), 0, 150);
    $c['respondent_resident_id'] = (int)($_POST['respondent_resident_id'] ?? 0) ?: '';
    $c['incident_date']          = trim((string)($_POST['incident_date'] ?? ''));
    $c['nature']                 = mb_substr(trim((string)($_POST['nature'] ?? '')), 0, 120);
    $c['details']                = trim((string)($_POST['details'] ?? ''));

    if ($c['respondent_resident_id'] !== '') {
        $rs = $pdo->prepare('SELECT * FROM residents WHERE id = ?');
        $rs->execute([$c['respondent_resident_id']]);
        $res = $rs->fetch();

        if (!$res) {
            $errors[] = 'The selected resident was not found.';
        } elseif ($c['respondent_name'] === '') {
            $c['respondent_name'] = full_name($res);
        }
    }

    $d = DateTime::createFromFormat('Y-m-d', (string)$c['incident_date']);
    if ($c['complainant_name'] === '') {
        $errors[] = "Enter the complainant's name.";
    }
    if ($c['respondent_name'] === '') {
        $errors[] = "Enter the respondent's name or pick a registered resident.";
    }
    if (!$d || $d->format('Y-m-d') !== $c['incident_date'] || $c['incident_date'] > date('Y-m-d')) {
        $errors[] = 'Enter a valid incident date (not in the future).';
    }
    if ($c['nature'] === '') {
        $errors[] = 'Enter the nature of the case.';
    }

    if (!$errors) {
        $rid = $c['respondent_resident_id'] ?: null;

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE blotter_records
                 SET complainant_name = ?, respondent_resident_id = ?, respondent_name = ?, incident_date = ?, nature = ?, details = ?
                 WHERE id = ?'
            )->execute([
                $c['complainant_name'],
                $rid,
                $c['respondent_name'],
                $c['incident_date'],
                $c['nature'],
                $c['details'] !== '' ? $c['details'] : null,
                $id,
            ]);
            audit('update', 'blotter_records', $id, $c['nature']);
        } else {
            $pdo->prepare(
                "INSERT INTO blotter_records
                 (case_no, complainant_name, respondent_resident_id, respondent_name, incident_date, nature, details, status, recorded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'open', ?)"
            )->execute([
                'TMP' . bin2hex(random_bytes(6)),
                $c['complainant_name'],
                $rid,
                $c['respondent_name'],
                $c['incident_date'],
                $c['nature'],
                $c['details'] !== '' ? $c['details'] : null,
                $user['id'],
            ]);

            $id = (int)$pdo->lastInsertId();
            try {
                $pdo->prepare('UPDATE blotter_records SET case_no = ? WHERE id = ?')
                    ->execute([sprintf('BLT-%s-%04d', date('Y'), $id), $id]);
            } catch (PDOException $e) {
                $pdo->prepare('UPDATE blotter_records SET case_no = ? WHERE id = ?')
                    ->execute([sprintf('BLT-%s-%04d-%s', date('Y'), $id, bin2hex(random_bytes(1))), $id]);
            }
            audit('create', 'blotter_records', $id, $c['nature']);
        }

        flash('Case saved.');
        redirect('cases/view.php?id=' . $id);
        exit;
    }
}

if (!empty($c['respondent_resident_id'])) {
    $rs = $pdo->prepare('SELECT first_name, middle_name, last_name, suffix, resident_code FROM residents WHERE id = ?');
    $rs->execute([$c['respondent_resident_id']]);
    if ($x = $rs->fetch()) {
        $respLabel = full_name($x) . ' (' . $x['resident_code'] . ')';
    }
}

$title = $id ? 'Edit case' : 'Add case';
require __DIR__ . '/../../includes/header.php';
?>
<h3 class="mb-3"><?= $id ? 'Edit case' : 'Add a case' ?></h3>

<?php foreach ($errors as $er): ?>
  <div class="alert alert-danger"><?= htmlspecialchars((string)$er, ENT_QUOTES, 'UTF-8') ?></div>
<?php endforeach; ?>

<form method="post" class="panel panel-b">
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-6">
      <label class="form-label">Complainant *</label>
      <input type="text" name="complainant_name" class="form-control" value="<?= htmlspecialchars((string)($c['complainant_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
    </div>

    <div class="col-md-6">
      <label class="form-label">Incident date *</label>
      <input type="date" name="incident_date" class="form-control" value="<?= htmlspecialchars((string)($c['incident_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" max="<?= date('Y-m-d') ?>" required>
    </div>

    <div class="col-md-6">
      <label class="form-label">Respondent: search a registered resident</label>
      <input type="text" id="resp_q" class="form-control" autocomplete="off" data-resident-search data-target="#respondent_id" data-url="<?= url('residents/api_search.php') ?>" placeholder="Start typing a name or Resident ID" value="<?= htmlspecialchars((string)$respLabel, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="respondent_resident_id" id="respondent_id" value="<?= htmlspecialchars((string)($c['respondent_resident_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <div class="form-text">Linking a resident puts the case on their record and shows "Case pending" on their profile and on clearance requests.</div>
    </div>

    <div class="col-md-6">
      <label class="form-label">Respondent name *</label>
      <input type="text" name="respondent_name" id="respondent_name" class="form-control" value="<?= htmlspecialchars((string)($c['respondent_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Filled in when you pick a resident; type it for a non-resident">
    </div>

    <div class="col-md-6">
      <label class="form-label">Nature of the case *</label>
      <input type="text" name="nature" list="dlNature" class="form-control" value="<?= htmlspecialchars((string)($c['nature'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Pick or type, e.g. Noise complaint" required>
      <datalist id="dlNature">
        <?php foreach (case_natures() as $o): ?>
          <option value="<?= htmlspecialchars((string)$o, ENT_QUOTES, 'UTF-8') ?>">
        <?php endforeach; ?>
      </datalist>
      <div class="form-text">Use the same wording each time so the statistics group correctly.</div>
    </div>

    <div class="col-12">
      <label class="form-label">Details</label>
      <textarea name="details" rows="4" class="form-control"><?= htmlspecialchars((string)($c['details'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
    </div>
  </div>

  <div class="mt-4">
    <button type="submit" class="btn btn-primary">Save case</button>
    <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>

<script>
(() => {
  const respQ = document.getElementById('resp_q');
  const respId = document.getElementById('respondent_id');
  const respName = document.getElementById('respondent_name');

  document.addEventListener('resident:selected', (e) => {
    if (respName && e.detail && typeof e.detail.name === 'string') {
      respName.value = e.detail.name;
    }
  });

  if (respQ && respId) {
    respQ.addEventListener('input', () => {
      if (respQ.value.trim() === '') {
        respId.value = '';
      }
    });
  }
})();
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>