<?php

declare(strict_types=1);

/* bootstrap.php در /home/jorabr/sock-b2b/config/ قرار دارد */
require_once __DIR__ . '/../sock-b2b/config/bootstrap.php';

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/app/services/InvoiceService.php';

if (!is_logged_in()) {
    header('Location: /');
    exit;
}

$db = db();

$userId  = (int)($_SESSION['admin_id'] ?? $_SESSION['customer_id'] ?? 0);
$isAdmin = !empty($_SESSION['admin_id']);

$invoiceNumber = trim((string)($_GET['inv'] ?? $_GET['invoice'] ?? ''));
$invoiceId     = (int)($_GET['id'] ?? 0);

if ($invoiceNumber === '' && $invoiceId <= 0) {
    http_response_code(404);
    exit('فاکتور پیدا نشد.');
}

$invoice = null;

try {
    if ($invoiceId > 0) {
        $invoice = InvoiceService::find($db, $invoiceId);
    } else {
        $stmt = $db->prepare("SELECT id FROM invoices WHERE invoice_number = ? LIMIT 1");
        $stmt->execute([$invoiceNumber]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $invoice = InvoiceService::find($db, (int)$row['id']);
        }
    }
} catch (Throwable $e) {
    http_response_code(500);
    error_log('[invoice-pdf] ' . $e->getMessage());
    exit('خطا در ساخت فاکتور. لطفاً بعداً دوباره تلاش کنید.');
}

if (!$invoice) {
    http_response_code(404);
    exit('فاکتور پیدا نشد.');
}

$invoiceUserId = (int)($invoice['user_id'] ?? 0);
if (!$isAdmin && $invoiceUserId !== $userId) {
    http_response_code(403);
    exit('دسترسی غیرمجاز.');
}

$invId = (int)($invoice['invoice_id'] ?? $invoice['id'] ?? 0);

