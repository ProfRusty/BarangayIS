<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_login();
$id = (int)($_GET['id'] ?? 0);
$r = array_fill_keys(['first_name','middle_name','last_name','suffix','birthdate','sex','civil_status','purok','contact_no','occupation','resident_since','household_no','is_head','is_voter','is_pwd','is_solo_parent','is_4ps','is_indigent'], '');
$r['civil_status'] = 'Single'; $r['photo'] = null;
if ($id) {
    $s = db()->prepare('SELECT r.*, h.household_no FROM residents r LEFT JOIN households h ON h.id=r.household_id WHERE r.id=?');
    $s->execute([$id]); $r = $s->fetch() ?: redirect('residents/index.php');
}
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (['first_name','middle_name','last_name','suffix','birthdate','sex','civil_status','purok','contact_no','occupation','resident_since','household_no','ethnicity','religion','income_source','profession'] as $k)
        $r[$k] = trim($_POST[$k] ?? '');
    foreach (['is_head','is_voter','is_pwd','is_solo_parent','is_4ps','is_indigent','has_business'] as $k) $r[$k] = isset($_POST[$k]) ? 1 : 0;

    if ($r['first_name'] === '' || $r['last_name'] === '') $errors[] = 'First and last name are required.';
    $bd = DateTime::createFromFormat('Y-m-d', $r['birthdate']);
    if (!$bd || $bd > new DateTime('today')) $errors[] = 'Enter a valid birthdate.';
    if (!in_array($r['sex'], ['Male','Female'], true)) $errors[] = 'Select sex.';
    if ($r['purok'] === '') $errors[] = 'Purok/Zone is required.';
    $up = $_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($up !== UPLOAD_ERR_NO_FILE && $up !== UPLOAD_ERR_OK) $errors[] = 'The photo could not be uploaded. It may be too large.';

    if (!$errors) {
        $pdo = db(); $pdo->beginTransaction();
        try {
            // Household: find or create by household number
            $hhId = null;
            if ($r['household_no'] !== '') {
                $h = $pdo->prepare('SELECT id FROM households WHERE household_no=?'); $h->execute([$r['household_no']]);
                $hhId = $h->fetchColumn();
                if (!$hhId) {
                    $pdo->prepare('INSERT INTO households (household_no, purok) VALUES (?,?)')->execute([$r['household_no'], $r['purok']]);
                    $hhId = (int)$pdo->lastInsertId();
                }
            }
            $vals = [$r['first_name'], $r['middle_name'] ?: null, $r['last_name'], $r['suffix'] ?: null, $r['birthdate'], $r['sex'],
                     $r['civil_status'], $r['purok'], $hhId ?: null, $r['is_head'], $r['contact_no'] ?: null, $r['occupation'] ?: null,
                     $r['is_voter'], $r['is_pwd'], $r['is_solo_parent'], $r['is_4ps'], $r['is_indigent'], $r['resident_since'] ?: null,
                     $r['ethnicity'] ?: null, $r['religion'] ?: null, $r['income_source'] ?: null, $r['profession'] ?: null, $r['has_business']];
            if ($id) {
                $pdo->prepare('UPDATE residents SET first_name=?,middle_name=?,last_name=?,suffix=?,birthdate=?,sex=?,civil_status=?,purok=?,household_id=?,is_head=?,contact_no=?,occupation=?,is_voter=?,is_pwd=?,is_solo_parent=?,is_4ps=?,is_indigent=?,resident_since=?,ethnicity=?,religion=?,income_source=?,profession=?,has_business=? WHERE id=?')
                    ->execute([...$vals, $id]);
                audit('update', 'residents', $id);
            } else {
                $pdo->prepare('INSERT INTO residents (first_name,middle_name,last_name,suffix,birthdate,sex,civil_status,purok,household_id,is_head,contact_no,occupation,is_voter,is_pwd,is_solo_parent,is_4ps,is_indigent,resident_since,ethnicity,religion,income_source,profession,has_business,resident_code,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([...$vals, 'TMP' . bin2hex(random_bytes(6)), $user['id']]);
                $id = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE residents SET resident_code=? WHERE id=?')->execute([sprintf('BIC-%s-%05d', date('Y'), $id), $id]);
                audit('create', 'residents', $id);
            }
            if ($r['is_head'] && $hhId) $pdo->prepare('UPDATE households SET head_resident_id=? WHERE id=?')->execute([$id, $hhId]);
            $pdo->commit();
            $msg = 'Resident saved.'; $type = 'success';
            try {   // photo is handled after the record is safely saved
                $oldPhoto = $r['photo'] ?? null;
                if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $new = save_resident_photo($_FILES['photo'], $id, $oldPhoto);
                    $pdo->prepare('UPDATE residents SET photo=? WHERE id=?')->execute([$new, $id]);
                } elseif (!empty($_POST['remove_photo']) && $oldPhoto) {
                    delete_resident_photo($oldPhoto);
                    $pdo->prepare('UPDATE residents SET photo=NULL WHERE id=?')->execute([$id]);
                }
            } catch (Throwable $px) { $msg = 'Resident saved, but the photo was not: ' . $px->getMessage(); $type = 'warning'; }
            flash($msg, $type); redirect('residents/view.php?id=' . $id);
        } catch (PDOException $ex) { $pdo->rollBack(); $errors[] = 'Save failed: ' . $ex->getMessage(); }
    }
}
$households = db()->query('SELECT household_no FROM households ORDER BY household_no')->fetchAll(PDO::FETCH_COLUMN);
$title = $id ? 'Edit Resident' : 'Register Resident'; require __DIR__ . '/../../includes/header.php';
$chk = fn($k) => $r[$k] ? 'checked' : '';
?>
<h3 class="mb-3"><?= e($title) ?></h3>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<style>
.photo-frame{width:150px;height:200px;border:2px dashed var(--line);border-radius:8px;background:var(--paper);display:flex;align-items:center;justify-content:center;overflow:hidden;color:var(--muted);text-align:center;font-size:.85rem}
.photo-frame img,.photo-frame video{width:100%;height:100%;object-fit:cover}
</style>
<form method="post" enctype="multipart/form-data" class="card card-body shadow-sm"><?= csrf_field() ?>
<div class="d-flex flex-wrap gap-4 align-items-start mb-4">
  <div class="photo-frame" id="photoFrame">
    <img id="photoPreview" alt="Resident photo"<?= !empty($r['photo']) ? ' src="' . e(url($r['photo'])) . '"' : ' hidden' ?>>
    <video id="camVideo" autoplay playsinline muted hidden></video>
    <span id="photoPlaceholder"<?= !empty($r['photo']) ? ' hidden' : '' ?>>No photo yet</span>
  </div>
  <div>
    <div class="fw-bold mb-2">Resident photo</div>
    <input type="file" name="photo" id="photoInput" accept="image/jpeg,image/png,image/webp" class="d-none">
    <div class="d-flex flex-wrap gap-2">
      <label class="btn btn-outline-primary btn-sm mb-0" for="photoInput">Choose photo</label>
      <button type="button" class="btn btn-outline-primary btn-sm" id="btnCam">Take photo</button>
      <button type="button" class="btn btn-success btn-sm" id="btnSnap" hidden>Capture</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="btnStopCam" hidden>Cancel camera</button>
    </div>
    <div class="form-text">JPG, PNG or WebP, up to 5 MB. A front-facing portrait works best; it is cropped to ID size.</div>
    <?php if (!empty($r['photo'])): ?><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_photo" id="rmPhoto"><label class="form-check-label" for="rmPhoto">Remove current photo</label></div><?php endif; ?>
  </div>
