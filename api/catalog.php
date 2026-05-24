<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function categoryKeyFromName(string $name): string
{
    return match (strtolower(trim($name))) {
        'fruit-bearing' => 'fruit-bearing',
        'ornamental' => 'ornamental',
        'forest trees' => 'forest-trees',
        default => strtolower(preg_replace('/[^a-z0-9]+/i', '-', trim($name)) ?? ''),
    };
}

$pdo = getDatabaseConnection();

$catalogQuery = $pdo->query(
    'SELECT
        c.category_ID,
        c.category_Name,
        p.plant_ID,
        p.plant_Name,
        p.plant_Description,
        v.variety_ID,
        v.variety_Name,
        v.variety_Description,
        i.inventory_ID,
        i.selling_Price,
        i.stock_Quantity,
        i.image_Path,
        t.type_Name,
        s.size_Name,
        s.size_In_Inches
     FROM category c
     INNER JOIN plant p ON p.category_ID = c.category_ID
     INNER JOIN variety v ON v.plant_ID = p.plant_ID
     LEFT JOIN inventory i ON i.variety_ID = v.variety_ID
     LEFT JOIN type t ON t.type_ID = i.type_ID
     LEFT JOIN size s ON s.size_ID = i.size_ID
     WHERE ' . activeRecordSql('c') . '
       AND ' . activeRecordSql('p') . '
       AND ' . activeRecordSql('v') . '
       AND (i.inventory_ID IS NULL OR ' . activeRecordSql('i') . ')
     ORDER BY c.category_ID, p.plant_Name, v.variety_Name, t.type_Name, s.size_In_Inches, s.size_Name'
);

$seasonQuery = $pdo->query(
    'SELECT
        p.plant_ID,
        s.season_Name,
        s.start_Date,
        s.end_Date,
        s.discount_Percentage
     FROM plant p
     INNER JOIN category c ON c.category_ID = p.category_ID
     INNER JOIN plant_discount_season pds ON pds.plant_ID = p.plant_ID
     INNER JOIN season s ON s.season_ID = pds.season_ID
     WHERE ' . activeRecordSql('p') . '
       AND ' . activeRecordSql('c')
);

$seasonMap = [];
foreach ($seasonQuery as $row) {
    $plantId = (int) $row['plant_ID'];
    $seasonMap[$plantId][] = [
        'name' => (string) $row['season_Name'],
        'startDate' => (string) $row['start_Date'],
        'endDate' => (string) $row['end_Date'],
        'discountPercentage' => (float) $row['discount_Percentage'],
    ];
}

$typeGuide = $pdo->query(
    'SELECT type_ID, type_Name, type_Description, best_For, maturity_time
     FROM type
     ORDER BY type_Name ASC, type_ID ASC'
)->fetchAll();

