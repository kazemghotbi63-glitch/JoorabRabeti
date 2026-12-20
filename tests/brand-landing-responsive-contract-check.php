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

$css = $read('public/assets/css/brand-landing.css');
$page = $read('public/products.php');
$layout = $read('views/layouts/main.php');

preg_match('/^\\.brand-landing-image\\s*\\{([^}]*)\\}/m', $css, $baseImage);
preg_match('/@media\\s*\\(max-width:\\s*680px\\)[\\s\\S]*?\\.brand-landing-image\\s*\\{([^}]*)\\}/', $css, $mobileImage);
preg_match('/@media\\s*\\(max-width:\\s*680px\\)[\\s\\S]*?\\.brand-landing-hero\\s*\\{([^}]*)\\}/', $css, $mobileHero);

$checks = [
    'base brand landing image owns its canonical dimensions and aspect ratio' =>
        isset($baseImage[1]) &&
        str_contains($baseImage[1], 'width: 142px;') &&
        str_contains($baseImage[1], 'height: 177px;') &&
        str_contains($baseImage[1], 'aspect-ratio: 142/177;'),
    'mobile brand landing image only changes visual order' =>
        isset($mobileImage[1]) &&
        str_contains($mobileImage[1], 'order: -1') &&
        !str_contains($mobileImage[1], 'width:') &&
        !str_contains($mobileImage[1], 'height:') &&
        !str_contains($mobileImage[1], 'aspect-ratio:'),
    'mobile brand hero still switches to a single column' =>
        isset($mobileHero[1]) && str_contains($mobileHero[1], 'grid-template-columns: 1fr'),
    'brand landing image remains conditionally rendered from the brand profile' =>
        str_contains($page, 'if (!empty($brandProfile[\\'hero_image\\']))') &&
        str_contains($page, 'class="brand-landing-image"'),
    'brand landing stylesheet remains conditionally loaded only for brand pages' =>
        str_contains($page, 'if (!empty($brandProfile))') &&
        str_contains($page, "'/assets/css/brand-landing.css'"),
    'shared design tokens load before page-specific brand landing CSS' =>
        strpos($layout, "'/assets/css/design-tokens.css'") !== false &&
        strpos($layout, '$pageCss ?? []') !== false &&
        strpos($layout, "'/assets/css/design-tokens.css'") < strpos($layout, '$pageCss ?? []'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " brand landing responsive check(s) failed." . PHP_EOL);
    exit(1);
}

echo "Brand landing responsive checks passed." . PHP_EOL;
