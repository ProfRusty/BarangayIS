<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_role('captain', 'secretary');
$canEdit = in_array($user['role'], ['captain', 'secretary'], true); $b = config()['barangay'];
$clean = fn($v) => preg_match('/\[.*\]/', (string)$v) ? '' : (string)$v;      // hide the "[Name]" placeholders from config.php
$cur = ['brgy_name' => $clean($b['name'] ?? ''), 'brgy_municipality' => $clean($b['municipality'] ?? ''), 'brgy_province' => $clean($b['province'] ?? ''),
        'brgy_address' => $clean($b['address'] ?? ''), 'brgy_captain' => $clean($b['captain'] ?? ''), 'brgy_secretary' => $clean($b['secretary'] ?? '')];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canEdit) { http_response_code(403); exit('Only the Captain or Secretary can change the setup.'); }
    foreach ($cur as $k => $_) $cur[$k] = mb_substr(trim($_POST[$k] ?? ''), 0, $k === 'brgy_address' ? 255 : 120);
    foreach (['brgy_name' => 'the barangay name', 'brgy_municipality' => 'the municipality or city', 'brgy_province' => 'the province', 'brgy_captain' => 'the name of the Punong Barangay (printed on certificates)'] as $k => $label)
        if ($cur[$k] === '') $errors[] = "Enter $label.";
    $upErr = $_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($upErr !== UPLOAD_ERR_NO_FILE && $upErr !== UPLOAD_ERR_OK) $errors[] = 'The logo could not be uploaded. It may be too large.';
    if (!$errors) {
        try {
            $oldLogo = $b['logo'] ?? null; $newLogo = null; $logoChanged = false;
            if ($upErr === UPLOAD_ERR_OK) { $newLogo = save_logo($_FILES['logo'], $oldLogo); $logoChanged = true; }
            elseif (!empty($_POST['reset_logo']) && $oldLogo) { delete_branding_file($oldLogo); $logoChanged = true; }
            foreach ($cur as $k => $v) save_setting($k, $v, $user['id']);
            if ($logoChanged) save_setting('brgy_logo', $newLogo, $user['id']);
            audit('update', 'settings', null, 'Barangay profile' . ($logoChanged ? ' and logo' : ''));
            flash('Setup saved.'); redirect('setup/index.php');
        } catch (Throwable $ex) {
            $errors[] = $ex->getCode() === '42S02' ? 'Run database/migration_04_settings.sql in phpMyAdmin first, then try again.' : 'Could not save: ' . $ex->getMessage();
        }
    }
}
$title = 'Barangay profile'; require __DIR__ . '/../../includes/header.php';
$v = fn($k) => e($cur[$k]);
?>
<h3 class="mb-3">Barangay profile</h3>
<?php if (!$canEdit): ?><div class="alert alert-info">View only.</div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<div class="row g-4">
  <div class="col-lg-7">
    <form method="post" enctype="multipart/form-data" class="panel"><?= csrf_field() ?>
    <fieldset <?= $canEdit ? '' : 'disabled' ?>>
      <div class="panel-h">Barangay information</div>
      <div class="panel-b"><div class="row g-3">
        <div class="col-12"><label class="form-label">Barangay name *</label><input name="brgy_name" class="form-control" value="<?= $v('brgy_name') ?>" placeholder="e.g. Barangay San Isidro" required></div>
        <div class="col-md-6"><label class="form-label">Municipality / City *</label><input name="brgy_municipality" class="form-control" value="<?= $v('brgy_municipality') ?>" required></div>
        <div class="col-md-6"><label class="form-label">Province *</label><input name="brgy_province" class="form-control" value="<?= $v('brgy_province') ?>" required></div>
        <div class="col-12"><label class="form-label">Address of the barangay hall</label><input name="brgy_address" class="form-control" value="<?= $v('brgy_address') ?>" placeholder="e.g. Barangay Hall, Poblacion"><div class="form-text">Printed under the barangay name on certificates.</div></div>
        <div class="col-md-6"><label class="form-label">Punong Barangay *</label><input name="brgy_captain" class="form-control" value="<?= $v('brgy_captain') ?>" placeholder="e.g. HON. JUAN D. DELA CRUZ" required><div class="form-text">Printed on the signature line.</div></div>
        <div class="col-md-6"><label class="form-label">Barangay Secretary</label><input name="brgy_secretary" class="form-control" value="<?= $v('brgy_secretary') ?>"></div>
      </div></div>
      <div class="panel-h border-top">Logo</div>
      <div class="panel-b d-flex flex-wrap gap-3 align-items-center">
        <img src="<?= logo_url() ?>" alt="Current logo" width="110" height="110" style="object-fit:contain;border:1px solid var(--line);border-radius:10px;background:#fff;padding:4px">
        <div>
          <input type="file" name="logo" accept="image/jpeg,image/png,image/webp" class="form-control">
          <div class="form-text">JPG, PNG or WebP, up to 3 MB. A square or round seal works best. A PNG with a transparent background keeps its shape.</div>
          <?php if (custom_logo_rel()): ?><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="reset_logo" id="rl"><label class="form-check-label" for="rl">Go back to the default logo</label></div><?php endif; ?>
        </div>
      </div>
      <?php if ($canEdit): ?><div class="panel-b border-top"><button class="btn btn-primary">Save changes</button></div><?php endif; ?>
    </fieldset>
    </form>
  </div>
  <div class="col-lg-5">
    <div class="panel"><div class="panel-h">How it appears on certificates</div><div class="panel-b">
      <div class="border rounded p-3 text-center small" style="font-family:'Times New Roman',serif;line-height:1.35;position:relative;min-height:130px">
        <img src="<?= logo_url() ?>" alt="" style="position:absolute;left:10px;top:10px;width:58px;height:58px;object-fit:contain">
        Republic of the Philippines<br>Province of <?= e($b['province']) ?><br>Municipality of <?= e($b['municipality']) ?><br>
        <strong><?= e(strtoupper($b['name'])) ?></strong><br><?php if (!empty($b['address'])): ?><small><?= e($b['address']) ?></small><br><?php endif; ?>
        <small>OFFICE OF THE PUNONG BARANGAY</small>
      </div>
      <div class="text-end mt-3 small" style="font-family:'Times New Roman',serif"><strong><?= e(strtoupper($b['captain'])) ?></strong><br>Punong Barangay</div>
      <div class="form-text mt-2">This preview shows the saved values. Bracketed text such as [Name] means that item has not been set yet.</div>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