/* ═══ پرداخت‌ها ═══ */
$paymentStmt = $db->prepare("
    SELECT
        ps.id, ps.method, ps.claimed_amount, ps.reference_no,
        ps.transaction_date, ps.status, ps.created_at,
        v.verified_amount, v.status AS verification_status, v.verified_at
    FROM payment_submissions ps
    LEFT JOIN payment_verifications v ON v.payment_submission_id = ps.id
    WHERE ps.invoice_id = ?
    ORDER BY ps.created_at ASC, ps.id ASC
");
$paymentStmt->execute([$invId]);
$payments = $paymentStmt->fetchAll(PDO::FETCH_ASSOC);

/* ═══ بازگشت وجه ═══ */
$stmt = $db->prepare("
    SELECT ft.amount, ft.method, ft.document_no, ft.reference_no, ft.completed_at
    FROM financial_transactions ft
    WHERE ft.invoice_id = ? AND ft.type = 'creditor_settlement' AND ft.status = 'completed'
    ORDER BY ft.completed_at ASC
");
$stmt->execute([$invId]);
$refunds = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalRefunded = 0;
foreach ($refunds as $r) $totalRefunded += (int)$r['amount'];

/* ═══ جمع‌های پرداخت ═══ */
$sumVerified = 0;
$sumPending  = 0;
$sumRejected = 0;

foreach ($payments as &$p) {
    $p['_claimed']  = max(0, (int)($p['claimed_amount'] ?? 0));
    $p['_verified'] = $p['verified_amount'] !== null ? max(0, (int)$p['verified_amount']) : null;

    $st = (string)($p['status'] ?? '');
    if ($st === 'verified' || $st === 'adjusted' || $st === 'confirmed') {
        $sumVerified += $p['_verified'] ?? 0;
    } elseif ($st === 'pending') {
        $sumPending += $p['_claimed'];
    } elseif ($st === 'rejected') {
        $sumRejected += $p['_claimed'];
    }
}
unset($p);

/* ═══ اقلام ═══ */
$items  = $invoice['items'] ?? [];
$totals = $invoice['totals'] ?? [];

$invoiceNo   = (string)($invoice['invoice_number'] ?? $invoiceNumber ?? '—');
$orderNo     = (string)($invoice['order_number'] ?? '—');
$invoiceDate = (string)($invoice['order_created_at'] ?? $invoice['issued_at'] ?? '');

/* ═══ خریدار (از users) ═══ */
$buyerName     = (string)($invoice['buyer_full_name'] ?? '—');
$buyerMobile   = (string)($invoice['buyer_mobile'] ?? '—');
$buyerNational = (string)($invoice['buyer_national_code'] ?? '');
$buyerCompany  = (string)($invoice['buyer_company'] ?? '');
$buyerEconomic = (string)($invoice['buyer_economic_code'] ?? '');
$buyerType     = (string)($invoice['buyer_type'] ?? 'real');

/* ═══ گیرنده (از orders) ═══ */
$receiverName     = (string)($invoice['shipping_name'] ?? '');
$receiverMobile   = (string)($invoice['shipping_mobile'] ?? '');
$receiverProvince = (string)($invoice['shipping_province'] ?? '');
$receiverCity     = (string)($invoice['shipping_city'] ?? '');
$receiverAddress  = (string)($invoice['shipping_address'] ?? '');
$receiverPostal   = (string)($invoice['shipping_postal'] ?? '');

$customerNote = (string)($invoice['customer_note'] ?? $invoice['note'] ?? '');

/* ═══ مبالغ ═══ */
$subtotal  = (int)($totals['subtotal']  ?? 0);
$discount  = (int)($totals['discount']  ?? 0);
$shipping  = (int)($totals['shipping']  ?? 0);
$tax       = (int)($totals['tax']       ?? 0);
$total     = (int)($totals['total']     ?? 0);

$effectivePaid = $sumVerified;
$remaining     = $total - $effectivePaid;

if ($remaining > 0) {
    $recType   = 'بدهکار';
    $recAmount = $remaining;
} elseif ($remaining < 0) {
    $recType   = 'بستانکار';
    $recAmount = abs($remaining);
} else {
    $recType   = 'تسویه';
    $recAmount = 0;
}

$itemsCount = 0;
foreach ($items as $it) $itemsCount += (int)($it['qty'] ?? 0);

$siteUrl  = 'https://joorabrabeti.ir';
$logoPath = PUBLIC_PATH . '/Image/logo3.jpg';

/* ═══ Helperها ═══ */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$faNum = static fn($n): string => strtr((string)$n, [
    '0' => '۰',
    '1' => '۱',
    '2' => '۲',
    '3' => '۳',
    '4' => '۴',
    '5' => '۵',
    '6' => '۶',
    '7' => '۷',
    '8' => '۸',
    '9' => '۹',
    ',' => '٬',
]);

$ltr = static fn(string $s): string =>
'<span class="pdf-u-a332b8b" dir="ltr">' . $s . '</span>';

$moneyFa = static function ($a) use ($faNum, $ltr): string {
    return $ltr($faNum(number_format((int)$a, 0, '.', '٬'))) . ' تومان';
};

$dateFa = static function ($value) use ($faNum, $ltr): string {
    if (!$value) return '—';
    $ts = strtotime((string)$value);
    if ($ts === false) return $ltr((string)$value);
    $gy = (int)date('Y', $ts);
    $gm = (int)date('n', $ts);
    $gd = (int)date('j', $ts);
    $g = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $jy = ($gy <= 1600) ? 0 : 979;
    $gy -= ($gy <= 1600) ? 621 : 1600;
    $gy2 = ($gm > 2) ? $gy + 1 : $gy;
    $d = (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) - 80 + $gd + $g[$gm - 1];
    $jy += 33 * intdiv($d, 12053);
    $d %= 12053;
    $jy += 4 * intdiv($d, 1461);
    $d %= 1461;
    if ($d > 365) {
        $jy += intdiv($d - 1, 365);
        $d = ($d - 1) % 365;
    }
    $jm = ($d < 186) ? 1 + intdiv($d, 31) : 7 + intdiv($d - 186, 30);
    $jd = 1 + (($d < 186) ? $d % 31 : ($d - 186) % 30);
    return $ltr($faNum($jy . '/' . str_pad((string)$jm, 2, '0', STR_PAD_LEFT) . '/' . str_pad((string)$jd, 2, '0', STR_PAD_LEFT)));
};

$methodLabel = static fn(string $m): string => match ($m) {
    'sheba'        => 'انتقال با شبا',
    'card_to_card' => 'کارت به کارت',
    'cash_receipt' => 'فیش نقدی',
    'online'       => 'درگاه پرداخت آنلاین',
    default        => $m,
};

$statusLabel = static fn(string $s): string => match ($s) {
    'pending'   => 'در انتظار تأیید',
    'verified'  => 'تأیید شده',
    'adjusted'  => 'اصلاح شده',
    'rejected'  => 'رد شده',
    'confirmed' => 'تأیید شده',
    default     => $s,
};

/* ═══ تولید PDF ═══ */
try {
    $tcpdfPath = ROOT_PATH . '/vendor/tecnickcom/tcpdf/tcpdf.php';
    if (!file_exists($tcpdfPath)) throw new RuntimeException('TCPDF not found');
    require_once $tcpdfPath;

    /* ─── Logo ─── */
    $logoHtml = is_file($logoPath)
        ? '<img class="pdf-u-a043c78c" src="' . $h($logoPath) . '">'
        : '';

    /* ─── اقلام ─── */
    $itemsHtml = '';
    foreach ($items as $it) {
        $name  = (string)($it['product_name'] ?? 'محصول');
        $code  = trim((string)($it['product_code'] ?? ''));
        $qty   = (int)($it['qty'] ?? 0);
        $base  = (int)($it['base_unit_price'] ?? $it['unit_price'] ?? 0);
        $line  = (int)($it['line_total'] ?? 0);
        $img   = (string)($it['image'] ?? '');
        $unit = htmlspecialchars(unit_label($it['unit_code'] ?? 'جفتی'));
        $imgAbs = $img !== '' ? PUBLIC_PATH . '/' . ltrim($img, '/') : '';
        $imgTag = ($imgAbs && is_file($imgAbs))
            ? '<img class="pdf-u-fef1438" src="' . $h($imgAbs) . '">'
            : '<div class="pdf-u-4b973c84">—</div>';

        $codeHtml = $code !== '' ? '<div class="pdf-u-8ccf9dd5">کد: ' . $h($code) . '</div>' : '';

        $itemsHtml .= '
        <tr>
            <td class="pdf-u-276a0274">' . $imgTag . '</td>
            <td class="pdf-u-49f2241f"><div class="pdf-u-72a04eb1">' . $h($name) . '</div>' . $codeHtml . '</td>
            <td class="pdf-u-cb87e6f8">' . $ltr($faNum(number_format($qty))) . ' ' . $unit . '</td>
            <td class="pdf-u-129c1d80">' . $moneyFa($base) . '</td>
            <td class="pdf-u-129c1d80"><strong>' . $moneyFa($line) . '</strong></td>
        </tr>';
    }
    if ($itemsHtml === '') {
        $itemsHtml = '<tr><td class="pdf-u-24d3198e" colspan="5">موردی نیست</td></tr>';
    }

    /* ─── پرداخت‌ها ─── */
    $paymentsHtml = '';
    if ($payments) {
        $rows = '';
        foreach ($payments as $p) {
            $displayAmount = $p['_verified'] !== null ? $p['_verified'] : $p['_claimed'];
            $pendingNote   = ($p['_verified'] === null) ? ' <span class="pdf-u-6fd3e2a1">(ادعا)</span>' : '';
            $rows .= '
            <tr>
                <td class="pdf-u-ea06e6b7">' . $h($methodLabel((string)($p['method'] ?? ''))) . '</td>
                <td class="pdf-u-ea06e6b7">' . $moneyFa($displayAmount) . $pendingNote . '</td>
                <td class="pdf-u-ea06e6b7">' . $h($statusLabel((string)($p['status'] ?? ''))) . '</td>
                <td class="pdf-u-ea06e6b7">' . $dateFa($p['created_at'] ?? null) . '</td>
            </tr>';
        }
        $paymentsHtml = '
        <div class="pdf-u-38974917">تاریخچه پرداخت</div>
        <table class="pdf-u-cf7dad72">
            <thead><tr class="pdf-u-c54023f7">
                <th class="pdf-u-96c9ba0d">روش</th>
                <th class="pdf-u-96c9ba0d">مبلغ</th>
                <th class="pdf-u-96c9ba0d">وضعیت</th>
                <th class="pdf-u-96c9ba0d">تاریخ</th>
            </tr></thead>
            <tbody>' . $rows . '</tbody>
        </table>';
    }

    /* ─── بازگشت وجه ─── */
    $refundsHtml = '';
    if ($refunds) {
        $rows = '';
        foreach ($refunds as $r) {
            $rows .= '
            <tr>
                <td class="pdf-u-ea06e6b7">' . $dateFa($r['completed_at'] ?? null) . '</td>
                <td class="pdf-u-ea06e6b7">' . $h($methodLabel((string)($r['method'] ?? ''))) . '</td>
                <td class="pdf-u-ea06e6b7">' . $h($r['document_no'] ?? $r['reference_no'] ?? '—') . '</td>
                <td class="pdf-u-ea06e6b7">' . $moneyFa((int)$r['amount']) . '</td>
            </tr>';
        }
        $refundsHtml = '
        <div class="pdf-u-38974917">بازگشت وجه</div>
        <table class="pdf-u-cf7dad72">
            <thead><tr class="pdf-u-c54023f7">
                <th class="pdf-u-96c9ba0d">تاریخ</th>
                <th class="pdf-u-96c9ba0d">روش</th>
                <th class="pdf-u-96c9ba0d">سند</th>
                <th class="pdf-u-96c9ba0d">مبلغ</th>
            </tr></thead>
            <tbody>' . $rows . '</tbody>
        </table>';
    }

    /* ─── خلاصه مالی ─── */
    $totalsHtml = '
    <table class="pdf-u-35862ba2">
        <tr>
            <td class="pdf-u-8db520ac">جمع اقلام:</td>
            <td class="pdf-u-3451210b">' . $moneyFa($subtotal) . '</td>
        </tr>
        <tr>
            <td class="pdf-u-8db520ac">تخفیف:</td>
            <td class="invoice-discount-value ' . ($discount > 0 ? 'has-discount' : '') . '">' .
        ($discount > 0 ? '- ' . $moneyFa($discount) : '۰ تومان') . '
            </td>
        </tr>
        <tr>
            <td class="pdf-u-8db520ac">هزینه ارسال:</td>
            <td class="pdf-u-3451210b">' .
        ($shipping > 0 ? $moneyFa($shipping) : '۰ تومان') . '
            </td>
        </tr>';

    if ($tax > 0) {
        $totalsHtml .= '
        <tr>
            <td class="pdf-u-8db520ac">مالیات:</td>
            <td class="pdf-u-3451210b">' . $moneyFa($tax) . '</td>
        </tr>';
    }

    $totalsHtml .= '
        <tr class="pdf-u-ed9a609b">
            <td class="pdf-u-65e521ce">مبلغ نهایی:</td>
            <td class="pdf-u-cc790201">' . $moneyFa($total) . '</td>
        </tr>
        <tr>
            <td class="pdf-u-ca334a2f" colspan="2">جمع پرداخت‌ها</td>
        </tr>
        <tr>
            <td class="pdf-u-8e19712"> تأییدشده:</td>
            <td class="pdf-u-37656ccd">' . $moneyFa($sumVerified) . '</td>
        </tr>';

    if ($sumPending > 0) {
        $totalsHtml .= '
        <tr>
            <td class="pdf-u-5a30f920">در انتظار تأیید:</td>
            <td class="pdf-u-54ac2227">' . $moneyFa($sumPending) . '</td>
        </tr>';
    }

    if ($sumRejected > 0) {
        $totalsHtml .= '
        <tr>
            <td class="pdf-u-d14a6d9a"> ردشده:</td>
            <td class="pdf-u-1fe48d5">' . $moneyFa($sumRejected) . '</td>
        </tr>';
    }

    if ($totalRefunded > 0) {
        $totalsHtml .= '
        <tr>
            <td class="pdf-u-d14a6d9a">بازگشت وجه:</td>
            <td class="pdf-u-1fe48d5">- ' . $moneyFa($totalRefunded) . '</td>
        </tr>';
    }

    $remainingColor = $remaining > 0 ? '#dc2626' : ($remaining < 0 ? '#1d4ed8' : '#059669');
    $remainingLabel = $remaining > 0 ? 'مانده بدهی:' : ($remaining < 0 ? 'بستانکاری:' : 'مانده:');

    $totalsHtml .= '
        <tr class="pdf-u-c2226e14">
            <td class="invoice-remaining-value ' . ($remaining > 0 ? 'is-debt' : ($remaining < 0 ? 'is-credit' : 'is-settled')) . '">' . $remainingLabel . '</td>
            <td class="invoice-remaining-value invoice-remaining-value--left ' . ($remaining > 0 ? 'is-debt' : ($remaining < 0 ? 'is-credit' : 'is-settled')) . '">' . $moneyFa(abs($remaining)) . '</td>
        </tr>
    </table>';

    /* ─── نتیجه مالی ─── */
    $reconHtml = '
    <div class="pdf-u-7bb140ba">
        <div class="pdf-u-434ef09">نتیجه مالی</div>
        <div class="pdf-u-c4756cd1">وضعیت: <strong>' . $h($recType) . '</strong>' .
        ($recAmount > 0 ? ' — مبلغ: <strong>' . $moneyFa($recAmount) . '</strong>' : '') . '</div>
    </div>';

    /* ─── توضیحات مشتری ─── */
    $noteHtml = '';
    if ($customerNote !== '') {
        $noteHtml = '<div class="pdf-u-7bb140ba">
            <div class="pdf-u-434ef09">توضیحات مشتری</div>
            <div class="pdf-u-c4756cd1">' . nl2br($h($customerNote)) . '</div>
        </div>';
    }

    /* ─── گیرنده — یک خط ─── */
    $receiverParts = [];
    if ($receiverName !== '')   $receiverParts[] = $receiverName;
    if ($receiverMobile !== '') $receiverParts[] = $receiverMobile;
    if ($receiverProvince !== '' || $receiverCity !== '') {
        $receiverParts[] = trim($receiverProvince . ($receiverCity !== '' ? '، ' . $receiverCity : ''));
    }
    if ($receiverAddress !== '') $receiverParts[] = $receiverAddress;
    if ($receiverPostal !== '')  $receiverParts[] = 'کد پستی: ' . $receiverPostal;

    $receiverHtml = '';
    if ($receiverParts) {
        $receiverHtml = '
        <div class="pdf-u-189462fa">
            <strong class="pdf-u-1b83e76">گیرنده:</strong> ' . $h(implode(' — ', $receiverParts)) . '
        </div>';
    }

    $invoicePdfCssPath = __DIR__ . '/assets/css/invoice-pdf.css';
    $invoicePdfCss = is_file($invoicePdfCssPath) ? file_get_contents($invoicePdfCssPath) : false;
    if ($invoicePdfCss === false) {
        throw new RuntimeException('فایل استایل فاکتور PDF در دسترس نیست.');
    }

    /* ═══════════════════════════════════════════════════════════
       HTML نهایی
    ═══════════════════════════════════════════════════════════ */
    $html = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><style>' . $invoicePdfCss . '</style></head><body class="pdf-document">';

    /* ─── هدر ─── */
    $html .= '<table class="pdf-u-6fbece4f"><tr>';
    $html .= '<td class="pdf-u-97ff1127"><table><tr>';
    if ($logoHtml) $html .= '<td class="pdf-u-973991dc">' . $logoHtml . '</td>';
    $html .= '<td>';
    $html .= '<div class="title-brand">رابطی</div>';
    $html .= '<div class="title-sub">کارگاه تولیدی جوراب رابطی</div>';
    $html .= '<div class="title-site">' . $ltr($h($siteUrl)) . '</div>';
    $html .= '</td></tr></table></td>';
    $html .= '<td class="pdf-u-418ab6e2">';
    $html .= '<div class="pdf-u-68349ac7">فاکتور فروش</div>';
    $html .= '<div class="pdf-u-243dfd69">' . $ltr($h($invoiceNo)) . '</div>';
    $html .= '<div class="pdf-u-68349ac7">تاریخ: ' . $dateFa($invoiceDate) . '</div>';
    $html .= '</td></tr></table>';

    /* ─── Meta ─── */
    $html .= '<table class="pdf-u-789c167d"><tr>';
    $html .= '<td class="meta-label">شماره فاکتور</td><td class="meta-value">' . $ltr($h($invoiceNo)) . '</td>';
    $html .= '<td class="meta-label">شماره سفارش</td><td class="meta-value">' . $ltr($h($orderNo)) . '</td>';
    $html .= '<td class="meta-label">تاریخ صدور</td><td class="meta-value">' . $dateFa($invoiceDate) . '</td>';
    $html .= '</tr></table>';

    /* ═══ خریدار | فروشنده ═══ */
    $html .= '<table class="pdf-u-6b6a6288"><tr>';

    /* ─── خریدار ─── */
    $html .= '<tdclass="party-card party-half pdf-u-be527b14">';
    $html .= '<div class="party-title">خریدار <span class="pdf-u-47bb18f6">' .
        ($buyerType === 'legal' ? 'حقوقی' : 'حقیقی') . '</span></div>';

    /* نام + کد ملی */
    $html .= '<table class="pdf-u-cf2d16e2"><tr>';
    $html .= '<td class="pdf-u-c04c74b6">';
    $html .= '<span class="pdf-u-ce4866c3">نام:</span> <strong>' . $h($buyerName) . '</strong>';
    $html .= '</td>';
    $html .= '<td class="pdf-u-1180b129">';
    $html .= '<span class="pdf-u-ce4866c3">کد ملی:</span> <strong>' . ($buyerNational !== '' ? $ltr($h($buyerNational)) : '—') . '</strong>';
    $html .= '</td>';
    $html .= '</tr></table>';

    /* موبایل */
    if ($buyerMobile !== '') {
        $html .= '<div class="party-line"><span class="pdf-u-ce4866c3">موبایل:</span> ' . $ltr($h($buyerMobile)) . '</div>';
    }

    /* شرکت */
    if ($buyerCompany !== '') {
        $html .= '<div class="party-line"><span class="pdf-u-ce4866c3">شرکت:</span> ' . $h($buyerCompany) . '</div>';
    }

    /* کد اقتصادی */
    if ($buyerEconomic !== '') {
        $html .= '<div class="party-line"><span class="pdf-u-ce4866c3">کد اقتصادی:</span> ' . $ltr($h($buyerEconomic)) . '</div>';
    }

    $html .= '</td>';

    /* ─── جداکننده ─── */
    $html .= '<td class="pdf-u-100ad9d7"></td>';

    /* ─── فروشنده ─── */
    $html .= '<tdclass="party-card party-half pdf-u-be527b14">';
    $html .= '<div class="party-title">فروشنده <span class="pdf-u-c4c6eb5e">رابطی</span></div>';
    $html .= '<div class="party-line"><span class="pdf-u-ce4866c3">نام:</span> <strong>کارگاه تولید جوراب رابطی</strong></div>';
    $html .= '<div class="party-line"><span class="pdf-u-ce4866c3">آدرس:</span> بازار بزرگ تهران — سرای لطفی‌پور، پلاک ۲۲</div>';
    $html .= '<div class="party-line"><span class="pdf-u-ce4866c3">وب‌سایت:</span> ' . $ltr($h($siteUrl)) . '</div>';
    $html .= '</td>';

    $html .= '</tr></table>';

    /* ═══ گیرنده — یک خط ═══ */
    $html .= $receiverHtml;

    /* ═══ اقلام ═══ */
    $html .= '<div class="section-title">اقلام سفارش</div>';
    $html .= '<table><thead class="items-head"><tr>';
    $html .= '<th class="pdf-u-4f522f6d">تصویر</th>';
    $html .= '<th>محصول</th>';
    $html .= '<th class="pdf-u-1b5d8104">تعداد</th>';
    $html .= '<th class="pdf-u-153dc1dd">قیمت واحد</th>';
    $html .= '<th class="pdf-u-1c33e434">مبلغ</th>';
    $html .= '</tr></thead><tbody>' . $itemsHtml . '</tbody></table>';

    /* ═══ پرداخت‌ها و بازگشت وجه ═══ */
    $html .= $paymentsHtml;
    $html .= $refundsHtml;

    /* ═══ نتیجه + خلاصه ═══ */
    $html .= '<table class="pdf-u-ac28dfc9"><tr>';
    $html .= '<td class="pdf-u-4ad6d1a3">' . $noteHtml . $reconHtml . '</td>';
    $html .= '<td class="pdf-u-1650de73">' . $totalsHtml . '</td>';
    $html .= '</tr></table>';

    /* ═══ Footer ═══ */
    $unitLabel = htmlspecialchars(unit_label($items[0]['unit_code'] ?? 'جفتی'));
    $html .= '<div class="footer"| تولیدی جوراب رابطی | ' . $ltr($h($siteUrl)) . '</div>';

    $html .= '</body></html>';

    /* ═══ TCPDF ═══ */
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('رابطی');
    $pdf->SetAuthor('رابطی');
    $pdf->SetTitle('فاکتور ' . $invoiceNo);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->setRTL(true);
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(true, 10);
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->AddPage();
    $pdf->writeHTML($html, true, false, true, false, '');

    $safe = preg_replace('/[^A-Za-z0-9\-_]/', '', $invoiceNo);
    $pdf->Output('RABETI-invoice-' . ($safe ?: 'invoice') . '.pdf', 'D');
    exit;
} catch (Throwable $e) {
    http_response_code(500);
?>
    <!doctype html>
    <html lang="fa" dir="rtl">

    <head>
        <meta charset="utf-8">
        <title>خطا در PDF</title><link rel="stylesheet" href="/assets/css/invoice-pdf.css">
    </head>

    <body class="pdf-u-f217d210">
        <h2>تولید PDF انجام نشد</h2>
        <p>خطا: <?= htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') ?></p>
        <a href="/invoice-print?inv=<?= rawurlencode($invoiceNumber) ?>">بازگشت به فاکتور</a>
    </body>

    </html>
<?php
}
