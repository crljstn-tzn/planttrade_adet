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

function formatOrderDate(?string $value): string
{
    if ($value === null || trim($value) === '') {
        return '';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return '';
    }

    return date('M j, Y', $timestamp);
}

function formatPickupSummary(?string $value): string
{
    if ($value === null || trim($value) === '') {
        return '';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return '';
    }

    return 'Pick-up on ' . date('M j, Y \a\t g:i A', $timestamp);
}

function mapStatusLabel(?string $status): string
{
    return match (strtolower(trim((string) $status))) {
        'ready for pick-up' => 'Ready for Pick-up',
        'out for delivery' => 'Out for Delivery',
        'delivered' => 'Completed',
        'cancelled' => 'Cancelled',
        default => 'Pending',
    };
}

function canCancelOrderStatus(string $status): bool
{
    return !in_array(
        strtolower(trim($status)),
        ['ready for pick-up', 'out for delivery', 'delivered', 'cancelled'],
        true
    );
}

function buildCancelBlockReason(string $status, ?string $orderedAt): string
{
    $normalizedStatus = strtolower(trim($status));
    if ($normalizedStatus === 'cancelled') {
        return 'This order has already been cancelled.';
    }

    if ($normalizedStatus === 'ready for pick-up') {
        return 'Orders that are ready for pick-up can no longer be cancelled.';
    }

    if ($normalizedStatus === 'out for delivery') {
        return 'Orders that are out for delivery can no longer be cancelled.';
    }

    if ($normalizedStatus === 'delivered') {
        return 'Completed orders can no longer be cancelled.';
    }

    return '';
}

function canCancelOrder(string $status, ?string $orderedAt): bool
{
    return buildCancelBlockReason($status, $orderedAt) === '';
}

function canDeleteOrder(string $status): bool
{
    return in_array(
        strtolower(trim($status)),
        ['delivered', 'cancelled'],
        true
    );
}

function buildDeleteBlockReason(string $status): string
{
    $normalizedStatus = strtolower(trim($status));
    if ($normalizedStatus === 'cancelled') {
        return '';
    }

    if ($normalizedStatus === 'delivered') {
        return '';
    }

    return 'Only completed or cancelled orders can be deleted from your purchase history.';
}

function buildOrderVariation(array $row): string
{
    $type = trim((string) ($row['type_Name'] ?? ''));
    $size = trim((string) ($row['size_Name'] ?? ''));
    $parts = array_values(array_filter([$type, $size], static fn ($value) => $value !== ''));

    return implode(', ', $parts);
}

