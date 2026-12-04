<?php
declare(strict_types=1);

require_once __DIR__ . '/OrderLifecycleService.php';

/**
 * Phase 062: two-step refund payment workflow.
 * "issued" is an instruction only. A completed financial refund is inserted
 * only after an administrator confirms that the bank transfer really happened.
 */
final class RefundInstructionService
{
    private const METHODS = ['sheba','card_to_card','cash','online'];

    private static function audit(PDO $db, int $adminId, string $action, string $reason, array $context, int $entityId): void
    {
        $s=$db->prepare("INSERT INTO audit_logs (user_id,action,reason,context,entity,entity_id,ip) VALUES (?,?,?,?, 'refund_payment_instruction', ?, ?)");
        $s->execute([$adminId,$action,$reason,json_encode($context,JSON_UNESCAPED_UNICODE),$entityId,$_SERVER['REMOTE_ADDR']??null]);
    }

    public static function approveRequest(PDO $db, int $requestId, int $adminId, string $note=''): void
    {
        if ($requestId<=0 || $adminId<=0) throw new InvalidArgumentException('شناسه درخواست یا مدیر نامعتبر است.');
        $db->beginTransaction();
        try {
            $s=$db->prepare("SELECT * FROM refund_requests WHERE id=? FOR UPDATE");
            $s->execute([$requestId]); $r=$s->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new RuntimeException('درخواست استرداد پیدا نشد.');
            if (!in_array($r['status'],['pending','approved','partially_paid'],true)) throw new RuntimeException('وضعیت این درخواست قابل تأیید نیست.');
            if ((int)$r['paid_total'] >= (int)$r['refund_amount']) throw new RuntimeException('این درخواست قبلاً تسویه شده است.');
            $db->prepare("UPDATE refund_requests SET status='approved',reviewed_by=?,reviewed_at=NOW(),admin_note=CONCAT(COALESCE(admin_note,''),?) WHERE id=?")
                ->execute([$adminId,$note!==''?"\nتأیید فاز ۰۶۲: ".$note:'',$requestId]);
            self::audit($db,$adminId,'refund.request_approved','درخواست استرداد برای صدور دستور پرداخت تأیید شد',['request_id'=>$requestId,'amount'=>(int)$r['refund_amount']],$requestId);
            $db->commit();
        } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
    }

