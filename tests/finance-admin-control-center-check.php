<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$checks = [];
$failures = [];

$read = static function (string $relative) use ($root): string {
    $path = $root . DIRECTORY_SEPARATOR . $relative;
    if (!is_file($path)) {
        throw new RuntimeException('Missing required file: ' . $relative);
    }
    return (string)file_get_contents($path);
};
$assert = static function (bool $condition, string $message) use (&$checks, &$failures): void {
    $checks[] = $message;
    if (!$condition) {
        $failures[] = $message;
    }
};

try {
    $layout = $read('views/layouts/admin.php');
    $dashboard = $read('public/admin/financial-center.php');
    $settings = $read('public/admin/financial-settings.php');
    $posting = $read('public/admin/financial-posting.php');
    $incidents = $read('public/admin/payment-incidents.php');
    $migration = $read('database/096_finance_admin_controls.sql');
    $integration = $read('app/services/AccountingIntegrationService.php');
    $css = $read('public/assets/css/admin-finance-control-center.css');

    foreach ([
        'financial-center' => 'مرکز مدیریت مالی',
        'financial-settings' => 'تنظیمات مالی و مالیاتی',
        'financial-posting' => 'سندگذاری رویدادهای مالی',
        'payment-incidents' => 'مغایرت‌ها و شکایات پرداخت',
    ] as $key => $label) {
        $assert(str_contains($layout, "'key' => '" . $key . "'") && str_contains($layout, $label), 'Admin menu entry: ' . $key);
    }

    $assert(str_contains($dashboard, 'payment_verifications') && str_contains($dashboard, 'sadad_gateway_transactions'), 'Dashboard separates verified receipts and Sadad attempts');
    $assert(str_contains($dashboard, 'finance_payment_incidents'), 'Dashboard displays payment incident counters');
    $assert(str_contains($settings, 'FINANCE_PII_ENCRYPTION_KEY') && str_contains($settings, 'aes-256-gcm'), 'Tax and bank identifiers require authenticated encryption key');
    $assert(str_contains($settings, 'national_id_ciphertext') && str_contains($settings, 'iban_fingerprint'), 'Settings page uses encrypted PII schema');
    $assert(str_contains($settings, 'verify_csrf') || str_contains($settings, 'hash_equals($csrf'), 'Settings mutations are CSRF protected');
    $assert(str_contains($incidents, 'finance_payment_incident_events') && str_contains($incidents, 'finance_admin_audit'), 'Incident workflow keeps event and audit history');
    $assert(str_contains($incidents, 'hash_equals($csrf') && str_contains($incidents, 'description'), 'Incident creation and updates are CSRF protected and documented');
    $assert(str_contains($posting, 'AccountingIntegrationService::postInvoice') && str_contains($posting, 'postCompletedRefund'), 'Posting page calls existing accounting integration service');
    $assert(str_contains($posting, 'require_admin_reauthentication') && str_contains($posting, 'name="admin_password"'), 'Journal posting requires current admin password');
    $assert(str_contains($settings, 'require_admin_reauthentication') && str_contains($settings, 'name="admin_password"'), 'Sensitive finance settings require current admin password');
    $assert(str_contains($posting, 'NOT EXISTS (SELECT 1 FROM sadad_gateway_transactions'), 'Posting queue excludes Sadad from manual receipt posting');
    $assert(str_contains($integration, 'NOT EXISTS (') && str_contains($integration, 'sadad_gateway_transactions sg'), 'Accounting service blocks duplicate Sadad journal posting');
    $assert(str_contains($migration, 'default_guard TINYINT GENERATED ALWAYS') && str_contains($migration, 'uq_finance_bank_single_default'), 'Bank table enforces one active default account');
    $assert(str_contains($migration, 'national_id_ciphertext') && str_contains($migration, 'iban_ciphertext') && str_contains($migration, 'account_number_ciphertext'), 'Migration stores taxpayer and bank identifiers encrypted');
    $assert(str_contains($migration, 'finance_payment_incidents') && str_contains($migration, 'finance_payment_incident_events'), 'Migration creates payment incident case history');
    $assert(str_contains($migration, 'accounting_periods'), 'Migration creates accounting period guard table');
    $assert(str_contains($css, '.finance-admin__grid') && str_contains($css, '@media(max-width:720px)'), 'Finance admin styles include responsive layouts');
} catch (Throwable $e) {
    $failures[] = $e->getMessage();
}

foreach ($checks as $check) {
    echo (in_array($check, $failures, true) ? '[FAIL] ' : '[PASS] ') . $check . PHP_EOL;
}
if ($failures) {
    fwrite(STDERR, count($failures) . " finance admin contract check(s) failed." . PHP_EOL);
    exit(1);
}
echo count($checks) . " finance admin contract checks passed." . PHP_EOL;
