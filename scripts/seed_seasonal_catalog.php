<?php

declare(strict_types=1);

$dsn = 'mysql:host=127.0.0.1;dbname=planttrade2;charset=utf8mb4';
$username = 'root';
$password = '';

$catalog = [
    [
        'id' => 1,
        'name' => 'Fruit-bearing',
        'description' => 'Fruit-bearing trees and edible crop selections grown for home gardens, orchards, and productive landscapes.',
        'profit_margin' => 40.00,
        'threshold' => 100,
        'prune_plants' => true,
        'plants' => [
            ['plant' => 'Coconut', 'risk' => 'dry', 'description' => 'Coconut is a classic tropical palm valued for its versatile fruit, tall form, and long productive life.', 'varieties' => [
                ['name' => 'Macapuno', 'price' => 180],
                ['name' => 'Golden Dwarf Coconut', 'price' => 145],
                ['name' => 'Native Coconut', 'price' => 120],
            ]],
            ['plant' => 'Chico', 'risk' => 'dry', 'description' => 'Chico is a compact fruit tree known for its sweet brown fruit, glossy leaves, and dependable backyard appeal.', 'varieties' => [
                ['name' => 'Ponderosa', 'price' => 115],
                ['name' => 'Kalipkip', 'price' => 105],
            ]],
            ['plant' => 'Santol', 'risk' => 'dry', 'description' => 'Santol is a sturdy tropical tree appreciated for its broad canopy and tangy to sweet fruit.', 'varieties' => [
                ['name' => 'Bangkok Santol', 'price' => 135],
                ['name' => 'Native Santol', 'price' => 125],
            ]],
            ['plant' => 'Pili', 'risk' => 'dry', 'description' => 'Pili is a premium nut-bearing tree admired for its elegant habit and highly valued kernels.', 'varieties' => [
                ['name' => 'M. Orolfo', 'price' => 140],
                ['name' => 'Magayon', 'price' => 135],
            ]],
            ['plant' => 'Mango', 'risk' => 'rainy', 'description' => 'Mango is a well-loved tropical fruit tree prized for fragrant blossoms, dense foliage, and richly flavored fruit.', 'varieties' => [
                ['name' => 'Guimaras', 'price' => 145],
                ['name' => 'Apple', 'price' => 135],
                ['name' => 'King', 'price' => 150],
                ['name' => 'Queen', 'price' => 150],
                ['name' => 'Catimon', 'price' => 155],
            ]],
            ['plant' => 'Calamansi', 'risk' => 'both', 'description' => 'Calamansi is a compact citrus favorite with glossy foliage and aromatic fruit ideal for home gardens.', 'varieties' => [
                ['name' => 'Regular', 'price' => 85],
                ['name' => 'Waling', 'price' => 95],
            ]],
            ['plant' => 'Rambutan', 'risk' => 'both', 'description' => 'Rambutan is a lush tropical fruit tree recognized for its vibrant hairy fruit and dense green canopy.', 'varieties' => [
                ['name' => 'Maharlika', 'price' => 160],
                ['name' => 'Rongrien', 'price' => 150],
            ]],
            ['plant' => 'Lanzones', 'risk' => 'both', 'description' => 'Lanzones is a sought-after fruit tree known for its smooth clusters of sweet, translucent fruit.', 'varieties' => [
                ['name' => 'Paete', 'price' => 155],
                ['name' => 'Longkong', 'price' => 165],
            ]],
            ['plant' => 'Caimito', 'risk' => 'both', 'description' => 'Caimito, or star apple, is admired for its ornamental foliage and smooth, sweet fruit.', 'varieties' => [
                ['name' => 'Purple', 'price' => 130],
                ['name' => 'Green', 'price' => 125],
            ]],
            ['plant' => 'Cacao', 'risk' => 'both', 'description' => 'Cacao is an understory tropical crop grown for its pods, which produce the beans used for chocolate.', 'varieties' => [
                ['name' => 'UF18', 'price' => 135],
                ['name' => 'BR25', 'price' => 145],
            ]],
            ['plant' => 'Banana', 'risk' => 'both', 'description' => 'Banana is a fast-growing, highly productive tropical plant valued for its broad foliage and dependable fruiting habit.', 'varieties' => [
                ['name' => 'Lakatan', 'price' => 105],
                ['name' => 'Latundan', 'price' => 95],
            ]],
            ['plant' => 'Langka', 'risk' => 'both', 'description' => 'Langka, or jackfruit, is a bold tropical tree known for its large fruits and vigorous branching structure.', 'varieties' => [
                ['name' => 'EVIARC Sweet', 'price' => 145],
                ['name' => 'Latexless Langka', 'price' => 150],
            ]],
        ],
    ],
    [
        'id' => 2,
        'name' => 'Ornamental',
        'description' => 'Decorative foliage and landscape plants chosen for structure, color, and visual interest in gardens and interiors.',
        'profit_margin' => 50.00,
        'threshold' => 80,
        'prune_plants' => false,
        'plants' => [
            ['plant' => 'Bougainvillea', 'risk' => 'none', 'description' => 'Bougainvillea is a vibrant flowering ornamental celebrated for its colorful bracts and sprawling growth habit.', 'varieties' => [
                ['name' => 'Singapore Pink', 'price' => 95],
                ['name' => 'California Gold', 'price' => 105],
            ]],
            ['plant' => 'Snake Plant', 'risk' => 'none', 'description' => 'Snake Plant is a hardy upright foliage plant prized for its sculptural leaves and low-maintenance nature.', 'varieties' => [
                ['name' => 'Laurentii', 'price' => 80],
                ['name' => 'Moonshine', 'price' => 90],
            ]],
            ['plant' => 'Calathea', 'risk' => 'both', 'description' => 'Calathea is a collector-friendly foliage plant loved for its patterned leaves and elegant tropical character.', 'varieties' => [
                ['name' => 'Medallion', 'price' => 140],
                ['name' => 'Orbifolia', 'price' => 155],
            ]],
            ['plant' => 'Bamboo', 'risk' => 'both', 'description' => 'Bamboo brings height, movement, and a clean tropical look to landscapes, borders, and screening plantings.', 'varieties' => [
                ['name' => 'Chinese Bamboo', 'price' => 135],
                ['name' => 'Yellow Bamboo', 'price' => 145],
                ['name' => 'Giant Bamboo', 'price' => 165],
                ['name' => 'Thai Bamboo', 'price' => 155],
            ]],
        ],
    ],
    [
        'id' => 3,
        'name' => 'Forest Trees',
        'description' => 'Timber, native, and shade tree selections suited for reforestation, open landscapes, and long-term planting.',
        'profit_margin' => 20.00,
        'threshold' => 150,
        'prune_plants' => false,
        'plants' => [
            ['plant' => 'Narra', 'risk' => 'dry', 'description' => 'Narra is a prized native hardwood tree known for its strong form, broad canopy, and lasting landscape value.', 'varieties' => [
                ['name' => 'Red Narra', 'price' => 160],
                ['name' => 'Yellow Narra', 'price' => 170],
            ]],
            ['plant' => 'Mahogany', 'risk' => 'dry', 'description' => 'Mahogany is a widely planted timber tree appreciated for its straight growth and durable wood.', 'varieties' => [
                ['name' => 'Big-Leaf Mahogany', 'price' => 145],
                ['name' => 'African Mahogany', 'price' => 155],
            ]],
            ['plant' => 'Baligang', 'risk' => 'dry', 'description' => 'Baligang is a useful long-term tree selection valued for its sturdy growth and landscape presence.', 'varieties' => [
                ['name' => 'Lipote', 'price' => 125],
                ['name' => 'Sweet Lipote', 'price' => 135],
            ]],
            ['plant' => 'African Talisay', 'risk' => 'dry', 'description' => 'African Talisay is a handsome shade tree with layered branching and broad leaves that create a strong visual canopy.', 'varieties' => [
                ['name' => 'Regular African Talisay', 'price' => 130],
                ['name' => 'Variegated African Talisay', 'price' => 145],
            ]],
            ['plant' => 'Indian Tree', 'risk' => 'dry', 'description' => 'Indian Tree is grown for its graceful branching habit and distinctive ornamental silhouette.', 'varieties' => [
                ['name' => 'Pendula', 'price' => 135],
                ['name' => 'Angustifolia', 'price' => 145],
            ]],
            ['plant' => 'Madre de Agua', 'risk' => 'dry', 'description' => 'Madre de Agua is a fast-growing utility tree often used for forage, living fences, and soil improvement.', 'varieties' => [
                ['name' => 'Madre de Agua Cuttings', 'price' => 55],
                ['name' => 'Madre de Agua Seedlings', 'price' => 100],
            ]],
            ['plant' => 'Kamagong', 'risk' => 'rainy', 'description' => 'Kamagong is a slow-growing premium hardwood tree respected for its dense wood and stately character.', 'varieties' => [
                ['name' => 'Mabolo', 'price' => 180],
                ['name' => 'Seedless Mabolo', 'price' => 195],
            ]],
            ['plant' => 'Alocaria Pine Tree', 'risk' => 'both', 'description' => 'Alocaria Pine Tree offers a neat conical form and soft needle texture that suits formal and tropical landscapes alike.', 'varieties' => [
                ['name' => 'Norfolk Island Pine', 'price' => 150],
                ['name' => 'Compacta', 'price' => 165],
            ]],
        ],
    ],
];

