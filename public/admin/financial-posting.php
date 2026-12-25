<?php
declare(strict_types=1);
$__bp=[__DIR__.'/../../sock-b2b/config/bootstrap.php',__DIR__.'/../../config/bootstrap.php'];
foreach($__bp as $__b){if(is_file($__b)){require_once $__b;break;}}
unset($__bp,$__b);
require_once ROOT_PATH.'/config/database.php';
require_once ROOT_PATH.'/config/auth.php';
require_once ROOT_PATH.'/public/admin/financial-helpers.php';
require_once ROOT_PATH.'/app/services/AccountingIntegrationService.php';
require_admin();
$db=db();$adminId=(int)($_SESSION['admin_id']??0);$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$money=static fn($v)=>number_format((int)$v).' تومان';$csrf=csrf_token();$errors=[];$success='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new RuntimeException('توکن امنیتی نامعتبر است.');
  $id=(int)($_POST['source_id']??0);if($id<=0)throw new InvalidArgumentException('شناسه رویداد معتبر نیست.');
  require_admin_reauthentication($db,$adminId,(string)($_POST['admin_password']??''),'finance_journal_posting');
  $action=(string)($_POST['action']??'');
  $journalId=match($action){
   'post_invoice'=>AccountingIntegrationService::postInvoice($db,$id,$adminId),
   'post_receipt'=>AccountingIntegrationService::postVerifiedPayment($db,$id,$adminId),
   'post_sadad'=>AccountingIntegrationService::postVerifiedSadadTransaction($db,$id,$adminId),
   'post_refund_payable'=>AccountingIntegrationService::postRefundPayable($db,$id,$adminId),
   'post_refund'=>AccountingIntegrationService::postCompletedRefund($db,$id,$adminId),
   default=>throw new InvalidArgumentException('نوع سندگذاری ناشناخته است.')
  };
  header('Location:/admin/financial-posting?posted='.urlencode((string)$journalId));exit;
 }catch(Throwable $e){error_log('[finance-posting] '.$e->getMessage());$errors[]=$e->getMessage();}
}
$unpostedInvoices=$db->query("SELECT i.id,i.invoice_number,i.total,i.vat_amount,i.status,i.issued_at,o.order_number,u.full_name FROM invoices i JOIN orders o ON o.id=i.order_id JOIN users u ON u.id=i.user_id LEFT JOIN accounting_journals j ON j.source_type='invoice_issue' AND j.source_id=CAST(i.id AS CHAR) WHERE i.status<>'void' AND j.id IS NULL ORDER BY i.issued_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$unpostedReceipts=$db->query("SELECT v.id,v.verified_amount,v.verified_at,v.status,i.invoice_number,o.order_number,u.full_name,ps.method FROM payment_verifications v JOIN payment_submissions ps ON ps.id=v.payment_submission_id JOIN invoices i ON i.id=v.invoice_id JOIN orders o ON o.id=i.order_id JOIN users u ON u.id=i.user_id LEFT JOIN accounting_journals j ON j.source_type='payment_verification' AND j.source_id=CAST(v.id AS CHAR) WHERE v.status IN ('verified','adjusted') AND ps.status='verified' AND NOT EXISTS (SELECT 1 FROM sadad_gateway_transactions sg WHERE sg.payment_submission_id=ps.id) AND j.id IS NULL ORDER BY v.verified_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$unpostedSadad=$db->query("SELECT g.id,g.amount_toman,g.verified_at,g.sadad_order_id,g.retrieval_ref_no,i.invoice_number,o.order_number,u.full_name FROM sadad_gateway_transactions g JOIN payment_submissions ps ON ps.id=g.payment_submission_id JOIN invoices i ON i.id=ps.invoice_id JOIN orders o ON o.id=i.order_id JOIN users u ON u.id=i.user_id LEFT JOIN accounting_journals j ON j.source_type='sadad_gateway_payment' AND j.source_id=CAST(g.id AS CHAR) WHERE g.status='verified' AND ps.status='verified' AND j.id IS NULL ORDER BY g.verified_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$unpostedPayables=$db->query("SELECT ft.id,ft.amount,ft.created_at,i.invoice_number,o.order_number,u.full_name FROM financial_transactions ft JOIN invoices i ON i.id=ft.invoice_id JOIN orders o ON o.id=i.order_id JOIN users u ON u.id=ft.user_id LEFT JOIN accounting_journals j ON j.source_type='refund_payable' AND j.source_id=CAST(ft.id AS CHAR) WHERE ft.type='refund_payable' AND ft.status='pending' AND j.id IS NULL ORDER BY ft.created_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$unpostedRefunds=$db->query("SELECT ft.id,ft.amount,ft.method,ft.completed_at,ft.document_no,ft.reference_no,i.invoice_number,o.order_number,u.full_name FROM financial_transactions ft JOIN invoices i ON i.id=ft.invoice_id JOIN orders o ON o.id=i.order_id JOIN users u ON u.id=ft.user_id LEFT JOIN accounting_journals j ON j.source_type='refund_payment' AND j.source_id=CONCAT('refund:',ft.id) WHERE ft.type='refund' AND ft.status='completed' AND j.id IS NULL ORDER BY ft.completed_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$pageTitle='سندگذاری رویدادهای مالی';$activeMenu='financial-posting';$pageStyles='<link rel="stylesheet" href="/assets/css/admin-finance-control-center.css?v='.(int)@filemtime(ROOT_PATH.'/public/assets/css/admin-finance-control-center.css').'">';
ob_start();
?>
<main class="finance-admin">
 <header class="finance-admin__head"><div><h1>سندگذاری رویدادهای مالی</h1><p class="finance-admin__lead">فقط رویدادهای معتبر و بدون سند ثبت‌شده نمایش داده می‌شوند. هر عملیات از سرویس حسابداری موجود استفاده می‌کند و ثبت تکراری با کلید منبع کنترل می‌شود.</p></div><a class="finance-admin__btn" href="/admin/accounting-journals">مشاهده دفتر اسناد</a></header>
 <?php if(isset($_GET['posted'])):?><div class="finance-admin__notice finance-admin__notice--success">سند حسابداری شماره شناسه <?= $h($_GET['posted']) ?> ثبت شد یا سند قبلی همان رویداد شناسایی شد.</div><?php endif;?>
 <?php foreach($errors as $e):?><div class="finance-admin__notice finance-admin__notice--danger"><?=$h($e)?></div><?php endforeach;?>
 <div class="finance-admin__notice finance-admin__notice--warning">سندگذاری خودکار یا backfill تاریخچه انجام نمی‌شود. قبل از شروع، سرفصل‌های حسابداری و مانده افتتاحیه باید توسط حسابدار بررسی شده باشند. این صفحه عملیات حساس مالی را مستقیماً ثبت می‌کند؛ پیش از هر کلیک، شماره فاکتور، مبلغ و منبع را کنترل کنید.</div>
 <?php
 $sections=[
  ['title'=>'فاکتورهای صادرشده بدون سند فروش','rows'=>$unpostedInvoices,'action'=>'post_invoice','id'=>'id','date'=>'issued_at','amount'=>'total','label'=>'ثبت سند فروش'],
  ['title'=>'دریافت‌های دستی تأییدشده بدون سند','rows'=>$unpostedReceipts,'action'=>'post_receipt','id'=>'id','date'=>'verified_at','amount'=>'verified_amount','label'=>'ثبت سند دریافت'],
  ['title'=>'پرداخت‌های واقعی سداد بدون سند','rows'=>$unpostedSadad,'action'=>'post_sadad','id'=>'id','date'=>'verified_at','amount'=>'amount_toman','label'=>'ثبت سند سداد'],
  ['title'=>'تعهدهای عودت در انتظار بدون سند','rows'=>$unpostedPayables,'action'=>'post_refund_payable','id'=>'id','date'=>'created_at','amount'=>'amount','label'=>'ثبت تعهد عودت'],
  ['title'=>'عودت‌های واقعی تکمیل‌شده بدون سند','rows'=>$unpostedRefunds,'action'=>'post_refund','id'=>'id','date'=>'completed_at','amount'=>'amount','label'=>'ثبت سند عودت'],
 ];
 foreach($sections as $section):
 ?>
 <section class="finance-admin__panel">
  <div class="finance-admin__head"><h2><?=$h($section['title'])?></h2><span class="finance-admin__badge"><?=$h(number_format(count($section['rows'])))?> مورد</span></div>
  <?php if(!$section['rows']):?><div class="finance-admin__empty">رویداد واجد شرایطی برای سندگذاری پیدا نشد.</div><?php else:?>
  <div class="finance-admin__table-wrap"><table><thead><tr><th>تاریخ رویداد</th><th>فاکتور / سفارش</th><th>مشتری</th><th>مبلغ</th><th>شناسه رویداد</th><th>عملیات</th></tr></thead><tbody>
  <?php foreach($section['rows'] as $row):?><tr><td><?=$h(fin_jalali($row[$section['date']]??null))?></td><td><?=$h($row['invoice_number']??'—')?> / <?=$h($row['order_number']??'—')?></td><td><?=$h($row['full_name']??'—')?></td><td><?=$money($row[$section['amount']]??0)?></td><td><bdi dir="ltr"><?=(int)$row[$section['id']]?></bdi></td><td><form method="post" onsubmit="return confirm('ثبت سند حسابداری برای این رویداد انجام شود؟')"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="<?=$h($section['action'])?>"><input type="hidden" name="source_id" value="<?=(int)$row[$section['id']]?>"><input type="password" name="admin_password" required autocomplete="current-password" placeholder="رمز فعلی مدیر"><button class="finance-admin__btn finance-admin__btn--primary" type="submit"><?=$h($section['label'])?></button></form></td></tr><?php endforeach;?>
  </tbody></table></div><?php endif;?>
 </section>
 <?php endforeach;?>
</main>
<?php $content=ob_get_clean();require ROOT_PATH.'/views/layouts/admin.php';
