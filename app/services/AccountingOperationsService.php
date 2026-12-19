<?php
declare(strict_types=1);
require_once __DIR__.'/AccountingIntegrationService.php';

final class AccountingOperationsService
{
    private static function account(PDO $db,string $code): int {
        $s=$db->prepare("SELECT id FROM accounting_accounts WHERE account_code=? AND is_active=1");
        $s->execute([$code]);$id=(int)$s->fetchColumn();if(!$id)throw new RuntimeException('سرفصل حساب '.$code.' پیدا نشد.');return $id;
    }

    /** Post an approved shipping/fee document. */
    public static function postCostDocument(PDO $db,int $documentId,int $adminId): int {
        $s=$db->prepare("SELECT * FROM accounting_cost_documents WHERE id=?");$s->execute([$documentId]);$d=$s->fetch(PDO::FETCH_ASSOC);
        if(!$d)throw new RuntimeException('سند هزینه پیدا نشد.');
        if($d['status']==='posted' && $d['journal_id'])return (int)$d['journal_id'];
        if($d['status']!=='approved')throw new RuntimeException('فقط سند هزینه تأییدشده قابل ثبت است.');
        $expenseCode=match($d['cost_type']){'shipping'=>'5100','gateway_fee'=>'5200','packaging'=>'5100',default=>'5300'};
        $amount=(int)$d['amount'];$tax=(int)$d['tax_amount'];if($amount<=0||$tax>$amount)throw new RuntimeException('مبلغ سند هزینه نامعتبر است.');
        $lines=[
          ['account_id'=>self::account($db,$expenseCode),'debit'=>$amount-$tax,'credit'=>0,'description'=>$d['description']],
          ['account_id'=>self::account($db,'2000'),'debit'=>0,'credit'=>$amount,'description'=>'بدهی به تأمین‌کننده '.$d['document_number']]
        ];
        if($tax>0)$lines[]=['account_id'=>self::account($db,'1200'),'debit'=>$tax,'credit'=>0,'description'=>'مالیات خرید؛ اعتبارپذیری نیازمند تأیید حسابدار'];
        $journal=AccountingJournalService::post($db,[
            'journal_date'=>$d['document_date'],'description'=>'ثبت هزینه '.$d['document_number'],
            'source_type'=>'cost_document','source_id'=>(string)$documentId
        ],$lines,$adminId);
        $db->prepare("UPDATE accounting_cost_documents SET status='posted',journal_id=? WHERE id=? AND status='approved'")->execute([$journal,$documentId]);
        return $journal;
    }

    /** Post approved opening balance batch; journal source key makes retries safe. */
    public static function postOpeningBatch(PDO $db,int $batchId,int $adminId): int {
        $s=$db->prepare("SELECT * FROM accounting_opening_batches WHERE id=?");$s->execute([$batchId]);$b=$s->fetch(PDO::FETCH_ASSOC);
        if(!$b)throw new RuntimeException('بسته افتتاحیه پیدا نشد.');
        if($b['status']==='posted'&&$b['journal_id'])return (int)$b['journal_id'];
        if($b['status']!=='approved')throw new RuntimeException('بسته افتتاحیه باید ابتدا تأیید شود.');
        $q=$db->prepare("SELECT account_id,debit,credit,note FROM accounting_opening_lines WHERE batch_id=? ORDER BY id");$q->execute([$batchId]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)<2)throw new RuntimeException('حداقل دو ردیف افتتاحیه لازم است.');
        $lines=[];foreach($rows as $r)$lines[]=['account_id'=>(int)$r['account_id'],'debit'=>(int)$r['debit'],'credit'=>(int)$r['credit'],'description'=>$r['note']??'مانده افتتاحیه'];
        $journal=AccountingJournalService::post($db,[
            'journal_date'=>$b['effective_date'],'description'=>$b['description'],
            'source_type'=>'opening_batch','source_id'=>(string)$batchId
        ],$lines,$adminId);
        $db->prepare("UPDATE accounting_opening_batches SET status='posted',journal_id=? WHERE id=? AND status='approved'")->execute([$journal,$batchId]);
        return $journal;
    }

    /** Reconcile a bank statement balance with the ledger; no automatic adjustment. */
    public static function recordBankReconciliation(PDO $db,array $data,int $adminId): int {
        $accountId=(int)($data['account_id']??0);$from=(string)($data['period_from']??'');$to=(string)($data['period_to']??'');
        $statement=(int)($data['statement_closing_balance']??0);$reference=trim((string)($data['statement_reference']??''));
        if($accountId<=0||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)||$from>$to||$reference==='')throw new InvalidArgumentException('حساب، بازه معتبر و مرجع صورت‌حساب بانکی الزامی است.');
        $s=$db->prepare("SELECT id FROM accounting_accounts WHERE id=? AND account_type='asset' AND is_active=1");$s->execute([$accountId]);if(!$s->fetchColumn())throw new RuntimeException('حساب بانکی فعال و معتبر انتخاب نشده است.');
        $q=$db->prepare("SELECT COALESCE(SUM(l.debit-l.credit),0) FROM accounting_journal_lines l JOIN accounting_journals j ON j.id=l.journal_id WHERE l.account_id=? AND j.status='posted' AND j.journal_date<=?");
        $q->execute([$accountId,$to]);$ledger=(int)$q->fetchColumn();$diff=$statement-$ledger;
        $number='BR-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $status=$diff===0?'matched':'review_required';
        $db->prepare("INSERT INTO accounting_bank_reconciliations
          (reconciliation_number,account_id,period_from,period_to,statement_closing_balance,ledger_closing_balance,difference_amount,status,statement_reference,created_by)
          VALUES (?,?,?,?,?,?,?,?,?,?)")->execute([$number,$accountId,$from,$to,$statement,$ledger,$diff,$status,$reference,$adminId]);
        return (int)$db->lastInsertId();
    }
}
