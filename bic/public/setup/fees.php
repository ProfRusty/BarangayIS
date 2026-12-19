<?php
require __DIR__ . '/../../includes/bootstrap.php'; $user = require_role('captain', 'secretary');
$isCap = is_captain(); $pdo = db();
$tableOk = true;
try { $pdo->query('SELECT 1 FROM certificate_types LIMIT 1'); } catch (Throwable $e) { $tableOk = false; }
$types = certificate_types();                                   // built-in + custom, including hidden ones
$mode = config()['app']['approval_mode'] ?? 'all';
$errors = []; $newRows = [];
$parseFee = function ($raw) {
    $raw = str_replace(',', '', trim((string)$raw));
    return ($raw !== '' && is_numeric($raw) && (float)$raw >= 0 && (float)$raw <= 100000) ? round((float)$raw, 2) : null;
};
$posted = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($tableOk && $posted) {
    csrf_check();
    $changes = [];
    $names = (array)($_POST['new_name'] ?? []); $newFees = (array)($_POST['new_fee'] ?? []);
    foreach ($names as $i => $nm) $newRows[] = [trim((string)$nm), trim((string)($newFees[$i] ?? ''))];
    try {
        $pdo->beginTransaction();
        foreach ($types as $code => $t) {
            $builtin = (int)$t['is_builtin'] === 1;
            $fee = $parseFee($_POST['fee'][$code] ?? '');
            if ($fee === null) { $errors[] = 'Enter a fee from 0 to 100,000 for ' . $t['name'] . '.'; continue; }
            $name = $t['name'];
            if (!$builtin) {
                $name = mb_substr(trim((string)($_POST['name'][$code] ?? '')), 0, 120);
                if ($name === '') { $errors[] = 'Every fee item needs a name.'; continue; }
            }
            $active = isset($_POST['active'][$code]) ? 1 : 0;
            if (!$builtin && isset($_POST['remove'][$code])) {
                $u = $pdo->prepare('SELECT COUNT(*) FROM certificate_requests WHERE cert_type = ?'); $u->execute([$code]);
                if ((int)$u->fetchColumn() > 0) { $active = 0; $changes[] = "$name hidden (already used in requests)"; }
                else { $pdo->prepare('DELETE FROM certificate_types WHERE code = ?')->execute([$code]); $changes[] = "$name removed"; continue; }
            }
            if (abs($fee - (float)$t['fee']) > 0.001 || $name !== $t['name'] || $active !== (int)$t['is_active']) {
                $pdo->prepare('UPDATE certificate_types SET name = ?, fee = ?, is_active = ? WHERE code = ?')->execute([$name, $fee, $active, $code]);
                $changes[] = "$name: " . number_format((float)$t['fee'], 2) . ' to ' . number_format($fee, 2) . ($active !== (int)$t['is_active'] ? ($active ? ', shown' : ', hidden') : '');
            }
        }
        $order = 100;
        foreach ($newRows as [$nm, $rawFee]) {
            if ($nm === '' && $rawFee === '') continue;
            $nm = mb_substr($nm, 0, 120); $fee = $parseFee($rawFee);
            if ($nm === '') { $errors[] = 'Give each new fee item a name.'; continue; }
            if ($fee === null) { $errors[] = "Enter a valid fee (0 to 100,000) for $nm."; continue; }
            foreach ($types as $t) if (mb_strtolower($t['name']) === mb_strtolower($nm)) { $errors[] = "\"$nm\" already exists."; continue 2; }
            $code = 'custom_' . trim(substr(preg_replace('/[^a-z0-9]+/', '_', strtolower($nm)), 0, 20), '_') . '_' . bin2hex(random_bytes(2));
            $pdo->prepare('INSERT INTO certificate_types (code, name, fee, is_builtin, is_active, sort_order) VALUES (?,?,?,0,1,?)')->execute([$code, $nm, $fee, $order++]);
            $changes[] = "$nm added at " . number_format($fee, 2);
        }
        if ($isCap) {
            $newMode = ($_POST['approval_mode'] ?? '') === 'sensitive' ? 'sensitive' : 'all';
            if ($newMode !== $mode) { save_setting('approval_mode', $newMode, $user['id']); $changes[] = "Approval rule: $newMode"; }
        }
        if ($errors) { $pdo->rollBack(); }
        else {
            $pdo->commit();
            audit('update', 'settings', null, $changes ? 'Fees: ' . implode('; ', $changes) : 'Fees saved, no changes');
            flash('Saved. New fees apply to requests made from now on.'); redirect('setup/fees.php');
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $errors[] = 'Could not save: ' . $ex->getMessage();
    }
}
$last = null;
try { $last = $pdo->query("SELECT created_at, user_name FROM audit_logs WHERE entity = 'settings' ORDER BY id DESC LIMIT 1")->fetch(); } catch (Throwable $e) {}
$showPosted = $posted && $errors;
$feeVal = fn($code, $db) => ($showPosted && isset($_POST['fee'][$code])) ? (string)$_POST['fee'][$code] : number_format((float)$db, 2, '.', '');
$isOn = fn($code, $db) => $showPosted ? isset($_POST['active'][$code]) : (int)$db === 1;
$title = 'Fees & rules'; require __DIR__ . '/../../includes/header.php';
?>
<h3 class="mb-3">Fees &amp; rules</h3>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<?php if (!$tableOk): ?>
  <div class="alert alert-warning">Run <strong>database/migration_05_fee_items.sql</strong> in phpMyAdmin first, then refresh this page. (Run migration_04_settings.sql before it if you have not yet.)</div>
<?php else: ?>
<form method="post" class="row g-4"><?= csrf_field() ?>
  <div class="col-lg-8"><div class="panel">
    <div class="panel-h">Certificates and fees <small class="text-muted fw-normal">paid to the Treasurer</small></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th>Name</th><th style="width:11rem">Fee</th><th class="text-center">Show in requests</th><th class="text-center">Remove</th></tr></thead>
      <tbody>
      <?php foreach ($types as $code => $t): $builtin = (int)$t['is_builtin'] === 1; ?>
        <tr>
          <td><?php if ($builtin): ?><strong><?= e($t['name']) ?></strong> <span class="badge bg-secondary">Built-in</span>
              <?php else: ?><input name="name[<?= e($code) ?>]" class="form-control" maxlength="120" value="<?= e($showPosted ? (string)($_POST['name'][$code] ?? $t['name']) : $t['name']) ?>" required><?php endif; ?></td>
          <td><div class="input-group"><span class="input-group-text">₱</span><input name="fee[<?= e($code) ?>]" type="number" step="0.01" min="0" max="100000" class="form-control text-end" value="<?= e($feeVal($code, $t['fee'])) ?>" required></div></td>
          <td class="text-center"><input class="form-check-input" type="checkbox" name="active[<?= e($code) ?>]" <?= $isOn($code, $t['is_active']) ? 'checked' : '' ?>></td>
          <td class="text-center"><?php if ($builtin): ?><span class="text-muted">—</span><?php else: ?><input class="form-check-input" type="checkbox" name="remove[<?= e($code) ?>]" title="Remove this item"><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tbody id="newRows">
      <?php foreach ($newRows as [$nm, $rf]): if ($nm === '' && $rf === '') continue; ?>
        <tr><td><input name="new_name[]" class="form-control" maxlength="120" value="<?= e($nm) ?>" placeholder="e.g. Barangay ID"></td>
            <td><div class="input-group"><span class="input-group-text">₱</span><input name="new_fee[]" type="number" step="0.01" min="0" max="100000" class="form-control text-end" value="<?= e($rf) ?>"></div></td>
            <td class="text-center text-muted small">New</td><td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">Remove</button></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="panel-b border-top">
      <button type="button" class="btn btn-outline-primary btn-sm" id="addRow">+ Add another fee</button>
      <div class="form-text mt-2">
        A fee of 0 means free: the request skips the Treasurer. Every item appears in <strong>New request</strong> and prints a standard certification.
        Untick <em>Show in requests</em> to hide an item. An item that already has requests is hidden instead of deleted. A new fee applies to requests made from now on; requests already waiting keep their old fee.
      </div>
    </div>
  </div></div>

  <div class="col-lg-4">
    <div class="panel">
      <div class="panel-h">Approval rule</div>
      <div class="panel-b">
        <div class="form-check mb-2"><input class="form-check-input" type="radio" name="approval_mode" id="am1" value="all" <?= $mode === 'all' ? 'checked' : '' ?> <?= $isCap ? '' : 'disabled' ?>>
          <label class="form-check-label" for="am1"><strong>Every certificate</strong> needs the Captain's approval</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="approval_mode" id="am2" value="sensitive" <?= $mode === 'sensitive' ? 'checked' : '' ?> <?= $isCap ? '' : 'disabled' ?>>
          <label class="form-check-label" for="am2"><strong>Only sensitive requests</strong> (an unresolved blotter case, and business clearances)</label></div>
        <div class="form-text mt-2"><?= $isCap ? "The Captain's own requests never wait for approval." : 'Only the Captain can change the approval rule.' ?></div>
      </div>
    </div>
    <?php if ($last): ?><div class="text-muted small mt-2">Last changed <?= e(date('M j, Y g:i A', strtotime($last['created_at']))) ?><?= $last['user_name'] ? ' by ' . e($last['user_name']) : '' ?>.</div><?php endif; ?>
  </div>
  <div class="col-12"><button class="btn btn-primary">Save changes</button></div>
</form>
<template id="newRowTpl"><tr>
  <td><input name="new_name[]" class="form-control" maxlength="120" placeholder="e.g. Barangay ID"></td>
  <td><div class="input-group"><span class="input-group-text">₱</span><input name="new_fee[]" type="number" step="0.01" min="0" max="100000" class="form-control text-end" placeholder="0.00"></div></td>
  <td class="text-center text-muted small">New</td>
  <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">Remove</button></td>
</tr></template>
<script>
document.getElementById('addRow').addEventListener('click', () => {
  const frag = document.getElementById('newRowTpl').content.cloneNode(true);
  document.getElementById('newRows').appendChild(frag);
  const rows = document.querySelectorAll('#newRows tr'); rows[rows.length - 1].querySelector('input').focus();
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
