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
$money=static fn($v)=>number_format((int)$v).' تومان';
$fromInput=trim((string)($_GET['from']??''));
$toInput=trim((string)($_GET['to']??''));
$from=$fromInput!==''?jalali_input_to_gregorian($fromInput):null;
$to=$toInput!==''?jalali_input_to_gregorian($toInput):null;
if(!$from)$from=date('Y-m-01');
if(!$to)$to=date('Y-m-d');
$totals=$db->prepare("SELECT COUNT(*) journal_count,COALESCE(SUM(total_debit),0) debit,COALESCE(SUM(total_credit),0) credit
 FROM accounting_journals WHERE status IN ('posted','reversed') AND journal_date BETWEEN ? AND ?");
$totals->execute([$from,$to]);$summary=$totals->fetch(PDO::FETCH_ASSOC)?:[];
$accounts=$db->query("SELECT a.id,a.account_code,a.account_name,a.account_type,a.normal_balance,
 COALESCE(SUM(CASE WHEN j.status='posted' THEN l.debit ELSE 0 END),0) debit_total,
 COALESCE(SUM(CASE WHEN j.status='posted' THEN l.credit ELSE 0 END),0) credit_total
 FROM accounting_accounts a LEFT JOIN accounting_journal_lines l ON l.account_id=a.id
 LEFT JOIN accounting_journals j ON j.id=l.journal_id
 GROUP BY a.id ORDER BY a.account_code")->fetchAll(PDO::FETCH_ASSOC);
$stmt=$db->prepare("SELECT j.*,u.full_name creator_name FROM accounting_journals j
 LEFT JOIN users u ON u.id=j.created_by WHERE j.journal_date BETWEEN ? AND ?
 ORDER BY j.journal_date DESC,j.id DESC LIMIT 200");
$stmt->execute([$from,$to]);$journals=$stmt->fetchAll(PDO::FETCH_ASSOC);
$pageTitle='دفتر اسناد حسابداری';$activeMenu='';
$pageStyles=<<<'CSS'
<style>
.jr{max-width:1200px;margin:auto;color:#182230}.jr h1{font-size:1.4rem;margin:0 0 8px}.jr .muted{color:#667085;line-height:1.8;font-size:.82rem}.jr .note{padding:13px;border:1px solid #b2ddff;background:#eff8ff;border-radius:12px;line-height:1.8;margin:14px 0}.jr .filters,.jr .cards{display:flex;gap:10px;flex-wrap:wrap;margin:15px 0}.jr .filters label{display:block;font-size:.8rem;margin-bottom:4px}.jr input{padding:8px;border:1px solid #d0d5dd;border-radius:8px;min-height:38px}.jr button{padding:9px 14px;border:0;border-radius:8px;background:#175cd3;color:white;font-weight:700}.jr .metric{border:1px solid #e4e7ec;border-radius:12px;padding:13px;min-width:170px;background:#fff}.jr .metric small{display:block;color:#667085}.jr .metric b{display:block;margin-top:6px}.jr section{margin:24px 0}.jr h2{font-size:1.05rem}.jr .wrap{overflow:auto;border:1px solid #eaecf0;border-radius:12px;background:white}.jr table{width:100%;border-collapse:collapse;white-space:nowrap;font-size:.82rem}.jr th,.jr td{text-align:right;padding:9px;border-bottom:1px solid #eaecf0}.jr th{background:#f9fafb}.jr .empty{padding:16px;border:1px dashed #d0d5dd;border-radius:10px;color:#667085}
</style>
CSS;
ob_start();
?>
<main class="jr">
<h1>دفتر اسناد حسابداری دوطرفه</h1>
<p class="muted">نمایش حساب‌ها، گردش بدهکار/بستانکار و اسناد ثبت‌شده. این صفحه در فاز ۰۶۴ فقط‌خواندنی است.</p>
<div class="note"><b>مهم:</b> ساختار دفتر کل ایجاد شده، اما رویدادهای قدیمی فروش و پرداخت هنوز به‌صورت خودکار سندگذاری نشده‌اند. تا زمان تأیید نگاشت حساب‌ها و تطبیق افتتاحیه، مانده این صفحه را مانده قطعی شرکت تلقی نکنید.</div>
<form class="filters" method="get">
 <div><label>از تاریخ (شمسی)</label><input type="text" inputmode="numeric" name="from" placeholder="۱۴۰۵/۰۹/۰۱" value="<?= $h(jalali_input_value($from)) ?>"></div>
 <div><label>تا تاریخ (شمسی)</label><input type="text" inputmode="numeric" name="to" placeholder="۱۴۰۵/۰۹/۳۰" value="<?= $h(jalali_input_value($to)) ?>"></div>
 <button>اعمال بازه</button>
</form>
<div class="cards">
 <div class="metric"><small>تعداد اسناد</small><b><?= number_format((int)($summary['journal_count']??0)) ?></b></div>
 <div class="metric"><small>جمع بدهکار</small><b><?= $money($summary['debit']??0) ?></b></div>
 <div class="metric"><small>جمع بستانکار</small><b><?= $money($summary['credit']??0) ?></b></div>
</div>
<section><h2>سرفصل حساب‌ها و گردش تجمعی</h2>
<div class="wrap"><table><thead><tr><th>کد</th><th>نام حساب</th><th>نوع</th><th>ماهیت</th><th>بدهکار</th><th>بستانکار</th><th>مانده خام</th></tr></thead><tbody>
<?php foreach($accounts as $a):$balance=(int)$a['debit_total']-(int)$a['credit_total'];?><tr><td><?= $h($a['account_code']) ?></td><td><?= $h($a['account_name']) ?></td><td><?= $h($a['account_type']) ?></td><td><?= $h($a['normal_balance']) ?></td><td><?= $money($a['debit_total']) ?></td><td><?= $money($a['credit_total']) ?></td><td><?= $money(abs($balance)).($balance<0?' بستانکار':' بدهکار') ?></td></tr><?php endforeach;?>
</tbody></table></div></section>
<section><h2>اسناد حسابداری</h2>
<?php if(!$journals):?><div class="empty">در این بازه سندی ثبت نشده است. اسناد تاریخی به‌صورت خودکار ساخته نمی‌شوند.</div><?php else:?>
<div class="wrap"><table><thead><tr><th>شماره سند</th><th>تاریخ</th><th>شرح</th><th>منبع</th><th>وضعیت</th><th>بدهکار</th><th>بستانکار</th><th>ثبت‌کننده</th></tr></thead><tbody>
<?php foreach($journals as $j):?><tr><td><bdi dir="ltr"><?= $h($j['journal_number']) ?></bdi></td><td><?= $h(jdate_fa($j['journal_date'])) ?></td><td><?= $h($j['description']) ?></td><td><?= $h($j['source_type'].' / '.($j['source_id']??'—')) ?></td><td><?= $h($j['status']) ?></td><td><?= $money($j['total_debit']) ?></td><td><?= $money($j['total_credit']) ?></td><td><?= $h($j['creator_name']??'—') ?></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?>
</section>
<p class="muted">این دفتر گزارش مدیریتی است؛ برای استفاده رسمی، نگاشت حساب‌ها، افتتاحیه، اسناد معکوس و اتصال اتوماتیک رویدادها باید در فازهای بعدی تست و تأیید شود.</p>
</main>
<?php $content=ob_get_clean();require ROOT_PATH.'/views/layouts/admin.php';
