<?php
// Run ONCE in the browser after importing schema.sql, then DELETE this file.
require __DIR__ . '/../includes/bootstrap.php';
if ((int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) exit('Already installed. Delete install.php.');
$ins = db()->prepare('INSERT INTO users (username,password_hash,full_name,role) VALUES (?,?,?,?)');
foreach ([['captain','Punong Barangay','captain'],['secretary','Barangay Secretary','secretary'],['clerk','Barangay Clerk','clerk'],['treasurer','Barangay Treasurer','treasurer']] as [$u,$n,$r])
    $ins->execute([$u, password_hash('ChangeMe123!', PASSWORD_DEFAULT), $n, $r]);
echo 'Created users captain / secretary / clerk / treasurer with password ChangeMe123! -- change them, then delete install.php.';
