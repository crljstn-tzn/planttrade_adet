<?php

declare(strict_types=1);

require __DIR__ . '/admin-common.php';

requireAdminSession();

$pdo = getDatabaseConnection();

function fetchAdminCatalog(PDO $pdo): array
{
    ensurePlantSaleSeasonSchema($pdo);

    $categories = $pdo->query(
        'SELECT category_ID, category_Name, category_Description, profit_Margin
         FROM category
         WHERE ' . activeRecordSql('category') . '
         ORDER BY category_Name ASC, category_ID ASC'
    )->fetchAll();

    $plants = $pdo->query(
        'SELECT p.plant_ID, p.plant_Name, p.plant_Description, p.sale_Season, c.category_Name
         FROM plant p
         LEFT JOIN category c ON c.category_ID = p.category_ID
         WHERE ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('c') . '
         ORDER BY p.plant_Name ASC, p.plant_ID ASC'
    )->fetchAll();

    $varieties = $pdo->query(
        'SELECT v.variety_ID, v.variety_Name, v.variety_Description, p.plant_Name
         FROM variety v
         LEFT JOIN plant p ON p.plant_ID = v.plant_ID
         LEFT JOIN category c ON c.category_ID = p.category_ID
         WHERE ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('c') . '
         ORDER BY v.variety_Name ASC, v.variety_ID ASC'
    )->fetchAll();

    $types = $pdo->query(
        'SELECT type_ID, type_Name, type_Description, best_For, maturity_time
         FROM type
         ORDER BY type_Name ASC, type_ID ASC'
    )->fetchAll();

    $inventory = $pdo->query(
        'SELECT
            i.inventory_ID,
            c.category_Name,
            v.variety_Name,
            p.plant_Name,
            i.cost_Price,
            i.selling_Price,
            i.stock_Quantity,
            i.image_Path,
            t.type_Name,
            s.size_Name
         FROM inventory i
         LEFT JOIN variety v ON v.variety_ID = i.variety_ID
         LEFT JOIN plant p ON p.plant_ID = v.plant_ID
         LEFT JOIN category c ON c.category_ID = p.category_ID
         LEFT JOIN type t ON t.type_ID = i.type_ID
         LEFT JOIN size s ON s.size_ID = i.size_ID
         WHERE ' . activeRecordSql('i') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('c') . '
         ORDER BY p.plant_Name ASC, v.variety_Name ASC, i.inventory_ID ASC'
    )->fetchAll();

    return [
        'categories' => array_map(static fn (array $row): array => [
            'id' => 'category-' . (int) $row['category_ID'],
            'dbId' => (int) $row['category_ID'],
            'name' => trim((string) ($row['category_Name'] ?? '')),
            'description' => trim((string) ($row['category_Description'] ?? '')),
            'profitMargin' => (float) ($row['profit_Margin'] ?? 0),
        ], $categories),
        'plants' => array_map(static fn (array $row): array => [
            'id' => 'plant-' . (int) $row['plant_ID'],
            'dbId' => (int) $row['plant_ID'],
            'name' => trim((string) ($row['plant_Name'] ?? '')),
            'category' => trim((string) ($row['category_Name'] ?? '')),
            'description' => trim((string) ($row['plant_Description'] ?? '')),
            'saleSeason' => ucfirst(trim((string) ($row['sale_Season'] ?? 'dry'))),
        ], $plants),
        'varieties' => array_map(static fn (array $row): array => [
            'id' => 'variety-' . (int) $row['variety_ID'],
            'dbId' => (int) $row['variety_ID'],
            'name' => trim((string) ($row['variety_Name'] ?? '')),
            'plant' => trim((string) ($row['plant_Name'] ?? '')),
            'description' => trim((string) ($row['variety_Description'] ?? '')),
        ], $varieties),
        'types' => array_map(static fn (array $row): array => [
            'id' => 'type-' . (int) $row['type_ID'],
            'dbId' => (int) $row['type_ID'],
            'name' => trim((string) ($row['type_Name'] ?? '')),
            'description' => trim((string) ($row['type_Description'] ?? '')),
            'bestFor' => trim((string) ($row['best_For'] ?? '')),
            'maturityTime' => $row['maturity_time'] !== null ? (string) ((int) $row['maturity_time']) : '',
        ], $types),
        'inventory' => array_map(static fn (array $row): array => [
            'id' => 'inventory-' . (int) $row['inventory_ID'],
            'dbId' => (int) $row['inventory_ID'],
            'category' => trim((string) ($row['category_Name'] ?? '')),
            'variety' => trim((string) ($row['variety_Name'] ?? '')),
            'plant' => trim((string) ($row['plant_Name'] ?? '')),
            'costPrice' => (float) ($row['cost_Price'] ?? 0),
            'price' => (float) ($row['selling_Price'] ?? 0),
            'type' => trim((string) ($row['type_Name'] ?? '')),
            'size' => trim((string) ($row['size_Name'] ?? '')),
            'availableQuantity' => (int) ($row['stock_Quantity'] ?? 0),
            'imagePath' => resolveInventoryImagePath(
                (string) ($row['image_Path'] ?? ''),
                (string) ($row['category_Name'] ?? ''),
                (string) ($row['plant_Name'] ?? ''),
                (string) ($row['variety_Name'] ?? '')
            ),
        ], $inventory),
    ];
}

