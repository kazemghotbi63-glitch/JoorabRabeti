<?php

declare(strict_types=1);
/* [FILE] public/admin/accounting-creditors.php — حسابداری بستانکاران */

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
require_once ROOT_PATH . '/config/settings.php';
require_once ROOT_PATH . '/app/services/OrderLifecycleService.php';
require_once ROOT_PATH . '/app/services/RefundService.php';
require_once ROOT_PATH . '/app/services/RefundPaymentInstructionService.php';
require_admin();

$db = db();
$adminId = (int)($_SESSION['admin_id'] ?? 0);

$h     = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => number_format((int)$v) . ' تومان';

$toEn = static function (string $raw): int {
    $clean = trim(str_replace([',', '٬', ' '], '', strtr($raw, [
        '۰' => '0',
        '۱' => '1',
        '۲' => '2',
        '۳' => '3',
        '۴' => '4',
        '۵' => '5',
        '۶' => '6',
        '۷' => '7',
        '۸' => '8',
        '۹' => '9',
    ])));
    return filter_var($clean, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) ?: 0;
};

$jalali = static function (?string $mysqlDate, bool $withTime = false): string {
    if (!$mysqlDate) return '—';
    $ts = strtotime($mysqlDate);
    if ($ts === false) return '—';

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
    $out = $jy . '/' . str_pad((string)$jm, 2, '0', STR_PAD_LEFT) . '/' . str_pad((string)$jd, 2, '0', STR_PAD_LEFT);
    return $withTime ? $out . ' — ' . date('H:i', $ts) : $out;
};

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}
$csrf = csrf_token();

/* ═══ محاسبهٔ بستانکاری یک فاکتور — از RefundService (محاسبهٔ واحد) ═══
 * رفع یافتهٔ ۴: این صفحه و مرکز مالی اکنون از یک محاسبه واحد
 * می‌خوانند؛ نوعِ تراکنش معیار است نه متن description.
 */
$calcCreditor = static function (int $invoiceId) use ($db): array {
    return RefundService::remainingRefundable($db, $invoiceId);
};

/* ═══ POST ═══ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        header('Location: /admin/accounting-creditors');
        exit;
    }

    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'issue_refund_instruction') {
        $requestId = (int)($_POST['refund_request_id'] ?? 0);
        $amount = $toEn((string)($_POST['amount'] ?? ''));
        $method = trim((string)($_POST['method'] ?? 'sheba'));
        try {
            $result = RefundPaymentInstructionService::issueInstruction(
                $db, $requestId, $amount, $method, $adminId
            );
            header('Location: /admin/accounting-creditors?success=' . urlencode(
                'دستور پرداخت ' . $result['instruction_number'] . ' صادر شد؛ هنوز برداشت بانکی ثبت نشده است.'
            ));
            exit;
        } catch (Throwable $e) {
            header('Location: /admin/accounting-creditors?error=' . urlencode($e->getMessage()));
            exit;
        }
    }

    if ($action === 'confirm_refund_instruction') {
        $instructionId = (int)($_POST['instruction_id'] ?? 0);
        $documentNo = trim((string)($_POST['bank_document_no'] ?? ''));
        $referenceNo = trim((string)($_POST['bank_reference_no'] ?? ''));
        try {
            $result = RefundPaymentInstructionService::confirmInstruction(
                $db, $instructionId, $documentNo, $referenceNo, $adminId
            );
            header('Location: /admin/accounting-creditors?success=' . urlencode(
                'انتقال بانکی تأیید و سند مالی #' . $result['transaction_id']
                . ' ثبت شد. وضعیت درخواست: ' . $result['request_status']
            ));
            exit;
        } catch (Throwable $e) {
            header('Location: /admin/accounting-creditors?error=' . urlencode($e->getMessage()));
            exit;
        }
    }

    if ($action === 'cancel_refund_instruction') {
        $instructionId = (int)($_POST['instruction_id'] ?? 0);
        $reason = trim((string)($_POST['cancellation_reason'] ?? ''));
        try {
            if ($instructionId <= 0 || $reason === '') {
                throw new RuntimeException('شناسه دستور و دلیل لغو الزامی است.');
            }
            $db->beginTransaction();
            $q = $db->prepare("SELECT id, status FROM refund_payment_instructions WHERE id = ? FOR UPDATE");
            $q->execute([$instructionId]);
            $instruction = $q->fetch(PDO::FETCH_ASSOC);
            if (!$instruction || $instruction['status'] !== 'issued') {
                throw new RuntimeException('فقط دستور صادرشده و پرداخت‌نشده قابل لغو است.');
            }
            $db->prepare("UPDATE refund_payment_instructions SET status = 'cancelled', cancellation_reason = ? WHERE id = ? AND status = 'issued'")
                ->execute([mb_substr($reason, 0, 500), $instructionId]);
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, reason, context, entity, entity_id, ip)
                VALUES (?, 'refund.instruction.cancelled', ?, ?, 'refund_payment_instruction', ?, ?)
            ")->execute([
                $adminId, $reason,
                json_encode(['instruction_id' => $instructionId], JSON_UNESCAPED_UNICODE),
                $instructionId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
            ]);
            $db->commit();
            header('Location: /admin/accounting-creditors?success=' . urlencode('دستور پرداخت لغو شد؛ هیچ برداشت مالی ثبت نشد.'));
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            header('Location: /admin/accounting-creditors?error=' . urlencode($e->getMessage()));
            exit;
        }
    }}

/* ═══ لیست بستانکاران ═══ */

