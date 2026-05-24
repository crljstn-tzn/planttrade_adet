<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function requireAuthenticatedUser(): array
{
    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        jsonResponse(401, [
            'success' => false,
            'authenticated' => false,
            'message' => 'You need to log in first.',
        ]);
    }

    return $_SESSION['user'];
}

function buildCartItemLabel(array $row): string
{
    $type = trim((string) ($row['type_Name'] ?? ''));
    $size = trim((string) ($row['size_Name'] ?? ''));
    $parts = array_values(array_filter([$type, $size], static fn ($value) => $value !== ''));

    return implode(', ', $parts);
}

function splitVariationLabel(string $value): array
{
    $parts = array_map(
        static fn (string $part): string => trim($part),
        explode(',', $value)
    );

    return [
        $parts[0] ?? '',
        $parts[1] ?? '',
    ];
}

function buildCartMergeKey(array $item): string
{
    $inventoryId = (int) ($item['inventoryId'] ?? 0);
    if ($inventoryId > 0) {
        return 'inventory:' . $inventoryId;
    }

    return 'variation:' .
        strtolower(trim((string) ($item['productName'] ?? ''))) .
        '::' .
        strtolower(trim((string) ($item['variation'] ?? '')));
}

function normalizeCartItems(array $items): array
{
    $merged = [];
    $indexByKey = [];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $quantity = max(0, (int) ($item['quantity'] ?? 0));
        if ($quantity <= 0) {
            continue;
        }

        $normalized = [
            'productName' => trim((string) ($item['productName'] ?? '')),
            'variation' => trim((string) ($item['variation'] ?? '')),
            'unitPrice' => (float) ($item['unitPrice'] ?? 0),
            'quantity' => $quantity,
            'selected' => (bool) ($item['selected'] ?? false),
            'img' => (string) ($item['img'] ?? ''),
            'inventoryId' => (int) ($item['inventoryId'] ?? 0),
        ];

        $mergeKey = buildCartMergeKey($normalized);
        if (!array_key_exists($mergeKey, $indexByKey)) {
            $indexByKey[$mergeKey] = count($merged);
            $merged[] = $normalized;
            continue;
        }

        $existingIndex = $indexByKey[$mergeKey];
        $merged[$existingIndex]['quantity'] += $normalized['quantity'];
        $merged[$existingIndex]['selected'] = $merged[$existingIndex]['selected'] || $normalized['selected'];

        if ($normalized['unitPrice'] > 0) {
            $merged[$existingIndex]['unitPrice'] = $normalized['unitPrice'];
        }
        if ($normalized['img'] !== '') {
            $merged[$existingIndex]['img'] = $normalized['img'];
        }
        if ($normalized['inventoryId'] > 0) {
            $merged[$existingIndex]['inventoryId'] = $normalized['inventoryId'];
        }
        if ($merged[$existingIndex]['productName'] === '' && $normalized['productName'] !== '') {
            $merged[$existingIndex]['productName'] = $normalized['productName'];
        }
        if ($merged[$existingIndex]['variation'] === '' && $normalized['variation'] !== '') {
            $merged[$existingIndex]['variation'] = $normalized['variation'];
        }
    }

    return $merged;
}

function resolveInventoryId(PDO $pdo, string $productName, string $variation): int
{
    [$typeName, $sizeName] = splitVariationLabel($variation);
    $productName = trim($productName);

    if ($productName === '' || $typeName === '' || $sizeName === '') {
        return 0;
    }

    $inventoryQuery = $pdo->prepare(
        'SELECT i.inventory_ID
         FROM inventory i
         INNER JOIN variety v ON v.variety_ID = i.variety_ID
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         INNER JOIN category c ON c.category_ID = p.category_ID
         LEFT JOIN type t ON t.type_ID = i.type_ID
         LEFT JOIN size s ON s.size_ID = i.size_ID
         WHERE (v.variety_Name = :productName OR p.plant_Name = :productName)
           AND t.type_Name = :typeName
           AND s.size_Name = :sizeName
           AND ' . activeRecordSql('i') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('c') . '
         LIMIT 1'
    );
    $inventoryQuery->execute([
        ':productName' => $productName,
        ':typeName' => $typeName,
        ':sizeName' => $sizeName,
    ]);

    return (int) ($inventoryQuery->fetchColumn() ?: 0);
}

