<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function normalizeChatText(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9\s\-]/', ' ', $value) ?? '';
    $value = preg_replace('/\s+/', ' ', $value) ?? '';

    return trim($value);
}

function tokenizeChatText(string $value): array
{
    $normalized = normalizeChatText($value);
    if ($normalized === '') {
        return [];
    }

    $tokens = preg_split('/[\s\-]+/', $normalized) ?: [];
    $tokens = array_values(array_filter($tokens, static function (string $token): bool {
        return $token !== '' && strlen($token) >= 2;
    }));

    return array_values(array_unique($tokens));
}

function isGenericChatToken(string $token): bool
{
    static $genericTokens = [
        'a', 'an', 'about', 'all', 'and', 'any', 'are', 'available', 'availability',
        'can', 'catalog', 'category', 'cost', 'details', 'do', 'for', 'have', 'how',
        'in', 'is', 'it', 'item', 'kind', 'me', 'much', 'of', 'on', 'or', 'price',
        'prices', 'product', 'products', 'sale', 'show', 'stock', 'tell', 'the',
        'this', 'to', 'what', 'which', 'with', 'worth', 'you', 'your', 'plant', 'plants',
    ];

    return in_array($token, $genericTokens, true);
}

function extractFocusTokens(string $value): array
{
    return array_values(array_filter(
        tokenizeChatText($value),
        static fn (string $token): bool => !isGenericChatToken($token)
    ));
}

function countTokenOverlap(array $left, array $right): int
{
    if ($left === [] || $right === []) {
        return 0;
    }

    return count(array_intersect($left, $right));
}

function allTokensPresent(array $needles, array $haystack): bool
{
    return $needles !== [] && countTokenOverlap($needles, $haystack) === count($needles);
}

function formatPeso(float $amount): string
{
    return 'PHP ' . number_format($amount, 2);
}

function containsAnyPhrase(string $haystack, array $phrases): bool
{
    foreach ($phrases as $phrase) {
        if ($phrase !== '' && str_contains($haystack, $phrase)) {
            return true;
        }
    }

    return false;
}

function isGreetingMessage(string $message): bool
{
    return containsAnyPhrase($message, [
        'hello',
        'hi',
        'hey',
        'good morning',
        'good afternoon',
        'good evening',
    ]);
}

function detectCategoryMention(string $message): ?string
{
    $message = normalizeChatText($message);

    return match (true) {
        containsAnyPhrase($message, ['fruit bearing', 'fruit-bearing', 'fruit']) => 'Fruit-bearing',
        containsAnyPhrase($message, ['ornamental', 'ornamentals']) => 'Ornamental',
        containsAnyPhrase($message, ['forest trees', 'forest tree', 'forest']) => 'Forest Trees',
        default => null,
    };
}

function detectChatIntent(string $message, ?string $categoryMention, bool $hasMatches): string
{
    if (isGreetingMessage($message) && count(tokenizeChatText($message)) <= 3) {
        return 'greeting';
    }

    if (containsAnyPhrase($message, ['help', 'what can you do'])) {
        return 'help';
    }

    if (containsAnyPhrase($message, ['my latest order', 'track my order', 'order status', 'where is my order'])) {
        return 'order_status';
    }

    if (containsAnyPhrase($message, ['my orders', 'how many orders do i have', 'how much did i spend', 'my purchase'])) {
        return 'order_summary';
    }

    if (containsAnyPhrase($message, ['popular', 'best seller', 'bestseller', 'most ordered'])) {
        return 'popular';
    }

    if (containsAnyPhrase($message, ['sale', 'discount', 'promo', 'promotion'])) {
        return 'sale';
    }

    if (containsAnyPhrase($message, ['low stock', 'running low'])) {
        return 'low_stock';
    }

    if (containsAnyPhrase($message, ['how much', 'price', 'cost', 'worth'])) {
        return 'price';
    }

    if (containsAnyPhrase($message, ['in stock', 'available', 'availability', 'stock'])) {
        return 'stock';
    }

    if ($categoryMention !== null) {
        return 'category';
    }

    if ($hasMatches) {
        return 'product_lookup';
    }

    return 'general';
}

function loadCatalogSummaries(PDO $pdo): array
{
    $query = $pdo->query(
        'SELECT
            c.category_Name,
            p.plant_ID,
            p.plant_Name,
            p.plant_Description,
            p.sale_Season,
            v.variety_ID,
            v.variety_Name,
            v.variety_Description,
            MIN(i.selling_Price) AS min_price,
            MAX(i.selling_Price) AS max_price,
            SUM(i.stock_Quantity) AS total_stock,
            COUNT(i.inventory_ID) AS combination_count
         FROM category c
         INNER JOIN plant p ON p.category_ID = c.category_ID
         INNER JOIN variety v ON v.plant_ID = p.plant_ID
         INNER JOIN inventory i ON i.variety_ID = v.variety_ID
         WHERE ' . activeRecordSql('c') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('i') . '
         GROUP BY c.category_Name, p.plant_ID, p.plant_Name, v.variety_ID, v.variety_Name
         ORDER BY c.category_Name ASC, p.plant_Name ASC, v.variety_Name ASC'
    );

    $summaries = [];
    foreach ($query as $row) {
        $categoryName = trim((string) ($row['category_Name'] ?? ''));
        $plantName = trim((string) ($row['plant_Name'] ?? ''));
        $varietyName = trim((string) ($row['variety_Name'] ?? ''));
        $label = $varietyName !== '' ? $varietyName : $plantName;
        $searchText = normalizeChatText(implode(' ', [
            $categoryName,
            $plantName,
            $varietyName,
        ]));

        $summaries[] = [
            'categoryName' => $categoryName,
            'plantId' => (int) ($row['plant_ID'] ?? 0),
            'plantName' => $plantName,
            'plantDescription' => trim((string) ($row['plant_Description'] ?? '')),
            'saleSeason' => trim((string) ($row['sale_Season'] ?? '')),
            'varietyId' => (int) ($row['variety_ID'] ?? 0),
            'varietyName' => $varietyName,
            'varietyDescription' => trim((string) ($row['variety_Description'] ?? '')),
            'label' => $label,
            'minPrice' => (float) ($row['min_price'] ?? 0),
            'maxPrice' => (float) ($row['max_price'] ?? 0),
            'totalStock' => (int) ($row['total_stock'] ?? 0),
            'combinationCount' => (int) ($row['combination_count'] ?? 0),
            'searchText' => $searchText,
            'tokens' => tokenizeChatText($searchText),
            'focusTokens' => extractFocusTokens($searchText),
        ];
    }

    return $summaries;
}