$onlyInvoice = (int)($_GET['invoice'] ?? 0);

/* رفع یافته‌های ۴ و ۵: لیست، بر اساس محاسبهٔ واحد (grossPaid − refunded − total)
 * است و فاکتورهای لغو/void با دریافتی را هم شامل می‌شود. */
$whereSql = "(i.status IN ('void','cancelled') AND i.paid_total > 0 OR CAST(i.paid_total AS SIGNED) - CAST(i.total AS SIGNED) > 0)";
$params   = [];
if ($onlyInvoice > 0) {
    $whereSql = "i.id = ?";
    $params   = [$onlyInvoice];
}

$stmt = $db->prepare("
    SELECT
        i.id, i.invoice_number, i.total, i.paid_total,
        i.reconciliation_type, i.reconciliation_amount, i.status AS invoice_status,
        o.order_number, o.status AS order_status, o.cancelled_at,
        u.full_name, u.mobile, u.company_name,
        (
            SELECT COALESCE(SUM(v.verified_amount), 0)
            FROM payment_verifications v
            INNER JOIN payment_submissions ps ON ps.id = v.payment_submission_id
            WHERE ps.invoice_id = i.id AND v.status IN ('verified','adjusted')
        ) AS gross_paid,
        (
            SELECT COALESCE(SUM(ft.amount), 0)
            FROM financial_transactions ft
            WHERE ft.invoice_id = i.id
              AND ft.type IN ('refund','creditor_settlement') AND ft.status = 'completed'
        ) AS refunded_total,
        (
            SELECT COUNT(*)
            FROM financial_transactions ft
            WHERE ft.invoice_id = i.id
              AND ft.type = 'refund_payable'
              AND ft.status = 'pending'
        ) AS pending_credit_notes
    FROM invoices i
    INNER JOIN orders o ON o.id = i.order_id
    INNER JOIN users u ON u.id = i.user_id
    WHERE {$whereSql}
    ORDER BY i.id DESC
    LIMIT 200
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$success = trim((string)($_GET['success'] ?? ''));
$error   = trim((string)($_GET['error'] ?? ''));

$methods = [
    'sheba'        => 'شبا',
    'card_to_card' => 'کارت به کارت',
    'cash'         => 'نقدی',
    'online'       => 'درگاه',
];

$pageTitle  = 'حسابداری بستانکاران';
$activeMenu = 'accounting';

ob_start();
?>

<div class="finc">

    <?php if ($success): ?>
        <div class="finc-alert ok">✅ <?= $h($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="finc-alert err">⚠️ <?= $h($error) ?></div>
    <?php endif; ?>

    <h1 style="margin:10px 0 16px;font-size:1.3rem;">حسابداری بستانکاران</h1>
    <p style="color:#64748b;font-size:.85rem;margin-bottom:16px;line-height:1.7;">
        فاکتورهایی که مشتری بیش از مبلغ فاکتور پرداخت کرده یا سفارش لغو شده و پول نزد شرکت مانده است.
        هر عودت با شماره سند، شماره پیگیری و شماره سفارش ثبت می‌شود و در دفتر کل قابل رصد است.
    </p>

    <?php if (!$rows): ?>
        <div class="finc-empty">در حال حاضر بستانکاری قابل عودت وجود ندارد.</div>
    <?php endif; ?>

    <?php foreach ($rows as $r):

        $grossPaid   = (int)$r['gross_paid'];
        $refunded    = (int)$r['refunded_total'];
        $total       = (int)$r['total'];
        /* برای فاکتور باطل/سفارش لغو‌شده، کل دریافتیِ باقی‌مانده قابل عودت است */
        $effectiveTotal = (in_array((string)$r['invoice_status'], ['void'], true)
            || (string)$r['order_status'] === 'cancelled') ? 0 : $total;
        $remaining   = max(0, $grossPaid - $refunded - $effectiveTotal);
        $isCancelled = ((string)$r['order_status'] === 'cancelled');
        $hasPendingNote = (int)$r['pending_credit_notes'] > 0;

    ?>

        <div class="finc-card" style="margin-bottom:14px;padding:16px;border:1px solid #e2e8f0;
                                      border-radius:12px;background:#fff;">

            <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
                <div>
                    <strong dir="ltr"><?= $h($r['invoice_number']) ?></strong>
                    <small dir="ltr"> · سفارش: <?= $h($r['order_number']) ?></small>
                    <?php if ($isCancelled): ?>
                        <span class="finc-badge danger" style="margin-right:6px;">لغو شده</span>
                    <?php endif; ?>
                </div>
                <div>
                    <b><?= $h($r['full_name']) ?></b>
                    <?= $h($r['company_name'] ?: '') ?>
                    · <span dir="ltr"><?= $h($r['mobile']) ?></span>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:12px;">
                <div class="finc-box">
                    <span>مبلغ فاکتور</span>
                    <strong><?= $money($total) ?></strong>
                </div>
                <div class="finc-box ok">
                    <span>دریافت تأییدشده</span>
                    <strong><?= $money($grossPaid) ?></strong>
                </div>
                <div class="finc-box">
                    <span>عودت‌شده</span>
                    <strong><?= $money($refunded) ?></strong>
                </div>
                <div class="finc-box <?= $remaining > 0 ? 'info' : 'ok' ?>">
                    <span>مانده بستانکاری</span>
                    <strong><?= $money($remaining) ?></strong>
                </div>
            </div>

            <?php if ($remaining > 0 || $hasPendingNote): ?>

                <?php if ($hasPendingNote): ?>
                    <div style="margin-bottom:8px;padding:8px;background:#fffbeb;border:1px solid #fde68a;
                                border-radius:8px;color:#92400e;font-size:12px;">
                        ⏳ برای این فاکتور «تعهد عودت (credit note)» در وضعیت pending ثبت شده است؛
                        پس از تسویه در مرجع (migration 100 → completed) در مانده لحاظ می‌شود.
                    </div>
                <?php endif; ?>

                <?php
                /* درخواست‌های عودت مشتری برای این فاکتور — نمایش مبلغ و وضعیت */
                $reqStmt = $db->prepare("
                    SELECT id, request_number, refund_amount, paid_total, status,
                           iban, account_holder, account_number, bank_name, refund_method, card_number, created_at
                    FROM refund_requests
                    WHERE invoice_id = ?
                    ORDER BY id DESC LIMIT 10
                ");
                $reqStmt->execute([(int)$r['id']]);
                $requests = $reqStmt->fetchAll();
                ?>
                <?php if ($requests): ?>
                    <div style="display:grid;gap:12px;margin:12px 0;">
                        <?php foreach ($requests as $req):
                            $reqId = (int)$req['id'];
                            $requestedRefundMethod = (string)($req['refund_method'] ?? 'sheba');
                            $requestedRefundMethodLabel = $methods[$requestedRefundMethod] ?? 'نامشخص';
                            $reqAmount = (int)$req['refund_amount'];
                            $reqPaid = (int)$req['paid_total'];
                            $reqRemaining = max(0, $reqAmount - $reqPaid);
                            $canIssue = $reqRemaining > 0 && in_array((string)$req['status'], ['pending','approved','partially_paid'], true);
                            $instStmt = $db->prepare("SELECT * FROM refund_payment_instructions WHERE refund_request_id = ? ORDER BY id DESC");
                            $instStmt->execute([$reqId]);
                            $instructions = $instStmt->fetchAll();
                            $issuedTotal = 0;
                            foreach ($instructions as $it) if ($it['status'] === 'issued') $issuedTotal += (int)$it['amount'];
                            $freeToIssue = max(0, $reqRemaining - $issuedTotal);
                        ?>
                            <section style="border:1px solid #e2e8f0;border-radius:12px;padding:12px;background:#fbfdff;">
                                <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                                    <b>درخواست <?= $h($req['request_number']) ?> · <?= $money($reqAmount) ?></b>
                                    <span style="font-size:12px;color:#475569;">پرداخت قطعی: <?= $money($reqPaid) ?> · مانده درخواست: <?= $money($reqRemaining) ?></span>
                                </div>
                                <div style="font-size:12px;color:#475569;margin:7px 0;line-height:1.9;">
                                    وضعیت: <?= $h([
                                        'pending'=>'در انتظار بررسی',
                                        'approved'=>'تأیید شده',
                                        'partially_paid'=>'پرداخت جزئی',
                                        'paid'=>'تسویه کامل',
                                        'rejected'=>'رد شده',
                                        'refunded'=>'مسترد شده',
                                        'cancelled_by_customer'=>'لغو توسط مشتری'
                                    ][$req['status']] ?? $req['status']) ?>
                                    · روش انتخابی مشتری: <b><?= $h($requestedRefundMethodLabel) ?></b>
                                    · دریافت‌کننده: <?= $h($req['account_holder'] ?: '—') ?>
                                    <?php if (!empty($req['bank_name'])): ?> · بانک: <?= $h($req['bank_name']) ?><?php endif; ?>
                                    <?php if (!empty($req['iban'])): ?> · شبا: <span dir="ltr"><?= $h($req['iban']) ?></span><?php endif; ?>
                                    <?php if (!empty($req['card_number'])): ?> · کارت: <span dir="ltr"><?= $h($req['card_number']) ?></span><?php endif; ?>
                                    <?php if (!empty($req['account_number'])): ?> · حساب: <span dir="ltr"><?= $h($req['account_number']) ?></span><?php endif; ?>
                                </div>

                                <?php if ($instructions): ?>
                                    <div style="display:grid;gap:8px;margin:10px 0;">
                                        <?php foreach ($instructions as $it): ?>
                                            <div style="border:1px solid #e5e7eb;border-radius:9px;padding:10px;background:#fff;">
                                                <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:12px;">
                                                    <b dir="ltr"><?= $h($it['instruction_number']) ?></b>
                                                    <b><?= $money($it['amount']) ?></b>
                                                    <span><?= $it['status']==='issued' ? (($it['method']??'')==='cash'?'صادرشده — منتظر تأیید تحویل نقدی':'صادرشده — منتظر انتقال بانکی') : ($it['status']==='confirmed'?(($it['method']??'')==='cash'?'تحویل نقدی تأیید و ثبت مالی شده':'انتقال بانکی تأیید و ثبت مالی شده'):'لغوشده') ?></span>
                                                </div>
                                                <div style="font-size:11px;color:#64748b;margin-top:5px;">
                                                    مقصد: <?= $h($it['destination_account_holder']??'—') ?> ·
                                                    <?php if(!empty($it['destination_card_number'])): ?><bdi dir="ltr"><?= $h($it['destination_card_number']) ?></bdi><?php elseif(!empty($it['destination_iban'])): ?><bdi dir="ltr"><?= $h($it['destination_iban']) ?></bdi><?php elseif(!empty($it['destination_account_number'])): ?><bdi dir="ltr"><?= $h($it['destination_account_number']) ?></bdi><?php else: ?>نقدی حضوری<?php endif; ?>
                                                </div>
                                                <?php if ($it['status'] === 'issued'): ?>
                                                    <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px;margin-top:10px;">
                                                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                                        <input type="hidden" name="action" value="confirm_refund_instruction">
                                                        <input type="hidden" name="instruction_id" value="<?= (int)$it['id'] ?>">
                                                        <input name="bank_document_no" maxlength="100" placeholder="<?= ($it['method']??'')==='cash' ? 'شماره رسید تحویل نقدی' : 'شماره سند بانکی (اختیاری)' ?>" style="padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                                                        <input name="bank_reference_no" maxlength="100" placeholder="<?= ($it['method']??'')==='cash' ? 'شماره صورتجلسه / پیگیری تحویل' : 'شماره پیگیری واقعی بانک' ?>" style="padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                                                        <button type="submit" onclick="return confirm('<?= ($it['method']??'')==='cash' ? 'آیا وجه نقد واقعاً به مشتری تحویل شده و رسید آن ثبت شده است؟' : 'آیا انتقال وجه واقعاً در بانک انجام شده و قابل تأیید است؟' ?>');" style="background:#047857;color:#fff;border:0;border-radius:8px;padding:9px;font-weight:700;"><?= ($it['method']??'')==='cash' ? 'تأیید تحویل نقدی و ثبت سند' : 'تأیید انتقال واقعی و ثبت سند' ?></button>
                                                    </form>
                                                    <form method="post" style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;">
                                                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                                        <input type="hidden" name="action" value="cancel_refund_instruction">
                                                        <input type="hidden" name="instruction_id" value="<?= (int)$it['id'] ?>">
                                                        <input required name="cancellation_reason" maxlength="500" placeholder="دلیل لغو دستور پرداخت" style="flex:1;min-width:180px;padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                                                        <button type="submit" onclick="return confirm('دستور پرداخت لغو شود؟');" style="background:#fff;color:#b91c1c;border:1px solid #fecaca;border-radius:8px;padding:8px;">لغو دستور</button>
                                                    </form>
                                                <?php elseif ($it['status'] === 'confirmed'): ?>
                                                    <small style="display:block;color:#64748b;margin-top:6px;">تراکنش مالی: #<?= (int)$it['financial_transaction_id'] ?> · پیگیری: <?= $h($it['bank_reference_no'] ?: '—') ?></small>
                                                <?php else: ?>
                                                    <small style="display:block;color:#64748b;margin-top:6px;">دلیل لغو: <?= $h($it['cancellation_reason'] ?: '—') ?></small>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($canIssue && $freeToIssue > 0): ?>
                                    <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px;padding:10px;background:#f1f5f9;border-radius:9px;">
                                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                        <input type="hidden" name="action" value="issue_refund_instruction">
                                        <input type="hidden" name="refund_request_id" value="<?= $reqId ?>">
                                        <label style="font-size:12px;">مبلغ دستور پرداخت
                                            <input required type="number" name="amount" min="1" max="<?= $freeToIssue ?>" value="<?= $freeToIssue ?>" style="display:block;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                                        </label>
                                        <label style="font-size:12px;">روش انتقال
                                            <select name="method" required style="display:block;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                                                <?php foreach ($methods as $mk=>$mv): if ($mk === $requestedRefundMethod): ?><option value="<?= $h($mk) ?>" selected><?= $h($mv) ?></option><?php endif; endforeach; ?>
                                            </select>
                                        </label>
                                        <button type="submit" onclick="return confirm('دستور پرداخت صادر شود؟ توجه: این کار هنوز برداشت بانکی یا سند قطعی ایجاد نمی‌کند.');" style="align-self:end;background:#1d4ed8;color:#fff;border:0;border-radius:8px;padding:10px;font-weight:700;">صدور دستور پرداخت</button>
                                    </form>
                                <?php elseif ($canIssue): ?>
                                    <small style="color:#a16207;">تمام مانده درخواست در دستورهای صادرشده قرار دارد؛ ابتدا دستورها را تأیید یا لغو کنید.</small>
                                <?php endif; ?>
                            </section>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div style="padding:8px;background:#ecfdf5;border-radius:8px;color:#065f46;font-size:12px;">
                    ✅ بستانکاری این فاکتور تسویه شده است
                    <?= $isCancelled ? '— سفارش لغو‌شده و مبلغ دریافتی کامل عودت شده است.' : '' ?>
                </div>
            <?php endif; ?>

            <div style="margin-top:10px;font-size:11px;color:#64748b;">
                <?php if ($r['cancelled_at']): ?>
                    زمان لغو سفارش: <?= $jalali($r['cancelled_at'], true) ?>
                <?php endif; ?>
            </div>

        </div>

    <?php endforeach; ?>

</div>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
