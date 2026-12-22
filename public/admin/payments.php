<?php

declare(strict_types=1);
/* [FILE] public/admin/payments.php — Financial Center (ادمین) */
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
require_once ROOT_PATH . '/config/settings.php';
require_once ROOT_PATH . '/app/services/SmsService.php';
require_once ROOT_PATH . '/app/services/OrderSmsService.php';
require_once ROOT_PATH . '/app/services/OrderLifecycleService.php';
require_once ROOT_PATH . '/app/services/RefundService.php';
require_admin();

$db = db();
$adminId = (int)($_SESSION['admin_id'] ?? 0);

/* جدول تراکنش سداد با Migration شماره 093 ایجاد می‌شود. */
$hasSadadGatewayTable = false;
try {
    $sadadTableCheck = $db->prepare("
        SELECT COUNT(*)
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = ?
    ");
    $sadadTableCheck->execute(['sadad_gateway_transactions']);
    $hasSadadGatewayTable = (int)$sadadTableCheck->fetchColumn() > 0;
} catch (Throwable $e) {
    $hasSadadGatewayTable = false;
}

/* ═══════════ Helpers ═══════════ */

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$money = static fn($v): string => number_format(max(0, (int)$v)) . ' تومان';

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

    return filter_var(
        $clean,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0]]
    ) ?: 0;
};

$jalali = static function (?string $mysqlDate, bool $withTime = false): string {
    if (!$mysqlDate) {
        return '—';
    }

    $ts = strtotime($mysqlDate);

    if ($ts === false) {
        return '—';
    }

    $gy = (int)date('Y', $ts);
    $gm = (int)date('n', $ts);
    $gd = (int)date('j', $ts);

    $g = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];

    $jy = ($gy <= 1600) ? 0 : 979;

    $gy -= ($gy <= 1600) ? 621 : 1600;

    $gy2 = ($gm > 2) ? $gy + 1 : $gy;

    $d =
        (365 * $gy)
        + intdiv($gy2 + 3, 4)
        - intdiv($gy2 + 99, 100)
        + intdiv($gy2 + 399, 400)
        - 80
        + $gd
        + $g[$gm - 1];

    $jy += 33 * intdiv($d, 12053);
    $d %= 12053;

    $jy += 4 * intdiv($d, 1461);
    $d %= 1461;

    if ($d > 365) {
        $jy += intdiv($d - 1, 365);
        $d = ($d - 1) % 365;
    }

    $jm = ($d < 186)
        ? 1 + intdiv($d, 31)
        : 7 + intdiv($d - 186, 30);

    $jd = 1 + (
        ($d < 186)
        ? $d % 31
        : ($d - 186) % 30
    );

    $out =
        $jy . '/'
        . str_pad((string)$jm, 2, '0', STR_PAD_LEFT) . '/'
        . str_pad((string)$jd, 2, '0', STR_PAD_LEFT);

    return $withTime
        ? $out . ' — ' . date('H:i', $ts)
        : $out;
};

$subStatusLabel = static fn(string $s): string => match ($s) {
    'pending' => 'در انتظار بررسی',
    'verified' => 'تأیید شد',
    'adjusted' => 'اصلاح شد',
    'rejected' => 'رد شد',
    default => $s,
};

$subStatusClass = static fn(string $s): string => match ($s) {
    'pending' => 'warning',
    'verified' => 'success',
    'adjusted' => 'info',
    'rejected' => 'danger',
    default => 'muted',
};

$methodLabel = static fn(string $m): string => match ($m) {
    'sheba' => 'شبا',
    'card_to_card' => 'کارت به کارت',
    'cash' => 'نقدی',
    'cash_receipt' => 'فیش نقدی (قدیمی)',
    'online' => 'درگاه',
    default => $m,
};

$invStatusLabel = static fn(string $s): string => match ($s) {
    'unpaid' => 'پرداخت نشده',
    'partial' => 'پرداخت ناقص',
    'paid' => 'پرداخت کامل',
    'void' => 'باطل',
    default => $s,
};

/* ═══ ارسال SMS تأیید سفارش — فقط بعد از COMMIT ═══ */
$sendOrderApprovedSms = static function (array $fin): void {
    if (empty($fin['order_id']) || empty($fin['order_transitioned_to_processing'])) {
        return;
    }
    try {
        OrderSmsService::orderApproved((int)$fin['order_id'], $fin);
    } catch (Throwable $e) {
        error_log('ORDER APPROVED SMS FAILED: ' . $e->getMessage());
    }
};

/* ═══ نتیجه مالی — COMPUTED از حقیقت (total / paid_total) ═══ */

$reconcile = static function (int $invoiceId) use ($db, $adminId): array {
    return OrderLifecycleService::reconcileVerifiedPayment(
        $db,
        $invoiceId,
        $adminId > 0 ? $adminId : null,
        'admin_finance'
    );
};

$lockPaymentContext = static function (
    int $invoiceId,
    int $submissionId,
    bool $lockVerification = false
) use ($db): string {
    // Match the lifecycle lock order: order -> invoice -> payment submission -> verification.
    $lookup = $db->prepare("SELECT order_id FROM invoices WHERE id = ? LIMIT 1");
    $lookup->execute([$invoiceId]);
    $orderId = $lookup->fetchColumn();

    if ($orderId !== false && $orderId !== null) {
        $orderLock = $db->prepare("SELECT id FROM orders WHERE id = ? LIMIT 1 FOR UPDATE");
        $orderLock->execute([(int)$orderId]);
        if ($orderLock->fetchColumn() === false) {
            throw new RuntimeException('سفارش مرتبط با فاکتور پیدا نشد.');
        }
    }

    $invoiceLock = $db->prepare("SELECT id FROM invoices WHERE id = ? LIMIT 1 FOR UPDATE");
    $invoiceLock->execute([$invoiceId]);
    if ($invoiceLock->fetchColumn() === false) {
        throw new RuntimeException('فاکتور مرتبط با پرداخت پیدا نشد.');
    }

    $submissionLock = $db->prepare("SELECT status FROM payment_submissions WHERE id = ? LIMIT 1 FOR UPDATE");
    $submissionLock->execute([$submissionId]);
    $status = $submissionLock->fetchColumn();
    if ($status === false) {
        throw new RuntimeException('درخواست پرداخت پیدا نشد.');
    }

    if ($lockVerification) {
        $verificationLock = $db->prepare("
            SELECT id
            FROM payment_verifications
            WHERE payment_submission_id = ?
            ORDER BY id ASC
            FOR UPDATE
        ");
        $verificationLock->execute([$submissionId]);
        $verificationLock->fetchAll(PDO::FETCH_COLUMN);
    }

    return (string)$status;
};

/* ═══ CSRF ═══ */

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] =
                bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

