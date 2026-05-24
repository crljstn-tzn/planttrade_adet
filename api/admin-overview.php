<?php

declare(strict_types=1);

require __DIR__ . '/admin-common.php';

requireAdminSession();

$pdo = getDatabaseConnection();

function calculateMonthOverMonthPercent(float $current, float $previous): float
{
    if (abs($previous) < 0.00001) {
        return abs($current) < 0.00001 ? 0.0 : 100.0;
    }

    return (($current - $previous) / $previous) * 100;
}

function fetchOrderCountForRange(PDO $pdo, string $startDate, string $endDate): int
{
    $statement = $pdo->prepare(
        'SELECT COUNT(DISTINCT o.order_ID)
         FROM `order` o
         INNER JOIN invoice i ON i.order_ID = o.order_ID
         WHERE ' . activeRecordSql('o') . '
           AND i.date_Issued IS NOT NULL
           AND i.date_Issued >= :startDate
           AND i.date_Issued < :endDate'
    );
    $statement->execute([
        ':startDate' => $startDate,
        ':endDate' => $endDate,
    ]);

    return (int) $statement->fetchColumn();
}

function fetchRevenueForRange(PDO $pdo, string $startDate, string $endDate): float
{
    $statement = $pdo->prepare(
        'SELECT COALESCE(SUM(i.total_Amount), 0)
         FROM invoice i
         INNER JOIN `order` o ON o.order_ID = i.order_ID
         WHERE ' . activeRecordSql('o') . '
           AND i.date_Issued IS NOT NULL
           AND i.date_Issued >= :startDate
           AND i.date_Issued < :endDate'
    );
    $statement->execute([
        ':startDate' => $startDate,
        ':endDate' => $endDate,
    ]);

    return (float) $statement->fetchColumn();
}

function fetchProfitForRange(PDO $pdo, string $startDate, string $endDate): float
{
    $statement = $pdo->prepare(
        'SELECT COALESCE(SUM((oi.unit_Price_At_Sale - oi.cost_Price_At_Sale) * oi.quantity), 0)
         FROM order_inclusion oi
         INNER JOIN `order` o ON o.order_ID = oi.order_ID
         INNER JOIN invoice i ON i.order_ID = o.order_ID
         WHERE ' . activeRecordSql('o') . '
           AND i.date_Issued IS NOT NULL
           AND i.date_Issued >= :startDate
           AND i.date_Issued < :endDate'
    );
    $statement->execute([
        ':startDate' => $startDate,
        ':endDate' => $endDate,
    ]);

    return (float) $statement->fetchColumn();
}

$currentPeriodStart = new DateTimeImmutable('first day of this month 00:00:00');
$currentPeriodStart = $currentPeriodStart->sub(new DateInterval('P5M'));
$currentPeriodEnd = (new DateTimeImmutable('first day of next month 00:00:00'));
$previousPeriodStart = $currentPeriodStart->sub(new DateInterval('P6M'));
$previousPeriodEnd = $currentPeriodStart;

$currentMonthStart = new DateTimeImmutable('first day of this month 00:00:00');
$currentMonthEnd = new DateTimeImmutable('first day of next month 00:00:00');
$previousMonthStart = $currentMonthStart->sub(new DateInterval('P1M'));
$previousMonthEnd = $currentMonthStart;

$currentPeriodStartSql = $currentPeriodStart->format('Y-m-d H:i:s');
$currentPeriodEndSql = $currentPeriodEnd->format('Y-m-d H:i:s');
$previousPeriodStartSql = $previousPeriodStart->format('Y-m-d H:i:s');
$previousPeriodEndSql = $previousPeriodEnd->format('Y-m-d H:i:s');
$currentMonthStartSql = $currentMonthStart->format('Y-m-d H:i:s');
$currentMonthEndSql = $currentMonthEnd->format('Y-m-d H:i:s');
$previousMonthStartSql = $previousMonthStart->format('Y-m-d H:i:s');
$previousMonthEndSql = $previousMonthEnd->format('Y-m-d H:i:s');

