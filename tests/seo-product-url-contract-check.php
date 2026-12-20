<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

$cases = [
    [
        'input' => 'زنانه نیم ساق برند Nike کد W-750',
        'slug' => 'جوراب-زنانه-نیم-ساق-برند-nike-کد-w-750',
    ],
    [
        'input' => 'جوراب مردانه مچی کد M-120',
        'slug' => 'جوراب-مردانه-مچی-کد-m-120',
    ],
    [
        'input' => '',
        'slug' => '',
    ],
];

foreach ($cases as $case) {
    $actualSlug = rabeti_product_slug_from_name($case['input']);
    if ($actualSlug !== $case['slug']) {
        fwrite(STDERR, "Unexpected product slug for input: {$case['input']}\n");
        exit(1);
    }

    $expectedPath = $case['slug'] === ''
        ? ''
        : '/product/' . rawurlencode($case['slug']) . '/';
    $actualPath = rabeti_product_path_from_name($case['input']);
    if ($actualPath !== $expectedPath) {
        fwrite(STDERR, "Unexpected canonical product path for input: {$case['input']}\n");
        exit(1);
    }
}

$sitemap = file_get_contents(__DIR__ . '/../public/sitemap.php');
if (
    !is_string($sitemap)
    || !str_contains($sitemap, 'rabeti_product_path_from_name')
    || !str_contains($sitemap, 'p.generated_name')
    || str_contains($sitemap, 'SELECT p.slug, p.updated_at')
) {
    fwrite(STDERR, "Sitemap must build product URLs from generated_name through the shared helper.\n");
    exit(1);
}

$productPage = file_get_contents(__DIR__ . '/../public/product.php');
if (!is_string($productPage) || str_contains($productPage, "'@type' => count(")) {
    fwrite(STDERR, "Product structured data should not construct AggregateOffer from quantity tiers.\n");
    exit(1);
}

echo "SEO product URL and sitemap contract checks passed.\n";
