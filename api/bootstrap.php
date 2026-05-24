<?php

declare(strict_types=1);

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    session_start();
    header('Content-Type: application/json; charset=utf-8');
}

function jsonResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function requirePost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(405, [
            'success' => false,
            'message' => 'Method not allowed.',
        ]);
    }
}

function readJsonInput(): array
{
    $rawBody = file_get_contents('php://input');

    if ($rawBody === false || trim($rawBody) === '') {
        return [];
    }

    $decoded = json_decode($rawBody, true);

    if (!is_array($decoded)) {
        jsonResponse(400, [
            'success' => false,
            'message' => 'Invalid JSON payload.',
        ]);
    }

    return $decoded;
}

function getDatabaseConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = '127.0.0.1';
    $database = 'planttrade2';
    $username = 'root';
    $password = '';

    try {
        $pdo = new PDO(
            "mysql:host={$host};dbname={$database};charset=utf8mb4",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    } catch (PDOException $exception) {
        jsonResponse(500, [
            'success' => false,
            'message' => 'Database connection failed.',
            'error' => $exception->getMessage(),
        ]);
    }

    ensureCatalogSoftDeleteColumns($pdo);

    return $pdo;
}

function tableHasColumn(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];

    $cacheKey = strtolower($table . '.' . $column);
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    $query = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :tableName
           AND COLUMN_NAME = :columnName'
    );
    $query->execute([
        ':tableName' => $table,
        ':columnName' => $column,
    ]);

    $cache[$cacheKey] = ((int) $query->fetchColumn()) > 0;
    return $cache[$cacheKey];
}

function ensureCatalogSoftDeleteColumns(PDO $pdo): void
{
    static $ensured = false;

    if ($ensured) {
        return;
    }

    $tables = ['category', 'plant', 'variety', 'inventory', 'order'];
    foreach ($tables as $table) {
        if (!tableHasColumn($pdo, $table, 'is_Active')) {
            $pdo->exec(
                "ALTER TABLE `{$table}` ADD COLUMN `is_Active` TINYINT(1) NOT NULL DEFAULT 1"
            );
        }

        $pdo->exec(
            "UPDATE `{$table}` SET `is_Active` = 1 WHERE `is_Active` IS NULL"
        );
    }

    if (!tableHasColumn($pdo, 'inventory', 'cost_Price')) {
        $pdo->exec(
            'ALTER TABLE `inventory`
             ADD COLUMN `cost_Price` DECIMAL(10,2) NOT NULL DEFAULT 0.00
             AFTER `size_ID`'
        );
    }

    if (!tableHasColumn($pdo, 'category', 'overstock_Threshold')) {
        $pdo->exec(
            'ALTER TABLE `category`
             ADD COLUMN `overstock_Threshold` INT NULL DEFAULT 0
             AFTER `profit_Margin`'
        );
    }

    if (!tableHasColumn($pdo, 'order_inclusion', 'cost_Price_At_Sale')) {
        $pdo->exec(
            'ALTER TABLE `order_inclusion`
             ADD COLUMN `cost_Price_At_Sale` DECIMAL(10,2) NOT NULL DEFAULT 0.00
             AFTER `unit_Price_At_Sale`'
        );
    }

    if (tableHasColumn($pdo, 'order', 'delivery_Status')) {
        $deliveryStatusType = (string) ($pdo->query(
            "SELECT COLUMN_TYPE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'order'
               AND COLUMN_NAME = 'delivery_Status'
             LIMIT 1"
        )->fetchColumn() ?: '');

        if ($deliveryStatusType !== '' && stripos($deliveryStatusType, 'ready for pick-up') === false) {
            $pdo->exec(
                "ALTER TABLE `order`
                 MODIFY COLUMN `delivery_Status`
                 ENUM('pending', 'ready for pick-up', 'out for delivery', 'delivered', 'cancelled')
                 DEFAULT NULL"
            );
        }
    }

    $ensured = true;
}

function activeRecordSql(string $alias): string
{
    return "COALESCE({$alias}.is_Active, 1) = 1";
}

function normalizePublicImagePath(?string $value): string
{
    $path = trim((string) $value);
    if ($path === '') {
        return '';
    }

    return ltrim(str_replace('\\', '/', $path), '/');
}