$completedOrders = (int) $pdo->query(
    "SELECT COUNT(*) FROM `order` o WHERE o.delivery_Status = 'delivered' AND " . activeRecordSql('o')
)->fetchColumn();

$totalSales = fetchOrderCountForRange($pdo, $currentMonthStartSql, $currentMonthEndSql);
$totalRevenue = fetchRevenueForRange($pdo, $currentMonthStartSql, $currentMonthEndSql);
$totalProfitMonth = fetchProfitForRange($pdo, $currentMonthStartSql, $currentMonthEndSql);
$previousMonthSales = fetchOrderCountForRange($pdo, $previousMonthStartSql, $previousMonthEndSql);
$previousMonthRevenue = fetchRevenueForRange($pdo, $previousMonthStartSql, $previousMonthEndSql);
$previousMonthProfit = fetchProfitForRange($pdo, $previousMonthStartSql, $previousMonthEndSql);

$totalSalesSixMonths = fetchOrderCountForRange($pdo, $currentPeriodStartSql, $currentPeriodEndSql);
$totalRevenueSixMonths = fetchRevenueForRange($pdo, $currentPeriodStartSql, $currentPeriodEndSql);
$totalProfitSixMonths = fetchProfitForRange($pdo, $currentPeriodStartSql, $currentPeriodEndSql);
$previousPeriodSales = fetchOrderCountForRange($pdo, $previousPeriodStartSql, $previousPeriodEndSql);
$previousPeriodRevenue = fetchRevenueForRange($pdo, $previousPeriodStartSql, $previousPeriodEndSql);
$previousPeriodProfit = fetchProfitForRange($pdo, $previousPeriodStartSql, $previousPeriodEndSql);

