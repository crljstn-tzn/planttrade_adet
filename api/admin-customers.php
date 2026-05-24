<?php

declare(strict_types=1);

require __DIR__ . '/admin-common.php';

requireAdminSession();

$pdo = getDatabaseConnection();

function fetchCustomerPurchaseHistory(PDO $pdo, int $userId): array
{
    $ordersQuery = $pdo->prepare(
        'SELECT
            o.order_ID,
            o.date_Ordered,
            o.delivery_DateTime,
            i.invoice_ID,
            i.total_Amount
         FROM `order` o
         LEFT JOIN invoice i ON i.order_ID = o.order_ID
         WHERE o.user_ID = :userId
           AND ' . activeRecordSql('o') . '
         ORDER BY o.date_Ordered DESC, o.order_ID DESC'
    );
    $ordersQuery->execute([':userId' => $userId]);
    $orders = $ordersQuery->fetchAll();

    $itemsQuery = $pdo->prepare(
        'SELECT
            oi.order_ID,
            oi.quantity,
            oi.subtotal,
            oi.unit_Price_At_Sale,
            oi.cost_Price_At_Sale,
            v.variety_Name,
            p.plant_Name,
            t.type_Name,
            s.size_Name
         FROM order_inclusion oi
         INNER JOIN inventory inv ON inv.inventory_ID = oi.inventory_ID
         INNER JOIN variety v ON v.variety_ID = inv.variety_ID
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         LEFT JOIN type t ON t.type_ID = inv.type_ID
         LEFT JOIN size s ON s.size_ID = inv.size_ID
          WHERE oi.order_ID IN (
            SELECT o.order_ID FROM `order` o WHERE o.user_ID = :userId AND ' . activeRecordSql('o') . '
          )'
    );
    $itemsQuery->execute([':userId' => $userId]);

    $itemsByOrderId = [];
    foreach ($itemsQuery as $row) {
        $orderId = (int) $row['order_ID'];
        $name = trim((string) ($row['variety_Name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($row['plant_Name'] ?? 'Plant'));
        }
        $itemsByOrderId[$orderId][] = [
            'plant' => trim((string) ($row['plant_Name'] ?? $name)),
            'plantName' => trim((string) ($row['plant_Name'] ?? $name)),
            'name' => $name,
            'type' => trim((string) ($row['type_Name'] ?? '')),
            'size' => trim((string) ($row['size_Name'] ?? '')),
            'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
            'unitPrice' => (float) ($row['unit_Price_At_Sale'] ?? 0),
            'costPriceAtSale' => (float) ($row['cost_Price_At_Sale'] ?? 0),
            'amount' => (float) ($row['subtotal'] ?? 0),
        ];
    }

    return array_map(static function (array $row) use ($itemsByOrderId): array {
        $orderId = (int) $row['order_ID'];
        return [
            'invoiceNumber' => str_pad((string) ((int) ($row['invoice_ID'] ?? 0)), 4, '0', STR_PAD_LEFT),
            'orderDate' => formatCompactDate((string) ($row['date_Ordered'] ?? ''), ''),
            'deliveryDate' => formatCompactDate((string) ($row['delivery_DateTime'] ?? ''), formatCompactDate((string) ($row['date_Ordered'] ?? ''), '')),
            'total' => (float) ($row['total_Amount'] ?? 0),
            'items' => $itemsByOrderId[$orderId] ?? [],
        ];
    }, $orders);
}

function fetchAdminCustomers(PDO $pdo): array
{
    $customersQuery = $pdo->query(
        'SELECT
            u.user_ID,
            u.first_Name,
            u.last_Name,
            u.username,
            u.email,
            u.street,
            u.barangay,
            u.city,
            u.province,
            p.phone_number,
            (
              SELECT COUNT(*)
              FROM `order` o
              WHERE o.user_ID = u.user_ID
                AND ' . activeRecordSql('o') . '
            ) AS order_count
         FROM user u
         LEFT JOIN user_phone_num p ON p.user_ID = u.user_ID
         WHERE u.role = "User"
         ORDER BY u.user_ID DESC'
    )->fetchAll();

    $customers = [];
    foreach ($customersQuery as $row) {
        $userId = (int) $row['user_ID'];
        $customers[] = [
            'id' => 'customer-' . $userId,
            'dbId' => $userId,
            'name' => buildUserDisplayName($row),
            'email' => trim((string) ($row['email'] ?? '')),
            'contact' => trim((string) ($row['phone_number'] ?? '')),
            'address' => buildUserAddress($row),
            'orderCount' => (int) ($row['order_count'] ?? 0),
            'purchaseHistory' => fetchCustomerPurchaseHistory($pdo, $userId),
        ];
    }

    return $customers;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    jsonResponse(200, [
        'success' => true,
        'customers' => fetchAdminCustomers($pdo),
    ]);
}

requirePost();

jsonResponse(405, [
    'success' => false,
    'message' => 'Customer deletion is no longer supported.',
]);
