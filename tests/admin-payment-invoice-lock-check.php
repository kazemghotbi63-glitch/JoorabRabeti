<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$path = $root . '/public/admin/payments.php';
$source = file_get_contents($path);
if (!is_string($source)) {
    fwrite(STDERR, "Unable to read public/admin/payments.php" . PHP_EOL);
    exit(1);
}

$extractBlock = static function (string $source, string $startMarker, string $endMarker): string {
    $start = strpos($source, $startMarker);
    if ($start === false) {
        return '';
    }
    $end = strpos($source, $endMarker, $start + strlen($startMarker));
    if ($end === false) {
        return substr($source, $start);
    }
    return substr($source, $start, $end - $start);
};

$verify = $extractBlock($source, 'if ($action === \'verify_payment\')', 'if ($action === \'adjust_payment\')');
$adjust = $extractBlock($source, 'if ($action === \'adjust_payment\')', 'if ($action === \'reject_payment\')');
$reject = $extractBlock($source, 'if ($action === \'reject_payment\')', 'if ($action === \'settle_creditor\')');
$lockHelper = $extractBlock($source, '$lockPaymentContext = static function', '/* ═══ CSRF ═══ */');

$locksInvoice = static function (string $block): bool {
    return $block !== '' && str_contains($block, '$lockPaymentContext(');
};

$reconcilePosition = strpos($adjust, '$fin = $reconcile(');
$commitPosition = strpos($adjust, '$db->commit();');

$checks = [
    'payment verification locks its invoice row' => $locksInvoice($verify),
    'payment amount adjustment locks its invoice row' => $locksInvoice($adjust),
    'payment rejection locks its invoice row' => $locksInvoice($reject),
    'payment context locks order, invoice and submission in a consistent order' =>
        str_contains($lockHelper, 'SELECT id FROM orders WHERE id = ? LIMIT 1 FOR UPDATE')
        && str_contains($lockHelper, 'SELECT id FROM invoices WHERE id = ? LIMIT 1 FOR UPDATE')
        && str_contains($lockHelper, 'SELECT status FROM payment_submissions WHERE id = ? LIMIT 1 FOR UPDATE')
        && strpos($lockHelper, '$orderLock =') < strpos($lockHelper, '$invoiceLock =')
        && strpos($lockHelper, '$invoiceLock =') < strpos($lockHelper, '$submissionLock ='),
    'payment amount adjustment locks its verification evidence' =>
        str_contains($adjust, '$lockPaymentContext((int)$sub[\'invoice_id\'], $subId, true)')
        && str_contains($lockHelper, 'FROM payment_verifications'),
    'adjustment reconciles financial totals before committing' =>
        $reconcilePosition !== false && $commitPosition !== false && $reconcilePosition < $commitPosition,
    'admin payment POST remains protected by CSRF validation' =>
        str_contains($source, "(string)(\$_POST['csrf'] ?? '')")
        && str_contains($source, 'if ($_SERVER[\'REQUEST_METHOD\'] === \'POST\')'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) {
        $failed[] = $label;
    }
}
if ($failed) {
    fwrite(STDERR, count($failed) . " payment invoice-lock checks failed." . PHP_EOL);
    exit(1);
}
echo "All payment invoice-lock checks passed." . PHP_EOL;
