<?php
return [
    'db' => ['host' => '127.0.0.1', 'name' => 'bic_db', 'user' => 'root', 'pass' => '', 'charset' => 'utf8mb4'],
    'app' => ['name' => 'Barangay Information Center', 'base_url' => '/bic/public', 'timezone' => 'Asia/Manila',
        // 'all' = every certificate needs approval; 'sensitive' = only blotter cases and business clearances
        'approval_mode' => 'all'],
    // Printed on certificates -- edit these
    'barangay' => [
        'name' => 'Barangay [Name]', 'municipality' => '[Municipality]', 'province' => '[Province]',
        'captain' => 'HON. [PUNONG BARANGAY]', 'secretary' => '[BARANGAY SECRETARY]',
        'clearance_fee' => 50.00,
    ],
];
