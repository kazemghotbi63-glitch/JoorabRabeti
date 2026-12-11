<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$callback = file_get_contents($root . '/public/payment-callback.php');
if (!is_string($callback)) {
    fwrite(STDERR, "Missing Sadad callback source." . PHP_EOL);
    exit(1);
}

$verifyPos = strpos($callback, '$verified = SadadGatewayService::verify($token);');
$rejectPos = strpos($callback, "UPDATE payment_submissions SET status='rejected'");
$verifiedPos = strpos($callback, "SET status='verified'");
$callbackEvidencePos = strpos($callback, 'callback_res_code=?, callback_payload=?');
$checks = [
    'every callback is verified with Sadad server-side' => $verifyPos !== false,
    'callback ResCode is not trusted as a failure decision' => !str_contains($callback, 'if ($resCode !== 0)'),
    'callback evidence is persisted before server verification' =>
        strpos($callback, '$callbackEvidence = [') !== false &&
        $callbackEvidencePos !== false && $verifyPos !== false && $callbackEvidencePos < $verifyPos,
    'a payment submission is not rejected before server verification' =>
        $rejectPos !== false && $verifyPos !== false && $rejectPos > $verifyPos,
    'verified OrderId and amount must match the stored Sadad transaction' =>
        str_contains($callback, '$verifiedOrderId !== $orderId') &&
        str_contains($callback, '$verifiedRials !== (int)$tx[\\'amount_rials\\']'),
    'transaction becomes verified only after the server-side verification call' =>
        $verifiedPos !== false && $verifyPos !== false && $verifiedPos > $verifyPos,
    'duplicate verified callbacks are idempotent' =>
        str_contains($callback, "if (\\$tx[") &&
        str_contains($callback, "=== 'verified')"),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . ' Sadad callback verification checks failed.' . PHP_EOL);
    exit(1);
}
echo 'Sadad callback verification checks passed.' . PHP_EOL;
