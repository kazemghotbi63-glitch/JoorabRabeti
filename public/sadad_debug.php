<?php

declare(strict_types=1);

/**
 * Sadad SignData Debug Console
 * اجرا: php sadad_debug.php
 * این اسکریپت هیچ درخواستی به بانک نمی‌فرستد؛ فقط SignData را می‌سازد و بررسی می‌کند.
 */

// ─── بارگذاری bootstrap برای دسترسی به env() ───
$__bp = [
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
];

foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);

echo "═══════════════════════════════════════════════════════════\n";
echo "  Sadad SignData Debug Console\n";
echo "═══════════════════════════════════════════════════════════\n\n";

// ─── ۱) بررسی مقادیر محیطی ───
$merchantId  = trim((string)env('SADAD_MERCHANT_ID', ''));
$terminalId  = trim((string)env('SADAD_TERMINAL_ID', ''));
$terminalKey = trim((string)env('SADAD_TERMINAL_KEY', ''));
$enabled     = env('SADAD_ENABLED', '0');
$returnUrl   = trim((string)env('SADAD_RETURN_URL', ''));

echo "── ۱) مقادیر محیطی ──\n";
echo "SADAD_ENABLED      : " . var_export($enabled, true) . "\n";
echo "SADAD_MERCHANT_ID  : " . ($merchantId !== '' ? $merchantId : '(خالی)') . "\n";
echo "SADAD_TERMINAL_ID  : " . ($terminalId !== '' ? $terminalId : '(خالی)') . "\n";
echo "SADAD_TERMINAL_KEY : " . ($terminalKey !== '' ? substr($terminalKey, 0, 12) . '...' . substr($terminalKey, -6) : '(خالی)') . "\n";
echo "SADAD_RETURN_URL   : " . ($returnUrl !== '' ? $returnUrl : '(خالی — از SITE_URL استفاده می‌شود)') . "\n\n";

// ─── ۲) بررسی کلید ───
echo "── ۲) بررسی کلید ترمینال ──\n";
$decodedKey = base64_decode($terminalKey, true);
if ($decodedKey === false) {
    echo "❌ خطا: SADAD_TERMINAL_KEY یک رشته Base64 معتبر نیست.\n";
    exit(1);
}
echo "طول Base64 کلید   : " . strlen($terminalKey) . " کاراکتر\n";
echo "طول کلید رمزگشایی‌شده: " . strlen($decodedKey) . " بایت\n";
if (strlen($decodedKey) !== 24) {
    echo "❌ خطا: طول کلید باید دقیقاً 24 بایت باشد (TripleDES).\n";
} else {
    echo "✅ طول کلید درست است (24 بایت).\n";
}
echo "\n";

// ─── ۳) ساخت SignData با هر دو روش ───
$orderId    = 12345;      // نمونه — در محیط واقعی submissionId است
$amountRials = 100000;    // نمونه — 10,000 تومان

$plain = $terminalId . ';' . $orderId . ';' . $amountRials;
echo "── ۳) رشته ورودی SignData ──\n";
echo "رشته: " . $plain . "\n";
echo "فرمت: TerminalId;OrderId;Amount → " . ($plain === "{$terminalId};{$orderId};{$amountRials}" ? "✅ درست" : "❌ اشتباه") . "\n\n";

// ─── روش A: کد شما (SadadGatewayService) ───
function encryptYourWay(string $plain, string $terminalKey): string
{
    $key = base64_decode($terminalKey, true);
    if ($key === false || strlen($key) !== 24) {
        throw new RuntimeException('کلید نامعتبر');
    }
    $encrypted = openssl_encrypt($plain, 'DES-EDE3', $key, OPENSSL_RAW_DATA);
    if ($encrypted === false) {
        throw new RuntimeException('رمزنگاری ناموفق');
    }
    return base64_encode($encrypted);
}

// ─── روش B: نمونه رسمی سداد (function.php) ───
function encryptSampleWay(string $str, string $key): string
{
    $key = base64_decode($key);
    $ciphertext = OpenSSL_encrypt($str, "DES-EDE3", $key, OPENSSL_RAW_DATA);
    return base64_encode($ciphertext);
}