function fetchCategoryMarginByVarietyId(PDO $pdo, int $varietyId): ?float
{
    $query = $pdo->prepare(
        'SELECT c.profit_Margin
         FROM variety v
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         INNER JOIN category c ON c.category_ID = p.category_ID
         WHERE v.variety_ID = :varietyId
         LIMIT 1'
    );
    $query->execute([':varietyId' => $varietyId]);
    $margin = $query->fetchColumn();

    return $margin !== false ? (float) $margin : null;
}

function minimumSellingPriceForMargin(float $costPrice, float $profitMargin): float
{
    return (float) ceil($costPrice * (1 + ($profitMargin / 100)));
}

function ensurePlantSaleSeasonSchema(PDO $pdo): void
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $checked = true;
    $columnExists = $pdo->query("SHOW COLUMNS FROM plant LIKE 'sale_Season'")->fetch();
    if ($columnExists) {
        return;
    }

    $pdo->exec("ALTER TABLE plant ADD COLUMN sale_Season ENUM('dry','rainy') NOT NULL DEFAULT 'dry' AFTER plant_Description");
}

function normalizeSaleSeason(string $value): string
{
    $normalized = strtolower(trim($value));
    return $normalized === 'rainy' ? 'rainy' : 'dry';
}

function ensureSeasonId(PDO $pdo, string $name, string $startDate, string $endDate, float $discountPercentage): int
{
    static $cache = [];

    $cacheKey = implode('|', [$name, $startDate, $endDate, number_format($discountPercentage, 2, '.', '')]);
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $findSeason = $pdo->prepare(
        'SELECT season_ID
         FROM season
         WHERE season_Name = :name
           AND start_Date = :startDate
           AND end_Date = :endDate
           AND discount_Percentage = :discount
         LIMIT 1'
    );
    $findSeason->execute([
        ':name' => $name,
        ':startDate' => $startDate,
        ':endDate' => $endDate,
        ':discount' => $discountPercentage,
    ]);
    $seasonId = $findSeason->fetchColumn();

    if (!$seasonId) {
        $insertSeason = $pdo->prepare(
            'INSERT INTO season (season_Name, start_Date, end_Date, discount_Percentage)
             VALUES (:name, :startDate, :endDate, :discount)'
        );
        $insertSeason->execute([
            ':name' => $name,
            ':startDate' => $startDate,
            ':endDate' => $endDate,
            ':discount' => $discountPercentage,
        ]);
        $seasonId = (int) $pdo->lastInsertId();
    }

    $cache[$cacheKey] = (int) $seasonId;
    return $cache[$cacheKey];
}

function syncPlantSaleSeason(PDO $pdo, int $plantId, string $saleSeason): void
{
    $normalizedSaleSeason = normalizeSaleSeason($saleSeason);
    $pdo->prepare('DELETE FROM plant_discount_season WHERE plant_ID = :plantId')->execute([
        ':plantId' => $plantId,
    ]);

    $seasonDefinitions = [
        'dry' => ['name' => 'dry', 'start' => '2026-03-01', 'end' => '2026-05-31', 'discount' => 5.00],
        'rainy' => ['name' => 'rainy', 'start' => '2026-06-01', 'end' => '2026-11-30', 'discount' => 5.00],
    ];
    $seasonDefinition = $seasonDefinitions[$normalizedSaleSeason] ?? null;

    if ($seasonDefinition === null) {
        return;
    }

    $seasonId = ensureSeasonId(
        $pdo,
        $seasonDefinition['name'],
        $seasonDefinition['start'],
        $seasonDefinition['end'],
        $seasonDefinition['discount']
    );
    $nextPlantSeasonId = (int) $pdo->query('SELECT COALESCE(MAX(plant_season_ID), 0) + 1 FROM plant_discount_season')->fetchColumn();

    $pdo->prepare(
        'INSERT INTO plant_discount_season (plant_season_ID, plant_ID, season_ID)
         VALUES (:plantSeasonId, :plantId, :seasonId)'
    )->execute([
        ':plantSeasonId' => $nextPlantSeasonId,
        ':plantId' => $plantId,
        ':seasonId' => $seasonId,
    ]);
}

