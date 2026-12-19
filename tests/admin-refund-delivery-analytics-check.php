<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$checks = [
    'app/services/SiteAnalyticsService.php' => [
        'site_analytics_visitors',
        'site_analytics_daily',
        'site_analytics_pages_daily',
        "HTTP_DNT",
        "HTTP_SEC_GPC",
        'str_starts_with($path, \'/admin/\')',
    ],
    'views/layouts/main.php' => [
        'SiteAnalyticsService::recordPageView',
        'if (!$isAdmin',
    ],
    'views/layouts/admin.php' => [
        '$countRefundRequests',
        '/admin/refund-workflow',
        '/admin/analytics',
    ],
    'public/admin/refund-workflow.php' => [
        'pending_count',
        'processing_count',
        "activeMenu='refund-workflow'",
    ],
    'public/admin/shipping.php' => [
        'LEFT JOIN order_shipments os',
        'requested_delivery_date',
        'requested_delivery_slot',
        'زمان انتخابی مشتری',
    ],
    'public/admin/orders.php' => [
        'LEFT JOIN order_shipments os',
        'requested_delivery_slot_key',
        'زمان دریافت انتخابی',
    ],
    'public/admin/order-detail.php' => [
        'LEFT JOIN order_shipments os',
        'requested_delivery_date',
        'زمان دریافت انتخابی مشتری',
    ],
    'public/admin/analytics.php' => [
        'site_analytics_daily',
        'payment_verifications',
        'financial_transactions',
        'paid_order_value',
        'صفحات پربازدید',
    ],
    'database/075_site_analytics.sql' => [
        'CREATE TABLE IF NOT EXISTS site_analytics_daily',
        'CREATE TABLE IF NOT EXISTS site_analytics_visitors',
        'CREATE TABLE IF NOT EXISTS site_analytics_pages_daily',
    ],
];

$failures = [];

foreach ($checks as $relativePath => $needles) {
    $fullPath = $root . '/' . $relativePath;
    if (!is_file($fullPath)) {
        $failures[] = $relativePath . ': file missing';
        continue;
    }

    $content = file_get_contents($fullPath);
    if ($content === false) {
        $failures[] = $relativePath . ': unable to read';
        continue;
    }

    foreach ($needles as $needle) {
        if (!str_contains($content, $needle)) {
            $failures[] = $relativePath . ': missing expected marker ' . $needle;
        }
    }
}

if ($failures !== []) {
    fwrite(STDERR, "Admin refund, delivery and analytics checks failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "Admin refund, delivery and analytics checks passed.\n";