$csrf = csrf_token();

/* ═══════════ POST ═══════════ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $csrf,
        (string)($_POST['csrf'] ?? '')
    )) {
        header('Location: /admin/payments');
        exit;
    }

    $action = trim(
        (string)($_POST['action'] ?? '')
    );

    /* ═══ تأیید با مبلغ واقعی ═══ */

    if ($action === 'verify_payment') {

        $subId = (int)(
            $_POST['submission_id'] ?? 0
        );

        $actual = $toEn(
            (string)($_POST['actual_amount'] ?? '')
        );

        $note = trim(
            (string)($_POST['note'] ?? '')
        );

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                SELECT
                    ps.*,
                    i.total AS invoice_total,
                    i.invoice_number
                FROM payment_submissions ps
                INNER JOIN invoices i
                    ON i.id = ps.invoice_id
                WHERE ps.id = ?
            ");

            $stmt->execute([$subId]);

            $sub = $stmt->fetch();

            if (!$sub) {
                throw new RuntimeException(
                    'پرداخت پیدا نشد.'
                );
            }
            $lockedSubmissionStatus = $lockPaymentContext((int)$sub['invoice_id'], $subId);
            if (($sub['method'] ?? '') === 'online') {
                throw new RuntimeException('پرداخت درگاه فقط از طریق تأیید خودکار سداد نهایی می‌شود.');
            }

            if ($lockedSubmissionStatus !== 'pending') {
                throw new RuntimeException(
                    'این پرداخت قبلاً بررسی شده است.'
                );
            }

            if ($actual <= 0) {
                throw new RuntimeException(
                    'مبلغ واقعی باید بیشتر از صفر باشد.'
                );
            }

            $db->prepare("
                INSERT INTO payment_verifications
                (
                    payment_submission_id,
                    invoice_id,
                    verified_amount,
                    status,
                    note,
                    verified_by,
                    verified_at
                )
                VALUES (?,?,?,?,?,?,NOW())
            ")->execute([
                $subId,
                (int)$sub['invoice_id'],
                $actual,
                'verified',
                $note !== '' ? $note : null,
                $adminId
            ]);

            $db->prepare("
                UPDATE payment_submissions
                SET
                    status = 'verified',
                    updated_at = NOW()
                WHERE id = ?
                  AND status = 'pending'
            ")->execute([$subId]);

            /*
             * نتیجه مالی و Transition سفارش
             */
            $fin = $reconcile(
                (int)$sub['invoice_id']
            );
            $fin['payment_submission_id'] = $subId;
            $fin['payment_amount'] = $actual;

            /* تاریخچه — با ستون‌های واقعی جدول */
            $db->prepare("
                INSERT INTO payment_verification_history
                (
                    payment_id,
                    invoice_id,
                    old_amount,
                    new_amount,
                    old_status,
                    new_status,
                    reason,
                    changed_by,
                    ip
                )
                VALUES (?,?,?,?,?,?,?,?,?)
            ")->execute([
                $subId,
                (int)$sub['invoice_id'],
                0,
                $actual,
                'pending',
                'verified',
                ($note !== ''
                    ? $note . ' | '
                    : ''
                )
                    . 'ادعای مشتری: '
                    . number_format(
                        (int)$sub['claimed_amount']
                    ),
                $adminId,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            /*
             * اول تراکنش مالی کاملاً Commit می‌شود.
             */
            $db->commit();

            /*
             * سپس SMS ارسال می‌شود.
             * خطای SMS عملیات مالی را خراب نمی‌کند.
             */
            $sendOrderApprovedSms($fin);

            $msg =
                'تأیید شد — مبلغ واقعی: '
                . $money($actual);

            if (
                (int)$sub['claimed_amount']
                !== $actual
            ) {
                $msg .=
                    ' | ادعای مشتری: '
                    . $money(
                        (int)$sub['claimed_amount']
                    );
            }

            if ($fin['remaining'] > 0) {
                $msg .=
                    ' | بدهکار خودکار: '
                    . $money($fin['remaining']);
            } elseif ($fin['remaining'] < 0) {
                $msg .=
                    ' | بستانکار: '
                    . $money(
                        abs($fin['remaining'])
                    );
            }

            header(
                'Location: /admin/payments?success='
                    . urlencode($msg)
            );

            exit;
        } catch (Throwable $e) {

            if ($db->inTransaction()) {
                $db->rollBack();
            }

            header(
                'Location: /admin/payments?error='
                    . urlencode($e->getMessage())
            );

            exit;
        }
    }

    /* ═══ اصلاح مبلغ تأییدشده ═══ */

    if ($action === 'adjust_payment') {

        $subId = (int)(
            $_POST['submission_id'] ?? 0
        );

        $newAmt = $toEn(
            (string)($_POST['actual_amount'] ?? '')
        );

        $reason = trim(
            (string)($_POST['reason'] ?? '')
        );

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                SELECT
                    ps.*,
                    v.id AS vid,
                    v.verified_amount,
                    i.id AS locked_invoice_id,
                    i.total AS invoice_total
                FROM payment_submissions ps
                INNER JOIN payment_verifications v
                    ON v.payment_submission_id = ps.id
                INNER JOIN invoices i
                    ON i.id = ps.invoice_id
                WHERE ps.id = ?
            ");

            $stmt->execute([$subId]);

            $sub = $stmt->fetch();

            if (!$sub) {
                throw new RuntimeException(
                    'پرداخت پیدا نشد.'
                );
            }
            $lockedSubmissionStatus = $lockPaymentContext((int)$sub['invoice_id'], $subId, true);
            $refresh = $db->prepare("
                SELECT ps.*, v.id AS vid, v.verified_amount,
                       i.id AS locked_invoice_id, i.total AS invoice_total
                FROM payment_submissions ps
                INNER JOIN payment_verifications v ON v.payment_submission_id = ps.id
                INNER JOIN invoices i ON i.id = ps.invoice_id
                WHERE ps.id = ?
                LIMIT 1
            ");
            $refresh->execute([$subId]);
            $sub = $refresh->fetch();
            if (!$sub) {
                throw new RuntimeException('اطلاعات پرداخت برای اصلاح پیدا نشد.');
            }
            if (($sub['method'] ?? '') === 'online') {
                throw new RuntimeException('اصلاح پرداخت درگاه فقط از مسیر تطبیق تراکنش سداد مجاز است.');
            }

            if (
                !in_array(
                    $sub['status'],
                    ['verified', 'adjusted'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'فقط پرداخت تأییدشده قابل اصلاح است.'
                );
            }

            if ($newAmt <= 0) {
                throw new RuntimeException(
                    'مبلغ نامعتبر است.'
                );
            }

            if ($reason === '') {
                throw new RuntimeException(
                    'ثبت دلیل الزامی است.'
                );
            }

            if (
                (int)$sub['verified_amount']
                === $newAmt
            ) {
                throw new RuntimeException(
                    'مبلغ جدید تفاوتی ندارد.'
                );
            }

            $oldAmount =
                (int)$sub['verified_amount'];

            $db->prepare("
                UPDATE payment_verifications
                SET
                    verified_amount = ?,
                    status = 'adjusted',
                    note = ?,
                    verified_by = ?,
                    verified_at = NOW()
                WHERE id = ?
            ")->execute([
                $newAmt,
                $reason,
                $adminId,
                (int)$sub['vid']
            ]);

            /*
             * بازمحاسبه مالی + تشخیص Transition
             */
            $fin = $reconcile(
                (int)$sub['invoice_id']
            );

            $db->prepare("
                INSERT INTO payment_verification_history
                (
                    payment_id,
                    invoice_id,
                    old_amount,
                    new_amount,
                    old_status,
                    new_status,
                    reason,
                    changed_by,
                    ip
                )
                VALUES (?,?,?,?,?,?,?,?,?)
            ")->execute([
                $subId,
                (int)$sub['invoice_id'],
                $oldAmount,
                $newAmt,
                $sub['status'],
                'adjusted',
                $reason,
                $adminId,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            /*
             * اول Commit
             */
            $db->commit();

            /*
             * سپس SMS فقط اگر همین عملیات باعث
             * pending_review → processing شده باشد.
             */
            $sendOrderApprovedSms($fin);

            header(
                'Location: /admin/payments?success='
                    . urlencode(
                        'اصلاح شد: '
                            . $money($oldAmount)
                            . ' ← '
                            . $money($newAmt)
                            . ' | نتیجه فعلی: '
                            . $fin['type']
                            . (
                                $fin['amount'] > 0
                                ? ' ' . $money($fin['amount'])
                                : ''
                            )
                    )
            );

            exit;
        } catch (Throwable $e) {

            if ($db->inTransaction()) {
                $db->rollBack();
            }

            header(
                'Location: /admin/payments?error='
                    . urlencode($e->getMessage())
            );

            exit;
        }
    }

    /* ═══ رد پرداخت ═══ */

    if ($action === 'reject_payment') {

        $subId = (int)(
            $_POST['submission_id'] ?? 0
        );

        $reason = trim(
            (string)($_POST['reason'] ?? '')
        );

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                SELECT
                    ps.*,
                    i.invoice_number
                FROM payment_submissions ps
                INNER JOIN invoices i
                    ON i.id = ps.invoice_id
                WHERE ps.id = ?
            ");

            $stmt->execute([$subId]);

            $sub = $stmt->fetch();

            if (!$sub) {
                throw new RuntimeException(
                    'پرداخت پیدا نشد.'
                );
            }
            $lockedSubmissionStatus = $lockPaymentContext((int)$sub['invoice_id'], $subId);
            if (($sub['method'] ?? '') === 'online') {
                throw new RuntimeException('پرداخت درگاه فقط از طریق تأیید خودکار سداد نهایی می‌شود.');
            }

            if ($lockedSubmissionStatus !== 'pending') {
                throw new RuntimeException(
                    'قبلاً بررسی شده است.'
                );
            }

            if ($reason === '') {
                throw new RuntimeException(
                    'دلیل رد الزامی است.'
                );
            }

            $db->prepare("
                INSERT INTO payment_verifications
                (
                    payment_submission_id,
                    invoice_id,
                    verified_amount,
                    status,
                    note,
                    verified_by,
                    verified_at
                )
                VALUES (?,?,NULL,'rejected',?,?,NOW())
            ")->execute([
                $subId,
                (int)$sub['invoice_id'],
                $reason,
                $adminId
            ]);

            $db->prepare("
                UPDATE payment_submissions
                SET
                    status = 'rejected',
                    updated_at = NOW()
                WHERE id = ?
                  AND status = 'pending'
            ")->execute([$subId]);

            $reconcile(
                (int)$sub['invoice_id']
            );

            $db->prepare("
                INSERT INTO payment_verification_history
                (
                    payment_id,
                    invoice_id,
                    old_amount,
                    new_amount,
                    old_status,
                    new_status,
                    reason,
                    changed_by,
                    ip
                )
                VALUES (?,?,?,?,?,?,?,?,?)
            ")->execute([
                $subId,
                (int)$sub['invoice_id'],
                0,
                0,
                'pending',
                'rejected',
                $reason,
                $adminId,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            $db->commit();

            header(
                'Location: /admin/payments?success='
                    . urlencode('پرداخت رد شد.')
            );

            exit;
        } catch (Throwable $e) {

            if ($db->inTransaction()) {
                $db->rollBack();
            }

            header(
                'Location: /admin/payments?error='
                    . urlencode($e->getMessage())
            );

            exit;
        }
    }

    /* ═══ تسویه بستانکاری + علامت‌گذاری درخواست بازگشت وجه ═══
     * رفع یافته‌های ۴ و ۵: ثبت عودت فقط از RefundService انجام می‌شود؛
     * محاسبهٔ مانده واحد است (همهٔ تراکنش‌های عودتی تکمیل‌شده کم می‌شوند)،
     * درخواست عودت فقط با مقایسهٔ مبلغِ پرداخت‌شده با مبلغ درخواست،
     * paid می‌شود (پرداخت جزئی → partially_paid).
     */

    if ($action === 'settle_creditor') {

        $invoiceId = (int)(
            $_POST['invoice_id'] ?? 0
        );

        $amount = $toEn(
            (string)($_POST['amount'] ?? '')
        );

        $method = trim(
            (string)($_POST['method'] ?? '')
        );

        $docNo = trim(
            (string)($_POST['document_no'] ?? '')
        );

        $refNo = trim(
            (string)($_POST['reference_no'] ?? '')
        );

        /* روش‌های قابل قبول — منطبق با ENUM مرجع (migration 100) */
        $allowedSettlementMethods = [
            'sheba',
            'card_to_card',
            'cash',
            'online'
        ];

        try {
            if (!in_array($method, $allowedSettlementMethods, true)) {
                throw new RuntimeException('روش تسویه نامعتبر است.');
            }

            $result = RefundService::registerRefund(
                $db,
                $invoiceId,
                $amount,
                $method,
                $docNo,
                $refNo,
                $adminId,
                null,
                'settle_creditor | مرکز مالی'
            );

            // ⭐ بازمحاسبه مالی بعد از ثبت عودت
            $fin = $reconcile($invoiceId);

            $successMsg = ($fin['remaining'] <= 0)
                ? 'بستانکاری کاملاً تسویه شد.'
                : 'تسویه ثبت شد. ماندهٔ بستانکاری: ' . number_format($fin['remaining']) . ' تومان';

            if ($result['request_status'] === 'partially_paid') {
                $successMsg .= ' (درخواست عودت مشتری: پرداخت جزئی — در صف باقی می‌ماند)';
            } elseif ($result['request_status'] === 'paid') {
                $successMsg .= ' (درخواست عودت مشتری: تسویه کامل)';
            }

            header(
                'Location: /admin/payments?success='
                    . urlencode($successMsg)
            );

            exit;
        } catch (Throwable $e) {

            header(
                'Location: /admin/payments?error='
                    . urlencode($e->getMessage())
            );

            exit;
        }
    }

    header('Location: /admin/payments');
    exit;
}

