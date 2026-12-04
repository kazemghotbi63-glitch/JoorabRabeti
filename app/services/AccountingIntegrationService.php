<?php
declare(strict_types=1);
require_once __DIR__.'/AccountingJournalService.php';

/**
 * Phase 065-067 integration helpers.
 * Explicit/manual invocation only. No triggers or automatic backfill.
 */
final class AccountingIntegrationService
{
    private static function accountId(PDO $db,string $code): int {
        $s=$db->prepare("SELECT id FROM accounting_accounts WHERE account_code=? AND is_active=1");
        $s->execute([$code]);$id=(int)$s->fetchColumn();
        if(!$id)throw new RuntimeException("حساب فعال با کد {$code} پیدا نشد.");
        return $id;
    }
    private static function existing(PDO $db,string $type,string $source): int {
        $s=$db->prepare("SELECT id FROM accounting_journals WHERE source_type=? AND source_id=?");
        $s->execute([$type,$source]);return (int)$s->fetchColumn();
    }
    private static function post(PDO $db,string $type,string $source,string $date,string $desc,array $lines,int $admin): int {
        return AccountingJournalService::post($db,[
            'journal_date'=>$date,'description'=>$desc,'source_type'=>$type,'source_id'=>$source
        ],$lines,$admin);
    }

    /** Invoice recognition: Dr receivable / Cr sales / Cr VAT payable. */
    public static function postInvoice(PDO $db,int $invoiceId,int $adminId): int {
        $s=$db->prepare("SELECT * FROM invoices WHERE id=? FOR UPDATE");$s->execute([$invoiceId]);$i=$s->fetch(PDO::FETCH_ASSOC);
        if(!$i)throw new RuntimeException('فاکتور پیدا نشد.');
        if($i['status']==='void')throw new RuntimeException('فاکتور باطل‌شده قابل ثبت فروش نیست.');
        $total=(int)$i['total'];$vat=(int)$i['vat_amount'];$net=$total-$vat;
        if($total<=0||$vat<0||$net<0)throw new RuntimeException('مبالغ فاکتور معتبر نیست.');
        $lines=[['account_id'=>self::accountId($db,'1100'),'debit'=>$total,'credit'=>0,'invoice_id'=>$invoiceId,'order_id'=>(int)$i['order_id'],'customer_id'=>(int)$i['user_id'],'description'=>'مطالبه فاکتور '.$i['invoice_number']],
            ['account_id'=>self::accountId($db,'4000'),'debit'=>0,'credit'=>$net,'invoice_id'=>$invoiceId,'order_id'=>(int)$i['order_id'],'customer_id'=>(int)$i['user_id'],'description'=>'درآمد فروش']];
        if($vat>0)$lines[]=['account_id'=>self::accountId($db,'2100'),'debit'=>0,'credit'=>$vat,'invoice_id'=>$invoiceId,'order_id'=>(int)$i['order_id'],'customer_id'=>(int)$i['user_id'],'description'=>'مالیات و عوارض ثبت‌شده فاکتور'];
        return self::post($db,'invoice_issue',(string)$invoiceId,substr((string)$i['issued_at'],0,10),'ثبت فروش فاکتور '.$i['invoice_number'],$lines,$adminId);
    }

