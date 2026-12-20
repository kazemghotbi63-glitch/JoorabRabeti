<?php
/* [FILE] public/admin/report-ledger.php — گزارش دفتر مالی (نسخهٔ رویدادمحور)
 *
 * رفع یافتهٔ ۷ گزارش بازبینی:
 * قبلاً فاکتورها با issued_at فیلتر می‌شدند و «همهٔ» پرداخت/عودت‌هایشان
 * بدون فیلتر تاریخ اضافه می‌شد؛ نتیجه: پرداختِ ماه‌ها بعد در ماه صدور
 * دیده می‌شد و پرداختِ داخل بازه برای فاکتور قدیمی اصلاً نمی‌آمد و
 * ماندهٔ ابتدای دوره هم محاسبه نمی‌شد.
 *
 * اکنون دفتر بر اساس «رویداد» ساخته می‌شود و هر رویداد در تاریخ
 * خودش (transaction_at) فیلتر می‌شود؛ ماندهٔ ابتدای دوره نیز جداگانه
 * محاسبه و به‌عنوان سطر افتتاحیه نمایش داده می‌شود.
 */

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
require_once __DIR__ . '/financial-helpers.php';
require_admin();

$db = db();

fin_applyPreset();
$finRange = fin_dateRange();
[$from, $to] = $finRange;

$h     = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => number_format((int)$v) . ' تومان';

/* ═══ ۱) رویدادهای داخل بازه — هر رویداد در تاریخ خودش ═══
 * انواع رویداد:
 *   invoice       → بدهکار مشتری به مبلغ کل فاکتور (تاریخ issued_at)
 *   invoice_void  → خنثی‌سازی فاکتور لغوشده (تاریخ cancelled_at)
 *   receipt       → دریافت وجه (verified_at از payment_verifications)
 *   refund        → عودت وجه (completed_at از financial_transactions)
 */
$rows = [];