function resolveInventoryId(PDO $pdo, string $productName, string $typeName, string $sizeName): int
{
    $productName = trim($productName);
    $typeName = trim($typeName);
    $sizeName = trim($sizeName);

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
    $ordersQuery = $pdo->prepare(
        'SELECT
            o.order_ID,
            o.date_Ordered,
            o.delivery_DateTime,
            o.delivery_Status,
            inv.invoice_ID,
            inv.total_Amount,
            inv.payment_Method,
            inv.payment_DateTime,
            oi.order_Inclusion_ID,
            oi.quantity,
            oi.subtotal,
            oi.unit_Price_At_Sale,
            oi.cost_Price_At_Sale,
            i.inventory_ID,
            p.plant_Name,
            v.variety_Name,
            t.type_Name,
            s.size_Name
         FROM `order` o
         LEFT JOIN invoice inv ON inv.order_ID = o.order_ID
         LEFT JOIN order_inclusion oi ON oi.order_ID = o.order_ID
         LEFT JOIN inventory i ON i.inventory_ID = oi.inventory_ID
         LEFT JOIN variety v ON v.variety_ID = i.variety_ID
         LEFT JOIN plant p ON p.plant_ID = v.plant_ID
         LEFT JOIN type t ON t.type_ID = i.type_ID
         LEFT JOIN size s ON s.size_ID = i.size_ID
         WHERE o.user_ID = :userId
           AND ' . activeRecordSql('o') . '
         ORDER BY o.date_Ordered DESC, oi.order_Inclusion_ID ASC, oi.inventory_ID ASC'
    );
    $ordersQuery->execute([
        ':userId' => $userId,
    ]);

    $orders = [];
    foreach ($ordersQuery as $row) {
        $orderId = (int) ($row['order_ID'] ?? 0);
        if ($orderId <= 0) {
            continue;
        }

        if (!isset($orders[$orderId])) {
            $paymentMethod = strtoupper(trim((string) ($row['payment_Method'] ?? 'COD')));
            $paymentLabel = $paymentMethod === 'COP' ? 'Cash on Pick-Up' : 'Cash on Delivery';
            $pickupSummary = $paymentMethod === 'COP'
                ? formatPickupSummary((string) ($row['payment_DateTime'] ?? ''))
                : '';

            $orders[$orderId] = [
                'id' => 'ORD-' . $orderId,
                'dbId' => $orderId,
                'invoiceNumber' => str_pad((string) ((int) ($row['invoice_ID'] ?? $orderId)), 4, '0', STR_PAD_LEFT),
                'date' => formatOrderDate((string) ($row['date_Ordered'] ?? '')),
                'dateOrderedAt' => (string) ($row['date_Ordered'] ?? ''),
                'deliveryDate' => formatOrderDate((string) ($row['delivery_DateTime'] ?? $row['date_Ordered'] ?? '')),
                'deliveryDateTime' => (string) ($row['delivery_DateTime'] ?? ''),
                'product' => '',
                'items' => [],
                'amount' => (float) ($row['total_Amount'] ?? 0),
                'payment' => $pickupSummary !== '' ? $paymentLabel . ' - ' . $pickupSummary : $paymentLabel,
                'paymentMethod' => $paymentMethod,
                'paymentDateTime' => (string) ($row['payment_DateTime'] ?? ''),
                'status' => mapStatusLabel((string) ($row['delivery_Status'] ?? 'pending')),
                'statusKey' => strtolower(trim((string) ($row['delivery_Status'] ?? 'pending'))),
                'canCancel' => canCancelOrder(
                    (string) ($row['delivery_Status'] ?? 'pending'),
                    (string) ($row['date_Ordered'] ?? '')
                ),
                'cancelBlockReason' => buildCancelBlockReason(
                    (string) ($row['delivery_Status'] ?? 'pending'),
                    (string) ($row['date_Ordered'] ?? '')
                ),
            ];
        }

        $inventoryId = (int) ($row['inventory_ID'] ?? 0);
        if ($inventoryId <= 0) {
            continue;
        }

        $itemName = trim((string) ($row['variety_Name'] ?? ''));
        if ($itemName === '') {
            $itemName = trim((string) ($row['plant_Name'] ?? 'Plant Item'));
        }

        $variation = buildOrderVariation($row);
        $quantity = max(1, (int) ($row['quantity'] ?? 1));
        $unitPrice = (float) ($row['unit_Price_At_Sale'] ?? 0);
        $costPrice = (float) ($row['cost_Price_At_Sale'] ?? 0);
        $subtotal = (float) ($row['subtotal'] ?? ($unitPrice * $quantity));

        $orders[$orderId]['items'][] = [
            'plant' => trim((string) ($row['plant_Name'] ?? $itemName)),
            'plantName' => trim((string) ($row['plant_Name'] ?? $itemName)),
            'productName' => $itemName,
            'name' => $itemName,
            'variation' => $variation,
            'type' => trim((string) ($row['type_Name'] ?? '')),
            'size' => trim((string) ($row['size_Name'] ?? '')),
            'quantity' => $quantity,
            'unitPrice' => $unitPrice,
            'costPriceAtSale' => $costPrice,
            'amount' => $subtotal,
            'inventoryId' => $inventoryId,
        ];

        if ($orders[$orderId]['product'] === '') {
            $orders[$orderId]['product'] = $itemName;
        }
    }

    jsonResponse(200, [
        'success' => true,
        'authenticated' => true,
        'orders' => array_values($orders),
    ]);
}

