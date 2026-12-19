<?php
require __DIR__ . '/../../includes/bootstrap.php'; require_login();
header('Content-Type: application/json');
$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 2) { echo '[]'; exit; }
$s = db()->prepare("SELECT * FROM residents WHERE is_active=1
    AND (last_name LIKE :a OR first_name LIKE :b OR resident_code LIKE :c OR CONCAT(first_name,' ',last_name) LIKE :d)
    ORDER BY last_name, first_name LIMIT 10");
$like = "%$q%";
$s->execute([':a' => $like, ':b' => $like, ':c' => $like, ':d' => $like]);
$out = [];
foreach ($s->fetchAll() as $r) {
    $out[] = ['id' => (int)$r['id'], 'code' => $r['resident_code'], 'name' => full_name($r), 'age' => age_of($r['birthdate']),
              'purok' => $r['purok'], 'is_indigent' => (bool)$r['is_indigent'], 'blotter' => has_unresolved_blotter((int)$r['id'])];
}
echo json_encode($out);
