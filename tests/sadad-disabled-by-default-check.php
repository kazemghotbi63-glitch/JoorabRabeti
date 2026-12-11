<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$service = file_get_contents($root . '/app/services/SadadGatewayService.php');
$payment = file_get_contents($root . '/public/payment.php');
$gitignore = file_get_contents($root . '/.gitignore');

$checks = [
    'Sadad requires an explicit owner-controlled enable flag and all credentials' =>
        str_contains($service, "env('SADAD_ENABLED', '0') === '1'") &&
        str_contains($service, "self::merchantId() !== ''") &&
        str_contains($service, "self::terminalId() !== ''") &&
        str_contains($service, "self::terminalKey() !== ''"),
    'online payment option is hidden unless Sadad is explicitly configured' =>
        str_contains($payment, 'if (SadadGatewayService::configured())') &&
        str_contains($payment, 'درگاه پرداخت آنلاین هنوز فعال نشده است'),
    'server rejects direct online-payment POSTs when the gateway is not configured' =>
        str_contains($payment, "if (!SadadGatewayService::configured())"),
    'environment secrets remain excluded from version control' =>
        str_contains($gitignore, '.env') &&
        str_contains($gitignore, '!.env.example'),
    'manual bank payment methods remain available independently of Sadad' =>
        str_contains($payment, "['sheba', 'card_to_card', 'cash_receipt', 'online']") &&
        str_contains($payment, 'ثبت درخواست پرداخت'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " Sadad opt-in checks failed." . PHP_EOL);
    exit(1);
}
echo "Sadad opt-in checks passed." . PHP_EOL;