requirePost();

$payload = readJsonInput();
$action = strtolower(trim((string) ($payload['action'] ?? 'create')));

if ($action === 'delete') {
    $orderId = (int) ($payload['dbId'] ?? 0);
    if ($orderId <= 0) {
        jsonResponse(422, [
            'success' => false,
            'message' => 'A valid order is required.',
        ]);
    }

    $orderQuery = $pdo->prepare(
        'SELECT o.order_ID, o.delivery_Status
         FROM `order` o
         WHERE o.order_ID = :orderId
           AND o.user_ID = :userId
           AND ' . activeRecordSql('o')
    );
    $orderQuery->execute([
        ':orderId' => $orderId,
        ':userId' => $userId,
    ]);
    $orderRow = $orderQuery->fetch();

    if (!$orderRow) {
        jsonResponse(404, [
            'success' => false,
            'message' => 'Order not found.',
        ]);
    }

    $deleteBlockReason = buildDeleteBlockReason((string) ($orderRow['delivery_Status'] ?? 'pending'));
    if ($deleteBlockReason !== '') {
        jsonResponse(422, [
            'success' => false,
            'message' => $deleteBlockReason,
        ]);
    }

    $deleteOrder = $pdo->prepare(
        'UPDATE `order`
         SET is_Active = 0
         WHERE order_ID = :orderId
           AND user_ID = :userId'
    );
    $deleteOrder->execute([
        ':orderId' => $orderId,
        ':userId' => $userId,
    ]);

    jsonResponse(200, [
        'success' => true,
        'authenticated' => true,
    ]);
}

if ($action === 'cancel') {
    $orderId = (int) ($payload['dbId'] ?? 0);
    if ($orderId <= 0) {
        jsonResponse(422, [
            'success' => false,
            'message' => 'A valid order is required.',
        ]);
    }

    $orderQuery = $pdo->prepare(
        'SELECT o.order_ID, o.date_Ordered, o.delivery_Status
         FROM `order` o
         WHERE o.order_ID = :orderId
           AND o.user_ID = :userId
           AND ' . activeRecordSql('o')
    );
    $orderQuery->execute([
        ':orderId' => $orderId,
        ':userId' => $userId,
    ]);
    $orderRow = $orderQuery->fetch();

    if (!$orderRow) {
        jsonResponse(404, [
            'success' => false,
            'message' => 'Order not found.',
        ]);
    }

    $currentStatus = (string) ($orderRow['delivery_Status'] ?? 'pending');
    $orderedAt = (string) ($orderRow['date_Ordered'] ?? '');
    $cancelBlockReason = buildCancelBlockReason($currentStatus, $orderedAt);
    if ($cancelBlockReason !== '') {
        jsonResponse(422, [
            'success' => false,
            'message' => $cancelBlockReason,
        ]);
    }

    $cancelOrder = $pdo->prepare(
        'UPDATE `order` o
         SET o.delivery_Status = :status
         WHERE o.order_ID = :orderId
           AND o.user_ID = :userId
           AND ' . activeRecordSql('o')
    );
    $cancelOrder->execute([
        ':status' => 'cancelled',
        ':orderId' => $orderId,
        ':userId' => $userId,
    ]);

    jsonResponse(200, [
        'success' => true,
        'authenticated' => true,
    ]);
}

if ($action !== 'create') {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Unsupported order action.',
    ]);
}

$items = $payload['items'] ?? [];
$paymentMethod = strtoupper(trim((string) ($payload['paymentMethod'] ?? 'COD')));
$paymentDateTime = trim((string) ($payload['paymentDateTime'] ?? ''));

if (!in_array($paymentMethod, ['COD', 'COP'], true)) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Choose a valid payment method.',
    ]);
}

if (!is_array($items) || $items === []) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'No items were provided for checkout.',
    ]);
}

