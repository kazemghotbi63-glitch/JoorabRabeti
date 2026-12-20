<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$read = static function (string $relativePath) use ($root): string {
    $content = file_get_contents($root . '/' . $relativePath);
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read ' . $relativePath);
    }
    return $content;
};

$core = $read('public/assets/css/core.css');
$elite = $read('public/assets/css/storefront-elite.css');
$layout = $read('views/layouts/main.php');
$home = $read('public/index.php');
$listing = $read('public/products.php');

preg_match('/^\\.prod-img img\\s*\\{([^}]*)\\}/m', $core, $canonicalImageRule);
preg_match('/^\\.prod-card\\s*\\{([^}]*)\\}/m', $core, $canonicalCardRule);
preg_match('/^\\.prod-card\\s*\\{([^}]*)\\}/m', $elite, $eliteCardRule);

$mobile760 = '';
$mobile380 = '';
if (preg_match('/@media \\(max-width: 760px\\)([\\s\\S]*?)@media \\(max-width: 380px\\)/', $elite, $mobile760Match) === 1) {
    $mobile760 = $mobile760Match[1];
}
if (preg_match('/@media \\(max-width: 380px\\)([\\s\\S]*?)@media \\(prefers-reduced-motion: reduce\\)/', $elite, $mobile380Match) === 1) {
    $mobile380 = $mobile380Match[1];
}

$checks = [
    'core remains the canonical owner of product image sizing' =>
        isset($canonicalImageRule[1]) &&
        str_contains($canonicalImageRule[1], 'display: block;') &&
        str_contains($canonicalImageRule[1], 'width: 100%;') &&
        str_contains($canonicalImageRule[1], 'height: 100%;') &&
        str_contains($canonicalImageRule[1], 'object-fit: contain;'),
    'storefront quality layer does not repeat the canonical product image rule' =>
        preg_match('/^\\.prod-img img\\s*\\{/m', $elite) === 0,
    'core remains the canonical owner of product card min-width and overflow' =>
        isset($canonicalCardRule[1]) &&
        str_contains($canonicalCardRule[1], 'min-width: 0;') &&
        str_contains($canonicalCardRule[1], 'overflow: hidden;'),
    'storefront card rule keeps its distinct transition without duplicate base declarations' =>
        isset($eliteCardRule[1]) &&
        str_contains($eliteCardRule[1], 'transition:') &&
        !str_contains($eliteCardRule[1], 'min-width:') &&
        !str_contains($eliteCardRule[1], 'overflow:'),
    '760px card spacing is scoped and overrides the generic core selector without important' =>
        $mobile760 !== '' &&
        str_contains($mobile760, ".prod-card .prod-info {\n    padding: 10px;\n  }") &&
        preg_match('/^\\s*\\.prod-info\\s*\\{/m', $mobile760) === 0 &&
        !str_contains($mobile760, '!important'),
    '380px card spacing remains compact and scoped without important' =>
        $mobile380 !== '' &&
        str_contains($mobile380, ".prod-card .prod-info {\n    padding: 8px;\n  }") &&
        preg_match('/^\\s*\\.prod-info\\s*\\{/m', $mobile380) === 0 &&
        !str_contains($mobile380, '!important'),
    'shared layout loads core before storefront quality layer' =>
        strpos($layout, "'/assets/css/core.css'") !== false &&
        strpos($layout, "'/assets/css/storefront-elite.css'") !== false &&
        strpos($layout, "'/assets/css/core.css'") < strpos($layout, "'/assets/css/storefront-elite.css'"),
    'home and catalog continue loading product card styles after shared storefront styles' =>
        strpos($home, "'/assets/css/product-card.css'") !== false &&
        strpos($listing, "'/assets/css/product-card.css'") !== false &&
        strpos($listing, "'/assets/css/product-cart.css'") < strpos($listing, "'/assets/css/product-card.css'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " storefront product-card cascade check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Storefront product-card cascade checks passed." . PHP_EOL;
