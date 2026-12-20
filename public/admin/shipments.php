<?php

declare(strict_types=1);

/* ═══════════════════════════════════════════════════════════════════
 *  RABETI — گزارش ارسال و مرجوعی (Reporting)
 *  این فایل فقط برای مشاهده تاریخچه ارسال‌ها و مدیریت مرجوعی‌هاست.
 *  عملیات اصلی (ثبت ارسال) در admin/shipping.php انجام می‌شود.
 * ═══════════════════════════════════════════════════════════════════ */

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
require_once ROOT_PATH . '/app/services/ShippingReturnsService.php';

require_admin();

$db = db();
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

/* ─── پردازش POST (فقط برای مرجوعی‌ها) ═══
 * رفع یافتهٔ ۶: ثبت دریافت مرجوعی دیگر UPDATE خام نیست؛ از
 * ShippingReturnsService::markReturnReceived() تراکنشی استفاده
 * می‌شود که موجودی + stock_movements را یک‌بار ثبت می‌کند، دریافت
 * تکراری را رد می‌کند و سقف را نسبت به مقدار ارسالی کنترل می‌کند.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $do = $_POST['do'] ?? '';

    try {
        // دریافت کالای برگشتی
        if ($do === 'return_received') {
            $refundId = (int)($_POST['refund_id'] ?? 0);
            $qty = (int)($_POST['qty'] ?? 0);
            $sellable = ($_POST['sellable'] ?? '') === '1';

            if ($refundId < 1 || $qty < 1) throw new InvalidArgumentException('اطلاعات نامعتبر');

            $result = ShippingReturnsService::markReturnReceived($db, $refundId, $qty, $sellable, $adminId);

            $_SESSION['flash_success'] = $result['partial']
                ? 'کالای برگشتی ثبت شد (جزئی: ' . (int)$result['applied_qty'] . ' از ' . $qty . ' — سقفِ مقدار ارسالی).'
                : 'کالای برگشتی ثبت شد و موجودی/گردش کالا به‌روزرسانی شد.';
        }

        // رد درخواست بازگشت
        if ($do === 'reject_return') {
            $refundId = (int)($_POST['refund_id'] ?? 0);
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($refundId < 1 || mb_strlen($reason) < 3) throw new InvalidArgumentException('دلیل الزامی است');

            ShippingReturnsService::rejectReturn($db, $refundId, $reason, $adminId);

            $_SESSION['flash_success'] = 'درخواست بازگشت رد شد.';
        }
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    }
    header('Location: /admin/shipments');
    exit;
}

/* ─── فیلترها ─── */
$filterStatus = trim((string)($_GET['status'] ?? ''));
$filterFromInput = trim((string)($_GET['from'] ?? ''));
$filterToInput = trim((string)($_GET['to'] ?? ''));
$filterFrom = $filterFromInput !== '' ? (jalali_input_to_gregorian($filterFromInput) ?? '') : '';
$filterTo = $filterToInput !== '' ? (jalali_input_to_gregorian($filterToInput) ?? '') : '';

$conditions = ["o.status IN ('shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari', 'delivered', 'shipped')"];
$params = [];

if ($filterStatus !== '') {
    $conditions[] = "o.status = ?";
    $params[] = $filterStatus;
}
if ($filterFrom !== '') {
    $conditions[] = "o.created_at >= ?";
    $params[] = $filterFrom . ' 00:00:00';
}
if ($filterTo !== '') {
    $conditions[] = "o.created_at <= ?";
    $params[] = $filterTo . ' 23:59:59';
}

$where = 'WHERE ' . implode(' AND ', $conditions);

