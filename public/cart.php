<?php
/* Auto-detect bootstrap (local + host) */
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
require_once ROOT_PATH . '/app/services/OrderExpiryService.php';
require_once ROOT_PATH . '/app/services/InvoiceSnapshotService.php';

if (!is_customer_logged_in()) {
    header('Location: ' . (is_admin_logged_in() ? '/admin' : '/'));
    exit;
}

/* ═══════════════════════════════════════════════════════════
 * Helper ها (بدون تغییر)
 * ═══════════════════════════════════════════════════════════ */
$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$moneyFa = static function ($amount, int $decimals = 0): string {
    $formatted = number_format((float)$amount, $decimals, '.', ',');
    return strtr($formatted, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬', '.' => '٫']) . ' تومان';
};
$numFa = static function ($value, int $decimals = 0): string {
    $formatted = number_format((float)$value, $decimals, '.', ',');
    return strtr($formatted, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬', '.' => '٫']);
};

function validateCartQty(int $qty, int $moq, int $stock, string $unit = 'جفت'): array
{
    $fa = static fn($v) => strtr((string)$v, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
    if ($qty < $moq) return ['ok' => false, 'error' => 'حداقل سفارش این محصول ' . $fa($moq) . ' ' . $unit . ' است.'];
    if ($qty > $stock) return ['ok' => false, 'error' => 'موجودی این محصول فقط ' . $fa($stock) . ' ' . $unit . ' است.'];
    return ['ok' => true, 'error' => null];
}

/* ─── استان‌ها (بدون تغییر) ─── */
if (!function_exists('iran_provinces')) {
    function iran_provinces(): array
    {
        return [
            'آذربایجان شرقی'      => ['تبریز', 'مراغه', 'مرند', 'اهر', 'بناب', 'میانه', 'سراب', 'آذرشهر', 'اسکو', 'شبستر', 'عجب‌شیر', 'هریس', 'جلفا', 'ملکان', 'بستان‌آباد'],
            'آذربایجان غربی'      => ['ارومیه', 'خوی', 'میاندوآب', 'بوکان', 'مهاباد', 'سلماس', 'نقده', 'پیرانشهر', 'سردشت', 'شاهین‌دژ', 'تکاب', 'ماکو', 'چالدران', 'اشنویه'],
            'اردبیل'              => ['اردبیل', 'پارس‌آباد', 'مشکین‌شهر', 'خلخال', 'گرمی', 'بیله‌سوار', 'نمین', 'نیر', 'کوثر', 'سرعین'],
            'اصفهان'              => ['اصفهان', 'کاشان', 'نجف‌آباد', 'خمینی‌شهر', 'شهرضا', 'زرین‌شهر', 'فولادشهر', 'نطنز', 'آران و بیدگل', 'گلپایگان', 'خوانسار', 'سمیرم', 'فریدن', 'چادگان', 'دهاقان', 'برخوار', 'شاهین‌شهر'],
            'البرز'               => ['کرج', 'فردیس', 'هشتگرد', 'نظرآباد', 'اشتهارد', 'طالقان', 'محمدشهر', 'ماهدشت', 'گرمدره', 'کمال‌شهر'],
            'ایلام'               => ['ایلام', 'دهلران', 'آبدانان', 'ایوان', 'دره‌شهر', 'مهران', 'ملکشاهی', 'چرداول', 'بدره'],
            'بوشهر'               => ['بوشهر', 'برازجان', 'گناوه', 'کنگان', 'دیلم', 'دیر', 'جم', 'خورموج', 'اهرم', 'عسلویه'],
            'تهران'               => ['تهران', 'شهریار', 'اسلامشهر', 'رباط‌کریم', 'ورامین', 'پاکدشت', 'قرچک', 'پردیس', 'دماوند', 'فیروزکوه', 'ملارد', 'قدس', 'بهارستان', 'پیشوا', 'چهاردانگه', 'لواسان', 'شمشک'],
            'چهارمحال و بختیاری'  => ['شهرکرد', 'بروجن', 'فارسان', 'لردگان', 'سامان', 'اردل', 'کیار', 'بن', 'خانمیرزا'],
            'خراسان جنوبی'        => ['بیرجند', 'قائن', 'فردوس', 'نهبندان', 'طبس', 'بشرویه', 'سربیشه', 'درمیان', 'خوسف', 'زیرکوه'],
            'خراسان رضوی'         => ['مشهد', 'نیشابور', 'سبزوار', 'تربت حیدریه', 'قوچان', 'کاشمر', 'تربت جام', 'گناباد', 'چناران', 'خواف', 'درگز', 'طرقبه', 'شاندیز', 'فریمان', 'بردسکن', 'جغتای', 'خلیل‌آباد', 'رشتخوار', 'کلات', 'مه‌ولات', 'باخرز', 'تایباد', 'بجستان', 'جوبین'],
            'خراسان شمالی'        => ['بجنورد', 'شیروان', 'اسفراین', 'آشخانه', 'گرمه', 'جاجرم', 'فاروج', 'راز', 'صفی‌آباد', 'مانه و سملقان'],
            'خوزستان'             => ['اهواز', 'آبادان', 'خرمشهر', 'دزفول', 'اندیمشک', 'بهبهان', 'ماهشهر', 'شوشتر', 'شوش', 'ایذه', 'باغ‌ملک', 'امیدیه', 'رامهرمز', 'مسجد سلیمان', 'هندیجان', 'بندر ماهشهر', 'حمیدیه', 'سوسنگرد', 'لالی', 'هفتکل', 'رامشیر', 'آغاجاری', 'کارون'],
            'زنجان'               => ['زنجان', 'ابهر', 'خرمدره', 'قیدار', 'هیدج', 'صائین‌قلعه', 'ماه‌نشان', 'طارم', 'ایجرود', 'سلطانیه'],
            'سمنان'               => ['سمنان', 'شاهرود', 'گرمسار', 'دامغان', 'مهدی‌شهر', 'آرادان', 'میامی', 'بسطام', 'مجن'],
            'سیستان و بلوچستان'   => ['زاهدان', 'چابهار', 'زابل', 'ایرانشهر', 'سراوان', 'خاش', 'کنارک', 'نیک‌شهر', 'میرجاوه', 'راسک', 'سرباز', 'قصرقند', 'زهک', 'هیرمند', 'نیمروز', 'هامون'],
            'فارس'                => ['شیراز', 'مرودشت', 'کازرون', 'جهرم', 'فسا', 'داراب', 'لار', 'آباده', 'صدرا', 'نی‌ریز', 'اقلید', 'استهبان', 'سپیدان', 'فراشبند', 'قیر و کارزین', 'لامرد', 'مهر', 'خرامه', 'سروستان', 'زرین‌دشت', 'بوانات', 'ارسنجان', 'پاسارگاد', 'رستم'],
            'قزوین'               => ['قزوین', 'تاکستان', 'آبیک', 'بوئین‌زهرا', 'الوند', 'محمدیه', 'اقبالیه', 'آوج', 'شال', 'ضیاءآباد'],
            'قم'                  => ['قم', 'سلفچگان', 'پردیسان', 'کهک', 'جعفریه', 'دستجرد'],
            'کردستان'             => ['سنندج', 'سقز', 'مریوان', 'بانه', 'قروه', 'بیجار', 'دیواندره', 'کامیاران', 'دهگلان', 'سروآباد'],
            'کرمان'               => ['کرمان', 'رفسنجان', 'سیرجان', 'بم', 'جیرفت', 'زرند', 'کهنوج', 'بردسیر', 'بافت', 'شهربابک', 'راور', 'انار', 'ریگان', 'منوجان', 'فهرج', 'قلعه‌گنج', 'نرماشیر'],
            'کرمانشاه'            => ['کرمانشاه', 'اسلام‌آباد غرب', 'هرسین', 'سنقر', 'پاوه', 'صحنه', 'قصر شیرین', 'جوانرود', 'سرپل ذهاب', 'کنگاور', 'گیلانغرب', 'روانسر', 'ثلاث باباجانی', 'دالاهو'],
            'کهگیلویه و بویراحمد' => ['یاسوج', 'دوگنبدان', 'دهدشت', 'سی‌سخت', 'لیکک', 'چرام', 'باشت', 'مارگون', 'بویراحمد'],
            'گلستان'              => ['گرگان', 'گنبد کاووس', 'علی‌آباد', 'بندر ترکمن', 'آزادشهر', 'کردکوی', 'بندر گز', 'آق‌قلا', 'رامیان', 'مینودشت', 'کلاله', 'مراوه‌تپه', 'گمیشان'],
            'گیلان'               => ['رشت', 'بندر انزلی', 'لاهیجان', 'آستارا', 'آستانه اشرفیه', 'تالش', 'رودسر', 'رودبار', 'صومعه‌سرا', 'فومن', 'شفت', 'ماسال', 'سیاهکل', 'املش', 'خمام', 'لنگرود', 'منجیل', 'رستم‌آباد'],
            'لرستان'              => ['خرم‌آباد', 'بروجرد', 'دورود', 'الیگودرز', 'کوهدشت', 'نورآباد', 'پل‌دختر', 'ازنا', 'الشتر', 'سلسله', 'چگنی', 'رومشکان'],
            'مازندران'            => ['ساری', 'بابل', 'آمل', 'قائم‌شهر', 'بهشهر', 'چالوس', 'نوشهر', 'رامسر', 'تنکابن', 'بابلسر', 'فریدون‌کنار', 'محمودآباد', 'نکا', 'سوادکوه', 'جویبار', 'عباس‌آباد', 'کلاردشت', 'شیرگاه', 'بلده', 'پل سفید', 'گلوگاه'],
            'مرکزی'               => ['اراک', 'ساوه', 'خمین', 'محلات', 'دلیجان', 'شازند', 'تفرش', 'آشتیان', 'زرندیه', 'فراهان', 'کمیجان', 'خنداب'],
            'هرمزگان'             => ['بندرعباس', 'قشم', 'میناب', 'بندر لنگه', 'کیش', 'بندر خمیر', 'رودان', 'بستک', 'پارسیان', 'حاجی‌آباد', 'ابوموسی', 'سیریک', 'بشاگرد'],
            'همدان'               => ['همدان', 'ملایر', 'نهاوند', 'تویسرکان', 'اسدآباد', 'بهار', 'کبودرآهنگ', 'رزن', 'لالجین', 'فامنین'],
            'یزد'                 => ['یزد', 'میبد', 'اردکان', 'بافق', 'مهریز', 'ابرکوه', 'تفت', 'خاتم', 'اشکذر', 'بهاباد', 'مروست'],
        ];
    }
}

$userId = (int)($_SESSION['customer_id'] ?? 0);
$db = db();
OrderExpiryService::expireDue($db);
$userGroup = current_user_group();
$provincesList = iran_provinces();

/* روش رایگانِ واجدشرایط به‌صورت خودکار انتخاب می‌شود؛ اولویت با روش‌های بدون بازه زمانی است. */
$chooseFreeShippingMethod = static function (array $methods): ?string {
    foreach (['post', 'tipax', 'barbari', 'peyk'] as $candidate) {
        if (!isset($methods[$candidate])) continue;
        $mode = strtolower(trim((string)($methods[$candidate]['calc']['calc_mode'] ?? '')));
        if ($mode !== 'free') continue;

        // اگر تنها روش رایگان پیک باشد، بدون ظرفیت خالی نباید سفارش را خودکار به آن ارجاع داد.
        if (!empty($methods[$candidate]['days'])) {
            $hasAvailableSlot = false;
            foreach ($methods[$candidate]['days'] as $day) {
                foreach (($day['slots'] ?? []) as $slot) {
                    if (!empty($slot['available'])) {
                        $hasAvailableSlot = true;
                        break 2;
                    }
                }
            }
            if (!$hasAvailableSlot) continue;
        }

        return $candidate;
    }
    return null;
};

/* حالت ویرایش سفارش: همان order_id و invoice_id حفظ می‌شوند. */
$editOrderId = (int)($_GET['edit_order'] ?? $_POST['edit_order_id'] ?? 0);
if ($editOrderId > 0 && (int)($_SESSION['checkout_shipping']['order_id'] ?? 0) !== $editOrderId) {
    unset($_SESSION['checkout_shipping']);
}
$editOrder = null;
if ($editOrderId > 0) {
    $editStmt = $db->prepare("
        SELECT o.*, i.id AS invoice_id, i.invoice_number, i.total AS invoice_total,
               i.paid_total, i.status AS invoice_status
        FROM orders o
        LEFT JOIN invoices i ON i.order_id = o.id
        WHERE o.id = ? AND o.user_id = ?
        ORDER BY i.id DESC LIMIT 1
    ");
    $editStmt->execute([$editOrderId, $userId]);
    $editOrder = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $allowedEditStatus = $editOrder && in_array((string)$editOrder['status'], ['awaiting_payment', 'pending_review', ''], true);
    $hasPaymentActivity = false;
    if ($editOrder) {
        $payCheck = $db->prepare("
            SELECT COUNT(*) FROM payment_submissions ps
            JOIN invoices i ON i.id = ps.invoice_id
            WHERE i.order_id = ? AND ps.status IN ('pending','verified')
        ");
        $payCheck->execute([$editOrderId]);
        $hasPaymentActivity = (int)$payCheck->fetchColumn() > 0;
    }
    if ($editOrder && (string)$editOrder['status'] === 'expired') {
        header('Location: /cart?expired_order=1');
        exit;
    }
    if (
        !$editOrder || !$allowedEditStatus || (int)($editOrder['paid_total'] ?? 0) > 0
        || $hasPaymentActivity || !in_array((string)($editOrder['invoice_status'] ?? 'unpaid'), ['unpaid', ''], true)
    ) {
        $_SESSION['flash_error'] = 'این سفارش دیگر در وضعیت قابل ویرایش نیست.';
        header('Location: /account-orders');
        exit;
    }
}


/* ═══════════════════════════════════════════════════════════
 * POST Handlers
 * ═══════════════════════════════════════════════════════════ */
$error = '';
$do = $_POST['do'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    /* ─── تغییر تعداد / حذف (بدون تغییر) ─── */
    if ($do === 'update' || $do === 'remove') {
        if ($editOrderId > 0) {
            $itemId = (int)($_POST['item_id'] ?? 0);
            $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
            try {
                $db->beginTransaction();
                $lockOrder = $db->prepare("SELECT id, status FROM orders WHERE id=? AND user_id=? FOR UPDATE");
                $lockOrder->execute([$editOrderId, $userId]);
                $lockedOrder = $lockOrder->fetch(PDO::FETCH_ASSOC);
                if (!$lockedOrder || !in_array((string)$lockedOrder['status'], ['awaiting_payment', 'pending_review', ''], true)) {
                    throw new RuntimeException('سفارش دیگر قابل ویرایش نیست.');
                }
                $paymentActivity = $db->prepare("SELECT COUNT(*) FROM payment_submissions ps JOIN invoices i ON i.id=ps.invoice_id WHERE i.order_id=? AND ps.status IN ('pending','verified')");
                $paymentActivity->execute([$editOrderId]);
                if ((int)$paymentActivity->fetchColumn() > 0) throw new RuntimeException('برای این سفارش رسید پرداخت ثبت شده و تا تعیین تکلیف مالی قابل ویرایش نیست.');
                $q = $db->prepare("
                    SELECT oi.id, oi.product_id, oi.qty, oi.qty_reserved,
                           p.base_moq, p.is_active, p.base_price, p.name,
                           GREATEST(0, COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)+COALESCE(oi.qty_reserved,0)) AS available
                    FROM order_items oi
                    JOIN products p ON p.id=oi.product_id
                    LEFT JOIN inventory inv ON inv.product_id=oi.product_id
                    WHERE oi.id=? AND oi.order_id=? AND oi.qty_cancelled=0
                    FOR UPDATE
                ");
                $q->execute([$itemId, $editOrderId]);
                $oi = $q->fetch(PDO::FETCH_ASSOC);
                if (!$oi) throw new RuntimeException('قلم سفارش پیدا نشد.');
                $oldReserved = (int)$oi['qty_reserved'];
                $newQty = ($do === 'remove') ? 0 : (int)($_POST['qty'] ?? 0);
                if ($do === 'update' && $newQty > 0) {
                    $moq = max(1, (int)$oi['base_moq']);
                    if (!(int)$oi['is_active']) throw new RuntimeException('این محصول دیگر فعال نیست.');
                    if ($newQty < $moq) throw new RuntimeException('حداقل سفارش این محصول ' . number_format($moq) . ' عدد است.');
                    if ($newQty > (int)$oi['available']) throw new RuntimeException('موجودی کافی نیست؛ موجودی قابل استفاده برای این سفارش ' . number_format((int)$oi['available']) . ' عدد است.');
                }
                $delta = $newQty - $oldReserved;
                if ($delta > 0) {
                    $reserve = $db->prepare("UPDATE inventory SET reserved=reserved+? WHERE product_id=? AND (COALESCE(qty_physical,0)-COALESCE(reserved,0)-COALESCE(unsellable,0))>=?");
                    $reserve->execute([$delta, (int)$oi['product_id'], $delta]);
                    if ($reserve->rowCount() !== 1) throw new RuntimeException('موجودی همزمان توسط سفارش دیگری رزرو شد؛ دوباره تلاش کنید.');
                    $db->prepare("INSERT INTO stock_movements (product_id,movement_type,quantity,reference_type,reference_id,order_id,order_item_id,reason,created_by,ip) VALUES (?,'reserve',?,'order',?,?,?,'افزایش رزرو هنگام ویرایش سفارش',?,?)")
                        ->execute([(int)$oi['product_id'], $delta, $editOrderId, $editOrderId, $itemId, $userId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
                } elseif ($delta < 0) {
                    $release = abs($delta);
                    $db->prepare("UPDATE inventory SET reserved=GREATEST(0,COALESCE(reserved,0)-?) WHERE product_id=?")
                        ->execute([$release, (int)$oi['product_id']]);
                    $db->prepare("INSERT INTO stock_movements (product_id,movement_type,quantity,reference_type,reference_id,order_id,order_item_id,reason,created_by,ip) VALUES (?,'unreserve',?,'order',?,?,?,'کاهش رزرو هنگام ویرایش سفارش',?,?)")
                        ->execute([(int)$oi['product_id'], $release, $editOrderId, $editOrderId, $itemId, $userId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
                }
                if ($newQty === 0) {
                    $db->prepare("UPDATE order_items SET qty_cancelled=qty, qty_reserved=0 WHERE id=? AND order_id=?")
                        ->execute([$itemId, $editOrderId]);
                } else {
                    $db->prepare("UPDATE order_items SET qty=?, qty_reserved=? WHERE id=? AND order_id=?")
                        ->execute([$newQty, $newQty, $itemId, $editOrderId]);
                }
                $db->commit();
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    if ($newQty === 0) {
                        echo json_encode(['ok' => true, 'removed' => true], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                    $pricing = PricingService::calculate($db, (int)$oi['product_id'], $newQty, $userGroup);
                    echo json_encode(['ok' => true, 'qty' => $newQty, 'unit_price' => $pricing['unit_price'], 'discount_percent' => $pricing['discount_percent'], 'discount_source' => $pricing['discount_source'], 'line_total' => $pricing['line_total'], 'customer_message' => $pricing['customer_message']], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                header('Location: /cart?edit_order=' . $editOrderId);
                exit;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $_SESSION['flash_error'] = $e->getMessage();
                header('Location: /cart?edit_order=' . $editOrderId);
                exit;
            }
        }
        // ... (کد قبلی بدون تغییر)
        // این بخش دست نخورده باقی می‌ماند
        $itemId = (int)($_POST['item_id'] ?? 0);
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if ($itemId <= 0) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'شناسه آیتم نامعتبر است.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $stmt = $db->prepare("
            SELECT ci.id AS cart_item_id, ci.cart_id, ci.qty AS cart_qty, ci.product_id,
                   p.base_moq, p.base_price, p.is_active,
                   (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
                   GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS stock
            FROM cart_items ci
            INNER JOIN carts c ON c.id = ci.cart_id
            INNER JOIN products p ON p.id = ci.product_id
            LEFT JOIN inventory inv ON inv.product_id = p.id
            WHERE ci.id = ? AND c.user_id = ? AND c.status = 'active'
              AND (p.is_active = 1 OR ? = 'remove')
            LIMIT 1
        ");
        $stmt->execute([$itemId, $userId, $do]);
        $cartItem = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$cartItem) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'آیتم سبد پیدا نشد.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $unitLabel = unit_label($cartItem['unit_code'] ?? 'جفتی');

        if ($do === 'remove') {
            $db->prepare("DELETE FROM cart_items WHERE id = ? AND cart_id = ?")
                ->execute([$itemId, $cartItem['cart_id']]);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'removed' => true], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $qty = (int)($_POST['qty'] ?? 0);

        if ($qty <= 0) {
            $db->prepare("DELETE FROM cart_items WHERE id = ? AND cart_id = ?")
                ->execute([$itemId, $cartItem['cart_id']]);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'removed' => true], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $moq   = max(1, (int)$cartItem['base_moq']);
        $stock = max(0, (int)$cartItem['stock']);
        $validation = validateCartQty($qty, $moq, $stock, $unitLabel);

        if (!$validation['ok']) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $validation['error'], 'min' => $moq, 'max' => $stock], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        if (!(int)$cartItem['is_active']) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'این محصول دیگر فعال نیست.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /cart');
            exit;
        }

        $db->prepare("UPDATE cart_items SET qty = ? WHERE id = ? AND cart_id = ?")
            ->execute([$qty, $itemId, $cartItem['cart_id']]);

        if ($isAjax) {
            $pricing = PricingService::calculate($db, (int)$cartItem['product_id'], $qty, $userGroup);
            $totalStmt = $db->prepare("SELECT COALESCE(SUM(ci.qty), 0) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ? AND c.status = 'active'");
            $totalStmt->execute([$userId]);
            $totalCartCount = (int)$totalStmt->fetchColumn();

            // محاسبه مجدد سبد کامل و هزینه ارسال با قواعد رسمی ShippingService
            $cartRowsStmt = $db->prepare("SELECT ci.product_id, ci.qty,
                COALESCE((SELECT ps.spec_value FROM product_specs ps WHERE ps.product_id=ci.product_id AND ps.spec_key='واحد سفارش' LIMIT 1),'جفتی') AS unit_code
                FROM cart_items ci WHERE ci.cart_id=? ORDER BY ci.id");
            $cartRowsStmt->execute([(int)$cartItem['cart_id']]);
            $freshCartRows = $cartRowsStmt->fetchAll(PDO::FETCH_ASSOC);
            $freshSubtotal = 0;
            $freshUnitCounts = [];
            foreach ($freshCartRows as $freshRow) {
                $freshPricing = PricingService::calculate($db, (int)$freshRow['product_id'], (int)$freshRow['qty'], $userGroup);
                $freshSubtotal += (int)$freshPricing['line_total'];
                $rawUnit = (string)($freshRow['unit_code'] ?? 'جفتی');
                $unitKey = str_contains($rawUnit, 'جین') ? 'جین' : (str_contains($rawUnit, 'بسته') ? 'بسته' : 'جفتی');
                $freshUnitCounts[$unitKey] = ($freshUnitCounts[$unitKey] ?? 0) + (int)$freshRow['qty'];
            }
            $freshWeight = ShippingService::calculateCartWeight($db, $freshCartRows);

            // محاسبه pair qty فعلی از دیتابیس
            $pairQtyStmt = $db->prepare("SELECT COALESCE(SUM(ci.qty), 0)
                FROM cart_items ci LEFT JOIN product_specs ps ON ps.product_id=ci.product_id AND ps.spec_key='واحد سفارش'
                WHERE ci.cart_id=? AND COALESCE(ps.spec_value,'جفتی')='جفتی'");
            $pairQtyStmt->execute([$cartItem['cart_id']]);
            $pairQtyNow = (int)$pairQtyStmt->fetchColumn();

            $freshShippingPayload = ['fee'=>0,'method'=>'','calc_mode'=>'','free'=>false,'invalid'=>false,'methods'=>[],
                'subtotal'=>$freshSubtotal,'free_remaining'=>null,'free_threshold'=>null];
            $ajaxAddressId = (int)($_SESSION['checkout_address_id'] ?? 0);
            $ajaxAddress = $ajaxAddressId > 0 ? AddressService::get($userId, $ajaxAddressId) : null;
            // در ویرایش سفارش قدیمی، آدرس snapshot سفارش را برای محاسبه مجدد هزینه حفظ می‌کنیم.
            if (!$ajaxAddress && $editOrderId > 0 && $editOrder
                && (string)($editOrder['shipping_method'] ?? '') !== 'in_person'
                && trim((string)($editOrder['shipping_address'] ?? '')) !== '') {
                $ajaxAddress = [
                    'province' => (string)$editOrder['shipping_province'],
                    'city' => (string)$editOrder['shipping_city'],
                ];
            }
            if ($ajaxAddress && $freshCartRows) {
                $freshOptions = ShippingService::getOptions($db, (string)$ajaxAddress['province'], (string)($ajaxAddress['city'] ?? ''),
                    (int)$freshWeight['pairs'], (int)$freshWeight['grams'], $freshSubtotal, $freshUnitCounts);
                $freshMethods = $freshOptions['methods'] ?? [];
                $preferredMethod = trim((string)($_SESSION['checkout_shipping']['method'] ?? ''));
                $freshFreeMethod = $chooseFreeShippingMethod($freshMethods);
                if ($freshFreeMethod !== null) $preferredMethod = $freshFreeMethod;
                if ($preferredMethod === '' || !isset($freshMethods[$preferredMethod]))
                    $preferredMethod = isset($freshMethods['post']) ? 'post' : (string)array_key_first($freshMethods);
                if ($preferredMethod !== '' && isset($freshMethods[$preferredMethod])) {
                    $chosen = $freshMethods[$preferredMethod];
                    $chosenCalc = $chosen['calc'] ?? [];
                    $chosenFee = max(0, (int)($chosen['fee'] ?? 0));
                    $chosenMode = strtolower((string)($chosenCalc['calc_mode'] ?? ''));
                    $chosenSlot = '';
                    if (!empty($chosen['days'])) {
                        $previousSlot = (string)($_SESSION['checkout_shipping']['slot'] ?? '');
                        foreach ($chosen['days'] as $day) {
                            foreach (($day['slots'] ?? []) as $slot) {
                                if (!empty($slot['available']) && $slot['id'] === $previousSlot) {
                                    $chosenSlot = (string)$slot['id'];
                                    break 2;
                                }
                            }
                        }
                        if ($chosenSlot === '' && $freshFreeMethod !== null) {
                            foreach ($chosen['days'] as $day) {
                                foreach (($day['slots'] ?? []) as $slot) {
                                    if (!empty($slot['available'])) {
                                        $chosenSlot = (string)$slot['id'];
                                        break 2;
                                    }
                                }
                            }
                        }
                    }
                    $_SESSION['checkout_shipping'] = [
                        'method' => $preferredMethod,
                        'slot' => $chosenSlot,
                        'order_id' => ($editOrderId > 0 ? $editOrderId : null),
                    ];
                    $freshShippingPayload = ['fee'=>$chosenFee,'method'=>$preferredMethod,'slot'=>$chosenSlot,'calc_mode'=>$chosenMode,
                        'free'=>($chosenMode==='free'),'auto_free'=>($freshFreeMethod !== null),
                        'invalid'=>($preferredMethod==='post' && $chosenFee<=0 && $chosenMode!=='free'),
                        'methods'=>[],'subtotal'=>$freshSubtotal,'free_remaining'=>null,'free_threshold'=>null];
                    foreach ($freshMethods as $methodKey=>$methodData) {
                        $mode = strtolower((string)($methodData['calc']['calc_mode'] ?? ''));
                        $freshShippingPayload['methods'][$methodKey] = ['fee'=>max(0,(int)($methodData['fee'] ?? 0)),
                            'calc_mode'=>$mode,'free'=>($mode==='free')];
                    }
                    // نزدیک‌ترین قانون مبلغی فعال برای روش انتخابی؛ آستانه از تنظیمات واقعی خوانده می‌شود.
                    if ($chosenMode !== 'free') {
                        try {
                            $rulesStmt = $db->query("SELECT threshold, methods_json FROM shipping_free_rules WHERE is_active=1 AND rule_type='amount' ORDER BY threshold ASC, sort_order ASC");
                            foreach ($rulesStmt->fetchAll(PDO::FETCH_ASSOC) as $rule) {
                                $ruleMethods = json_decode((string)($rule['methods_json'] ?? '["all"]'), true);
                                if (!is_array($ruleMethods)) $ruleMethods = ['all'];
                                $threshold = max(0, (int)$rule['threshold']);
                                if ($threshold > $freshSubtotal && (in_array('all',$ruleMethods,true) || in_array($preferredMethod,$ruleMethods,true))) {
                                    $freshShippingPayload['free_threshold'] = $threshold;
                                    $freshShippingPayload['free_remaining'] = $threshold - $freshSubtotal;
                                    break;
                                }
                            }
                        } catch (Throwable $ignored) { /* نبود جدول قوانین نباید تغییر تعداد را مختل کند */ }
                    }
                }
            }

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => true, 'qty' => $qty, 'count' => $totalCartCount,
                'unit_price' => $pricing['unit_price'], 'discount_percent' => $pricing['discount_percent'],
                'discount_source' => $pricing['discount_source'], 'line_total' => $pricing['line_total'],
                'customer_message' => $pricing['customer_message'], 'pair_qty' => $pairQtyNow,
                'pair_min' => PricingService::CART_MIN_PAIR_QTY,
                'pair_violated' => PricingService::violatesPairMinimum($pairQtyNow),
                'pair_needed' => max(0, PricingService::CART_MIN_PAIR_QTY - $pairQtyNow),
                'shipping' => (!empty($ajaxAddress) ? $freshShippingPayload : null),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: /cart');
        exit;
    }

    /* ─── افزودن آدرس جدید ─── */ elseif ($do === 'add_address') {
        $province = trim((string)($_POST['province'] ?? ''));
        $city     = trim((string)($_POST['city'] ?? ''));

        try {
            if (!isset($provincesList[$province])) throw new RuntimeException('استان معتبر نیست.');
            if (!in_array($city, $provincesList[$province], true)) throw new RuntimeException('شهر با استان همخوانی ندارد.');

            $addressId = AddressService::create($userId, [
                'label'           => $_POST['label'] ?? 'آدرس جدید',
                'province'        => $province,
                'city'            => $city,
                'address'         => $_POST['address'] ?? '',
                'postal_code'     => trim($_POST['postal_code'] ?? ''),
                'plate_no'        => trim($_POST['plate_no'] ?? ''),
                'unit_no'         => trim($_POST['unit_no'] ?? ''),
                'receiver_name'   => trim($_POST['receiver_name'] ?? ''),
                'receiver_mobile' => strtr(trim($_POST['receiver_mobile'] ?? ''), ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']),
                'is_default'      => isset($_POST['is_default']),
            ]);
            $_SESSION['checkout_address_id'] = $addressId;
            if ($editOrderId > 0) $_SESSION['edit_order_address_changed'] = $editOrderId;
            unset($_SESSION['checkout_shipping']);
            header('Location: ' . ($editOrderId > 0 ? '/cart?edit_order=' . $editOrderId . '#shipping' : '/cart#shipping'));
            exit;
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }

    /* ─── انتخاب آدرس موجود ─── */ elseif ($do === 'pick_address') {
        $addressId = (int)($_POST['address_id'] ?? 0);
        if (AddressService::get($userId, $addressId)) {
            $_SESSION['checkout_address_id'] = $addressId;
            if ($editOrderId > 0) $_SESSION['edit_order_address_changed'] = $editOrderId;
            unset($_SESSION['checkout_shipping']);
        }
        header('Location: ' . ($editOrderId > 0 ? '/cart?edit_order=' . $editOrderId . '#shipping' : '/cart#shipping'));
        exit;
    }

    /* ─── ذخیره انتخاب روش ارسال (AJAX) ─── */ elseif ($do === 'save_shipping') {
        $method = trim((string)($_POST['method'] ?? ''));
        $slot   = trim((string)($_POST['slot'] ?? ''));
        if ($method !== '') {
            // مبلغ ارسالی مرورگر قابل اعتماد نیست؛ مبلغ نهایی در ثبت سفارش دوباره محاسبه می‌شود.
            $_SESSION['checkout_shipping'] = [
                'method'   => $method,
                'slot'     => $slot,
                'order_id' => ($editOrderId > 0 ? $editOrderId : null),
            ];
        }

        if (
            !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
            strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
        ) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'method' => $method], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: ' . ($editOrderId > 0 ? '/cart?edit_order=' . $editOrderId . '#summary' : '/cart#summary'));
        exit;
    }

    /* ذخیره تغییرات در همان سفارش و همان فاکتور */ elseif ($do === 'save_edit_order') {
        if ($editOrderId <= 0) {
            header('Location: /cart');
            exit;
        }
        try {
            $db->beginTransaction();
            $lock = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=? FOR UPDATE");
            $lock->execute([$editOrderId, $userId]);
            $order = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$order || !in_array((string)$order['status'], ['awaiting_payment', 'pending_review', ''], true)) throw new RuntimeException('سفارش دیگر قابل ویرایش نیست.');
            $invLock = $db->prepare("SELECT * FROM invoices WHERE order_id=? AND user_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $invLock->execute([$editOrderId, $userId]);
            $invoice = $invLock->fetch(PDO::FETCH_ASSOC);
            if (!$invoice || (int)$invoice['paid_total'] > 0 || !in_array((string)$invoice['status'], ['unpaid', ''], true)) throw new RuntimeException('فاکتور پرداخت‌شده یا نامعتبر است و قابل ویرایش نیست.');
            $pending = $db->prepare("SELECT COUNT(*) FROM payment_submissions WHERE invoice_id=? AND status IN ('pending','verified')");
            $pending->execute([(int)$invoice['id']]);
            if ((int)$pending->fetchColumn() > 0) throw new RuntimeException('برای این سفارش درخواست پرداخت ثبت شده؛ ابتدا باید واحد مالی آن را تعیین تکلیف کند.');

            $q = $db->prepare("SELECT oi.id,oi.product_id,oi.qty,oi.qty_reserved,p.code,p.name,p.is_active,p.base_moq,
                (SELECT spec_value FROM product_specs WHERE product_id=p.id AND spec_key='واحد سفارش' LIMIT 1) AS unit_code
                FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? AND oi.qty_cancelled=0 FOR UPDATE");
            $q->execute([$editOrderId]);
            $editItems = $q->fetchAll(PDO::FETCH_ASSOC);
            if (!$editItems) throw new RuntimeException('همه اقلام حذف شده‌اند. برای ثبت سفارش باید حداقل یک قلم باقی بماند.');

            $subtotal = 0;
            $discountTotal = 0;
            $updateItem = $db->prepare("UPDATE order_items SET base_unit_price=?,group_discount_percent=?,tier_discount_percent=?,discount_percent=?,discount_source=?,discount_amount=?,unit_price=?,line_total=?,qty_reserved=qty WHERE id=? AND order_id=?");
            foreach ($editItems as $it) {
                $qty = (int)$it['qty'];
                if (!(int)$it['is_active']) throw new RuntimeException('محصول «' . $it['name'] . '» دیگر فعال نیست.');
                if ($qty < max(1, (int)$it['base_moq'])) throw new RuntimeException('تعداد سفارش «' . $it['name'] . '» کمتر از حداقل مجاز است.');
                if ((int)$it['qty_reserved'] !== $qty) throw new RuntimeException('رزرو موجودی یکی از اقلام با تعداد سفارش هماهنگ نیست؛ صفحه را تازه‌سازی کنید.');
                $pricing = PricingService::calculate($db, (int)$it['product_id'], $qty, $userGroup);
                $groupDiscount = $pricing['discount_source'] === 'group' ? $pricing['discount_percent'] : 0;
                $tierDiscount = $pricing['discount_source'] === 'tier' ? $pricing['discount_percent'] : 0;
                $updateItem->execute([$pricing['base_price'], $groupDiscount, $tierDiscount, $pricing['discount_percent'], $pricing['discount_source'], $pricing['discount_amount'], $pricing['unit_price'], $pricing['line_total'], (int)$it['id'], $editOrderId]);
                $subtotal += (int)$pricing['base_line_total'];
                $discountTotal += (int)$pricing['discount_amount'];
            }
            // Resolve the destination first, then calculate shipping from the current order lines.
            $addressId = (int)($_POST['address_id'] ?? $_SESSION['checkout_address_id'] ?? 0);
            $shippingMethod = trim((string)($_POST['shipping_method'] ?? $_SESSION['checkout_shipping']['method'] ?? $order['shipping_method'] ?? ''));
            $address = $addressId > 0 ? AddressService::get($userId, $addressId) : null;
            if ($addressId > 0 && !$address) throw new RuntimeException('آدرس انتخاب‌شده معتبر نیست.');
            if (!$address && $shippingMethod !== 'in_person' && (
                trim((string)($order['shipping_address'] ?? '')) === ''
                || (string)($order['shipping_method'] ?? '') === 'in_person'
                || trim((string)($order['shipping_address'] ?? '')) === ShippingService::PICKUP_ADDRESS
            )) {
                throw new RuntimeException('برای ارسال به مقصد، ابتدا یک آدرس گیرنده انتخاب کنید.');
            }
            if ($shippingMethod === 'in_person') {
                $profileStmt = $db->prepare("SELECT full_name, mobile FROM users WHERE id=? LIMIT 1");
                $profileStmt->execute([$userId]);
                $profile = $profileStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $shippingSnapshot = [
                    (string)($address['receiver_name'] ?? $order['shipping_name'] ?? $profile['full_name'] ?? ''),
                    (string)($address['receiver_mobile'] ?? $order['shipping_mobile'] ?? $profile['mobile'] ?? ''),
                    'تهران',
                    'تهران',
                    ShippingService::PICKUP_ADDRESS,
                    '',
                ];
                $_SESSION['checkout_address_id'] = $addressId;
            } elseif ($address) {
                $shippingSnapshot = [
                    (string)($address['receiver_name'] ?? $order['shipping_name'] ?? ''),
                    (string)($address['receiver_mobile'] ?? $order['shipping_mobile'] ?? ''),
                    (string)$address['province'],
                    (string)$address['city'],
                    (string)$address['address'],
                    (string)($address['postal_code'] ?? ''),
                ];
                $_SESSION['checkout_address_id'] = $addressId;
            } else {
                $shippingSnapshot = [
                    (string)($order['shipping_name'] ?? ''),
                    (string)($order['shipping_mobile'] ?? ''),
                    (string)($order['shipping_province'] ?? ''),
                    (string)($order['shipping_city'] ?? ''),
                    (string)($order['shipping_address'] ?? ''),
                    (string)($order['shipping_postal'] ?? ''),
                ];
            }

            $optionAddress = $address;
            if (!$optionAddress && $shippingMethod === 'in_person' && (string)($order['shipping_method'] ?? '') !== 'in_person' && trim((string)($order['shipping_address'] ?? '')) !== '') {
                $optionAddress = [
                    'province' => (string)$order['shipping_province'],
                    'city' => (string)$order['shipping_city'],
                ];
            }
            $weightInfo = ShippingService::calculateCartWeight($db, $editItems);
            $unitCountsNorm = [];
            foreach ($editItems as $line) {
                $rawUnit = (string)($line['unit_code'] ?? 'جفتی');
                $unitKey = str_contains($rawUnit, 'جین') ? 'جین' : (str_contains($rawUnit, 'بسته') ? 'بسته' : 'جفتی');
                $unitCountsNorm[$unitKey] = ($unitCountsNorm[$unitKey] ?? 0) + (int)$line['qty'];
            }
            $freshShipping = ShippingService::getOptions(
                $db,
                (string)($optionAddress['province'] ?? $shippingSnapshot[2]),
                (string)($optionAddress['city'] ?? $shippingSnapshot[3]),
                (int)$weightInfo['pairs'],
                (int)$weightInfo['grams'],
                max(0, $subtotal - $discountTotal),
                $unitCountsNorm
            );
            $methods = $freshShipping['methods'] ?? [];
            if (!$optionAddress && $shippingMethod === 'in_person') $methods = array_intersect_key($methods, ['in_person' => true]);
            if (!$methods) throw new RuntimeException('روش ارسال یا تحویل معتبری برای این سفارش در دسترس نیست.');

            $freeMethod = $chooseFreeShippingMethod($methods);
            if ($freeMethod !== null) {
                $shippingMethod = $freeMethod;
                if ($shippingMethod !== 'in_person') {
                    if ($address) {
                        $shippingSnapshot = [
                            (string)($address['receiver_name'] ?? $order['shipping_name'] ?? ''),
                            (string)($address['receiver_mobile'] ?? $order['shipping_mobile'] ?? ''),
                            (string)$address['province'],
                            (string)$address['city'],
                            (string)$address['address'],
                            (string)($address['postal_code'] ?? ''),
                        ];
                    } elseif ($optionAddress) {
                        $shippingSnapshot = [
                            (string)($order['shipping_name'] ?? ''),
                            (string)($order['shipping_mobile'] ?? ''),
                            (string)$order['shipping_province'],
                            (string)$order['shipping_city'],
                            (string)$order['shipping_address'],
                            (string)($order['shipping_postal'] ?? ''),
                        ];
                    }
                }
            }
            if ($shippingMethod === '' || !isset($methods[$shippingMethod])) {
                $shippingMethod = isset($methods['post']) ? 'post' : (string)array_key_first($methods);
            }
            $freshMethod = $methods[$shippingMethod];
            $shippingFee = max(0, (int)($freshMethod['fee'] ?? 0));
            $shippingCalcMode = strtolower(trim((string)($freshMethod['calc']['calc_mode'] ?? '')));
            if ($shippingMethod === 'post' && $shippingFee <= 0 && $shippingCalcMode !== 'free') {
                throw new RuntimeException('هزینه ارسال پستی برای این مقصد محاسبه نشده است؛ تنظیمات تعرفه ارسال را بررسی کنید.');
            }

            $shippingSlot = trim((string)($_POST['shipping_slot'] ?? $_SESSION['checkout_shipping']['slot'] ?? ''));
            $shippingDate = date('Y-m-d');
            $shippingLabel = trim((string)($freshMethod['shipment_label'] ?? $freshMethod['estimate'] ?? $freshMethod['label'] ?? 'روش ارسال'));
            if (!empty($freshMethod['days'])) {
                $validSlot = false;
                foreach ($freshMethod['days'] as $day) {
                    foreach ($day['slots'] as $slot) {
                        if ($slot['id'] === $shippingSlot && !empty($slot['available'])) {
                            $validSlot = true;
                            $shippingDate = (string)$day['date'];
                            $shippingLabel = (string)$slot['label'];
                            break 2;
                        }
                    }
                }
                if (!$validSlot && $freeMethod !== null && $shippingMethod === $freeMethod) {
                    foreach ($freshMethod['days'] as $day) {
                        foreach ($day['slots'] as $slot) {
                            if (!empty($slot['available'])) {
                                $shippingSlot = (string)$slot['id'];
                                $shippingDate = (string)$day['date'];
                                $shippingLabel = (string)$slot['label'];
                                $validSlot = true;
                                break 2;
                            }
                        }
                    }
                }
                if (!$validSlot) throw new RuntimeException('برای این روش، تاریخ و بازه معتبر انتخاب کنید.');
            } else {
                $shippingSlot = '';
            }
            $total = max(0, $subtotal - $discountTotal) + $shippingFee;

            $db->prepare("UPDATE orders SET subtotal=?,discount_total=?,shipping_method=?,shipping_fee=?,total=?,shipping_name=?,shipping_mobile=?,shipping_province=?,shipping_city=?,shipping_address=?,shipping_postal=?,status='awaiting_payment',payment_expires_at=COALESCE(payment_expires_at,DATE_ADD(NOW(),INTERVAL 2 HOUR)),updated_at=NOW() WHERE id=? AND user_id=?")
                ->execute([$subtotal, $discountTotal, $shippingMethod, $shippingFee, $total, ...$shippingSnapshot, $editOrderId, $userId]);
            // Keep the shipment record in sync with the recalculated fee and address snapshot.
            $calc = $freshMethod['calc'] ?? [];
            $db->prepare("UPDATE order_shipments SET method=?,fee=?,delivery_date=?,slot_label=?,slot_key=?,ship_name=?,ship_mobile=?,ship_province=?,ship_city=?,ship_address=?,ship_postal=?,calc_mode=?,calc_base_amount=?,calc_tier_min=?,calc_tier_max=?,calc_free_rule_id=? WHERE order_id=?")
                ->execute([$shippingMethod, $shippingFee, $shippingDate, $shippingLabel, ($shippingSlot !== '' ? $shippingSlot : null), $shippingSnapshot[0], $shippingSnapshot[1], $shippingSnapshot[2], $shippingSnapshot[3], $shippingSnapshot[4], $shippingSnapshot[5], $calc['calc_mode'] ?? null, $calc['calc_base_amount'] ?? null, $calc['calc_tier_min'] ?? null, $calc['calc_tier_max'] ?? null, $calc['calc_free_rule_id'] ?? null, $editOrderId]);
            $db->prepare("UPDATE invoices SET total=?,status='unpaid' WHERE id=? AND order_id=?")
                ->execute([$total, (int)$invoice['id'], $editOrderId]);
            $db->prepare("INSERT INTO audit_logs (user_id,action,entity,entity_id,ip) VALUES (?,'order.edited','order',?,?)")
                ->execute([$userId, $editOrderId, $_SERVER['REMOTE_ADDR'] ?? null]);
            $db->commit();
            unset($_SESSION['edit_order_address_changed'], $_SESSION['checkout_shipping'], $_SESSION['checkout_address_id']);
            header('Location: /payment?order=' . rawurlencode((string)$order['order_number']));
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = $e->getMessage();
        }
    }

    /* ─── ثبت نهایی سفارش جدید (اصلاح‌شده) ─── */ elseif ($do === 'place_order') {
        $addressId      = (int)($_POST['address_id'] ?? 0);
        $shippingMethod = trim((string)($_POST['shipping_method'] ?? ''));
        $shippingSlot   = trim((string)($_POST['shipping_slot'] ?? ''));
        $receiverName   = trim((string)($_POST['receiver_name'] ?? ''));
        $receiverMobile = strtr(trim((string)($_POST['receiver_mobile'] ?? '')), ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);

        if ($receiverName !== '' && mb_strlen($receiverName) < 3) {
            $error = 'نام گیرنده را کامل وارد کنید.';
        }
        if (!$error && $receiverMobile !== '' && !preg_match('/^09\d{9}$/', $receiverMobile)) {
            $error = 'موبایل گیرنده معتبر نیست.';
        }
        if (!$error && $shippingMethod === '') {
            $error = 'لطفاً روش ارسال یا تحویل را انتخاب کنید.';
        }
        if (!$error && $addressId <= 0 && $shippingMethod !== 'in_person') {
            $error = 'برای ارسال به مقصد، ابتدا آدرس گیرنده را انتخاب کنید؛ تحویل حضوری نیازی به ثبت آدرس مقصد ندارد.';
        }

        if (!$error) {
            $transactionStarted = false;
            try {
                $db->beginTransaction();
                $transactionStarted = true;

                /* 
                 * ✅ اصلاح ۱: قفل سبد + قفل inventory 
                 * کوئری قبلی فقط سبد را قفل می‌کرد. الان با join و FOR UPDATE
                 * روی inventory هم قفل می‌گیریم تا race condition رخ ندهد.
                 * ترتیب قفل: اول carts، بعد cart_items، بعد inventory
                 */
                $stmt = $db->prepare("
                    SELECT ci.qty, p.id AS product_id, p.code, p.name, p.base_moq, p.is_active, p.base_price,
                           (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
                           COALESCE(inv.qty_physical, 0) AS qty_physical,
                           COALESCE(inv.reserved, 0) AS qty_reserved_inv,
                           COALESCE(inv.unsellable, 0) AS qty_unsellable,
                           GREATEST(0, COALESCE(inv.qty_physical,0) - COALESCE(inv.reserved,0) - COALESCE(inv.unsellable,0)) AS available_for_sale
                    FROM cart_items ci
                    JOIN carts c    ON c.id = ci.cart_id
                    JOIN products p ON p.id = ci.product_id
                    LEFT JOIN inventory inv ON inv.product_id = p.id
                    WHERE c.user_id = ? AND c.status = 'active'
                    FOR UPDATE
                ");
                $stmt->execute([$userId]);
                $items = $stmt->fetchAll();

                if (!$items) throw new RuntimeException('سبد شما خالی است.');

                /* 
                 * ✅ اصلاح ۲: بررسی موجودی قبل از هر تغییری
                 * اینجا با available_for_sale که با قفل خوانده شده، چک می‌کنیم.
                 * اگر qty > available، خطا می‌دهیم (نه اینکه silently رزرو کنیم).
                 * اما برای محصولاتی که «تولید» دارند (qty_to_produce)، امکان ادامه
                 * وجود دارد — به شرطی که وضعیت سفارش اجازه دهد. برای سادگی و امنیت،
                 * فعلاً فقط رزرو واقعی را مجاز می‌دانیم و مابقی را تولیدی می‌گذاریم،
                 * ولی بررسی می‌کنیم که مجموع درخواست رزرو از available بیشتر نشود.
                 */
                $unitCountsNorm = [];
                foreach ($items as $__it) {
                    $__q = (int)$__it['qty'];
                    if ($__q <= 0) continue;
                    $__raw = (string)($__it['unit_code'] ?? 'جفتی');
                    $__k = str_contains($__raw, 'جین') ? 'جین' : (str_contains($__raw, 'بسته') ? 'بسته' : 'جفتی');
                    $unitCountsNorm[$__k] = ($unitCountsNorm[$__k] ?? 0) + $__q;
                }

                $subtotal = 0;
                $discountTotal = 0;
                foreach ($items as &$it) {
                    $qty = (int)$it['qty'];
                    if ($qty <= 0) continue;

                    if (!(int)$it['is_active']) throw new RuntimeException('محصول «' . $it['name'] . '» دیگر فعال نیست.');
                    $moq = max(1, (int)$it['base_moq']);
                    if ($qty < $moq) throw new RuntimeException('حداقل سفارش «' . $it['name'] . '» ' . number_format($moq) . ' عدد است.');

                    $pricing = PricingService::calculate($db, (int)$it['product_id'], $qty, $userGroup);
                    if ($pricing['base_price'] <= 0) throw new RuntimeException('قیمت «' . $it['name'] . '» مشخص نشده است.');

                    $it['base_unit_price']        = $pricing['base_price'];
                    $it['unit_price']             = $pricing['unit_price'];
                    $it['discount_percent']       = $pricing['discount_percent'];
                    $it['discount_amount']        = $pricing['discount_amount'];
                    $it['base_line_total']        = $pricing['base_line_total'];
                    $it['line_total']             = $pricing['line_total'];
                    $it['discount_source']        = $pricing['discount_source'];
                    $it['group_discount_percent'] = $pricing['discount_source'] === 'group' ? $pricing['discount_percent'] : 0;
                    $it['tier_discount_percent']  = $pricing['discount_source'] === 'tier'  ? $pricing['discount_percent'] : 0;

                    $qtyAvailable = (int)$it['available_for_sale'];

                    /*
                     * ✅ اصلاح ۳: اگر qty > available_for_sale، خطا می‌دهیم.
                     * قبلاً به اشتباه min(qty, available) رزرو می‌شد و باقی تولیدی.
                     * این باعث overselling می‌شد. الان قاطعانه خطا می‌دهیم.
                     */
                    if ($qty > $qtyAvailable) {
                        throw new RuntimeException(
                            'موجودی «' . $it['name'] . '» کافی نیست. موجودی قابل فروش: ' .
                                number_format($qtyAvailable) . ' عدد. لطفاً سبد را اصلاح کنید.'
                        );
                    }

                    $it['qty_reserved']   = $qty;
                    $it['qty_to_produce'] = 0;

                    $subtotal      += $pricing['base_line_total'];
                    $discountTotal += $pricing['discount_amount'];
                }
                unset($it);

                $finalSubtotal = max(0, $subtotal - $discountTotal);

                /* آدرس مقصد؛ برای تحویل حضوری، مقصد واقعی فروشگاه است و آدرس منزل لازم نیست. */
                $addr = $addressId > 0 ? AddressService::get($userId, $addressId) : null;
                if ($addressId > 0 && !$addr) throw new RuntimeException('آدرس انتخاب‌شده معتبر نیست.');
                if (!$addr && $shippingMethod !== 'in_person') {
                    throw new RuntimeException('برای ارسال به مقصد، آدرس معتبر لازم است.');
                }
                $deliveryAddress = $addr;
                if ($shippingMethod === 'in_person') {
                    $profileStmt = $db->prepare("SELECT full_name, mobile FROM users WHERE id=? LIMIT 1");
                    $profileStmt->execute([$userId]);
                    $profile = $profileStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                    $addr = [
                        'label' => (string)($profile['full_name'] ?? 'مشتری رابطی'),
                        'receiver_name' => (string)($addr['receiver_name'] ?? $profile['full_name'] ?? ''),
                        'receiver_mobile' => (string)($addr['receiver_mobile'] ?? $profile['mobile'] ?? ''),
                        'province' => 'تهران',
                        'city' => 'تهران',
                        'address' => ShippingService::PICKUP_ADDRESS,
                        'postal_code' => '',
                    ];
                }
                if (!$addr) throw new RuntimeException('آدرس مقصد سفارش مشخص نیست.');

                /* وزن و گزینه‌های ارسال (محاسبه تازه) */
                $weightInfo   = ShippingService::calculateCartWeight($db, $items);
                $pairQtyTotal = (int)$weightInfo['pairs'];
                $weightGrams  = (int)$weightInfo['grams'];

                $freshOptions = ShippingService::getOptions(
                    $db,
                    (string)($deliveryAddress['province'] ?? $addr['province']),
                    (string)($deliveryAddress['city'] ?? $addr['city'] ?? ''),
                    $pairQtyTotal,
                    $weightGrams,
                    (int)$finalSubtotal,
                    $unitCountsNorm
                );

                $freshMethods = $freshOptions['methods'] ?? [];
                if (!$deliveryAddress) $freshMethods = array_intersect_key($freshMethods, ['in_person' => true]);

                // اگر شرط ارسال رایگان برقرار است، روش رایگان به‌صورت قطعی و سمت سرور انتخاب می‌شود.
                $freeMethod = $chooseFreeShippingMethod($freshMethods);
                if ($freeMethod !== null) {
                    $shippingMethod = $freeMethod;
                    if ($shippingMethod !== 'in_person' && $deliveryAddress) {
                        $addr = $deliveryAddress;
                    }
                }
                if (!isset($freshMethods[$shippingMethod])) {
                    throw new RuntimeException('روش ارسال انتخاب‌شده دیگر قابل استفاده نیست. لطفاً دوباره انتخاب کنید.');
                }

                $freshMethod = $freshMethods[$shippingMethod];
                $freshRequiresSlot = !empty($freshMethod['days']);

                /* Slot: فقط پیک و تحویل حضوری نیازمند انتخاب بازه‌اند. */
                if ($freshRequiresSlot) {
                    if ($shippingSlot === '' && $freeMethod !== null) {
                        foreach ($freshMethod['days'] as $day) {
                            foreach ($day['slots'] as $slot) {
                                if (!empty($slot['available'])) {
                                    $shippingSlot = (string)$slot['id'];
                                    break 2;
                                }
                            }
                        }
                    }
                    if ($shippingSlot === '') throw new RuntimeException('لطفاً بازه مراجعه یا تحویل را انتخاب کنید.');
                    $validSlot = false;
                    foreach ($freshMethod['days'] as $day) {
                        foreach ($day['slots'] as $slot) {
                            if ($slot['id'] === $shippingSlot && !empty($slot['available'])) {
                                $validSlot = true;
                                break 2;
                            }
                        }
                    }
                    if (!$validSlot) throw new RuntimeException('بازه انتخاب‌شده دیگر موجود نیست؛ دوباره انتخاب کنید.');
                    [$slotDate, $slotLabel] = array_pad(explode('|', $shippingSlot, 2), 2, '');
                    $ship = ['method' => $shippingMethod, 'date' => $slotDate, 'label' => $slotLabel, 'fee' => (int)$freshMethod['fee']];
                } else {
                    $noSlotLabel = trim((string)($freshMethod['shipment_label'] ?? $freshMethod['estimate'] ?? ''));
                    if ($noSlotLabel === '') $noSlotLabel = trim((string)($freshMethod['label'] ?? 'بدون نیاز به انتخاب تاریخ و ساعت'));
                    $shippingSlot = '';
                    $ship = ['method' => $shippingMethod, 'date' => date('Y-m-d'), 'label' => $noSlotLabel, 'fee' => (int)$freshMethod['fee']];
                }

                $deliveryDate = trim((string)($ship['date'] ?? ''));
                if ($deliveryDate === '') $deliveryDate = date('Y-m-d');

                /* شرکت */
                $stmt = $db->prepare("SELECT company_id FROM company_users WHERE user_id = ? LIMIT 1");
                $stmt->execute([$userId]);
                $companyId = $stmt->fetchColumn();
                $companyId = $companyId !== false ? (int)$companyId : null;

                /* گیرنده */
                $finalReceiverName = $receiverName !== ''
                    ? $receiverName
                    : (!empty($addr['receiver_name']) ? $addr['receiver_name'] : $addr['label']);
                $finalReceiverMobile = $receiverMobile !== ''
                    ? $receiverMobile
                    : (!empty($addr['receiver_mobile']) ? $addr['receiver_mobile'] : (string)($_SESSION['customer_mobile'] ?? ''));

                $orderNumber = generate_unique_number($db, 'ORD', 'orders', 'order_number');
                $shippingFee = (int)($ship['fee'] ?? 0);
                $total       = $finalSubtotal + $shippingFee;

                /*
                 * ✅ اصلاح ۴: وضعیت اولیه سفارش = awaiting_payment
                 * قبلاً pending_review بود که یعنی «پرداخت ثبت شده، منتظر تایید مالی».
                 * الان ابتدا awaiting_payment ثبت می‌شود و پس از ثبت پرداخت توسط مشتری،
                 * سیستم پرداخت آن را به pending_review تغییر می‌دهد.
                 */
                $insOrder = $db->prepare("
                    INSERT INTO orders
                    (order_number, user_id, company_id, status, payment_expires_at, shipping_method,
                     subtotal, discount_total, shipping_fee, total,
                     shipping_name, shipping_mobile, shipping_province,
                     shipping_city, shipping_address, shipping_postal)
                    VALUES (?,?,?,?,DATE_ADD(NOW(), INTERVAL 2 HOUR),?,?,?,?,?,?,?,?,?,?,?)
                ");
                $insOrder->execute([
                    $orderNumber,
                    $userId,
                    $companyId,
                    'awaiting_payment',   // ← تغییر کلیدی
                    $shippingMethod,
                    $subtotal,
                    $discountTotal,
                    $shippingFee,
                    $total,
                    $finalReceiverName,
                    $finalReceiverMobile,
                    $addr['province'],
                    $addr['city'],
                    $addr['address'],
                    $addr['postal_code'],
                ]);

                $orderId = (int)$db->lastInsertId();

                /* سفارش‌های پرداخت‌نشده قبلی مستقل می‌مانند؛ ثبت سفارش جدید نباید آن‌ها را لغو کند. */

                /* اقلام سفارش */
                $insItem = $db->prepare("
                    INSERT INTO order_items
                    (order_id, product_id, product_code, product_name, qty,
                     qty_reserved, qty_to_produce, base_unit_price,
                     group_discount_percent, tier_discount_percent,
                     discount_percent, discount_source, discount_amount,
                     unit_price, line_total)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                ");
                foreach ($items as $it) {
                    $insItem->execute([
                        $orderId,
                        (int)$it['product_id'],
                        $it['code'],
                        $it['name'],
                        (int)$it['qty'],
                        (int)$it['qty_reserved'],
                        (int)$it['qty_to_produce'],
                        (int)$it['base_unit_price'],
                        (float)$it['group_discount_percent'],
                        (float)$it['tier_discount_percent'],
                        (float)$it['discount_percent'],
                        (string)$it['discount_source'],
                        (int)$it['discount_amount'],
                        (int)$it['unit_price'],
                        (int)$it['line_total'],
                    ]);
                }

                /* 
                 * ✅ اصلاح ۵: رزرو موجودی با UPDATE شرطی امن
                 * به جای UPDATE ساده، شرط می‌گذاریم که available کافی باشد.
                 * اگر rowCount !== 1 یعنی کسی دیگر موجودی را گرفت → rollback.
                 */
                $reserveStock = $db->prepare("
                    UPDATE inventory
                    SET reserved = reserved + ?
                    WHERE product_id = ?
                      AND (COALESCE(qty_physical,0) - COALESCE(reserved,0) - COALESCE(unsellable,0)) >= ?
                ");
                $logMovement = $db->prepare("
                    INSERT INTO stock_movements
                    (product_id, movement_type, quantity, reference_type, reference_id,
                     order_id, order_item_id, reason, created_by, ip)
                    VALUES (?, 'reserve', ?, 'order', ?, ?, ?, ?, ?, ?)
                ");
                foreach ($items as $it) {
                    $qtyReserved = (int)$it['qty_reserved'];
                    $productId   = (int)$it['product_id'];
                    if ($qtyReserved > 0) {
                        $reserveStock->execute([$qtyReserved, $productId, $qtyReserved]);
                        if ($reserveStock->rowCount() !== 1) {
                            throw new RuntimeException(
                                'موجودی «' . $it['name'] . '» همزمان توسط سفارش دیگری گرفته شد. لطفاً سبد را بازبینی کنید.'
                            );
                        }
                        $logMovement->execute([
                            $productId,
                            $qtyReserved,
                            null,
                            $orderId,
                            null,
                            'رزرو برای سفارش جدید',
                            $userId,
                            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                        ]);
                    }
                }

                /* Snapshot ارسال + calc_* */
                $shipmentLabel = trim((string)($ship['label'] ?? ''));
                if ($shipmentLabel === '') {
                    $shipmentLabel = trim((string)($freshMethod['estimate'] ?? $freshMethod['label'] ?? 'روش ارسال'));
                }

                $calc = $freshMethod['calc'] ?? [];

                $shipmentBaseCols = [
                    'order_id',
                    'method',
                    'fee',
                    'delivery_date',
                    'slot_label',
                    'slot_key',
                    'ship_name',
                    'ship_mobile',
                    'ship_province',
                    'ship_city',
                    'ship_address',
                    'ship_postal'
                ];
                $shipmentBaseVals = [
                    $orderId,
                    $ship['method'],
                    $shippingFee,
                    $deliveryDate,
                    $shipmentLabel,
                    $shippingSlot,
                    $finalReceiverName,
                    $finalReceiverMobile,
                    $addr['province'],
                    $addr['city'],
                    $addr['address'],
                    $addr['postal_code'],
                ];
                try {
                    $db->prepare(
                        "INSERT INTO order_shipments (" . implode(',', $shipmentBaseCols) . ",
                        calc_mode, calc_base_amount, calc_tier_min, calc_tier_max, calc_free_rule_id)
                        VALUES (" . implode(',', array_fill(0, 17, '?')) . ")"
                    )->execute(array_merge($shipmentBaseVals, [
                        $calc['calc_mode']         ?? null,
                        $calc['calc_base_amount']  ?? null,
                        $calc['calc_tier_min']     ?? null,
                        $calc['calc_tier_max']     ?? null,
                        $calc['calc_free_rule_id'] ?? null,
                    ]));
                } catch (PDOException $e) {
                    // ستون‌های calc_* موجود نیستند — با ستون‌های پایه ثبت می‌کنیم
                    $db->prepare(
                        "INSERT INTO order_shipments (" . implode(',', $shipmentBaseCols) . ")
                        VALUES (" . implode(',', array_fill(0, count($shipmentBaseCols), '?')) . ")"
                    )->execute($shipmentBaseVals);
                }

                /* تبدیل سبد */
                $db->prepare("UPDATE carts SET status = 'converted' WHERE user_id = ? AND status = 'active'")->execute([$userId]);
                $db->prepare("DELETE ci FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ?")->execute([$userId]);

                /* فاکتور */
                $invNum = generate_unique_number($db, 'INV', 'invoices', 'invoice_number');
                $db->prepare("INSERT INTO invoices (invoice_number, order_id, user_id, total) VALUES (?,?,?,?)")
                    ->execute([$invNum, $orderId, $userId, $total]);
                $invoiceId = (int)$db->lastInsertId();
                InvoiceSnapshotService::capture($db, $invoiceId);

                /* Audit */
                $db->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, ip) VALUES (?, 'order.create', 'order', ?, ?)")
                    ->execute([$userId, $orderId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);

                $db->commit();
                $transactionStarted = false;

                /* ارتقای سطح (بعد از commit) */
                try {
                    if ($companyId !== null && $companyId > 0) {
                        OrderService::maybeUpgradeCompanyGroup($db, $companyId);
                    }
                    OrderService::maybeUpgradeCustomerGroup($db, $userId);
                } catch (Throwable $e) {
                    error_log('AUTO UPGRADE: ' . $e->getMessage());
                }

                unset($_SESSION['checkout_address_id'], $_SESSION['checkout_shipping']);

                header('Location: /payment?order=' . urlencode($orderNumber));
                exit;
            } catch (RuntimeException $e) {
                if ($transactionStarted && $db->inTransaction()) $db->rollBack();
                $error = $e->getMessage();
            } catch (Throwable $e) {
                if ($transactionStarted && $db->inTransaction()) $db->rollBack();
                error_log('CHECKOUT COMMIT ERROR: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
                $error = 'خطایی در ثبت سفارش رخ داد. لطفاً دوباره تلاش کنید.';
            }
        }
    }
}

/* ═══════════════════════════════════════════════════════════
 * داده‌های سبد
 * ═══════════════════════════════════════════════════════════ */
if ($editOrderId > 0) {
    $stmt = $db->prepare("
        SELECT oi.id, oi.qty, p.id AS product_id, p.code, p.name, p.slug,
               p.base_moq, p.base_price, p.is_active,
               (SELECT spec_value FROM product_specs WHERE product_id=p.id AND spec_key='واحد سفارش' LIMIT 1) AS unit_code,
               GREATEST(0,COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)+COALESCE(oi.qty_reserved,0)) AS stock,
               (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_main DESC,pi.sort_order ASC LIMIT 1) AS img
        FROM order_items oi JOIN products p ON p.id=oi.product_id
        LEFT JOIN inventory inv ON inv.product_id=p.id
        WHERE oi.order_id=? AND oi.qty_cancelled=0 ORDER BY oi.id ASC
    ");
    $stmt->execute([$editOrderId]);
} else {
    $stmt = $db->prepare("
        SELECT ci.id, ci.qty, p.id AS product_id, p.code, p.name, p.slug,
               p.base_moq, p.base_price, p.is_active,
               (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
               GREATEST(0, COALESCE(inv.qty_physical,0) - COALESCE(inv.reserved,0) - COALESCE(inv.unsellable,0)) AS stock,
               (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_main DESC, pi.sort_order ASC LIMIT 1) AS img
        FROM cart_items ci JOIN carts c ON c.id=ci.cart_id JOIN products p ON p.id=ci.product_id
        LEFT JOIN inventory inv ON inv.product_id=p.id
        WHERE c.user_id=? AND c.status='active' ORDER BY ci.added_at DESC
    ");
    $stmt->execute([$userId]);
}
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ─── محاسبه قیمت + تعریف همه فیلدهای مشتق ─── */
$totalBase = 0;
$totalFinal = 0;
$totalDiscount = 0;
$unitCounts = [];

foreach ($items as &$it) {
    $qty = (int)$it['qty'];
    $pricing = PricingService::calculate($db, (int)$it['product_id'], $qty, $userGroup);

    $it['base_price']       = $pricing['base_price'];
    $it['unit_price']       = $pricing['unit_price'];
    $it['discount_amount']  = $pricing['discount_amount'];
    $it['discount_percent'] = $pricing['discount_percent'];
    $it['discount_source']  = $pricing['discount_source'];
    $it['customer_message'] = $pricing['customer_message'];
    $it['unit_label']       = unit_label($it['unit_code'] ?? 'جفتی');
    $it['line_total']       = $pricing['line_total'];
    $it['line_discount']    = $pricing['discount_amount'];
    $it['next_tier']        = null;

    if ($pricing['discount_source'] !== 'group') {
        $tiers = PricingService::getTiers($db, (int)$it['product_id']);
        foreach ($tiers as $t) {
            if ($t['min_qty'] > $qty) {
                $it['next_tier'] = [
                    'min_qty'          => $t['min_qty'],
                    'discount_percent' => $t['discount_percent'],
                    'price'            => PricingService::roundPrice((int)round($pricing['base_price'] * (1 - $t['discount_percent'] / 100)))
                ];
                break;
            }
        }
    }

    $unitCounts[$it['unit_label']] = ($unitCounts[$it['unit_label']] ?? 0) + $qty;
    $totalBase     += $pricing['base_line_total'];
    $totalFinal    += $pricing['line_total'];
    $totalDiscount += $pricing['discount_amount'];
}
unset($it);

$totalQtyText = [];
foreach ($unitCounts as $u => $c) $totalQtyText[] = $numFa($c) . ' ' . $u;
$totalQtyDisplay = $totalQtyText ? implode(' + ', $totalQtyText) : '۰';

/* ─── بررسی issue ─── */
$hasIssue = false;
foreach ($items as &$it) {
    $qty   = (int)$it['qty'];
    $moq   = max(1, (int)$it['base_moq']);
    $stock = (int)$it['stock'];
    $unit  = $it['unit_label'];
    $it['issue'] = null;

    if (!(int)$it['is_active']) {
        $it['issue'] = 'این محصول دیگر فعال نیست.';
        $hasIssue = true;
    } elseif ($it['unit_price'] <= 0) {
        $it['issue'] = 'قیمت این محصول مشخص نشده است.';
        $hasIssue = true;
    } elseif ($qty < $moq) {
        $it['issue'] = 'حداقل سفارش ' . $numFa($moq) . ' ' . $unit . ' است.';
        $hasIssue = true;
    } elseif ($stock < $qty) {
        $it['issue'] = 'موجودی فقط ' . $numFa($stock) . ' ' . $unit . ' است.';
        $hasIssue = true;
    }
}
unset($it);

$pairQty = PricingService::getPairQtyByUser($db, $userId);
$pairViolated = PricingService::violatesPairMinimum($pairQty);
$cartMinimumIssue = null;
if ($pairViolated) {
    $minPairs = PricingService::CART_MIN_PAIR_QTY;
    $needed   = $minPairs - $pairQty;
    $cartMinimumIssue = 'حداقل خرید محصولات جفتی ' . $numFa($minPairs) . ' جفت است. فقط ' . $numFa($needed) . ' جفت دیگر اضافه کنید.';
    $hasIssue = true;
}

/* ═══════════════════════════════════════════════════════════
 * آدرس + گزینه‌های ارسال
 * ═══════════════════════════════════════════════════════════ */
$addresses = AddressService::list($userId);
$selectedAddressId = (int)($_SESSION['checkout_address_id'] ?? 0);
$selectedAddress   = $selectedAddressId > 0 ? AddressService::get($userId, $selectedAddressId) : null;

// On the first visit to edit mode, show the address snapshot saved on this order,
// not an unrelated address left in the customer's checkout session.
if ($editOrderId > 0 && $editOrder && (int)($_SESSION['edit_order_address_changed'] ?? 0) !== $editOrderId) {
    $selectedAddress = null;
    $selectedAddressId = 0;
    foreach ($addresses as $candidate) {
        if (
            (string)$candidate['province'] === (string)$editOrder['shipping_province']
            && (string)$candidate['city'] === (string)$editOrder['shipping_city']
            && trim((string)$candidate['address']) === trim((string)$editOrder['shipping_address'])
        ) {
            $selectedAddress = $candidate;
            $selectedAddressId = (int)$candidate['id'];
            $_SESSION['checkout_address_id'] = $selectedAddressId;
            break;
        }
    }
    if (!$selectedAddress && trim((string)($editOrder['shipping_address'] ?? '')) !== '') {
        $selectedAddress = [
            'id' => 0,
            'label' => 'آدرس ثبت‌شده سفارش',
            'province' => (string)$editOrder['shipping_province'],
            'city' => (string)$editOrder['shipping_city'],
            'address' => (string)$editOrder['shipping_address'],
            'postal_code' => (string)($editOrder['shipping_postal'] ?? ''),
            'receiver_name' => (string)($editOrder['shipping_name'] ?? ''),
            'receiver_mobile' => (string)($editOrder['shipping_mobile'] ?? ''),
        ];
    }
}

if (!$selectedAddress && !empty($addresses)) {
    foreach ($addresses as $a) {
        if (!empty($a['is_default'])) {
            $selectedAddress = $a;
            $selectedAddressId = (int)$a['id'];
            break;
        }
    }
    if (!$selectedAddress) {
        $selectedAddress = $addresses[0];
        $selectedAddressId = (int)$addresses[0]['id'];
    }
    $_SESSION['checkout_address_id'] = $selectedAddressId;
}

$shippingOptions = [];
$selectedMethod  = $_SESSION['checkout_shipping']['method'] ?? '';
$selectedSlot    = $_SESSION['checkout_shipping']['slot']   ?? '';
$shippingFee     = 0;
$shippingFeeInvalid = false;
$selectedCalcMode = '';
$autoFreeShipping = false;
if ($editOrderId > 0 && $editOrder) {
    $shippingFee = (int)$editOrder['shipping_fee'];
    if (empty($_SESSION['checkout_shipping']['method'])) {
        $selectedMethod = (string)$editOrder['shipping_method'];
    }
}
if (!$selectedAddress) {
    $selectedAddressId = 0;
    unset($_SESSION['checkout_address_id']);
}

$hasDeliveryAddress = $selectedAddress && (
    (int)($selectedAddress['id'] ?? 0) > 0
    || ($editOrderId > 0 && (string)($editOrder['shipping_method'] ?? '') !== 'in_person' && trim((string)($selectedAddress['address'] ?? '')) !== '')
);
if (($hasDeliveryAddress || !$addresses || ($selectedAddress && $selectedMethod === 'in_person')) && !$hasIssue && $items) {
    $weightInfo = ShippingService::calculateCartWeight($db, $items);
    $unitCountsNorm = [];
    foreach ($items as $item) {
        $raw = (string)($item['unit_code'] ?? 'جفتی');
        $key = str_contains($raw, 'جین') ? 'جین' : (str_contains($raw, 'بسته') ? 'بسته' : 'جفتی');
        $unitCountsNorm[$key] = ($unitCountsNorm[$key] ?? 0) + (int)$item['qty'];
    }
    $shippingContextAddress = $selectedAddress ?: ['province' => 'تهران', 'city' => 'تهران'];
    $shippingOptions = ShippingService::getOptions(
        $db,
        (string)$shippingContextAddress['province'],
        (string)($shippingContextAddress['city'] ?? ''),
        (int)$weightInfo['pairs'],
        (int)$weightInfo['grams'],
        (int)$totalFinal,
        $unitCountsNorm
    );
    // بدون آدرس مقصد، فقط تحویل حضوری مجاز است؛ پیک/حمل به مقصد نباید قابل انتخاب باشد.
    if (!$hasDeliveryAddress) {
        $shippingOptions['methods'] = array_intersect_key(($shippingOptions['methods'] ?? []), ['in_person' => true]);
    }

    if (!empty($shippingOptions['methods'])) {
        // Keep the previous method only if it is still valid for the new destination;
        // always use its freshly calculated fee, never the old order/session fee.
        $freeShippingMethod = $chooseFreeShippingMethod($shippingOptions['methods']);
        if ($freeShippingMethod !== null) {
            $selectedMethod = $freeShippingMethod;
            $autoFreeShipping = true;
            $selectedSlot = '';
            if (!empty($shippingOptions['methods'][$selectedMethod]['days'])) {
                foreach ($shippingOptions['methods'][$selectedMethod]['days'] as $freeDay) {
                    foreach ($freeDay['slots'] as $freeSlot) {
                        if (!empty($freeSlot['available'])) {
                            $selectedSlot = (string)$freeSlot['id'];
                            break 2;
                        }
                    }
                }
            }
        } elseif ($selectedMethod === '' || !isset($shippingOptions['methods'][$selectedMethod])) {
            $selectedMethod = isset($shippingOptions['methods']['post']) ? 'post' : (string)array_key_first($shippingOptions['methods']);
        }
        $selectedShippingOption = $shippingOptions['methods'][$selectedMethod];
        $shippingFee = max(0, (int)($selectedShippingOption['fee'] ?? 0));
        $selectedCalcMode = strtolower(trim((string)($selectedShippingOption['calc']['calc_mode'] ?? '')));
        $shippingFeeInvalid = ($selectedMethod === 'post' && $shippingFee <= 0 && $selectedCalcMode !== 'free');
        $_SESSION['checkout_shipping'] = [
            'method' => $selectedMethod,
            'slot' => $selectedSlot,
            'order_id' => ($editOrderId > 0 ? $editOrderId : null),
        ];
    }

    // محاسبه‌ی «پرداخت در محل» برای نمایش در خلاصه
    $payOnDeliveryTotal = 0;
    if ($shippingFee === 0 && !in_array($selectedMethod, ['post', 'in_person'], true) && $selectedCalcMode !== 'free') {
        $payOnDeliveryTotal = $totalFinal;
    }
}

$grandTotal = $totalFinal + $shippingFee;
$freeShippingProgress = null;
if ($hasDeliveryAddress && $selectedMethod !== '' && $shippingFee > 0 && !$autoFreeShipping) {
    try {
        $progressStmt = $db->query("SELECT threshold, methods_json FROM shipping_free_rules WHERE is_active=1 AND rule_type='amount' ORDER BY threshold ASC, sort_order ASC");
        foreach ($progressStmt->fetchAll(PDO::FETCH_ASSOC) as $rule) {
            $ruleMethods = json_decode((string)($rule['methods_json'] ?? '["all"]'), true);
            if (!is_array($ruleMethods)) $ruleMethods = ['all'];
            $threshold = max(0, (int)$rule['threshold']);
            if ($threshold > $totalFinal && (in_array('all',$ruleMethods,true) || in_array($selectedMethod,$ruleMethods,true))) {
                $freeShippingProgress = ['threshold'=>$threshold,'remaining'=>$threshold-$totalFinal,
                    'percent'=>$threshold>0 ? min(100,(int)floor(($totalFinal/$threshold)*100)) : 0];
                break;
            }
        }
    } catch (Throwable $ignored) { $freeShippingProgress = null; }
}

$pageTitle = $editOrderId > 0 ? 'ویرایش سفارش | رابطی' : 'سبد سفارش و پرداخت | رابطی';
ob_start();
?>

<?php if (isset($_GET['expired_order']) && $_GET['expired_order'] === '1'): ?>
    <div class="form-alert success" style="display:block; margin:16px; background:#ecfdf5; padding:12px; border-radius:8px; color:#065f46;">
        مهلت پرداخت سفارش قبلی تمام شده است؛ اقلام فعال آن به سبد خرید بازگردانده شده‌اند. موجودی باید دوباره بررسی شود.
    </div>
<?php endif; ?>

<?php if (isset($_GET['order_cancelled']) && $_GET['order_cancelled'] === '1'): ?>
    <div class="form-alert success" style="display:block; margin:16px; background:#ecfdf5; padding:12px; border-radius:8px; color:#065f46;">
        سفارش لغو شد و رزرو موجودی آزاد گردید. اقلام سفارش به سبد خرید بازنگشته‌اند.
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="form-alert error" style="display:block; margin:16px; background:#fee2e2; padding:12px; border-radius:8px; color:#991b1b;">
        ⚠️ <?= $h($error) ?>
    </div>
<?php endif; ?>

<?php if (!$items): ?>
    <div class="empty-state" style="text-align:center; padding:80px 20px;">
        <div style="font-size:56px;">🛒</div>
        <?php if ($editOrderId > 0): ?>
            <h2>اقلام این سفارش حذف شده‌اند</h2>
            <p class="muted" style="color:#6b7280;">برای حفظ سفارش و فاکتور قبلی، از این صفحه سفارش جدید ساخته نمی‌شود.</p>
            <a href="/account-orders" class="btn btn-primary" style="margin-top:16px;">بازگشت به سفارش‌ها</a>
        <?php else: ?>
            <h2>سبد سفارش شما خالی است</h2>
            <p class="muted" style="color:#6b7280;">از محصولات ما دیدن کنید.</p>
            <a href="/products" class="btn btn-primary" style="margin-top:16px;">مشاهده محصولات</a>
        <?php endif; ?>
    </div>
<?php else: ?>

    <div class="cart-merged-container">

        <!-- ═══════ ستون راست ═══════ -->
        <div class="cart-merged-main">

            <div class="cart-section-header">
                <h2><?= $editOrderId > 0 ? 'ویرایش سفارش شماره ' . $h($editOrder['order_number']) : 'سبد سفارش' ?></h2>
                <span class="cart-qty-badge" id="cart-qty-badge"><?= $h($totalQtyDisplay) ?></span>

            </div>

            <!-- ─── اقلام سبد ─── -->
            <?php foreach ($items as $it): ?>
                <?php
                $qty             = (int)$it['qty'];
                $moq             = max(1, (int)$it['base_moq']);
                $stock           = (int)$it['stock'];
                $unit            = $it['unit_label'];
                $unitPrice       = $it['unit_price'];
                $basePrice       = $it['base_price'];
                $lineTotal       = (float)$it['line_total'];
                $lineDiscount    = (float)$it['line_discount'];
                $nextTier        = $it['next_tier'];
                $hasNextTier     = is_array($nextTier) && isset($nextTier['min_qty']);
                $remainingToNext = $hasNextTier ? max(0, (int)$nextTier['min_qty'] - $qty) : 0;
                ?>
                <article class="cart-item" data-cart-item="<?= (int)$it['id'] ?>"
                    data-qty="<?= $qty ?>"
                    data-unit-label="<?= $h($unit) ?>"
                    data-line-total="<?= (float)$lineTotal ?>"
                    data-line-discount="<?= (float)$lineDiscount ?>"
                    data-unit-price="<?= (float)$unitPrice ?>"
                    data-base-unit-price="<?= (float)$basePrice ?>"
                    data-discount-percent="<?= (float)$it['discount_percent'] ?>"
                    data-discount-source="<?= $h((string)$it['discount_source']) ?>">
                    <a href="/product/<?= $h($it['slug']) ?>" class="cart-item-img">
                        <?php if (!empty($it['img'])): ?>
                            <img src="<?= $h($it['img']) ?>" alt="<?= $h($it['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <span>🧦</span>
                        <?php endif; ?>
                    </a>

                    <div class="cart-item-info">
                        <h3><a href="/product/<?= $h($it['slug']) ?>"><?= $h($it['name']) ?></a></h3>

                        <span class="card-attr">
                            کد <?= $h($it['code']) ?> · حداقل <?= $numFa($moq) ?> <?= $h($unit) ?>
                        </span>

                        <div class="cart-item-price">
                            <?php if ($unitPrice > 0): ?>
                                <b data-unit-price-display><?= $moneyFa((float)$unitPrice) ?></b>
                                <?php if ($it['discount_percent'] > 0): ?>
                                    <small style="display:block;margin-top:4px;color:#27ae60;">
                                        <?= $numFa((float)$it['discount_percent']) ?>٪
                                        <?= $it['discount_source'] === 'group' ? 'تخفیف سطح' : 'تخفیف پلکانی' ?>
                                        اعمال شد
                                    </small>
                                <?php else: ?>
                                    <small>قیمت همکاری</small>
                                <?php endif; ?>
                            <?php else: ?>
                                <b class="cart-no-price">قیمت نیاز به استعلام دارد</b>
                            <?php endif; ?>
                        </div>

                        <?php if ($basePrice > 0 && $unitPrice > 0 && $unitPrice < $basePrice): ?>
                            <div style="font-size:.78rem;margin-top:4px;opacity:.75;">
                                قیمت پایه: <span style="text-decoration:line-through;"><?= $moneyFa((float)$basePrice) ?></span>
                            </div>
                        <?php endif; ?>

                        <span class="stock <?= $stock >= $qty ? 'in' : 'out' ?>">
                            <?= $stock >= $qty ? '● موجود در انبار' : '⚠ موجودی انبار فقط ' . $numFa($stock) . ' ' . $h($unit) ?>
                        </span>

                        <?php if ($hasNextTier && $remainingToNext > 0 && $it['discount_source'] !== 'group'): ?>
                            <div class="cart-tier-hint" style="margin-top:8px;font-size:.78rem;line-height:1.8;">
                                فقط <strong><?= $numFa($remainingToNext) ?></strong> <?= $h($unit) ?> دیگر اضافه کنید تا
                                قیمت هر <?= $h($unit) ?> به <strong><?= $moneyFa((float)$nextTier['price']) ?></strong> برسد.
                            </div>
                        <?php elseif ($it['discount_percent'] > 0): ?>
                            <div class="cart-tier-hint" style="margin-top:8px;font-size:.78rem;">
                                🎉 تخفیف <strong><?= $numFa((float)$it['discount_percent']) ?>٪</strong>
                                برای این تعداد فعال است.
                            </div>
                        <?php endif; ?>

                        <?php if ($it['issue']): ?>
                            <div class="cart-item-warn" style="display:block;">⚠️ <?= $h($it['issue']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="cart-item-side">
                        <div class="stepper"
                            data-item="<?= (int)$it['id'] ?>"
                            data-min="<?= $moq ?>"
                            data-max="<?= $editOrderId > 0 ? $stock : max($stock, $moq) ?>"
                            data-unit="<?= $h($unit) ?>">
                            <button type="button" class="step plus" aria-label="افزایش تعداد">+</button>
                            <input type="text" inputmode="numeric" class="step-num step-input" value="<?= $numFa($qty) ?>" aria-label="تعداد">
                            <button type="button" class="step minus" aria-label="کاهش تعداد">−</button>
                        </div>

                        <div class="cart-line-total">
                            <small>جمع</small>
                            <b data-line-total-display><?= $moneyFa($lineTotal) ?></b>
                            <small data-line-discount-display style="display:<?= $lineDiscount > 0 ? 'block' : 'none' ?>;margin-top:3px;">
                                <?= $lineDiscount > 0 ? $moneyFa($lineDiscount) . ' صرفه‌جویی' : '' ?>
                            </small>
                        </div>

                        <form method="post" class="cart-remove-form" onsubmit="return confirm('این قلم حذف شود؟');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="do" value="remove">
                            <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                            <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>
                            <button type="submit" class="cart-remove">🗑 حذف</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>

            <!-- ─── اطلاعات ارسال ─── -->
            <div class="cart-section-box" id="shipping">
                <h3 class="cart-section-title">اطلاعات ارسال</h3>
                <?php if ($editOrderId > 0): ?><p class="muted">با تغییر آدرس یا اقلام، هزینه ارسال بر اساس مقصد و وزن سفارش دوباره محاسبه می‌شود.</p><?php endif; ?>

                <?php if ($selectedAddress): ?>
                    <div class="selected-address-display address-current-card">
                        <div class="address-current-icon" aria-hidden="true">📍</div>
                        <div class="address-current-content">
                            <div class="address-current-heading">
                                <strong><?= $selectedMethod === 'in_person' ? 'تحویل حضوری از فروشگاه' : $h($selectedAddress['label']) ?></strong>
                                <span class="address-current-badge"><?= $selectedMethod === 'in_person' ? 'بدون ارسال به آدرس منزل' : 'آدرس انتخاب‌شده' ?></span>
                            </div>
                            <?php if ($selectedMethod === 'in_person'): ?>
                                <p>آدرس ثبت‌شده منزل در این سفارش استفاده نمی‌شود؛ نشانی فروشگاه زیر گزینه تحویل حضوری نمایش داده شده است.</p>
                            <?php else: ?>
                                <p><?= $h($selectedAddress['province']) ?>، <?= $h($selectedAddress['city']) ?> — <?= $h($selectedAddress['address']) ?></p>
                                <?php if (!empty($selectedAddress['postal_code'])): ?><small>کد پستی: <?= $h($selectedAddress['postal_code']) ?></small><?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="address-change-button" data-address-dialog-open>
                            <span aria-hidden="true">⌖</span> <?= $selectedMethod === 'in_person' ? 'انتخاب آدرس برای ارسال' : 'تغییر آدرس' ?>
                        </button>
                    </div>

                    <dialog class="address-picker-dialog" id="addressPickerDialog" aria-labelledby="addressPickerTitle">
                        <div class="address-picker-head">
                            <div>
                                <span class="address-picker-eyebrow">RABETI · DELIVERY</span>
                                <h3 id="addressPickerTitle">انتخاب آدرس ارسال</h3>
                                <p>آدرسی را که سفارش باید به آن ارسال شود انتخاب کنید.</p>
                            </div>
                            <button type="button" class="address-picker-close" data-address-dialog-close aria-label="بستن">×</button>
                        </div>
                        <div class="address-picker-list">
                            <?php foreach ($addresses as $a): ?>
                                <form method="post" class="address-picker-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="do" value="pick_address">
                                    <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>
                                    <input type="hidden" name="address_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="address-picker-option <?= (int)$a['id'] === (int)$selectedAddressId ? 'is-selected' : '' ?>">
                                        <span class="address-picker-pin" aria-hidden="true">⌖</span>
                                        <span class="address-picker-copy">
                                            <strong><?= $h($a['label']) ?></strong>
                                            <span><?= $h($a['province']) ?>، <?= $h($a['city']) ?></span>
                                            <small><?= $h($a['address']) ?></small>
                                        </span>
                                        <span class="address-picker-check" aria-hidden="true"><?= (int)$a['id'] === (int)$selectedAddressId ? '✓' : '' ?></span>
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                        <div class="address-picker-footer">
                            <button type="button" class="address-picker-add" data-address-add>＋ افزودن آدرس جدید</button>
                            <button type="button" class="address-picker-cancel" data-address-dialog-close>بازگشت</button>
                        </div>
                    </dialog>
                <?php endif; ?>

                <details id="new-address" <?= $selectedAddress ? '' : 'open' ?> class="addr-new-details">
                    <summary><?= $selectedAddress ? '+ افزودن آدرس جدید' : 'ثبت آدرس' ?></summary>
                    <form method="post" class="co-form" id="addrForm" style="margin-top:12px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="do" value="add_address">
                        <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>

                        <div class="form-row">
                            <div class="form-field">
                                <label>نام / فروشگاه *</label>
                                <input type="text" name="label" required value="<?= $h($_POST['label'] ?? '') ?>">
                            </div>
                            <div class="form-field">
                                <label>موبایل گیرنده *</label>
                                <input type="tel" name="receiver_mobile" dir="ltr" required placeholder="09xxxxxxxxx" value="<?= $h($_POST['receiver_mobile'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-field">
                                <label>استان *</label>
                                <select name="province" id="provinceSelect" required>
                                    <option value="">— انتخاب —</option>
                                    <?php foreach ($provincesList as $pn => $cities): ?>
                                        <option value="<?= $h($pn) ?>" data-cities="<?= $h(implode('|', $cities)) ?>"><?= $h($pn) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-field">
                                <label>شهر *</label>
                                <select name="city" id="citySelect" required disabled>
                                    <option value="">— ابتدا استان —</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-field">
                                <label>نشانی کامل *</label>
                                <textarea name="address" rows="2" required placeholder="خیابان، کوچه، پلاک..."><?= $h($_POST['address'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-field">
                                <label>کد پستی</label>
                                <input type="text" name="postal_code" dir="ltr" maxlength="10" placeholder="۱۰ رقم">
                            </div>
                            <div class="form-field">
                                <label>پلاک / واحد</label>
                                <div style="display:flex; gap:6px;">
                                    <input type="text" name="plate_no" dir="ltr" placeholder="پلاک">
                                    <input type="text" name="unit_no" dir="ltr" placeholder="واحد">
                                </div>
                            </div>
                        </div>

                        <label style="display:block; margin:8px 0; font-size:12px;">
                            <input type="checkbox" name="is_default" checked> پیش‌فرض
                        </label>

                        <button type="submit" class="btn btn-primary">ذخیره آدرس</button>
                    </form>
                </details>
            </div>

            <!-- ─── روش پرداخت / ارسال ─── -->
            <?php if (($hasDeliveryAddress || !$addresses || ($selectedAddress && $selectedMethod === 'in_person')) && !empty($shippingOptions['methods'])): ?>
                <div class="free-shipping-auto-note" id="free-shipping-auto-note" style="<?= $autoFreeShipping ? '' : 'display:none;' ?>">
                    <strong>ارسال سفارش شما رایگان شد.</strong>
                    <span>روش ارسال متناسب با مقصد توسط رابطی انتخاب می‌شود؛ نیازی به انتخاب شرکت حمل ندارید. برای پست، تیپاکس و باربری، تحویل مرسوله به شرکت حمل حداکثر تا ۷۲ ساعت کاری پس از تأیید سفارش انجام می‌شود.</span>
                </div>
                <div class="cart-section-box" id="shipping-method-panel" style="<?= $autoFreeShipping ? 'display:none;' : '' ?>">
                    <?php if (!$hasDeliveryAddress && !$selectedAddress): ?>
                        <p class="pickup-no-address-note">برای تحویل حضوری نیازی به ثبت آدرس گیرنده نیست؛ نشانی فروشگاه زیر گزینه تحویل حضوری نمایش داده می‌شود.</p>
                    <?php endif; ?>
                    <h3 class="cart-section-title">روش ارسال و تحویل</h3>
                    <div class="payment-options">
                        <?php foreach ($shippingOptions['methods'] as $mKey => $m):
                            $isActive    = ($selectedMethod === $mKey);
                            $feeAmount   = (int)$m['fee'];
                            $isPost      = ($mKey === 'post');
                            $isPickup    = ($mKey === 'in_person');
                            $isFreeReal  = ((int)$m['fee'] === 0 && strtolower((string)($m['calc']['calc_mode'] ?? '')) === 'free');
                            $isUnknownPostFee = ($mKey === 'post' && (int)$m['fee'] <= 0 && !$isFreeReal);
                            $isPayOnDelivery = ($feeAmount === 0 && !$isPost && !$isFreeReal && !$isPickup);
                        ?>
                            <label class="payment-card <?= $isActive ? 'active' : '' ?>">
                                <input type="radio" name="shipping_method_ui" value="<?= $h($mKey) ?>"
                                    data-fee="<?= (int)$m['fee'] ?>"
                                    data-calc-mode="<?= $h((string)($m['calc']['calc_mode'] ?? '')) ?>"
                                    data-has-days="<?= !empty($m['days']) ? '1' : '0' ?>"
                                    <?= $isActive ? 'checked' : '' ?>>
                                <div class="payment-info">
                                    <strong>
                                        <?= $h($m['label']) ?>
                                        <span data-fee-label>
                                            <?php if ($isFreeReal): ?>
                                                <span style="color:#166534;">— رایگان 🎁</span>
                                            <?php elseif ($isUnknownPostFee): ?>
                                                <span style="color:#b91c1c;">— تعرفه نامشخص</span>
                                            <?php elseif ($isPickup): ?>
                                                <span class="pay-on-delivery-badge">بدون هزینه ارسال</span>
                                            <?php elseif ($isPayOnDelivery): ?>
                                                <span class="pay-on-delivery-badge">پرداخت در محل</span>
                                            <?php else: ?>
                                                — <?= $moneyFa($feeAmount) ?>
                                            <?php endif; ?>
                                        </span>
                                    </strong>
                                    <span><?= $h(trim((string)($m['estimate'] ?? '')) !== '' ? $m['estimate'] : (!empty($m['days']) ? 'انتخاب تاریخ و بازه' : '—')) ?></span>
                                </div>
                            </label>

                            <?php if ($mKey === 'in_person' && !empty($m['pickup_address'])): ?>
                                <div class="pickup-store-address" style="<?= $isActive ? '' : 'display:none;' ?>">
                                    <strong>نشانی فروشگاه برای تحویل حضوری</strong>
                                    <span><?= $h($m['pickup_address']) ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($m['days'])): ?>
                                <div class="ship-days-box" data-method="<?= $h($mKey) ?>" style="display:<?= $isActive ? 'block' : 'none' ?>; margin:12px 0 16px;">
                                    <div class="days-grid">
                                        <?php foreach ($m['days'] as $dayIdx => $day): ?>
                                            <div class="day-col" data-day-idx="<?= $dayIdx ?>">
                                                <div class="day-title"><?= $h($day['label']) ?></div>
                                                <div class="day-slots">
                                                    <?php foreach ($day['slots'] as $slot): ?>
                                                        <label class="slot-chip <?= !$slot['available'] ? 'is-full' : '' ?>">
                                                            <input type="radio" name="shipping_slot_ui" value="<?= $h($slot['id']) ?>"
                                                                <?= !$slot['available'] ? 'disabled' : '' ?>
                                                                <?= ($selectedSlot === $slot['id']) ? 'checked' : '' ?>>
                                                            <span><?= $h($slot['label']) ?></span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>

        <!-- ═══════ ستون چپ (Sticky) ═══════ -->
        <div class="cart-merged-sidebar" id="summary">
            <div class="summary-card">
                <h3>خلاصه سفارش</h3>

                <div class="summary-row">
                    <span>جمع کالاها</span>
                    <span id="summary-total-items"><?= $moneyFa($totalFinal) ?></span>
                </div>

                <div class="summary-row" id="summary-discount-row"
                    style="color:#16a34a;display:<?= $totalDiscount > 0 ? '' : 'none' ?>;">
                    <span>تخفیف شما</span>
                    <span id="summary-total-discount"><?= $moneyFa($totalDiscount) ?></span>
                </div>

                <div class="summary-row">
                    <span>هزینه ارسال</span>
                    <span id="shipping-fee-display">
                        <?php if ($shippingFeeInvalid): ?>
                            <span style="color:#b91c1c;">تعرفه ارسال محاسبه نشده</span>
                        <?php elseif ($selectedMethod === 'in_person'): ?>
                            <span>بدون هزینه — تحویل حضوری</span>
                        <?php elseif ($selectedCalcMode === 'free'): ?>
                            <span style="color:#166534;">رایگان 🎁</span>
                        <?php elseif ($shippingFee > 0): ?>
                            <?= $moneyFa($shippingFee) ?>
                        <?php else: ?>
                            <span class="pay-on-delivery-badge">پرداخت در محل</span>
                        <?php endif; ?>
                    </span>
                </div>

                <div class="free-shipping-progress" id="free-shipping-progress" style="<?= $freeShippingProgress ? '' : 'display:none;' ?>">
                    <div class="free-shipping-progress__text" id="free-shipping-progress-text"><?php if ($freeShippingProgress): ?>فقط <strong><?= $moneyFa($freeShippingProgress['remaining']) ?></strong> تا فعال‌شدن ارسال رایگان<?php endif; ?></div>
                    <div class="free-shipping-progress__track"><span id="free-shipping-progress-bar" style="width:<?= (int)($freeShippingProgress['percent'] ?? 0) ?>%"></span></div>
                </div>

                <div class="summary-divider"></div>

                <div class="summary-total">
                    <span>مبلغ قابل پرداخت</span>
                    <strong id="grand-total-display"><?= $moneyFa($grandTotal) ?></strong>
                </div>

                <?php
                $itemIssue = false;
                foreach ($items as $_it) {
                    if (!empty($_it['issue'])) {
                        $itemIssue = true;
                        break;
                    }
                }
                $hasNonPairIssue = $itemIssue || $shippingFeeInvalid;

                $alertMessage = '';
                $alertIsError = false;
                if ($shippingFeeInvalid) {
                    $alertMessage = 'تعرفه ارسال پستی برای این آدرس مشخص نیست. تنظیمات روش ارسال را بررسی کنید.';
                    $alertIsError = true;
                } elseif ($pairViolated) {
                    $alertMessage = $cartMinimumIssue;
                    $alertIsError = true;
                } elseif ($itemIssue) {
                    $alertMessage = 'برخی اقلام نیاز به اصلاح دارند.';
                    $alertIsError = true;
                }
                ?>

                <div class="form-alert error" id="cart-issue-alert"
                    data-has-non-pair-issue="<?= $hasNonPairIssue ? '1' : '0' ?>"
                    style="display:<?= $alertIsError ? 'block' : 'none' ?>; font-size:12px; margin-top:8px;">
                    ⚠️ <?= $h($alertMessage) ?>
                </div>

                <form method="post" id="placeOrderForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="<?= $editOrderId > 0 ? 'save_edit_order' : 'place_order' ?>">
                    <?php if ($editOrderId > 0): ?><input type="hidden" name="edit_order_id" value="<?= $editOrderId ?>"><?php endif; ?>
                    <input type="hidden" name="address_id" id="input-address-id" value="<?= $selectedAddressId ?>">
                    <input type="hidden" name="shipping_method" id="input-shipping-method" value="<?= $h($selectedMethod) ?>">
                    <input type="hidden" name="shipping_slot" id="input-shipping-slot" value="<?= $h($selectedSlot) ?>">
                    <input type="hidden" id="input-shipping-fee" value="<?= $shippingFee ?>">
                    <input type="hidden" name="receiver_name" value="<?= $h($_POST['receiver_name'] ?? '') ?>">
                    <input type="hidden" name="receiver_mobile" value="<?= $h($_POST['receiver_mobile'] ?? '') ?>">
                    <button type="submit" class="checkout-btn" id="checkout-btn"
                        <?= $alertIsError ? 'disabled' : '' ?>>
                        <?= $editOrderId > 0 ? 'ثبت تغییرات همین سفارش' : 'ثبت نهایی سفارش' ?>
                    </button>
                </form>

                <p class="checkout-disclaimer">
                    قیمت نهایی بر اساس موجودی و تخفیف پلکانی تأیید می‌شود.
                </p>
            </div>
        </div>

    </div>

    <style>
      .free-shipping-progress{margin:4px 0 14px;padding:11px 12px;border:1px solid #d1fae5;border-radius:12px;background:linear-gradient(135deg,#f0fdf4 0%,#f8fffb 100%)}
      .free-shipping-auto-note{display:flex;flex-direction:column;gap:4px;margin:12px 0;padding:13px 15px;border:1px solid #cfe8d8;border-radius:13px;background:#f3fbf5;color:#1f5135;font-size:12px;line-height:1.9}
      .free-shipping-auto-note strong{font-size:13px}
      .pickup-store-address{display:flex;flex-direction:column;gap:4px;margin:8px 0 14px;padding:12px 14px;border:1px solid #eadfc8;border-radius:12px;background:#fffaf0;color:#6b5630;font-size:12px;line-height:1.9}
      .pickup-store-address strong{font-size:11px}
      .pickup-no-address-note{margin:0 0 10px;padding:9px 12px;border-radius:10px;background:#f8f6f1;color:#756348;font-size:11px;line-height:1.8}
      .address-current-card{display:flex;align-items:center;gap:13px;padding:15px;border:1px solid #e4e9ef;border-radius:16px;background:linear-gradient(135deg,#fff 0%,#f8fafc 100%);box-shadow:0 8px 22px rgba(15,23,42,.045)}
      .address-current-icon{display:grid;place-items:center;flex:0 0 42px;width:42px;height:42px;border-radius:13px;background:#edf4f4;color:#176b69;font-size:21px}
      .address-current-content{min-width:0;flex:1}
      .address-current-heading{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
      .address-current-heading strong{font-size:13px;color:#243746}
      .address-current-badge{padding:3px 8px;border-radius:99px;background:#edf7f3;color:#23704d;font-size:10px;font-weight:700}
      .address-current-content p{margin:5px 0 0;color:#64748b;font-size:12px;line-height:1.9;overflow-wrap:anywhere}
      .address-current-content small{display:block;margin-top:3px;color:#94a3b8;font-size:10px}
      .address-change-button{flex:0 0 auto;display:inline-flex;align-items:center;gap:6px;padding:9px 12px;border:1px solid #d8c49b;border-radius:11px;background:#fff;color:#775b27;font:inherit;font-size:11px;font-weight:800;cursor:pointer;transition:.18s}
      .address-change-button:hover{background:#fbf6eb;border-color:#b99a5c;transform:translateY(-1px)}
      .address-picker-dialog{width:min(560px,calc(100% - 28px));max-width:560px;max-height:min(82vh,760px);padding:0;border:1px solid #e5e9ef;border-radius:20px;background:#fff;color:#263746;box-shadow:0 24px 80px rgba(15,23,42,.24)}
      .address-picker-dialog::backdrop{background:rgba(13,27,40,.52);backdrop-filter:blur(3px)}
      .address-picker-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:20px 20px 14px;border-bottom:1px solid #eef1f4}
      .address-picker-eyebrow{font-size:9px;letter-spacing:1.6px;color:#b18b4e;font-weight:900}
      .address-picker-head h3{margin:5px 0;font-size:17px;font-weight:900}
      .address-picker-head p{margin:0;color:#82909b;font-size:11px;line-height:1.8}
      .address-picker-close{width:34px;height:34px;border:0;border-radius:10px;background:#f3f5f7;color:#52616b;font-size:23px;cursor:pointer}
      .address-picker-list{display:grid;gap:9px;padding:15px 20px;max-height:52vh;overflow:auto}
      .address-picker-form{margin:0}
      .address-picker-option{display:flex;align-items:center;gap:11px;width:100%;padding:12px;border:1px solid #e7ebef;border-radius:13px;background:#fff;text-align:right;cursor:pointer;transition:.18s}
      .address-picker-option:hover{border-color:#c8b17f;background:#fdfbf6}
      .address-picker-option.is-selected{border-color:#b99a5c;background:#fbf7ed;box-shadow:inset 0 0 0 1px rgba(185,154,92,.14)}
      .address-picker-pin{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;border-radius:11px;background:#f0f4f4;color:#216b69;font-size:18px}
      .address-picker-copy{display:grid;gap:3px;min-width:0;flex:1}
      .address-picker-copy strong{font-size:12px;color:#263746}
      .address-picker-copy span{font-size:11px;color:#687986}
      .address-picker-copy small{font-size:10px;line-height:1.7;color:#94a0a9;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
      .address-picker-check{display:grid;place-items:center;flex:0 0 24px;width:24px;height:24px;border-radius:50%;background:#e8f4ec;color:#247348;font-weight:900}
      .address-picker-footer{display:flex;justify-content:space-between;gap:10px;padding:13px 20px 18px;border-top:1px solid #eef1f4}
      .address-picker-add,.address-picker-cancel{padding:10px 13px;border-radius:10px;font:inherit;font-size:11px;font-weight:800;cursor:pointer}
      .address-picker-add{border:1px solid #b99a5c;background:#172d43;color:#f5e5bd}
      .address-picker-cancel{border:1px solid #e1e6eb;background:#fff;color:#667580}
      @media(max-width:600px){.address-current-card{align-items:flex-start;flex-wrap:wrap}.address-current-content{width:calc(100% - 60px)}.address-change-button{margin-right:55px}.address-picker-head{padding:16px 15px 12px}.address-picker-list{padding:12px 15px}.address-picker-footer{padding:12px 15px 15px}}

      .free-shipping-progress__text{color:#166534;font-size:11.5px;line-height:1.8;font-weight:600}
      .free-shipping-progress__text strong{font-weight:800}
      .free-shipping-progress__track{height:6px;margin-top:8px;overflow:hidden;border-radius:999px;background:#dcefe3}
      .free-shipping-progress__track span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#34d399,#059669);transition:width .25s ease}
      .payment-card{transition:border-color .18s ease,background .18s ease,box-shadow .18s ease}
      .payment-card.active{box-shadow:0 0 0 2px rgba(22,163,74,.07)}
      .stepper.is-saving{opacity:.68;pointer-events:none}
      .summary-card{box-shadow:0 8px 28px rgba(15,23,42,.045)}
      /* Use the available viewport instead of inheriting a narrow content column. */
      .cart-merged-container{position:relative;left:50%;transform:translateX(-50%);max-width:1440px;margin:18px auto 36px;display:grid;grid-template-columns:minmax(0,1fr) minmax(290px,360px);gap:22px;align-items:start;box-sizing:border-box}
      .cart-merged-main,.cart-merged-sidebar{width:100%;min-width:0;max-width:none;box-sizing:border-box}
      .cart-merged-main{padding:22px}
      .cart-merged-sidebar{position:sticky;top:18px}
      .cart-item,.cart-section-box{width:100%;max-width:none;min-width:0;box-sizing:border-box}
      @media(max-width:900px){.cart-merged-container{width:calc(100vw - 24px);grid-template-columns:minmax(0,1fr);gap:14px;margin:12px auto 24px}.cart-merged-main{padding:14px}.cart-merged-sidebar{position:static;order:2}.summary-card{border-radius:14px}}
      @media(max-width:420px){.cart-merged-container{width:calc(100vw - 16px)}.cart-merged-main{padding:10px}.cart-section-box{padding:12px}.cart-item{padding:12px}}
    </style>
    <script>
        /* ⭐ baseTotal و toFa در scope سراسری تا recomputeSummary به آن‌ها دسترسی داشته باشد */
        let baseTotal = <?= (int)$totalFinal ?>;
        window.toFa = n => Number(n).toLocaleString('fa-IR');

        (function() {
            'use strict';

            /* ─── انتخاب‌گر حرفه‌ای آدرس ─── */
            const addressDialog = document.getElementById('addressPickerDialog');
            const addressOpen = document.querySelector('[data-address-dialog-open]');
            if (addressDialog && addressOpen && typeof addressDialog.showModal === 'function') {
                addressOpen.addEventListener('click', () => addressDialog.showModal());
                addressDialog.querySelectorAll('[data-address-dialog-close]').forEach(button => {
                    button.addEventListener('click', () => addressDialog.close());
                });
                addressDialog.addEventListener('click', event => {
                    if (event.target === addressDialog) addressDialog.close();
                });
                const addAddressButton = addressDialog.querySelector('[data-address-add]');
                addAddressButton?.addEventListener('click', () => {
                    addressDialog.close();
                    const newAddress = document.getElementById('new-address');
                    if (newAddress) {
                        newAddress.open = true;
                        newAddress.scrollIntoView({behavior: 'smooth', block: 'center'});
                    }
                });
            }

            /* ─── استان/شهر ─── */
            /* ─── استان/شهر ─── */
            const provSel = document.getElementById('provinceSelect');
            const citySel = document.getElementById('citySelect');
            if (provSel && citySel) {
                provSel.addEventListener('change', function() {
                    const cities = (this.selectedOptions[0]?.dataset.cities || '').split('|').filter(Boolean);
                    citySel.innerHTML = '<option value="">— انتخاب —</option>';
                    cities.forEach(c => {
                        const o = document.createElement('option');
                        o.value = c;
                        o.textContent = c;
                        citySel.appendChild(o);
                    });
                    citySel.disabled = !cities.length;
                });
            }

            /* ─── هزینه ارسال داینامیک ─── */
            const feeDisplay = document.getElementById('shipping-fee-display');
            const totalDisplay = document.getElementById('grand-total-display');
            const inputFee = document.getElementById('input-shipping-fee');
            const inputMethod = document.getElementById('input-shipping-method');
            const inputSlot = document.getElementById('input-shipping-slot');

            let shippingSaveSequence = 0;
            function saveShipping(method, slot) {
                const sequence = ++shippingSaveSequence;
                const fd = new FormData();
                fd.append('do', 'save_shipping');
                fd.append('method', method);
                fd.append('slot', slot);
                const editOrderInput = document.querySelector('#placeOrderForm input[name="edit_order_id"]');
                if (editOrderInput) fd.append('edit_order_id', editOrderInput.value);
                fetch('/cart', {
                    method: 'POST',
                    body: fd,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': (document.querySelector('meta[name="csrf-token"]') || {}).content || ''
                    }
                }).then(response => response.json().catch(() => null)).then(data => {
                    if (sequence !== shippingSaveSequence) return;
                    if (!data || data.ok === false) {
                        console.warn('save_shipping rejected:', data?.error || 'invalid response');
                    }
                }).catch(err => console.warn('save_shipping failed:', err));
            }

            function updateFeeUI(method, fee, hasDays) {
                // روزها
                document.querySelectorAll('.ship-days-box').forEach(box => {
                    box.style.display = box.dataset.method === method ? 'block' : 'none';
                });
                const pickupAddress = document.querySelector('.pickup-store-address');
                if (pickupAddress) pickupAddress.style.display = method === 'in_person' ? 'flex' : 'none';
                // نمایش هزینه
                const selectedMethodRadio = document.querySelector('input[name="shipping_method_ui"]:checked');
                const isFreeMethod = selectedMethodRadio && selectedMethodRadio.dataset.calcMode === 'free';
                if (fee > 0) {
                    feeDisplay.textContent = window.toFa(fee) + ' تومان';
                } else if (method === 'in_person') {
                    feeDisplay.textContent = 'بدون هزینه — تحویل حضوری';
                } else if (isFreeMethod) {
                    feeDisplay.textContent = 'رایگان 🎁';
                } else if (method === 'post') {
                    feeDisplay.textContent = 'تعرفه ارسال محاسبه نشده';
                } else {
                    feeDisplay.innerHTML = '<span class="pay-on-delivery-badge">پرداخت در محل</span>';
                }
                totalDisplay.textContent = window.toFa(baseTotal + fee) + ' تومان';
                inputFee.value = fee;
                inputMethod.value = method;

                if (!hasDays) {
                    inputSlot.value = '';
                    document.querySelectorAll('input[name="shipping_slot_ui"]').forEach(s => s.checked = false);
                }
            }

            document.querySelectorAll('input[name="shipping_method_ui"]').forEach(r => {
                r.addEventListener('change', function() {
                    const fee = parseInt(this.dataset.fee) || 0;
                    const method = this.value;
                    const hasDays = this.dataset.hasDays === '1';
                    if (inputMethod.value !== method) {
                        inputSlot.value = '';
                        document.querySelectorAll('input[name="shipping_slot_ui"]').forEach(slot => slot.checked = false);
                    }

                    updateFeeUI(method, fee, hasDays);

                    document.querySelectorAll('.payment-card').forEach(c => c.classList.remove('active'));
                    this.closest('.payment-card').classList.add('active');

                    saveShipping(method, inputSlot.value);
                });
            });

            document.querySelectorAll('input[name="shipping_slot_ui"]').forEach(s => {
                s.addEventListener('change', function() {
                    inputSlot.value = this.value;
                    saveShipping(inputMethod.value, this.value);
                });
            });

            /* ─── اعتبارسنجی قبل از ثبت ─── */
            const form = document.getElementById('placeOrderForm');
            if (form) {
                form.addEventListener('submit', function(e) {
                    const method = inputMethod.value;
                    const selectedRadio = document.querySelector('input[name="shipping_method_ui"]:checked');
                    if (!method) {
                        e.preventDefault();
                        alert('لطفاً روش ارسال را انتخاب کنید.');
                        return;
                    }
                    if (selectedRadio && selectedRadio.dataset.hasDays === '1' && !inputSlot.value) {
                        e.preventDefault();
                        alert('لطفاً تاریخ و بازه ارسال را انتخاب کنید.');
                    }
                });
            }

            /* ─── Stepper (بدون تغییر) ─── */
            function faToEn(value) {
                return String(value).replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
                    .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[^\d]/g, '');
            }

            function enToFa(value) {
                return String(value).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹' [d]);
            }

            function readQty(input) {
                return parseInt(faToEn(input.value), 10) || 0;
            }

            function writeQty(input, val) {
                input.value = enToFa(val);
            }

            function updateFreeShippingProgress(shipping) {
                const wrap = document.getElementById('free-shipping-progress');
                const text = document.getElementById('free-shipping-progress-text');
                const bar = document.getElementById('free-shipping-progress-bar');
                if (!wrap || !text || !bar || !shipping) return;
                if (shipping.auto_free) {
                    wrap.style.display = 'none';
                    return;
                }
                if (shipping.free) {
                    wrap.style.display = 'block'; text.textContent = '🎉 ارسال این روش برای سفارش شما رایگان شد.'; bar.style.width = '100%'; return;
                }
                if (shipping.free_remaining !== null && Number(shipping.free_remaining) > 0) {
                    const remaining = Number(shipping.free_remaining), threshold = Number(shipping.free_threshold) || (baseTotal + remaining);
                    text.textContent = 'فقط ' + window.toFa(remaining) + ' تومان تا فعال‌شدن ارسال رایگان';
                    bar.style.width = (threshold > 0 ? Math.min(100, Math.floor((baseTotal / threshold) * 100)) : 0) + '%';
                    wrap.style.display = 'block';
                } else wrap.style.display = 'none';
            }

            function applyShippingUpdate(shipping) {
                if (!shipping) return;
                const panel = document.getElementById('shipping-method-panel');
                const autoFreeNote = document.getElementById('free-shipping-auto-note');
                if (panel) panel.style.display = shipping.auto_free ? 'none' : '';
                if (autoFreeNote) autoFreeNote.style.display = shipping.auto_free ? 'flex' : 'none';
                const method = shipping.method || inputMethod.value;
                document.querySelectorAll('input[name="shipping_method_ui"]').forEach(radio => {
                    const option = shipping.methods && shipping.methods[radio.value];
                    const card = radio.closest('.payment-card');
                    const daysBox = document.querySelector('.ship-days-box[data-method="' + radio.value + '"]');
                    if (!option) {
                        if (card) card.style.display = 'none';
                        if (daysBox) daysBox.style.display = 'none';
                        return;
                    }
                    if (card) card.style.display = '';
                    radio.dataset.fee = String(option.fee);
                    radio.dataset.calcMode = option.calc_mode || '';
                    const label = radio.closest('.payment-card')?.querySelector('[data-fee-label]');
                    if (!label) return;
                    if (option.free) label.innerHTML = '<span style="color:#166534;">— رایگان 🎁</span>';
                    else if (option.fee > 0) label.textContent = '— ' + window.toFa(option.fee) + ' تومان';
                    else if (radio.value === 'in_person') label.innerHTML = '<span class="pay-on-delivery-badge">بدون هزینه ارسال</span>';
                    else if (radio.value === 'post') label.innerHTML = '<span style="color:#b91c1c;">— تعرفه نامشخص</span>';
                    else label.innerHTML = '<span class="pay-on-delivery-badge">پرداخت در محل</span>';
                });
                const selected = Array.from(document.querySelectorAll('input[name="shipping_method_ui"]')).find(r => r.value === method);
                if (selected) {
                    selected.checked = true;
                    document.querySelectorAll('.payment-card').forEach(card => card.classList.toggle('active', card.contains(selected)));
                    updateFeeUI(method, Number(shipping.fee) || 0, selected.dataset.hasDays === '1');
                }
                if (typeof shipping.slot === 'string') {
                    inputSlot.value = shipping.slot;
                    document.querySelectorAll('input[name="shipping_slot_ui"]').forEach(slot => {
                        slot.checked = slot.value === shipping.slot;
                    });
                }
                inputMethod.value = method;
                if (shipping.invalid) {
                    feeDisplay.textContent = 'تعرفه ارسال محاسبه نشده';
                    const btn = document.getElementById('checkout-btn'); if (btn) btn.disabled = true;
                }
                updateFreeShippingProgress(shipping);
            }

            let saving = false;
            let queuedStepper = null;

            function saveItem(stepper, qty) {
                if (saving) {
                    // چند کلیک سریع +/− از دست نرود؛ آخرین تعداد انتخاب‌شده پس از پاسخ سرور ارسال می‌شود.
                    queuedStepper = stepper;
                    stepper.dataset.queuedQty = String(qty);
                    return;
                }
                const itemId = stepper.dataset.item;
                if (!itemId) return;
                const min = parseInt(stepper.dataset.min || '1', 10) || 1;
                const max = parseInt(stepper.dataset.max || '999999999', 10) || 999999999;
                qty = Math.max(min, Math.min(max, qty));
                const input = stepper.querySelector('.step-input');
                if (input) writeQty(input, qty);

                const fd = new FormData();
                fd.append('do', 'update');
                fd.append('item_id', itemId);
                fd.append('qty', String(qty));
                <?php if ($editOrderId > 0): ?>fd.append('edit_order_id', '<?= $editOrderId ?>');
            <?php endif; ?>

            saving = true;
            stepper.classList.add('is-saving');

            fetch('/cart', {
                    method: 'POST',
                    body: fd,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': (document.querySelector('meta[name="csrf-token"]') || {}).content || ''
                    }
                })
                .then(r => r.json().catch(() => ({
                    ok: false,
                    error: 'پاسخ نامعتبر'
                })))
                .then(data => {
                    if (!data.ok) {
                        alert(data.error || 'تغییر تعداد انجام نشد.');
                        // فقط در صورت رد سرور، ریفرش برای همگام‌سازی
                        window.location.reload();
                        return;
                    }

                    if (data.removed) {
                        const card = stepper.closest('.cart-item');
                        if (card) card.remove();
                        recomputeSummary(); // که داخلاً recomputeQtyBadge + recalcPairMinFromDOM را صدا می‌زند
                        if (!document.querySelector('.cart-item')) {
                            window.location.href = '/cart';
                        }
                        return;
                    }

                    if (window.updateCartBadges && data.count !== undefined) {
                        window.updateCartBadges(data.count);
                    }
                    applyItemUpdate(stepper.closest('.cart-item'), data);
                    applyShippingUpdate(data.shipping || null);
                })



                .catch(err => {
                    console.error('CART_UPDATE_ERROR:', err);
                    alert('ارتباط با سرور برقرار نشد.');
                })
                .finally(() => {
                    saving = false;
                    stepper.classList.remove('is-saving');
                    if (queuedStepper && queuedStepper.isConnected) {
                        const nextStepper = queuedStepper;
                        queuedStepper = null;
                        const nextInput = nextStepper.querySelector('.step-input');
                        const nextQty = parseInt(nextStepper.dataset.queuedQty || (nextInput ? faToEn(nextInput.value) : '0'), 10) || 0;
                        delete nextStepper.dataset.queuedQty;
                        if (nextQty > 0 && nextQty !== Number(nextStepper.closest('.cart-item')?.dataset.qty || 0)) {
                            saveItem(nextStepper, nextQty);
                        }
                    }
                });
            }

            document.addEventListener('click', function(event) {
                const t = event.target;
                if (!(t instanceof Element)) return;
                const button = t.closest('.cart-item .step.plus, .cart-item .step.minus');
                if (!button) return;
                const stepper = button.closest('.stepper');
                if (!stepper) return;
                const input = stepper.querySelector('.step-input');
                if (!input) return;
                const min = parseInt(stepper.dataset.min || '1', 10) || 1;
                const max = parseInt(stepper.dataset.max || '999999999', 10) || 999999999;
                let qty = readQty(input);
                if (qty < min) qty = min;
                if (button.classList.contains('plus')) {
                    if (qty < max) qty++;
                } else {
                    if (qty > min) qty--;
                }
                writeQty(input, qty);
                saveItem(stepper, qty);
            });

            document.addEventListener('change', function(event) {
                const t = event.target;
                if (!(t instanceof Element)) return;
                const input = t.closest('.cart-item .step-input');
                if (!input) return;
                const stepper = input.closest('.stepper');
                if (!stepper) return;
                saveItem(stepper, readQty(input));
            });

            document.addEventListener('keydown', function(event) {
                if (event.key !== 'Enter') return;
                const t = event.target;
                if (!(t instanceof Element)) return;
                const input = t.closest('.cart-item .step-input');
                if (!input) return;
                event.preventDefault();
                const stepper = input.closest('.stepper');
                if (!stepper) return;
                saveItem(stepper, readQty(input));
            });
        })();

        function applyItemUpdate(card, data) {
            if (!card) return;
            const qty = Number(data.qty) || 0;
            const unitPrice = Number(data.unit_price) || 0;
            const lineTotal = Number(data.line_total) || 0;
            const basePrice = Number(card.dataset.baseUnitPrice || 0);
            const lineDiscount = Math.max(0, (basePrice - unitPrice) * qty);

            card.dataset.qty = qty;
            const qtyInput = card.querySelector('.step-input');
            if (qtyInput) qtyInput.value = window.toFa(qty);
            card.dataset.lineTotal = lineTotal;
            card.dataset.lineDiscount = lineDiscount;
            card.dataset.unitPrice = unitPrice;
            card.dataset.discountPercent = Number(data.discount_percent) || 0;
            card.dataset.discountSource = data.discount_source || 'none';

            const ltEl = card.querySelector('[data-line-total-display]');
            if (ltEl) ltEl.textContent = window.toFa(lineTotal) + ' تومان';

            const ltdEl = card.querySelector('[data-line-discount-display]');
            if (ltdEl) {
                if (lineDiscount > 0) {
                    ltdEl.textContent = window.toFa(lineDiscount) + ' صرفه‌جویی';
                    ltdEl.style.display = 'block';
                } else {
                    ltdEl.style.display = 'none';
                }
            }

            const upEl = card.querySelector('[data-unit-price-display]');
            if (upEl && unitPrice > 0) upEl.textContent = window.toFa(unitPrice) + ' تومان';

            recomputeSummary();
        }

        function recomputeSummary() {
            let totalFinal = 0,
                totalDiscount = 0;
            document.querySelectorAll('.cart-item').forEach(card => {
                totalFinal += Number(card.dataset.lineTotal || 0);
                totalDiscount += Number(card.dataset.lineDiscount || 0);
            });

            const sumItems = document.getElementById('summary-total-items');
            if (sumItems) sumItems.textContent = window.toFa(totalFinal) + ' تومان';

            const discountRow = document.getElementById('summary-discount-row');
            const sumDiscount = document.getElementById('summary-total-discount');
            if (discountRow && sumDiscount) {
                if (totalDiscount > 0) {
                    sumDiscount.textContent = window.toFa(totalDiscount) + ' تومان';
                    discountRow.style.display = '';
                } else {
                    discountRow.style.display = 'none';
                }
            }

            const shipFee = parseInt((document.getElementById('input-shipping-fee') || {
                value: '0'
            }).value || 0, 10) || 0;
            const grand = document.getElementById('grand-total-display');
            if (grand) grand.textContent = window.toFa(totalFinal + shipFee) + ' تومان';

            baseTotal = totalFinal;

            /* ⭐ بروزرسانی badge تعداد و هشدار حداقل جفت */
            recomputeQtyBadge();
            recalcPairMinFromDOM();

            // پس از تغییر تعداد یا حذف کالا، سبد شناور نیز بدون رفرش صفحه همگام شود.
            window.dispatchEvent(new Event('rabeti:cart-updated'));
        }

        /* ⭐ بروزرسانی «۱۲ جین + ۵ جفت» در هدر سبد */
        function recomputeQtyBadge() {
            const unitCounts = {};
            document.querySelectorAll('.cart-item').forEach(card => {
                const qty = Number(card.dataset.qty) || 0;
                const unit = card.dataset.unitLabel || 'عدد';
                if (qty > 0) {
                    unitCounts[unit] = (unitCounts[unit] || 0) + qty;
                }
            });

            const parts = [];
            Object.entries(unitCounts).forEach(([unit, count]) => {
                if (count > 0) parts.push(window.toFa(count) + ' ' + unit);
            });

            const badge = document.getElementById('cart-qty-badge');
            if (badge) badge.textContent = parts.length > 0 ? parts.join(' + ') : '۰';
        }

        /* ⭐ محاسبه‌ی مجدد pair qty از DOM */
        function recalcPairMinFromDOM() {
            let pairQty = 0;
            document.querySelectorAll('.cart-item').forEach(card => {
                const unit = (card.dataset.unitLabel || '').trim();
                const qty = Number(card.dataset.qty) || 0;
                // unit_label برای «جفتی» → «جفت»
                if (unit === 'جفت') {
                    pairQty += qty;
                }
            });
            const pairMin = <?= (int)PricingService::CART_MIN_PAIR_QTY ?>;
            const violated = pairQty > 0 && pairQty < pairMin;
            const needed = Math.max(0, pairMin - pairQty);
            updatePairWarning(pairQty, pairMin, violated, needed);
        }

        /* ⭐ نمایش/مخفی‌کردن هشدار و disable/enable دکمه */
        function updatePairWarning(pairQty, pairMin, violated, needed) {
            const alertBox = document.getElementById('cart-issue-alert');
            const btn = document.getElementById('checkout-btn');
            if (!alertBox || !btn) return;

            const hasNonPairIssue = alertBox.dataset.hasNonPairIssue === '1';

            if (violated) {
                alertBox.innerHTML = '⚠️ حداقل خرید محصولات جفتی ' + window.toFa(pairMin) +
                    ' جفت است. فقط ' + window.toFa(needed) + ' جفت دیگر اضافه کنید.';
                alertBox.style.display = 'block';
                btn.disabled = true;
            } else if (!hasNonPairIssue) {
                alertBox.style.display = 'none';
                btn.disabled = false;
            }
            /* اگر hasNonPairIssue=true و pair violated نیست → هشدار غیر-جفت باقی می‌ماند */
        }
    </script>

<?php endif; ?>

<?php
$content = ob_get_clean();
$pageCss = ['/assets/css/cart.css?v=1'];
require ROOT_PATH . '/views/layouts/main.php';