    public static function issue(PDO $db, int $requestId, int $amount, string $method, int $adminId): int
    {
        if ($requestId<=0 || $amount<=0 || $adminId<=0) throw new InvalidArgumentException('اطلاعات دستور پرداخت معتبر نیست.');
        if (!in_array($method,self::METHODS,true)) throw new InvalidArgumentException('روش پرداخت معتبر نیست.');
        $db->beginTransaction();
        try {
            $s=$db->prepare("SELECT * FROM refund_requests WHERE id=? FOR UPDATE");
            $s->execute([$requestId]); $r=$s->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new RuntimeException('درخواست استرداد پیدا نشد.');
            if (!in_array($r['status'],['approved','partially_paid'],true)) throw new RuntimeException('ابتدا درخواست باید توسط مالی تأیید شود.');
            $remaining=max(0,(int)$r['refund_amount']-(int)$r['paid_total']);
            $open=$db->prepare("SELECT COALESCE(SUM(amount),0) FROM refund_payment_instructions WHERE refund_request_id=? AND status='issued'");
            $open->execute([$requestId]); $alreadyIssued=(int)$open->fetchColumn();
            $available=max(0,$remaining-$alreadyIssued);
            if ($amount>$available) throw new RuntimeException('مبلغ دستور از مانده قابل صدور بیشتر است: '.number_format($available));
            if ($amount<=0) throw new RuntimeException('مبلغ دستور باید بیشتر از صفر باشد.');
            $requestedMethod = (string)($r['refund_method'] ?? 'sheba');
            if ($method !== $requestedMethod) {
                throw new RuntimeException('روش دستور پرداخت باید مطابق روش دریافت انتخاب‌شده توسط مشتری باشد.');
            }
            if ($method === 'sheba' && empty($r['iban'])) {
                throw new RuntimeException('شماره شبای مقصد در درخواست مشتری ثبت نشده است.');
            }
            if ($method === 'card_to_card' && empty($r['card_number'])) {
                throw new RuntimeException('شماره کارت مقصد در درخواست مشتری ثبت نشده است.');
            }
            if ($method === 'cash' && (!empty($r['iban']) || !empty($r['card_number']))) {
                throw new RuntimeException('درخواست نقدی نباید اطلاعات مقصد بانکی داشته باشد.');
            }
            $invoice=$db->prepare("SELECT invoice_number FROM invoices WHERE id=? FOR UPDATE");
            $invoice->execute([(int)$r['invoice_id']]); $invoiceNo=(string)$invoice->fetchColumn();
            if ($invoiceNo==='') throw new RuntimeException('فاکتور مرتبط با درخواست پیدا نشد.');
            $paidGross=OrderLifecycleService::grossVerifiedPaid($db,(int)$r['invoice_id']);
            $alreadyRefunded=OrderLifecycleService::refundedTotal($db,(int)$r['invoice_id']);
            $openInvoice=$db->prepare("SELECT COALESCE(SUM(amount),0) FROM refund_payment_instructions WHERE invoice_id=? AND status='issued'");
            $openInvoice->execute([(int)$r['invoice_id']]); $invoiceOpen=(int)$openInvoice->fetchColumn();
            $invoiceAvailable=max(0,$paidGross-$alreadyRefunded-$invoiceOpen);
            if($amount>$invoiceAvailable) throw new RuntimeException('مبلغ دستور از سقف قابل استرداد فاکتور بیشتر است: '.number_format($invoiceAvailable));
            $number='RPI-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
            $db->prepare("
                INSERT INTO refund_payment_instructions
                (instruction_number,refund_request_id,invoice_id,user_id,amount,
                 destination_bank_name,destination_account_holder,destination_iban,destination_account_number,
                 destination_card_number,method,status,issued_by,issued_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,'issued',?,NOW())
            ")->execute([
                $number,$requestId,(int)$r['invoice_id'],(int)$r['user_id'],$amount,
                $r['bank_name']??null,$r['account_holder']??null,$r['iban']??null,$r['account_number']??null,$r['card_number']??null,
                $method,$adminId
            ]);
            $id=(int)$db->lastInsertId();
            self::audit($db,$adminId,'refund.instruction_issued','دستور پرداخت صادر شد؛ هنوز به‌معنای انتقال وجه نیست.',[
                'instruction_id'=>$id,'instruction_number'=>$number,'request_id'=>$requestId,'invoice_number'=>$invoiceNo,
                'amount'=>$amount,'method'=>$method,'destination_iban'=>$r['iban']??null,'destination_card_number'=>$r['card_number']??null
            ],$id);
            $db->commit();
            return $id;
        } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
    }

    public static function confirm(PDO $db, int $instructionId, int $adminId, string $documentNo, string $referenceNo): int
    {
        if ($instructionId<=0 || $adminId<=0) throw new InvalidArgumentException('شناسه دستور یا مدیر نامعتبر است.');
        $documentNo=trim($documentNo); $referenceNo=trim($referenceNo);
        if ($documentNo==='' && $referenceNo==='') throw new InvalidArgumentException('شماره سند بانکی یا رسید تحویل نقدی / شماره پیگیری الزامی است.');
        $db->beginTransaction();
        try {
            $s=$db->prepare("SELECT * FROM refund_payment_instructions WHERE id=? FOR UPDATE");
            $s->execute([$instructionId]); $p=$s->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new RuntimeException('دستور پرداخت پیدا نشد.');
            if ($p['status']==='confirmed' && !empty($p['financial_transaction_id'])) {
                $db->commit(); return (int)$p['financial_transaction_id'];
            }
            if ($p['status']!=='issued') throw new RuntimeException('فقط دستور صادرشده و پرداخت‌نشده قابل تأیید است.');
            $isCashHandover = (string)($p['method'] ?? '') === 'cash';

            $reqS=$db->prepare("SELECT * FROM refund_requests WHERE id=? FOR UPDATE");
            $reqS->execute([(int)$p['refund_request_id']]); $r=$reqS->fetch(PDO::FETCH_ASSOC);
            if (!$r || (int)$r['invoice_id']!==(int)$p['invoice_id'] || (int)$r['user_id']!==(int)$p['user_id']) throw new RuntimeException('ارتباط دستور با درخواست، فاکتور یا مشتری معتبر نیست.');
            if (!in_array($r['status'],['approved','partially_paid'],true)) throw new RuntimeException('درخواست استرداد در وضعیت مجاز پرداخت نیست.');
            if ((int)$p['amount'] > max(0,(int)$r['refund_amount']-(int)$r['paid_total'])) throw new RuntimeException('مبلغ دستور از مانده درخواست بیشتر شده است.');

            $invS=$db->prepare("SELECT * FROM invoices WHERE id=? FOR UPDATE");
            $invS->execute([(int)$p['invoice_id']]); $inv=$invS->fetch(PDO::FETCH_ASSOC);
            if (!$inv) throw new RuntimeException('فاکتور پیدا نشد.');
            $gross=OrderLifecycleService::grossVerifiedPaid($db,(int)$p['invoice_id']);
            $refunded=OrderLifecycleService::refundedTotal($db,(int)$p['invoice_id']);
            if ((int)$p['amount'] > max(0,$gross-$refunded)) throw new RuntimeException('مبلغ دستور از مانده وجه دریافت‌شده بیشتر است.');

            $db->prepare("
                INSERT INTO financial_transactions
                (invoice_id,user_id,type,amount,method,document_no,reference_no,description,status,
                 created_by,created_at,completed_at,refund_request_id)
                VALUES (?,?, 'refund', ?, ?, ?, ?, ?, 'completed', ?, NOW(), NOW(), ?)
            ")->execute([
                (int)$p['invoice_id'],(int)$p['user_id'],(int)$p['amount'],(string)$p['method'],
                $documentNo!==''?$documentNo:null,$referenceNo!==''?$referenceNo:null,
                $isCashHandover ? 'تحویل نقدی تأییدشده | دستور '.$p['instruction_number'].' | درخواست '.$r['request_number'] : 'استرداد بانکی تأییدشده | دستور '.$p['instruction_number'].' | درخواست '.$r['request_number'],
                $adminId,(int)$r['id']
            ]);
            $txnId=(int)$db->lastInsertId();

            $paid=(int)$r['paid_total']+(int)$p['amount'];
            $newStatus=$paid >= (int)$r['refund_amount'] ? 'paid' : 'partially_paid';
            $db->prepare("UPDATE refund_requests SET paid_total=?,status=?,refunded_at=CASE WHEN ?='paid' THEN NOW() ELSE refunded_at END,refund_reference=? WHERE id=?")
                ->execute([$paid,$newStatus,$newStatus,$referenceNo!==''?$referenceNo:$documentNo,(int)$r['id']]);

            $db->prepare("UPDATE refund_payment_instructions SET status='confirmed',confirmed_by=?,confirmed_at=NOW(),bank_document_no=?,bank_reference_no=?,financial_transaction_id=? WHERE id=? AND status='issued'")
                ->execute([$adminId,$documentNo!==''?$documentNo:null,$referenceNo!==''?$referenceNo:null,$txnId,$instructionId]);
            if ($db->rowCount()!==1) throw new RuntimeException('دستور پرداخت هم‌زمان تغییر کرده است؛ صفحه را تازه‌سازی و وضعیت را بررسی کنید.');

            $netPaid=max(0,$gross-($refunded+(int)$p['amount']));
            $db->prepare("UPDATE invoices SET paid_total=? WHERE id=?")->execute([$netPaid,(int)$p['invoice_id']]);
            self::audit($db,$adminId,$isCashHandover?'refund.cash_handover_confirmed':'refund.transfer_confirmed',$isCashHandover?'تحویل نقدی پس از بررسی رسید تأیید و سند مالی ثبت شد.':'انتقال وجه پس از مشاهده سند/پیگیری بانکی تأیید و سند مالی ثبت شد.',[
                'instruction_id'=>$instructionId,'financial_transaction_id'=>$txnId,'request_id'=>(int)$r['id'],
                'amount'=>(int)$p['amount'],'paid_total'=>$paid,'request_status'=>$newStatus,
                'bank_document_no'=>$documentNo,'bank_reference_no'=>$referenceNo
            ],$instructionId);
            $db->commit();
            return $txnId;
        } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
    }

    public static function cancel(PDO $db, int $instructionId, int $adminId, string $reason): void
    {
        $reason=trim($reason);
        if ($instructionId<=0 || $adminId<=0 || $reason==='') throw new InvalidArgumentException('برای لغو دستور، دلیل الزامی است.');
        $db->beginTransaction();
        try {
            $s=$db->prepare("SELECT * FROM refund_payment_instructions WHERE id=? FOR UPDATE");
            $s->execute([$instructionId]); $p=$s->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new RuntimeException('دستور پرداخت پیدا نشد.');
            if ($p['status']!=='issued') throw new RuntimeException('فقط دستور صادرشده و تأییدنشده قابل لغو است.');
            $db->prepare("UPDATE refund_payment_instructions SET status='cancelled',cancellation_reason=?,updated_at=NOW() WHERE id=? AND status='issued'")
                ->execute([$reason,$instructionId]);
            if ($db->rowCount()!==1) throw new RuntimeException('دستور هم‌زمان تغییر کرده است.');
            self::audit($db,$adminId,'refund.instruction_cancelled','دستور پرداخت لغو شد؛ هیچ تراکنش عودتی ثبت نشد.',[
                'instruction_id'=>$instructionId,'request_id'=>(int)$p['refund_request_id'],'amount'=>(int)$p['amount'],'reason'=>$reason
            ],$instructionId);
            $db->commit();
        } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
    }
}