/* ─── لیست ارسال‌ها (گزارش) ─── */
$shipments = $db->prepare("
    SELECT o.id, o.order_number, o.status, o.shipping_method, o.total, o.created_at,
           u.full_name AS customer_name, u.mobile AS customer_mobile
    FROM orders o
    JOIN users u ON u.id = o.user_id
    {$where}
    ORDER BY o.id DESC
    LIMIT 200
");
$shipments->execute($params);
$shipments = $shipments->fetchAll(PDO::FETCH_ASSOC);

/* ─── لیست درخواست‌های بازگشت (اگر جدول وجود دارد) ─── */
$returns = [];
try {
    $stmt = $db->prepare("
        SELECT r.id, r.invoice_id, r.user_id, r.amount, r.status AS refund_status,
               r.admin_note, r.created_at, r.return_status, r.return_received_at, r.return_qty,
               u.full_name AS customer_name, u.mobile AS customer_mobile,
               i.invoice_number, o.order_number, o.id AS order_id
        FROM refund_requests r
        JOIN users u ON u.id = r.user_id
        JOIN invoices i ON i.id = r.invoice_id
        LEFT JOIN orders o ON o.id = i.order_id
        ORDER BY r.id DESC LIMIT 100
    ");
    $stmt->execute();
    $returns = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // اگر جدول refund_requests وجود نداشت، خطا نده
    $returns = [];
}

$activeMenu = 'shipments';
$pageTitle = 'گزارش ارسال و مرجوعی';
ob_start();
?>



<?php if (!empty($_SESSION['flash_error'])): ?>
    <div class="form-alert error admin-shipping__flash">⚠️ <?= $h($_SESSION['flash_error']) ?></div>
    <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>
<?php if (!empty($_SESSION['flash_success'])): ?>
    <div class="form-alert success admin-shipping__flash">✅ <?= $h($_SESSION['flash_success']) ?></div>
    <?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>

<div class="admin-page-intro admin-shipments__page-intro">
    <h1 class="admin-shipping__title">گزارش ارسال و مرجوعی</h1>
    <p class="admin-shipping__description">تاریخچه ارسال‌ها و مدیریت درخواست‌های بازگشت کالا.</p>
</div>

<!-- فیلترها -->
<form method="get" class="report-filters">
    <div>
        <label>وضعیت:</label>
        <select name="status">
            <option value="">همه</option>
            <option value="shipped-pik" <?= $filterStatus === 'shipped-pik' ? 'selected' : '' ?>>تحویل پیک</option>
            <option value="shipped-post" <?= $filterStatus === 'shipped-post' ? 'selected' : '' ?>>تحویل پست</option>
            <option value="shipped-tipax" <?= $filterStatus === 'shipped-tipax' ? 'selected' : '' ?>>تحویل تیپاکس</option>
            <option value="shipped-barbari" <?= $filterStatus === 'shipped-barbari' ? 'selected' : '' ?>>تحویل باربری</option>
            <option value="delivered" <?= $filterStatus === 'delivered' ? 'selected' : '' ?>>تحویل شده</option>
        </select>
    </div>
    <div>
        <label>از تاریخ:</label>
        <input type="text" inputmode="numeric" placeholder="۱۴۰۵/۰۹/۰۱" name="from" value="<?= $h(jalali_input_value($filterFrom)) ?>">
    </div>
    <div>
        <label>تا تاریخ:</label>
        <input type="text" inputmode="numeric" placeholder="۱۴۰۵/۰۹/۳۰" name="to" value="<?= $h(jalali_input_value($filterTo)) ?>">
    </div>
    <div class="admin-shipments__section">
        <button type="submit">فیلتر</button>
    </div>
</form>

<!-- جدول گزارش ارسال‌ها -->
<h2 class="admin-shipments__section-title">تاریخچه ارسال‌ها (<?= count($shipments) ?>)</h2>
<div class="admin-shipments__table-wrap">
    <table class="report-table">
        <thead>
            <tr>
                <th>سفارش</th>
                <th>مشتری</th>
                <th>روش ارسال</th>
                <th>مبلغ</th>
                <th>وضعیت</th>
                <th>تاریخ ثبت</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($shipments)): ?>
                <tr>
                    <td class="admin-shipments__empty" colspan="6">هیچ ارسالی یافت نشد.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($shipments as $s):
                    $statusLabel = [
                        'shipped-pik' => 'تحویل پیک',
                        'shipped-post' => 'تحویل پست',
                        'shipped-tipax' => 'تحویل تیپاکس',
                        'shipped-barbari' => 'تحویل باربری',
                        'delivered' => 'تحویل شده',
                        'shipped' => 'ارسال شده'
                    ][$s['status']] ?? $s['status'];
                    $badgeClass = in_array($s['status'], ['delivered']) ? 'badge-delivered' : 'badge-shipped';
                ?>
                    <tr>
                        <td><a class="admin-shipments__order-link" href="/admin/order-detail?id=<?= (int)$s['id'] ?>"><?= $h($s['order_number']) ?></a></td>
                        <td><?= $h($s['customer_name']) ?><br><span class="admin-shipments__customer-mobile" dir="ltr"><?= $h($s['customer_mobile']) ?></span></td>
                        <td><?= $h(['peyk' => 'پیک', 'post' => 'پست', 'tipax' => 'تیپاکس', 'barbari' => 'باربری', 'in_person' => 'تحویل حضوری'][(string)($s['shipping_method'] ?? '')] ?? '—') ?></td>
                        <td><?= number_format((float)$s['total']) ?> ت</td>
                        <td><span class="badge-status <?= $badgeClass ?>"><?= $statusLabel ?></span></td>
                        <td class="admin-shipments__date"><?= $h(jdate_fa($s['created_at'], true)) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- جدول مرجوعی‌ها -->
<?php if (!empty($returns)): ?>
    <h2 class="admin-shipments__returns-title">درخواست‌های بازگشت کالا (<?= count($returns) ?>)</h2>
    <div class="admin-shipments__table-wrap">
        <table class="report-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>مشتری</th>
                    <th>سفارش</th>
                    <th>مبلغ</th>
                    <th>وضعیت بازگشت</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($returns as $r):
                    $returnLabel = [
                        'not_requested' => 'درخواست نشده',
                        'requested' => 'درخواست شده',
                        'in_transit' => 'در راه',
                        'received_sellable' => 'دریافت (سالم)',
                        'received_unsellable' => 'دریافت (معیوب)',
                        'rejected' => 'رد شده'
                    ][$r['return_status'] ?? 'not_requested'] ?? '—';
                ?>
                    <tr>
                        <td>#<?= (int)$r['id'] ?></td>
                        <td><?= $h($r['customer_name']) ?></td>
                        <td><?= $h($r['order_number'] ?? '—') ?></td>
                        <td><?= number_format((int)$r['amount']) ?> ت</td>
                        <td><span class="badge-status badge-pending"><?= $returnLabel ?></span></td>
                        <td>
                            <?php if (($r['return_status'] ?? '') === 'requested' || ($r['return_status'] ?? '') === 'in_transit'): ?>
                                <form class="admin-shipments__return-form" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="do" value="return_received">
                                    <input type="hidden" name="refund_id" value="<?= (int)$r['id'] ?>">
                                    <input class="admin-shipments__quantity" type="number" name="qty" placeholder="تعداد" min="1" required>
                                    <select class="admin-shipments__sellable" name="sellable">
                                        <option value="1">سالم</option>
                                        <option value="0">معیوب</option>
                                    </select>
                                    <button class="admin-shipments__receive" type="submit">دریافت</button>
                                </form>
                            <?php else: ?>
                                <span class="admin-shipments__empty-value">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php
$content = ob_get_clean();
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-shipments.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-shipments.css') . '">'
    . '<link rel="stylesheet" href="/assets/css/admin-shipping-components.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-shipping-components.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
