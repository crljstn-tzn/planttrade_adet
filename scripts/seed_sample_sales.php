<?php

declare(strict_types=1);

$pdo = new PDO('mysql:host=127.0.0.1;dbname=planttrade2;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$customers = [
    [
        'username' => 'customerOne',
        'firstName' => 'Lia',
        'lastName' => 'Santos',
        'street' => '12 Orchid Lane',
        'barangay' => 'San Isidro',
        'city' => 'Quezon City',
        'province' => 'Metro Manila',
        'phone' => '09171234561',
        'orders' => [
            ['date' => '2026-01-12 09:15:00', 'payment' => 'COD', 'status' => 'delivered', 'items' => [['inventoryId' => 1, 'quantity' => 1], ['inventoryId' => 10, 'quantity' => 1]]],
            ['date' => '2026-02-03 14:20:00', 'payment' => 'COD', 'status' => 'delivered', 'items' => [['inventoryId' => 16, 'quantity' => 2]]],
            ['date' => '2026-03-08 11:05:00', 'payment' => 'COP', 'status' => 'delivered', 'pickup' => '2026-03-09 10:30:00', 'items' => [['inventoryId' => 24, 'quantity' => 1], ['inventoryId' => 28, 'quantity' => 1]]],
            ['date' => '2026-04-14 16:45:00', 'payment' => 'COD', 'status' => 'delivered', 'items' => [['inventoryId' => 33, 'quantity' => 1], ['inventoryId' => 41, 'quantity' => 1]]],
            ['date' => '2026-05-06 13:10:00', 'payment' => 'COP', 'status' => 'delivered', 'pickup' => '2026-05-07 09:00:00', 'items' => [['inventoryId' => 49, 'quantity' => 1], ['inventoryId' => 53, 'quantity' => 1]]],
        ],
    ],
    [
        'username' => 'customerTwo',
        'firstName' => 'Marco',
        'lastName' => 'Reyes',
        'street' => '88 Acacia Street',
        'barangay' => 'Talipapa',
        'city' => 'Caloocan',
        'province' => 'Metro Manila',
        'phone' => '09181234562',
        'orders' => [
            ['date' => '2026-01-20 10:40:00', 'payment' => 'COD', 'status' => 'delivered', 'items' => [['inventoryId' => 3, 'quantity' => 1], ['inventoryId' => 12, 'quantity' => 1]]],
            ['date' => '2026-02-18 15:25:00', 'payment' => 'COP', 'status' => 'delivered', 'pickup' => '2026-02-19 13:00:00', 'items' => [['inventoryId' => 18, 'quantity' => 1], ['inventoryId' => 21, 'quantity' => 1]]],
            ['date' => '2026-03-27 08:50:00', 'payment' => 'COD', 'status' => 'delivered', 'items' => [['inventoryId' => 29, 'quantity' => 2]]],
            ['date' => '2026-04-22 17:35:00', 'payment' => 'COD', 'status' => 'delivered', 'items' => [['inventoryId' => 36, 'quantity' => 1], ['inventoryId' => 45, 'quantity' => 1]]],
            ['date' => '2026-05-11 12:00:00', 'payment' => 'COP', 'status' => 'delivered', 'pickup' => '2026-05-12 11:15:00', 'items' => [['inventoryId' => 50, 'quantity' => 1], ['inventoryId' => 54, 'quantity' => 1]]],
        ],
    ],
];

function upsertCustomerProfile(PDO $pdo, array $customer): int
{
    $userQuery = $pdo->prepare(
        'SELECT user_ID
         FROM user
         WHERE username = :username
         LIMIT 1'
    );
    $userQuery->execute([':username' => $customer['username']]);
    $userId = (int) ($userQuery->fetchColumn() ?: 0);

    if ($userId <= 0) {
        throw new RuntimeException('Customer account not found: ' . $customer['username']);
    }

    $updateUser = $pdo->prepare(
        'UPDATE user
         SET first_Name = :firstName,
             last_Name = :lastName,
             email = :email,
             street = :street,
             barangay = :barangay,
             city = :city,
             province = :province,
             role = "User"
         WHERE user_ID = :userId'
    );
    $updateUser->execute([
        ':firstName' => $customer['firstName'],
        ':lastName' => $customer['lastName'],
        ':email' => $customer['username'] . '@gmail.com',
        ':street' => $customer['street'],
        ':barangay' => $customer['barangay'],
        ':city' => $customer['city'],
        ':province' => $customer['province'],
        ':userId' => $userId,
    ]);

    $deletePhones = $pdo->prepare('DELETE FROM user_phone_num WHERE user_ID = :userId');
    $deletePhones->execute([':userId' => $userId]);

    $insertPhone = $pdo->prepare(
        'INSERT INTO user_phone_num (user_ID, phone_number, service_provider)
         VALUES (:userId, :phone, :provider)'
    );
    $insertPhone->execute([
        ':userId' => $userId,
        ':phone' => $customer['phone'],
        ':provider' => 'Globe',
    ]);

    return $userId;
}

