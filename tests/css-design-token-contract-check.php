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
];

foreach ([
    'public/assets/css/footer-contact.css',
    'public/assets/css/header-refinements.css',
    'public/assets/css/product-card.css',
] as $relativePath) {
    $checks[$relativePath . ' contains no hardcoded color literals'] =
        preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\s*\(/', $contents[$relativePath]) !== 1;
}

if (preg_match('/:root\s*\{([^}]*)\}/s', $contents['public/assets/css/home.css'], $homeRoot) !== 1) {
    throw new RuntimeException('Homepage token alias block was not found.');
}

$checks['homepage root palette uses central tokens rather than literal colors'] =
    preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\s*\(/', $homeRoot[1]) !== 1;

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
