<?php
declare(strict_types=1);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$home = file_get_contents(__DIR__ . '/../public/index.php');
$brandJs = file_get_contents(__DIR__ . '/../public/assets/js/brand-showcase.js');
$brandCss = file_get_contents(__DIR__ . '/../public/assets/css/brand-showcase.css');
$products = file_get_contents(__DIR__ . '/../public/products.php');

check(str_contains($home, '$brandGridMode = count($homepageBrands) <= 2'), 'Three brands use the carousel rather than the static grid.');
check(str_contains($brandJs, '}, 3000);'), 'Brand carousel advances every three seconds.');
check(str_contains($brandJs, 'copyIndex < 2') && str_contains($brandJs, "copyIndex === 0 && index === 0 ? 'first' : 'copy'"), 'Brand carousel loops using a duplicated track.');
check(str_contains($brandJs, 'ResizeObserver'), 'Carousel measures its viewport when responsive dimensions change.');
check(str_contains($brandCss, 'width:236px;height:295px'), 'Homepage brand cards use the requested 236 by 295 dimensions.');
check(str_contains($products, 'width:142px;height:177px'), 'Brand landing image is 40 percent smaller than the homepage card.');
check(str_contains($products, '<?php if ($chipCats && !$brandProfile): ?>'), 'Generic gender/category chips remain hidden on brand landing pages.');

echo "Brand showcase checks passed.\n";
