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
<main style="max-width:1100px;margin:auto;color:#182230">
<h1 class="rbt-u-fs-1-4rem-1y41kkv">وضعیت زیرساخت حسابداری و تطبیق بانکی</h1>
<p class="rbt-u-c-667085-lh-1-9-dd9i3i">این صفحه صرفاً وضعیت جداول فازهای ۰۶۴ تا ۰۶۷ را نشان می‌دهد و هیچ سند یا مانده‌ای را تغییر نمی‌دهد.</p>
<div class="rbt-u-p-13px-bd-1px-solid--bg-eff8ff-u35p0z">
<strong>هشدار:</strong> ثبت سند فروش/دریافت/عودت در این فازها از طریق فراخوانی کنترل‌شده سرویس انجام می‌شود؛ هیچ backfill خودکار روی سوابق قدیمی اجرا نشده است. تطبیق بانکی نیز اختلاف را گزارش می‌کند و خودش سند تعدیل نمی‌سازد.
</div>
<div style="overflow:auto;border:1px solid #eaecf0;border-radius:12px">
<table style="width:100%;border-collapse:collapse"><thead><tr class="rbt-u-bg-f9fafb-1glr0pa"><th class="rbt-u-p-10px-ta-right-1ey8b7l">جدول</th><th class="rbt-u-p-10px-ta-right-1ey8b7l">وضعیت</th><th class="rbt-u-p-10px-ta-right-1ey8b7l">تعداد رکورد</th></tr></thead><tbody>
<?php foreach($checks as $c):?><tr><td style="padding:10px;border-top:1px solid #eaecf0"><bdi dir="ltr"><?= $h($c['table']) ?></bdi></td><td style="padding:10px;border-top:1px solid #eaecf0"><?= $c['exists']?'موجود':'ایجاد نشده' ?></td><td style="padding:10px;border-top:1px solid #eaecf0"><?= $c['exists']?number_format($c['count']):'—' ?></td></tr><?php endforeach;?>
</tbody></table></div>
</main>
<?php $content=ob_get_clean();require ROOT_PATH.'/views/layouts/admin.php';
