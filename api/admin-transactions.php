<?php

declare(strict_types=1);

require __DIR__ . '/admin-common.php';

requireAdminSession();

$pdo = getDatabaseConnection();

function formatTransactionSchedule(?string $paymentMethod, ?string $paymentDateTime): string
{
    $method = strtoupper(trim((string) $paymentMethod));
    if ($method !== 'COP') {
        return 'Delivery';
    }

    $value = trim((string) $paymentDateTime);
    if ($value === '') {
        return 'Pick-up';
    }

    try {
        return (new DateTimeImmutable($value))->format('m/d/Y g:i A');
    } catch (Throwable $throwable) {
        return 'Pick-up';
    }
}

function normalizeAdminTransactionStatuses(PDO $pdo): void
{
    $pdo->exec(
        "UPDATE `order` o
         SET o.delivery_Status = 'delivered'
         WHERE " . activeRecordSql('o') . "
           AND LOWER(COALESCE(o.delivery_Status, '')) NOT IN ('pending', 'delivered')"
    );
}

function fetchAdminTransactions(PDO $pdo): array
{
    normalizeAdminTransactionStatuses($pdo);

    $orders = $pdo->query(
        'SELECT
            o.order_ID,
            o.user_ID,
            o.date_Ordered,
            o.delivery_DateTime,
            o.delivery_Status,
            i.invoice_ID,
            i.total_Amount,
            i.payment_Method,
            i.payment_DateTime,
            u.first_Name,
            u.last_Name,
            u.username,
            u.email,
            u.street,
            u.barangay,
            u.city,
            u.province,
            p.phone_number
         FROM `order` o
         LEFT JOIN invoice i ON i.order_ID = o.order_ID
         INNER JOIN user u ON u.user_ID = o.user_ID
         LEFT JOIN user_phone_num p ON p.user_ID = u.user_ID
         WHERE ' . activeRecordSql('o') . '
         ORDER BY o.date_Ordered DESC, o.order_ID DESC'
    )->fetchAll();

    $itemsQuery = $pdo->query(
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
         ORDER BY oi.order_ID DESC, oi.order_Inclusion_ID ASC'
    );

    $itemsByOrderId = [];
    foreach ($itemsQuery as $row) {
        $orderId = (int) $row['order_ID'];
        $name = trim((string) ($row['variety_Name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($row['plant_Name'] ?? 'Plant'));
        }
        $itemsByOrderId[$orderId][] = [
            'name' => $name,
            'plant' => trim((string) ($row['plant_Name'] ?? $name)),
            'plantName' => trim((string) ($row['plant_Name'] ?? $name)),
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
        $items = $itemsByOrderId[$orderId] ?? [];
        $productNames = array_values(array_unique(array_map(
            static fn (array $item): string => $item['name'],
            $items
        )));

        return [
            'id' => 'order-' . $orderId,
            'dbId' => $orderId,
            'orderId' => buildOrderCode($orderId, (string) ($row['date_Ordered'] ?? '')),
            'invoiceNumber' => str_pad((string) ((int) ($row['invoice_ID'] ?? 0)), 4, '0', STR_PAD_LEFT),
            'date' => formatDisplayDate((string) ($row['date_Ordered'] ?? ''), ''),
            'deliveryDate' => formatCompactDate((string) ($row['delivery_DateTime'] ?? ''), formatCompactDate((string) ($row['date_Ordered'] ?? ''), '')),
            'name' => buildUserDisplayName($row),
            'email' => trim((string) ($row['email'] ?? '')),
            'contact' => trim((string) ($row['phone_number'] ?? '')),
            'address' => buildUserAddress($row),
            'productName' => $productNames[0] ?? 'Plant Item',
            'allProducts' => $productNames,
            'items' => $items,
            'amount' => (float) ($row['total_Amount'] ?? 0),
            'payment' => trim((string) ($row['payment_Method'] ?? 'COD')) ?: 'COD',
            'schedule' => formatTransactionSchedule(
                (string) ($row['payment_Method'] ?? 'COD'),
                (string) ($row['payment_DateTime'] ?? '')
            ),
            'status' => mapDeliveryStatusToLabel((string) ($row['delivery_Status'] ?? 'pending')),
            'note' => '',
        ];
    }, $orders);
}

function isAllowedAdminStatusTransition(string $currentStatus, string $nextStatus): bool
{
    $current = strtolower(trim($currentStatus));
    $next = strtolower(trim($nextStatus));

    if ($current === $next) {
        return true;
    }

    if (!in_array($current, ['pending', 'delivered'], true)
        || !in_array($next, ['pending', 'delivered'], true)
    ) {
        return false;
    }

    if ($current === 'delivered') {
        return false;
    }

    return $current === 'pending' && $next === 'delivered';
}

function canAdminDeleteTransaction(string $currentStatus): bool
{
    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    jsonResponse(200, [
        'success' => true,
        'transactions' => fetchAdminTransactions($pdo),
    ]);
}

requirePost();

$payload = readJsonInput();
$action = strtolower(trim((string) ($payload['action'] ?? '')));
$orderId = (int) ($payload['dbId'] ?? 0);

if ($orderId <= 0) {
    jsonResponse(422, ['success' => false, 'message' => 'A valid transaction is required.']);
}

try {
    normalizeAdminTransactionStatuses($pdo);

    if ($action === 'delete') {
        $currentStatusQuery = $pdo->prepare(
            'SELECT delivery_Status
             FROM `order` o
             WHERE o.order_ID = :orderId
               AND ' . activeRecordSql('o') . '
             LIMIT 1'
        );
        $currentStatusQuery->execute([':orderId' => $orderId]);
        $currentStatus = (string) ($currentStatusQuery->fetchColumn() ?: '');
        if ($currentStatus === '') {
            jsonResponse(404, ['success' => false, 'message' => 'Transaction not found.']);
        }

        if (!canAdminDeleteTransaction($currentStatus)) {
            jsonResponse(422, [
                'success' => false,
                'message' => 'Transactions can only be viewed or marked as completed.',
            ]);
        }

        $pdo->beginTransaction();
        $pdo->prepare(
            'DELETE FROM invoice
             WHERE order_ID = :orderId'
        )->execute([':orderId' => $orderId]);
        $pdo->prepare(
            'DELETE FROM order_inclusion
             WHERE order_ID = :orderId'
        )->execute([':orderId' => $orderId]);
        $pdo->prepare(
            'DELETE FROM `order`
             WHERE order_ID = :orderId
               AND ' . activeRecordSql('order') . '
            '
        )->execute([':orderId' => $orderId]);
        $pdo->commit();
    } elseif ($action === 'update_status') {
        $status = mapLabelToDeliveryStatus((string) ($payload['status'] ?? 'Pending'));
        $currentStatusQuery = $pdo->prepare(
            'SELECT delivery_Status
             FROM `order` o
             WHERE o.order_ID = :orderId
               AND ' . activeRecordSql('o') . '
             LIMIT 1'
        );
        $currentStatusQuery->execute([':orderId' => $orderId]);
        $currentStatus = (string) ($currentStatusQuery->fetchColumn() ?: '');
        if ($currentStatus === '') {
            jsonResponse(404, ['success' => false, 'message' => 'Transaction not found.']);
        }

        if (!isAllowedAdminStatusTransition($currentStatus, $status)) {
            jsonResponse(422, [
                'success' => false,
                'message' => 'This transaction status can no longer be changed to the selected value.',
            ]);
        }

        $pdo->prepare(
            'UPDATE `order` o
             SET o.delivery_Status = :status
             WHERE o.order_ID = :orderId
               AND ' . activeRecordSql('o') . '
            '
        )->execute([
            ':status' => $status,
            ':orderId' => $orderId,
        ]);
    } elseif ($action === 'edit') {
        $date = trim((string) ($payload['date'] ?? ''));
        $name = trim((string) ($payload['name'] ?? ''));
        $payment = trim((string) ($payload['payment'] ?? 'COD'));
        $status = mapLabelToDeliveryStatus((string) ($payload['status'] ?? 'Pending'));
        $contact = trim((string) ($payload['contact'] ?? ''));
        $address = trim((string) ($payload['address'] ?? ''));
        $amount = (float) ($payload['amount'] ?? 0);
        [$firstName, $lastName] = splitDisplayName($name);
        $addressParts = array_map('trim', explode(',', $address));

        $currentStatusQuery = $pdo->prepare(
            'SELECT delivery_Status
             FROM `order` o
             WHERE o.order_ID = :orderId
               AND ' . activeRecordSql('o') . '
             LIMIT 1'
        );
        $currentStatusQuery->execute([':orderId' => $orderId]);
        $currentStatus = (string) ($currentStatusQuery->fetchColumn() ?: '');
        if ($currentStatus === '') {
            jsonResponse(404, ['success' => false, 'message' => 'Transaction not found.']);
        }

        if (!isAllowedAdminStatusTransition($currentStatus, $status)) {
            jsonResponse(422, [
                'success' => false,
                'message' => 'This transaction status can no longer be changed to the selected value.',
            ]);
        }

        $userIdQuery = $pdo->prepare('SELECT user_ID FROM `order` WHERE order_ID = :orderId LIMIT 1');
        $userIdQuery->execute([':orderId' => $orderId]);
        $userId = (int) ($userIdQuery->fetchColumn() ?: 0);

        $pdo->beginTransaction();
        $pdo->prepare(
            'UPDATE `order` o
             SET o.date_Ordered = :dateOrdered,
                 o.delivery_Status = :status
             WHERE o.order_ID = :orderId
               AND ' . activeRecordSql('o') . '
            '
        )->execute([
            ':dateOrdered' => $date !== '' ? date('Y-m-d H:i:s', strtotime($date)) : null,
            ':status' => $status,
            ':orderId' => $orderId,
        ]);
        $pdo->prepare(
            'UPDATE invoice
             SET payment_Method = :paymentMethod,
                 total_Amount = :amount
             WHERE order_ID = :orderId'
        )->execute([
            ':paymentMethod' => $payment === 'COP' ? 'COP' : 'COD',
            ':amount' => $amount,
            ':orderId' => $orderId,
        ]);

        if ($userId > 0) {
            $pdo->prepare(
                'UPDATE user
                 SET first_Name = :firstName,
                     last_Name = :lastName,
                     street = :street,
                     barangay = :barangay,
                     city = :city,
                     province = :province
                 WHERE user_ID = :userId'
            )->execute([
                ':firstName' => $firstName,
                ':lastName' => $lastName,
                ':street' => $addressParts[0] ?? '',
                ':barangay' => $addressParts[1] ?? '',
                ':city' => $addressParts[2] ?? '',
                ':province' => $addressParts[3] ?? '',
                ':userId' => $userId,
            ]);

            $phoneExistsQuery = $pdo->prepare('SELECT user_Phone_ID FROM user_phone_num WHERE user_ID = :userId LIMIT 1');
            $phoneExistsQuery->execute([':userId' => $userId]);
            $phoneId = (int) ($phoneExistsQuery->fetchColumn() ?: 0);

            if ($phoneId > 0) {
                $pdo->prepare(
                    'UPDATE user_phone_num
                     SET phone_number = :phone
                     WHERE user_ID = :userId'
                )->execute([
                    ':phone' => $contact,
                    ':userId' => $userId,
                ]);
            } elseif ($contact !== '') {
                $pdo->prepare(
                    'INSERT INTO user_phone_num (user_ID, phone_number)
                     VALUES (:userId, :phone)'
                )->execute([
                    ':userId' => $userId,
                    ':phone' => $contact,
                ]);
            }
        }
        $pdo->commit();
    } else {
        jsonResponse(422, ['success' => false, 'message' => 'Unsupported transaction action.']);
    }
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(409, [
        'success' => false,
        'message' => 'Unable to update transactions right now.',
        'error' => $exception->getMessage(),
    ]);
}

jsonResponse(200, [
    'success' => true,
    'transactions' => fetchAdminTransactions($pdo),
]);
