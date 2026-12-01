<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$pdo = get_db();

$accounts = [
    [
        'name'     => 'Factory Owner',
        'email'    => 'admin@factory.local',
        'password' => 'Admin@123',
        'role'     => 'admin',
    ],
    [
        'name'     => 'Demo Customer',
        'email'    => 'customer@example.com',
        'password' => 'Customer@123',
        'role'     => 'customer',
    ],
];

$checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$insertStmt = $pdo->prepare(
    'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
);

foreach ($accounts as $acc) {
    $checkStmt->execute([$acc['email']]);
    if ($checkStmt->fetch()) {
        echo "Skipped (already exists): {$acc['email']}\n";
        continue;
    }

    $hash = password_hash($acc['password'], PASSWORD_DEFAULT);
    $insertStmt->execute([$acc['name'], $acc['email'], $hash, $acc['role']]);
    echo "Created {$acc['role']}: {$acc['email']} / {$acc['password']}\n";
}