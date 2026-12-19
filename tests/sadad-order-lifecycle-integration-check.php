<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$read = static function (string $relative) use ($root): string {
    $path = $root . '/' . $relative;
    $contents = is_file($path) ? file_get_contents($path) : false;
    if (!is_string($contents)) {
        fwrite(STDERR, "Missing source: {$relative}" . PHP_EOL);
        exit(1);
    }
    return $contents;
};

$lifecycle = $read('app/services/OrderLifecycleService.php');
$callback = $read('public/payment-callback.php');
$reconciliation = $read('app/services/SadadReconciliationService.php');
$adminFinance = $read('public/admin/payments.php');
$legacyFinance = $read('public/payments.php');
$migration = $read('database/093_sadad_gateway_transactions.sql');

$sadadMigrations = glob($root . '/database/*sadad*.sql') ?: [];
$sadadMigrationNames = array_map('basename', $sadadMigrations);
sort($sadadMigrationNames);

$checks = [
    'callback delegates invoice/order settlement to OrderLifecycleService' =>
        str_contains($callback, 'OrderLifecycleService::reconcileVerifiedPayment(')
        && !preg_match('/UPDATE\\s+orders\\s+SET\\s+status/i', $callback),
    'cron reconciliation delegates invoice/order settlement to OrderLifecycleService' =>
        str_contains($reconciliation, 'OrderLifecycleService::reconcileVerifiedPayment(')
        && !preg_match('/UPDATE\\s+orders\\s+SET\\s+status/i', $reconciliation)
        && !str_contains($reconciliation, "SET status='pending_review'"),
    'callback, cron and finance acquire order/invoice/submission locks consistently' =>
        strpos($callback, '$orderLock =') !== false
        && strpos($callback, '$orderLock =') < strpos($callback, '$invoiceLock =')
        && strpos($callback, '$invoiceLock =') < strpos($callback, '$submissionLock =')
        && str_contains($reconciliation, 'self::lockOrderAndInvoice(')
        && str_contains($adminFinance, '$orderLock =')
        && strpos($adminFinance, '$orderLock =') < strpos($adminFinance, '$invoiceLock =')
        && strpos($adminFinance, '$invoiceLock =') < strpos($adminFinance, '$submissionLock ='),
    'shared reconciliation updates invoice and order payment state' =>
        str_contains($lifecycle, 'public static function reconcileVerifiedPayment(')
        && str_contains($lifecycle, 'SET paid_total = ?, status = ?, reconciliation_type = ?, reconciliation_amount = ?')
        && str_contains($lifecycle, 'SET payment_status = ?, updated_at = NOW()'),
    'full settlement enters fulfilment through the guarded transition graph' =>
        str_contains($lifecycle, "self::advance(")
        && str_contains($lifecycle, "'processing'")
        && str_contains($lifecycle, 'guardRefundPayable'),
    'advance participates safely in an existing transaction' =>
        str_contains($lifecycle, '$ownsTransaction = !$db->inTransaction();')
        && str_contains($lifecycle, 'if ($ownsTransaction) {')
        && str_contains($lifecycle, 'public static function advance('),
    'canonical finance page uses shared reconciliation and legacy route redirects to it' =>
        str_contains($adminFinance, 'OrderLifecycleService::reconcileVerifiedPayment(')
        && str_contains($legacyFinance, "Location: /admin/payments"),
    'Sadad transaction ledger protects financial evidence from cascading deletion' =>
        str_contains($migration, 'ON DELETE RESTRICT')
        && !str_contains($migration, 'ON DELETE CASCADE'),
    'only one Sadad-specific SQL migration exists and it is migration 093' =>
        $sadadMigrationNames === ['093_sadad_gateway_transactions.sql'],
    'finance warning points to the existing 093 migration' =>
        str_contains($adminFinance, 'database/093_sadad_gateway_transactions.sql')
        && !str_contains($adminFinance, 'database/077_sadad_gateway_transactions.sql'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed) {
    fwrite(STDERR, count($failed) . ' Sadad lifecycle integration checks failed.' . PHP_EOL);
    exit(1);
}

echo 'Sadad lifecycle integration checks passed.' . PHP_EOL;