function raiseCategoryInventoryPricesToMargin(PDO $pdo, int $categoryId, float $profitMargin): void
{
    $minimumMultiplier = 1 + ($profitMargin / 100);
    $query = $pdo->prepare(
        'UPDATE inventory i
         INNER JOIN variety v ON v.variety_ID = i.variety_ID
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         SET i.selling_Price = CEILING(i.cost_Price * :minimumMultiplier)
         WHERE p.category_ID = :categoryId
           AND i.cost_Price > 0
           AND i.selling_Price < CEILING(i.cost_Price * :minimumMultiplier)'
    );
    $query->execute([
        ':minimumMultiplier' => $minimumMultiplier,
        ':categoryId' => $categoryId,
    ]);
}

function findIdByName(PDO $pdo, string $table, string $idColumn, string $nameColumn, string $value): ?int
{
    $sql = "SELECT {$idColumn}
            FROM {$table}
            WHERE {$nameColumn} = :value";

    if (tableHasColumn($pdo, $table, 'is_Active')) {
        $sql .= '
           AND ' . activeRecordSql($table);
    }

    $sql .= '
         LIMIT 1';

    $query = $pdo->prepare($sql);
    $query->execute([':value' => trim($value)]);
    $foundId = $query->fetchColumn();

    return $foundId !== false ? (int) $foundId : null;
}

function extractDbId(string $prefixedId, string $prefix): int
{
    $normalized = trim($prefixedId);
    if (str_starts_with($normalized, $prefix)) {
        return (int) substr($normalized, strlen($prefix));
    }

    return (int) $normalized;
}

function hasValidDbId(string $prefixedId, string $prefix): bool
{
    return extractDbId($prefixedId, $prefix) > 0;
}

function normalizeInventoryImagePath(?string $value): string
{
    $path = trim((string) $value);
    if ($path === '') {
        return '';
    }

    return ltrim(str_replace('\\', '/', $path), '/');
}

function inventoryImageAbsolutePath(string $relativePath): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
}

