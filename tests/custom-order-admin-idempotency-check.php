<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/admin/custom-orders.php');
$common = file_get_contents($root . '/public/custom-order-common.php');

$checks = [
    'admin custom-order actions lock the order row inside a transaction' =>
        str_contains($page, "SELECT * FROM custom_orders WHERE id = ? FOR UPDATE") &&
        str_contains($page, '$db->beginTransaction()'),
    'proforma approval is idempotent and only allowed before the first issue' =>
        str_contains($page, "!empty(\$cur['proforma_number'])") &&
        str_contains($page, "['submitted','admin_review']"),
    'sample dispatch requires carrier and tracking and cannot be repeated' =>
        str_contains($page, "!empty(\$cur['sample_sent_at'])") &&
        str_contains($page, '$carrier ===' . " ''") &&
        str_contains($page, '$track ===' . " ''"),
    'settlement is issued only after customer sample approval and must be positive' =>
        str_contains($page, "(\$cur['sample_status'] ?? '') !== 'approved'") &&
        str_contains($page, '$setAmt <= 0'),
    'down payment and settlement confirmation require a receipt and prevent duplicate confirmation' =>
        str_contains($page, "!empty(\$cur['down_payment_paid_at'])") &&
        str_contains($page, "!empty(\$cur['settlement_paid_at'])") &&
        str_contains($page, "!empty(\$cur['down_payment_receipt_path'])") &&
        str_contains($page, "!empty(\$cur['settlement_receipt_path'])"),
    'bulk shipment and delivery require correct stages and cannot issue duplicate final invoices' =>
        str_contains($page, "!empty(\$cur['shipped_at'])") &&
        str_contains($page, "!empty(\$cur['final_invoice_number'])") &&
        str_contains($page, "\$st !== 'quality_control'") &&
        str_contains($page, "\$st !== 'shipped'"),
    'optional identity verification requires both document images' =>
        str_contains($page, "!empty(\$cur['id_card_front_path'])") &&
        str_contains($page, "!empty(\$cur['id_card_back_path'])"),
    'manual stage changes reject invalid and no-op transitions' =>
        str_contains($page, '!co_stage_valid($to)') &&
        str_contains($page, '$to === $st'),
    'custom order workflow uses the canonical 11 stages' =>
        str_contains($common, "'sample_production'") &&
        str_contains($common, "'sample_approval'") &&
        str_contains($common, "'quality_control'"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " custom order admin checks failed." . PHP_EOL);
    exit(1);
}
echo "Custom order admin idempotency checks passed." . PHP_EOL;
