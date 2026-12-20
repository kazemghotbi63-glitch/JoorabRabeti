<?php

declare(strict_types=1);

require_once __DIR__ . '/EmailTemplateStyle.php';

final class MailService
{
    /*
    |---------------------------------------------------------------------------
    | MODE = 'log'  → حالت تست: کد در storage/logs/mail.log ذخیره می‌شود
    | MODE = 'mail' → ارسال واقعی با تابع mail() (نیاز به کانفیگ سرور)
    |---------------------------------------------------------------------------
    */

    private const MODE       = 'log';
    private const FROM_EMAIL = 'no-reply@rabeti.ir';
    private const FROM_NAME  = 'رابطی';

    public static function sendResetCode(string $toEmail, string $code): bool
    {
        $subject = 'کد بازیابی رمز عبور — رابطی';
        $body    = self::renderResetBody($code);

        return match (self::MODE) {
            'mail'  => self::viaMail($toEmail, $subject, $body),
            default => self::logToFile($toEmail, $code),
        };
    }

    private static function renderResetBody(string $code): string
    {
        $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $styles = EmailTemplateStyle::get();

        return '<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>' . $styles . '</style>
</head>
<body class="rbt-email-reset">
    <div class="rbt-email-card">
        <h2 class="rbt-email-title">بازیابی رمز عبور</h2>
        <p class="rbt-email-copy">کد بازیابی رمز عبور شما در فروشگاه رابطی:</p>
        <div class="rbt-email-code-wrap">
            <span class="rbt-email-code">' . $safeCode . '</span>
        </div>
        <p class="rbt-email-footnote">
            این کد ۱۰ دقیقه اعتبار دارد. اگر شما درخواست نداده‌اید، این ایمیل را نادیده بگیرید.
        </p>
    </div>
</body>
</html>';
    }

    private static function viaMail(string $to, string $subject, string $html): bool
    {
        $headers = implode("\r\n", [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . self::FROM_NAME . ' <' . self::FROM_EMAIL . '>',
        ]);

        return mail($to, $subject, $html, $headers);
    }

    private static function logToFile(string $to, string $code): bool
    {
        $dir = ROOT_PATH . '/storage/logs';

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        file_put_contents(
            $dir . '/mail.log',
            date('Y-m-d H:i:s') . " | RESET | {$to} | {$code}\n",
            FILE_APPEND
        );

        return true;
    }
}