    /** Verified receipt: Dr bank/clearing / Cr customer receivable. */
    public static function postVerifiedPayment(PDO $db,int $verificationId,int $adminId): int {
        $s=$db->prepare("SELECT v.*,ps.method,ps.reference_no,i.invoice_number,i.order_id,i.user_id
            FROM payment_verifications v JOIN payment_submissions ps ON ps.id=v.payment_submission_id
            JOIN invoices i ON i.id=v.invoice_id WHERE v.id=? FOR UPDATE");
        $s->execute([$verificationId]);$v=$s->fetch(PDO::FETCH_ASSOC);
        if(!$v||!in_array($v['status'],['verified','adjusted'],true))throw new RuntimeException('دریافت تأییدشده پیدا نشد.');
        $amount=(int)$v['verified_amount'];if($amount<=0)throw new RuntimeException('مبلغ تأییدشده نامعتبر است.');
        $debitCode=$v['method']==='online'?'1020':($v['method']==='cash_receipt'?'1000':'1010');
        $lines=[
          ['account_id'=>self::accountId($db,$debitCode),'debit'=>$amount,'credit'=>0,'invoice_id'=>(int)$v['invoice_id'],'order_id'=>(int)$v['order_id'],'customer_id'=>(int)$v['user_id'],'description'=>'دریافت وجه فاکتور '.$v['invoice_number']],
          ['account_id'=>self::accountId($db,'1100'),'debit'=>0,'credit'=>$amount,'invoice_id'=>(int)$v['invoice_id'],'order_id'=>(int)$v['order_id'],'customer_id'=>(int)$v['user_id'],'description'=>'تسویه دریافتنی مشتری']
        ];
        return self::post($db,'payment_verification',(string)$verificationId,substr((string)$v['verified_at'],0,10),'ثبت دریافت تأییدشده '.$v['invoice_number'],$lines,$adminId);
    }

    /** Accrue cancellation/refund payable from an existing pending refund_payable transaction. */
    public static function postRefundPayable(PDO $db,int $transactionId,int $adminId): int {
        $s=$db->prepare("SELECT ft.*,i.invoice_number,i.order_id FROM financial_transactions ft
            JOIN invoices i ON i.id=ft.invoice_id WHERE ft.id=? FOR UPDATE");
        $s->execute([$transactionId]);$t=$s->fetch(PDO::FETCH_ASSOC);
        if(!$t||$t['type']!=='refund_payable'||$t['status']!=='pending')throw new RuntimeException('فقط تعهد استرداد در انتظار قابل ثبت است.');
        $amount=(int)$t['amount'];if($amount<=0)throw new RuntimeException('مبلغ تعهد استرداد نامعتبر است.');
        $lines=[
          ['account_id'=>self::accountId($db,'4100'),'debit'=>$amount,'credit'=>0,'invoice_id'=>(int)$t['invoice_id'],'order_id'=>(int)$t['order_id'],'customer_id'=>(int)$t['user_id'],'description'=>'برگشت از فروش / شناسایی تعهد استرداد'],
          ['account_id'=>self::accountId($db,'2200'),'debit'=>0,'credit'=>$amount,'invoice_id'=>(int)$t['invoice_id'],'order_id'=>(int)$t['order_id'],'customer_id'=>(int)$t['user_id'],'description'=>'بدهی استرداد به مشتری']
        ];
        return self::post($db,'refund_payable',(string)$transactionId,substr((string)$t['created_at'],0,10),'شناسایی تعهد استرداد '.$t['invoice_number'],$lines,$adminId);
    }

    /** Actual completed refund only; debit customer refund liability, credit bank. */
    public static function postCompletedRefund(PDO $db,int $transactionId,int $adminId): int {
        $s=$db->prepare("SELECT ft.*,i.invoice_number,i.order_id FROM financial_transactions ft
            JOIN invoices i ON i.id=ft.invoice_id WHERE ft.id=? FOR UPDATE");
        $s->execute([$transactionId]);$t=$s->fetch(PDO::FETCH_ASSOC);
        if(!$t||$t['type']!=='refund'||$t['status']!=='completed')throw new RuntimeException('فقط عودت واقعی تکمیل‌شده قابل سندگذاری است.');
        $amount=(int)$t['amount'];if($amount<=0)throw new RuntimeException('مبلغ عودت نامعتبر است.');
        $accrual=$db->prepare("SELECT COUNT(*) FROM accounting_journals j
            JOIN accounting_journal_lines l ON l.journal_id=j.id
            JOIN accounting_accounts a ON a.id=l.account_id
            WHERE j.status='posted' AND j.source_type='refund_payable'
              AND l.invoice_id=? AND a.account_code='2200' AND l.credit>0");
        $accrual->execute([(int)$t['invoice_id']]);
        if((int)$accrual->fetchColumn()===0)throw new RuntimeException('برای این فاکتور هنوز بدهی استرداد در حساب ۲۲۰۰ شناسایی نشده است؛ ابتدا سند تعهد استرداد را ثبت کنید.');
        $source='refund:'.$transactionId;
        if(self::existing($db,'refund_payment',$source))return self::existing($db,'refund_payment',$source);
        $lines=[
          ['account_id'=>self::accountId($db,'2200'),'debit'=>$amount,'credit'=>0,'invoice_id'=>(int)$t['invoice_id'],'order_id'=>(int)$t['order_id'],'customer_id'=>(int)$t['user_id'],'description'=>'تسویه بدهی استرداد '.$t['invoice_number']],
          ['account_id'=>self::accountId($db,$t['method']==='cash'?'1000':($t['method']==='online'?'1020':'1010')),'debit'=>0,'credit'=>$amount,'invoice_id'=>(int)$t['invoice_id'],'order_id'=>(int)$t['order_id'],'customer_id'=>(int)$t['user_id'],'description'=>'پرداخت واقعی استرداد']
        ];
        return self::post($db,'refund_payment',$source,substr((string)($t['completed_at']??$t['created_at']),0,10),'ثبت عودت تکمیل‌شده '.$t['invoice_number'],$lines,$adminId);
    }
}
