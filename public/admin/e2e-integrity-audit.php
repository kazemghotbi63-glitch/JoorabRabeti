<?php
declare(strict_types=1);
$__bp=[__DIR__.'/../../sock-b2b/config/bootstrap.php',__DIR__.'/../../config/bootstrap.php'];
foreach($__bp as $__b){if(is_file($__b)){require_once $__b;break;}}
unset($__bp,$__b);
require_once ROOT_PATH.'/config/database.php';
require_once ROOT_PATH.'/config/auth.php';
require_admin();
$db=db();
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
function rabetiTable(PDO $db,string $name): bool {
 $s=$db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");$s->execute([$name]);return (int)$s->fetchColumn()>0;
}
function rabetiCols(PDO $db,string $table,array $cols): bool {
 $s=$db->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name IN (".implode(',',array_fill(0,count($cols),'?')).")");
 $s->execute(array_merge([$table],$cols));return (int)$s->fetchColumn()===count($cols);
}
$checks=[];
$schema=[
 'orders'=>['id','order_number','status','user_id'],
 'invoices'=>['id','invoice_number','order_id','user_id','total','paid_total','status','issued_at','vat_amount','tax_system_tracking_id'],
 'payment_submissions'=>['id','invoice_id','status'],
 'payment_verifications'=>['id','payment_submission_id','invoice_id','verified_amount','status','verified_at'],
 'inventory'=>['product_id','reserved','qty_physical'],
 'order_items'=>['id','order_id','product_id','qty_reserved','qty_delivered','qty_cancelled'],
 'refund_requests'=>['id','invoice_id','order_id','refund_amount','paid_total','status'],
 'refund_payment_instructions'=>['id','refund_request_id','invoice_id','amount','status','financial_transaction_id'],
 'financial_transactions'=>['id','invoice_id','type','amount','status','completed_at'],
 'accounting_accounts'=>['id','account_code','account_type','is_active'],
 'accounting_journals'=>['id','journal_number','source_type','source_id','status','total_debit','total_credit'],
 'accounting_journal_lines'=>['id','journal_id','account_id','debit','credit','invoice_id','order_id','customer_id'],
 'accounting_event_runs'=>['id','event_code','source_table','source_id','journal_id','status'],
 'accounting_cost_documents'=>['id','document_number','amount','status','journal_id'],
 'accounting_opening_batches'=>['id','batch_number','status','journal_id'],
 'accounting_bank_reconciliations'=>['id','account_id','difference_amount','status']
];
foreach($schema as $table=>$cols){
 $ok=rabetiTable($db,$table)&&rabetiCols($db,$table,$cols);
 $checks[]=['title'=>"ساختار ".$table,'status'=>$ok?'ok':'blocked','detail'=>$ok?'جدول و ستون‌های اصلی موجود است.':'جدول یا بخشی از ستون‌های موردنیاز موجود نیست.'];
}
$runChecks=[
 ['code'=>'journal.balance','title'=>'تراز اسناد ثبت‌شده','sql'=>"SELECT COUNT(*) FROM accounting_journals WHERE status='posted' AND total_debit<>total_credit"],
 ['code'=>'journal.orphan_lines','title'=>'ردیف سند بدون سرسند','sql'=>"SELECT COUNT(*) FROM accounting_journal_lines l LEFT JOIN accounting_journals j ON j.id=l.journal_id WHERE j.id IS NULL"],
 ['code'=>'journal.orphan_accounts','title'=>'ردیف سند با حساب ناموجود','sql'=>"SELECT COUNT(*) FROM accounting_journal_lines l LEFT JOIN accounting_accounts a ON a.id=l.account_id WHERE a.id IS NULL"],
 ['code'=>'invoice.unposted','title'=>'فاکتور غیر باطل بدون سند فروش','sql'=>"SELECT COUNT(*) FROM invoices i LEFT JOIN accounting_journals j ON j.source_type='invoice_issue' AND j.source_id=CAST(i.id AS CHAR) WHERE i.status<>'void' AND j.id IS NULL"],
 ['code'=>'payment.unposted','title'=>'دریافت تأییدشده بدون سند دریافت','sql'=>"SELECT COUNT(*) FROM payment_verifications v LEFT JOIN accounting_journals j ON j.source_type='payment_verification' AND j.source_id=CAST(v.id AS CHAR) WHERE v.status IN ('verified','adjusted') AND j.id IS NULL"],
 ['code'=>'refund.instruction_unlinked','title'=>'دستور تأییدشده بدون تراکنش مالی','sql'=>"SELECT COUNT(*) FROM refund_payment_instructions WHERE status='confirmed' AND financial_transaction_id IS NULL"],
 ['code'=>'refund.completed_unposted','title'=>'عودت قطعی بدون سند دفتر کل','sql'=>"SELECT COUNT(*) FROM financial_transactions ft LEFT JOIN accounting_journals j ON j.source_type='refund_payment' AND j.source_id=CONCAT('refund:',ft.id) WHERE ft.type='refund' AND ft.status='completed' AND j.id IS NULL"],
 ['code'=>'cost.approved_unposted','title'=>'هزینه تأییدشده بدون سند دفتر کل','sql'=>"SELECT COUNT(*) FROM accounting_cost_documents WHERE status='approved' AND journal_id IS NULL"],
 ['code'=>'opening.approved_unposted','title'=>'افتتاحیه تأییدشده بدون سند دفتر کل','sql'=>"SELECT COUNT(*) FROM accounting_opening_batches WHERE status='approved' AND journal_id IS NULL"],
 ['code'=>'bank.unresolved','title'=>'مغایرت بانکی نیازمند بررسی','sql'=>"SELECT COUNT(*) FROM accounting_bank_reconciliations WHERE status='review_required' AND difference_amount<>0"]
];
foreach($runChecks as $c){
 try{
  $missing=[];
  foreach(['accounting_journals','accounting_journal_lines','accounting_accounts','invoices','payment_verifications','refund_payment_instructions','financial_transactions','accounting_cost_documents','accounting_opening_batches','accounting_bank_reconciliations'] as $t)if(!rabetiTable($db,$t))$missing[]=$t;
  if($missing){$checks[]=['title'=>$c['title'],'status'=>'blocked','detail'=>'پیش‌نیازهای دیتابیس نصب نشده‌اند: '.implode(', ',$missing)];continue;}
  $n=(int)$db->query($c['sql'])->fetchColumn();
  $checks[]=['title'=>$c['title'],'status'=>$n===0?'ok':'review','detail'=>$n===0?'موردی پیدا نشد.':number_format($n).' مورد نیازمند بررسی است.'];
 }catch(Throwable $e){$checks[]=['title'=>$c['title'],'status'=>'blocked','detail'=>'اجرای کنترل ممکن نشد؛ ساختار دیتابیس یا دسترسی بررسی شود.'];}
}
$ok=count(array_filter($checks,fn($c)=>$c['status']==='ok'));
$review=count(array_filter($checks,fn($c)=>$c['status']==='review'));
$blocked=count(array_filter($checks,fn($c)=>$c['status']==='blocked'));
$pageTitle='ممیزی انتهابه‌انتهای رابطی';$activeMenu='';
$pageStyles=<<<'CSS'
<style>
.e2e{max-width:1100px;margin:auto;color:#182230}.e2e h1{font-size:1.4rem}.e2e .note{padding:13px;border:1px solid #b2ddff;background:#eff8ff;border-radius:12px;line-height:1.9;margin:14px 0}.e2e .cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:16px 0}.e2e .metric{border:1px solid #e4e7ec;border-radius:12px;padding:13px}.e2e .metric small{display:block;color:#667085}.e2e .metric b{font-size:1.5rem}.e2e .item{border:1px solid #e4e7ec;border-radius:11px;padding:12px;margin:8px 0;display:flex;justify-content:space-between;gap:12px;align-items:center}.e2e .detail{font-size:.82rem;color:#667085;line-height:1.7}.e2e .tag{font-size:.75rem;border-radius:20px;padding:5px 9px;background:#f2f4f7;white-space:nowrap}.e2e .ok{color:#067647}.e2e .review{color:#b54708}.e2e .blocked{color:#475467}
</style>
CSS;
ob_start();
?>
<main class="e2e">
<h1>ممیزی انتهابه‌انتهای رابطی</h1>
<p class="detail">فاز ۰۷۰ — کنترل ساختار و مغایرت‌های داده‌ای بین سفارش، پرداخت، انبار، استرداد و دفتر کل.</p>
<div class="note"><b>توجه:</b> این صفحه فقط دیتابیس را می‌خواند. نتیجه صفر به معنی اثبات صحت رابط کاربری، عملکرد درگاه بانکی، ارسال واقعی پیامک یا اتصال مالیاتی نیست. سناریوهای عملی باید در محیط آزمایشی و با سفارش آزمایشی اجرا شوند.</div>
<div class="cards">
 <div class="metric"><small>کنترل سالم</small><b class="ok"><?= $ok ?></b></div>
 <div class="metric"><small>نیازمند بررسی</small><b class="review"><?= $review ?></b></div>
 <div class="metric"><small>اجرا نشده</small><b class="blocked"><?= $blocked ?></b></div>
</div>
<?php foreach($checks as $c):?>
<div class="item"><div><b><?= $h($c['title']) ?></b><div class="detail"><?= $h($c['detail']) ?></div></div><span class="tag <?= $h($c['status']) ?>"><?= $c['status']==='ok'?'سالم':($c['status']==='review'?'بررسی':'مسدود') ?></span></div>
<?php endforeach;?>
<div class="note"><b>شرط پذیرش نهایی فاز ۰۷۰:</b> تمام ساختارها موجود باشند، اسناد posted تراز باشند، رویدادهای واجد شرایط تعیین تکلیف شده باشند و سناریوهای دستی سفارش، پرداخت، ارسال، لغو و استرداد با شواهد دیتابیس و گردش واقعی بانک تأیید شوند.</div>
</main>
<?php $content=ob_get_clean();require ROOT_PATH.'/views/layouts/admin.php';
