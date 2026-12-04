<?php
declare(strict_types=1);

$__bp=[__DIR__.'/../../sock-b2b/config/bootstrap.php',__DIR__.'/../../config/bootstrap.php'];
foreach($__bp as $__b){if(is_file($__b)){require_once $__b;break;}}
unset($__bp,$__b);
require_once ROOT_PATH.'/config/database.php';
require_once ROOT_PATH.'/config/auth.php';
require_once ROOT_PATH.'/public/admin/financial-helpers.php';
require_admin();

$db=db();
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$money=static fn($v)=>number_format((int)$v).' تومان';
[$from,$to]=fin_dateRange();

/*
 * Read-only operational/tax reconciliation.
 * Sales are grouped by invoice issue date; cancellations by cancellation date;
 * cash refunds by completed_at. These are separate event streams and are NOT
 * collapsed into one tax-return figure.
 */
$issued=$db->prepare("
 SELECT COUNT(*) invoice_count,COALESCE(SUM(i.total),0) gross_sales,
        COALESCE(SUM(i.vat_amount),0) vat_on_issued_invoices
 FROM invoices i WHERE i.issued_at BETWEEN ? AND ?
");
$issued->execute([$from,$to]);$sales=$issued->fetch(PDO::FETCH_ASSOC)?:[];

$voids=$db->prepare("
 SELECT COUNT(*) void_count,COALESCE(SUM(i.total),0) voided_invoice_total,
        COALESCE(SUM(i.vat_amount),0) voided_invoice_vat
 FROM invoices i JOIN orders o ON o.id=i.order_id
 WHERE o.status IN ('cancelled','expired')
   AND COALESCE(o.cancelled_at,i.voided_at) BETWEEN ? AND ?
");
$voids->execute([$from,$to]);$void=$voids->fetch(PDO::FETCH_ASSOC)?:[];

$refunds=$db->prepare("
 SELECT COUNT(*) refund_count,COALESCE(SUM(ft.amount),0) completed_refunds
 FROM financial_transactions ft
 WHERE ft.type='refund' AND ft.status='completed'
   AND ft.completed_at BETWEEN ? AND ?
");
$refunds->execute([$from,$to]);$refund=$refunds->fetch(PDO::FETCH_ASSOC)?:[];

$receipts=$db->prepare("
 SELECT COUNT(*) receipt_count,COALESCE(SUM(v.verified_amount),0) verified_receipts
 FROM payment_verifications v
 WHERE v.status IN ('verified','adjusted') AND v.verified_at BETWEEN ? AND ?
");
$receipts->execute([$from,$to]);$receipt=$receipts->fetch(PDO::FETCH_ASSOC)?:[];

$missingCredit=$db->prepare("
 SELECT i.id,i.invoice_number,i.total,i.vat_amount,i.status AS invoice_status,
        o.order_number,o.status AS order_status,o.cancelled_at,
        i.credit_note_number,i.credit_note_at,i.tax_system_tracking_id
 FROM invoices i JOIN orders o ON o.id=i.order_id
 WHERE o.status IN ('cancelled','expired')
   AND COALESCE(o.cancelled_at,i.voided_at) BETWEEN ? AND ?
   AND (i.credit_note_number IS NULL OR i.credit_note_number='')
 ORDER BY COALESCE(o.cancelled_at,i.voided_at) DESC LIMIT 100
");
$missingCredit->execute([$from,$to]);$creditRows=$missingCredit->fetchAll(PDO::FETCH_ASSOC);

$missingTracking=$db->prepare("
 SELECT i.id,i.invoice_number,i.total,i.vat_amount,i.status,o.order_number,o.status AS order_status
 FROM invoices i JOIN orders o ON o.id=i.order_id
 WHERE i.issued_at BETWEEN ? AND ?
   AND (i.tax_system_tracking_id IS NULL OR i.tax_system_tracking_id='')
 ORDER BY i.issued_at DESC LIMIT 100
");
$missingTracking->execute([$from,$to]);$trackingRows=$missingTracking->fetchAll(PDO::FETCH_ASSOC);

$refundLinks=$db->prepare("
 SELECT ft.id,ft.invoice_id,ft.refund_request_id,ft.amount,ft.document_no,ft.reference_no,ft.completed_at,
        i.invoice_number,o.order_number,u.full_name
 FROM financial_transactions ft
 JOIN invoices i ON i.id=ft.invoice_id
 JOIN orders o ON o.id=i.order_id
 JOIN users u ON u.id=ft.user_id
 WHERE ft.type='refund' AND ft.status='completed'
   AND ft.completed_at BETWEEN ? AND ?
   AND (ft.document_no IS NULL OR ft.document_no='')
   AND (ft.reference_no IS NULL OR ft.reference_no='')
 ORDER BY ft.completed_at DESC LIMIT 100
");
$refundLinks->execute([$from,$to]);$unreferencedRefunds=$refundLinks->fetchAll(PDO::FETCH_ASSOC);

$success=[];
if(count($creditRows))$success[]='برای برخی سفارش‌های لغوشده شماره سند اصلاحی/اعتباری ثبت‌شده در فاکتور وجود ندارد.';
if(count($trackingRows))$success[]='برای برخی فاکتورها شناسه رهگیری مالیاتی ثبت نشده است.';
if(count($unreferencedRefunds))$success[]='برخی عودت‌های تکمیل‌شده فاقد شماره سند و شماره پیگیری هستند.';

$pageTitle='تطبیق حسابداری و مالیاتی';
$activeMenu='';
$pageStyles=<<<'CSS'
<style>
.taxr{max-width:1200px;margin:auto;color:#182230}.taxr *{box-sizing:border-box}.taxr h1{font-size:1.45rem;margin:0 0 8px}.taxr .lead{color:#667085;line-height:1.8}.taxr .note{padding:14px;border:1px solid #b2ddff;background:#eff8ff;border-radius:12px;line-height:1.9;margin:15px 0}.taxr .filters{display:flex;gap:8px;align-items:end;flex-wrap:wrap;margin:15px 0}.taxr label{display:block;font-size:.8rem;font-weight:700;margin-bottom:5px}.taxr input{min-height:40px;border:1px solid #d0d5dd;border-radius:8px;padding:8px;font:inherit}.taxr button{min-height:40px;border:0;border-radius:8px;padding:8px 15px;background:#175cd3;color:white;font:inherit;font-weight:700}.taxr .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin:16px 0}.taxr .metric{border:1px solid #e4e7ec;border-radius:13px;padding:14px;background:white}.taxr .metric small{display:block;color:#667085}.taxr .metric b{display:block;font-size:1.1rem;margin-top:8px}.taxr section{margin:24px 0}.taxr h2{font-size:1.05rem;margin:0 0 10px}.taxr .warn{padding:11px 14px;border-radius:10px;background:#fffaeb;color:#93370d;margin:8px 0;line-height:1.8}.taxr .ok{padding:11px 14px;border-radius:10px;background:#ecfdf3;color:#067647;margin:8px 0}.taxr .tablewrap{overflow:auto;border:1px solid #eaecf0;border-radius:12px;background:white}.taxr table{border-collapse:collapse;width:100%;font-size:.82rem;white-space:nowrap}.taxr th,.taxr td{padding:9px 11px;text-align:right;border-bottom:1px solid #eaecf0}.taxr th{background:#f9fafb;color:#475467}.taxr .muted{color:#667085;font-size:.8rem;line-height:1.8}
</style>
CSS;
ob_start();
?>
<main class="taxr">
<h1>تطبیق حسابداری و مالیاتی</h1>
<p class="lead">گزارش رویدادمحور فروش، ابطال فاکتور، دریافت وجه و عودت واقعی در بازه انتخابی.</p>
<div class="note"><b>مهم:</b> این گزارش عملیاتی و فقط‌خواندنی است. جمع فروش، جمع دریافت بانکی، ابطال فاکتور و عودت وجه چهار مفهوم جدا هستند. «فروش خالص مالیاتی» یا اظهارنامه قطعی از جمع ساده این اعداد به دست نمی‌آید و باید با قواعد صورتحساب الکترونیکی، اسناد اصلاحی/ابطالی و تأیید سامانه مالیاتی تطبیق داده شود.</div>
<form class="filters" method="get">
 <div><label for="from">از تاریخ (شمسی یا میلادی)</label><input id="from" name="from" value="<?= $h($_GET['from']??'') ?>" placeholder="1405/09/01"></div>
 <div><label for="to">تا تاریخ (شمسی یا میلادی)</label><input id="to" name="to" value="<?= $h($_GET['to']??'') ?>" placeholder="1405/09/30"></div>
 <button type="submit">اعمال بازه</button>
 <a href="/admin/tax-reconciliation" style="align-self:center">ماه جاری</a>
</form>
<p class="muted">بازه میلادی محاسبه‌شده: <bdi dir="ltr"><?= $h($from) ?></bdi> تا <bdi dir="ltr"><?= $h($to) ?></bdi></p>
<div class="grid">
 <div class="metric"><small>تعداد فاکتورهای صادرشده</small><b><?= number_format((int)($sales['invoice_count']??0)) ?></b></div>
 <div class="metric"><small>مبلغ کل فاکتورهای صادرشده</small><b><?= $money($sales['gross_sales']??0) ?></b></div>
 <div class="metric"><small>مالیات ثبت‌شده روی فاکتورها</small><b><?= $money($sales['vat_on_issued_invoices']??0) ?></b></div>
 <div class="metric"><small>فاکتورهای سفارش لغوشده</small><b><?= number_format((int)($void['void_count']??0)) ?></b></div>
 <div class="metric"><small>مبلغ فاکتورهای لغوشده</small><b><?= $money($void['voided_invoice_total']??0) ?></b></div>
 <div class="metric"><small>مالیات فاکتورهای لغوشده</small><b><?= $money($void['voided_invoice_vat']??0) ?></b></div>
 <div class="metric"><small>دریافت‌های تأییدشده</small><b><?= $money($receipt['verified_receipts']??0) ?></b></div>
 <div class="metric"><small>عودت‌های واقعی تکمیل‌شده</small><b><?= $money($refund['completed_refunds']??0) ?></b></div>
</div>
<section>
<h2>هشدارهای تطبیق</h2>
<?php if(!$success):?><div class="ok">در کنترل‌های پایه این بازه، موردی از سه نوع هشدار زیر پیدا نشد. این به معنی تأیید نهایی مالیاتی نیست.</div><?php else:foreach($success as $msg):?><div class="warn"><?= $h($msg) ?></div><?php endforeach;endif;?>
</section>
<section>
<h2>سفارش‌های لغوشده بدون شماره سند اصلاحی/اعتباری</h2>
<div class="muted">حداکثر ۱۰۰ مورد؛ بر اساس فیلدهای موجود در جدول invoices.</div>
<?php if(!$creditRows):?><div class="ok">موردی پیدا نشد.</div><?php else:?>
<div class="tablewrap"><table><thead><tr><th>سفارش</th><th>فاکتور</th><th>مبلغ</th><th>مالیات</th><th>وضعیت</th><th>زمان لغو</th><th>شناسه مالیاتی</th></tr></thead><tbody>
<?php foreach($creditRows as $r):?><tr><td><?= $h($r['order_number']) ?></td><td><?= $h($r['invoice_number']) ?></td><td><?= $money($r['total']) ?></td><td><?= $money($r['vat_amount']) ?></td><td><?= $h($r['invoice_status'].' / '.$r['order_status']) ?></td><td><?= $h($r['cancelled_at']) ?></td><td><?= $h($r['tax_system_tracking_id']?:'—') ?></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?>
</section>
<section>
<h2>فاکتورهای بدون شناسه رهگیری مالیاتی</h2>
<?php if(!$trackingRows):?><div class="ok">موردی پیدا نشد.</div><?php else:?>
<div class="tablewrap"><table><thead><tr><th>سفارش</th><th>فاکتور</th><th>مبلغ</th><th>مالیات</th><th>وضعیت سفارش</th></tr></thead><tbody>
<?php foreach($trackingRows as $r):?><tr><td><?= $h($r['order_number']) ?></td><td><?= $h($r['invoice_number']) ?></td><td><?= $money($r['total']) ?></td><td><?= $money($r['vat_amount']) ?></td><td><?= $h($r['order_status']) ?></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?>
</section>
<section>
<h2>عودت‌های تکمیل‌شده بدون سند یا پیگیری بانکی</h2>
<?php if(!$unreferencedRefunds):?><div class="ok">موردی پیدا نشد.</div><?php else:?>
<div class="tablewrap"><table><thead><tr><th>سفارش</th><th>فاکتور</th><th>مشتری</th><th>مبلغ</th><th>تاریخ</th></tr></thead><tbody>
<?php foreach($unreferencedRefunds as $r):?><tr><td><?= $h($r['order_number']) ?></td><td><?= $h($r['invoice_number']) ?></td><td><?= $h($r['full_name']) ?></td><td><?= $money($r['amount']) ?></td><td><?= $h($r['completed_at']) ?></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?>
</section>
<p class="muted">این گزارش بر اساس ساختار فعلی پروژه شامل invoices، payment_verifications، financial_transactions و فیلدهای مالیاتی invoices است. اتصال مستقیم به سامانه مؤدیان یا دریافت وضعیت رسمی صورتحساب در این فاز پیاده‌سازی نشده است.</p>
</main>
<?php
$content=ob_get_clean();
require ROOT_PATH.'/views/layouts/admin.php';