$seasonDefinitions = [
    'dry_standard' => ['name' => 'dry', 'start' => '2026-03-01', 'end' => '2026-05-31', 'discount' => 5.00],
    'rainy_standard' => ['name' => 'rainy', 'start' => '2026-06-01', 'end' => '2026-11-30', 'discount' => 5.00],
    'dry_high' => ['name' => 'dry', 'start' => '2026-03-01', 'end' => '2026-05-31', 'discount' => 5.00],
    'rainy_high' => ['name' => 'rainy', 'start' => '2026-06-01', 'end' => '2026-11-30', 'discount' => 5.00],
];

function deletePlantTree(PDO $pdo, int $plantId): void
{
    $varietyIds = $pdo->prepare('SELECT variety_ID FROM variety WHERE plant_ID = :plant_id');
    $varietyIds->execute([':plant_id' => $plantId]);
    $ids = array_map('intval', array_column($varietyIds->fetchAll(), 'variety_ID'));

    if ($ids !== []) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM inventory WHERE variety_ID IN ($placeholders)")->execute($ids);
        $pdo->prepare("DELETE FROM variety WHERE variety_ID IN ($placeholders)")->execute($ids);
    }

    $pdo->prepare('DELETE FROM plant_discount_season WHERE plant_ID = ?')->execute([$plantId]);
    $pdo->prepare('DELETE FROM plant WHERE plant_ID = ?')->execute([$plantId]);
}