$profileQuery = $pdo->prepare(
    'SELECT first_Name, last_Name, street, barangay, city, province
     FROM user
     WHERE user_ID = :userId
     LIMIT 1'
);
$profileQuery->execute([
    ':userId' => $userId,
]);
$profile = $profileQuery->fetch();

$receiverName = trim(implode(' ', array_filter([
    (string) ($profile['first_Name'] ?? ''),
    (string) ($profile['last_Name'] ?? ''),
])));
$receiverAddress = trim(implode(', ', array_filter([
    trim((string) ($profile['street'] ?? '')),
    trim((string) ($profile['barangay'] ?? '')),
    trim((string) ($profile['city'] ?? '')),
    trim((string) ($profile['province'] ?? '')),
])));

$phoneQuery = $pdo->prepare(
    'SELECT phone_number
     FROM user_phone_num
     WHERE user_ID = :userId
     ORDER BY user_Phone_ID DESC
     LIMIT 1'
);
$phoneQuery->execute([
    ':userId' => $userId,
]);
$receiverPhone = trim((string) ($phoneQuery->fetchColumn() ?: ''));

if ($receiverName === '' || $receiverAddress === '' || $receiverPhone === '') {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Please complete your receiver name, phone number, and delivery address before checking out.',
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
            (string) ($item['type'] ?? ''),
            (string) ($item['size'] ?? '')
        );
    }
    $quantity = max(0, (int) ($item['quantity'] ?? 0));

    if ($inventoryId <= 0 || $quantity <= 0) {
        continue;
    }

    if (!isset($normalizedItems[$inventoryId])) {
        $normalizedItems[$inventoryId] = 0;
    }

    $normalizedItems[$inventoryId] += $quantity;
}

if ($normalizedItems === []) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'No valid inventory selections were provided.',
    ]);
}