$orderStatusRow = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN o.delivery_Status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_count,
        COALESCE(SUM(CASE WHEN o.delivery_Status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed_count,
        COALESCE(SUM(CASE WHEN o.delivery_Status = 'ready for pick-up' THEN 1 ELSE 0 END), 0) AS ready_for_pickup_count,
        COALESCE(SUM(CASE WHEN o.delivery_Status = 'out for delivery' THEN 1 ELSE 0 END), 0) AS out_for_delivery_count,
        COALESCE(SUM(CASE WHEN o.delivery_Status = 'delivered' THEN 1 ELSE 0 END), 0) AS completed_count,
        COALESCE(SUM(CASE WHEN o.delivery_Status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_count
     FROM `order` o
     WHERE " . activeRecordSql('o')
)->fetch() ?: [];

$lowStockRows = $pdo->query(
    "SELECT
        c.category_Name,
        p.plant_Name,
        v.variety_Name,
        t.type_Name,
        s.size_Name,
        COALESCE(i.stock_Quantity, 0) AS stock_quantity,
        CASE
            WHEN LOWER(TRIM(c.category_Name)) = 'forest trees' THEN 30
            WHEN LOWER(TRIM(c.category_Name)) = 'ornamental' THEN 12
            WHEN LOWER(COALESCE(t.type_Name, '')) LIKE '%graft%' THEN 10
            ELSE NULL
        END AS low_stock_threshold
     FROM inventory i
     INNER JOIN variety v ON v.variety_ID = i.variety_ID
     INNER JOIN plant p ON p.plant_ID = v.plant_ID
     INNER JOIN category c ON c.category_ID = p.category_ID
     LEFT JOIN type t ON t.type_ID = i.type_ID
     LEFT JOIN size s ON s.size_ID = i.size_ID
     WHERE " . activeRecordSql('i') . "
       AND " . activeRecordSql('v') . "
       AND " . activeRecordSql('p') . "
       AND " . activeRecordSql('c') . "
     HAVING low_stock_threshold IS NOT NULL
        AND stock_quantity <= low_stock_threshold
     ORDER BY stock_quantity ASC, low_stock_threshold ASC, c.category_Name ASC, p.plant_Name ASC, v.variety_Name ASC
     LIMIT 8"
)->fetchAll();

$recentOrders = $pdo->query(
    'SELECT
        o.order_ID,
        o.date_Ordered,
        o.delivery_Status,
        i.total_Amount,
        u.first_Name,
        u.last_Name,
        u.username,
        u.email
     FROM `order` o
     LEFT JOIN invoice i ON i.order_ID = o.order_ID
     INNER JOIN user u ON u.user_ID = o.user_ID
     WHERE ' . activeRecordSql('o') . '
     ORDER BY o.date_Ordered DESC, o.order_ID DESC
     LIMIT 5'
)->fetchAll();

$recentOrderItemsQuery = $pdo->query(
    'SELECT
        oi.order_ID,
        COALESCE(v.variety_Name, p.plant_Name, "Plant Item") AS product_name
     FROM order_inclusion oi
     INNER JOIN `order` o ON o.order_ID = oi.order_ID
     INNER JOIN inventory inv ON inv.inventory_ID = oi.inventory_ID
     INNER JOIN variety v ON v.variety_ID = inv.variety_ID
     INNER JOIN plant p ON p.plant_ID = v.plant_ID
     WHERE ' . activeRecordSql('o') . '
     ORDER BY oi.order_ID DESC, oi.order_Inclusion_ID ASC'
);

$recentOrderProducts = [];
foreach ($recentOrderItemsQuery as $row) {
    $orderId = (int) $row['order_ID'];
    if (!isset($recentOrderProducts[$orderId])) {
        $recentOrderProducts[$orderId] = trim((string) ($row['product_name'] ?? 'Plant Item'));
    }
}

$recentTransactions = [];
$recentActivity = [];
foreach ($recentOrders as $row) {
    $orderId = (int) $row['order_ID'];
    $customerName = buildUserDisplayName($row);
    $status = mapDeliveryStatusToLabel((string) ($row['delivery_Status'] ?? 'pending'));
    $recentTransactions[] = [
        'name' => $customerName,
        'productName' => $recentOrderProducts[$orderId] ?? 'Plant Item',
        'amount' => (float) ($row['total_Amount'] ?? 0),
        'status' => $status,
    ];
    $recentActivity[] = [
        'name' => $customerName,
        'detail' => match ($status) {
            'Completed' => 'Completed checkout',
            'Ready for Pick-up' => 'Order is ready for pick-up',
            'Out for Delivery' => 'Order is out for delivery',
            'Failed' => 'Order was cancelled',
            default => 'Placed a new order',
        },
        'time' => formatCompactDate((string) ($row['date_Ordered'] ?? ''), ''),
    ];
}

$monthlyRevenueRows = $pdo->query(
    'SELECT DATE_FORMAT(i.date_Issued, "%Y-%m") AS month_key, COALESCE(SUM(i.total_Amount), 0) AS revenue
     FROM invoice i
     INNER JOIN `order` o ON o.order_ID = i.order_ID
     WHERE i.date_Issued IS NOT NULL
       AND ' . activeRecordSql('o') . '
     GROUP BY DATE_FORMAT(i.date_Issued, "%Y-%m")
     ORDER BY month_key ASC'
)->fetchAll();

$monthlyRevenueMap = [];
foreach ($monthlyRevenueRows as $row) {
    $monthlyRevenueMap[(string) $row['month_key']] = (float) ($row['revenue'] ?? 0);
}

$lastSixMonths = [];
$cursor = new DateTimeImmutable('first day of this month');
for ($index = 5; $index >= 0; $index--) {
    $month = $cursor->sub(new DateInterval('P' . $index . 'M'));
    $key = $month->format('Y-m');
    $lastSixMonths[] = [
        'label' => $month->format('M'),
        'revenue' => $monthlyRevenueMap[$key] ?? 0,
    ];
}

$topProductsRows = $pdo->query(
    'SELECT
        COALESCE(v.variety_Name, p.plant_Name, "Plant Item") AS product_name,
        COALESCE(SUM(oi.subtotal), 0) AS revenue
     FROM order_inclusion oi
     INNER JOIN `order` o ON o.order_ID = oi.order_ID
     INNER JOIN inventory inv ON inv.inventory_ID = oi.inventory_ID
     INNER JOIN variety v ON v.variety_ID = inv.variety_ID
     INNER JOIN plant p ON p.plant_ID = v.plant_ID
     WHERE ' . activeRecordSql('o') . '
     GROUP BY product_name
     ORDER BY revenue DESC, product_name ASC
     LIMIT 15'
)->fetchAll();

jsonResponse(200, [
    'success' => true,
    'overview' => [
        'completedOrders' => $completedOrders,
        'totalSales' => $totalSales,
        'totalRevenue' => $totalRevenue,
        'totalProfitMonth' => $totalProfitMonth,
        'totalSalesSixMonths' => $totalSalesSixMonths,
        'totalRevenueSixMonths' => $totalRevenueSixMonths,
        'totalProfitSixMonths' => $totalProfitSixMonths,
        'kpiComparisons' => [
            'salesVsLastMonthPercent' => round(calculateMonthOverMonthPercent((float) $totalSales, (float) $previousMonthSales), 1),
            'revenueVsLastMonthPercent' => round(calculateMonthOverMonthPercent($totalRevenue, $previousMonthRevenue), 1),
            'profitVsLastMonthPercent' => round(calculateMonthOverMonthPercent($totalProfitMonth, $previousMonthProfit), 1),
            'salesVsPreviousSixMonthsPercent' => round(calculateMonthOverMonthPercent((float) $totalSalesSixMonths, (float) $previousPeriodSales), 1),
            'revenueVsPreviousSixMonthsPercent' => round(calculateMonthOverMonthPercent($totalRevenueSixMonths, $previousPeriodRevenue), 1),
            'profitVsPreviousSixMonthsPercent' => round(calculateMonthOverMonthPercent($totalProfitSixMonths, $previousPeriodProfit), 1),
        ],
        'lowStockItems' => array_map(static function (array $row): array {
            $name = trim((string) ($row['variety_Name'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($row['plant_Name'] ?? 'Plant Item'));
            }

            $metaParts = array_values(array_filter([
                trim((string) ($row['category_Name'] ?? '')),
                trim((string) ($row['plant_Name'] ?? '')),
                trim((string) ($row['type_Name'] ?? '')),
                trim((string) ($row['size_Name'] ?? '')),
            ], static fn ($value): bool => $value !== ''));

            return [
                'name' => $name,
                'meta' => implode(' | ', $metaParts),
                'stock' => (int) ($row['stock_quantity'] ?? 0),
                'threshold' => (int) ($row['low_stock_threshold'] ?? 0),
            ];
        }, $lowStockRows),
        'orderStatusOverview' => [
            'Pending' => (int) ($orderStatusRow['pending_count'] ?? 0),
            'Confirmed' => (int) ($orderStatusRow['confirmed_count'] ?? 0),
            'Ready for Pickup' => (int) ($orderStatusRow['ready_for_pickup_count'] ?? 0),
            'Out for Delivery' => (int) ($orderStatusRow['out_for_delivery_count'] ?? 0),
            'Completed' => (int) ($orderStatusRow['completed_count'] ?? 0),
            'Cancelled' => (int) ($orderStatusRow['cancelled_count'] ?? 0),
        ],
        'recentTransactions' => $recentTransactions,
        'recentActivity' => $recentActivity,
        'monthlyRevenue' => $lastSixMonths,
        'topProducts' => array_map(static fn (array $row): array => [
            'name' => trim((string) ($row['product_name'] ?? 'Plant Item')),
            'revenue' => (float) ($row['revenue'] ?? 0),
        ], $topProductsRows),
    ],
]);
