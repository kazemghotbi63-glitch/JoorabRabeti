<?php
declare(strict_types=1);

/**
 * Double-entry journal writer.
 * This phase deliberately provides a controlled posting primitive only.
 * Existing order/payment/refund events are NOT auto-posted until mappings
 * and historical reconciliation are approved in a later integration phase.
 */
final class AccountingJournalService
{
    /**
     * A closed accounting period is immutable for new postings.
     * Migration 096 must be applied before this version is deployed.
     */
    private static function assertOpenPeriod(PDO $db, string $date): void
    {
        $stmt = $db->prepare("SELECT period_code,status FROM accounting_periods
            WHERE period_start<=? AND period_end>=?
            ORDER BY period_start DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([$date, $date]);
        $period = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($period && $period['status'] === 'closed') {
            throw new RuntimeException('دوره مالی ' . $period['period_code'] . ' بسته است؛ ثبت سند با این تاریخ مجاز نیست.');
        }
    }

    public static function post(PDO $db, array $header, array $lines, int $adminId): int
    {
        $date=trim((string)($header['journal_date']??''));
        $description=trim((string)($header['description']??''));
        $sourceType=trim((string)($header['source_type']??'manual'));
        $sourceId=isset($header['source_id'])?(string)$header['source_id']:null;
        if($adminId<=0 || $description==='' || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)) {
            throw new InvalidArgumentException('تاریخ، شرح سند و شناسه ثبت‌کننده الزامی است.');
        }
        if(count($lines)<2 || count($lines)>100) throw new InvalidArgumentException('سند باید حداقل دو ردیف و حداکثر ۱۰۰ ردیف داشته باشد.');
        $totalDebit=0;$totalCredit=0;$clean=[];
        foreach($lines as $idx=>$line){
            $account=(int)($line['account_id']??0);
            $debit=(int)($line['debit']??0);$credit=(int)($line['credit']??0);
            if($account<=0 || $debit<0 || $credit<0 || (($debit>0)===($credit>0))) {
                throw new InvalidArgumentException('هر ردیف باید یک حساب و فقط یکی از ستون‌های بدهکار یا بستانکار را داشته باشد.');
            }
            if($debit>PHP_INT_MAX-$totalDebit || $credit>PHP_INT_MAX-$totalCredit) throw new OverflowException('مبلغ سند بیش از ظرفیت مجاز است.');
            $totalDebit+=$debit;$totalCredit+=$credit;
            $clean[]=[
                'account_id'=>$account,'line_no'=>$idx+1,
                'description'=>trim((string)($line['description']??'')),
                'debit'=>$debit,'credit'=>$credit,
                'invoice_id'=>!empty($line['invoice_id'])?(int)$line['invoice_id']:null,
                'order_id'=>!empty($line['order_id'])?(int)$line['order_id']:null,
                'customer_id'=>!empty($line['customer_id'])?(int)$line['customer_id']:null,
            ];
        }
        if($totalDebit<=0 || $totalDebit!==$totalCredit) throw new RuntimeException('سند تراز نیست؛ جمع بدهکار و بستانکار باید برابر و بیشتر از صفر باشد.');

        $ownsTransaction = !$db->inTransaction();
        $savepoint = 'accounting_journal_post';
        if ($ownsTransaction) {
            $db->beginTransaction();
        } else {
            $db->exec('SAVEPOINT ' . $savepoint);
        }

        try {
            self::assertOpenPeriod($db, $date);

            // Validate active accounts while the transaction is open.
            $ids=array_values(array_unique(array_column($clean,'account_id')));
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $check=$db->prepare("SELECT id FROM accounting_accounts WHERE is_active=1 AND id IN ($marks) FOR UPDATE");
            $check->execute($ids);$valid=array_map('intval',$check->fetchAll(PDO::FETCH_COLUMN));
            sort($valid);$expected=$ids;sort($expected);
            if($valid!==$expected) throw new RuntimeException('یک یا چند حساب وجود ندارد یا غیرفعال است.');

            if($sourceId!==null && $sourceId!==''){
                $existing=$db->prepare("SELECT id FROM accounting_journals WHERE source_type=? AND source_id=? LIMIT 1 FOR UPDATE");
                $existing->execute([$sourceType,$sourceId]);
                $existingId=(int)$existing->fetchColumn();
                if ($existingId > 0) {
                    if ($ownsTransaction) {
                        $db->commit();
                    } else {
                        $db->exec('RELEASE SAVEPOINT ' . $savepoint);
                    }
                    return $existingId;
                }
            }
            $number='JV-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
            $insert=$db->prepare("INSERT INTO accounting_journals
                (journal_number,journal_date,description,source_type,source_id,status,total_debit,total_credit,created_by)
                VALUES (?,?,?,?,?,'posted',?,?,?)");
            $insert->execute([$number,$date,$description,$sourceType,$sourceId,$totalDebit,$totalCredit,$adminId]);
            $journalId=(int)$db->lastInsertId();

            $lineStmt=$db->prepare("INSERT INTO accounting_journal_lines
                (journal_id,account_id,line_no,description,debit,credit,invoice_id,order_id,customer_id)
                VALUES (?,?,?,?,?,?,?,?,?)");
            foreach($clean as $line){
                $lineStmt->execute([$journalId,$line['account_id'],$line['line_no'],$line['description'],
                    $line['debit'],$line['credit'],$line['invoice_id'],$line['order_id'],$line['customer_id']]);
            }
            if ($ownsTransaction) {
                $db->commit();
            } else {
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            return $journalId;
        } catch (Throwable $e) {
            if ($ownsTransaction) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } else {
                try {
                    $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                    $db->exec('RELEASE SAVEPOINT ' . $savepoint);
                } catch (Throwable $rollbackError) {
                    error_log('ACCOUNTING JOURNAL SAVEPOINT ROLLBACK FAILED: ' . $rollbackError->getMessage());
                }
            }
            throw $e;
        }
    }

    public static function reverse(PDO $db,int $journalId,int $adminId,string $reason): int
    {
        $reason=trim($reason);
        if($journalId<=0 || $adminId<=0 || $reason==='') throw new InvalidArgumentException('شناسه سند، مدیر و دلیل معکوس‌سازی الزامی است.');
        $db->beginTransaction();
        try{
            self::assertOpenPeriod($db, date('Y-m-d'));
            $s=$db->prepare("SELECT * FROM accounting_journals WHERE id=? FOR UPDATE");
            $s->execute([$journalId]);$j=$s->fetch(PDO::FETCH_ASSOC);
            if(!$j)throw new RuntimeException('سند پیدا نشد.');
            if($j['status']==='reversed'){
                $existing=$db->prepare("SELECT id FROM accounting_journals WHERE source_type='reversal' AND source_id=?");
                $existing->execute([(string)$journalId]);$id=(int)$existing->fetchColumn();
                if($id){$db->commit();return $id;}
                throw new RuntimeException('سند معکوس قبلی پیدا نشد؛ بررسی دستی لازم است.');
            }
            if($j['status']!=='posted')throw new RuntimeException('فقط سند ثبت‌شده قابل معکوس‌سازی است.');
            $lines=$db->prepare("SELECT * FROM accounting_journal_lines WHERE journal_id=? ORDER BY line_no");
            $lines->execute([$journalId]);$original=$lines->fetchAll(PDO::FETCH_ASSOC);
            if(count($original)<2)throw new RuntimeException('ردیف‌های سند اصلی ناقص است.');
            $number='JV-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
            $description='سند معکوس '.$j['journal_number'].' | '.$reason;
            $insert=$db->prepare("INSERT INTO accounting_journals
                (journal_number,journal_date,description,source_type,source_id,status,total_debit,total_credit,created_by,posted_by,posted_at)
                VALUES (?,?,?,'reversal',?,'posted',?,?,?, ?,NOW())");
            $insert->execute([$number,date('Y-m-d'),$description,(string)$journalId,
                (int)$j['total_credit'],(int)$j['total_debit'],$adminId,$adminId]);
            $reversalId=(int)$db->lastInsertId();
            $lineStmt=$db->prepare("INSERT INTO accounting_journal_lines
                (journal_id,account_id,line_no,description,debit,credit,invoice_id,order_id,customer_id)
                VALUES (?,?,?,?,?,?,?,?,?)");
            foreach($original as $idx=>$line){
                $lineStmt->execute([$reversalId,(int)$line['account_id'],$idx+1,
                    'معکوس '.$j['journal_number'].' | '.$reason,
                    (int)$line['credit'],(int)$line['debit'],
                    $line['invoice_id'],$line['order_id'],$line['customer_id']]);
            }
            $db->prepare("UPDATE accounting_journals SET status='reversed' WHERE id=? AND status='posted'")->execute([$journalId]);
            if($db->rowCount()!==1)throw new RuntimeException('وضعیت سند هم‌زمان تغییر کرده است.');
            $db->commit();return $reversalId;
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
