<?php
declare(strict_types=1);
$__bp=[__DIR__.'/../../sock-b2b/config/bootstrap.php',__DIR__.'/../../config/bootstrap.php'];
foreach($__bp as $__b){if(is_file($__b)){require_once $__b;break;}}
unset($__bp,$__b);
require_once ROOT_PATH.'/config/database.php';require_once ROOT_PATH.'/config/auth.php';require_admin();
$db=db();$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$checks=[];
foreach(['accounting_accounts','accounting_journals','accounting_journal_lines','accounting_event_runs','accounting_cost_documents','accounting_opening_batches','accounting_opening_lines','accounting_bank_reconciliations'] as $table){
 $s=$db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");$s->execute([$table]);$exists=(bool)$s->fetchColumn();
 $count=null;if($exists){$count=(int)$db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();}
 $checks[]=['table'=>$table,'exists'=>$exists,'count'=>$count];
}
$pageTitle='وضعیت زیرساخت حسابداری';$activeMenu='';
ob_start();?>
<main class="rbt-u-5882a2bd">
<h1 class="rbt-u-fcb07a6f">وضعیت زیرساخت حسابداری و تطبیق بانکی</h1>
<p class="rbt-u-302e44de">این صفحه صرفاً وضعیت جداول فازهای ۰۶۴ تا ۰۶۷ را نشان می‌دهد و هیچ سند یا مانده‌ای را تغییر نمی‌دهد.</p>
<div class="rbt-u-6c7028f3">
<strong>هشدار:</strong> ثبت سند فروش/دریافت/عودت در این فازها از طریق فراخوانی کنترل‌شده سرویس انجام می‌شود؛ هیچ backfill خودکار روی سوابق قدیمی اجرا نشده است. تطبیق بانکی نیز اختلاف را گزارش می‌کند و خودش سند تعدیل نمی‌سازد.
</div>
<div class="rbt-u-92efbe85">
<table class="rbt-u-2c8b732d"><thead><tr class="rbt-u-bd96c14e"><th class="rbt-u-b7a154c1">جدول</th><th class="rbt-u-b7a154c1">وضعیت</th><th class="rbt-u-b7a154c1">تعداد رکورد</th></tr></thead><tbody>
<?php foreach($checks as $c):?><tr><td class="rbt-u-14739375"><bdi dir="ltr"><?= $h($c['table']) ?></bdi></td><td class="rbt-u-14739375"><?= $c['exists']?'موجود':'ایجاد نشده' ?></td><td class="rbt-u-14739375"><?= $c['exists']?number_format($c['count']):'—' ?></td></tr><?php endforeach;?>
</tbody></table></div>
</main>
<?php $content=ob_get_clean();require ROOT_PATH.'/views/layouts/admin.php';
