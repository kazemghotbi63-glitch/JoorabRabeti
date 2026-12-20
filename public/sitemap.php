<?php
/* Dynamic XML sitemap — served through /sitemap.xml. */
$__bp = [
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';

$siteBase = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://joorabrabeti.ir', '/');
$urls = [];

$addUrl = static function (string $path, string $priority, string $changefreq, ?string $lastmod = null) use (&$urls, $siteBase): void {
    if ($path === '' || $path[0] !== '/') {
        return;
    }
    $loc = $siteBase . $path;
    $urls[$loc] = [
        'lastmod' => $lastmod,
        'changefreq' => $changefreq,
        'priority' => $priority,
    ];
};

$formatLastmod = static function ($value): ?string {
    if (!is_scalar($value) || trim((string)$value) === '') {
        return null;
    }
    $timestamp = strtotime((string)$value);
    return $timestamp !== false ? date(DATE_ATOM, $timestamp) : null;
};

/* Stable public landing pages. */
$addUrl('/', '1.0', 'daily');
$addUrl('/products', '0.9', 'daily');
$addUrl('/custom-order', '0.8', 'monthly');
$addUrl('/about', '0.7', 'monthly');
$addUrl('/contact', '0.5', 'monthly');
$addUrl('/magazine', '0.8', 'weekly');

/* Only categories that can lead to at least one active product are submitted. */
try {
    $categories = db()->query("
        SELECT c.slug
        FROM categories c
        WHERE c.is_active = 1
          AND EXISTS (
              SELECT 1
              FROM products p
              INNER JOIN categories pc ON pc.id = p.category_id
              WHERE p.is_active = 1
                AND pc.is_active = 1
                AND (pc.id = c.id OR pc.parent_id = c.id)
          )
        ORDER BY c.sort_order ASC, c.id ASC
    ")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($categories as $slug) {
        $addUrl('/products?cat=' . rawurlencode((string)$slug), '0.8', 'weekly');
    }
} catch (Throwable $e) {
    error_log('sitemap categories: ' . $e->getMessage());
}

/* Brand landing pages. */
try {
    $brandPages = db()->query("
        SELECT bp.slug, bp.updated_at
        FROM brand_profiles bp
        WHERE bp.is_active = 1
          AND bp.has_landing_page = 1
          AND bp.slug IS NOT NULL
          AND TRIM(bp.slug) <> ''
          AND EXISTS (
              SELECT 1
              FROM brand_profile_aliases bpa
              INNER JOIN products p
                  ON LOWER(TRIM(p.brand)) = LOWER(TRIM(bpa.alias_value))
              INNER JOIN categories c ON c.id = p.category_id
              WHERE bpa.brand_profile_id = bp.id
                AND p.is_active = 1
                AND c.is_active = 1
          )
        ORDER BY bp.sort_order ASC, bp.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($brandPages as $brandPage) {
        $slug = (string)$brandPage['slug'];
        if (preg_match('/^[a-zA-Z0-9-]+$/', $slug)) {
            $addUrl('/brands/' . $slug, '0.85', 'weekly', $formatLastmod($brandPage['updated_at'] ?? null));
        }
    }
} catch (Throwable $e) {
    error_log('sitemap brands: ' . $e->getMessage());
}

/*
 * Product canonical URLs are derived from generated_name, matching product.php.
 * The legacy database slug is not a canonical URL source.
 */
try {
    $products = db()->query("
        SELECT COALESCE(NULLIF(TRIM(p.generated_name), ''), NULLIF(TRIM(p.name), '')) AS route_name,
               p.updated_at
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
        WHERE p.is_active = 1
          AND c.is_active = 1
          AND COALESCE(NULLIF(TRIM(p.generated_name), ''), NULLIF(TRIM(p.name), '')) IS NOT NULL
        ORDER BY p.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as $product) {
        $path = function_exists('rabeti_product_path_from_name')
            ? rabeti_product_path_from_name((string)$product['route_name'])
            : '';
        if ($path !== '') {
            $addUrl($path, '0.8', 'weekly', $formatLastmod($product['updated_at'] ?? null));
        }
    }
} catch (Throwable $e) {
    error_log('sitemap products: ' . $e->getMessage());
}

/* Indexable magazine categories with at least one published, indexable article. */
try {
    $magazineCategories = db()->query("
        SELECT mc.slug
        FROM magazine_categories mc
        WHERE mc.is_active = 1
          AND EXISTS (
              SELECT 1
              FROM magazine_articles a
              WHERE a.category_id = mc.id
                AND a.status = 'published'
                AND a.allow_index = 1
                AND a.published_at IS NOT NULL
                AND a.published_at <= NOW()
          )
        ORDER BY mc.sort_order ASC, mc.id ASC
    ")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($magazineCategories as $slug) {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string)$slug)) {
            $addUrl('/magazine/category/' . $slug, '0.7', 'weekly');
        }
    }
} catch (Throwable $e) {
    error_log('sitemap magazine categories: ' . $e->getMessage());
}

/*
 * Do not list noindex articles or pages whose canonical points elsewhere.
 * This keeps the sitemap aligned with magazine-article.php.
 */
try {
    $magazineArticles = db()->query("
        SELECT slug, updated_at, canonical_url
        FROM magazine_articles
        WHERE status = 'published'
          AND allow_index = 1
          AND published_at IS NOT NULL
          AND published_at <= NOW()
        ORDER BY published_at DESC, id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($magazineArticles as $article) {
        $slug = (string)$article['slug'];
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            continue;
        }

        $selfPath = '/magazine/' . $slug;
        $canonical = trim((string)($article['canonical_url'] ?? ''));
        if ($canonical !== '') {
            $canonicalHost = strtolower((string)(parse_url($canonical, PHP_URL_HOST) ?: ''));
            $siteHost = strtolower((string)(parse_url($siteBase, PHP_URL_HOST) ?: ''));
            $canonicalPath = (string)(parse_url($canonical, PHP_URL_PATH) ?: '');
            if (
                ($canonicalHost !== '' && $canonicalHost !== $siteHost)
                || rtrim($canonicalPath, '/') !== $selfPath
            ) {
                continue;
            }
        }

        $addUrl($selfPath, '0.7', 'monthly', $formatLastmod($article['updated_at'] ?? null));
    }
} catch (Throwable $e) {
    error_log('sitemap magazine articles: ' . $e->getMessage());
}

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";

foreach ($urls as $loc => $meta) {
    echo '    <url><loc>',
        htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
        '</loc>';
    if ($meta['lastmod'] !== null) {
        echo '<lastmod>', htmlspecialchars($meta['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8'), '</lastmod>';
    }
    echo '<changefreq>', $meta['changefreq'],
        '</changefreq><priority>', $meta['priority'],
        '</priority></url>', "\n";
}

echo '</urlset>', "\n";