$sessionUser = requireAuthenticatedUser();
$userId = (int) ($sessionUser['id'] ?? 0);
$pdo = getDatabaseConnection();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $cartItemsQuery = $pdo->prepare(
        'SELECT
            ci.inventory_ID,
            ci.quantity,
            i.selling_Price,
            i.image_Path,
            cat.category_Name,
            p.plant_Name,
            v.variety_Name,
            t.type_Name,
            s.size_Name
         FROM cart c
         INNER JOIN cart_item ci ON ci.cart_ID = c.cart_ID
         INNER JOIN inventory i ON i.inventory_ID = ci.inventory_ID
         INNER JOIN variety v ON v.variety_ID = i.variety_ID
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         INNER JOIN category cat ON cat.category_ID = p.category_ID
         LEFT JOIN type t ON t.type_ID = i.type_ID
         LEFT JOIN size s ON s.size_ID = i.size_ID
         WHERE c.user_ID = :userId
           AND ' . activeRecordSql('i') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('cat') . '
         ORDER BY ci.cart_Item_ID ASC'
    );
    $cartItemsQuery->execute([
        ':userId' => $userId,
    ]);

    $items = [];
    foreach ($cartItemsQuery as $row) {
        $productName = trim((string) ($row['variety_Name'] ?? ''));
        if ($productName === '') {
            $productName = trim((string) ($row['plant_Name'] ?? 'Plant Item'));
        }

        $items[] = [
            'productName' => $productName,
            'variation' => buildCartItemLabel($row),
            'unitPrice' => (float) ($row['selling_Price'] ?? 0),
            'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
            'selected' => false,
            'img' => resolveInventoryImagePath(
                (string) ($row['image_Path'] ?? ''),
                (string) ($row['category_Name'] ?? ''),
                (string) ($row['plant_Name'] ?? ''),
                (string) ($row['variety_Name'] ?? '')
            ),
            'inventoryId' => (int) ($row['inventory_ID'] ?? 0),
        ];
    }

    $items = normalizeCartItems($items);

    jsonResponse(200, [
        'success' => true,
        'authenticated' => true,
        'items' => $items,
    ]);
}

requirePost();

$payload = readJsonInput();
$items = $payload['items'] ?? [];

if (!is_array($items)) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Cart items payload must be an array.',
    ]);
}

$normalizedItems = [];
foreach ($items as $item) {
    if (!is_array($item)) {
        continue;
    }

    $inventoryId = (int) ($item['inventoryId'] ?? 0);
    if ($inventoryId <= 0) {
        $inventoryId = resolveInventoryId(
            $pdo,
            (string) ($item['productName'] ?? ''),
            (string) ($item['variation'] ?? '')
        );
    }
    $quantity = max(0, (int) ($item['quantity'] ?? 0));

    if ($inventoryId <= 0 || $quantity <= 0) {
        continue;
    }

    $normalizedItems[] = [
        'productName' => (string) ($item['productName'] ?? ''),
        'variation' => (string) ($item['variation'] ?? ''),
        'unitPrice' => (float) ($item['unitPrice'] ?? 0),
        'inventoryId' => $inventoryId,
        'quantity' => $quantity,
        'selected' => (bool) ($item['selected'] ?? false),
        'img' => (string) ($item['img'] ?? ''),
    ];
}

$normalizedItems = normalizeCartItems($normalizedItems);

try {
    $pdo->beginTransaction();

    $cartIdQuery = $pdo->prepare(
        'SELECT cart_ID
         FROM cart
         WHERE user_ID = :userId
         ORDER BY cart_ID DESC
         LIMIT 1
         FOR UPDATE'
    );
    $cartIdQuery->execute([
        ':userId' => $userId,
    ]);

    $cartId = (int) ($cartIdQuery->fetchColumn() ?: 0);
    if ($cartId <= 0) {
        $createCartQuery = $pdo->prepare(
            'INSERT INTO cart (user_ID) VALUES (:userId)'
        );
        $createCartQuery->execute([
            ':userId' => $userId,
        ]);
        $cartId = (int) $pdo->lastInsertId();
    }

    $deleteItemsQuery = $pdo->prepare(
        'DELETE FROM cart_item WHERE cart_ID = :cartId'
    );
    $deleteItemsQuery->execute([
        ':cartId' => $cartId,
    ]);

    if ($normalizedItems !== []) {
        $inventoryIds = array_values(array_unique(array_map(
            static fn (array $item): int => $item['inventoryId'],
            $normalizedItems
        )));
        $placeholders = implode(',', array_fill(0, count($inventoryIds), '?'));

        $inventoryLookup = $pdo->prepare(
            "SELECT i.inventory_ID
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
        $inventoryLookup->execute($inventoryIds);
        $validInventoryIds = array_map('intval', $inventoryLookup->fetchAll(PDO::FETCH_COLUMN));
        $validInventoryLookup = array_fill_keys($validInventoryIds, true);

        $nextCartItemId = (int) $pdo->query(
            'SELECT COALESCE(MAX(cart_Item_ID), 0) FROM cart_item'
        )->fetchColumn();

        $insertCartItemQuery = $pdo->prepare(
            'INSERT INTO cart_item (cart_Item_ID, cart_ID, inventory_ID, quantity)
             VALUES (:cartItemId, :cartId, :inventoryId, :quantity)'
        );

        foreach ($normalizedItems as $item) {
            if (!isset($validInventoryLookup[$item['inventoryId']])) {
                continue;
            }

            $nextCartItemId++;
            $insertCartItemQuery->execute([
                ':cartItemId' => $nextCartItemId,
                ':cartId' => $cartId,
                ':inventoryId' => $item['inventoryId'],
                ':quantity' => $item['quantity'],
            ]);
        }
    }

    $pdo->commit();
} catch (Throwable $throwable) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    jsonResponse(500, [
        'success' => false,
        'message' => 'Unable to save cart items right now.',
        'error' => $throwable->getMessage(),
    ]);
}

jsonResponse(200, [
    'success' => true,
    'authenticated' => true,
]);
