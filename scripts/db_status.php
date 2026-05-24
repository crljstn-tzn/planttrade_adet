<?php

declare(strict_types=1);

try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=planttrade2;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $counts = [
        'categories' => 'SELECT COUNT(*) FROM category',
        'plants' => 'SELECT COUNT(*) FROM plant',
        'varieties' => 'SELECT COUNT(*) FROM variety',
        'inventory' => 'SELECT COUNT(*) FROM inventory',
        'seasons' => 'SELECT COUNT(*) FROM season',
        'plant_discount_season' => 'SELECT COUNT(*) FROM plant_discount_season',
        'users' => 'SELECT COUNT(*) FROM user',
        'orders' => 'SELECT COUNT(*) FROM `order`',
    ];

    echo "planttrade2 status" . PHP_EOL;
    foreach ($counts as $label => $sql) {
        echo str_pad($label, 24, ' ', STR_PAD_RIGHT) . ': ' . $pdo->query($sql)->fetchColumn() . PHP_EOL;
    }
} catch (Throwable $throwable) {
    fwrite(STDERR, 'Status check failed: ' . $throwable->getMessage() . PHP_EOL);
    exit(1);
}
