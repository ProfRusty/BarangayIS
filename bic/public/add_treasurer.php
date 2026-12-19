<?php
// Run ONCE in the browser after migration_02_payments.sql, then DELETE this file.
require __DIR__ . '/../includes/bootstrap.php';
$s = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?'); $s->execute(['treasurer']);
if ((int)$s->fetchColumn() > 0) exit('Treasurer account already exists. Delete add_treasurer.php.');
db()->prepare('INSERT INTO users (username,password_hash,full_name,role) VALUES (?,?,?,?)')
    ->execute(['treasurer', password_hash('ChangeMe123!', PASSWORD_DEFAULT), 'Barangay Treasurer', 'treasurer']);
echo 'Created user "treasurer" with password ChangeMe123! -- change it, then delete add_treasurer.php.';