/* ═══════════ فیلترها — شامل بدهکار/بستانکار/تسویه ═══════════ */

$filter = trim(
    (string)($_GET['filter'] ?? 'all')
);

$allowedFilters = [
    'all',
    'pending',
    'verified',
    'rejected',
    'debtor',
    'creditor',
    'settled'
];

if (!in_array(
    $filter,
    $allowedFilters,
    true
)) {
    $filter = 'all';
}

$search = trim(
    (string)($_GET['q'] ?? '')
);

/* ═══════════ آمار ═══════════ */

$stats = [
    'pending' => (int)$db->query("
        SELECT COUNT(*)
        FROM payment_submissions
        WHERE status='pending' AND method<>'online'
    ")->fetchColumn(),

    'verified' => (int)$db->query("
        SELECT COUNT(*)
        FROM payment_submissions
        WHERE status='verified'
    ")->fetchColumn(),

    'rejected' => (int)$db->query("
        SELECT COUNT(*)
        FROM payment_submissions
        WHERE status='rejected'
    ")->fetchColumn(),

    'debtor' => (int)$db->query("
        SELECT COUNT(*)
        FROM invoices
        WHERE reconciliation_type='debtor'
          AND reconciliation_amount>0
    ")->fetchColumn(),

    'creditor' => (int)$db->query("
        SELECT COUNT(*)
        FROM invoices
        WHERE reconciliation_type='creditor'
          AND reconciliation_amount>0
    ")->fetchColumn(),

    'settled' => (int)$db->query("
        SELECT COUNT(*)
        FROM invoices
        WHERE reconciliation_type='settled'
    ")->fetchColumn(),
];

/* ═══════════ لیست فاکتورها — یک ردیف برای هر فاکتور ═══════════ */

$where = [];
$params = [];

switch ($filter) {

    case 'pending':
        $where[] = "
            EXISTS (
                SELECT 1
                FROM payment_submissions f
                WHERE f.invoice_id=i.id
                  AND f.status='pending' AND f.method<>'online'
            )
        ";
        break;

    case 'verified':
        $where[] = "
            EXISTS (
                SELECT 1
                FROM payment_submissions f
                WHERE f.invoice_id=i.id
                  AND f.status='verified'
            )
        ";
        break;

    case 'rejected':
        $where[] = "
            EXISTS (
                SELECT 1
                FROM payment_submissions f
                WHERE f.invoice_id=i.id
                  AND f.status='rejected'
            )
        ";
        break;

    case 'debtor':
        $where[] = "
            i.reconciliation_type='debtor'
            AND i.reconciliation_amount>0
        ";
        break;

    case 'creditor':
        $where[] = "
            i.reconciliation_type='creditor'
            AND i.reconciliation_amount>0
        ";
        break;

    case 'settled':
        $where[] = "
            i.reconciliation_type='settled'
        ";
        break;
}

if ($search !== '') {

    $where[] = "
        (
            i.invoice_number LIKE ?
            OR o.order_number LIKE ?
            OR u.full_name LIKE ?
            OR u.mobile LIKE ?
            OR u.company_name LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    array_push(
        $params,
        $like,
        $like,
        $like,
        $like,
        $like
    );
}

$whereSql = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

$stmt = $db->prepare("
    SELECT
        i.id,
        i.invoice_number,
        i.total,
        i.paid_total,
        i.status AS invoice_status,
        i.reconciliation_type,
        i.reconciliation_amount,
        i.issued_at,
        o.order_number,
        o.status AS order_status,
        u.full_name,
        u.mobile,
        u.company_name,

        (
            SELECT COALESCE(SUM(ps.claimed_amount),0)
            FROM payment_submissions ps
            WHERE ps.invoice_id=i.id
              AND ps.status='pending' AND ps.method<>'online'
        ) AS pending_amount,

        (
            SELECT COUNT(*)
            FROM payment_submissions ps
            WHERE ps.invoice_id=i.id
        ) AS submission_count

    FROM invoices i

    INNER JOIN orders o
        ON o.id = i.order_id

    INNER JOIN users u
        ON u.id = i.user_id

    {$whereSql}

    ORDER BY
        (i.reconciliation_type='debtor') DESC,

        (
            EXISTS (
                SELECT 1
                FROM payment_submissions p2
                WHERE p2.invoice_id=i.id
                  AND p2.status='pending' AND p2.method<>'online'
            )
        ) DESC,

        i.issued_at DESC

    LIMIT 100
");

$stmt->execute($params);

$invoices = $stmt->fetchAll();

$success = trim(
    (string)($_GET['success'] ?? '')
);

$error = trim(
    (string)($_GET['error'] ?? '')
);

$recLabels = [
    'debtor' => 'بدهکار',
    'creditor' => 'بستانکار',
    'settled' => 'تسویه'
];

$recClasses = [
    'debtor' => 'danger',
    'creditor' => 'info',
    'settled' => 'success'
];

$pageTitle = 'مرکز مالی';
$activeMenu = 'payments';

ob_start();
?>

<div class="finc">

    <?php if (!$hasSadadGatewayTable): ?>
        <div class="finc-alert err">
            ⚠️ جدول تراکنش‌های درگاه سداد هنوز در دیتابیس ساخته نشده است. برای فعال‌شدن نمایش و تطبیق پرداخت‌های آنلاین، فایل database/093_sadad_gateway_transactions.sql را یک‌بار در دیتابیس اجرا کنید.
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="finc-alert ok">
            ✅ <?= $h($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="finc-alert err">
            ⚠️ <?= $h($error) ?>
        </div>
    <?php endif; ?>

    <!-- ═══ آمار — شامل بدهکار/بستانکار/تسویه ═══ -->

    <div class="finc-stats">

        <div class="finc-stat">
            <span>در انتظار بررسی</span>
            <strong><?= number_format($stats['pending']) ?></strong>
        </div>

        <div class="finc-stat">
            <span>تأییدشده</span>
            <strong><?= number_format($stats['verified']) ?></strong>
        </div>

        <div class="finc-stat">
            <span>ردشده</span>
            <strong><?= number_format($stats['rejected']) ?></strong>
        </div>

        <div class="finc-stat hot">
            <span>بدهکار</span>
            <strong><?= number_format($stats['debtor']) ?></strong>
        </div>

        <div class="finc-stat">
            <span>بستانکار</span>
            <strong><?= number_format($stats['creditor']) ?></strong>
        </div>

        <div class="finc-stat">
            <span>تسویه</span>
            <strong><?= number_format($stats['settled']) ?></strong>
        </div>

    </div>

    <!-- ═══ فیلتر — هفت حالت کامل ═══ -->

    <div class="finc-toolbar">

        <?php

        $filters = [
            'all'      => 'همه',
            'pending'  => 'در انتظار بررسی',
            'verified' => 'تأییدشده',
            'rejected' => 'ردشده',
            'debtor'   => 'بدهکار',
            'creditor' => 'بستانکار',
            'settled'  => 'تسویه',
        ];

        foreach ($filters as $k => $lbl):

            $url = '/admin/payments'
                . ($k !== 'all'
                    ? '?filter=' . $k
                    : '');

        ?>

            <a
                href="<?= $url ?>"
                class="finc-filter <?= $filter === $k ? 'on' : '' ?>">
                <?= $lbl ?>
            </a>

        <?php endforeach; ?>

        <form
            method="get"
            class="finc-search">

            <?php if ($filter !== 'all'): ?>

                <input
                    type="hidden"
                    name="filter"
                    value="<?= $h($filter) ?>">

            <?php endif; ?>

            <input
                type="text"
                name="q"
                value="<?= $h($search) ?>"
                placeholder="فاکتور / سفارش / مشتری / موبایل">

            <button type="submit" class="btn btn-orange btn-sm">جستجو</button>

        </form>

    </div>

    <!-- ═══ فاکتورها ═══ -->

    <?php if (!$invoices): ?>

        <div class="finc-empty">
            با فیلتر فعلی فاکتوری وجود ندارد.
        </div>

    <?php endif; ?>

    <?php foreach ($invoices as $inv):

        $invId = (int)$inv['id'];

        $invTotal = (int)$inv['total'];

        $paidTotal = max(0, OrderLifecycleService::grossVerifiedPaid($db, $invId) - OrderLifecycleService::refundedTotal($db, $invId));

        $pending = (int)$inv['pending_amount'];

        $remaining = $invTotal - $paidTotal;

        /* نتیجه مالی — COMPUTED (منبع حقیقت) */

        if ($remaining > 0) {

            $recKey = 'debtor';
            $recType = 'بدهکار';
            $recAmount = $remaining;
            $recClass = 'danger';
        } elseif ($remaining < 0) {

            $recKey = 'creditor';
            $recType = 'بستانکار';
            $recAmount = abs($remaining);
            $recClass = 'info';
        } else {

            $recKey = 'settled';
            $recType = 'تسویه';
            $recAmount = 0;
            $recClass = 'success';
        }

        /* پرداخت‌های این فاکتور */

        if ($hasSadadGatewayTable) {
            $paymentSql = "
                SELECT
                    ps.*,
                    CASE WHEN ps.method='online' THEN CASE WHEN ps.status='verified' AND gt.status='verified' AND gt.verify_res_code IN (0,100) AND gt.verified_at IS NOT NULL AND COALESCE(gt.token,'')<>'' AND gt.verified_amount_rials>0 AND gt.verified_amount_rials=gt.amount_rials AND gt.amount_rials=gt.amount_toman*10 AND gt.amount_toman=ps.claimed_amount THEN gt.amount_toman END ELSE v.verified_amount END AS verified_amount,
                    CASE WHEN ps.method='online' THEN CASE WHEN ps.status='verified' AND gt.status='verified' AND gt.verify_res_code IN (0,100) AND gt.verified_at IS NOT NULL AND COALESCE(gt.token,'')<>'' AND gt.verified_amount_rials>0 AND gt.verified_amount_rials=gt.amount_rials AND gt.amount_rials=gt.amount_toman*10 AND gt.amount_toman=ps.claimed_amount THEN 'verified' END ELSE v.status END AS v_status,
                    COALESCE(v.note, CASE WHEN gt.status='verified' THEN 'تأیید خودکار از درگاه سداد' END) AS v_note,
                    COALESCE(v.verified_at, gt.verified_at) AS verified_at,
                    COALESCE(vu.full_name, CASE WHEN gt.status='verified' THEN 'درگاه سداد' END) AS verifier_name,
                    gt.retrieval_ref_no,
                    gt.system_trace_no
                FROM payment_submissions ps
                LEFT JOIN payment_verifications v ON v.payment_submission_id = ps.id
                LEFT JOIN sadad_gateway_transactions gt ON gt.payment_submission_id = ps.id
                LEFT JOIN users vu ON vu.id = v.verified_by
                WHERE ps.invoice_id = ?
                ORDER BY ps.id DESC
            ";
        } else {
            $paymentSql = "
                SELECT
                    ps.*,
                    CASE WHEN ps.method<>'online' THEN v.verified_amount END AS verified_amount,
                    v.status AS v_status,
                    v.note AS v_note,
                    v.verified_at AS verified_at,
                    vu.full_name AS verifier_name,
                    NULL AS retrieval_ref_no,
                    NULL AS system_trace_no
                FROM payment_submissions ps
                LEFT JOIN payment_verifications v ON v.payment_submission_id = ps.id
                LEFT JOIN users vu ON vu.id = v.verified_by
                WHERE ps.invoice_id = ?
                ORDER BY ps.id DESC
            ";
        }
        $stmt = $db->prepare($paymentSql);
        $stmt->execute([$invId]);

        $subs = $stmt->fetchAll();

        /* تاریخچه — با ستون‌های واقعی */

        $stmt = $db->prepare("
            SELECT
                h.*,
                u.full_name AS changer
            FROM payment_verification_history h

            LEFT JOIN users u
                ON u.id = h.changed_by

            WHERE h.invoice_id = ?

            ORDER BY h.id DESC

            LIMIT 15
        ");

        $stmt->execute([$invId]);

        $histories = $stmt->fetchAll();

        /*
         * اصلاح مبلغ تأییدشده فقط برای فاکتور بدهکار مجاز است.
         *
         * اگر فاکتور بستانکار باشد، مبلغ تأییدشده نباید دوباره «اصلاح»
         * شود؛ بلکه اضافه‌پرداخت باید از مسیر «تسویه بستانکاری» ثبت شود.
         */

        $canAdjust = ($remaining > 0);

        /*
         * مبلغ بستانکاری واقعی که باید به مشتری تسویه شود.
         * این مبلغ از همان منبع حقیقت مالی می‌آید:
         * total - paid_total
         */

        $creditorAmount =
            $remaining < 0
            ? abs($remaining)
            : 0;

        /* روش‌های قابل ثبت برای تسویه بستانکاری — منطبق با ENUM مرجع */
        $settlementMethods = [
            'sheba'        => 'شبا',
            'card_to_card' => 'کارت به کارت',
            'cash'         => 'نقدی',
            'online'       => 'درگاه',
        ];

    ?>

        <div class="finc-card">

            <div class="finc-head">

                <div>

                    <div class="finc-inv">

                        <span dir="ltr">
                            <?= $h($inv['invoice_number']) ?>
                        </span>

                        <small dir="ltr">
                            سفارش:
                            <?= $h($inv['order_number']) ?>
                            ·
                            <?= $h(
                                $invStatusLabel(
                                    $inv['invoice_status']
                                )
                            ) ?>
                        </small>

                    </div>

                </div>

                <div class="finc-cust">

                    <b>
                        <?= $h($inv['full_name']) ?>
                    </b>

                    <?= $h(
                        $inv['company_name'] ?: ''
                    ) ?>

                    ·

                    <span dir="ltr">
                        <?= $h($inv['mobile']) ?>
                    </span>

                </div>

            </div>

            <div class="finc-grid">

                <div class="finc-box">

                    <span>مبلغ فاکتور</span>

                    <strong>
                        <?= $money($invTotal) ?>
                    </strong>

                </div>

                <div class="finc-box ok">

                    <span>پرداخت تأییدشده</span>

                    <strong>
                        <?= $money($paidTotal) ?>
                    </strong>

                </div>

                <div class="finc-box <?= $pending > 0 ? 'hot' : '' ?>">

                    <span>
                        در انتظار بررسی (ادعا)
                    </span>

                    <strong>
                        <?= $pending > 0
                            ? $money($pending)
                            : '—'
                        ?>
                    </strong>

                </div>

                <div class="finc-box <?= $remaining > 0
                                            ? 'deb'
                                            : ($remaining < 0
                                                ? 'info'
                                                : 'ok')
                                        ?>">

                    <span>
                        <?= $remaining < 0
                            ? 'بستانکاری قابل تسویه'
                            : 'مانده قطعی'
                        ?>
                    </span>

                    <strong>
                        <?= $money(abs($remaining)) ?>
                    </strong>

                </div>

            </div>

            <div class="admin-payments__creditor-settlement">

                <span
                    class="finc-badge <?= $recClasses[$recKey] ?? 'muted' ?>">

                    نتیجه سیستمی:

                    <?= $recLabels[$recKey] ?? '—' ?>

                    <?= $recAmount > 0
                        ? ' — ' . $money($recAmount)
                        : ''
                    ?>

                </span>

                <span class="finc-badge muted">

                    صدور:
                    <?= $jalali($inv['issued_at']) ?>

                </span>

            </div>

            <?php if (
                $remaining < 0
                && $creditorAmount > 0
            ): ?>

                <!-- ═══ تسویه بستانکاری — مسیر مستقل از اصلاح پرداخت ═══ -->

                <div
                   class="finc-creditor-settlement admin-payments__settlement-panel"
                   >

                    <div class="admin-payments__settlement-header"
                       >

                        <div>

                            <strong class="admin-payments__settlement-title"
                               >
                                تسویه بستانکاری مشتری
                            </strong>

                            <span class="admin-payments__settlement-description"
                               >
                                این مبلغ اضافه‌پرداخت مشتری است و باید به حساب او برگشت داده شود.
                            </span>

                        </div>

                        <div class="admin-payments__settlement-amount"
                           >
                            مبلغ قابل تسویه:
                            <?= $money($creditorAmount) ?>
                        </div>

                    </div>

                    <form
                        method="post"
                       class="finc-verify admin-payments__verification-form"
                       >

                        <input
                            type="hidden"
                            name="csrf"
                            value="<?= $h($csrf) ?>">

                        <input
                            type="hidden"
                            name="action"
                            value="settle_creditor">

                        <input
                            type="hidden"
                            name="invoice_id"
                            value="<?= $invId ?>">

                        <div>

                            <label class="admin-payments__field-label"
                               >
                                مبلغ بازگشت
                            </label>

                            <input
                                type="number"
                                name="amount"
                                min="1"
                                max="<?= $creditorAmount ?>"
                                required
                                value="<?= $creditorAmount ?>"
                                placeholder="مبلغ تسویه">

                        </div>

                        <div>

                            <label class="admin-payments__field-label"
                               >
                                روش تسویه
                            </label>

                            <select class="admin-payments__field-control"
                                name="method"
                                required
                               >

                                <option value="">
                                    انتخاب روش
                                </option>

                                <?php foreach (
                                    $settlementMethods
                                    as $methodKey => $methodText
                                ): ?>

                                    <option
                                        value="<?= $h($methodKey) ?>">
                                        <?= $h($methodText) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div>

                            <label class="admin-payments__field-label"
                               >
                                شماره سند
                            </label>

                            <input
                                type="text"
                                name="document_no"
                                placeholder="مثلاً سند مالی 1258">

                        </div>

                        <div>

                            <label class="admin-payments__field-label"
                               >
                                شماره پیگیری / تراکنش
                            </label>

                            <input
                                type="text"
                                name="reference_no"
                                placeholder="شماره پیگیری بانک">

                        </div>

                        <button
                            type="submit"
                           class="go admin-payments__action--primary"
                           
                            onclick="return confirm('آیا مبلغ <?= $h($money($creditorAmount)) ?> به مشتری تسویه شده است؟');">
                            ثبت تسویه بستانکاری
                        </button>

                    </form>

                </div>

            <?php endif; ?>

            <?php foreach ($subs as $s): ?>

                <div
                    class="finc-sub <?= $s['status'] === 'pending'
                                        ? 'pending'
                                        : ''
                                    ?>">

                    <div class="finc-sub-head">

                        <div
                           class="finc-meta admin-payments__meta"
                           >

                            <b>
                                <?= $h(
                                    $methodLabel(
                                        $s['method']
                                    )
                                ) ?>
                            </b>

                            <span>
                                <?= ($s['method'] ?? '') === 'online' ? 'مبلغ درخواست درگاه:' : 'ادعا:' ?>
                                <b>
                                    <?= $money(
                                        (int)$s['claimed_amount']
                                    ) ?>
                                </b>
                            </span>

                            <?php if ($s['reference_no']): ?>

                                <span dir="ltr">
                                    پیگیری:
                                    <?= $h(
                                        $s['reference_no']
                                    ) ?>
                                </span>

                            <?php endif; ?>

                            <?php if ($s['receipt_path']): ?>

                                <a
                                    href="<?= $h(private_file_url($s['receipt_path'])) ?>"
                                    target="_blank">
                                    🖼 فیش
                                </a>

                            <?php endif; ?>

                            <span>
                                <?= $jalali(
                                    $s['created_at'],
                                    true
                                ) ?>
                            </span>

                        </div>

                        <span
                            class="finc-badge <?= $subStatusClass(($s['method'] === 'online' && $s['status'] === 'verified' && $s['verified_amount'] === null) ? 'pending' : $s['status']) ?>">
                            <?= $h(
                                (($s['method'] ?? '') === 'online' && $s['status'] === 'pending') ? 'در انتظار نتیجه بانک' : (($s['method'] === 'online' && $s['status'] === 'verified' && $s['verified_amount'] === null) ? 'فاقد تأیید بانک؛ نیازمند تطبیق' : $subStatusLabel($s['status']))
                            ) ?>
                        </span>

                    </div>

                    <?php if (
                        $s['verified_amount'] !== null
                    ): ?>

                        <div class="finc-note">

                            تأیید مالی:

                            <b>
                                <?= $money(
                                    (int)$s['verified_amount']
                                ) ?>
                            </b>

                            <?php if ($s['v_note']): ?>

                                —
                                <?= $h($s['v_note']) ?>

                            <?php endif; ?>

                            <?php if ($s['verifier_name']): ?>

                                (
                                <?= $h(
                                    $s['verifier_name']
                                ) ?>

                                —

                                <?= $jalali(
                                    $s['verified_at'],
                                    true
                                ) ?>
                                )

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                    <?php if (
                        $s['status'] === 'pending'
                    ): ?>
                        <?php if (($s['method'] ?? '') === 'online'): ?>
                            <div class="admin-payments__status-note" role="status">درخواست بانکی در انتظار تعیین تکلیف است؛ این مبلغ دریافتی نیست و بررسی دستی مجاز نیست.</div>
                        <?php else: ?>

                        <form
                            method="post"
                            class="finc-verify">

                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= $h($csrf) ?>">

                            <input
                                type="hidden"
                                name="action"
                                value="verify_payment">

                            <input
                                type="hidden"
                                name="submission_id"
                                value="<?= (int)$s['id'] ?>">

                            <label class="admin-payments__field-label--compact"
                               >
                                مبلغ واقعی بانک:
                            </label>

                            <input
                                type="text"
                                name="actual_amount"
                                id="actualAmount"
                                inputmode="numeric"
                                required
                                placeholder="مبلغ رسید بانکی">
                            <script>
                                document.getElementById('actualAmount').addEventListener('input', function(e) {
                                    // فقط رقم نگه دار
                                    let value = this.value.replace(/[^\d]/g, '');
                                    // جداکننده هزارگان
                                    if (value) {
                                        this.value = Number(value).toLocaleString('en-US');
                                    }
                                });
                            </script>

                            <input
                                type="text"
                                name="note"
                                placeholder="توضیح مالی (اختیاری)">

                            <button
                                type="submit"
                                class="go">
                                ✓ تأیید و ثبت
                            </button>

                        </form>

                        <form
                            method="post"
                            class="finc-verify">

                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= $h($csrf) ?>">

                            <input
                                type="hidden"
                                name="action"
                                value="reject_payment">

                            <input
                                type="hidden"
                                name="submission_id"
                                value="<?= (int)$s['id'] ?>">

                            <input
                                type="text"
                                name="reason"
                                required
                                placeholder="دلیل رد (الزامی)">

                            <button
                                type="submit"
                                class="no">
                                ✗ رد
                            </button>

                        </form>

                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if (
                        in_array(
                            $s['status'],
                            ['verified', 'adjusted'],
                            true
                        )
                        && $s['method'] !== 'online'
                        && $canAdjust
                    ): ?>

                        <form
                            method="post"
                            class="finc-verify">

                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= $h($csrf) ?>">

                            <input
                                type="hidden"
                                name="action"
                                value="adjust_payment">

                            <input
                                type="hidden"
                                name="submission_id"
                                value="<?= (int)$s['id'] ?>">

                            <label class="admin-payments__field-label--compact"
                               >
                                اصلاح مبلغ تأییدشده:
                            </label>

                            <input
                                type="number"
                                name="actual_amount"
                                min="1"
                                required
                                value="<?= (int)$s['verified_amount'] ?>">

                            <input
                                type="text"
                                name="reason"
                                required
                                placeholder="دلیل اصلاح (الزامی)">

                            <button
                                type="submit"
                               class="go admin-payments__action--primary-compact"
                               >
                                ثبت اصلاح
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

            <?php if ($histories): ?>

                <details class="finc-hist">

                    <summary>
                        📜 تاریخچه مالی
                        (<?= count($histories) ?>)
                    </summary>

                    <ul>

                        <?php foreach (
                            $histories
                            as $hh
                        ): ?>

                            <li>

                                <?= $jalali(
                                    $hh['changed_at'],
                                    true
                                ) ?>

                                —

                                <?= $h(
                                    $hh['changer'] ?? '—'
                                ) ?>:

                                <?= number_format(
                                    (int)(
                                        $hh['old_amount']
                                        ?? 0
                                    )
                                ) ?>

                                ←

                                <?= number_format(
                                    (int)(
                                        $hh['new_amount']
                                        ?? 0
                                    )
                                ) ?>

                                <?= !empty($hh['reason'])
                                    ? ' — ' . $h(
                                        $hh['reason']
                                    )
                                    : ''
                                ?>

                            </li>

                        <?php endforeach; ?>

                    </ul>

                </details>

            <?php endif; ?>

            <div class="finc-links">

                <a
                    href="/invoice-print?inv=<?= $h($inv['invoice_number']) ?>"
                    target="_blank">
                    🧾 فاکتور
                </a>

                <a
                    href="/invoice-pdf.php?inv=<?= $h($inv['invoice_number']) ?>"
                    target="_blank">
                    📄 PDF
                </a>

            </div>

        </div>

    <?php endforeach; ?>

</div>

<?php

$content = ob_get_clean();
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-payments.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-payments.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