function deleteInventoryImageIfManaged(string $relativePath): void
{
    $normalized = normalizeInventoryImagePath($relativePath);
    if (
        $normalized === '' ||
        !preg_match('/^inventory-[a-f0-9]+\.(jpg|jpeg|png|webp|gif)$/i', basename($normalized))
    ) {
        return;
    }

    $absolutePath = inventoryImageAbsolutePath($normalized);
    if (is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

function fetchPlantHierarchyNames(PDO $pdo, int $plantId): ?array
{
    $query = $pdo->prepare(
        'SELECT c.category_Name, p.plant_Name
         FROM plant p
         INNER JOIN category c ON c.category_ID = p.category_ID
         WHERE p.plant_ID = :plantId
         LIMIT 1'
    );
    $query->execute([':plantId' => $plantId]);
    $row = $query->fetch();

    if (!is_array($row)) {
        return null;
    }

    return [
        'category' => trim((string) ($row['category_Name'] ?? '')),
        'plant' => trim((string) ($row['plant_Name'] ?? '')),
    ];
}

function fetchVarietyHierarchyNames(PDO $pdo, int $varietyId): ?array
{
    $query = $pdo->prepare(
        'SELECT c.category_Name, p.plant_Name, v.variety_Name
         FROM variety v
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         INNER JOIN category c ON c.category_ID = p.category_ID
         WHERE v.variety_ID = :varietyId
         LIMIT 1'
    );
    $query->execute([':varietyId' => $varietyId]);
    $row = $query->fetch();

    if (!is_array($row)) {
        return null;
    }

    return [
        'category' => trim((string) ($row['category_Name'] ?? '')),
        'plant' => trim((string) ($row['plant_Name'] ?? '')),
        'variety' => trim((string) ($row['variety_Name'] ?? '')),
    ];
}

function storeInventoryImageFromDataUrl(string $dataUrl, string $targetDirectory, ?string $existingPath = null): string
{
    $trimmed = trim($dataUrl);
    if ($trimmed === '') {
        return normalizeInventoryImagePath($existingPath);
    }

    if (!preg_match('#^data:image/(png|jpe?g|webp|gif);base64,(.+)$#i', $trimmed, $matches)) {
        jsonResponse(422, [
            'success' => false,
            'message' => 'Upload a valid image file.',
        ]);
    }

    $extension = strtolower($matches[1]);
    if ($extension === 'jpeg') {
        $extension = 'jpg';
    }

    $decoded = base64_decode(str_replace(' ', '+', $matches[2]), true);
    if ($decoded === false) {
        jsonResponse(422, [
            'success' => false,
            'message' => 'Unable to process the selected image.',
        ]);
    }

    $relativeDirectory = trim($targetDirectory);
    if ($relativeDirectory === '') {
        jsonResponse(422, [
            'success' => false,
            'message' => 'Unable to determine where to save the product image.',
        ]);
    }

    $uploadDir = productImageAbsoluteDirectory($relativeDirectory);
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
        jsonResponse(500, [
            'success' => false,
            'message' => 'Unable to prepare the image upload folder.',
        ]);
    }

    $filename = 'inventory-' . bin2hex(random_bytes(8)) . '.' . $extension;
    $absolutePath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

    if (file_put_contents($absolutePath, $decoded) === false) {
        jsonResponse(500, [
            'success' => false,
            'message' => 'Unable to save the uploaded image.',
        ]);
    }

    if ($existingPath !== null && trim($existingPath) !== '') {
        deleteInventoryImageIfManaged($existingPath);
    }

    return rtrim($relativeDirectory, '/') . '/' . $filename;
}

function softDeleteCategoryHierarchy(PDO $pdo, int $categoryId): void
{
    $pdo->prepare(
        'UPDATE inventory i
         INNER JOIN variety v ON v.variety_ID = i.variety_ID
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         SET i.is_Active = 0
         WHERE p.category_ID = :categoryId'
    )->execute([':categoryId' => $categoryId]);

    $pdo->prepare(
        'UPDATE variety v
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         SET v.is_Active = 0
         WHERE p.category_ID = :categoryId'
    )->execute([':categoryId' => $categoryId]);

    $pdo->prepare(
        'UPDATE plant
         SET is_Active = 0
         WHERE category_ID = :categoryId'
    )->execute([':categoryId' => $categoryId]);

    $pdo->prepare(
        'UPDATE category
         SET is_Active = 0
         WHERE category_ID = :categoryId'
    )->execute([':categoryId' => $categoryId]);
}

function softDeletePlantHierarchy(PDO $pdo, int $plantId): void
{
    $pdo->prepare(
        'UPDATE inventory i
         INNER JOIN variety v ON v.variety_ID = i.variety_ID
         SET i.is_Active = 0
         WHERE v.plant_ID = :plantId'
    )->execute([':plantId' => $plantId]);

    $pdo->prepare(
        'UPDATE variety
         SET is_Active = 0
         WHERE plant_ID = :plantId'
    )->execute([':plantId' => $plantId]);

    $pdo->prepare(
        'UPDATE plant
         SET is_Active = 0
         WHERE plant_ID = :plantId'
    )->execute([':plantId' => $plantId]);
}

function softDeleteVarietyHierarchy(PDO $pdo, int $varietyId): void
{
    $pdo->prepare(
        'UPDATE inventory
         SET is_Active = 0
         WHERE variety_ID = :varietyId'
    )->execute([':varietyId' => $varietyId]);

    $pdo->prepare(
        'UPDATE variety
         SET is_Active = 0
         WHERE variety_ID = :varietyId'
    )->execute([':varietyId' => $varietyId]);
}

function softDeleteInventoryRecord(PDO $pdo, int $inventoryId): void
{
    $pdo->prepare(
        'UPDATE inventory
         SET is_Active = 0
         WHERE inventory_ID = :inventoryId'
    )->execute([':inventoryId' => $inventoryId]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    jsonResponse(200, [
        'success' => true,
        'catalog' => fetchAdminCatalog($pdo),
    ]);
}

requirePost();

$payload = readJsonInput();
$action = strtolower(trim((string) ($payload['action'] ?? 'save')));
$tab = strtolower(trim((string) ($payload['tab'] ?? '')));
$values = is_array($payload['values'] ?? null) ? $payload['values'] : [];
$rowId = trim((string) ($payload['id'] ?? ''));

if ($tab === '') {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Catalog tab is required.',
    ]);
}

