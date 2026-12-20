<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$paths = [
    'public/assets/css/design-tokens.css',
    'public/assets/css/typography.css',
    'public/assets/css/core.css',
    'public/assets/css/core.min.css',
    'public/assets/css/footer-contact.css',
    'public/assets/css/header-refinements.css',
    'public/assets/css/home.css',
    'public/assets/css/product-card.css',
];

$contents = [];
foreach ($paths as $relativePath) {
    $content = file_get_contents($root . '/' . $relativePath);
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read CSS asset: ' . $relativePath);
    }
    $contents[$relativePath] = $content;
}

$definitions = [];
foreach ($contents as $content) {
    preg_match_all('/(--[a-zA-Z0-9_-]+)\s*:/', $content, $matches);
    foreach ($matches[1] as $name) {
        $definitions[$name] = true;
    }
}

$references = [];
foreach (array_slice($contents, 1, null, true) as $content) {
    preg_match_all('/var\(\s*(--[a-zA-Z0-9_-]+)/', $content, $matches);
    foreach ($matches[1] as $name) {
        $references[$name] = true;
    }
}

$missing = array_values(array_diff(array_keys($references), array_keys($definitions)));

$checks = [
    'all component custom properties resolve to a declared token or local alias' => $missing === [],
    'design tokens have one canonical root block' =>
        preg_match_all('/:root\\s*\\{/', $contents['public/assets/css/design-tokens.css']) === 1,
    'core stylesheets consume tokens without redefining root variables' =>
        preg_match_all('/:root\\s*\\{/', $contents['public/assets/css/core.css']) === 0 &&
        preg_match_all('/:root\\s*\\{/', $contents['public/assets/css/core.min.css']) === 0,
    'design tokens are the only stylesheet with a root block' => (static function () use ($root): bool {
        $cssFiles = glob($root . '/public/assets/css/*.css') ?: [];
        foreach ($cssFiles as $cssPath) {
            $css = file_get_contents($cssPath);
            if (!is_string($css)) {
                return false;
            }
            $rootCount = preg_match_all('/:root\\s*\\{/', $css);
            $expected = basename($cssPath) === 'design-tokens.css' ? 1 : 0;
            if ($rootCount !== $expected) {
                return false;
            }
        }
        return true;
    })(),
    'canonical design tokens contain no duplicate declarations' => (static function () use ($contents): bool {
        preg_match_all('/^\\s*(--[a-zA-Z0-9_-]+)\\s*:/m', $contents['public/assets/css/design-tokens.css'], $matches);
        return count($matches[1]) === count(array_unique($matches[1]));
    })(),
];

foreach ([
    'public/assets/css/footer-contact.css',
    'public/assets/css/header-refinements.css',
    'public/assets/css/product-card.css',
] as $relativePath) {
    $checks[$relativePath . ' contains no hardcoded color literals'] =
        preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\s*\(/', $contents[$relativePath]) !== 1;
}

$checks['homepage palette aliases are centralized and no page root block remains'] =
    preg_match('/:root\\s*\\{/', $contents['public/assets/css/home.css']) === 0 &&
    preg_match('/--rb-teal:\\s*var\\(--rbt-color-brand\\);/', $contents['public/assets/css/design-tokens.css']) === 1 &&
    preg_match('/--rb-orange:\\s*var\\(--rbt-color-action\\);/', $contents['public/assets/css/design-tokens.css']) === 1 &&
    preg_match('/--rb-shadow-md:\\s*var\\(--rbt-shadow-home-md\\);/', $contents['public/assets/css/design-tokens.css']) === 1;

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    if ($missing !== []) {
        fwrite(STDERR, 'Undefined CSS variables: ' . implode(', ', $missing) . PHP_EOL);
    }
    fwrite(STDERR, count($failed) . " CSS design-token checks failed." . PHP_EOL);
    exit(1);
}

echo "CSS design-token contract checks passed." . PHP_EOL;