try {
    $pdo->beginTransaction();

    $inventoryIds = array_keys($normalizedItems);
    $placeholders = implode(',', array_fill(0, count($inventoryIds), '?'));
    $inventoryQuery = $pdo->prepare(
        "SELECT i.inventory_ID, i.selling_Price, i.cost_Price, i.stock_Quantity
         FROM inventory i
         INNER JOIN variety v ON v.variety_ID = i.variety_ID
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         INNER JOIN category c ON c.category_ID = p.category_ID
         WHERE i.inventory_ID IN ($placeholders)
           AND " . activeRecordSql('i') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('c') . '
         FOR UPDATE'
    );
    $inventoryQuery->execute($inventoryIds);

    $inventoryRows = [];
    foreach ($inventoryQuery as $row) {
        $inventoryRows[(int) $row['inventory_ID']] = $row;
    }

    $discountContexts = fetchInventoryDiscountContexts($pdo, $inventoryIds, $paymentMethod === 'COP');
    $totalAmount = 0.0;
    foreach ($normalizedItems as $inventoryId => $quantity) {
        if (!isset($inventoryRows[$inventoryId])) {
            throw new RuntimeException('One or more selected plants are no longer available.');
        }

        $stockQuantity = (int) ($inventoryRows[$inventoryId]['stock_Quantity'] ?? 0);
        if ($stockQuantity < $quantity) {
            throw new RuntimeException('One or more selected plants do not have enough stock.');
        }

        $unitPrice = (float) ($discountContexts[$inventoryId]['discountedPrice'] ?? $inventoryRows[$inventoryId]['selling_Price'] ?? 0);
        $totalAmount += $unitPrice * $quantity;
    }

    $orderInsert = $pdo->prepare(
        'INSERT INTO `order` (user_ID, date_Ordered, delivery_DateTime, delivery_Status)
         VALUES (:userId, NOW(), :deliveryDateTime, :deliveryStatus)'
    );
    $orderInsert->execute([
        ':userId' => $userId,
        ':deliveryDateTime' => $paymentMethod === 'COP' && $paymentDateTime !== '' ? $paymentDateTime : null,
        ':deliveryStatus' => 'pending',
    ]);
    $orderId = (int) $pdo->lastInsertId();

    $invoiceInsert = $pdo->prepare(
        'INSERT INTO invoice (order_ID, date_Issued, total_Amount, payment_Method, payment_DateTime)
         VALUES (:orderId, NOW(), :totalAmount, :paymentMethod, :paymentDateTime)'
    );
    $invoiceInsert->execute([
        ':orderId' => $orderId,
        ':totalAmount' => $totalAmount,
        ':paymentMethod' => $paymentMethod,
        ':paymentDateTime' => $paymentMethod === 'COP' && $paymentDateTime !== '' ? $paymentDateTime : null,
    ]);

    $nextOrderInclusionId = (int) $pdo->query(
        'SELECT COALESCE(MAX(order_Inclusion_ID), 0) FROM order_inclusion'
    )->fetchColumn();

    $orderItemInsert = $pdo->prepare(
        'INSERT INTO order_inclusion (
            order_Inclusion_ID,
            order_ID,
            inventory_ID,
            quantity,
            subtotal,
            unit_Price_At_Sale,
            cost_Price_At_Sale
         ) VALUES (
            :orderInclusionId,
            :orderId,
            :inventoryId,
            :quantity,
            :subtotal,
            :unitPrice,
            :costPrice
         )'
    );
    $inventoryUpdate = $pdo->prepare(
        'UPDATE inventory
         SET stock_Quantity = stock_Quantity - :quantity
         WHERE inventory_ID = :inventoryId'
    );

    foreach ($normalizedItems as $inventoryId => $quantity) {
        $unitPrice = (float) ($discountContexts[$inventoryId]['discountedPrice'] ?? $inventoryRows[$inventoryId]['selling_Price'] ?? 0);
        $costPrice = (float) ($discountContexts[$inventoryId]['costPrice'] ?? $inventoryRows[$inventoryId]['cost_Price'] ?? 0);
        $subtotal = $unitPrice * $quantity;
        $nextOrderInclusionId++;

        $orderItemInsert->execute([
            ':orderInclusionId' => $nextOrderInclusionId,
            ':orderId' => $orderId,
            ':inventoryId' => $inventoryId,
            ':quantity' => $quantity,
            ':subtotal' => $subtotal,
            ':unitPrice' => $unitPrice,
            ':costPrice' => $costPrice,
        ]);

        $inventoryUpdate->execute([
            ':quantity' => $quantity,
            ':inventoryId' => $inventoryId,
        ]);
    }

    $cartRowsQuery = $pdo->prepare(
        'SELECT cart_ID
         FROM cart
         WHERE user_ID = :userId'
    );
    $cartRowsQuery->execute([
        ':userId' => $userId,
    ]);
    $cartIds = array_map('intval', $cartRowsQuery->fetchAll(PDO::FETCH_COLUMN));

    if ($cartIds !== []) {
        $cartPlaceholders = implode(',', array_fill(0, count($cartIds), '?'));
        $deleteCartItemsQuery = $pdo->prepare(
            "DELETE ci
             FROM cart_item ci
             INNER JOIN cart c ON c.cart_ID = ci.cart_ID
             WHERE c.user_ID = ? AND ci.inventory_ID IN ($placeholders)"
        );
        $deleteCartItemsQuery->execute(array_merge([$userId], $inventoryIds));
    }

    $pdo->commit();
} catch (Throwable $throwable) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $statusCode = $throwable instanceof RuntimeException ? 422 : 500;
    jsonResponse($statusCode, [
        'success' => false,
        'message' => $throwable instanceof RuntimeException
            ? $throwable->getMessage()
            : 'Unable to create the order right now.',
        'error' => $throwable instanceof RuntimeException ? null : $throwable->getMessage(),
    ]);
}

jsonResponse(200, [
    'success' => true,
    'authenticated' => true,
    'orderId' => $orderId,
]);