function loadProductCombinations(PDO $pdo): array
{
    $query = $pdo->query(
        'SELECT
            c.category_Name,
            p.plant_Name,
            v.variety_Name,
            i.inventory_ID,
            i.selling_Price,
            i.stock_Quantity,
            t.type_Name,
            s.size_Name
         FROM category c
         INNER JOIN plant p ON p.category_ID = c.category_ID
         INNER JOIN variety v ON v.plant_ID = p.plant_ID
         INNER JOIN inventory i ON i.variety_ID = v.variety_ID
         LEFT JOIN type t ON t.type_ID = i.type_ID
         LEFT JOIN size s ON s.size_ID = i.size_ID
         WHERE ' . activeRecordSql('c') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('i') . '
         ORDER BY p.plant_Name ASC, v.variety_Name ASC, i.selling_Price ASC'
    );

    return $query->fetchAll() ?: [];
}

function loadActiveSales(PDO $pdo): array
{
    $query = $pdo->query(
        'SELECT
            p.plant_Name,
            v.variety_Name,
            s.discount_Percentage
         FROM plant_discount_season pds
         INNER JOIN plant p ON p.plant_ID = pds.plant_ID
         INNER JOIN category c ON c.category_ID = p.category_ID
         INNER JOIN variety v ON v.plant_ID = p.plant_ID
         INNER JOIN inventory i ON i.variety_ID = v.variety_ID
         INNER JOIN season s ON s.season_ID = pds.season_ID
         WHERE CURDATE() BETWEEN s.start_Date AND s.end_Date
           AND ' . activeRecordSql('c') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('i') . '
         GROUP BY p.plant_Name, v.variety_Name, s.discount_Percentage
         ORDER BY s.discount_Percentage DESC, p.plant_Name ASC, v.variety_Name ASC'
    );

    return $query->fetchAll() ?: [];
}

function loadSafeStoreSnapshot(PDO $pdo): array
{
    $categoryRows = $pdo->query(
        'SELECT
            c.category_Name,
            c.category_Description,
            c.profit_Margin,
            c.overstock_Threshold,
            COUNT(DISTINCT p.plant_ID) AS plant_count,
            COUNT(DISTINCT v.variety_ID) AS variety_count,
            COALESCE(SUM(i.stock_Quantity), 0) AS stock_total
         FROM category c
         LEFT JOIN plant p ON p.category_ID = c.category_ID AND ' . activeRecordSql('p') . '
         LEFT JOIN variety v ON v.plant_ID = p.plant_ID AND ' . activeRecordSql('v') . '
         LEFT JOIN inventory i ON i.variety_ID = v.variety_ID AND ' . activeRecordSql('i') . '
         WHERE ' . activeRecordSql('c') . '
         GROUP BY c.category_ID, c.category_Name, c.category_Description, c.profit_Margin, c.overstock_Threshold
         ORDER BY c.category_Name ASC'
    )->fetchAll() ?: [];

    $typeRows = $pdo->query(
        'SELECT type_Name, type_Description, best_For, maturity_time
         FROM type
         ORDER BY type_Name ASC'
    )->fetchAll() ?: [];

    $sizeRows = $pdo->query(
        'SELECT size_Name, size_In_Inches
         FROM size
         ORDER BY size_In_Inches ASC, size_Name ASC'
    )->fetchAll() ?: [];

    $seasonRows = $pdo->query(
        'SELECT season_Name, start_Date, end_Date, discount_Percentage
         FROM season
         ORDER BY start_Date ASC, season_Name ASC'
    )->fetchAll() ?: [];

    $inventorySummary = $pdo->query(
        'SELECT
            COUNT(*) AS inventory_rows,
            COALESCE(SUM(stock_Quantity), 0) AS total_stock,
            COALESCE(MIN(selling_Price), 0) AS min_price,
            COALESCE(MAX(selling_Price), 0) AS max_price,
            COALESCE(AVG(selling_Price), 0) AS avg_price
         FROM inventory
         WHERE ' . activeRecordSql('inventory')
    )->fetch() ?: [];

    $orderStatusRows = $pdo->query(
        'SELECT
            LOWER(COALESCE(delivery_Status, "pending")) AS status_key,
            COUNT(*) AS total_orders
         FROM `order`
         WHERE ' . activeRecordSql('order') . '
         GROUP BY LOWER(COALESCE(delivery_Status, "pending"))
         ORDER BY total_orders DESC, status_key ASC'
    )->fetchAll() ?: [];

    $paymentRows = $pdo->query(
        'SELECT
            UPPER(COALESCE(payment_Method, "COD")) AS payment_method,
            COUNT(*) AS total_orders,
            COALESCE(SUM(total_Amount), 0) AS revenue
         FROM invoice
         GROUP BY UPPER(COALESCE(payment_Method, "COD"))
         ORDER BY total_orders DESC, payment_method ASC'
    )->fetchAll() ?: [];

    return [
        'categories' => array_map(static function (array $row): array {
            return [
                'name' => trim((string) ($row['category_Name'] ?? '')),
                'description' => trim((string) ($row['category_Description'] ?? '')),
                'profitMargin' => (float) ($row['profit_Margin'] ?? 0),
                'overstockThreshold' => (int) ($row['overstock_Threshold'] ?? 0),
                'plantCount' => (int) ($row['plant_count'] ?? 0),
                'varietyCount' => (int) ($row['variety_count'] ?? 0),
                'stockTotal' => (int) ($row['stock_total'] ?? 0),
            ];
        }, $categoryRows),
        'types' => array_map(static function (array $row): array {
            return [
                'name' => trim((string) ($row['type_Name'] ?? '')),
                'description' => trim((string) ($row['type_Description'] ?? '')),
                'bestFor' => trim((string) ($row['best_For'] ?? '')),
                'maturityTime' => (int) ($row['maturity_time'] ?? 0),
            ];
        }, $typeRows),
        'sizes' => array_map(static function (array $row): array {
            return [
                'name' => trim((string) ($row['size_Name'] ?? '')),
                'inches' => $row['size_In_Inches'] !== null ? (float) $row['size_In_Inches'] : null,
            ];
        }, $sizeRows),
        'seasons' => array_map(static function (array $row): array {
            return [
                'name' => trim((string) ($row['season_Name'] ?? '')),
                'startDate' => trim((string) ($row['start_Date'] ?? '')),
                'endDate' => trim((string) ($row['end_Date'] ?? '')),
                'discountPercentage' => (float) ($row['discount_Percentage'] ?? 0),
            ];
        }, $seasonRows),
        'inventorySummary' => [
            'rows' => (int) ($inventorySummary['inventory_rows'] ?? 0),
            'totalStock' => (int) ($inventorySummary['total_stock'] ?? 0),
            'minPrice' => (float) ($inventorySummary['min_price'] ?? 0),
            'maxPrice' => (float) ($inventorySummary['max_price'] ?? 0),
            'avgPrice' => (float) ($inventorySummary['avg_price'] ?? 0),
        ],
        'orderStatuses' => array_map(static function (array $row): array {
            return [
                'status' => trim((string) ($row['status_key'] ?? 'pending')),
                'totalOrders' => (int) ($row['total_orders'] ?? 0),
            ];
        }, $orderStatusRows),
        'paymentMethods' => array_map(static function (array $row): array {
            return [
                'method' => trim((string) ($row['payment_method'] ?? 'COD')),
                'totalOrders' => (int) ($row['total_orders'] ?? 0),
                'revenue' => (float) ($row['revenue'] ?? 0),
            ];
        }, $paymentRows),
    ];
}