$catalog = [];
foreach ($catalogQuery as $row) {
    $categoryName = (string) $row['category_Name'];
    $categoryKey = categoryKeyFromName($categoryName);
    $plantId = (int) $row['plant_ID'];
    $plantName = (string) $row['plant_Name'];

    if (!isset($catalog[$categoryKey])) {
        $catalog[$categoryKey] = [
            'label' => $categoryName,
            'plants' => [],
        ];
    }

    if (!isset($catalog[$categoryKey]['plants'][$plantName])) {
        $catalog[$categoryKey]['plants'][$plantName] = [
            'id' => $plantId,
            'description' => (string) ($row['plant_Description'] ?? ''),
            'seasons' => $seasonMap[$plantId] ?? [],
            'types' => [],
            'varieties' => [],
        ];
    }

    $varietyId = (int) $row['variety_ID'];
    $varietyKey = null;

    foreach ($catalog[$categoryKey]['plants'][$plantName]['varieties'] as $index => $variety) {
        if ((int) ($variety['id'] ?? 0) === $varietyId) {
            $varietyKey = $index;
            break;
        }
    }

    if ($varietyKey === null) {
        $catalog[$categoryKey]['plants'][$plantName]['varieties'][] = [
            'id' => $varietyId,
            'name' => (string) $row['variety_Name'],
            'description' => (string) ($row['variety_Description'] ?? ''),
            'price' => (float) ($row['selling_Price'] ?? 0),
            'img' => resolveInventoryImagePath(
                (string) ($row['image_Path'] ?? ''),
                (string) ($row['category_Name'] ?? ''),
                (string) ($row['plant_Name'] ?? ''),
                (string) ($row['variety_Name'] ?? '')
            ),
            'types' => [],
            'sizes' => [],
            'combinations' => [],
        ];
        $varietyKey = array_key_last($catalog[$categoryKey]['plants'][$plantName]['varieties']);
    }

    $typeName = trim((string) ($row['type_Name'] ?? ''));
    $sizeName = trim((string) ($row['size_Name'] ?? ''));
    $combination = null;

    if ($typeName !== '' && $sizeName !== '') {
        $combination = [
            'inventoryId' => (int) ($row['inventory_ID'] ?? 0),
            'type' => $typeName,
            'size' => $sizeName,
            'sizeInInches' => isset($row['size_In_Inches']) ? (float) $row['size_In_Inches'] : null,
            'price' => (float) ($row['selling_Price'] ?? 0),
            'stockQuantity' => (int) ($row['stock_Quantity'] ?? 0),
            'img' => resolveInventoryImagePath(
                (string) ($row['image_Path'] ?? ''),
                (string) ($row['category_Name'] ?? ''),
                (string) ($row['plant_Name'] ?? ''),
                (string) ($row['variety_Name'] ?? '')
            ),
        ];
    }

    if ($combination !== null) {
        $catalog[$categoryKey]['plants'][$plantName]['varieties'][$varietyKey]['combinations'][] = $combination;
        $catalog[$categoryKey]['plants'][$plantName]['varieties'][$varietyKey]['price'] = (float) ($row['selling_Price'] ?? 0);
        if (
            $catalog[$categoryKey]['plants'][$plantName]['varieties'][$varietyKey]['img'] === ''
            && $combination['img'] !== ''
        ) {
            $catalog[$categoryKey]['plants'][$plantName]['varieties'][$varietyKey]['img'] = $combination['img'];
        }
    }

    $varietyTypes = $catalog[$categoryKey]['plants'][$plantName]['varieties'][$varietyKey]['types'];
    if ($typeName !== '' && !in_array($typeName, $varietyTypes, true)) {
        $catalog[$categoryKey]['plants'][$plantName]['varieties'][$varietyKey]['types'][] = $typeName;
    }

    $varietySizes = $catalog[$categoryKey]['plants'][$plantName]['varieties'][$varietyKey]['sizes'];
    if ($sizeName !== '' && !in_array($sizeName, $varietySizes, true)) {
        $catalog[$categoryKey]['plants'][$plantName]['varieties'][$varietyKey]['sizes'][] = $sizeName;
    }

    $plantTypes = $catalog[$categoryKey]['plants'][$plantName]['types'];
    if ($typeName !== '' && !in_array($typeName, $plantTypes, true)) {
        $catalog[$categoryKey]['plants'][$plantName]['types'][] = $typeName;
    }
}

foreach ($catalog as $categoryKey => $categoryData) {
    foreach ($categoryData['plants'] as $plantName => $plantData) {
        $filteredVarieties = array_values(array_filter(
            $plantData['varieties'],
            static fn (array $variety): bool => !empty($variety['combinations'])
        ));

        if ($filteredVarieties === []) {
            unset($catalog[$categoryKey]['plants'][$plantName]);
            continue;
        }

        $catalog[$categoryKey]['plants'][$plantName]['varieties'] = $filteredVarieties;
        $catalog[$categoryKey]['plants'][$plantName]['types'] = array_values(array_unique(array_filter(
            array_merge(...array_map(
                static fn (array $variety): array => $variety['types'] ?? [],
                $filteredVarieties
            ))
        )));
    }

    if ($catalog[$categoryKey]['plants'] === []) {
        unset($catalog[$categoryKey]);
    }
}

jsonResponse(200, [
    'success' => true,
    'data' => $catalog,
    'typeGuide' => array_map(static fn (array $row): array => [
        'id' => (int) ($row['type_ID'] ?? 0),
        'name' => trim((string) ($row['type_Name'] ?? '')),
        'description' => trim((string) ($row['type_Description'] ?? '')),
        'bestFor' => trim((string) ($row['best_For'] ?? '')),
        'maturityTime' => $row['maturity_time'] !== null ? (string) ((int) $row['maturity_time']) : '',
    ], $typeGuide),
]);
