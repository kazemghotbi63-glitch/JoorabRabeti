<?php
declare(strict_types=1);

/**
 * Sadad IPG adapter based on Sadad PSP PHP sample (PHP-master)
 * Credentials must be supplied through server environment / private .env:
 * SADAD_MERCHANT_ID, SADAD_TERMINAL_ID, SADAD_TERMINAL_KEY
 */
final class SadadGatewayService
{
    private const REQUEST_URL = 'https://sadad.shaparak.ir/vpg/api/v0/Request/PaymentRequest';
    private const VERIFY_URL  = 'https://sadad.shaparak.ir/vpg/api/v0/Advice/Verify';
    private const PURCHASE_URL = 'https://sadad.shaparak.ir/VPG/Purchase?Token=';

    public static function configured(): bool
    {
        // The gateway stays disabled unless the owner explicitly enables it in the server environment.
        return env('SADAD_ENABLED', '0') === '1'
            && self::merchantId() !== ''
            && self::terminalId() !== ''
            && self::terminalKey() !== '';
    }

    private static function merchantId(): string { return trim((string)env('SADAD_MERCHANT_ID', '')); }
    private static function terminalId(): string { return trim((string)env('SADAD_TERMINAL_ID', '')); }
    private static function terminalKey(): string { return trim((string)env('SADAD_TERMINAL_KEY', '')); }

    private static function encrypt(string $plain): string
    {
        $key = base64_decode(self::terminalKey(), true);
        if ($key === false || strlen($key) !== 24) {
            throw new RuntimeException('کلید ترمینال سداد معتبر نیست؛ مقدار Base64 با کلید ۲۴ بایتی لازم است.');
        }
        $encrypted = openssl_encrypt($plain, 'DES-EDE3', $key, OPENSSL_RAW_DATA);
        if ($encrypted === false) {
            throw new RuntimeException('رمزنگاری درخواست سداد انجام نشد.');
        }
        return base64_encode($encrypted);
    }

    private static function callApi(string $url, array $payload): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('افزونه cURL روی هاست فعال نیست.');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'Accept: application/json'],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('ارتباط با درگاه سداد برقرار نشد: ' . $curlError);
        }
        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded) || $httpCode < 200 || $httpCode >= 300) {
            throw new RuntimeException('پاسخ نامعتبر از درگاه سداد (HTTP ' . $httpCode . ').');
        }
        return $decoded;
    }

    public static function requestPayment(int $bankOrderId, int $amountRials): array
    {
        if (!self::configured()) {
            throw new RuntimeException('اطلاعات پذیرندگی سداد در تنظیمات محرمانه سرور وارد نشده است.');
        }
        if ($bankOrderId <= 0 || $amountRials <= 0) {
            throw new InvalidArgumentException('شماره سفارش یا مبلغ ارسالی به سداد نامعتبر است.');
        }

        $terminalId = self::terminalId();
        /*
         * بانک باید بتواند به این نشانی HTTPS عمومی POST بزند.
         * برای XAMPP محلی، SADAD_RETURN_URL را موقتاً روی نشانی HTTPS تونل عمومی قرار دهید.
         */
        $returnUrl = trim((string)env('SADAD_RETURN_URL', ''));
        if ($returnUrl === '') {
            $returnUrl = function_exists('site_url')
                ? site_url('/payment/callback')
                : (defined('SITE_URL') ? rtrim((string)SITE_URL, '/') : 'https://joorabrabeti.ir') . '/payment/callback';
        }
        $returnUrlParts = parse_url($returnUrl);
        $returnPath = is_array($returnUrlParts)
            ? rtrim((string)($returnUrlParts['path'] ?? ''), '/')
            : '';
        if (
            !is_array($returnUrlParts)
            || strtolower((string)($returnUrlParts['scheme'] ?? '')) !== 'https'
            || trim((string)($returnUrlParts['host'] ?? '')) === ''
            || !str_ends_with($returnPath, '/payment/callback')
        ) {
            throw new RuntimeException('نشانی بازگشت سداد باید آدرس عمومی HTTPS و مسیر /payment/callback باشد.');
        }
        $payload = [
            'TerminalId' => $terminalId,
            'MerchantId' => self::merchantId(),
            'Amount' => $amountRials,
            'SignData' => self::encrypt($terminalId . ';' . $bankOrderId . ';' . $amountRials),
            'ReturnUrl' => $returnUrl,
            'LocalDateTime' => date('m/d/Y g:i:s a'),
            'OrderId' => $bankOrderId,
        ];
        $result = self::callApi(self::REQUEST_URL, $payload);
        if ((int)($result['ResCode'] ?? -999) !== 0 || empty($result['Token'])) {
            throw new RuntimeException((string)($result['Description'] ?? 'درخواست پرداخت توسط سداد پذیرفته نشد.'));
        }
        return [
            'token' => (string)$result['Token'],
            'description' => (string)($result['Description'] ?? ''),
            'purchase_url' => self::PURCHASE_URL . rawurlencode((string)$result['Token']),
            'raw' => $result,
        ];
    }

    public static function verify(string $token): array
    {
        if (!self::configured()) {
            throw new RuntimeException('اطلاعات پذیرندگی سداد در تنظیمات محرمانه سرور وارد نشده است.');
        }
        if ($token === '') {
            throw new InvalidArgumentException('توکن بازگشتی سداد خالی است.');
        }
        return self::callApi(self::VERIFY_URL, [
            'Token' => $token,
            'SignData' => self::encrypt($token),
        ]);
    }
}