function scoreCatalogMatch(array $summary, string $message, array $messageTokens): int
{
    $score = 0;
    $plantName = normalizeChatText((string) ($summary['plantName'] ?? ''));
    $varietyName = normalizeChatText((string) ($summary['varietyName'] ?? ''));
    $label = normalizeChatText((string) ($summary['label'] ?? ''));
    $searchText = (string) ($summary['searchText'] ?? '');
    $summaryTokens = $summary['tokens'] ?? [];
    $focusTokens = $summary['focusTokens'] ?? [];
    $messageFocusTokens = array_values(array_filter(
        $messageTokens,
        static fn (string $token): bool => !isGenericChatToken($token)
    ));
    $plantTokens = extractFocusTokens($plantName);
    $varietyTokens = extractFocusTokens($varietyName);

    if ($varietyName !== '' && str_contains($message, $varietyName)) {
        $score += 12;
    }

    if ($plantName !== '' && str_contains($message, $plantName)) {
        $score += 8;
    }

    if ($label !== '' && str_contains($message, $label)) {
        $score += 10;
    }

    foreach ($messageTokens as $token) {
        if (in_array($token, $summaryTokens, true)) {
            $score += 2;
        }
    }

    $focusOverlap = countTokenOverlap($messageFocusTokens, $focusTokens);
    $score += $focusOverlap * 4;

    if (allTokensPresent($varietyTokens, $messageFocusTokens)) {
        $score += 18;
    }

    if (allTokensPresent($plantTokens, $messageFocusTokens)) {
        $score += 14;
    }

    if ($focusTokens !== [] && $messageFocusTokens !== [] && $focusOverlap === count($messageFocusTokens)) {
        $score += 8;
    }

    if ($searchText !== '' && $message !== '' && similar_text($message, $searchText) >= 45) {
        $score += 3;
    }

    return $score;
}