function deleteVarietyBranch(PDO $pdo, int $varietyId): void
{
    $pdo->prepare('DELETE FROM inventory WHERE variety_ID = ?')->execute([$varietyId]);
    $pdo->prepare('DELETE FROM variety WHERE variety_ID = ?')->execute([$varietyId]);
}

function resolveDefaultType(string $categoryName, string $risk, string $varietyName): string
{
    $normalizedVarietyName = strtolower($varietyName);
    if (str_contains($normalizedVarietyName, 'cutting')) {
        return 'Cutting';
    }

    if ($categoryName !== 'Fruit-bearing') {
        return 'Seed-Grown';
    }

    return match ($risk) {
        'rainy', 'both' => 'Grafted',
        default => 'Seed-Grown',
    };
}

function resolveSaleSeason(string $risk): string
{
    return match ($risk) {
        'rainy' => 'rainy',
        default => 'dry',
    };
}

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $saleSeasonColumnExists = $pdo->query("SHOW COLUMNS FROM plant LIKE 'sale_Season'")->fetch();
    if (!$saleSeasonColumnExists) {
        $pdo->exec("ALTER TABLE plant ADD COLUMN sale_Season ENUM('dry','rainy') NOT NULL DEFAULT 'dry' AFTER plant_Description");
    }

    $pdo->beginTransaction();

    $upsertCategory = $pdo->prepare(
        'INSERT INTO category (category_ID, category_Name, category_Description, profit_Margin, overstock_Threshold)
         VALUES (:id, :name, :description, :profit_margin, :threshold)
         ON DUPLICATE KEY UPDATE
           category_Name = VALUES(category_Name),
           category_Description = VALUES(category_Description),
           profit_Margin = VALUES(profit_Margin),
           overstock_Threshold = VALUES(overstock_Threshold)'
    );

    $findSeason = $pdo->prepare(
        'SELECT season_ID FROM season
         WHERE season_Name = :name AND start_Date = :start_date AND end_Date = :end_date AND discount_Percentage = :discount
         LIMIT 1'
    );
    $insertSeason = $pdo->prepare(
        'INSERT INTO season (season_Name, start_Date, end_Date, discount_Percentage)
         VALUES (:name, :start_date, :end_date, :discount)'
    );

    $findType = $pdo->prepare('SELECT type_ID FROM type WHERE type_Name = :name LIMIT 1');
    $insertType = $pdo->prepare(
        'INSERT INTO type (type_Name, type_Description, best_For, maturity_time)
         VALUES (:name, :description, :best_for, :maturity_time)'
    );

    $findSize = $pdo->prepare('SELECT size_ID FROM size WHERE size_Name = :name LIMIT 1');
    $insertSize = $pdo->prepare('INSERT INTO size (size_Name, size_In_Inches) VALUES (:name, :size_in_inches)');

    $categoryInventoryTargets = [
        'Fruit-bearing' => ['standard' => 30, 'low' => 5],
        'Ornamental' => ['standard' => 30, 'low' => 10],
        'Forest Trees' => ['standard' => 50, 'low' => 25],
    ];
    $categoryLowStockApplied = [];

    $findPlant = $pdo->prepare('SELECT plant_ID FROM plant WHERE category_ID = :category_id AND plant_Name = :plant_name LIMIT 1');
    $insertPlant = $pdo->prepare(
        'INSERT INTO plant (category_ID, plant_Name, plant_Description, sale_Season)
         VALUES (:category_id, :plant_name, :plant_description, :sale_season)'
    );
    $updatePlant = $pdo->prepare(
        'UPDATE plant
         SET plant_Description = :plant_description,
             sale_Season = :sale_season
         WHERE plant_ID = :plant_id'
    );

    $findVariety = $pdo->prepare('SELECT variety_ID FROM variety WHERE plant_ID = :plant_id AND variety_Name = :variety_name LIMIT 1');
    $insertVariety = $pdo->prepare(
        'INSERT INTO variety (plant_ID, variety_Name, variety_Description, is_Active)
         VALUES (:plant_id, :variety_name, :variety_description, 1)'
    );
    $updateVariety = $pdo->prepare(
        'UPDATE variety
         SET variety_Description = :variety_description, is_Active = 1
         WHERE variety_ID = :variety_id'
    );

    $findInventoriesForVariety = $pdo->prepare(
        'SELECT inventory_ID, type_ID, size_ID
         FROM inventory
         WHERE variety_ID = :variety_id
         ORDER BY inventory_ID ASC'
    );
    $insertInventory = $pdo->prepare(
        'INSERT INTO inventory (variety_ID, type_ID, size_ID, cost_Price, selling_Price, stock_Quantity)
         VALUES (:variety_id, :type_id, :size_id, :cost_price, :selling_price, :stock_quantity)'
    );
    $updateInventory = $pdo->prepare(
        'UPDATE inventory
         SET type_ID = :type_id,
             size_ID = :size_id,
             cost_Price = :cost_price,
             selling_Price = :selling_price,
             stock_Quantity = :stock_quantity
         WHERE inventory_ID = :inventory_id'
    );
    $repointCartInventory = $pdo->prepare(
        'UPDATE cart_item
         SET inventory_ID = :target_inventory_id
         WHERE inventory_ID = :source_inventory_id'
    );
    $repointOrderInventory = $pdo->prepare(
        'UPDATE order_inclusion
         SET inventory_ID = :target_inventory_id
         WHERE inventory_ID = :source_inventory_id'
    );
    $deleteInventory = $pdo->prepare('DELETE FROM inventory WHERE inventory_ID = :inventory_id');

    $findPlantSeason = $pdo->prepare(
        'SELECT plant_season_ID FROM plant_discount_season WHERE plant_ID = :plant_id AND season_ID = :season_id LIMIT 1'
    );
    $nextPlantSeasonId = (int) $pdo->query('SELECT COALESCE(MAX(plant_season_ID), 0) + 1 FROM plant_discount_season')->fetchColumn();
    $insertPlantSeason = $pdo->prepare(
        'INSERT INTO plant_discount_season (plant_season_ID, plant_ID, season_ID)
         VALUES (:plant_season_id, :plant_id, :season_id)'
    );
    $deletePlantSeasons = $pdo->prepare('DELETE FROM plant_discount_season WHERE plant_ID = :plant_id');

    $typeDefinitions = [
        ['name' => 'Grafted', 'description' => 'Joined plant material for reliable fruiting.', 'best_for' => 'Fruit-bearing trees', 'maturity_time' => 2],
        ['name' => 'Marcotted', 'description' => 'Air-layered propagation for faster establishment.', 'best_for' => 'Select fruiting and ornamental plants', 'maturity_time' => 2],
        ['name' => 'Budded', 'description' => 'Budded material for true-to-type growth.', 'best_for' => 'Citrus and specialty fruit trees', 'maturity_time' => 2],
        ['name' => 'Cutting', 'description' => 'Propagated from cuttings for fast nursery turnover.', 'best_for' => 'Vines and easy propagation plants', 'maturity_time' => 1],
        ['name' => 'Seed-Grown', 'description' => 'Standard seed-grown nursery stock.', 'best_for' => 'General planting', 'maturity_time' => 3],
    ];

    $sizeDefinitions = [
        ['name' => 'Small', 'inches' => 12.00],
        ['name' => 'Medium', 'inches' => 24.00],
        ['name' => 'Large', 'inches' => 36.00],
        ['name' => 'XL', 'inches' => 48.00],
    ];

    $typeIds = [];
    foreach ($typeDefinitions as $type) {
        $findType->execute([':name' => $type['name']]);
        $typeId = $findType->fetchColumn();
        if (!$typeId) {
            $insertType->execute([
                ':name' => $type['name'],
                ':description' => $type['description'],
                ':best_for' => $type['best_for'],
                ':maturity_time' => $type['maturity_time'],
            ]);
            $typeId = (int) $pdo->lastInsertId();
        }
        $typeIds[$type['name']] = (int) $typeId;
    }

    $sizeIds = [];
    foreach ($sizeDefinitions as $size) {
        $findSize->execute([':name' => $size['name']]);
        $sizeId = $findSize->fetchColumn();
        if (!$sizeId) {
            $insertSize->execute([
                ':name' => $size['name'],
                ':size_in_inches' => $size['inches'],
            ]);
            $sizeId = (int) $pdo->lastInsertId();
        }
        $sizeIds[$size['name']] = (int) $sizeId;
    }

    $seasonIds = [];
    foreach ($seasonDefinitions as $key => $season) {
        $findSeason->execute([
            ':name' => $season['name'],
            ':start_date' => $season['start'],
            ':end_date' => $season['end'],
            ':discount' => $season['discount'],
        ]);
        $seasonId = $findSeason->fetchColumn();
        if (!$seasonId) {
            $insertSeason->execute([
                ':name' => $season['name'],
                ':start_date' => $season['start'],
                ':end_date' => $season['end'],
                ':discount' => $season['discount'],
            ]);
            $seasonId = (int) $pdo->lastInsertId();
        }
        $seasonIds[$key] = (int) $seasonId;
    }

    foreach ($catalog as $category) {
        $upsertCategory->execute([
            ':id' => $category['id'],
            ':name' => $category['name'],
            ':description' => $category['description'],
            ':profit_margin' => $category['profit_margin'],
            ':threshold' => $category['threshold'],
        ]);

        $allowedPlants = array_column($category['plants'], 'plant');

        if ($category['prune_plants']) {
            $existingPlants = $pdo->prepare('SELECT plant_ID, plant_Name FROM plant WHERE category_ID = :category_id');
            $existingPlants->execute([':category_id' => $category['id']]);
            foreach ($existingPlants as $existingPlant) {
                if (!in_array($existingPlant['plant_Name'], $allowedPlants, true)) {
                    deletePlantTree($pdo, (int) $existingPlant['plant_ID']);
                }
            }
        }

        foreach ($category['plants'] as $plant) {
            $risk = $plant['risk'];
            $plantDescription = $plant['description'];
            $saleSeason = resolveSaleSeason($risk);

            $findPlant->execute([
                ':category_id' => $category['id'],
                ':plant_name' => $plant['plant'],
            ]);
            $plantId = $findPlant->fetchColumn();

            if (!$plantId) {
                $insertPlant->execute([
                    ':category_id' => $category['id'],
                    ':plant_name' => $plant['plant'],
                    ':plant_description' => $plantDescription,
                    ':sale_season' => $saleSeason,
                ]);
                $plantId = (int) $pdo->lastInsertId();
            } else {
                $plantId = (int) $plantId;
                $updatePlant->execute([
                    ':plant_id' => $plantId,
                    ':plant_description' => $plantDescription,
                    ':sale_season' => $saleSeason,
                ]);
            }

            $allowedVarieties = array_column($plant['varieties'], 'name');
            $existingVarieties = $pdo->prepare('SELECT variety_ID, variety_Name FROM variety WHERE plant_ID = :plant_id');
            $existingVarieties->execute([':plant_id' => $plantId]);
            foreach ($existingVarieties as $existingVariety) {
                if (!in_array($existingVariety['variety_Name'], $allowedVarieties, true)) {
                    deleteVarietyBranch($pdo, (int) $existingVariety['variety_ID']);
                }
            }

            foreach ($plant['varieties'] as $variety) {
                $varietyDescription = $variety['name'] . ' is a nursery offering under ' . $plant['plant'] . ', prepared for healthy establishment and attractive growth.';
                $findVariety->execute([
                    ':plant_id' => $plantId,
                    ':variety_name' => $variety['name'],
                ]);
                $varietyId = $findVariety->fetchColumn();

                if (!$varietyId) {
                    $insertVariety->execute([
                        ':plant_id' => $plantId,
                        ':variety_name' => $variety['name'],
                        ':variety_description' => $varietyDescription,
                    ]);
                    $varietyId = (int) $pdo->lastInsertId();
                } else {
                    $varietyId = (int) $varietyId;
                    $updateVariety->execute([
                        ':variety_id' => $varietyId,
                        ':variety_description' => $varietyDescription,
                    ]);
                }

                $defaultType = resolveDefaultType($category['name'], $risk, $variety['name']);
                $defaultSize = $category['name'] === 'Ornamental' ? 'Small' : 'Medium';
                $referencePrice = (float) $variety['price'];
                $costPrice = round($referencePrice * 0.7, 2);
                $sellingPrice = round($costPrice * (1 + ((float) $category['profit_margin'] / 100)), 2);
                $categoryStockTargets = $categoryInventoryTargets[$category['name']] ?? ['standard' => 30, 'low' => 10];
                $eligibleForCategoryLowStock = match ($category['name']) {
                    'Fruit-bearing' => stripos($defaultType, 'graft') !== false,
                    default => true,
                };
                $useLowStockQuantity = !($categoryLowStockApplied[$category['name']] ?? false)
                    && $eligibleForCategoryLowStock;
                $stockQuantity = $useLowStockQuantity
                    ? (int) $categoryStockTargets['low']
                    : (int) $categoryStockTargets['standard'];
                $desiredTypeId = $typeIds[$defaultType];
                $desiredSizeId = $sizeIds[$defaultSize];

                $findInventoriesForVariety->execute([
                    ':variety_id' => $varietyId,
                ]);
                $inventoryRows = $findInventoriesForVariety->fetchAll();

                $canonicalInventoryId = null;
                foreach ($inventoryRows as $inventoryRow) {
                    if ((int) $inventoryRow['type_ID'] === $desiredTypeId && (int) $inventoryRow['size_ID'] === $desiredSizeId) {
                        $canonicalInventoryId = (int) $inventoryRow['inventory_ID'];
                        break;
                    }
                }

                if ($canonicalInventoryId === null && $inventoryRows !== []) {
                    $canonicalInventoryId = (int) $inventoryRows[0]['inventory_ID'];
                }

                if ($canonicalInventoryId === null) {
                    $insertInventory->execute([
                        ':variety_id' => $varietyId,
                        ':type_id' => $desiredTypeId,
                        ':size_id' => $desiredSizeId,
                        ':cost_price' => $costPrice,
                        ':selling_price' => $sellingPrice,
                        ':stock_quantity' => $stockQuantity,
                    ]);
                    $canonicalInventoryId = (int) $pdo->lastInsertId();
                } else {
                    $updateInventory->execute([
                        ':inventory_id' => $canonicalInventoryId,
                        ':type_id' => $desiredTypeId,
                        ':size_id' => $desiredSizeId,
                        ':cost_price' => $costPrice,
                        ':selling_price' => $sellingPrice,
                        ':stock_quantity' => $stockQuantity,
                    ]);
                }

                foreach ($inventoryRows as $inventoryRow) {
                    $inventoryId = (int) $inventoryRow['inventory_ID'];
                    if ($inventoryId === $canonicalInventoryId) {
                        continue;
                    }

                    $repointCartInventory->execute([
                        ':target_inventory_id' => $canonicalInventoryId,
                        ':source_inventory_id' => $inventoryId,
                    ]);
                    $repointOrderInventory->execute([
                        ':target_inventory_id' => $canonicalInventoryId,
                        ':source_inventory_id' => $inventoryId,
                    ]);
                    $deleteInventory->execute([
                        ':inventory_id' => $inventoryId,
                    ]);
                }

                if ($useLowStockQuantity) {
                    $categoryLowStockApplied[$category['name']] = true;
                }
            }

            $deletePlantSeasons->execute([':plant_id' => $plantId]);
            $seasonKeys = match ($saleSeason) {
                'rainy' => ['rainy_standard'],
                'dry' => ['dry_standard'],
                default => [],
            };

            foreach ($seasonKeys as $seasonKey) {
                $seasonId = $seasonIds[$seasonKey];
                $insertPlantSeason->execute([
                    ':plant_season_id' => $nextPlantSeasonId++,
                    ':plant_id' => $plantId,
                    ':season_id' => $seasonId,
                ]);
            }
        }
    }

    $pdo->commit();
    echo "Seasonal catalog seeded successfully.\n";
} catch (Throwable $throwable) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "Seed failed: " . $throwable->getMessage() . PHP_EOL);
    exit(1);
}
