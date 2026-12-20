<?php
/* Auto-detect bootstrap (local + host) */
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
require_once ROOT_PATH . '/app/services/OrderService.php';
require_once ROOT_PATH . '/app/services/OrderLifecycleService.php';

require_admin();

$db       = db();
$adminId  = (int)$_SESSION['admin_id'];
$ip       = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$id       = (int)($_GET['id'] ?? 0);
$flash    = '';
$flashErr = '';

/* ─── POST handlers — همه از OrderLifecycleService ═══
 * رفع یافتهٔ ۱: این صفحه و orders.php اکنون یک مسیر واحد دارند.
 * رفع یافتهٔ ۲: shipped/delivered دیگر payment_status را 'paid' نمی‌کند؛
 * لغو سفارش دارای دریافت، credit note (تعهد عودت) می‌سازد.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $do = $_POST['do'] ?? '';

    try {
        /* ۱) تغییر وضعیت کلی سفارش (status) */
        if ($do === 'change_status' && $id > 0) {
            $newStatus = (string)($_POST['new_status'] ?? '');

            if (in_array($newStatus, ['cancelled', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari', 'delivered'], true)) {
            }

            if ($newStatus === 'cancelled') {
                $reason = trim((string)($_POST['cancellation_reason'] ?? ''));
                $phoneRequest = ($_POST['phone_request'] ?? '') === '1';

                $result = OrderLifecycleService::cancel($db, $id, $adminId, $reason, $phoneRequest);

                if ($result['idempotent']) {
                    $flash = 'سفارش از قبل لغو شده بود؛ هیچ تغییری اعمال نشد.';
                } else {
                    $flash = 'سفارش لغو شد.'
                        . ($result['paid_back'] > 0
                            ? ' تعهد عودت (credit note) به مبلغ '
                                . number_format($result['paid_back'])
                                . ' تومان ثبت شد و در صف بستانکاران قابل تسویه است.'
                            : '');
                }
            } else {
                $result = OrderLifecycleService::advance($db, $id, $newStatus, $adminId);
                $flash = $result['idempotent']
                    ? 'وضعیت سفارش از قبل "' . $newStatus . '" بود.'
                    : 'وضعیت سفارش از «' . $result['from'] . '» به «' . $result['to'] . '» تغییر کرد.';
            }
        }

        /* ۲) افزودن یادداشت داخلی به سفارش (customer_note فقط خواندنی است؛ یادداشت در audit_logs) */
        if ($do === 'add_note' && $id > 0) {
            $note = trim((string)($_POST['note'] ?? ''));
            if (mb_strlen($note) < 3) {
                throw new InvalidArgumentException('یادداشت باید حداقل ۳ کاراکتر داشته باشد');
            }
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, CONCAT('order.note: ', ?), 'order', ?, ?)
            ")->execute([$adminId, mb_substr($note, 0, 200), $id, $ip]);
            $flash = 'یادداشت اضافه شد.';
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $flashErr = $e->getMessage();
    }
}