try {
    ensurePlantSaleSeasonSchema($pdo);
    $pdo->beginTransaction();

    switch ($tab) {
        case 'categories':
            if ($action === 'delete') {
                $categoryId = extractDbId($rowId, 'category-');
                softDeleteCategoryHierarchy($pdo, $categoryId);
            } else {
                $categoryName = trim((string) ($values['name'] ?? ''));
                $profitMargin = max(0, (float) ($values['profitMargin'] ?? 0));
                $data = [
                    ':name' => $categoryName,
                    ':description' => trim((string) ($values['description'] ?? '')),
                    ':profitMargin' => $profitMargin,
                ];
                if (hasValidDbId($rowId, 'category-')) {
                    $data[':id'] = extractDbId($rowId, 'category-');
                    $pdo->prepare(
                        'UPDATE category
                         SET category_Name = :name,
                             category_Description = :description,
                             profit_Margin = :profitMargin,
                             is_Active = 1
                         WHERE category_ID = :id'
                    )->execute($data);
                    raiseCategoryInventoryPricesToMargin($pdo, $data[':id'], $profitMargin);
                } else {
                    $pdo->prepare(
                        'INSERT INTO category (category_Name, category_Description, profit_Margin, is_Active)
                         VALUES (:name, :description, :profitMargin, 1)'
                    )->execute($data);
                }

                if ($categoryName !== '') {
                    ensureProductImageDirectory($categoryName);
                }
            }
            break;

        case 'plants':
            if ($action === 'delete') {
                $plantId = extractDbId($rowId, 'plant-');
                softDeletePlantHierarchy($pdo, $plantId);
            } else {
                $categoryId = findIdByName($pdo, 'category', 'category_ID', 'category_Name', (string) ($values['category'] ?? ''));
                if ($categoryId === null) {
                    jsonResponse(422, ['success' => false, 'message' => 'Select a valid category.']);
                }
                $data = [
                    ':categoryId' => $categoryId,
                    ':name' => trim((string) ($values['name'] ?? '')),
                    ':description' => trim((string) ($values['description'] ?? '')),
                    ':saleSeason' => normalizeSaleSeason((string) ($values['saleSeason'] ?? 'dry')),
                ];
                $plantId = null;
                if ($rowId !== '') {
                    $data[':id'] = extractDbId($rowId, 'plant-');
                    $pdo->prepare(
                        'UPDATE plant
                         SET category_ID = :categoryId,
                             plant_Name = :name,
                             plant_Description = :description,
                             sale_Season = :saleSeason,
                             is_Active = 1
                         WHERE plant_ID = :id'
                    )->execute($data);
                    $plantId = (int) $data[':id'];
                } else {
                    $pdo->prepare(
                        'INSERT INTO plant (category_ID, plant_Name, plant_Description, sale_Season, is_Active)
                         VALUES (:categoryId, :name, :description, :saleSeason, 1)'
                    )->execute($data);
                    $plantId = (int) $pdo->lastInsertId();
                }

                if ($plantId !== null) {
                    syncPlantSaleSeason($pdo, $plantId, (string) $data[':saleSeason']);
                }

                $categoryName = trim((string) ($values['category'] ?? ''));
                $plantName = trim((string) ($values['name'] ?? ''));
                if ($categoryName !== '' && $plantName !== '') {
                    ensureProductImageDirectory($categoryName, $plantName);
                }
            }
            break;

        case 'varieties':
            if ($action === 'delete') {
                $varietyId = extractDbId($rowId, 'variety-');
                softDeleteVarietyHierarchy($pdo, $varietyId);
            } else {
                $plantId = findIdByName($pdo, 'plant', 'plant_ID', 'plant_Name', (string) ($values['plant'] ?? ''));
                if ($plantId === null) {
                    jsonResponse(422, ['success' => false, 'message' => 'Select a valid plant.']);
                }
                $data = [
                    ':plantId' => $plantId,
                    ':name' => trim((string) ($values['name'] ?? '')),
                    ':description' => trim((string) ($values['description'] ?? '')),
                ];
                if ($rowId !== '') {
                    $data[':id'] = extractDbId($rowId, 'variety-');
                    $pdo->prepare(
                        'UPDATE variety
                         SET plant_ID = :plantId,
                             variety_Name = :name,
                             variety_Description = :description,
                             is_Active = 1
                         WHERE variety_ID = :id'
                    )->execute($data);
                } else {
                    $pdo->prepare(
                        'INSERT INTO variety (plant_ID, variety_Name, variety_Description, is_Active)
                         VALUES (:plantId, :name, :description, 1)'
                    )->execute($data);
                }

                $plantHierarchy = fetchPlantHierarchyNames($pdo, $plantId);
                $varietyName = trim((string) ($values['name'] ?? ''));
                if (
                    is_array($plantHierarchy) &&
                    ($plantHierarchy['category'] ?? '') !== '' &&
                    ($plantHierarchy['plant'] ?? '') !== '' &&
                    $varietyName !== ''
                ) {
                    ensureProductImageDirectory($plantHierarchy['category'], $plantHierarchy['plant'], $varietyName);
                }
            }
            break;

        case 'types':
            if ($action === 'delete') {
                $typeId = extractDbId($rowId, 'type-');
                $pdo->prepare('DELETE FROM type WHERE type_ID = :id')->execute([':id' => $typeId]);
            } else {
                $maturityTimeRaw = trim((string) ($values['maturityTime'] ?? ''));
                $maturityTime = $maturityTimeRaw !== '' ? (int) $maturityTimeRaw : null;
                $data = [
                    ':name' => trim((string) ($values['name'] ?? '')),
                    ':description' => trim((string) ($values['description'] ?? '')),
                    ':bestFor' => trim((string) ($values['bestFor'] ?? '')),
                    ':maturityTime' => $maturityTime,
                ];
                if ($rowId !== '') {
                    $data[':id'] = extractDbId($rowId, 'type-');
                    $pdo->prepare(
                        'UPDATE type
                         SET type_Name = :name,
                             type_Description = :description,
                             best_For = :bestFor,
                             maturity_time = :maturityTime
                         WHERE type_ID = :id'
                    )->execute($data);
                } else {
                    $pdo->prepare(
                        'INSERT INTO type (type_Name, type_Description, best_For, maturity_time)
                         VALUES (:name, :description, :bestFor, :maturityTime)'
                    )->execute($data);
                }
            }
            break;

        case 'inventory':
            if ($action === 'delete') {
                $inventoryId = extractDbId($rowId, 'inventory-');
                softDeleteInventoryRecord($pdo, $inventoryId);
            } elseif ($action === 'restock') {
                $inventoryId = extractDbId($rowId, 'inventory-');
                $restockQuantity = (int) ($values['restockQuantity'] ?? 0);

                if ($inventoryId <= 0) {
                    jsonResponse(422, ['success' => false, 'message' => 'Select a valid inventory item to restock.']);
                }

                if ($restockQuantity <= 0) {
                    jsonResponse(422, ['success' => false, 'message' => 'Restock quantity must be greater than 0.']);
                }

                $pdo->prepare(
                    'UPDATE inventory
                     SET stock_Quantity = COALESCE(stock_Quantity, 0) + :restockQuantity
                     WHERE inventory_ID = :id'
                )->execute([
                    ':restockQuantity' => $restockQuantity,
                    ':id' => $inventoryId,
                ]);
            } else {
                $varietyId = findIdByName($pdo, 'variety', 'variety_ID', 'variety_Name', (string) ($values['variety'] ?? ''));
                $typeId = findIdByName($pdo, 'type', 'type_ID', 'type_Name', (string) ($values['type'] ?? ''));
                $sizeId = findIdByName($pdo, 'size', 'size_ID', 'size_Name', (string) ($values['size'] ?? ''));
                if ($varietyId === null || $typeId === null || $sizeId === null) {
                    jsonResponse(422, ['success' => false, 'message' => 'Select a valid variety, type, and size.']);
                }

                $currentInventoryId = $rowId !== '' ? extractDbId($rowId, 'inventory-') : 0;
                $duplicateInventoryQuery = $pdo->prepare(
                    'SELECT inventory_ID
                     FROM inventory
                     WHERE variety_ID = :varietyId
                       AND type_ID = :typeId
                       AND size_ID = :sizeId
                       AND ' . activeRecordSql('inventory') . '
                       AND inventory_ID <> :currentId
                     LIMIT 1'
                );
                $duplicateInventoryQuery->execute([
                    ':varietyId' => $varietyId,
                    ':typeId' => $typeId,
                    ':sizeId' => $sizeId,
                    ':currentId' => $currentInventoryId,
                ]);
                if ($duplicateInventoryQuery->fetchColumn()) {
                    jsonResponse(409, [
                        'success' => false,
                        'message' => 'This product combination already exists.',
                    ]);
                }

                $existingPath = '';
                if ($rowId !== '') {
                    $existingImageQuery = $pdo->prepare('SELECT image_Path FROM inventory WHERE inventory_ID = :id LIMIT 1');
                    $existingImageQuery->execute([':id' => $currentInventoryId]);
                    $existingPath = (string) ($existingImageQuery->fetchColumn() ?: '');
                }

                $storedImagePath = normalizeInventoryImagePath($existingPath);
                $imageDataUrl = trim((string) ($values['imageDataUrl'] ?? ''));
                if ($imageDataUrl !== '') {
                    $varietyHierarchy = fetchVarietyHierarchyNames($pdo, $varietyId);
                    if (!is_array($varietyHierarchy)) {
                        jsonResponse(422, ['success' => false, 'message' => 'Select a valid variety.']);
                    }

                    $targetDirectory = ensureProductImageDirectory(
                        (string) ($varietyHierarchy['category'] ?? ''),
                        (string) ($varietyHierarchy['plant'] ?? ''),
                        (string) ($varietyHierarchy['variety'] ?? '')
                    );
                    $storedImagePath = storeInventoryImageFromDataUrl($imageDataUrl, $targetDirectory, $existingPath);
                }

                $data = [
                    ':varietyId' => $varietyId,
                    ':typeId' => $typeId,
                    ':sizeId' => $sizeId,
                    ':costPrice' => (float) ($values['costPrice'] ?? 0),
                    ':price' => (float) ($values['price'] ?? 0),
                    ':stockQuantity' => (int) ($values['quantity'] ?? $values['availableQuantity'] ?? 0),
                    ':imagePath' => $storedImagePath !== '' ? $storedImagePath : null,
                ];
                $categoryMargin = fetchCategoryMarginByVarietyId($pdo, $varietyId);
                if ($categoryMargin === null) {
                    jsonResponse(422, ['success' => false, 'message' => 'Unable to determine the category profit margin for this variety.']);
                }

                $minimumSellingPrice = minimumSellingPriceForMargin((float) $data[':costPrice'], (float) $categoryMargin);
                if ((float) $data[':price'] < $minimumSellingPrice) {
                    jsonResponse(422, [
                        'success' => false,
                        'message' => sprintf(
                            'Selling price must be at least %s to meet the %.2f%% category profit margin.',
                            number_format($minimumSellingPrice, 2, '.', ''),
                            (float) $categoryMargin
                        ),
                    ]);
                }

                if ($rowId !== '') {
                    $data[':id'] = $currentInventoryId;
                    $pdo->prepare(
                        'UPDATE inventory
                         SET variety_ID = :varietyId,
                             type_ID = :typeId,
                             size_ID = :sizeId,
                             cost_Price = :costPrice,
                             selling_Price = :price,
                             stock_Quantity = :stockQuantity,
                             image_Path = :imagePath,
                             is_Active = 1
                         WHERE inventory_ID = :id'
                    )->execute($data);
                } else {
                    $pdo->prepare(
                        'INSERT INTO inventory (variety_ID, type_ID, size_ID, cost_Price, selling_Price, stock_Quantity, image_Path, is_Active)
                         VALUES (:varietyId, :typeId, :sizeId, :costPrice, :price, :stockQuantity, :imagePath, 1)'
                    )->execute($data);
                }
            }
            break;

        default:
            jsonResponse(422, [
                'success' => false,
                'message' => 'Unsupported catalog tab.',
            ]);
    }

    $pdo->commit();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(409, [
        'success' => false,
        'message' => 'Unable to save catalog changes right now.',
        'error' => $exception->getMessage(),
    ]);
}

jsonResponse(200, [
    'success' => true,
    'catalog' => fetchAdminCatalog($pdo),
]);
