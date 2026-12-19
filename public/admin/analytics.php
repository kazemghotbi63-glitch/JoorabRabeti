<?php

declare(strict_types=1);

/* Auto-detect bootstrap (local + host). */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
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
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn($value): string => number_format((int)$value) . ' تومان';

$days = filter_var($_GET['days'] ?? 30, FILTER_VALIDATE_INT);
if (!in_array($days, [7, 30, 90], true)) {
    $days = 30;
}

$timezone = new DateTimeZone(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Tehran');
$today = new DateTimeImmutable('today', $timezone);
$from = $today->modify('-' . ($days - 1) . ' days');
$fromDate = $from->format('Y-m-d');
$toDate = $today->format('Y-m-d');
$fromDateTime = $fromDate . ' 00:00:00';
$untilDateTime = $today->modify('+1 day')->format('Y-m-d') . ' 00:00:00';

$analyticsReady = false;
$analyticsError = false;
$visitsByDay = [];
$topPages = [];
$ordersByDay = [];
$paidByDay = [];
$receiptsByDay = [];
$refundsByDay = [];
$topProducts = [];

try {
    $tableCheck = $db->query("SHOW TABLES LIKE 'site_analytics_daily'");
    $analyticsReady = $tableCheck->fetchColumn() !== false;

    if ($analyticsReady) {
        $stmt = $db->prepare("
            SELECT visit_date, page_views, unique_visitors,
                   product_views, category_views, cart_views
            FROM site_analytics_daily
            WHERE visit_date BETWEEN ? AND ?
            ORDER BY visit_date ASC
        ");
        $stmt->execute([$fromDate, $toDate]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $visitsByDay[(string)$row['visit_date']] = $row;
        }

        $stmt = $db->prepare("
            SELECT page_path, SUM(page_views) AS views
            FROM site_analytics_pages_daily
            WHERE visit_date BETWEEN ? AND ?
            GROUP BY page_path
            ORDER BY views DESC, page_path ASC
            LIMIT 12
        ");
        $stmt->execute([$fromDate, $toDate]);
        $topPages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $analyticsError = true;
    $analyticsReady = false;
    error_log('Rabeti analytics report (page views): ' . $e->getMessage());
}

try {
    $stmt = $db->prepare("
        SELECT DATE(created_at) AS report_date,
               COUNT(*) AS orders_count,
               SUM(CASE WHEN status IN ('cancelled','expired') THEN 1 ELSE 0 END) AS cancelled_orders,
               SUM(CASE WHEN status NOT IN ('cancelled','expired') THEN total ELSE 0 END) AS order_value
        FROM orders
        WHERE created_at >= ? AND created_at < ?
        GROUP BY DATE(created_at)
    ");
    $stmt->execute([$fromDateTime, $untilDateTime]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $ordersByDay[(string)$row['report_date']] = $row;
    }
} catch (Throwable $e) {
    error_log('Rabeti analytics report (orders): ' . $e->getMessage());
}

try {
    // A purchase is counted on the date its invoice first reaches fully verified payment.
    $stmt = $db->prepare("
        SELECT DATE(paid.paid_at) AS report_date,
               COUNT(*) AS paid_orders,
               SUM(paid.invoice_total) AS paid_order_value
        FROM (
            SELECT i.id,
                   i.total AS invoice_total,
                   MAX(pv.verified_at) AS paid_at
            FROM invoices i
            INNER JOIN payment_verifications pv ON pv.invoice_id = i.id
            WHERE pv.status IN ('verified','adjusted')
            GROUP BY i.id, i.total
            HAVING SUM(pv.verified_amount) >= i.total
        ) paid
        WHERE paid.paid_at >= ? AND paid.paid_at < ?
        GROUP BY DATE(paid.paid_at)
    ");
    $stmt->execute([$fromDateTime, $untilDateTime]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $paidByDay[(string)$row['report_date']] = $row;
    }

    $stmt = $db->prepare("
        SELECT DATE(verified_at) AS report_date,
               SUM(verified_amount) AS receipt_amount
        FROM payment_verifications
        WHERE status IN ('verified','adjusted')
          AND verified_at >= ? AND verified_at < ?
        GROUP BY DATE(verified_at)
    ");
    $stmt->execute([$fromDateTime, $untilDateTime]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $receiptsByDay[(string)$row['report_date']] = $row;
    }
} catch (Throwable $e) {
    error_log('Rabeti analytics report (payments): ' . $e->getMessage());
}

try {
    $stmt = $db->prepare("
        SELECT DATE(COALESCE(completed_at, created_at)) AS report_date,
               SUM(amount) AS refund_amount,
               COUNT(*) AS refund_count
        FROM financial_transactions
        WHERE type = 'refund'
          AND status = 'completed'
          AND COALESCE(completed_at, created_at) >= ?
          AND COALESCE(completed_at, created_at) < ?
        GROUP BY DATE(COALESCE(completed_at, created_at))
    ");
    $stmt->execute([$fromDateTime, $untilDateTime]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $refundsByDay[(string)$row['report_date']] = $row;
    }
} catch (Throwable $e) {
    error_log('Rabeti analytics report (refunds): ' . $e->getMessage());
}

try {
    $stmt = $db->prepare("
        SELECT oi.product_code, oi.product_name,
               SUM(oi.qty) AS sold_qty,
               SUM(oi.line_total) AS sold_amount
        FROM order_items oi
        INNER JOIN orders o ON o.id = oi.order_id
        WHERE o.created_at >= ? AND o.created_at < ?
          AND o.status NOT IN ('cancelled','expired')
        GROUP BY oi.product_code, oi.product_name
        ORDER BY sold_qty DESC, sold_amount DESC
        LIMIT 8
    ");
    $stmt->execute([$fromDateTime, $untilDateTime]);
    $topProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Rabeti analytics report (products): ' . $e->getMessage());
}

$dailyRows = [];
$period = new DatePeriod($from, new DateInterval('P1D'), $today->modify('+1 day'));
foreach ($period as $date) {
    $key = $date->format('Y-m-d');
    $visit = $visitsByDay[$key] ?? [];
    $order = $ordersByDay[$key] ?? [];
    $paid = $paidByDay[$key] ?? [];
    $receipt = $receiptsByDay[$key] ?? [];
    $refund = $refundsByDay[$key] ?? [];

    $dailyRows[] = [
        'date' => $key,
        'page_views' => (int)($visit['page_views'] ?? 0),
        'unique_visitors' => (int)($visit['unique_visitors'] ?? 0),
        'product_views' => (int)($visit['product_views'] ?? 0),
        'category_views' => (int)($visit['category_views'] ?? 0),
        'cart_views' => (int)($visit['cart_views'] ?? 0),
        'orders_count' => (int)($order['orders_count'] ?? 0),
        'cancelled_orders' => (int)($order['cancelled_orders'] ?? 0),
        'order_value' => (int)($order['order_value'] ?? 0),
        'paid_orders' => (int)($paid['paid_orders'] ?? 0),
        'paid_order_value' => (int)($paid['paid_order_value'] ?? 0),
        'receipt_amount' => (int)($receipt['receipt_amount'] ?? 0),
        'refund_amount' => (int)($refund['refund_amount'] ?? 0),
        'refund_count' => (int)($refund['refund_count'] ?? 0),
    ];
}

$sum = static function (array $rows, string $key): int {
    return array_sum(array_map(static fn(array $row): int => (int)($row[$key] ?? 0), $rows));
};

$totalViews = $sum($dailyRows, 'page_views');
$totalDailyVisitors = $sum($dailyRows, 'unique_visitors');
$totalProductViews = $sum($dailyRows, 'product_views');
$totalCartViews = $sum($dailyRows, 'cart_views');
$totalOrders = $sum($dailyRows, 'orders_count');
$totalCancelled = $sum($dailyRows, 'cancelled_orders');
$totalPaidOrders = $sum($dailyRows, 'paid_orders');
$totalPaidValue = $sum($dailyRows, 'paid_order_value');
$totalReceipts = $sum($dailyRows, 'receipt_amount');
$totalRefunds = $sum($dailyRows, 'refund_amount');
$totalOrderValue = $sum($dailyRows, 'order_value');
$purchaseRatio = $totalDailyVisitors > 0
    ? round(($totalPaidOrders / $totalDailyVisitors) * 100, 2)
    : 0;
$averagePaidOrder = $totalPaidOrders > 0
    ? (int)round($totalPaidValue / $totalPaidOrders)
    : 0;

$maxViews = max(1, ...array_map(static fn(array $row): int => $row['page_views'], array_slice($dailyRows, -14)));
$chartRows = array_slice($dailyRows, -14);

$formatDate = static function (string $date): string {
    return function_exists('to_jalali') ? to_jalali($date . ' 00:00:00') : $date;
};

$pageTitle = 'آمار و عملکرد سایت';
$activeMenu = 'analytics';

ob_start();
?>
<style>
.sa-wrap{max-width:1440px;margin:0 auto;color:#182230}
.sa-head{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:16px}
.sa-head h1{font-size:1.35rem;margin:0 0 6px}
.sa-head p{margin:0;color:#667085;font-size:.84rem;line-height:1.8}
.sa-filter{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.sa-filter select,.sa-filter button{min-height:40px;border:1px solid #d0d5dd;border-radius:9px;padding:7px 12px;font:inherit;background:#fff}
.sa-filter button{background:#344054;color:#fff;border-color:#344054;font-weight:700;cursor:pointer}
.sa-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:16px 0}
.sa-kpi{background:#fff;border:1px solid #eaecf0;border-radius:14px;padding:15px;box-shadow:0 2px 8px rgba(16,24,40,.035);min-width:0}
.sa-kpi small{display:block;color:#667085;font-size:.75rem;line-height:1.7}
.sa-kpi strong{display:block;color:#101828;font-size:1.35rem;margin:7px 0 3px;overflow-wrap:anywhere}
.sa-kpi span{color:#98a2b3;font-size:.68rem}
.sa-grid{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(280px,.85fr);gap:14px;margin:14px 0}
.sa-panel{background:#fff;border:1px solid #eaecf0;border-radius:14px;padding:16px;min-width:0}
.sa-panel h2{font-size:.98rem;margin:0 0 12px}
.sa-note{border:1px solid #fecdca;background:#fff6f5;color:#912018;padding:12px 14px;border-radius:11px;line-height:1.8;font-size:.82rem;margin:12px 0}
.sa-info{border:1px solid #b2ddff;background:#eff8ff;color:#1849a9;padding:12px 14px;border-radius:11px;line-height:1.8;font-size:.78rem;margin:12px 0}
.sa-chart{display:grid;gap:8px}
.sa-chart-row{display:grid;grid-template-columns:78px minmax(50px,1fr) 54px;gap:9px;align-items:center;font-size:.7rem}
.sa-chart-date{color:#667085;white-space:nowrap}
.sa-bar-track{height:11px;background:#f2f4f7;border-radius:99px;overflow:hidden}
.sa-bar{height:100%;background:linear-gradient(90deg,#d9bd7a,#8b6a3f);border-radius:99px;min-width:0}
.sa-chart-value{text-align:left;color:#475467;font-variant-numeric:tabular-nums}
.sa-table-wrap{overflow-x:auto}
.sa-table{width:100%;border-collapse:collapse;min-width:780px;font-size:.76rem}
.sa-table th,.sa-table td{padding:10px 9px;border-bottom:1px solid #f0f1f3;text-align:right;white-space:nowrap}
.sa-table th{color:#667085;background:#f9fafb;font-weight:800}
.sa-table td{color:#344054}
.sa-table tr:last-child td{border-bottom:0}
.sa-path{direction:ltr;text-align:left!important;font-family:ui-monospace,monospace;font-size:.72rem}
.sa-empty{padding:20px;text-align:center;color:#98a2b3;border:1px dashed #d0d5dd;border-radius:10px;font-size:.8rem}
.sa-sub{color:#98a2b3;font-size:.7rem;margin-top:8px;line-height:1.8}
@media(max-width:900px){.sa-grid{grid-template-columns:1fr}}
@media(max-width:560px){.sa-head h1{font-size:1.12rem}.sa-kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.sa-kpi{padding:11px}.sa-kpi strong{font-size:1.1rem}.sa-panel{padding:12px}.sa-chart-row{grid-template-columns:65px minmax(40px,1fr) 44px;gap:6px}}
</style>

<main class="sa-wrap">
    <div class="sa-head">
        <div>
            <h1>آمار و عملکرد سایت رابطی</h1>
            <p>گزارش بازدید، سفارش، پرداخت موفق، بازپرداخت و کالاهای پرفروش در بازه انتخابی</p>
        </div>
        <form class="sa-filter" method="get">
            <label for="saDays">بازه گزارش</label>
            <select id="saDays" name="days">
                <option value="7" <?= $days === 7 ? 'selected' : '' ?>>۷ روز اخیر</option>
                <option value="30" <?= $days === 30 ? 'selected' : '' ?>>۳۰ روز اخیر</option>
                <option value="90" <?= $days === 90 ? 'selected' : '' ?>>۹۰ روز اخیر</option>
            </select>
            <button type="submit">اعمال</button>
        </form>
    </div>

    <?php if (!$analyticsReady): ?>
        <div class="sa-note">
            <?= $analyticsError
                ? 'خواندن آمار بازدید با خطا روبه‌رو شد. گزارش خطا در log سرور ثبت شده است.'
                : 'ثبت بازدید هنوز فعال نشده است. ابتدا فایل database/075_site_analytics.sql را روی دیتابیس اجرا کنید؛ سپس بازدیدهای جدید به‌صورت خودکار ثبت می‌شوند.' ?>
        </div>
    <?php endif; ?>

    <div class="sa-info">
        بازدیدکننده یکتا بر اساس نشست روزانه محاسبه می‌شود؛ یک نشست در هر روز فقط یک بار شمرده می‌شود.
        برای حفظ حریم خصوصی، IP، شماره موبایل، شناسه کاربر و آدرس کامل دارای پارامترهای جستجو ذخیره نمی‌شوند.
        بازدیدهای مدیران و ربات‌های شناخته‌شده نیز در آمار عمومی محاسبه نمی‌شوند.
    </div>

    <section class="sa-kpis">
        <div class="sa-kpi"><small>مجموع بازدید صفحات</small><strong><?= number_format($totalViews) ?></strong><span>در بازه انتخابی</span></div>
        <div class="sa-kpi"><small>مجموع نشست‌های یکتای روزانه</small><strong><?= number_format($totalDailyVisitors) ?></strong><span>ممکن است یک نفر در روزهای مختلف دوباره شمرده شود</span></div>
        <div class="sa-kpi"><small>بازدید صفحات محصول</small><strong><?= number_format($totalProductViews) ?></strong><span>صفحات جزئیات محصول</span></div>
        <div class="sa-kpi"><small>بازدید سبد خرید</small><strong><?= number_format($totalCartViews) ?></strong><span>ورود به سبد یا تسویه</span></div>
        <div class="sa-kpi"><small>کل سفارش‌های ثبت‌شده</small><strong><?= number_format($totalOrders) ?></strong><span>لغوشده: <?= number_format($totalCancelled) ?></span></div>
        <div class="sa-kpi"><small>خریدهای پرداخت‌شده کامل</small><strong><?= number_format($totalPaidOrders) ?></strong><span>بر اساس تکمیل پرداخت فاکتور</span></div>
        <div class="sa-kpi"><small>ارزش فاکتورهای پرداخت‌شده</small><strong><?= number_format($totalPaidValue) ?></strong><span>تومان · مبلغ ناخالص خریدهای موفق</span></div>
        <div class="sa-kpi"><small>دریافت تأییدشده</small><strong><?= number_format($totalReceipts) ?></strong><span>تومان · بر اساس تأیید مالی</span></div>
        <div class="sa-kpi"><small>بازپرداخت قطعی</small><strong><?= number_format($totalRefunds) ?></strong><span>تومان · تراکنش‌های تکمیل‌شده</span></div>
        <div class="sa-kpi"><small>میانگین مبلغ خرید موفق</small><strong><?= number_format($averagePaidOrder) ?></strong><span>تومان</span></div>
        <div class="sa-kpi"><small>نسبت خرید موفق به نشست‌های یکتا</small><strong><?= number_format($purchaseRatio, 2) ?>٪</strong><span>شاخص روزانه تجمیعی، نه انتساب خرید به نشست</span></div>
        <div class="sa-kpi"><small>ارزش سفارش‌های غیرلغوشده</small><strong><?= number_format($totalOrderValue) ?></strong><span>تومان · شامل سفارش‌های هنوز پرداخت‌نشده</span></div>
    </section>

    <div class="sa-grid">
        <section class="sa-panel">
            <h2>روند بازدید روزانه · ۱۴ روز آخر بازه</h2>
            <?php if (!$analyticsReady || $totalViews === 0): ?>
                <div class="sa-empty">پس از فعال‌شدن آمارگیر، نمودار روزانه در این قسمت نمایش داده می‌شود.</div>
            <?php else: ?>
                <div class="sa-chart">
                    <?php foreach ($chartRows as $row):
                        $width = min(100, round(($row['page_views'] / $maxViews) * 100, 1));
                    ?>
                        <div class="sa-chart-row">
                            <span class="sa-chart-date"><?= $h($formatDate($row['date'])) ?></span>
                            <div class="sa-bar-track"><div class="sa-bar" style="width:<?= $width ?>%"></div></div>
                            <b class="sa-chart-value"><?= number_format($row['page_views']) ?></b>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="sa-panel">
            <h2>صفحات پربازدید</h2>
            <?php if (!$analyticsReady || !$topPages): ?>
                <div class="sa-empty">هنوز داده‌ای برای رتبه‌بندی صفحات وجود ندارد.</div>
            <?php else: ?>
                <div class="sa-table-wrap">
                    <table class="sa-table" style="min-width:320px">
                        <thead><tr><th>مسیر صفحه</th><th>بازدید</th></tr></thead>
                        <tbody>
                        <?php foreach ($topPages as $page): ?>
                            <tr><td class="sa-path"><?= $h($page['page_path']) ?></td><td><?= number_format((int)$page['views']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <section class="sa-panel" style="margin:14px 0">
        <h2>گزارش روزانه بازدید، سفارش و مالی</h2>
        <div class="sa-table-wrap">
            <table class="sa-table">
                <thead>
                    <tr>
                        <th>روز</th><th>بازدید صفحه</th><th>نشست یکتا</th><th>بازدید محصول</th>
                        <th>سبد خرید</th><th>سفارش ثبت‌شده</th><th>لغوشده</th>
                        <th>خرید موفق</th><th>ارزش خرید موفق</th><th>دریافت تأییدشده</th><th>بازپرداخت</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach (array_reverse($dailyRows) as $row): ?>
                    <tr>
                        <td><?= $h($formatDate($row['date'])) ?></td>
                        <td><?= number_format($row['page_views']) ?></td>
                        <td><?= number_format($row['unique_visitors']) ?></td>
                        <td><?= number_format($row['product_views']) ?></td>
                        <td><?= number_format($row['cart_views']) ?></td>
                        <td><?= number_format($row['orders_count']) ?></td>
                        <td><?= number_format($row['cancelled_orders']) ?></td>
                        <td><?= number_format($row['paid_orders']) ?></td>
                        <td><?= number_format($row['paid_order_value']) ?></td>
                        <td><?= number_format($row['receipt_amount']) ?></td>
                        <td><?= number_format($row['refund_amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="sa-sub">ارزش خرید موفق بر اساس فاکتورهایی محاسبه می‌شود که پرداخت تأییدشده آن‌ها به مبلغ کامل فاکتور رسیده باشد. دریافت تأییدشده و بازپرداخت قطعی جداگانه گزارش می‌شوند.</div>
    </section>

    <section class="sa-panel" style="margin:14px 0">
        <h2>کالاهای پرفروش در بازه انتخابی</h2>
        <?php if (!$topProducts): ?>
            <div class="sa-empty">در این بازه کالایی برای گزارش فروش پیدا نشد.</div>
        <?php else: ?>
            <div class="sa-table-wrap">
                <table class="sa-table" style="min-width:520px">
                    <thead><tr><th>کد کالا</th><th>نام کالا</th><th>تعداد فروش</th><th>مبلغ اقلام</th></tr></thead>
                    <tbody>
                    <?php foreach ($topProducts as $product): ?>
                        <tr>
                            <td><bdi dir="ltr"><?= $h($product['product_code']) ?></bdi></td>
                            <td><?= $h($product['product_name']) ?></td>
                            <td><?= number_format((int)$product['sold_qty']) ?></td>
                            <td><?= number_format((int)$product['sold_amount']) ?> تومان</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