function findCatalogMatches(array $summaries, string $message, int $limit = 5): array
{
    $message = normalizeChatText($message);
    $messageTokens = tokenizeChatText($message);
    $messageFocusTokens = extractFocusTokens($message);
    $matches = [];

    foreach ($summaries as $summary) {
        $score = scoreCatalogMatch($summary, $message, $messageTokens);
        if ($score <= 0) {
            continue;
        }

        $focusOverlap = countTokenOverlap($messageFocusTokens, $summary['focusTokens'] ?? []);
        if ($messageFocusTokens !== [] && $focusOverlap <= 0 && $score < 12) {
            continue;
        }

        $summary['score'] = $score;
        $summary['focusOverlap'] = $focusOverlap;
        $matches[] = $summary;
    }

    usort($matches, static function (array $left, array $right): int {
        $scoreCompare = (int) (($right['score'] ?? 0) <=> ($left['score'] ?? 0));
        if ($scoreCompare !== 0) {
            return $scoreCompare;
        }

        return strcmp((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
    });

    return array_slice($matches, 0, $limit);
}

function formatSaleSeason(string $season): string
{
    return match (strtolower(trim($season))) {
        'dry' => 'dry season',
        'rainy' => 'rainy season',
        default => trim($season),
    };
}

function buildMatchedProductReply(array $matches, array $relevantCombinations): string
{
    if ($matches === []) {
        return 'I could not confidently match that yet. Try asking about a plant name, a category like Ornamental, current sale plants, stock, or your latest order.';
    }

    $match = $matches[0];
    $priceText = abs((float) $match['minPrice'] - (float) $match['maxPrice']) < 0.01
        ? formatPeso((float) $match['minPrice'])
        : formatPeso((float) $match['minPrice']) . ' to ' . formatPeso((float) $match['maxPrice']);

    $parts = [];
    $parts[] = $match['label'] . ' is in the ' . $match['categoryName'] . ' category.';

    $description = trim((string) ($match['varietyDescription'] ?? ''));
    if ($description === '') {
        $description = trim((string) ($match['plantDescription'] ?? ''));
    }
    if ($description !== '') {
        $parts[] = $description;
    }

    $parts[] = 'It is priced at ' . $priceText . ' with ' . (int) ($match['totalStock'] ?? 0) . ' pieces currently available.';

    $saleSeason = formatSaleSeason((string) ($match['saleSeason'] ?? ''));
    if ($saleSeason !== '') {
        $parts[] = 'Its listed sale season is ' . $saleSeason . '.';
    }

    $combinationLines = [];
    foreach (array_slice($relevantCombinations, 0, 3) as $combination) {
        if (normalizeChatText((string) ($combination['label'] ?? '')) !== normalizeChatText((string) ($match['label'] ?? ''))) {
            continue;
        }

        $variantParts = array_values(array_filter([
            trim((string) ($combination['type'] ?? '')) !== '' ? (string) $combination['type'] : '',
            trim((string) ($combination['size'] ?? '')) !== '' ? (string) $combination['size'] : '',
        ]));
        $variantText = $variantParts !== [] ? implode(' / ', $variantParts) : 'standard';
        $combinationLines[] = $variantText . ' at ' . formatPeso((float) ($combination['price'] ?? 0)) . ' (' . (int) ($combination['stock'] ?? 0) . ' in stock)';
    }

    if ($combinationLines !== []) {
        $parts[] = 'Available variants include ' . implode('; ', $combinationLines) . '.';
    }

    return implode(' ', $parts);
}

function buildCategorySummaryReply(array $summaries, string $categoryName): string
{
    $filtered = array_values(array_filter($summaries, static function (array $summary) use ($categoryName): bool {
        return strtolower((string) ($summary['categoryName'] ?? '')) === strtolower($categoryName);
    }));

    if ($filtered === []) {
        return 'I could not find active products in that category right now.';
    }

    $plantNames = array_values(array_unique(array_map(
        static fn (array $summary): string => (string) ($summary['plantName'] ?? ''),
        $filtered
    )));
    sort($plantNames, SORT_NATURAL | SORT_FLAG_CASE);

    $sampleProducts = array_slice(array_values(array_filter($plantNames)), 0, 6);
    $stockTotal = array_sum(array_map(static fn (array $summary): int => (int) ($summary['totalStock'] ?? 0), $filtered));

    $reply = $categoryName . ' currently has ' . count($plantNames) . ' plant lines and ' . $stockTotal . ' pieces in stock.';
    if ($sampleProducts !== []) {
        $reply .= ' Some available options are ' . implode(', ', $sampleProducts) . '.';
    }

    return $reply;
}

function buildPriceReply(array $matches): string
{
    if ($matches === []) {
        return 'I could not match that plant yet. Try asking for a plant or variety name like "price of Apple Mango" or "how much is Snake Plant".';
    }

    if (count($matches) === 1) {
        $match = $matches[0];
        $minPrice = (float) ($match['minPrice'] ?? 0);
        $maxPrice = (float) ($match['maxPrice'] ?? 0);
        $priceText = abs($minPrice - $maxPrice) < 0.01
            ? formatPeso($minPrice)
            : formatPeso($minPrice) . ' to ' . formatPeso($maxPrice);

        return $match['label'] . ' is currently priced at ' . $priceText . '. Total stock right now is ' . (int) ($match['totalStock'] ?? 0) . ' pieces.';
    }

    $lines = [];
    foreach (array_slice($matches, 0, 4) as $match) {
        $minPrice = (float) ($match['minPrice'] ?? 0);
        $maxPrice = (float) ($match['maxPrice'] ?? 0);
        $priceText = abs($minPrice - $maxPrice) < 0.01
            ? formatPeso($minPrice)
            : formatPeso($minPrice) . ' to ' . formatPeso($maxPrice);
        $lines[] = $match['label'] . ' at ' . $priceText;
    }

    return 'Here are the closest price matches I found: ' . implode('; ', $lines) . '.';
}

function buildStockReply(array $matches): string
{
    if ($matches === []) {
        return 'I could not match that item in the catalog. Try asking "is Apple Mango in stock?" or "what is low in stock?"';
    }

    if (count($matches) === 1) {
        $match = $matches[0];
        $stock = (int) ($match['totalStock'] ?? 0);
        $status = match (true) {
            $stock <= 0 => 'currently out of stock',
            $stock <= 10 => 'running low',
            default => 'available',
        };

        return $match['label'] . ' is ' . $status . ' with ' . $stock . ' pieces on hand.';
    }

    $lines = [];
    foreach (array_slice($matches, 0, 4) as $match) {
        $lines[] = $match['label'] . ' has ' . (int) ($match['totalStock'] ?? 0) . ' pieces';
    }

    return 'Here are the closest stock matches: ' . implode('; ', $lines) . '.';
}

function buildLowStockReply(array $summaries): string
{
    $lowStock = array_values(array_filter($summaries, static function (array $summary): bool {
        $stock = (int) ($summary['totalStock'] ?? 0);
        return $stock > 0 && $stock <= 10;
    }));

    usort($lowStock, static function (array $left, array $right): int {
        return (int) (($left['totalStock'] ?? 0) <=> ($right['totalStock'] ?? 0));
    });

    if ($lowStock === []) {
        return 'No active product is in the low-stock range right now.';
    }

    $lines = [];
    foreach (array_slice($lowStock, 0, 5) as $summary) {
        $lines[] = $summary['label'] . ' with ' . (int) ($summary['totalStock'] ?? 0) . ' pieces left';
    }

    return 'These items are closest to running out: ' . implode('; ', $lines) . '.';
}

function buildSaleReply(array $sales): string
{
    if ($sales === []) {
        return 'There are no active seasonal sale items today.';
    }

    $lines = [];
    foreach (array_slice($sales, 0, 5) as $sale) {
        $varietyName = trim((string) ($sale['variety_Name'] ?? ''));
        $plantName = trim((string) ($sale['plant_Name'] ?? ''));
        $label = $varietyName !== '' ? $varietyName : $plantName;
        $lines[] = $label . ' at ' . number_format((float) ($sale['discount_Percentage'] ?? 0), 0) . '% off';
    }

    return 'These plants currently have active seasonal discounts: ' . implode('; ', $lines) . '.';
}

function buildPopularReply(PDO $pdo): string
{
    $query = $pdo->query(
        'SELECT
            COALESCE(v.variety_Name, p.plant_Name, "Plant Item") AS product_name,
            SUM(oi.quantity) AS qty_sold
         FROM order_inclusion oi
         INNER JOIN inventory i ON i.inventory_ID = oi.inventory_ID
         INNER JOIN variety v ON v.variety_ID = i.variety_ID
         INNER JOIN plant p ON p.plant_ID = v.plant_ID
         INNER JOIN category c ON c.category_ID = p.category_ID
         INNER JOIN `order` o ON o.order_ID = oi.order_ID
         WHERE ' . activeRecordSql('i') . '
           AND ' . activeRecordSql('v') . '
           AND ' . activeRecordSql('p') . '
           AND ' . activeRecordSql('c') . '
           AND ' . activeRecordSql('o') . '
         GROUP BY product_name
         ORDER BY qty_sold DESC, product_name ASC
         LIMIT 5'
    );

    $rows = $query->fetchAll() ?: [];
    if ($rows === []) {
        return 'I do not have enough order history yet to rank popular products.';
    }

    $parts = [];
    foreach ($rows as $row) {
        $parts[] = trim((string) ($row['product_name'] ?? 'Plant Item')) . ' with ' . (int) ($row['qty_sold'] ?? 0) . ' sold';
    }

    return 'Our most ordered products so far are ' . implode('; ', $parts) . '.';
}

function buildMyOrdersReply(PDO $pdo, int $userId): string
{
    $query = $pdo->prepare(
        'SELECT
            COUNT(DISTINCT o.order_ID) AS order_count,
            COALESCE(SUM(inv.total_Amount), 0) AS total_spent,
            MAX(o.date_Ordered) AS last_order_date
         FROM `order` o
         LEFT JOIN invoice inv ON inv.order_ID = o.order_ID
         WHERE o.user_ID = :userId
           AND ' . activeRecordSql('o')
    );
    $query->execute([':userId' => $userId]);
    $row = $query->fetch() ?: [];

    $orderCount = (int) ($row['order_count'] ?? 0);
    if ($orderCount <= 0) {
        return 'You do not have any recorded orders yet.';
    }

    $totalSpent = (float) ($row['total_spent'] ?? 0);
    $lastOrderDate = trim((string) ($row['last_order_date'] ?? ''));
    $lastDateText = $lastOrderDate !== '' ? date('M j, Y', strtotime($lastOrderDate) ?: time()) : 'unknown';

    return 'You have placed ' . $orderCount . ' orders so far, spent ' . formatPeso($totalSpent) . ' in total, and your latest order was on ' . $lastDateText . '.';
}

function buildLatestOrderStatusReply(PDO $pdo, int $userId): string
{
    $query = $pdo->prepare(
        'SELECT
            o.order_ID,
            o.date_Ordered,
            o.delivery_Status,
            inv.total_Amount
         FROM `order` o
         LEFT JOIN invoice inv ON inv.order_ID = o.order_ID
         WHERE o.user_ID = :userId
           AND ' . activeRecordSql('o') . '
         ORDER BY o.date_Ordered DESC, o.order_ID DESC
         LIMIT 1'
    );
    $query->execute([':userId' => $userId]);
    $row = $query->fetch();

    if (!$row) {
        return 'You do not have any orders yet to track.';
    }

    $status = trim((string) ($row['delivery_Status'] ?? 'pending'));
    $statusLabel = match (strtolower($status)) {
        'ready for pick-up' => 'Ready for Pick-up',
        'out for delivery' => 'Out for Delivery',
        'delivered' => 'Completed',
        'cancelled' => 'Cancelled',
        default => 'Pending',
    };
    $orderedDate = trim((string) ($row['date_Ordered'] ?? ''));
    $orderedText = $orderedDate !== '' ? date('M j, Y', strtotime($orderedDate) ?: time()) : 'unknown date';

    return 'Your latest order is ORD-' . (int) ($row['order_ID'] ?? 0) . '. Its status is ' . $statusLabel . ', and it was placed on ' . $orderedText . '.';
}

function buildHelpReply(): string
{
    return 'You can ask me about product prices, stock availability, categories, seasonal discounts, popular plants, or your own order status if you are logged in.';
}

function chatbotSuggestions(bool $isAuthenticated): array
{
    $suggestions = [
        'What plants are on sale?',
        'Show ornamental plants',
        'What is low in stock?',
        'How much is Snake Plant?',
        'What are your most popular plants?',
    ];

    if ($isAuthenticated) {
        $suggestions[] = 'What is my latest order status?';
        $suggestions[] = 'How many orders do I have?';
    }

    return array_slice($suggestions, 0, 6);
}

function buildDeterministicReply(
    PDO $pdo,
    string $intent,
    string $message,
    array $catalogSummaries,
    array $activeSales,
    array $matches,
    ?string $categoryMention,
    int $userId
): string {
    if ($intent === 'greeting') {
        return 'Hello! I can help with prices, stock, product categories, current discounts, and your orders.';
    }

    if ($intent === 'help') {
        return buildHelpReply();
    }

    if ($intent === 'order_status') {
        return $userId > 0
            ? buildLatestOrderStatusReply($pdo, $userId)
            : 'Please log in first so I can check your order status.';
    }

    if ($intent === 'order_summary') {
        return $userId > 0
            ? buildMyOrdersReply($pdo, $userId)
            : 'Please log in first so I can look up your order history.';
    }

    if ($intent === 'popular') {
        return buildPopularReply($pdo);
    }

    if ($intent === 'sale') {
        return buildSaleReply($activeSales);
    }

    if ($intent === 'low_stock') {
        return buildLowStockReply($catalogSummaries);
    }

    if ($intent === 'price') {
        return buildPriceReply($matches);
    }

    if ($intent === 'stock') {
        return buildStockReply($matches);
    }

    if ($intent === 'category' && $categoryMention !== null) {
        return buildCategorySummaryReply($catalogSummaries, $categoryMention);
    }

    if ($matches !== []) {
        $allCombinations = loadProductCombinations($pdo);
        $relevantCombinations = summarizeRelevantCombinations($allCombinations, $matches);
        return buildMatchedProductReply($matches, $relevantCombinations);
    }

    return 'I could not confidently match that yet. Try asking about a plant name, a category like Ornamental, current sale plants, stock, or your latest order.';
}

function summarizeRelevantCombinations(array $allCombinations, array $matches): array
{
    if ($matches === []) {
        return [];
    }

    $labels = array_values(array_unique(array_map(static function (array $match): string {
        return normalizeChatText((string) ($match['label'] ?? ''));
    }, $matches)));

    $relevant = [];
    foreach ($allCombinations as $row) {
        $varietyName = trim((string) ($row['variety_Name'] ?? ''));
        $plantName = trim((string) ($row['plant_Name'] ?? ''));
        $label = $varietyName !== '' ? $varietyName : $plantName;
        if (!in_array(normalizeChatText($label), $labels, true)) {
            continue;
        }

        $relevant[] = [
            'label' => $label,
            'type' => trim((string) ($row['type_Name'] ?? '')),
            'size' => trim((string) ($row['size_Name'] ?? '')),
            'price' => (float) ($row['selling_Price'] ?? 0),
            'stock' => (int) ($row['stock_Quantity'] ?? 0),
        ];
    }

    return array_slice($relevant, 0, 8);
}

function getOptionalChatConfig(): array
{
    $configPath = __DIR__ . '/chatbot.config.php';
    if (!is_file($configPath)) {
        return [];
    }

    $config = require $configPath;
    return is_array($config) ? $config : [];
}

function getChatApiKey(): string
{
    $config = getOptionalChatConfig();
    $candidates = [
        (string) ($config['hf_api_key'] ?? ''),
        (string) ($_SERVER['HF_API_KEY'] ?? ''),
        (string) ($_ENV['HF_API_KEY'] ?? ''),
        getenv('HF_API_KEY') ?: '',
        (string) ($_SERVER['HUGGINGFACE_API_KEY'] ?? ''),
        (string) ($_ENV['HUGGINGFACE_API_KEY'] ?? ''),
        getenv('HUGGINGFACE_API_KEY') ?: '',
    ];

    foreach ($candidates as $candidate) {
        $candidate = trim($candidate);
        if ($candidate !== '') {
            return $candidate;
        }
    }

    return '';
}

function getChatModel(): string
{
    $config = getOptionalChatConfig();
    $model = trim((string) (
        $config['hf_chat_model']
        ?? ($_SERVER['HF_CHAT_MODEL'] ?? '')
        ?? ($_ENV['HF_CHAT_MODEL'] ?? '')
        ?? (getenv('HF_CHAT_MODEL') ?: '')
    ));
    return $model !== '' ? $model : 'Qwen/Qwen2.5-7B-Instruct';
}

function callHuggingFaceChat(string $apiKey, string $model, array $messages): array
{
    $url = 'https://router.huggingface.co/v1/chat/completions';
    $payload = json_encode([
        'model' => $model,
        'messages' => $messages,
        'temperature' => 0.35,
        'max_tokens' => 260,
    ], JSON_UNESCAPED_SLASHES);

    if ($payload === false) {
        return ['success' => false, 'error' => 'Unable to encode the chat payload.'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);

    $raw = curl_exec($ch);
    $curlError = curl_error($ch);
    $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if (!is_string($raw) || $raw === '') {
        return [
            'success' => false,
            'error' => $curlError !== '' ? $curlError : 'No response from Hugging Face.',
        ];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return ['success' => false, 'error' => 'Invalid Hugging Face response.'];
    }

    if ($statusCode < 200 || $statusCode >= 300) {
        $errorMessage = trim((string) ($decoded['error'] ?? $decoded['message'] ?? 'Hugging Face request failed.'));
        return ['success' => false, 'error' => $errorMessage];
    }

    $content = $decoded['choices'][0]['message']['content'] ?? '';
    if (is_array($content)) {
        $content = implode("\n", array_map(static function ($item): string {
            if (is_array($item) && isset($item['text'])) {
                return (string) $item['text'];
            }

            return is_scalar($item) ? (string) $item : '';
        }, $content));
    }

    $content = trim((string) $content);
    if ($content === '') {
        return ['success' => false, 'error' => 'Empty reply from Hugging Face.'];
    }

    return [
        'success' => true,
        'reply' => $content,
    ];
}

function buildFactsBlock(
    string $intent,
    string $page,
    string $message,
    array $safeStoreSnapshot,
    array $matches,
    array $relevantCombinations,
    array $activeSales,
    ?string $categoryMention,
    bool $isAuthenticated,
    ?string $myOrderStatus,
    ?string $myOrderSummary,
    ?string $popularReply,
    string $deterministicReply
): string {
    $lines = [];
    $lines[] = 'Intent: ' . $intent;
    $lines[] = 'Current page: ' . ($page !== '' ? $page : 'unknown');
    $lines[] = 'Customer message: ' . $message;
    $lines[] = 'Authenticated customer: ' . ($isAuthenticated ? 'yes' : 'no');
    $lines[] = 'Privacy policy for assistant context: use store-level data and aggregates only; never expose other users, usernames, emails, phone numbers, addresses, carts, or other personal details.';

    $inventorySummary = $safeStoreSnapshot['inventorySummary'] ?? [];
    if ($inventorySummary !== []) {
        $lines[] = 'Inventory snapshot: ' .
            (int) ($inventorySummary['rows'] ?? 0) . ' inventory rows, ' .
            (int) ($inventorySummary['totalStock'] ?? 0) . ' total stock, price range ' .
            formatPeso((float) ($inventorySummary['minPrice'] ?? 0)) . ' to ' .
            formatPeso((float) ($inventorySummary['maxPrice'] ?? 0)) . ', average price ' .
            formatPeso((float) ($inventorySummary['avgPrice'] ?? 0)) . '.';
    }

    $categorySnapshots = $safeStoreSnapshot['categories'] ?? [];
    if ($categorySnapshots !== []) {
        $lines[] = 'Category summaries:';
        foreach (array_slice($categorySnapshots, 0, 8) as $category) {
            $categoryLine = '- ' . $category['name'] .
                ' | plants: ' . (int) ($category['plantCount'] ?? 0) .
                ' | varieties: ' . (int) ($category['varietyCount'] ?? 0) .
                ' | stock: ' . (int) ($category['stockTotal'] ?? 0) .
                ' | margin: ' . number_format((float) ($category['profitMargin'] ?? 0), 2) . '%';
            if ((int) ($category['overstockThreshold'] ?? 0) > 0) {
                $categoryLine .= ' | overstock threshold: ' . (int) $category['overstockThreshold'];
            }
            if (trim((string) ($category['description'] ?? '')) !== '') {
                $categoryLine .= ' | description: ' . $category['description'];
            }
            $lines[] = $categoryLine;
        }
    }

    $typeSnapshots = $safeStoreSnapshot['types'] ?? [];
    if ($typeSnapshots !== []) {
        $lines[] = 'Propagation or product types:';
        foreach (array_slice($typeSnapshots, 0, 8) as $type) {
            $typeLine = '- ' . $type['name'];
            if (trim((string) ($type['description'] ?? '')) !== '') {
                $typeLine .= ' | description: ' . $type['description'];
            }
            if (trim((string) ($type['bestFor'] ?? '')) !== '') {
                $typeLine .= ' | best for: ' . $type['bestFor'];
            }
            if ((int) ($type['maturityTime'] ?? 0) > 0) {
                $typeLine .= ' | maturity time: ' . (int) $type['maturityTime'] . ' year(s)';
            }
            $lines[] = $typeLine;
        }
    }

    $sizeSnapshots = $safeStoreSnapshot['sizes'] ?? [];
    if ($sizeSnapshots !== []) {
        $sizeParts = [];
        foreach (array_slice($sizeSnapshots, 0, 8) as $size) {
            $sizeParts[] = $size['name'] . ($size['inches'] !== null ? ' (' . number_format((float) $size['inches'], 0) . ' in)' : '');
        }
        $lines[] = 'Available sizes: ' . implode(', ', $sizeParts) . '.';
    }

    $seasonSnapshots = $safeStoreSnapshot['seasons'] ?? [];
    if ($seasonSnapshots !== []) {
        $lines[] = 'Season windows:';
        foreach (array_slice($seasonSnapshots, 0, 8) as $season) {
            $lines[] = '- ' . $season['name'] .
                ' | ' . $season['startDate'] . ' to ' . $season['endDate'] .
                ' | discount: ' . number_format((float) ($season['discountPercentage'] ?? 0), 0) . '%';
        }
    }

    $orderStatuses = $safeStoreSnapshot['orderStatuses'] ?? [];
    if ($orderStatuses !== []) {
        $statusParts = array_map(static function (array $row): string {
            return $row['status'] . ': ' . (int) ($row['totalOrders'] ?? 0);
        }, array_slice($orderStatuses, 0, 8));
        $lines[] = 'Order status totals: ' . implode(', ', $statusParts) . '.';
    }

    $paymentMethods = $safeStoreSnapshot['paymentMethods'] ?? [];
    if ($paymentMethods !== []) {
        $paymentParts = array_map(static function (array $row): string {
            return $row['method'] . ': ' . (int) ($row['totalOrders'] ?? 0) . ' orders, revenue ' . formatPeso((float) ($row['revenue'] ?? 0));
        }, array_slice($paymentMethods, 0, 8));
        $lines[] = 'Payment method totals: ' . implode('; ', $paymentParts) . '.';
    }

    if ($categoryMention !== null) {
        $lines[] = 'Category mention: ' . $categoryMention;
    }

    if ($matches !== []) {
        $lines[] = 'Matched products:';
        foreach (array_slice($matches, 0, 4) as $match) {
            $priceText = abs((float) $match['minPrice'] - (float) $match['maxPrice']) < 0.01
                ? formatPeso((float) $match['minPrice'])
                : formatPeso((float) $match['minPrice']) . ' to ' . formatPeso((float) $match['maxPrice']);
            $matchLine = '- ' . $match['label'] . ' | category: ' . $match['categoryName'] . ' | price: ' . $priceText . ' | stock: ' . (int) $match['totalStock'];
            if (trim((string) ($match['saleSeason'] ?? '')) !== '') {
                $matchLine .= ' | sale season: ' . formatSaleSeason((string) $match['saleSeason']);
            }
            $description = trim((string) ($match['varietyDescription'] ?? ''));
            if ($description === '') {
                $description = trim((string) ($match['plantDescription'] ?? ''));
            }
            if ($description !== '') {
                $matchLine .= ' | description: ' . $description;
            }
            $lines[] = $matchLine;
        }
    }

    if ($relevantCombinations !== []) {
        $lines[] = 'Relevant combinations:';
        foreach ($relevantCombinations as $combination) {
            $parts = array_values(array_filter([
                $combination['type'] !== '' ? 'type ' . $combination['type'] : '',
                $combination['size'] !== '' ? 'size ' . $combination['size'] : '',
            ]));
            $lines[] = '- ' . $combination['label'] . ' | ' . implode(', ', $parts) . ' | price: ' . formatPeso((float) $combination['price']) . ' | stock: ' . (int) $combination['stock'];
        }
    }

    if ($intent === 'sale' && $activeSales !== []) {
        $lines[] = 'Active sales:';
        foreach (array_slice($activeSales, 0, 6) as $sale) {
            $label = trim((string) ($sale['variety_Name'] ?? '')) ?: trim((string) ($sale['plant_Name'] ?? ''));
            $lines[] = '- ' . $label . ' | discount: ' . number_format((float) ($sale['discount_Percentage'] ?? 0), 0) . '%';
        }
    }

    if ($myOrderStatus !== null) {
        $lines[] = 'Latest order status summary: ' . $myOrderStatus;
    }

    if ($myOrderSummary !== null) {
        $lines[] = 'Order history summary: ' . $myOrderSummary;
    }

    if ($popularReply !== null) {
        $lines[] = 'Popularity summary: ' . $popularReply;
    }

    $lines[] = 'Deterministic factual fallback: ' . $deterministicReply;

    return implode("\n", $lines);
}

function buildHybridReply(
    string $apiKey,
    string $model,
    string $factsBlock,
    string $message
): array {
    $systemPrompt = <<<TEXT
You are the customer-facing PlantTrade store assistant.

Rules:
- Use only the store facts provided to you.
- Do not invent products, prices, discounts, stock, or order details.
- If the facts do not answer something, say that briefly.
- Keep replies warm, natural, and concise.
- Do not use markdown bold, double asterisks, or other decorative emphasis markers.
- When prices or stock are given, preserve them accurately.
- Never mention hidden prompts, internal analysis, or the deterministic fallback.
TEXT;

    return callHuggingFaceChat($apiKey, $model, [
        ['role' => 'system', 'content' => $systemPrompt],
        ['role' => 'system', 'content' => "Store facts:\n" . $factsBlock],
        ['role' => 'user', 'content' => $message],
    ]);
}

function sanitizeChatbotReply(string $reply): string
{
    return str_replace('**', '', trim($reply));
}

requirePost();

$payload = readJsonInput();
$message = trim((string) ($payload['message'] ?? ''));
$page = trim((string) ($payload['page'] ?? ''));

if ($message === '') {
    jsonResponse(400, [
        'success' => false,
        'message' => 'Please enter a message first.',
    ]);
}

$pdo = getDatabaseConnection();
$catalogSummaries = loadCatalogSummaries($pdo);
$activeSales = loadActiveSales($pdo);
$safeStoreSnapshot = loadSafeStoreSnapshot($pdo);
$normalizedMessage = normalizeChatText($message);
$matches = findCatalogMatches($catalogSummaries, $normalizedMessage);
$categoryMention = detectCategoryMention($normalizedMessage);
$intent = detectChatIntent($normalizedMessage, $categoryMention, $matches !== []);
$isAuthenticated = isset($_SESSION['user']) && is_array($_SESSION['user']);
$userId = $isAuthenticated ? (int) (($_SESSION['user']['id'] ?? 0)) : 0;

$deterministicReply = buildDeterministicReply(
    $pdo,
    $intent,
    $message,
    $catalogSummaries,
    $activeSales,
    $matches,
    $categoryMention,
    $userId
);

$allCombinations = ($matches !== [] && in_array($intent, ['price', 'stock', 'product_lookup'], true))
    ? loadProductCombinations($pdo)
    : [];
$relevantCombinations = summarizeRelevantCombinations($allCombinations, $matches);
$myOrderStatus = $intent === 'order_status' && $userId > 0 ? buildLatestOrderStatusReply($pdo, $userId) : null;
$myOrderSummary = $intent === 'order_summary' && $userId > 0 ? buildMyOrdersReply($pdo, $userId) : null;
$popularReply = $intent === 'popular' ? buildPopularReply($pdo) : null;

$factsBlock = buildFactsBlock(
    $intent,
    $page,
    $message,
    $safeStoreSnapshot,
    $matches,
    $relevantCombinations,
    $activeSales,
    $categoryMention,
    $isAuthenticated,
    $myOrderStatus,
    $myOrderSummary,
    $popularReply,
    $deterministicReply
);

$apiKey = getChatApiKey();
$model = getChatModel();
$reply = $deterministicReply;
$mode = 'local-fallback';
$provider = 'none';
$providerError = null;
$statusMessage = $apiKey === ''
    ? 'Hugging Face is not configured. Using local PHP fallback.'
    : 'Using local PHP fallback.';

if ($apiKey !== '') {
    $hybridResult = buildHybridReply($apiKey, $model, $factsBlock, $message);
    if (($hybridResult['success'] ?? false) === true) {
        $reply = sanitizeChatbotReply((string) ($hybridResult['reply'] ?? ''));
        $mode = 'hybrid-llm';
        $provider = 'huggingface';
        $statusMessage = 'Reply generated with Hugging Face using PHP database context.';
    } else {
        $provider = 'huggingface';
        $providerError = trim((string) ($hybridResult['error'] ?? ''));
        $statusMessage = $providerError !== ''
            ? 'Hugging Face failed, so local PHP fallback was used.'
            : 'Hugging Face was unavailable, so local PHP fallback was used.';
    }
}

$reply = sanitizeChatbotReply($reply);

jsonResponse(200, [
    'success' => true,
    'reply' => $reply,
    'suggestions' => chatbotSuggestions($isAuthenticated),
    'mode' => $mode,
    'provider' => $provider,
    'model' => $provider === 'huggingface' ? $model : null,
    'providerError' => $providerError,
    'configured' => $apiKey !== '',
    'statusMessage' => $statusMessage,
]);
