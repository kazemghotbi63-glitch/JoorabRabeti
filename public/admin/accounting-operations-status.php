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
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-accounting-operations-status.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-accounting-operations-status.css') . '">';
ob_start();?>
<main class="accounting-operations-status">
<h1 class="accounting-operations-status__title">وضعیت زیرساخت حسابداری و تطبیق بانکی</h1>
<p class="accounting-operations-status__description">این صفحه صرفاً وضعیت جداول فازهای ۰۶۴ تا ۰۶۷ را نشان می‌دهد و هیچ سند یا مانده‌ای را تغییر نمی‌دهد.</p>
<div class="accounting-operations-status__warning">
<strong>هشدار:</strong> ثبت سند فروش/دریافت/عودت در این فازها از طریق فراخوانی کنترل‌شده سرویس انجام می‌شود؛ هیچ backfill خودکار روی سوابق قدیمی اجرا نشده است. تطبیق بانکی نیز اختلاف را گزارش می‌کند و خودش سند تعدیل نمی‌سازد.
</div>
<div class="accounting-operations-status__table-wrap">
<table class="accounting-operations-status__table"><thead><tr class="accounting-operations-status__table-head"><th class="accounting-operations-status__header-cell">جدول</th><th class="accounting-operations-status__header-cell">وضعیت</th><th class="accounting-operations-status__header-cell">تعداد رکورد</th></tr></thead><tbody>
<?php foreach($checks as $c):?><tr><td class="accounting-operations-status__cell"><bdi dir="ltr"><?= $h($c['table']) ?></bdi></td><td class="accounting-operations-status__cell"><?= $c['exists']?'موجود':'ایجاد نشده' ?></td><td class="accounting-operations-status__cell"><?= $c['exists']?number_format($c['count']):'—' ?></td></tr><?php endforeach;?>
</tbody></table></div>
</main>
<?php $content=ob_get_clean();require ROOT_PATH.'/views/layouts/admin.php';