/* ۱.۱ فاکتورهای صدورشده در بازه */
$stmt = $db->prepare("
    SELECT i.id, i.invoice_number, i.total, i.issued_at,
           o.order_number, o.status AS order_status, o.cancelled_at,
           u.full_name
    FROM invoices i
    INNER JOIN orders o ON o.id = i.order_id
    INNER JOIN users u ON u.id = i.user_id
    WHERE i.issued_at BETWEEN ? AND ?
    ORDER BY i.issued_at ASC, i.id ASC
");
$stmt->execute([$from, $to]);

foreach ($stmt->fetchAll() as $inv) {
    $isCancelled = ((string)$inv['order_status'] === 'cancelled');

    $rows[] = [
        'date'     => $inv['issued_at'],
        'amount'   => (int)$inv['total'],
        'debit'    => (int)$inv['total'],
        'credit'   => 0,
        'invoice'  => $inv['invoice_number'],
        'order'    => $inv['order_number'],
        'customer' => $inv['full_name'],
        'status'   => $inv['order_status'],
        'type'     => 'فاکتور فروش',
    ];

    if ($isCancelled && $inv['cancelled_at'] !== null && $inv['cancelled_at'] >= $from) {
        $rows[] = [
            'date'     => $inv['cancelled_at'],
            'amount'   => (int)$inv['total'],
            'debit'    => 0,
            'credit'   => (int)$inv['total'],
            'invoice'  => $inv['invoice_number'],
            'order'    => $inv['order_number'],
            'customer' => $inv['full_name'],
            'status'   => $inv['order_status'],
            'type'     => 'خنثی‌سازی فاکتور لغوشده',
        ];
    }
}

/* ۱.۲ دریافت‌های وجه داخل بازه — مستقل از تاریخ صدور فاکتور */
$stmt = $db->prepare("
    SELECT v.verified_amount, v.verified_at,
           i.invoice_number, i.issued_at,
           o.order_number, o.status AS order_status,
           u.full_name
    FROM payment_verifications v
    INNER JOIN payment_submissions ps ON ps.id = v.payment_submission_id
    INNER JOIN invoices i ON i.id = ps.invoice_id
    INNER JOIN orders o ON o.id = i.order_id
    INNER JOIN users u ON u.id = i.user_id
    WHERE v.verified_at BETWEEN ? AND ?
      AND v.status IN ('verified','adjusted')
    ORDER BY v.verified_at ASC
");
$stmt->execute([$from, $to]);

foreach ($stmt->fetchAll() as $v) {
    $rows[] = [
        'date'     => $v['verified_at'],
        'amount'   => (int)$v['verified_amount'],
        'debit'    => 0,
        'credit'   => (int)$v['verified_amount'],
        'invoice'  => $v['invoice_number'],
        'order'    => $v['order_number'],
        'customer' => $v['full_name'],
        'status'   => $v['order_status'],
        'type'     => 'دریافت وجه',
    ];
}

/* ۱.۳ عودت‌های تکمیل‌شده داخل بازه — نوع تراکنش معیار است */
$stmt = $db->prepare("
    SELECT ft.amount, ft.completed_at, ft.reference_no, ft.document_no,
           i.invoice_number,
           o.order_number, o.status AS order_status,
           u.full_name
    FROM financial_transactions ft
    INNER JOIN invoices i ON i.id = ft.invoice_id
    INNER JOIN orders o ON o.id = i.order_id
    INNER JOIN users u ON u.id = i.user_id
    WHERE ft.completed_at BETWEEN ? AND ?
      AND ft.type IN ('refund','refund_payable','creditor_settlement')
      AND ft.status = 'completed'
    ORDER BY ft.completed_at ASC
");
$stmt->execute([$from, $to]);

foreach ($stmt->fetchAll() as $r) {
    $refLabel = $r['reference_no'] ?: $r['document_no'];
    $rows[] = [
        'date'     => $r['completed_at'],
        'amount'   => (int)$r['amount'],
        'debit'    => (int)$r['amount'],
        'credit'   => 0,
        'invoice'  => $r['invoice_number'],
        'order'    => $r['order_number'],
        'customer' => $r['full_name'],
        'status'   => $r['order_status'],
        'type'     => 'عودت وجه' . ($refLabel ? ' #' . $refLabel : ''),
    ];
}

/* مرتب‌سازی نهایی بر اساس تاریخ */
usort($rows, fn($a, $b) => strtotime((string)$a['date']) <=> strtotime((string)$b['date']));

/* ═══ ۲) ماندهٔ ابتدای دوره — جمع همهٔ رویدادهای قبل از بازه ═══ */
$opening = 0; /* مثبت = بدهکار، منفی = بستانکار */

/* فاکتورهای صدورشده قبل از بازه (منهای لغوشده‌های خنثی‌شده) */
$stmt = $db->prepare("
    SELECT SUM(i.total) AS inv_total
    FROM invoices i
    INNER JOIN orders o ON o.id = i.order_id
    WHERE i.issued_at < ?
      AND o.status <> 'cancelled'
");
$stmt->execute([$from]);
$opening += (int)($stmt->fetchColumn() ?? 0);

/* خنثی‌سازی فاکتورهای لغوشده قبل از بازه */
$stmt = $db->prepare("
    SELECT SUM(i.total)
    FROM invoices i
    INNER JOIN orders o ON o.id = i.order_id
    WHERE o.status = 'cancelled'
      AND o.cancelled_at IS NOT NULL
      AND o.cancelled_at < ?
      AND i.issued_at < ?
");
$stmt->execute([$from, $from]);
$opening -= (int)($stmt->fetchColumn() ?? 0);

/* دریافت‌های قبل از بازه */
$stmt = $db->prepare("
    SELECT COALESCE(SUM(v.verified_amount), 0)
    FROM payment_verifications v
    INNER JOIN payment_submissions ps ON ps.id = v.payment_submission_id
    WHERE v.verified_at < ?
      AND v.status IN ('verified','adjusted')
");
$stmt->execute([$from]);
$opening -= (int)$stmt->fetchColumn();

/* عودت‌های تکمیل‌شده قبل از بازه */
$stmt = $db->prepare("
    SELECT COALESCE(SUM(ft.amount), 0)
    FROM financial_transactions ft
    WHERE ft.completed_at < ?
      AND ft.type IN ('refund','refund_payable','creditor_settlement')
      AND ft.status = 'completed'
");
$stmt->execute([$from]);
$opening += (int)$stmt->fetchColumn();

/* ═══ ۳) جمع‌ها و ترتیب نمایش ═══ */

$totalDebit  = 0;
$totalCredit = 0;
foreach ($rows as $r) {
    $totalDebit  += $r['debit'];
    $totalCredit += $r['credit'];
}
$closingBalance = $opening + $totalDebit - $totalCredit;

/* ═══ خروجی CSV ═══ */

if (($_GET['export'] ?? '') === 'csv') {
    require_once ROOT_PATH . '/app/services/CsvExporter.php';
    $csv = new CsvExporter('ledger-' . date('Y-m-d'));
    $csv->header(['تاریخ', 'شماره فاکتور', 'شماره سفارش', 'مشتری', 'وضعیت سفارش', 'نوع', 'بدهکار', 'بستانکار', 'جمع مانده']);

    /* ماندهٔ ابتدای دوره به‌عنوان سطر افتتاحیه */
    $bal = $opening;
    if ($opening !== 0) {
        $csv->row([$from, '—', '—', '—', '—', 'مانده ابتدای دوره', 0, 0, $bal]);
    }
    foreach ($rows as $r) {
        $bal += (int)$r['debit'] - (int)$r['credit'];
        $csv->row([
            $r['date'],
            $r['invoice'],
            $r['order'],
            $r['customer'],
            $r['status'],
            $r['type'],
            (int)$r['debit'],
            (int)$r['credit'],
            $bal,
        ]);
    }
    $csv->end();
}

$pageTitle  = 'دفتر مالی';
$activeMenu = 'reports';

ob_start();
?>

<nav class="breadcrumb">
    <a href="/">خانه</a> › <span>گزارش دفتر مالی</span>
</nav>

<section class="catalog-head">
    <h1 class="catalog-title">دفتر مالی (رویدادمحور)</h1>
    <p class="catalog-sub">
        بدهکار / بستانکار / مانده — هر رویداد در تاریخ واقعی خودش — از <?= $h(fin_jalali($from)) ?>
        تا <?= $h(fin_jalali($to)) ?>
    </p>
</section>

<?php fin_rangeForm('/admin/report-ledger'); ?>

<div class="admin-report__period-caption">
    <a href="?export=csv&from=<?= $h($from) ?>&to=<?= $h($to) ?>"
        class="btn btn-orange"
        class="admin-report-submit">
        ⬇ خروجی CSV
    </a>
</div>

<div class="stat-cards admin-report__stat-grid--four">
    <div class="stat-card stat-card-accent">
        <div class="stat-card-top">
            <span class="stat-card-label">مانده ابتدای دوره</span>
            <span class="stat-card-icon">Σ₀</span>
        </div>
        <div class="num">
            <?= $money(abs($opening)) ?>
            <?= $opening >= 0 ? '(بدهکار)' : '(بستانکار)' ?>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-card-label">جمع بدهکار دوره</span>
            <span class="stat-card-icon">↓</span>
        </div>
        <div class="num"><?= $money($totalDebit) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-card-label">جمع بستانکار دوره</span>
            <span class="stat-card-icon">↑</span>
        </div>
        <div class="num"><?= $money($totalCredit) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top">
            <span class="stat-card-label">مانده نهایی دوره</span>
            <span class="stat-card-icon">Σ</span>
        </div>
        <div class="num">
            <?= $money(abs($closingBalance)) ?>
            <?= $closingBalance >= 0 ? '(بدهکار)' : '(بستانکار)' ?>
        </div>
    </div>
</div>

<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th>#</th>
                <th>تاریخ</th>
                <th>شرح</th>
                <th>شماره فاکتور</th>
                <th>شماره سفارش</th>
                <th>نام خریدار</th>
                <th>وضعیت سفارش</th>
                <th>مبلغ</th>
                <th>بدهکار</th>
                <th>بستانکار</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($opening !== 0): ?>
                <tr class="admin-report__opening-balance">
                    <td>—</td>
                    <td><?= $h(fin_jalali($from)) ?></td>
                    <td>مانده ابتدای دوره</td>
                    <td>—</td>
                    <td>—</td>
                    <td>—</td>
                    <td>—</td>
                    <td><?= $money(abs($opening)) ?></td>
                    <td class="admin-report__debit"><?= $opening > 0 ? $money($opening) : '—' ?></td>
                    <td class="admin-report__credit"><?= $opening < 0 ? $money(abs($opening)) : '—' ?></td>
                </tr>
            <?php endif; ?>

            <?php
            $i = 1;
            foreach ($rows as $r):
                $statusLabel = match ($r['status']) {
                    'cancelled'       => 'لغو شده',
                    'processing'      => 'در حال پردازش',
                    'pending_review'  => 'در انتظار بررسی',
                    'shipped'         => 'ارسال شده',
                    'delivered'       => 'تحویل شده',
                    'completed'       => 'تکمیل شده',
                    default           => $r['status'],
                };
                $statusColor = match ($r['status']) {
                    'cancelled'  => 'var(--admin-danger)',
                    'completed'  => 'var(--admin-success)',
                    'delivered'  => 'var(--admin-success)',
                    default      => 'inherit',
                };
            ?>
                <tr>
                    <td><?= $i++ ?></td>
                    <td><?= $h(fin_jalali($r['date'])) ?></td>
                    <td><?= $h($r['type']) ?></td>
                    <td dir="ltr"><?= $h($r['invoice']) ?></td>
                    <td dir="ltr"><?= $h($r['order']) ?></td>
                    <td><?= $h($r['customer']) ?></td>
                    <td class="admin-ledger-status" style="--ledger-status-color: <?= $statusColor ?>">
                        <?= $h($statusLabel) ?>
                    </td>
                    <td><?= $money($r['amount']) ?></td>
                    <td class="admin-report__debit">
                        <?= $r['debit'] > 0 ? $money($r['debit']) : '—' ?>
                    </td>
                    <td class="admin-report__credit">
                        <?= $r['credit'] > 0 ? $money($r['credit']) : '—' ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <tr class="admin-report__total-row">
                <td class="admin-report__total-label" colspan="8">
                    جمع کل دوره
                    <?= $opening !== 0 ? '(+ مانده ابتدای دوره: ' . $money(abs($opening)) . ')' : '' ?>
                </td>
                <td class="admin-report__debit"><?= $money($totalDebit) ?></td>
                <td class="admin-report__credit"><?= $money($totalCredit) ?></td>
            </tr>
        </tbody>
    </table>
</div>

<?php
$content = ob_get_clean();
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-reports.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-reports.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