</div>
<div class="row g-3">
  <div class="col-md-3"><label class="form-label">First name *</label><input name="first_name" class="form-control" value="<?= e($r['first_name']) ?>" required></div>
  <div class="col-md-3"><label class="form-label">Middle name</label><input name="middle_name" class="form-control" value="<?= e($r['middle_name']) ?>"></div>
  <div class="col-md-4"><label class="form-label">Last name *</label><input name="last_name" class="form-control" value="<?= e($r['last_name']) ?>" required></div>
  <div class="col-md-2"><label class="form-label">Suffix</label><input name="suffix" class="form-control" value="<?= e($r['suffix']) ?>" placeholder="Jr., III"></div>
  <div class="col-md-3"><label class="form-label">Birthdate *</label><input type="date" name="birthdate" class="form-control" value="<?= e($r['birthdate']) ?>" max="<?= date('Y-m-d') ?>" required></div>
  <div class="col-md-2"><label class="form-label">Sex *</label><select name="sex" class="form-select" required><option value="">--</option>
    <?php foreach (['Male','Female'] as $o): ?><option <?= $r['sex'] === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label">Civil status</label><select name="civil_status" class="form-select">
    <?php foreach (['Single','Married','Widowed','Separated','Annulled'] as $o): ?><option <?= $r['civil_status'] === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label">Purok / Zone *</label><input name="purok" class="form-control" value="<?= e($r['purok']) ?>" required></div>
  <div class="col-md-3"><label class="form-label">Household No.</label><input name="household_no" list="hh" class="form-control" value="<?= e($r['household_no']) ?>">
    <datalist id="hh"><?php foreach ($households as $h): ?><option value="<?= e($h) ?>"><?php endforeach; ?></datalist>
    <div class="form-text">People living together share one number. A family in a different house gets a new number, e.g. HH-0030.</div></div>
  <div class="col-md-3"><label class="form-label">Contact no.</label><input name="contact_no" class="form-control" value="<?= e($r['contact_no']) ?>"></div>
  <div class="col-md-4"><label class="form-label">Occupation</label><input name="occupation" class="form-control" value="<?= e($r['occupation']) ?>"></div>
  <div class="col-md-2"><label class="form-label">Resident since (year)</label><input type="number" name="resident_since" min="1900" max="<?= date('Y') ?>" class="form-control" value="<?= e((string)$r['resident_since']) ?>"></div>
  <div class="col-12"><div class="d-flex flex-wrap gap-4">
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_head" id="c1" <?= $chk('is_head') ?>><label class="form-check-label" for="c1">Head of Family</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_voter" id="c2" <?= $chk('is_voter') ?>><label class="form-check-label" for="c2">Registered Voter</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_pwd" id="c3" <?= $chk('is_pwd') ?>><label class="form-check-label" for="c3">PWD</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_solo_parent" id="c4" <?= $chk('is_solo_parent') ?>><label class="form-check-label" for="c4">Solo Parent</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_4ps" id="c5" <?= $chk('is_4ps') ?>><label class="form-check-label" for="c5">4Ps Beneficiary</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_indigent" id="c6" <?= $chk('is_indigent') ?>><label class="form-check-label" for="c6">Indigent</label></div>
  </div><div class="form-text"><strong>Head of Family:</strong> tick for the person who leads the household (one per household). Senior Citizen status is automatic (age 60+).</div></div>
  <div class="col-12"><hr class="my-1"><div class="fw-bold">Background &amp; livelihood <span class="text-muted fw-normal small">(used for barangay statistics)</span></div></div>
  <div class="col-md-4"><label class="form-label">Ethnicity</label><input name="ethnicity" list="dlEth" class="form-control" value="<?= e($r['ethnicity'] ?? '') ?>" placeholder="e.g. Ilocano">
    <datalist id="dlEth"><?php foreach (ethnicity_options() as $o): ?><option value="<?= e($o) ?>"><?php endforeach; ?></datalist></div>
  <div class="col-md-4"><label class="form-label">Religion</label><input name="religion" list="dlRel" class="form-control" value="<?= e($r['religion'] ?? '') ?>" placeholder="e.g. Roman Catholic">
    <datalist id="dlRel"><?php foreach (religion_options() as $o): ?><option value="<?= e($o) ?>"><?php endforeach; ?></datalist></div>
  <div class="col-md-4"><label class="form-label">Main source of income</label><select name="income_source" class="form-select"><option value="">— Select —</option>
    <?php foreach (income_options() as $o): ?><option <?= ($r['income_source'] ?? '') === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label">Profession</label><input name="profession" list="dlProf" class="form-control" value="<?= e($r['profession'] ?? '') ?>" placeholder="e.g. Teacher, Nurse, Engineer">
    <datalist id="dlProf"><?php foreach (profession_options() as $o): ?><option value="<?= e($o) ?>"><?php endforeach; ?></datalist>
    <div class="form-text">Licensed or skilled profession, if any. Leave blank if none. The Occupation field above is the actual job.</div></div>
  <div class="col-md-6 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="has_business" id="hb" <?= !empty($r['has_business']) ? 'checked' : '' ?>><label class="form-check-label" for="hb">Owns or operates a business</label></div></div>
