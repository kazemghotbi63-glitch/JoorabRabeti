<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$service = file_get_contents($root . '/app/services/SadadGatewayService.php');
$payment = file_get_contents($root . '/public/payment.php');
$gitignore = file_get_contents($root . '/.gitignore');
$envExample = file_get_contents($root . '/.env.example');

$checks = [
    'Sadad requires an explicit owner-controlled enable flag and all credentials' =>
        str_contains($service, "env('SADAD_ENABLED', '0') === '1'") &&
        str_contains($service, "self::merchantId() !== ''") &&
        str_contains($service, "self::terminalId() !== ''") &&
        str_contains($service, "self::terminalKey() !== ''"),
    'the customer payment page presents the Sadad-only payment card' =>
        str_contains($payment, 'payment-sadad-card') &&
        str_contains($payment, 'انتقال به درگاه پرداخت سداد'),
    'the server accepts only the online payment method' =>
        str_contains($payment, "if (\$method !== 'online')"),
    'manual bank-transfer and receipt methods are removed from customer checkout' =>
        !str_contains($payment, 'card_to_card') &&
        !str_contains($payment, 'cash_receipt') &&
        !str_contains($payment, 'payment_sheba'),
    'an unconfigured Sadad gateway is visibly disabled and cannot start payment' =>
        str_contains($payment, 'if (!SadadGatewayService::configured())') &&
        str_contains($payment, 'درگاه سداد هنوز روی سرور پیکربندی نشده است'),
    'the local Sadad and Shaparak image files are used by default' =>
        str_contains($payment, 'Part 2.2.jpg') &&
        str_contains($payment, 'Part 2.3.jpg'),
    'Sadad callback configuration requires an HTTPS public URL' =>
        str_contains($service, "env('SADAD_RETURN_URL', '')") &&
        str_contains($service, "!== 'https'") &&
        str_contains($service, '/payment/callback'),
    'environment secrets remain excluded from version control' =>
        str_contains($gitignore, '.env') &&
        str_contains($gitignore, '!.env.example') &&
        str_contains($gitignore, 'env'),
    'the environment template documents the real local logo filenames' =>
        str_contains($envExample, 'SADAD_LOGO_FILE=Part 2.2.jpg') &&
        str_contains($envExample, 'SHAPARAK_LOGO_FILE=Part 2.3.jpg'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " Sadad-only checkout checks failed." . PHP_EOL);
    exit(1);
}
echo "Sadad-only checkout checks passed." . PHP_EOL;
