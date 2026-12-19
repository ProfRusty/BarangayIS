# Barangay Information Center (BIC)
Vanilla PHP 8 + PDO + MySQL/MariaDB + Bootstrap 5.

## Roles
captain (approves certificates), secretary, clerk (encodes/prints), treasurer (receives payments).

## Certificate process
Request -> Captain approval -> Treasurer receives payment (O.R. no.) -> Release/print. Free certificates skip payment.

## Fresh install (XAMPP)
1. Copy this folder to `C:\xampp\htdocs\bic`
2. Start Apache + MySQL. In phpMyAdmin, import `database/schema.sql`
3. Optional sample data: import `database/seed_sample_data.sql` (empty tables only)
4. Edit `config/config.php` (DB credentials, barangay name, officials, `base_url`, optional `fees`)
5. Open http://localhost/bic/public/install.php once (creates captain / secretary / clerk / treasurer, password `ChangeMe123!`), then DELETE install.php
6. Login at http://localhost/bic/public/login.php

## Upgrading an older copy
Import `database/migration_02_safe.sql` (re-runnable), copy the files, open `public/add_treasurer.php` once, then delete it.
