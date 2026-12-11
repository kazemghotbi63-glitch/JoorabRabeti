<?php

declare(strict_types=1);
$__bp = [__DIR__ . '/../../sock-b2b/config/bootstrap.php', __DIR__ . '/../../config/bootstrap.php'];
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_admin();
$db = db();
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$checks = [];
$add = static function (string $name, string $status, string $detail) use (&$checks): void {
    $checks[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
};
$php = PHP_VERSION;
$add('نسخه PHP', version_compare($php, '8.1.0', '>=') ? 'ok' : 'review', 'نسخه جاری: ' . $php . '؛ نسخه پشتیبانی‌شده و سازگار با افزونه‌ها را در هاست نهایی تثبیت کنید.');
$https = function_exists('request_is_https') ? request_is_https() : ((!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
$add('HTTPS درخواست جاری (مستقیم یا نرمال‌شده توسط وب‌سرور)', $https ? 'ok' : 'review', $https ? 'HTTPS از متغیر معتبر وب‌سرور تشخیص داده شد؛ هدر خام X-Forwarded-Proto پذیرفته نمی‌شود.' : 'HTTPS معتبر از وب‌سرور تشخیص داده نشد؛ برای production باید HTTPS اجباری باشد. در پشت reverse proxy، وب‌سرور باید فقط برای IPهای مورداعتماد HTTPS=on را تنظیم کند. در localhost این هشدار طبیعی است.');
$cookieParams = session_get_cookie_params();
$cookieSecure = (bool)($cookieParams['secure'] ?? false);
$cookieHttpOnly = (bool)($cookieParams['httponly'] ?? false);
$sameSite = (string)($cookieParams['samesite'] ?? '');
$add('ویژگی‌های کوکی نشست', ($cookieHttpOnly && $sameSite !== '' && (!$https || $cookieSecure)) ? 'ok' : 'review', 'HttpOnly=' . (int)$cookieHttpOnly . '، Secure=' . (int)$cookieSecure . '، SameSite=' . ($sameSite ?: 'تنظیم‌نشده') . '. روی HTTPS، Secure نیز الزامی است. تنظیم واقعی ممکن است در auth.php با session_set_cookie_params اعمال شده باشد؛ هدر Set-Cookie را در مرورگر نیز بررسی کنید.');
$add('نمایش خطاهای PHP', !(bool)ini_get('display_errors') ? 'ok' : 'review', 'display_errors=' . (int)ini_get('display_errors') . '. در production باید خاموش و ثبت خطا در log فعال باشد.');
$logErrors = (bool)ini_get('log_errors');
$add('ثبت خطاهای PHP', $logErrors ? 'ok' : 'review', 'log_errors=' . (int)$logErrors . '. خطاها باید در log سمت سرور ثبت شوند؛ مسیر log را از تنظیمات هاست بررسی کنید و فایل log را در public_html قرار ندهید.');
$add('PDO و Prepared Statements', extension_loaded('pdo_mysql') ? 'ok' : 'blocked', extension_loaded('pdo_mysql') ? 'درایور PDO MySQL فعال است.' : 'درایور pdo_mysql در این محیط فعال نیست.');
try {
    $emulated = (bool)$db->getAttribute(PDO::ATTR_EMULATE_PREPARES);
    $add('شبیه‌سازی Prepared Statements', !$emulated ? 'ok' : 'review', 'PDO::ATTR_EMULATE_PREPARES=' . (int)$emulated . '؛ برای MySQL بهتر است خاموش باشد و queryهای پارامتری آزمون شوند.');
} catch (Throwable $e) {
    $add('شبیه‌سازی Prepared Statements', 'review', 'وضعیت این گزینه از اتصال فعلی قابل خواندن نبود؛ تنظیم و آزمون دستی لازم است.');
}
$add('توابع امنیتی احراز هویت', function_exists('verify_csrf') && function_exists('require_admin') ? 'ok' : 'blocked', 'وجود توابع require_admin و verify_csrf در زمان اجرا بررسی شد؛ استفاده صحیح باید برای تک‌تک POST/Actionها بازبینی شود.');
$tables = [
    'users' => ['id', 'role', 'is_active', 'password_hash'],
    'audit_logs' => ['user_id', 'action', 'ip'],
    'login_attempts' => ['mobile', 'ip', 'success', 'created_at'],
    'rate_limits' => ['bucket', 'rl_key', 'created_at'],
    'orders' => ['id', 'order_number', 'status', 'user_id'],
    'invoices' => ['id', 'invoice_number', 'order_id', 'user_id', 'total', 'status'],
    'payment_submissions' => ['id', 'invoice_id', 'status'],
    'payment_verifications' => ['id', 'payment_submission_id', 'invoice_id', 'verified_amount', 'status'],
    'financial_transactions' => ['id', 'invoice_id', 'type', 'amount', 'status'],
    'accounting_accounts' => ['id', 'account_code', 'is_active'],
    'accounting_journals' => ['id', 'journal_number', 'status', 'total_debit', 'total_credit'],
    'accounting_journal_lines' => ['id', 'journal_id', 'account_id', 'debit', 'credit'],
];
foreach ($tables as $table => $cols) {
    try {
        $s = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");
        $s->execute([$table]);
        $exists = (int)$s->fetchColumn() === 1;
        if (!$exists) {
            $add('جدول ' . $table, 'blocked', 'جدول در دیتابیس انتخاب‌شده پیدا نشد.');
            continue;
        }
        $q = $db->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name IN (" . implode(',', array_fill(0, count($cols), '?')) . ")");
        $q->execute(array_merge([$table], $cols));
        $found = (int)$q->fetchColumn();
        $add('ساختار ' . $table, $found === count($cols) ? 'ok' : 'review', "ستون‌های کلیدی موجود: {$found} از " . count($cols) . '.');
    } catch (Throwable $e) {
        $add('ساختار ' . $table, 'blocked', 'بررسی ساختار دیتابیس ممکن نشد؛ دسترسی و نام دیتابیس بررسی شود.');
    }
}
try {
    $n = (int)$db->query("SELECT COUNT(*) FROM accounting_journals WHERE status='posted' AND total_debit<>total_credit")->fetchColumn();
    $add('اسناد حسابداری نامتوازن', $n === 0 ? 'ok' : 'review', $n === 0 ? 'سند نامتوازن posted پیدا نشد.' : number_format($n) . ' سند نامتوازن پیدا شد.');
} catch (Throwable $e) {
    $add('اسناد حسابداری نامتوازن', 'blocked', 'جدول دفتر کل نصب نشده یا قابل خواندن نیست.');
}
try {
    $adminRows = $db->query("SELECT id,full_name,is_active,last_login_at FROM users WHERE role='admin' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $activeAdmins = array_values(array_filter($adminRows, static fn($a) => (int)$a['is_active'] === 1));
    $adminDetails = array_map(static function ($a): string {
        return '#' . (int)$a['id'] . ' ' . (string)$a['full_name'] . ' — ' . ((int)$a['is_active'] === 1 ? 'فعال' : 'غیرفعال') . ' — آخرین ورود: ' . ((string)($a['last_login_at'] ?? '') !== '' ? (string)$a['last_login_at'] : 'ثبت نشده');
    }, $adminRows);
    $adminNote = count($activeAdmins) . ' حساب مدیر فعال از ' . count($adminRows) . ' حساب؛ ' . implode('؛ ', $adminDetails) . '. هیچ حسابی توسط این گزارش تغییر نمی‌کند. نقش فعلی users.role فقط admin/customer است؛ تفکیک سطح دسترسی مدیران با این فیلد انجام نمی‌شود و باید دستی بررسی شود.';
    $add('حساب‌های مدیر فعال', count($activeAdmins) > 0 ? 'review' : 'blocked', $adminNote);
} catch (Throwable $e) {
    $add('حساب‌های مدیر فعال', 'blocked', 'فهرست حساب‌های مدیر قابل خواندن نبود؛ ساختار users و دسترسی دیتابیس بررسی شود.');
}
$ok = count(array_filter($checks, fn($c) => $c['status'] === 'ok'));
$review = count(array_filter($checks, fn($c) => $c['status'] === 'review'));
$blocked = count(array_filter($checks, fn($c) => $c['status'] === 'blocked'));
$pageTitle = 'ممیزی امنیتی نهایی رابطی';
$activeMenu = '';
$pageStyles = <<<'CSS'
<style>
.sec071{max-width:1100px;margin:auto;color:#182230}.sec071 h1{font-size:1.4rem;margin:0 0 8px}.sec071 .note{padding:13px;border:1px solid #b2ddff;background:#eff8ff;border-radius:12px;line-height:1.9;margin:14px 0}.sec071 .cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin:16px 0}.sec071 .metric,.sec071 .item{border:1px solid #e4e7ec;border-radius:12px;padding:12px;background:white}.sec071 .metric small{display:block;color:#667085}.sec071 .metric b{font-size:1.5rem}.sec071 .item{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:8px 0}.sec071 .detail{font-size:.82rem;color:#667085;line-height:1.8}.sec071 .tag{font-size:.75rem;border-radius:20px;padding:5px 9px;background:#f2f4f7;white-space:nowrap}.sec071 .ok{color:#067647}.sec071 .review{color:#b54708}.sec071 .blocked{color:#b42318}
</style>
CSS;
ob_start();
?>
<main class="sec071">
    <h1>ممیزی امنیتی نهایی رابطی — فاز ۰۷۱</h1>
    <p class="detail">این صفحه چند کنترل اجرایی و ساختاری را به‌صورت فقط‌خواندنی بررسی می‌کند؛ جایگزین آزمون نفوذ، بازبینی دستی کد و آزمون عملی محیط انتشار نیست.</p>
    <div class="note"><b>مهم:</b> وضعیت «سالم» فقط همان کنترل مشخص را پوشش می‌دهد. این صفحه هیچ تغییر امنیتی، تغییر دسترسی، اصلاح رمز، migration یا عملیات مالی انجام نمی‌دهد. نتیجه نهایی انتشار باید پس از بررسی موارد «نیازمند بازبینی» و «مسدود» تعیین شود.</div>
    <div class="cards">
        <div class="metric"><small>کنترل‌های سالم</small><b class="ok"><?= $ok ?></b></div>
        <div class="metric"><small>نیازمند بازبینی</small><b class="review"><?= $review ?></b></div>
        <div class="metric"><small>مسدود / پیش‌نیاز</small><b class="blocked"><?= $blocked ?></b></div>
    </div>
    <?php foreach ($checks as $c): ?>
        <div class="item">
            <div><b><?= $h($c['name']) ?></b>
                <div class="detail"><?= $h($c['detail']) ?></div>
            </div><span class="tag <?= $h($c['status']) ?>"><?= $c['status'] === 'ok' ? 'سالم' : ($c['status'] === 'review' ? 'بازبینی' : 'مسدود') ?></span>
        </div>
    <?php endforeach; ?>
    <div class="note"><b>شرط اعلام آمادگی انتشار:</b> هیچ کنترل مسدود باقی نماند؛ همه موارد بازبینی با مدرک تعیین تکلیف شوند؛ HTTPS، پشتیبان‌گیری و بازیابی، مجوزها، CSRF همه عملیات تغییردهنده، آزمون پرداخت/استرداد و تست امنیتی مستقل در محیط staging تأیید شوند.</div>
</main>
<?php $content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