function productImagePathSegment(string $value): string
{
    $segment = strtolower(trim($value));
    $segment = preg_replace('/[^a-z0-9]+/i', '-', $segment) ?? '';
    $segment = trim($segment, '-');

    return $segment !== '' ? $segment : 'item';
}

function productImageRelativeDirectory(string $categoryName, string $plantName = '', string $varietyName = ''): string
{
    $segments = ['images', productImagePathSegment($categoryName)];

    if (trim($plantName) !== '') {
        $segments[] = productImagePathSegment($plantName);
    }

    if (trim($varietyName) !== '') {
        $segments[] = productImagePathSegment($varietyName);
    }

    return implode('/', $segments);
}

function productImageAbsoluteDirectory(string $relativeDirectory): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory);
}

function ensureProductImageDirectory(string $categoryName, string $plantName = '', string $varietyName = ''): string
{
    $relativeDirectory = productImageRelativeDirectory($categoryName, $plantName, $varietyName);
    $absoluteDirectory = productImageAbsoluteDirectory($relativeDirectory);

    if (!is_dir($absoluteDirectory) && !mkdir($absoluteDirectory, 0777, true) && !is_dir($absoluteDirectory)) {
        jsonResponse(500, [
            'success' => false,
            'message' => 'Unable to prepare the product image folder.',
        ]);
    }

    return $relativeDirectory;
}

function findFirstImageInDirectory(string $relativeDirectory): string
{
    $absoluteDirectory = productImageAbsoluteDirectory($relativeDirectory);
    if (!is_dir($absoluteDirectory)) {
        return '';
    }

    $matches = glob($absoluteDirectory . DIRECTORY_SEPARATOR . '*.{jpg,jpeg,png,webp,gif,JPG,JPEG,PNG,WEBP,GIF}', GLOB_BRACE);
    if (!is_array($matches) || $matches === []) {
        return '';
    }

    sort($matches, SORT_NATURAL | SORT_FLAG_CASE);
    $firstMatch = $matches[0] ?? '';
    if ($firstMatch === '') {
        return '';
    }

    $normalized = str_replace('\\', '/', $firstMatch);
    $root = str_replace('\\', '/', dirname(__DIR__));
    if (str_starts_with($normalized, $root . '/')) {
        return ltrim(substr($normalized, strlen($root)), '/');
    }

    return '';
}

function resolveInventoryImagePath(?string $storedPath, ?string $categoryName = null, ?string $plantName = null, ?string $varietyName = null): string
{
    $normalizedStoredPath = normalizePublicImagePath($storedPath);
    if ($normalizedStoredPath !== '') {
        return $normalizedStoredPath;
    }

    $category = trim((string) $categoryName);
    $plant = trim((string) $plantName);
    $variety = trim((string) $varietyName);
    if ($category === '') {
        return '';
    }

    $directories = [];
    if ($plant !== '' && $variety !== '') {
        $directories[] = productImageRelativeDirectory($category, $plant, $variety);
    }
    if ($plant !== '') {
        $directories[] = productImageRelativeDirectory($category, $plant);
    }
    $directories[] = productImageRelativeDirectory($category);

    foreach ($directories as $directory) {
        $matchedPath = findFirstImageInDirectory($directory);
        if ($matchedPath !== '') {
            return $matchedPath;
        }
    }

    return '';
}

function getCategoryOverstockThreshold(string $categoryName): int
{
    return match (strtolower(trim($categoryName))) {
        'fruit-bearing' => 100,
        'forest trees' => 150,
        'ornamental' => 80,
        default => 0,
    };
}

function getCombinedPlantDiscountRate(bool $seasonalActive, bool $pickupActive, bool $overstockActive): float
{
    $activeCount = ($seasonalActive ? 1 : 0) + ($pickupActive ? 1 : 0) + ($overstockActive ? 1 : 0);

    return match (true) {
        $activeCount >= 2 => 10.0,
        $activeCount === 1 => 5.0,
        default => 0.0,
    };
}

