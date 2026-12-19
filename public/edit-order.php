<?php
/* [FILE] public/edit-order.php — ویرایش درجای سفارش در انتظار پرداخت */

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
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/app/services/PricingService.php';
require_once ROOT_PATH . '/app/services/AddressService.php';
require_once ROOT_PATH . '/app/services/ShippingService.php';
require_once ROOT_PATH . '/app/services/OrderService.php';

if (!is_customer_logged_in()) {
    header('Location: ' . (is_admin_logged_in() ? '/admin' : '/'));
    exit;
}

$userId = (int)($_SESSION['customer_id'] ?? 0);
$db = db();
$userGroup = current_user_group();
$orderId = (int)($_GET['id'] ?? 0);

if ($orderId <= 0) {
    header('Location: /account-orders');
    exit;
}

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$numFa = static function ($value, int $decimals = 0): string {
    $f = number_format((float)$value, $decimals, '.', ',');
    return strtr($f, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬', '.' => '٫']);
};
$moneyFa = static fn($a) => $numFa($a) . ' تومان';

/* ═══ بررسی مالکیت و وضعیت ═══ */
$stmt = $db->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch();
if (!$order) {
    header('Location: /account-orders');
    exit;
}
if ($order['status'] !== 'awaiting_payment') {
    $_SESSION['flash_error'] = 'فقط سفارش‌های «در انتظار پرداخت» قابل ویرایش هستند.';
    header('Location: /account-orders');
    exit;
}

/* ═══ پرداختی ثبت نشده باشد ═══ */
$chk = $db->prepare("
    SELECT COUNT(*) FROM payment_submissions ps
    JOIN invoices i ON i.id = ps.invoice_id
    WHERE i.order_id = ? AND ps.status IN ('pending','verified')
");
$chk->execute([$orderId]);
if ((int)$chk->fetchColumn() > 0) {
    $_SESSION['flash_error'] = 'برای این سفارش پرداخت ثبت شده و امکان ویرایش نیست.';
    header('Location: /account-orders');
    exit;
}

$error = '';

/* ═══════════════════════════════════════════════════════════════
 * POST: ذخیره تغییرات (به‌روزرسانی همان سفارش و همان فاکتور)
 * ═══════════════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'save') {
    verify_csrf();

    /* ورودی‌ها: qtys[product_id] = qty, removes[] = product_id, additions[product_id] = qty */
    $qtyInput    = $_POST['qtys']      ?? [];   // تغییر تعداد اقلام موجود
    $removeInput = $_POST['removes']   ?? [];   // حذف اقلام (product_ids)
    $addInput    = $_POST['additions'] ?? [];   // افزودن محصول جدید

    try {
        $db->beginTransaction();

        /* ۱. قفل سفارش */
        $lk = $db->prepare("SELECT id, status FROM orders WHERE id = ? AND user_id = ? FOR UPDATE");
        $lk->execute([$orderId, $userId]);
        $lockedOrder = $lk->fetch();
        if (!$lockedOrder || $lockedOrder['status'] !== 'awaiting_payment') {
            throw new RuntimeException('سفارش قابل ویرایش نیست.');
        }

        /* ۲. اقلام فعلی سفارش با قفل */
        $itemsStmt = $db->prepare("
            SELECT oi.id AS item_id, oi.product_id, oi.qty, oi.qty_reserved,
                   oi.qty_cancelled, p.base_moq, p.is_active, p.name
            FROM order_items oi
            INNER JOIN products p ON p.id = oi.product_id
            WHERE oi.order_id = ? AND oi.qty_cancelled = 0
            FOR UPDATE
        ");
        $itemsStmt->execute([$orderId]);
        $currentItems = [];
        foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $currentItems[(int)$r['product_id']] = $r;
        }

        /* ۳. اعتبارسنجی و ساخت نقشه مقادیر نهایی */
        $finalQty = [];   // product_id => qty موردنظر کاربر
        foreach ($currentItems as $pid => $it) {
            if (in_array((string)$pid, array_map('strval', $removeInput), true)) {
                $finalQty[$pid] = 0;   // حذف
            } else {
                $q = (int)($qtyInput[$pid] ?? $it['qty']);
                $finalQty[$pid] = max(0, $q);
            }
        }
        /* افزودن محصولات جدید */
        $newPids = [];
        foreach ($addInput as $pid => $q) {
            $pid = (int)$pid;
            $q = (int)$q;
            if ($pid <= 0 || $q <= 0) continue;
            if (isset($currentItems[$pid])) {
                $finalQty[$pid] = ($finalQty[$pid] ?? 0) + $q;
            } else {
                $finalQty[$pid] = $q;
                $newPids[] = $pid;
            }
        }

        if (empty($finalQty)) throw new RuntimeException('سبد سفارش نمی‌تواند خالی باشد.');

        /* ۴. اعتبارسنجی محصولات و MOQ + قفل inventory */
        $productMap = [];
        if ($newPids) {
            $ph = implode(',', array_fill(0, count($newPids), '?'));
            $pstmt = $db->prepare("
                SELECT p.id, p.code, p.name, p.base_moq, p.base_price, p.is_active,
                       (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
                       COALESCE(inv.qty_physical,0) AS qty_physical,
                       COALESCE(inv.reserved,0)     AS reserved,
                       COALESCE(inv.unsellable,0)   AS unsellable,
                       GREATEST(0, COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)) AS available
                FROM products p
                LEFT JOIN inventory inv ON inv.product_id = p.id
                WHERE p.id IN ($ph)
                FOR UPDATE
            ");
            $pstmt->execute($newPids);
            foreach ($pstmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
                $productMap[(int)$p['id']] = $p;
            }
        }

        /* ۵. محاسبه تفاضل رزرو برای هر محصول */
        $inventoryAdjustments = [];  // product_id => delta (+ برای رزرو، - برای آزادسازی)
        foreach ($finalQty as $pid => $finalQ) {
            $oldQ = isset($currentItems[$pid]) ? (int)$currentItems[$pid]['qty'] : 0;
            $oldReserved = isset($currentItems[$pid]) ? (int)$currentItems[$pid]['qty_reserved'] : 0;

            if ($finalQ === 0) {
                /* حذف کامل: آزادسازی کل رزرو قبلی */
                if ($oldReserved > 0) {
                    $inventoryAdjustments[$pid] = ($inventoryAdjustments[$pid] ?? 0) - $oldReserved;
                }
                continue;
            }

            /* اعتبارسنجی محصول */
            $prod = $productMap[$pid] ?? null;
            if (!$prod && isset($currentItems[$pid])) {
                /* از قبل موجود است — از inventory مقدار فعلی را می‌گیریم */
                $invStmt = $db->prepare("SELECT COALESCE(qty_physical,0) qp, COALESCE(reserved,0) r, COALESCE(unsellable,0) u FROM inventory WHERE product_id = ? FOR UPDATE");
                $invStmt->execute([$pid]);
                $invRow = $invStmt->fetch() ?: ['qp' => 0, 'r' => 0, 'u' => 0];
                $prod = [
                    'id' => $pid,
                    'base_moq' => (int)$currentItems[$pid]['base_moq'],
                    'is_active' => (int)$currentItems[$pid]['is_active'],
                    'qty_physical' => (int)$invRow['qp'],
                    'reserved' => (int)$invRow['r'],
                    'unsellable' => (int)$invRow['u'],
                    'available' => max(0, (int)$invRow['qp'] - (int)$invRow['r'] - (int)$invRow['u']),
                ];
            }

            if (!$prod || !(int)$prod['is_active']) {
                throw new RuntimeException('محصول «' . ($prod['name'] ?? $pid) . '» فعال نیست.');
            }

            $moq = max(1, (int)$prod['base_moq']);
            if ($finalQ < $moq) {
                throw new RuntimeException('حداقل سفارش «' . ($prod['name'] ?? $pid) . '» ' . number_format($moq) . ' عدد است.');
            }

            /*
             * ✅ تفاضل رزرو:
             * - رزرو جدید فقط برای مقدار افزایشی لازم است.
             * - برای کاهش، فقط آزادسازی انجام می‌شود.
             * - اگر محصول جدید است: کل finalQ رزرو می‌شود.
             */
            $newReserved = $finalQ;
            if ($newReserved > $oldReserved) {
                $delta = $newReserved - $oldReserved;
                if ($prod['available'] < $delta) {
                    throw new RuntimeException(
                        'موجودی «' . $prod['name'] . '» برای افزایش تعداد کافی نیست. ' .
                            'قابل فروش: ' . number_format((int)$prod['available']) . ' عدد.'
                    );
                }
                $inventoryAdjustments[$pid] = ($inventoryAdjustments[$pid] ?? 0) + $delta;
            } elseif ($newReserved < $oldReserved) {
                $inventoryAdjustments[$pid] = ($inventoryAdjustments[$pid] ?? 0) - ($oldReserved - $newReserved);
            }
        }

        /* ۶. اعمال تغییرات inventory */
        $reserveStmt = $db->prepare("
            UPDATE inventory SET reserved = reserved + ?
            WHERE product_id = ?
              AND (COALESCE(qty_physical,0) - COALESCE(reserved,0) - COALESCE(unsellable,0)) >= ?
        ");
        $releaseStmt = $db->prepare("
            UPDATE inventory SET reserved = GREATEST(COALESCE(reserved,0) - ?, 0)
            WHERE product_id = ?
        ");
        $logMove = $db->prepare("
            INSERT INTO stock_movements
            (product_id, movement_type, quantity, reference_type, reference_id,
             order_id, order_item_id, reason, created_by, ip)
            VALUES (?, ?, ?, 'order', ?, ?, NULL, ?, ?, ?)
        ");

        foreach ($inventoryAdjustments as $pid => $delta) {
            if ($delta > 0) {
                $reserveStmt->execute([$delta, $pid, $delta]);
                if ($reserveStmt->rowCount() !== 1) {
                    throw new RuntimeException('رزرو موجودی هم‌زمان تغییر کرد. لطفاً دوباره تلاش کنید.');
                }
                $logMove->execute([
                    $pid,
                    'reserve',
                    $delta,
                    $orderId,
                    $orderId,
                    'رزرو اضافه در ویرایش سفارش',
                    $userId,
                    $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
                ]);
            } elseif ($delta < 0) {
                $releaseStmt->execute([abs($delta), $pid]);
                $logMove->execute([
                    $pid,
                    'release',
                    abs($delta),
                    $orderId,
                    $orderId,
                    'آزادسازی رزرو در ویرایش سفارش',
                    $userId,
                    $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
                ]);
            }
        }

        /* ۷. حذف اقلامی که حذف شده‌اند (qty=0) */
        $delStmt = $db->prepare("
            UPDATE order_items SET qty_cancelled = qty, qty_reserved = 0
            WHERE order_id = ? AND product_id = ? AND qty_cancelled = 0
        ");
        foreach ($finalQty as $pid => $finalQ) {
            if ($finalQ === 0) {
                $delStmt->execute([$orderId, $pid]);
            }
        }

        /* ۸. به‌روزرسانی یا درج اقلام باقی‌مانده + محاسبه مجدد قیمت */
        $updItem = $db->prepare("
            UPDATE order_items
            SET qty = ?, qty_reserved = ?, qty_to_produce = 0,
                base_unit_price = ?, group_discount_percent = ?, tier_discount_percent = ?,
                discount_percent = ?, discount_source = ?, discount_amount = ?,
                unit_price = ?, line_total = ?
            WHERE order_id = ? AND product_id = ? AND qty_cancelled = 0
        ");
        $insItem = $db->prepare("
            INSERT INTO order_items
            (order_id, product_id, product_code, product_name, qty,
             qty_reserved, qty_to_produce, base_unit_price,
             group_discount_percent, tier_discount_percent,
             discount_percent, discount_source, discount_amount,
             unit_price, line_total)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");

        $subtotal = 0;
        $discountTotal = 0;
        foreach ($finalQty as $pid => $finalQ) {
            if ($finalQ === 0) continue;

            $pricing = PricingService::calculate($db, (int)$pid, $finalQ, $userGroup);
            if ($pricing['base_price'] <= 0) {
                throw new RuntimeException('قیمت محصول «' . ($productMap[$pid]['name'] ?? $pid) . '» مشخص نشده است.');
            }

            $prod = $productMap[$pid] ?? [
                'code' => $currentItems[$pid]['product_id'] ?? '',
                'name' => '',
            ];
            $code = $currentItems[$pid]['product_code'] ?? ($prod['code'] ?? '');
            $name = $currentItems[$pid]['product_name'] ?? ($prod['name'] ?? '');

            $groupDisc = $pricing['discount_source'] === 'group' ? (float)$pricing['discount_percent'] : 0;
            $tierDisc  = $pricing['discount_source'] === 'tier'  ? (float)$pricing['discount_percent'] : 0;

            $subtotal += $pricing['base_line_total'];
            $discountTotal += $pricing['discount_amount'];

            if (isset($currentItems[$pid])) {
                $updItem->execute([
                    $finalQ,
                    $finalQ,   // qty_reserved = qty (کل موجودی رزرو شده)
                    $pricing['base_price'],
                    $groupDisc,
                    $tierDisc,
                    (float)$pricing['discount_percent'],
                    (string)$pricing['discount_source'],
                    (int)$pricing['discount_amount'],
                    (int)$pricing['unit_price'],
                    (int)$pricing['line_total'],
                    $orderId,
                    $pid,
                ]);
            } else {
                $insItem->execute([
                    $orderId,
                    $pid,
                    $code,
                    $name,
                    $finalQ,
                    $finalQ,
                    0,
                    $pricing['base_price'],
                    $groupDisc,
                    $tierDisc,
                    (float)$pricing['discount_percent'],
                    (string)$pricing['discount_source'],
                    (int)$pricing['discount_amount'],
                    (int)$pricing['unit_price'],
                    (int)$pricing['line_total'],
                ]);
            }
        }

        $finalSubtotal = max(0, $subtotal - $discountTotal);

        // پس از تغییر اقلام، تعرفه حمل را با همان روش و مقصد و قوانین فعلی دیتابیس دوباره محاسبه کن.
        $shippingRowsStmt = $db->prepare("
            SELECT oi.product_id, oi.qty,
                   COALESCE((SELECT ps.spec_value FROM product_specs ps WHERE ps.product_id=oi.product_id AND ps.spec_key='واحد سفارش' LIMIT 1),'جفتی') AS unit_code
            FROM order_items oi
            WHERE oi.order_id=? AND oi.qty_cancelled=0
            ORDER BY oi.id
        ");
        $shippingRowsStmt->execute([$orderId]);
        $shippingRows = $shippingRowsStmt->fetchAll(PDO::FETCH_ASSOC);
        $weightInfo = ShippingService::calculateCartWeight($db, $shippingRows);
        $shippingOptions = ShippingService::getOptions(
            $db,
            (string)($order['shipping_province'] ?? ''),
            (string)($order['shipping_city'] ?? ''),
            (int)$weightInfo['pairs'],
            (int)$weightInfo['grams'],
            $finalSubtotal,
            (array)($weightInfo['unit_counts'] ?? [])
        );
        $shippingMethod = (string)($order['shipping_method'] ?? '');
        $shippingMethodOption = $shippingOptions['methods'][$shippingMethod] ?? null;
        if (!$shippingMethodOption) {
            throw new RuntimeException('روش ارسال این سفارش دیگر در تنظیمات فعال نیست؛ برای ویرایش روش دریافت با پشتیبانی تماس بگیرید.');
        }
        $shipmentLock = $db->prepare("SELECT id FROM order_shipments WHERE order_id=? LIMIT 1 FOR UPDATE");
        $shipmentLock->execute([$orderId]);
        if (!$shipmentLock->fetchColumn()) {
            throw new RuntimeException('اطلاعات روش ارسال این سفارش پیدا نشد؛ برای جلوگیری از مغایرت مبلغ، ویرایش سفارش انجام نشد.');
        }
        $carrierFeeEstimate = max(0, (int)($shippingMethodOption['fee'] ?? 0));
        $shippingCalc = (array)($shippingMethodOption['calc'] ?? []);
        // پست طبق جدول پلکانی آنلاین دریافت می‌شود؛ تیپاکس، باربری و پیک پس‌کرایه‌اند.
        $shippingFeeDueNow = ($shippingMethod === 'post') ? $carrierFeeEstimate : 0;
        $newTotal = $finalSubtotal + $shippingFeeDueNow;

        /* ۹. به‌روزرسانی سفارش (همان رکورد) */
        $db->prepare("
            UPDATE orders
            SET subtotal = ?, discount_total = ?, shipping_fee = ?, total = ?, updated_at = NOW()
            WHERE id = ?
        ")->execute([$subtotal, $discountTotal, $shippingFeeDueNow, $newTotal, $orderId]);

        // مبلغ حمل در snapshot شرکت حمل نگهداری می‌شود؛ برای روش‌های پس‌کرایه وارد فاکتور آنلاین نمی‌شود.
        $shipmentUpdate = $db->prepare("
            UPDATE order_shipments
            SET fee=?, calc_mode=?, calc_base_amount=?, calc_tier_min=?, calc_tier_max=?, calc_free_rule_id=?, updated_at=NOW()
            WHERE order_id=?
        ");
        $shipmentUpdate->execute([
            $carrierFeeEstimate,
            $shippingCalc['calc_mode'] ?? null,
            $shippingCalc['calc_base_amount'] ?? null,
            $shippingCalc['calc_tier_min'] ?? null,
            $shippingCalc['calc_tier_max'] ?? null,
            $shippingCalc['calc_free_rule_id'] ?? null,
            $orderId,
        ]);

        /* ۱۰. به‌روزرسانی فاکتور (همان رکورد) */
        $inv = $db->prepare("
            UPDATE invoices
            SET total = ?, updated_at = NOW()
            WHERE order_id = ? AND user_id = ?
        ");
        $inv->execute([$newTotal, $orderId, $userId]);

        /* ۱۱. ثبت Audit */
        $db->prepare("
            INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
            VALUES (?, 'order.edit', 'order', ?, ?)
        ")->execute([$userId, $orderId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);

        $db->commit();
        $_SESSION['flash_success'] = 'سفارش با موفقیت به‌روزرسانی شد. همان شماره سفارش و فاکتور حفظ شد.';
        header('Location: /payment?order=' . urlencode((string)$order['order_number']));
        exit;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }
}

/* ═══════════════════════════════════════════════════════════════
 * داده‌های فرم (برای نمایش)
 * ═══════════════════════════════════════════════════════════════ */
$itemsStmt = $db->prepare("
    SELECT oi.*, p.code, p.slug, p.base_moq,
           (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
           (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_main DESC, pi.sort_order ASC LIMIT 1) AS img,
           GREATEST(0, COALESCE(inv.qty_physical,0) - COALESCE(inv.reserved,0) - COALESCE(inv.unsellable,0) + oi.qty_reserved) AS available_with_own
    FROM order_items oi
    INNER JOIN products p ON p.id = oi.product_id
    LEFT JOIN inventory inv ON inv.product_id = p.id
    WHERE oi.order_id = ? AND oi.qty_cancelled = 0
    ORDER BY oi.id ASC
");
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

/* محصولات قابل افزودن (برای جستجو) */
$productsStmt = $db->prepare("
    SELECT p.id, p.code, p.name, p.base_moq, p.base_price,
           (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
           GREATEST(0, COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)) AS available
    FROM products p
    LEFT JOIN inventory inv ON inv.product_id = p.id
    WHERE p.is_active = 1
      AND p.id NOT IN (SELECT product_id FROM order_items WHERE order_id = ? AND qty_cancelled = 0)
    ORDER BY p.name ASC
    LIMIT 200
");
$productsStmt->execute([$orderId]);
$availableProducts = $productsStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'ویرایش سفارش ' . $order['order_number'] . ' | رابطی';
ob_start();
?>

<div class="edit-order-page" dir="rtl">

    <nav class="eo-breadcrumb">
        <a href="/">خانه</a> ›
        <a href="/account-orders">سفارش‌های من</a> ›
        <span>ویرایش سفارش <?= $h($order['order_number']) ?></span>
    </nav>

    <header class="eo-header">
        <div>
            <h1>ویرایش سفارش</h1>
            <p class="eo-sub">
                شماره سفارش: <b dir="ltr"><?= $h($order['order_number']) ?></b>
                — تغییرات در همین سفارش و فاکتور اعمال می‌شود.
            </p>
        </div>
        <a href="/account-orders" class="eo-back-link">← بازگشت به سفارش‌ها</a>
    </header>

    <?php if ($error): ?>
        <div class="eo-alert eo-alert-error">⚠️ <?= $h($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/edit-order?id=<?= (int)$orderId ?>" id="editOrderForm">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="save">

        <section class="eo-section">
            <h2>اقلام سفارش</h2>

            <?php if (!$items): ?>
                <p class="eo-empty">هیچ قلمی در این سفارش نیست.</p>
            <?php else: ?>
                <div class="eo-items">
                    <?php foreach ($items as $it):
                        $pid = (int)$it['product_id'];
                        $qty = (int)$it['qty'];
                        $moq = max(1, (int)$it['base_moq']);
                        $maxQty = (int)$it['available_with_own'];  // موجودی شامل رزرو خود سفارش
                        $unit = unit_label($it['unit_code'] ?? 'جفتی');
                    ?>
                        <article class="eo-item" data-product-id="<?= $pid ?>">
                            <div class="eo-item-img">
                                <?php if (!empty($it['img'])): ?>
                                    <img src="<?= $h($it['img']) ?>" alt="<?= $h($it['name']) ?>">
                                <?php else: ?>
                                    <span>🧦</span>
                                <?php endif; ?>
                            </div>
                            <div class="eo-item-info">
                                <b><?= $h($it['product_name'] ?? $it['name']) ?></b>
                                <small>کد <?= $h($it['product_code'] ?? $it['code'] ?? '') ?> · حداقل <?= $numFa($moq) ?> <?= $h($unit) ?></small>
                                <small class="eo-stock">موجودی قابل سفارش: <?= $numFa($maxQty) ?> <?= $h($unit) ?></small>
                            </div>
                            <div class="eo-item-controls">
                                <label>تعداد:</label>
                                <input type="number"
                                    name="qtys[<?= $pid ?>]"
                                    value="<?= $qty ?>"
                                    min="0"
                                    max="<?= $maxQty ?>"
                                    step="1"
                                    class="eo-qty-input"
                                    data-moq="<?= $moq ?>"
                                    data-max="<?= $maxQty ?>">
                                <button type="button" class="eo-remove-btn" data-pid="<?= $pid ?>">حذف</button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="eo-section">
            <h2>افزودن محصول جدید</h2>
            <div class="eo-add-row">
                <select id="addProductSelect" class="eo-add-select">
                    <option value="">— انتخاب محصول —</option>
                    <?php foreach ($availableProducts as $p): ?>
                        <option value="<?= (int)$p['id'] ?>"
                            data-moq="<?= (int)$p['base_moq'] ?>"
                            data-available="<?= (int)$p['available'] ?>"
                            data-name="<?= $h($p['name']) ?>"
                            data-unit="<?= $h(unit_label($p['unit_code'] ?? 'جفتی')) ?>">
                            <?= $h($p['name']) ?> (کد <?= $h($p['code']) ?>) — موجودی <?= $numFa((int)$p['available']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="number" id="addProductQty" placeholder="تعداد" min="1" class="eo-add-qty">
                <button type="button" id="addProductBtn" class="eo-btn eo-btn-gold">افزودن</button>
            </div>
            <div id="addedProducts" class="eo-added-list"></div>
        </section>

        <div class="eo-actions">
            <button type="submit" class="eo-btn eo-btn-gold eo-btn-lg">ذخیره تغییرات و ادامه پرداخت</button>
            <a href="/account-orders" class="eo-btn eo-btn-ghost">انصراف</a>
        </div>
    </form>
</div>

<script>
    (() => {
        /* مدیریت حذف اقلام */
        document.querySelectorAll('.eo-remove-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const pid = btn.dataset.pid;
                const article = btn.closest('.eo-item');
                const input = article.querySelector('.eo-qty-input');
                if (input) {
                    if (confirm('این قلم حذف شود؟')) {
                        input.value = 0;
                        article.style.opacity = '0.4';
                        article.style.pointerEvents = 'none';
                        /* فرم‌های مخفی برای حذف */
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'removes[]';
                        hidden.value = pid;
                        document.getElementById('editOrderForm').appendChild(hidden);
                    }
                }
            });
        });

        /* مدیریت افزودن محصولات */
        const select = document.getElementById('addProductSelect');
        const qtyInput = document.getElementById('addProductQty');
        const addBtn = document.getElementById('addProductBtn');
        const list = document.getElementById('addedProducts');
        let addedCount = 0;

        addBtn?.addEventListener('click', () => {
            const opt = select?.selectedOptions[0];
            if (!opt || !opt.value) return;
            const pid = opt.value;
            const moq = parseInt(opt.dataset.moq, 10) || 1;
            const avail = parseInt(opt.dataset.available, 10) || 0;
            const qty = Math.max(moq, parseInt(qtyInput.value, 10) || 0);

            if (qty < moq) {
                alert('حداقل سفارش ' + moq + ' عدد است.');
                return;
            }
            if (qty > avail) {
                alert('موجودی کافی نیست. حداکثر ' + avail + ' عدد.');
                return;
            }

            /* حذف duplicate */
            if (list.querySelector('[data-pid="' + pid + '"]')) {
                alert('این محصول قبلاً اضافه شده.');
                return;
            }

            const div = document.createElement('div');
            div.className = 'eo-added-item';
            div.dataset.pid = pid;
            div.innerHTML = `
            <span>${opt.dataset.name} — ${qty} ${opt.dataset.unit}</span>
            <button type="button" class="eo-remove-added">×</button>
            <input type="hidden" name="additions[${pid}]" value="${qty}">
        `;
            list.appendChild(div);
            addedCount++;

            div.querySelector('.eo-remove-added').addEventListener('click', () => {
                div.remove();
                addedCount--;
            });

            qtyInput.value = '';
            select.selectedIndex = 0;
        });
    })();
</script>

<style>
    .edit-order-page {
        --eo-gold: #c9a35c;
        --eo-ink: #0e1a20;
        --eo-text: #22333b;
        --eo-muted: #7d8a90;
        --eo-border: #e9e4da;
        max-width: 900px;
        margin: 0 auto;
        padding: 24px 20px 60px;
        font-family: 'Vazirmatn', Tahoma, sans-serif;
        color: var(--eo-text);
    }

    .eo-breadcrumb {
        font-size: 12px;
        color: var(--eo-muted);
        margin-bottom: 16px;
    }

    .eo-breadcrumb a {
        color: var(--eo-gold);
        text-decoration: none;
    }

    .eo-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 16px;
        border-bottom: 1px solid var(--eo-border);
        padding-bottom: 18px;
        margin-bottom: 24px;
    }

    .eo-header h1 {
        margin: 0 0 6px;
        font-size: 26px;
    }

    .eo-sub {
        font-size: 13px;
        color: var(--eo-muted);
        margin: 0;
    }

    .eo-back-link {
        color: var(--eo-gold);
        font-size: 13px;
        text-decoration: none;
    }

    .eo-alert {
        padding: 12px 16px;
        border-radius: 10px;
        margin-bottom: 16px;
        font-size: 13px;
    }

    .eo-alert-error {
        background: #fdf0ec;
        color: #a04a2c;
        border: 1px solid #f2d4c8;
    }

    .eo-section {
        background: #fff;
        border: 1px solid var(--eo-border);
        border-radius: 14px;
        padding: 20px;
        margin-bottom: 20px;
    }

    .eo-section h2 {
        font-size: 16px;
        margin: 0 0 16px;
        color: var(--eo-ink);
    }

    .eo-items {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .eo-item {
        display: grid;
        grid-template-columns: 60px 1fr auto;
        gap: 14px;
        padding: 12px;
        border: 1px solid var(--eo-border);
        border-radius: 10px;
        align-items: center;
    }

    .eo-item-img {
        width: 60px;
        height: 60px;
        border-radius: 8px;
        background: #f6f2ea;
        display: grid;
        place-items: center;
        overflow: hidden;
        font-size: 26px;
    }

    .eo-item-img img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .eo-item-info b {
        display: block;
        font-size: 14px;
        margin-bottom: 4px;
    }

    .eo-item-info small {
        display: block;
        font-size: 11px;
        color: var(--eo-muted);
        margin-bottom: 2px;
    }

    .eo-stock {
        color: #2c6e4a !important;
    }

    .eo-item-controls {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .eo-item-controls label {
        font-size: 12px;
        color: var(--eo-muted);
    }

    .eo-qty-input {
        width: 80px;
        padding: 8px;
        border: 1px solid var(--eo-border);
        border-radius: 6px;
        text-align: center;
        font-size: 14px;
    }

    .eo-remove-btn {
        background: transparent;
        color: #a04a2c;
        border: 1px solid #e8c9bd;
        border-radius: 6px;
        padding: 8px 12px;
        font-size: 12px;
        cursor: pointer;
    }

    .eo-add-row {
        display: flex;
        gap: 8px;
        margin-bottom: 12px;
    }

    .eo-add-select {
        flex: 1;
        padding: 10px;
        border: 1px solid var(--eo-border);
        border-radius: 8px;
        font-size: 13px;
    }

    .eo-add-qty {
        width: 100px;
        padding: 10px;
        border: 1px solid var(--eo-border);
        border-radius: 8px;
        font-size: 13px;
    }

    .eo-added-list {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .eo-added-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 8px 12px;
        background: #faf8f4;
        border-radius: 8px;
        font-size: 13px;
    }

    .eo-remove-added {
        background: transparent;
        border: 0;
        color: #a04a2c;
        font-size: 18px;
        cursor: pointer;
    }

    .eo-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        margin-top: 24px;
    }

    .eo-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 10px 20px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 700;
        border: 1px solid transparent;
        cursor: pointer;
        text-decoration: none;
        transition: all .2s;
    }

    .eo-btn-gold {
        background: linear-gradient(135deg, #d9b878, #b08a45);
        color: var(--eo-ink);
    }

    .eo-btn-gold:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(201, 163, 92, .3);
    }

    .eo-btn-ghost {
        background: transparent;
        color: var(--eo-text);
        border-color: var(--eo-border);
    }

    .eo-btn-ghost:hover {
        border-color: var(--eo-gold);
    }

    .eo-btn-lg {
        min-height: 46px;
        padding: 0 28px;
    }

    @media (max-width: 600px) {
        .eo-item {
            grid-template-columns: 1fr;
        }

        .eo-item-img {
            width: 50px;
            height: 50px;
        }

        .eo-item-controls {
            justify-content: flex-start;
        }

        .eo-add-row {
            flex-direction: column;
        }
    }
</style>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
