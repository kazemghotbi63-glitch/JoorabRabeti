<?php

declare(strict_types=1);

/**
 * Rabeti — Customer refund request service.
 *
 * Creates a customer-initiated refund request only after the order has
 * already been cancelled by an authorized operational user. It never
 * creates a bank debit or a completed financial transaction.
 *
 * Requires migrations 050-057, 073, and OrderLifecycleService.php.
 */
final class RefundRequestService
{
    private static function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
    }

    private static function normalizeIban(string $value): string
    {
        // Accept either 24 BBAN digits or the complete IR + 24-digit IBAN.
        // Persian/Arabic numerals, spaces and hyphens are normalized before validation.
        $value = strtoupper(self::normalizeDigits(trim($value)));
        $value = preg_replace('/[\\s\\-]+/u', '', $value) ?? '';
        if (str_starts_with($value, 'IR')) {
            $value = substr($value, 2);
        }

        if (!preg_match('/^\\d{24}$/D', $value)) {
            throw new InvalidArgumentException('شماره شبا ناقص یا نامعتبر است؛ پس از IR باید دقیقاً ۲۴ رقم وارد شود.');
        }

        $iban = 'IR' . $value;
        // ISO 13616 / MOD-97: move BBAN first, then country code (IR = 1827),
        // then the two check digits. A valid IBAN must produce remainder 1.
        $rearranged = substr($value, 2) . '1827' . substr($value, 0, 2);
        $remainder = 0;
        foreach (str_split($rearranged) as $digit) {
            $remainder = (($remainder * 10) + (int)$digit) % 97;
        }
        if ($remainder !== 1) {
            throw new InvalidArgumentException('۲۴ رقم وارد شده، اما شماره شبا از نظر رقم کنترلی معتبر نیست. لطفاً شبا را مستقیماً از همراه‌بانک یا رسید بانکی کپی کنید؛ شماره حساب به‌تنهایی شبا نیست.');
        }

        return $iban;
    }
    /**
     * @return array{request_id:int, request_number:string, amount:int, idempotent:bool}
     */
    public static function createForCancelledOrder(
        PDO $db,
        int $orderId,
        int $userId,
        string $reason,
        string $iban,
        string $accountHolder,
        string $accountNumber,
        string $bankName,
        string $declarationVersion,
        string $declarationText,
        string $ipAddress,
        string $userAgent,
        string $refundMethod = 'sheba',
        string $cardNumber = ''
    ): array {
        $reason = trim($reason);
        $refundMethod = strtolower(trim($refundMethod));
        $accountHolder = trim($accountHolder);
        $accountNumber = $refundMethod === 'cash' ? '' : (preg_replace('/[\s\-]+/u', '', self::normalizeDigits(trim($accountNumber))) ?? '');
        $cardNumber = $refundMethod === 'card_to_card' ? (preg_replace('/[\s\-]+/u', '', self::normalizeDigits(trim($cardNumber))) ?? '') : '';
        $bankName = trim($bankName);
        $declarationVersion = trim($declarationVersion);
        $declarationText = trim($declarationText);

        if (!in_array($refundMethod, ['sheba', 'card_to_card', 'cash'], true)) {
            throw new InvalidArgumentException('روش دریافت وجه را انتخاب کنید.');
        }
        $iban = $refundMethod === 'sheba' ? self::normalizeIban($iban) : '';
        if ($refundMethod === 'card_to_card' && !preg_match('/^\d{16}$/', $cardNumber)) {
            throw new InvalidArgumentException('شماره کارت باید ۱۶ رقم باشد. ارقام فارسی و فاصله نیز قابل قبول است.');
        }
        if ($accountNumber !== '' && !preg_match('/^\d{4,30}$/', $accountNumber)) {
            throw new InvalidArgumentException('شماره حساب باید فقط شامل ۴ تا ۳۰ رقم باشد.');
        }
        if ($refundMethod === 'cash') {
            $iban = '';
            $cardNumber = '';
            $accountNumber = '';
            $bankName = '';
        }

        if ($orderId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('سفارش یا مشتری معتبر نیست.');
        }
        if (mb_strlen($reason) > 2000) {
            throw new InvalidArgumentException('شرح درخواست نباید بیش از ۲۰۰۰ نویسه باشد.');
        }
        if ($reason === '') $reason = 'درخواست مشتری برای استرداد وجه سفارش لغوشده';
        if ($accountHolder === '' || mb_strlen($accountHolder) > 100) {
            throw new InvalidArgumentException('نام صاحب حساب یا دریافت‌کننده وجه الزامی است.');
        }
        if ($declarationVersion === '' || $declarationText === '') {
            throw new InvalidArgumentException('متن اقرارنامه و نسخه آن الزامی است.');
        }

        $db->beginTransaction();
        try {
            // Lock the customer's order to serialize duplicate submissions.
            $orderStmt = $db->prepare(
                "SELECT id, user_id, status FROM orders WHERE id = ? AND user_id = ? FOR UPDATE"
            );
            $orderStmt->execute([$orderId, $userId]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                throw new RuntimeException('سفارش متعلق به این حساب نیست یا پیدا نشد.');
            }
            if ((string)$order['status'] !== 'cancelled') {
                throw new RuntimeException('ابتدا باید سفارش توسط واحد مجاز لغو شود؛ سپس درخواست استرداد ثبت کنید.');
            }

            $invoiceStmt = $db->prepare(
                "SELECT id, invoice_number, status, total FROM invoices WHERE order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE"
            );
            $invoiceStmt->execute([$orderId]);
            $invoice = $invoiceStmt->fetch(PDO::FETCH_ASSOC);
            if (!$invoice) {
                throw new RuntimeException('برای این سفارش فاکتور معتبری پیدا نشد.');
            }
            $invoiceId = (int)$invoice['id'];

            // An open request already exists? Return a clear conflict; never duplicate it.
            $activeStmt = $db->prepare("
                SELECT id, request_number, refund_amount
                FROM refund_requests
                WHERE order_id = ?
                  AND status IN ('pending','approved','partially_paid')
                ORDER BY id DESC
                LIMIT 1
                FOR UPDATE
            ");
            $activeStmt->execute([$orderId]);
            $active = $activeStmt->fetch(PDO::FETCH_ASSOC);
            if ($active) {
                throw new RuntimeException(
                    'برای این سفارش درخواست استرداد باز وجود دارد: ' . (string)$active['request_number']
                );
            }

            $grossPaid = OrderLifecycleService::grossVerifiedPaid($db, $invoiceId);
            $refunded = OrderLifecycleService::refundedTotal($db, $invoiceId);
            $amount = max(0, $grossPaid - $refunded);
            if ($amount <= 0) {
                throw new RuntimeException('برای این سفارش وجه تأییدشده و قابل استردادی ثبت نشده است.');
            }

            $paymentStmt = $db->prepare("
                SELECT ps.id
                FROM payment_submissions ps
                INNER JOIN payment_verifications pv ON pv.payment_submission_id = ps.id
                WHERE ps.invoice_id = ? AND pv.status IN ('verified','adjusted')
                ORDER BY pv.id DESC
                LIMIT 1
            ");
            $paymentStmt->execute([$invoiceId]);
            $sourcePaymentId = $paymentStmt->fetchColumn();
            $sourcePaymentId = $sourcePaymentId !== false ? (int)$sourcePaymentId : null;

            $requestNumber = 'RFD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $token = hash('sha256', $userId . ':' . $orderId . ':' . bin2hex(random_bytes(24)));

            $insert = $db->prepare("
                INSERT INTO refund_requests (
                    request_number, order_id, invoice_id, user_id, type, reason,
                    iban, account_holder, account_number, bank_name, refund_method, card_number,
                    refund_amount, paid_total, status,
                    request_source, customer_request_token, requested_at,
                    declaration_version, declaration_text, consented_at,
                    consented_ip, consented_user_agent, consent_method,
                    source_payment_submission_id
                ) VALUES (
                    ?, ?, ?, ?, 'cancelled_order', ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, 0, 'pending',
                    'customer', ?, NOW(),
                    ?, ?, NOW(), ?, ?, 'web_checkbox', ?
                )
            ");
            $insert->execute([
                $requestNumber,
                $orderId,
                $invoiceId,
                $userId,
                $reason,
                $iban !== '' ? $iban : null,
                $accountHolder,
                $accountNumber !== '' ? $accountNumber : null,
                $bankName !== '' ? $bankName : null,
                $refundMethod,
                $cardNumber !== '' ? $cardNumber : null,
                $amount,
                $token,
                $declarationVersion,
                $declarationText,
                substr($ipAddress, 0, 45),
                substr($userAgent, 0, 500),
                $sourcePaymentId,
            ]);

            $requestId = (int)$db->lastInsertId();
            $db->commit();

            return [
                'request_id' => $requestId,
                'request_number' => $requestNumber,
                'amount' => $amount,
                'idempotent' => false,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
