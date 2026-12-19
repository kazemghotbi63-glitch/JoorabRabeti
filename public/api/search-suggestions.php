<?php
/*
 * Rabeti — live product/category search suggestions
 * GET /api/search-suggestions.php?q=...
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

$__bootstrapCandidates = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
    __DIR__ . '/config/bootstrap.php',
];

foreach ($__bootstrapCandidates as $__bootstrapFile) {
    if (is_file($__bootstrapFile)) {
        require_once $__bootstrapFile;
        break;
    }
}
unset($__bootstrapCandidates, $__bootstrapFile);

$respond = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
};

if (!defined('ROOT_PATH')) {
    $respond(['ok' => false, 'error' => 'bootstrap_not_found'], 500);
}

require_once ROOT_PATH . '/config/database.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    $respond(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$rawQuery = $_GET['q'] ?? '';
if (!is_scalar($rawQuery)) {
    $respond(['ok' => false, 'error' => 'invalid_query'], 400);
}

$query = trim((string)$rawQuery);
$query = strtr($query, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']);
$query = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $query) ?? $query;
$query = preg_replace('/\s+/u', ' ', $query) ?? $query;

$queryLength = function_exists('mb_strlen')
    ? mb_strlen($query, 'UTF-8')
    : preg_match_all('/./us', $query, $unusedMatches);

if ($queryLength === false) {
    $queryLength = 0;
}

if ($queryLength > 80) {
    $query = function_exists('mb_substr') ? mb_substr($query, 0, 80, 'UTF-8') : substr($query, 0, 240);
}

if ($query === '') {
    $respond(['ok' => true, 'query' => '', 'categories' => [], 'products' => []]);
}

/* F-37: escape نویسه‌های عام % و _ در پارامتر LIKE (وابسته به ورودی کاربر) */
$escapedQuery = strtr($query, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
$like = '%' . $escapedQuery . '%';
$startsWith = $escapedQuery . '%';

try {
    $pdo = db();

    $categoryStmt = $pdo->prepare("
        SELECT
            c.id,
            c.name,
            c.slug,
            c.icon,
            c.parent_id,
            (
                SELECT COUNT(*)
                FROM products cp
                INNER JOIN categories cc ON cc.id = cp.category_id
                WHERE cp.is_active = 1
                  AND (cc.id = c.id OR cc.parent_id = c.id)
            ) AS product_count
        FROM categories c
        WHERE c.is_active = 1
          AND REPLACE(REPLACE(c.name, 'ي', 'ی'), 'ك', 'ک') LIKE ?
        ORDER BY
            CASE WHEN REPLACE(REPLACE(c.name, 'ي', 'ی'), 'ك', 'ک') LIKE ? THEN 0 ELSE 1 END,
            CASE WHEN c.parent_id IS NULL THEN 0 ELSE 1 END,
            c.sort_order ASC,
            c.id ASC
        LIMIT 5
    ");
    $categoryStmt->execute([$like, $startsWith]);
    $categoryRows = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

    $productStmt = $pdo->prepare("
        SELECT
            p.id,
            p.name,
            p.slug,
            p.code,
            p.brand,
            c.name AS category_name,
            COALESCE(pc.name, '') AS parent_category_name,
            (
                SELECT pi.image_path
                FROM product_images pi
                WHERE pi.product_id = p.id
                ORDER BY pi.is_main DESC, pi.sort_order ASC
                LIMIT 1
            ) AS image_path
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
        LEFT JOIN categories pc ON pc.id = c.parent_id
        WHERE p.is_active = 1
          AND (
              REPLACE(REPLACE(p.name, 'ي', 'ی'), 'ك', 'ک') LIKE ?
              OR p.code LIKE ?
              OR REPLACE(REPLACE(COALESCE(p.brand, ''), 'ي', 'ی'), 'ك', 'ک') LIKE ?
              OR REPLACE(REPLACE(c.name, 'ي', 'ی'), 'ك', 'ک') LIKE ?
              OR REPLACE(REPLACE(COALESCE(pc.name, ''), 'ي', 'ی'), 'ك', 'ک') LIKE ?
          )
        ORDER BY
            CASE
                WHEN REPLACE(REPLACE(p.name, 'ي', 'ی'), 'ك', 'ک') LIKE ? THEN 0
                WHEN p.code LIKE ? THEN 1
                ELSE 2
            END,
            p.id DESC
        LIMIT 6
    ");
    $productStmt->execute([
        $like,
        $like,
        $like,
        $like,
        $like,
        $startsWith,
        $startsWith,
    ]);
    $productRows = $productStmt->fetchAll(PDO::FETCH_ASSOC);

    $categories = [];
    foreach ($categoryRows as $row) {
        $slug = trim((string)($row['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }

        $categories[] = [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'slug' => $slug,
            'icon' => (string)($row['icon'] ?? ''),
            'product_count' => (int)($row['product_count'] ?? 0),
            'url' => '/products?cat=' . rawurlencode($slug),
        ];
    }

    $products = [];
    foreach ($productRows as $row) {
        $slug = trim((string)($row['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }

        $image = trim((string)($row['image_path'] ?? ''));
        if (
            $image !== ''
            && (
                !str_starts_with($image, '/')
                || str_starts_with($image, '//')
                || str_contains($image, chr(92))
                || preg_match('/[\r\n]/', $image)
            )
        ) {
            $image = '';
        }

        $categoryName = (string)($row['category_name'] ?? '');
        $parentName = trim((string)($row['parent_category_name'] ?? ''));
        $categoryLabel = $parentName !== '' && $parentName !== $categoryName
            ? $parentName . ' / ' . $categoryName
            : $categoryName;

        $products[] = [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'slug' => $slug,
            'code' => (string)($row['code'] ?? ''),
            'brand' => (string)($row['brand'] ?? ''),
            'category' => $categoryLabel,
            'image' => $image,
            'url' => '/product/' . rawurlencode($slug),
        ];
    }

    $respond([
        'ok' => true,
        'query' => $query,
        'categories' => $categories,
        'products' => $products,
    ]);
} catch (Throwable $e) {
    error_log('[search-suggestions] ' . $e->getMessage());
    $respond(['ok' => false, 'error' => 'search_unavailable'], 500);
}
