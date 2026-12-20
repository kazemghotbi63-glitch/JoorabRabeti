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
$taxPage = $read('public/admin/tax-reconciliation.php');
$taxCss = $read('public/assets/css/admin-tax-reconciliation.css');
$storiesPage = $read('public/admin/stories.php');
$storiesCss = $read('public/assets/css/admin-stories-page.css');
$productFormPage = $read('public/admin/product-form.php');
$productFormCss = $read('public/assets/css/admin-product-form.css');
$backupPage = $read('public/admin/backup.php');
$stockAdjustPage = $read('public/admin/stock-adjust.php');
$stockInPage = $read('public/admin/stock-in.php');
$adminCss = $read('public/assets/css/admin.css');
$productsPage = $read('public/admin/products.php');
$productsCss = $read('public/assets/css/admin-products.css');
$brandPages = $read('public/admin/brand-pages.php');
$brandPagesCss = $read('public/assets/css/admin-brand-pages.css');
$ordersPage = $read('public/admin/orders.php');
$ordersCss = $read('public/assets/css/admin-orders.css');
$shippingPage = $read('public/admin/shipping.php');
$shipmentsPage = $read('public/admin/shipments.php');
$shippingSettingsPage = $read('public/admin/shipping-settings.php');
$shippingComponentsCss = $read('public/assets/css/admin-shipping-components.css');
$productDetailPage = $read('public/product.php');
$productPageCss = $read('public/assets/css/product-page.css');
$productDetailComponentsCss = $read('public/assets/css/product-detail-components.css');
$productPageJs = $read('public/assets/js/product-page.js');
$categoriesPage = $read('public/admin/categories.php');
$categoriesCss = $read('public/assets/css/admin-categories.css');
$usersPage = $read('public/admin/users.php');
$usersCss = $read('public/assets/css/admin-users.css');
$creditorsPage = $read('public/admin/accounting-creditors.php');
$creditorsCss = $read('public/assets/css/admin-accounting-creditors.css');
$magazinePage = $read('public/admin/magazine.php');
$magazineCss = $read('public/assets/css/admin-magazine.css');
$accountingOperationsPage = $read('public/admin/accounting-operations-status.php');
$accountingOperationsCss = $read('public/assets/css/admin-accounting-operations-status.css');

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
    'accounting operations status page loads dedicated semantic CSS' =>
        str_contains($accountingOperationsPage, 'accounting-operations-status__title') &&
        str_contains($accountingOperationsPage, 'accounting-operations-status__table-wrap') &&
        str_contains($accountingOperationsPage, '/assets/css/admin-accounting-operations-status.css') &&
        str_contains($accountingOperationsCss, '.accounting-operations-status__warning') &&
        str_contains($accountingOperationsCss, '.accounting-operations-status__header-cell') &&
        !str_contains($accountingOperationsPage, 'rbt-u-5882a2bd'),
    'categories page uses semantic classes and valid markup' =>
        str_contains($categoriesPage, 'cat-add-sub-btn--root') &&
        str_contains($categoriesPage, '<div class="cat-sub-wrap') &&
        str_contains($categoriesCss, '.cat-add-sub-btn--root') &&
        str_contains($categoriesCss, '.cat-sub-actions .btn.cat-edit-btn') &&
        !str_contains($categoriesPage, 'rbt-u-518cb893') &&
        !str_contains($categoriesPage, 'rbt-u-809ebd94') &&
        !str_contains($categoriesPage, 'rbt-u-d9fcbe51') &&
        !str_contains($categoriesPage, 'rbt-u-18e3ff2c'),
    'users password reset dialog uses semantic page-scoped classes' =>
        str_contains($usersPage, 'class="admin-user-password-trigger"') &&
        str_contains($usersPage, 'class="admin-user-reset-dialog"') &&
        str_contains($usersPage, 'class="admin-user-reset-cancel"') &&
        str_contains($usersCss, '.admin-user-password-trigger') &&
        str_contains($usersCss, '.admin-user-reset-dialog') &&
        str_contains($usersCss, '.admin-user-reset-cancel'),
    'creditor settlement fields and action use semantic classes' =>
        substr_count($creditorsPage, 'class="fc-bank-reference-input"') === 2 &&
        str_contains($creditorsPage, 'class="fc-confirm-payment"') &&
        str_contains($creditorsPage, 'class="fc-issue-amount-input"') &&
        str_contains($creditorsCss, '.fc-bank-reference-input') &&
        str_contains($creditorsCss, '.fc-confirm-payment') &&
        str_contains($creditorsCss, '.fc-issue-amount-input'),
    'magazine admin uses semantic media and action classes' =>
        str_contains($magazinePage, 'class="mag-cover-preview"') &&
        str_contains($magazinePage, 'class="mag-form-actions"') &&
        str_contains($magazinePage, '<a class="mag-btn mag-btn--secondary"') &&
        str_contains($magazinePage, 'class="mag-table-scroll"') &&
        str_contains($magazineCss, '.mag-cover-preview') &&
        str_contains($magazineCss, '.mag-form-actions') &&
        str_contains($magazineCss, '.mag-btn--secondary') &&
        str_contains($magazineCss, '.mag-table-scroll'),
    'product edit action uses valid semantic page-scoped CSS' =>
        str_contains($productsPage, 'class="btn admin-product-edit-button"') &&
        str_contains($productsCss, '.admin-product-edit-button') &&
        !str_contains($productsPage, 'rbt-u-4f558afd'),
    'brand page story and public URL fields use semantic classes' =>
        str_contains($brandPages, 'class="bp-story-textarea"') &&
        str_contains($brandPages, 'class="bp-public-url"') &&
        str_contains($brandPagesCss, '.bp-story-textarea') &&
        str_contains($brandPagesCss, '.bp-public-url') &&
        !str_contains($brandPages, 'rbt-u-f7f6acd4') &&
        !str_contains($brandPages, 'rbt-u-4fbeea2'),
    'orders date and action links use semantic classes' =>
        substr_count($ordersPage, 'class="admin-date-filter-input"') === 2 &&
        str_contains($ordersPage, 'class="admin-order-number-link"') &&
        str_contains($ordersPage, 'class="order-detail-link"') &&
        str_contains($adminCss, '.admin-date-filter-input') &&
        str_contains($adminCss, '.admin-order-number-link') &&
        str_contains($ordersCss, '.order-detail-link') &&
        substr_count($shippingPage, 'class="admin-date-filter-input"') === 2 &&
        str_contains($shippingPage, 'class="admin-order-number-link"') &&
        !str_contains($shippingPage, 'rbt-u-e7488263') &&
        !str_contains($shippingPage, 'rbt-u-c330b682') &&
        !str_contains($ordersPage, 'rbt-u-e7488263') &&
        !str_contains($ordersPage, 'rbt-u-c330b682') &&
        !str_contains($ordersPage, 'rbt-u-891ebe64'),
    'backup and stock pages use valid semantic shared alert classes' =>
        substr_count($backupPage, 'class="alert alert-success admin-alert--success"') === 1 &&
        substr_count($backupPage, 'class="alert alert-error admin-alert--error"') === 1 &&
        substr_count($stockAdjustPage, 'class="alert alert-success admin-alert--success"') === 1 &&
        substr_count($stockAdjustPage, 'class="alert alert-error admin-alert--error"') === 1 &&
        substr_count($stockInPage, 'class="alert alert-success admin-alert--success"') === 1 &&
        substr_count($stockInPage, 'class="alert alert-error admin-alert--error"') === 1 &&
        str_contains($adminCss, '.admin-alert--success') &&
        str_contains($adminCss, '.admin-alert--error') &&
        !str_contains($backupPage, 'rbt-u-9def31d') &&
        !str_contains($backupPage, 'rbt-u-cf63362f'),
    'product detail has one smart-cart style owner and no unused recommendation selectors' =>
        str_contains($productDetailPage, 'class="pd-smart-cart-return"') &&
        substr_count($productPageCss, '.pd-smart-cart-return-wrap {') === 1 &&
        substr_count($productPageCss, '.pd-smart-cart-return {') === 1 &&
        substr_count($productPageCss, '.pd-smart-cart-return:hover {') === 1 &&
        substr_count($productPageCss, '.pd-smart-cart-return span {') === 1 &&
        str_contains($productPageCss, 'text-decoration: none;') &&
        str_contains($productPageCss, 'transform: translateY(-1px);') &&
        !str_contains($productDetailComponentsCss, '.pd-smart-cart-return') &&
        !str_contains($productPageCss, '.pd-recommend') &&
        !str_contains($productDetailPage . $productPageJs, 'pd-recommend') &&
        str_contains($productDetailComponentsCss, '.rabeti-rec-section') &&
        str_contains($productDetailComponentsCss, '.rabeti-rec-card'),
    'shipping administration pages load semantic shared CSS without hash utilities' =>
        str_contains($shippingPage, '/assets/css/admin-shipping-components.css') &&
        str_contains($shipmentsPage, '/assets/css/admin-shipping-components.css') &&
        str_contains($shippingSettingsPage, '/assets/css/admin-shipping-components.css') &&
        str_contains($shippingPage, "filemtime(ROOT_PATH . '/public/assets/css/admin-shipping-components.css')") &&
        str_contains($shipmentsPage, "filemtime(ROOT_PATH . '/public/assets/css/admin-shipping-components.css')") &&
        str_contains($shippingSettingsPage, "filemtime(ROOT_PATH . '/public/assets/css/admin-shipping-components.css')") &&
        str_contains($shippingPage, 'admin-shipping__tracking-input') &&
        str_contains($shipmentsPage, 'admin-shipments__return-form') &&
        str_contains($shippingSettingsPage, 'admin-shipping-settings__field-control') &&
        str_contains($shippingComponentsCss, '.admin-shipping__tracking-input') &&
        str_contains($shippingComponentsCss, '.admin-shipments__return-form') &&
        str_contains($shippingComponentsCss, '.admin-shipping-settings__field-control') &&
        !preg_match('/\\brbt-u-[a-f0-9]{6,8}\\b/', $shippingPage . $shipmentsPage . $shippingSettingsPage),
    'tax reconciliation current-month link uses page-scoped CSS' =>
        str_contains($taxPage, 'class="taxr-current-month-link"') &&
        str_contains($taxCss, '.taxr .taxr-current-month-link') &&
        !str_contains($taxPage, 'rbt-u-42b20b3e'),
    'stories media field markup and compact width use semantic CSS' =>
        str_contains($storiesPage, '<div class="form-field form-field--compact">') &&
        str_contains($storiesCss, '.story-admin-page .form-field--compact') &&
        !str_contains($storiesPage, 'rbt-u-3f536d76'),
    'readonly product specification inputs use semantic CSS' =>
        substr_count($productFormPage, 'class="pf-input--readonly"') === 2 &&
        str_contains($productFormCss, '.pf-field .pf-input--readonly') &&
        !str_contains($productFormPage, 'rbt-u-3b2ff308'),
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
