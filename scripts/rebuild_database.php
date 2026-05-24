<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dsn = 'mysql:host=127.0.0.1;charset=utf8mb4';
$database = 'planttrade2';
$dbUsername = 'root';
$dbPassword = '';

try {
    $pdo = new PDO($dsn, $dbUsername, $dbPassword, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
    ]);

    $schemaPath = $root . '/database/planttrade_rebuild.sql';
    $schemaSql = file_get_contents($schemaPath);
    if ($schemaSql === false) {
        throw new RuntimeException('Unable to read schema file: ' . $schemaPath);
    }

    $pdo->exec($schemaSql);
    (static function (string $scriptPath): void {
        require $scriptPath;
    })($root . '/scripts/seed_seasonal_catalog.php');

    (static function (string $scriptPath): void {
        require $scriptPath;
    })($root . '/scripts/ensure_admin_account.php');

    (static function (string $scriptPath): void {
        require $scriptPath;
    })($root . '/scripts/seed_sample_sales.php');

    $appPdo = new PDO("mysql:host=127.0.0.1;dbname={$database};charset=utf8mb4", $dbUsername, $dbPassword, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $counts = [
        'categories' => (int) $appPdo->query('SELECT COUNT(*) FROM category')->fetchColumn(),
        'plants' => (int) $appPdo->query('SELECT COUNT(*) FROM plant')->fetchColumn(),
        'varieties' => (int) $appPdo->query('SELECT COUNT(*) FROM variety')->fetchColumn(),
        'inventory' => (int) $appPdo->query('SELECT COUNT(*) FROM inventory')->fetchColumn(),
        'seasons' => (int) $appPdo->query('SELECT COUNT(*) FROM season')->fetchColumn(),
        'plant_discount_season' => (int) $appPdo->query('SELECT COUNT(*) FROM plant_discount_season')->fetchColumn(),
        'users' => (int) $appPdo->query('SELECT COUNT(*) FROM user')->fetchColumn(),
        'orders' => (int) $appPdo->query('SELECT COUNT(*) FROM `order`')->fetchColumn(),
    ];

    echo "Imported schema from {$schemaPath}" . PHP_EOL;
    echo 'Rebuild complete.' . PHP_EOL;
    foreach ($counts as $label => $count) {
        echo str_pad($label, 22, ' ', STR_PAD_RIGHT) . ': ' . $count . PHP_EOL;
    }
} catch (Throwable $throwable) {
    fwrite(STDERR, 'Database rebuild failed: ' . $throwable->getMessage() . PHP_EOL);
    exit(1);
}
