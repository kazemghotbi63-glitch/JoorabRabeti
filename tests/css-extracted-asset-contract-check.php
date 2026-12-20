<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$read = static function (string $relativePath) use ($root): string {
    $content = file_get_contents($root . '/' . ltrim($relativePath, '/'));
    if (!is_string($content)) {
        throw new RuntimeException('Unable to read required asset: ' . $relativePath);
    }
    return $content;
};

$emailLoader = $read('app/services/EmailTemplateStyle.php');
$mailService = $read('app/services/MailService.php');
$notifyService = $read('app/services/NotifyService.php');
$emailCss = $read('public/assets/css/email-templates.css');

$registerPage = $read('public/register.php');
$registerCss = $read('public/assets/css/register.css');
$customOrdersPage = $read('public/admin/custom-orders.php');
$customOrdersCss = $read('public/assets/css/custom-order-admin.css');
$customOrderSettingsPage = $read('public/admin/custom-order-settings.php');
$customOrderSettingsCss = $read('public/assets/css/admin-custom-order-settings.css');
$customersPage = $read('public/admin/customers.php');
$customersCss = $read('public/assets/css/admin-customers.css');

$pdfLoader = $read('app/services/PdfStyle.php');
$pdfService = $read('app/services/PdfService.php');
$pdfCss = $read('public/assets/css/pdf-service-invoice.css');
$invoicePdfPage = $read('public/invoice-pdf.php');
$invoicePdfCss = $read('public/assets/css/invoice-pdf.css');

$hasInlineStyleAttribute = static function (string $source): bool {
    return preg_match('/\\sstyle\\s*=/i', $source) === 1;
};

$checks = [
    'email CSS is loaded from one local stylesheet' =>
        str_contains($emailLoader, '/public/assets/css/email-templates.css') &&
        str_contains($emailLoader, 'file_get_contents'),
    'mail and notification services embed the shared email stylesheet' =>
        str_contains($mailService, 'EmailTemplateStyle::get()') &&
        str_contains($mailService, '<style>') &&
        str_contains($notifyService, 'EmailTemplateStyle::get()') &&
        str_contains($notifyService, '<style>'),
    'email service PHP contains no inline style attributes' =>
        !$hasInlineStyleAttribute($mailService) &&
        !$hasInlineStyleAttribute($notifyService),
    'email stylesheet exists and is not empty' => trim($emailCss) !== '',
    'customer number fields use a semantic page-scoped class' =>
        substr_count($customersPage, 'class="cu-number-input"') === 6 &&
        str_contains($customersCss, '.cu-number-input') &&
        !str_contains($customersPage, 'rbt-u-fab854ae'),
    'custom order settings use valid markup and semantic page-scoped classes' =>
        str_contains($customOrderSettingsPage, '<div class="header co-settings__legacy-header">') &&
        str_contains($customOrderSettingsPage, 'class="co-settings__value-textarea"') &&
        str_contains($customOrderSettingsPage, 'class="co-settings__empty-state"') &&
        str_contains($customOrderSettingsCss, '.co-settings__legacy-header') &&
        str_contains($customOrderSettingsCss, '.co-settings__value-textarea') &&
        str_contains($customOrderSettingsCss, '.co-settings__empty-state') &&
        !str_contains($customOrderSettingsPage, 'rbt-u-6f9051e3') &&
        !str_contains($customOrderSettingsPage, 'rbt-u-4fb6ca2a') &&
        !str_contains($customOrderSettingsPage, 'rbt-u-869adeb5'),
    'custom order error message uses valid semantic markup and page-scoped CSS' =>
        str_contains($customOrdersPage, '<div class="coa-msg coa-msg--error">') &&
        str_contains($customOrdersCss, '.coa-admin-page .coa-msg--error') &&
        !str_contains($customOrdersPage, 'rbt-u-42c4dcd5'),
    'registration page uses its isolated stylesheet instead of the full storefront core' =>
        !str_contains($registerPage, '/assets/css/core.css') &&
        str_contains($registerPage, '/assets/css/register.css'),
    'registration palette is centralized and contains no literal colors' =>
        str_contains($registerCss, 'var(--rbt-register-color-') &&
        preg_match('/#[0-9a-fA-F]{3,8}\b|rgba?\s*\(/', $registerCss) === 0,
    'PDF service loads CSS from its dedicated local stylesheet' =>
        str_contains($pdfLoader, '/public/assets/css/pdf-service-invoice.css') &&
        str_contains($pdfLoader, 'file_get_contents') &&
        str_contains($pdfService, 'PdfStyle::get()') &&
        str_contains($pdfService, '<style>'),
    'PDF service PHP contains no inline style attributes' =>
        !$hasInlineStyleAttribute($pdfService),
    'PDF logo dimensions are owned by the PDF stylesheet' =>
        str_contains($pdfCss, '.logo-cell img'),
    'standalone invoice PDF route loads its dedicated stylesheet' =>
        str_contains($invoicePdfPage, '/assets/css/invoice-pdf.css') &&
        str_contains($invoicePdfPage, 'file_get_contents') &&
        str_contains($invoicePdfPage, '<style>') &&
        trim($invoicePdfCss) !== '',
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " extracted CSS asset checks failed." . PHP_EOL);
    exit(1);
}

echo "Extracted CSS asset contract checks passed." . PHP_EOL;