/* ─── Load order + items + invoice + payment_submissions ─── */
$stmt = $db->prepare("
    SELECT o.*, u.full_name, u.mobile, c.name AS company_name,
           os.delivery_date AS requested_delivery_date,
           os.slot_label AS requested_delivery_slot,
           os.slot_key AS requested_delivery_slot_key
    FROM orders o
    JOIN users u ON u.id = o.user_id
    LEFT JOIN companies c ON c.id = o.company_id
    LEFT JOIN order_shipments os ON os.order_id = o.id
    WHERE o.id = ? LIMIT 1
");
$stmt->execute([$id]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: /admin/orders');
    exit;
}

// اقلام سفارش با اطلاعات موجودی فعلی هر محصول
$items = $db->prepare("
    SELECT oi.*,
           p.is_active,
           (SELECT spec_value FROM product_specs 
            WHERE product_id = oi.product_id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
           COALESCE(inv.qty_physical, 0) AS stock_physical,
           COALESCE(inv.reserved, 0)     AS stock_reserved,
           COALESCE(inv.unsellable, 0)    AS stock_unsellable
    FROM order_items oi
    LEFT JOIN products p ON p.id = oi.product_id
    LEFT JOIN inventory inv ON inv.product_id = oi.product_id
    WHERE oi.order_id = ?
    ORDER BY oi.id ASC
");
$items->execute([$id]);
$items = $items->fetchAll();

// فاکتور
$invoice = null;
try {
    $stmt = $db->prepare("SELECT * FROM invoices WHERE order_id = ? LIMIT 1");
    $stmt->execute([$id]);
    $invoice = $stmt->fetch();
} catch (Throwable $e) {
}

// پرداخت‌های ثبت‌شده برای این سفارش
$payments = [];
if ($invoice) {
    try {
        $stmt = $db->prepare("
            SELECT ps.*,
                   (SELECT verified_amount FROM payment_verifications pv
                    WHERE pv.payment_submission_id = ps.id
                    ORDER BY pv.verified_at DESC LIMIT 1) AS verified_amount,
                   (SELECT status FROM payment_verifications pv
                    WHERE pv.payment_submission_id = ps.id
                    ORDER BY pv.verified_at DESC LIMIT 1) AS verification_status
            FROM payment_submissions ps
            WHERE ps.invoice_id = ?
            ORDER BY ps.created_at ASC
        ");
        $stmt->execute([$invoice['id']]);
        $payments = $stmt->fetchAll();
    } catch (Throwable $e) {
    }
}

// رویدادهای audit برای این سفارش
$audit = [];
try {
    $stmt = $db->prepare("
        SELECT al.*, u.full_name AS admin_name
        FROM audit_logs al
        LEFT JOIN users u ON u.id = al.user_id
        WHERE al.entity = 'order' AND al.entity_id = ?
        ORDER BY al.created_at DESC
        LIMIT 50
    ");
    $stmt->execute([$id]);
    $audit = $stmt->fetchAll();
} catch (Throwable $e) {
}

/* ─── options for status dropdown ─── */
$allStatuses = ['pending_review', 'processing', 'packed', 'shipped-pik', 'shipped-post', 'shipped', 'delivered', 'cancelled'];
$statusLabels = [
    'pending_review' => 'در انتظار بررسی',
    'processing'     => 'در حال تأمین',
    'packed'         => 'بسته‌بندی‌شده',
    'shipped-pik'    => 'ارسال با پیک',
    'shipped-post'   => 'ارسال با پست',
    'shipped'        => 'ارسال‌شده',
    'delivered'      => 'تحویل داده‌شده',
    'cancelled'      => 'لغو شده',
];

$activeMenu = 'orders';
$pageTitle  = 'سفارش ' . $order['order_number'];

ob_start();
?>

<a class="od-back-link" href="/admin/orders">→ بازگشت به سفارش‌ها</a>

<?php if ($flash): ?>
    <div class="alert alert-success od-alert od-alert--success">
        ✓ <?= htmlspecialchars($flash) ?>
    </div>
<?php endif; ?>
<?php if ($flashErr): ?>
    <div class="alert alert-error od-alert od-alert--error">
        ✗ <?= htmlspecialchars($flashErr) ?>
    </div>
<?php endif; ?>

<div class="stat-cards od-stat-cards">
    <div class="stat-card">
        <div class="num" dir="ltr"><?= htmlspecialchars($order['order_number']) ?></div>
        <div class="lbl">شماره سفارش</div>
    </div>
    <div class="stat-card accent">
        <div class="num"><?= number_format((float)$order['total']) ?></div>
        <div class="lbl">مبلغ کل (تومان)</div>
    </div>
    <div class="stat-card">
        <div class="num od-number-large"><?= $statusLabels[$order['status']] ?? $order['status'] ?></div>
        <div class="lbl">وضعیت کلی</div>
    </div>
    <div class="stat-card">
        <div class="num od-text-sm">
            <span class="st-badge st-new"><?= htmlspecialchars($order['payment_status'] ?? 'unpaid') ?></span>
        </div>
        <div class="lbl">پرداخت</div>
    </div>
    <div class="stat-card">
        <div class="num od-text-sm">
            <span class="st-badge st-quoted"><?= htmlspecialchars($order['fulfillment_status'] ?? 'pending') ?></span>
        </div>
        <div class="lbl">تأمین</div>
    </div>
    <div class="stat-card">
        <div class="num od-text-sm">
            <span class="st-badge st-converted"><?= htmlspecialchars($order['shipping_status'] ?? 'not_ready') ?></span>
        </div>
        <div class="lbl">ارسال</div>
    </div>
</div>

<!-- کارت تغییر وضعیت سفارش -->
<div class="admin-card od-card">
    <h3 class="od-section-title">تغییر وضعیت سفارش</h3>

    <form class="od-form-row" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="change_status">
        <input type="hidden" name="id" value="<?= (int)$id ?>">


        <div>
            <label class="od-field-label">وضعیت جدید:</label>
            <select class="od-select" name="new_status" required
               >
                <?php foreach ($allStatuses as $s): ?>
                    <option value="<?= $s ?>" <?= $order['status'] === $s ? 'selected' : '' ?>>
                        <?= $statusLabels[$s] ?? $s ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="od-field-grow">
            <label class="od-field-label">دلیل لغو (در صورت لغو — الزامی):</label>
            <input class="od-input" type="text" name="cancellation_reason" maxlength="500"
                placeholder="نام/شماره تماس مشتری و شرح درخواست"
               >
        </div>

        <div>
            <label class="od-field-label">منبع درخواست:</label>
            <label class="od-field-label-compact">
                <input type="checkbox" name="phone_request" value="1">
                درخواست تلفنی مشتری
            </label>
        </div>

        <button class="od-primary-action" type="submit"
           
            onclick="return confirm('وضعیت سفارش تغییر کند؟');">
            اعمال
        </button>
    </form>

    <p class="od-muted-note">
        تغییر وضعیت فقط از مسیر رسمی چرخه انجام می‌شود؛ رفتن به ارسال/تحویل وضعیت مالی را تغییر نمی‌دهد.
        لغو سفارشِ دارای دریافتِ تأییدشده، خودکار «تعهد عودت (credit note)» ثبت می‌کند و مبلغ در صف بستانکاران قابل تسویه است.
        لغو سفارش تحویل‌شده مجاز نیست (مسیر مرجوعی کالا).
    </p>
</div>

<div class="admin-table-wrap od-table-spacing">
    <table class="admin-table">
        <thead>
            <tr>
                <th>کد</th>
                <th>محصول</th>
                <th>تعداد سفارش</th>
                <th>رزرو شده</th>
                <th>نیازمند تولید</th>
                <th>ارسال‌شده</th>
                <th>قیمت واحد (تثبیت‌شده)</th>
                <th>جمع</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td><b><?= htmlspecialchars($it['product_code']) ?></b></td>
                    <td>
                        <?= htmlspecialchars($it['product_name']) ?>
                        <?php if (!empty($it['product_id']) && empty($it['is_active'])): ?>
                            <span class="st-badge st-rejected od-badge-spacing">غیرفعال</span>
                        <?php endif; ?>
                    </td>
                    <td><?= number_format((int)$it['qty']) ?> <?= htmlspecialchars(unit_label($it['unit_code'] ?? 'جفتی')) ?></td>
                    <td>
                        <?php
                        $reserved = (int)($it['qty_reserved'] ?? 0);
                        $toProduce = (int)($it['qty_to_produce'] ?? 0);
                        $delivered = (int)($it['qty_delivered'] ?? 0);
                        $cancelled = (int)($it['qty_cancelled'] ?? 0);
                        ?>
                        <?= $reserved ?> <?= htmlspecialchars(unit_label($it['unit_code'] ?? 'جفتی')) ?> <?php if ($toProduce > 0): ?>
                            <br><span class="od-text-warning">تأمین از تولید: <?= $toProduce ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($toProduce > 0): ?>
                            <span class="od-text-danger"><?= $toProduce ?> <?= htmlspecialchars(unit_label($it['unit_code'] ?? 'جفتی')) ?></span>
                        <?php else: ?>
                            <span class="od-text-muted">۰</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= $delivered ?> <?= htmlspecialchars(unit_label($it['unit_code'] ?? 'جفتی')) ?>
                         <?php if ($cancelled > 0): ?>
                            <br><span class="od-text-danger-small">لغو: <?= $cancelled ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= number_format((int)$it['unit_price']) ?></td>
                    <td><b><?= number_format((int)$it['line_total']) ?></b> ت</td>
                </tr>

                <?php
                // نشانی خطری کمبود موجودی: اگر qty_reserved < qty - qty_cancelled → موجودی کافی نبود
                $expectedReserved = (int)$it['qty'] - $cancelled;
                if ($reserved < $expectedReserved):
                ?>
                    <tr class="od-row-highlight">
                        <td class="od-table-warning" colspan="8">
                            ⚠️ این قلم به‌طور کامل رزرو نشده است. موجودی فعلی انبار:
                            فیزیکی=<?= (int)$it['stock_physical'] ?> · رزروشده=<?= (int)$it['stock_reserved'] ?> · غیرقابل فروش=<?= (int)$it['stock_unsellable'] ?>
                        </td>
                    </tr>
                <?php endif; ?>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- کارت اطلاعات مشتری و ارسال -->
<div class="admin-card od-card">
    <h3 class="od-section-title">اطلاعات مشتری و ارسال</h3>
    <div class="od-info-grid">
        <div><b>مشتری:</b> <?= htmlspecialchars($order['full_name']) ?></div>
        <div><b>موبایل:</b> <span dir="ltr"><?= htmlspecialchars($order['mobile']) ?></span></div>
        <?php if ($order['company_name']): ?>
            <div><b>شرکت:</b> <?= htmlspecialchars($order['company_name']) ?></div>
        <?php endif; ?>
        <div><b>گیرنده:</b> <?= htmlspecialchars($order['shipping_name']) ?></div>
        <div><b>موبایل گیرنده:</b> <span dir="ltr"><?= htmlspecialchars($order['shipping_mobile']) ?></span></div>
        <div><b>استان/شهر:</b> <?= htmlspecialchars($order['shipping_province']) ?> / <?= htmlspecialchars($order['shipping_city']) ?></div>
        <?php if (!empty($order['requested_delivery_slot_key'])): ?>
            <div class="od-warning-panel">
                <b>زمان دریافت انتخابی مشتری:</b>
                <?= htmlspecialchars(to_jalali($order['requested_delivery_date'] ?? null), ENT_QUOTES, 'UTF-8') ?>
                · <?= htmlspecialchars($order['requested_delivery_slot'] ?? '', ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php elseif (!empty($order['requested_delivery_slot'])): ?>
            <div class="od-full-row"><b>برآورد ارسال:</b> <?= htmlspecialchars($order['requested_delivery_slot'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php else: ?>
            <div class="od-full-row od-full-row--muted"><b>زمان دریافت:</b> برای این روش بازه زمانی مشخصی ثبت نشده است.</div>
        <?php endif; ?>
        <div class="od-full-row"><b>آدرس:</b> <?= htmlspecialchars($order['shipping_address']) ?></div>
        <?php if ($order['shipping_postal']): ?>
            <div><b>کد پستی:</b> <span dir="ltr"><?= htmlspecialchars($order['shipping_postal']) ?></span></div>
        <?php endif; ?>
        <?php if ($order['customer_note']): ?>
            <div class="od-full-row"><b>توضیحات مشتری:</b> <?= htmlspecialchars($order['customer_note']) ?></div>
        <?php endif; ?>
    </div>
</div>

<!-- کارت فاکتور و پرداخت‌ها -->
<?php if ($invoice): ?>
    <div class="admin-card od-card">
        <h3 class="od-section-title">فاکتور و پرداخت‌ها</h3>
        <div class="od-history-grid">
            <div><b>شماره فاکتور:</b> <span dir="ltr"><?= htmlspecialchars($invoice['invoice_number']) ?></span></div>
            <div><b>مبلغ فاکتور:</b> <?= number_format((int)$invoice['total']) ?> ت</div>
            <div><b>پرداخت‌شده:</b> <?= number_format((int)$invoice['paid_total']) ?> ت</div>
            <div><b>مانده:</b> <?= number_format((int)$invoice['total'] - (int)$invoice['paid_total']) ?> ت</div>
            <div><b>وضعیت فاکتور:</b>
                <span class="st-badge <?= $invoice['status'] === 'paid' ? 'st-converted' : ($invoice['status'] === 'unpaid' ? 'st-rejected' : 'st-quoted') ?>">
                    <?= htmlspecialchars($invoice['status']) ?>
                </span>
            </div>
            <div>
                <a href="/admin/payments?invoice_id=<?= (int)$invoice['id'] ?>"
                    style="color:var(--teal-700);font-size:.82rem;">
                    → مدیریت پرداخت‌ها
                </a>
            </div>
            <div>
                <a href="/invoice-pdf.php?order=<?= (int)$order['id'] ?>" target="_blank"
                    style="color:var(--teal-700);font-size:.82rem;">
                    📄 دانلود فاکتور PDF
                </a>
            </div>
        </div>

        <?php if ($payments): ?>
            <table class="admin-table od-text-xs">
                <thead>
                    <tr>
                        <th>روش</th>
                        <th>مبلغ ادعا</th>
                        <th>مبلغ تأییدشده</th>
                        <th>وضعیت</th>
                        <th>تاریخ</th>
                        <th>شماره مرجع</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><?= htmlspecialchars($p['method']) ?></td>
                            <td><?= number_format((int)$p['claimed_amount']) ?></td>
                            <td>
                                <?php if ($p['verified_amount'] !== null): ?>
                                    <?= number_format((int)$p['verified_amount']) ?>
                                <?php else: ?>
                                    <span class="od-text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="st-badge <?= $p['status'] === 'verified' ? 'st-converted' : ($p['status'] === 'rejected' ? 'st-rejected' : 'st-new') ?>">
                                    <?= htmlspecialchars($p['status']) ?>
                                </span>
                            </td>
                            <td class="td-muted td-nowrap"><?= jdate_fa($p['created_at'], true) ?></td>
                            <td dir="ltr"><?= htmlspecialchars($p['reference_no'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="od-muted-copy">هنوز پرداختی برای این سفارش ثبت نشده است.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- کارت افزودن یادداشت داخلی -->
<div class="admin-card od-card">
    <h3 class="od-section-title">افزودن یادداشت داخلی</h3>
    <form class="od-note-form" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="add_note">
        <input type="hidden" name="id" value="<?= (int)$id ?>">
        <textarea class="od-note-input" name="note" rows="2" required
            placeholder="یادداشت (فقط برای ادمین‌ها در تاریخچه رویدادها ذخیره می‌شود)"
           ></textarea>
        <button class="od-primary-action" type="submit"
           >
            افزودن
        </button>
    </form>
</div>

<!-- کارت تاریخچه رویدادها -->
<div class="admin-card od-card">
    <h3 class="od-section-title">تاریخچه رویدادها</h3>
    <?php if ($audit): ?>
        <table class="admin-table od-text-xs">
            <thead>
                <tr>
                    <th>زمان</th>
                    <th>کاربر</th>
                    <th>عملیات</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($audit as $a): ?>
                    <tr>
                        <td class="td-muted td-nowrap"><?= jdate_fa($a['created_at'], true) ?></td>
                        <td><?= htmlspecialchars($a['admin_name'] ?? 'سیستم') ?></td>
                        <td class="od-text-right" dir="ltr"><?= htmlspecialchars($a['action']) ?></td>
                        <td class="od-text-right" dir="ltr"><?= htmlspecialchars($a['ip'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p class="od-muted-copy">هیچ رویدادی برای این سفارش ثبت نشده است.</p>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-order-detail.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-order-detail.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
