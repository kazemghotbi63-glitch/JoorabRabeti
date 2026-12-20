<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/CategorySeoService.php';

$cases = [
    [
        'category' => ['name' => 'مردانه'],
        'parent' => '',
        'count' => 24,
        'label' => 'جوراب مردانه',
    ],
    [
        'category' => ['name' => 'مچی'],
        'parent' => 'زنانه',
        'count' => 8,
        'label' => 'جوراب زنانه مچی',
    ],
    [
        'category' => ['name' => 'مچی مردانه گلدوزی شده'],
        'parent' => 'مردانه',
        'count' => 12,
        'label' => 'جوراب مچی مردانه گلدوزی شده',
    ],
    [
        'category' => ['name' => 'جوراب ساق بلند'],
        'parent' => 'زنانه',
        'count' => 5,
        'label' => 'جوراب زنانه ساق بلند',
    ],
];

foreach ($cases as $case) {
    $seo = CategorySeoService::build($case['category'], $case['parent'], $case['count']);

    if ($seo['label'] !== $case['label']) {
        fwrite(STDERR, 'Unexpected category label: ' . $seo['label'] . PHP_EOL);
        exit(1);
    }

    if (
        !str_contains($seo['title'], $case['label'])
        || !str_contains($seo['description'], $case['label'])
        || $seo['intro'] === ''
    ) {
        fwrite(STDERR, 'Generated category metadata is incomplete for: ' . $case['label'] . PHP_EOL);
        exit(1);
    }

    if (function_exists('mb_strlen') && mb_strlen($seo['title'], 'UTF-8') > 70) {
        fwrite(STDERR, 'Generated category title exceeds 70 characters.' . PHP_EOL);
        exit(1);
    }

    if (function_exists('mb_strlen') && mb_strlen($seo['description'], 'UTF-8') > 160) {
        fwrite(STDERR, 'Generated category description exceeds 160 characters.' . PHP_EOL);
        exit(1);
    }
}

$manual = CategorySeoService::build([
    'name' => 'زنانه',
    'meta_title' => 'عنوان اختصاصی زنانه',
    'meta_description' => 'توضیح اختصاصی زنانه',
    'seo_intro' => 'متن اختصاصی و تأییدشده این دسته',
], '', 10);

if (
    $manual['title'] !== 'عنوان اختصاصی زنانه'
    || $manual['description'] !== 'توضیح اختصاصی زنانه'
    || $manual['intro'] !== 'متن اختصاصی و تأییدشده این دسته'
) {
    fwrite(STDERR, 'Admin-authored category SEO fields must take precedence.' . PHP_EOL);
    exit(1);
}

$multilineIntro = "پاراگراف اول\nپاراگراف دوم";
$multiline = CategorySeoService::build([
    'name' => 'زنانه',
    'seo_intro' => $multilineIntro,
], '', 4);
if ($multiline['intro'] !== $multilineIntro) {
    fwrite(STDERR, 'Manual category intro line breaks must be preserved.' . PHP_EOL);
    exit(1);
}

$empty = CategorySeoService::build(['name' => 'پشمی'], '', 0);
if ($empty['intro'] !== '') {
    fwrite(STDERR, 'An empty category must not receive generated product copy.' . PHP_EOL);
    exit(1);
}

echo "SEO category metadata contract checks passed." . PHP_EOL;