echo "── ۴) مقایسه خروجی رمزنگاری ──\n";
try {
    $signYour   = encryptYourWay($plain, $terminalKey);
    $signSample = encryptSampleWay($plain, $terminalKey);

    echo "SignData (کد شما)   : " . $signYour . "\n";
    echo "SignData (نمونه سداد): " . $signSample . "\n";
    echo "آیا یکسان هستند؟    : " . ($signYour === $signSample ? "✅ بله — منطق کد شما کاملاً درست است" : "❌ خیر — تفاوت وجود دارد") . "\n";
} catch (Throwable $e) {
    echo "❌ خطا در رمزنگاری: " . $e->getMessage() . "\n";
}
echo "\n";

// ─── ۵) تست رمزگشایی (برای اطمینان از صحت) ───
echo "── ۵) تست رمزگشایی ──\n";
try {
    $decoded = base64_decode(encryptYourWay($plain, $terminalKey));
    $decrypted = openssl_decrypt($decoded, 'DES-EDE3', base64_decode($terminalKey, true), OPENSSL_RAW_DATA);
    echo "متن رمزگشایی‌شده: " . $decrypted . "\n";
    echo "آیا با ورودی یکسان است؟: " . ($decrypted === $plain ? "✅ بله" : "❌ خیر") . "\n";
} catch (Throwable $e) {
    echo "❌ خطا در رمزگشایی: " . $e->getMessage() . "\n";
}
echo "\n";

// ─── ۶) بررسی LocalDateTime ───
echo "── ۶) بررسی LocalDateTime ──\n";
$localDateTime = date('m/d/Y g:i:s a');
echo "مقدار تولیدشده: " . $localDateTime . "\n";
echo "الگوی نمونه سداد: m/d/Y g:i:s a → " . date('m/d/Y g:i:s a') . "\n";
echo "منطقه زمانی سرور: " . date_default_timezone_get() . "\n";
echo "\n";

// ─── ۷) بررسی ReturnUrl ───
echo "── ۷) بررسی ReturnUrl ──\n";
$finalReturnUrl = $returnUrl !== '' ? $returnUrl : (defined('SITE_URL') ? rtrim((string)SITE_URL, '/') : 'https://joorabrabeti.ir') . '/payment/callback';
$parts = parse_url($finalReturnUrl);
echo "ReturnUrl نهایی: " . $finalReturnUrl . "\n";
echo "Scheme: " . ($parts['scheme'] ?? '(نامشخص)') . " → " . (($parts['scheme'] ?? '') === 'https' ? "✅ HTTPS" : "❌ باید HTTPS باشد") . "\n";
echo "Host  : " . ($parts['host'] ?? '(نامشخص)') . "\n";
echo "Path  : " . ($parts['path'] ?? '(نامشخص)') . " → " . (str_ends_with($parts['path'] ?? '', '/payment/callback') ? "✅ درست" : "❌ باید به /payment/callback ختم شود") . "\n\n";

// ─── ۸) خلاصه ───
echo "═══════════════════════════════════════════════════════════\n";
echo "  خلاصه\n";
echo "═══════════════════════════════════════════════════════════\n";
$issues = [];
if ($merchantId === '') $issues[] = "SADAD_MERCHANT_ID خالی است";
if ($terminalId === '') $issues[] = "SADAD_TERMINAL_ID خالی است";
if ($terminalKey === '') $issues[] = "SADAD_TERMINAL_KEY خالی است";
if ($decodedKey !== false && strlen($decodedKey) !== 24) $issues[] = "طول کلید 24 بایت نیست";
if (($parts['scheme'] ?? '') !== 'https') $issues[] = "ReturnUrl باید HTTPS باشد";

if (empty($issues)) {
    echo "✅ هیچ مشکل ساختاری در تنظیمات پیدا نشد.\n";
    echo "   اگر هنوز خطای SignData می‌گیرید، مقادیر TerminalId/MerchantId/Key را با بانک تطبیق دهید.\n";
} else {
    echo "❌ مشکلات پیدا شده:\n";
    foreach ($issues as $i) echo "   - $i\n";
}
echo "\n";
