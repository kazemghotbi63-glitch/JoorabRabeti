<?php
/* sitemap پویا — از طریق /sitemap.xml (RewriteRule در .htaccess) */
/* Auto-detect bootstrap (local + host) */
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

/* [مسیر، priority، changefreq, lastmod] */
$urls = [
    ['/',             '1.0', 'daily',   null],
    ['/products',     '0.9', 'daily',   null],
    ['/custom-order', '0.7', 'monthly', null],
    ['/about',        '0.5', 'monthly', null],
    ['/contact',      '0.5', 'monthly', null],
    ['/magazine',     '0.8', 'weekly',  null],
];

try {
    $categories = db()->query("
        SELECT c.slug
        FROM categories c
        WHERE c.is_active = 1
          AND EXISTS (
              SELECT 1
              FROM categories pc
              INNER JOIN products p ON p.category_id = pc.id
              WHERE pc.is_active = 1
                AND p.is_active = 1
                AND p.status = 'active'
                AND (pc.id = c.id OR pc.parent_id = c.id)
          )
        ORDER BY c.id
    ")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($categories as $slug) {
        $urls[] = ['/products?cat=' . rawurlencode($slug), '0.8', 'weekly', null];
    }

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
              WHERE bpa.brand_profile_id = bp.id
                AND p.is_active = 1
                AND p.status = 'active'
          )
        ORDER BY bp.sort_order, bp.id
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($brandPages as $brandPage) {
        $brandSlug = (string)$brandPage['slug'];
        if (preg_match('/^[a-zA-Z0-9\\-]+$/', $brandSlug)) {
            $brandLastmod = null;
            if (!empty($brandPage['updated_at'])) {
                $brandTs = strtotime((string)$brandPage['updated_at']);
                if ($brandTs !== false) $brandLastmod = date('c', $brandTs);
            }
            $urls[] = ['/brands/' . $brandSlug, '0.85', 'weekly', $brandLastmod];
        }
    }

    $products = db()->query("
        SELECT p.generated_name, p.updated_at
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
        WHERE p.is_active = 1
          AND p.status = 'active'
          AND c.is_active = 1
          AND TRIM(COALESCE(p.generated_name, '')) <> ''
        ORDER BY p.id
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as $p) {
        $productPath = rabeti_product_path_from_name((string)$p['generated_name']);
        if ($productPath === '') {
            continue;
        }

        $lastmod = null;
        if (!empty($p['updated_at'])) {
            $ts = strtotime((string)$p['updated_at']);
            if ($ts !== false) {
                $lastmod = date('c', $ts);
            }
        }
        $urls[] = [$productPath, '0.8', 'weekly', $lastmod];
    }
} catch (Throwable $e) {
    error_log('sitemap: ' . $e->getMessage());
}

/* Indexable magazine categories and published articles. */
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
                AND a.published_at IS NOT NULL
                AND a.published_at <= NOW()
                AND a.allow_index = 1
          )
        ORDER BY mc.sort_order, mc.id
    ")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($magazineCategories as $categorySlug) {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string)$categorySlug)) {
            $urls[] = ['/magazine/category/' . $categorySlug, '0.7', 'weekly', null];
        }
    }

    $magazineArticles = db()->query("
        SELECT slug, updated_at, canonical_url
        FROM magazine_articles
        WHERE status = 'published'
          AND published_at IS NOT NULL
          AND published_at <= NOW()
          AND allow_index = 1
        ORDER BY published_at DESC, id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $siteHost = strtolower((string)parse_url(site_url('/'), PHP_URL_HOST));

    foreach ($magazineArticles as $row) {
        $slug = (string)$row['slug'];
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            continue;
        }

        $articlePath = '/magazine/' . $slug;
        $canonicalUrl = trim((string)($row['canonical_url'] ?? ''));
        if ($canonicalUrl !== '') {
            $canonicalParts = parse_url($canonicalUrl);
            if (!is_array($canonicalParts)) {
                continue;
            }

            $canonicalHost = strtolower((string)($canonicalParts['host'] ?? ''));
            if ($canonicalHost !== '' && $canonicalHost !== $siteHost) {
                continue;
            }

            $canonicalPath = (string)($canonicalParts['path'] ?? '');
            if ($canonicalPath === '' || !str_starts_with($canonicalPath, '/')) {
                continue;
            }

            if (
                $canonicalPath !== '/magazine'
                && !str_starts_with($canonicalPath, '/magazine/')
            ) {
                continue;
            }

            $articlePath = $canonicalPath;
            if (!empty($canonicalParts['query'])) {
                $articlePath .= '?' . $canonicalParts['query'];
            }
        }

        $ts = !empty($row['updated_at']) ? strtotime((string)$row['updated_at']) : false;
        $urls[] = [$articlePath, '0.7', 'monthly', $ts ? date('c', $ts) : null];
    }
} catch (Throwable $e) {
    error_log('sitemap magazine: ' . $e->getMessage());
}

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";

foreach ($urls as $u) {
    [$path, $priority, $changefreq, $lastmod] = $u;
    echo '    <url><loc>',
    htmlspecialchars(site_url($path), ENT_XML1 | ENT_QUOTES, 'UTF-8'),
    '</loc>';
    if ($lastmod) {
        echo '<lastmod>', $lastmod, '</lastmod>';
    }
    echo '<changefreq>', $changefreq,
    '</changefreq><priority>', $priority,
    '</priority></url>', "\n";
}

echo '</urlset>', "\n";