</div>
<div class="mt-4"><button class="btn btn-primary">Save</button> <a href="index.php" class="btn btn-outline-secondary">Cancel</a></div>
</form>
<script>
(() => {
  const input = document.getElementById('photoInput'), img = document.getElementById('photoPreview'), ph = document.getElementById('photoPlaceholder'),
        video = document.getElementById('camVideo'), btnCam = document.getElementById('btnCam'), btnSnap = document.getElementById('btnSnap'), btnStop = document.getElementById('btnStopCam');
  let stream = null;
  const show = src => { img.src = src; img.hidden = false; ph.hidden = true; };
  input.addEventListener('change', () => { const f = input.files[0]; if (f) show(URL.createObjectURL(f)); });
  function stop() { if (stream) stream.getTracks().forEach(t => t.stop()); stream = null; video.hidden = true; btnSnap.hidden = true; btnStop.hidden = true; btnCam.hidden = false; }
  btnCam.addEventListener('click', async () => {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { alert('This browser cannot use the camera here. Use "Choose photo" instead.'); return; }
    try { stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false }); }
    catch (e) { alert('The camera is not available or permission was denied.'); return; }
    video.srcObject = stream; video.hidden = false; img.hidden = true; ph.hidden = true; btnCam.hidden = true; btnSnap.hidden = false; btnStop.hidden = false;
  });
  btnSnap.addEventListener('click', () => {
    const w = video.videoWidth, h = video.videoHeight; if (!w) return;
    const c = document.createElement('canvas'); c.width = w; c.height = h; c.getContext('2d').drawImage(video, 0, 0, w, h);
    c.toBlob(blob => {
      const dt = new DataTransfer(); dt.items.add(new File([blob], 'camera.jpg', { type: 'image/jpeg' })); input.files = dt.files;
      show(URL.createObjectURL(blob)); stop();
    }, 'image/jpeg', 0.92);
  });
  btnStop.addEventListener('click', () => { stop(); if (img.getAttribute('src')) img.hidden = false; else ph.hidden = false; });
})();
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