function removeExistingCustomerOrders(PDO $pdo, int $userId): void
{
    $restoreStock = $pdo->prepare(
        'UPDATE inventory i
         INNER JOIN order_inclusion oi ON oi.inventory_ID = i.inventory_ID
         INNER JOIN `order` o ON o.order_ID = oi.order_ID
         SET i.stock_Quantity = i.stock_Quantity + oi.quantity
         WHERE o.user_ID = :userId'
    );
    $restoreStock->execute([':userId' => $userId]);

    $deleteInvoices = $pdo->prepare(
        'DELETE inv
         FROM invoice inv
         INNER JOIN `order` o ON o.order_ID = inv.order_ID
         WHERE o.user_ID = :userId'
    );
    $deleteInvoices->execute([':userId' => $userId]);

    $deleteOrderItems = $pdo->prepare(
        'DELETE oi
         FROM order_inclusion oi
         INNER JOIN `order` o ON o.order_ID = oi.order_ID
         WHERE o.user_ID = :userId'
    );
    $deleteOrderItems->execute([':userId' => $userId]);

    $deleteOrders = $pdo->prepare('DELETE FROM `order` WHERE user_ID = :userId');
    $deleteOrders->execute([':userId' => $userId]);

    $deleteCartItems = $pdo->prepare(
        'DELETE ci
         FROM cart_item ci
         INNER JOIN cart c ON c.cart_ID = ci.cart_ID
         WHERE c.user_ID = :userId'
    );
    $deleteCartItems->execute([':userId' => $userId]);

    $deleteCarts = $pdo->prepare('DELETE FROM cart WHERE user_ID = :userId');
    $deleteCarts->execute([':userId' => $userId]);
}

try {
    $pdo->beginTransaction();

    $nextOrderInclusionId = (int) $pdo->query('SELECT COALESCE(MAX(order_Inclusion_ID), 0) FROM order_inclusion')->fetchColumn();

    $inventoryLookup = $pdo->query(
        'SELECT inventory_ID, selling_Price, cost_Price, stock_Quantity
         FROM inventory'
    )->fetchAll();
    $inventoryById = [];
    foreach ($inventoryLookup as $inventoryRow) {
        $inventoryById[(int) $inventoryRow['inventory_ID']] = [
            'sellingPrice' => (float) $inventoryRow['selling_Price'],
            'costPrice' => (float) $inventoryRow['cost_Price'],
            'stockQuantity' => (int) $inventoryRow['stock_Quantity'],
        ];
    }

    $insertOrder = $pdo->prepare(
        'INSERT INTO `order` (user_ID, date_Ordered, delivery_DateTime, delivery_Status, is_Active)
         VALUES (:userId, :dateOrdered, :deliveryDateTime, :deliveryStatus, 1)'
    );
    $insertInvoice = $pdo->prepare(
        'INSERT INTO invoice (order_ID, date_Issued, total_Amount, payment_Method, payment_DateTime)
         VALUES (:orderId, :dateIssued, :totalAmount, :paymentMethod, :paymentDateTime)'
    );
    $insertOrderInclusion = $pdo->prepare(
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
    $decrementStock = $pdo->prepare(
        'UPDATE inventory
         SET stock_Quantity = stock_Quantity - :quantity
         WHERE inventory_ID = :inventoryId'
    );

    foreach ($customers as $customer) {
        $userId = upsertCustomerProfile($pdo, $customer);
        removeExistingCustomerOrders($pdo, $userId);

        foreach ($customer['orders'] as $order) {
            $dateOrdered = $order['date'];
            $deliveryDateTime = $order['payment'] === 'COP'
                ? ($order['pickup'] ?? $dateOrdered)
                : date('Y-m-d H:i:s', strtotime($dateOrdered . ' +2 days'));
            $paymentDateTime = $order['payment'] === 'COP'
                ? ($order['pickup'] ?? $dateOrdered)
                : null;

            $totalAmount = 0.0;
            foreach ($order['items'] as $item) {
                $inventoryId = (int) $item['inventoryId'];
                $quantity = (int) $item['quantity'];
                if (!isset($inventoryById[$inventoryId])) {
                    throw new RuntimeException('Inventory item not found: ' . $inventoryId);
                }

                $availableStock = $inventoryById[$inventoryId]['stockQuantity'];
                if ($availableStock < $quantity) {
                    throw new RuntimeException("Not enough stock for inventory {$inventoryId}.");
                }

                $totalAmount += $inventoryById[$inventoryId]['sellingPrice'] * $quantity;
                $inventoryById[$inventoryId]['stockQuantity'] -= $quantity;
            }

            $insertOrder->execute([
                ':userId' => $userId,
                ':dateOrdered' => $dateOrdered,
                ':deliveryDateTime' => $deliveryDateTime,
                ':deliveryStatus' => $order['status'],
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $insertInvoice->execute([
                ':orderId' => $orderId,
                ':dateIssued' => $dateOrdered,
                ':totalAmount' => round($totalAmount, 2),
                ':paymentMethod' => $order['payment'],
                ':paymentDateTime' => $paymentDateTime,
            ]);

            foreach ($order['items'] as $item) {
                $inventoryId = (int) $item['inventoryId'];
                $quantity = (int) $item['quantity'];
                $unitPrice = $inventoryById[$inventoryId]['sellingPrice'];
                $costPrice = $inventoryById[$inventoryId]['costPrice'];
                $subtotal = $unitPrice * $quantity;
                $nextOrderInclusionId++;

                $insertOrderInclusion->execute([
                    ':orderInclusionId' => $nextOrderInclusionId,
                    ':orderId' => $orderId,
                    ':inventoryId' => $inventoryId,
                    ':quantity' => $quantity,
                    ':subtotal' => round($subtotal, 2),
                    ':unitPrice' => round($unitPrice, 2),
                    ':costPrice' => round($costPrice, 2),
                ]);

                $decrementStock->execute([
                    ':quantity' => $quantity,
                    ':inventoryId' => $inventoryId,
                ]);
            }
        }
    }

    $pdo->commit();
    echo "Sample sales seeded successfully.\n";
} catch (Throwable $throwable) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'Sample sales seed failed: ' . $throwable->getMessage() . PHP_EOL);
    exit(1);
}
