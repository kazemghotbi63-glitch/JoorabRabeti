<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$checks = [
    'migration' => 'database/migrations/080_brand_profiles.sql',
    'storefront' => 'public/products.php',
    'admin' => 'public/admin/brand-pages.php',
    'home' => 'public/index.php',
    'routing' => 'public/.htaccess',
    'sitemap' => 'public/sitemap.php',
    'product_schema' => 'public/product.php',
];
$files = [];
foreach ($checks as $key => $path) {
    $full = $root . '/' . $path;
    if (!is_file($full)) {
        fwrite(STDERR, "Missing brand page file: {$path}\n");
        exit(1);
    }
    $files[$key] = file_get_contents($full);
}
$assertions = [
    'brand schema tables' => str_contains($files['migration'], 'CREATE TABLE IF NOT EXISTS brand_profiles')
        && str_contains($files['migration'], 'CREATE TABLE IF NOT EXISTS brand_profile_aliases'),
    'three seeded brands' => str_contains($files['migration'], "'romeo'")
        && str_contains($files['migration'], "'aysel'")
        && str_contains($files['migration'], "'rafaella'"),
    'brand-only product filtering' => str_contains($files['storefront'], 'brand_profile_aliases')
        && str_contains($files['storefront'], 'bpa.brand_profile_id = ?')
        && str_contains($files['storefront'], 'LOWER(TRIM(p.brand))'),
    'brand content is editable in admin' => str_contains($files['admin'], 'name="story_text"')
        && str_contains($files['admin'], 'name="hero_image"')
        && str_contains($files['admin'], 'name="meta_title"')
        && str_contains($files['admin'], 'verify_csrf()'),
    'homepage brand CTA' => str_contains($files['home'], '/brands/')
        && str_contains($files['home'], 'مشاهده همه محصولات'),
    'clean brand route and sitemap route' => str_contains($files['routing'], 'RewriteRule ^brands/')
        && str_contains($files['routing'], 'RewriteRule ^sitemap\\.xml$'),
    'brand pages included in sitemap' => str_contains($files['sitemap'], 'FROM brand_profiles'),
    'product schema uses actual brand' => str_contains($files['product_schema'], "$product['brand']"),
];
$failed = [];
foreach ($assertions as $label => $ok) {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) $failed[] = $label;
}
if ($failed) exit(1);
echo 'Brand pages integration checks passed.' . PHP_EOL;