function fetchInventoryDiscountContexts(PDO $pdo, array $inventoryIds, bool $pickupActive): array
{
    $inventoryIds = array_values(array_unique(array_map('intval', $inventoryIds)));
    $inventoryIds = array_values(array_filter($inventoryIds, static fn (int $id): bool => $id > 0));

    if ($inventoryIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($inventoryIds), '?'));
    $inventoryQuery = $pdo->prepare(
        "SELECT
            i.inventory_ID,
            i.selling_Price,
            i.cost_Price,
            p.plant_ID,
            p.plant_Name,
            c.category_Name
         FROM inventory i
         INNER JOIN variety v ON v.variety_ID = i.variety_ID
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         INNER JOIN category c ON c.category_ID = p.category_ID
         WHERE i.inventory_ID IN ($placeholders)
           AND " . activeRecordSql('i') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('c')
    );
    $inventoryQuery->execute($inventoryIds);
    $inventoryRows = $inventoryQuery->fetchAll();

    if ($inventoryRows === []) {
        return [];
    }

    $plantIds = array_values(array_unique(array_map(static fn (array $row): int => (int) ($row['plant_ID'] ?? 0), $inventoryRows)));
    $plantIds = array_values(array_filter($plantIds, static fn (int $id): bool => $id > 0));

    $plantStockMap = [];
    $activeSeasonPlantIds = [];

    if ($plantIds !== []) {
        $plantPlaceholders = implode(',', array_fill(0, count($plantIds), '?'));

        $stockQuery = $pdo->prepare(
            "SELECT
                p.plant_ID,
                COALESCE(SUM(i.stock_Quantity), 0) AS total_stock
             FROM plant p
             INNER JOIN variety v ON v.plant_ID = p.plant_ID
             INNER JOIN inventory i ON i.variety_ID = v.variety_ID
             INNER JOIN category c ON c.category_ID = p.category_ID
             WHERE p.plant_ID IN ($plantPlaceholders)
               AND " . activeRecordSql('p') . '
               AND ' . activeRecordSql('v') . '
               AND ' . activeRecordSql('i') . '
               AND ' . activeRecordSql('c') . '
             GROUP BY p.plant_ID'
        );
        $stockQuery->execute($plantIds);
        foreach ($stockQuery as $row) {
            $plantStockMap[(int) ($row['plant_ID'] ?? 0)] = (int) ($row['total_stock'] ?? 0);
        }

        $seasonQuery = $pdo->prepare(
            "SELECT DISTINCT pds.plant_ID
             FROM plant_discount_season pds
             INNER JOIN season s ON s.season_ID = pds.season_ID
             WHERE pds.plant_ID IN ($plantPlaceholders)
               AND CURDATE() BETWEEN s.start_Date AND s.end_Date"
        );
        $seasonQuery->execute($plantIds);
        $activeSeasonPlantIds = array_map('intval', $seasonQuery->fetchAll(PDO::FETCH_COLUMN));
    }

    $activeSeasonPlantMap = array_fill_keys($activeSeasonPlantIds, true);
    $contexts = [];

    foreach ($inventoryRows as $row) {
        $inventoryId = (int) ($row['inventory_ID'] ?? 0);
        $basePrice = (float) ($row['selling_Price'] ?? 0);
        $costPrice = (float) ($row['cost_Price'] ?? 0);
        $plantId = (int) ($row['plant_ID'] ?? 0);
        $categoryName = trim((string) ($row['category_Name'] ?? ''));
        $plantStock = (int) ($plantStockMap[$plantId] ?? 0);
        $overstockThreshold = getCategoryOverstockThreshold($categoryName);
        $seasonalActive = isset($activeSeasonPlantMap[$plantId]);
        $overstockActive = $overstockThreshold > 0 && $plantStock >= $overstockThreshold;
        $discountRate = getCombinedPlantDiscountRate($seasonalActive, $pickupActive, $overstockActive);
        $discountedPrice = round($basePrice * (1 - ($discountRate / 100)), 2);

        $contexts[$inventoryId] = [
            'inventoryId' => $inventoryId,
            'plantId' => $plantId,
            'plantName' => trim((string) ($row['plant_Name'] ?? '')),
            'categoryName' => $categoryName,
            'basePrice' => $basePrice,
            'costPrice' => $costPrice,
            'plantStockQuantity' => $plantStock,
            'overstockThreshold' => $overstockThreshold,
            'seasonalActive' => $seasonalActive,
            'pickupActive' => $pickupActive,
            'overstockActive' => $overstockActive,
            'discountRate' => $discountRate,
            'discountedPrice' => $discountedPrice,
            'unitDiscountAmount' => round($basePrice - $discountedPrice, 2),
        ];
    }

    return $contexts;
}
