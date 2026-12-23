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
$readOne=static function(string $sql,array $params=[]) use($db): array {
    try{$s=$db->prepare($sql);$s->execute($params);return $s->fetch(PDO::FETCH_ASSOC)?:[];}
    catch(Throwable $e){error_log('[finance-center] '.$e->getMessage());return [];}
};
$readAll=static function(string $sql,array $params=[]) use($db): array {
    try{$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll(PDO::FETCH_ASSOC);}
    catch(Throwable $e){error_log('[finance-center] '.$e->getMessage());return [];}
};

$sales=$readOne("SELECT COUNT(*) invoice_count,COALESCE(SUM(total),0) total FROM invoices WHERE status<>'void' AND issued_at BETWEEN ? AND ?",[$from,$to]);
$receipts=$readOne("SELECT COUNT(*) receipt_count,COALESCE(SUM(v.verified_amount),0) amount FROM payment_verifications v JOIN payment_submissions ps ON ps.id=v.payment_submission_id WHERE v.status IN ('verified','adjusted') AND ps.status='verified' AND ps.method<>'online' AND v.verified_at BETWEEN ? AND ?",[$from,$to]);
$sadad=$readOne("SELECT COUNT(*) total_attempts,SUM(status='verified') verified_count,COALESCE(SUM(CASE WHEN status='verified' THEN amount_toman ELSE 0 END),0) verified_amount,SUM(status IN ('failed','verify_failed')) failed_count,SUM(status='pending') pending_count,COALESCE(SUM(CASE WHEN status IN ('failed','verify_failed') THEN amount_toman ELSE 0 END),0) failed_amount FROM sadad_gateway_transactions WHERE created_at BETWEEN ? AND ?",[$from,$to]);
$refunds=$readOne("SELECT COUNT(*) refund_count,COALESCE(SUM(amount),0) amount FROM financial_transactions WHERE type='refund' AND status='completed' AND completed_at BETWEEN ? AND ?",[$from,$to]);
$refundDue=$readOne("SELECT COUNT(*) item_count,COALESCE(SUM(amount),0) amount FROM financial_transactions WHERE type='refund_payable' AND status='pending' AND created_at BETWEEN ? AND ?",[$from,$to]);
$incidents=$readOne("SELECT COUNT(*) total,SUM(status IN ('open','investigating','waiting_bank')) open_count,SUM(priority='urgent' AND status NOT IN ('resolved','closed')) urgent_count FROM finance_payment_incidents WHERE created_at BETWEEN ? AND ?",[$from,$to]);
$latestReceipts=$readAll("SELECT v.id,v.verified_amount,v.verified_at,v.status,i.invoice_number,o.order_number,u.full_name,ps.method,ps.reference_no FROM payment_verifications v JOIN invoices i ON i.id=v.invoice_id JOIN orders o ON o.id=i.order_id JOIN users u ON u.id=i.user_id JOIN payment_submissions ps ON ps.id=v.payment_submission_id WHERE v.status IN ('verified','adjusted') AND v.verified_at BETWEEN ? AND ? ORDER BY v.verified_at DESC LIMIT 10",[$from,$to]);
$latestRefunds=$readAll("SELECT ft.id,ft.amount,ft.method,ft.document_no,ft.reference_no,ft.completed_at,i.invoice_number,o.order_number,u.full_name FROM financial_transactions ft JOIN invoices i ON i.id=ft.invoice_id JOIN orders o ON o.id=i.order_id JOIN users u ON u.id=ft.user_id WHERE ft.type='refund' AND ft.status='completed' AND ft.completed_at BETWEEN ? AND ? ORDER BY ft.completed_at DESC LIMIT 10",[$from,$to]);
$failedSadad=$readAll("SELECT g.id,g.sadad_order_id,g.amount_toman,g.status,g.callback_res_code,g.verify_res_code,g.retrieval_ref_no,g.system_trace_no,g.created_at,i.invoice_number,o.order_number,u.full_name FROM sadad_gateway_transactions g JOIN payment_submissions ps ON ps.id=g.payment_submission_id JOIN invoices i ON i.id=ps.invoice_id JOIN orders o ON o.id=i.order_id JOIN users u ON u.id=i.user_id WHERE g.status IN ('failed','verify_failed','pending') AND g.created_at BETWEEN ? AND ? ORDER BY g.created_at DESC LIMIT 10",[$from,$to]);

$pageTitle='مرکز مدیریت مالی';
$activeMenu='financial-center';
$pageStyles='<link rel="stylesheet" href="/assets/css/admin-finance-control-center.css?v='.(int)@filemtime(ROOT_PATH.'/public/assets/css/admin-finance-control-center.css').'">';
ob_start();
?>
<main class="finance-admin">
 <header class="finance-admin__head">
  <div><h1>مرکز مدیریت مالی</h1><p class="finance-admin__lead">نمای یکپارچه رویدادهای مالی ثبت‌شده در سامانه؛ مبالغ به تومان و بر اساس تاریخ رویداد گزارش می‌شوند.</p></div>
  <div class="finance-admin__actions">
   <a class="finance-admin__btn" href="/admin/payments">مدیریت دریافت‌ها</a>
   <a class="finance-admin__btn finance-admin__btn--primary" href="/admin/payment-incidents">مرکز مغایرت و شکایات</a>
  </div>
 </header>
 <form class="finance-admin__panel finance-admin__filters" method="get">
  <div class="finance-admin__field"><label for="from">از تاریخ (شمسی یا میلادی)</label><input id="from" name="from" value="<?=$h($_GET['from']??'')?>" placeholder="۱۴۰۵/۰۱/۰۱"></div>
  <div class="finance-admin__field"><label for="to">تا تاریخ</label><input id="to" name="to" value="<?=$h($_GET['to']??'')?>" placeholder="۱۴۰۵/۱۲/۲۹"></div>
  <button class="finance-admin__btn finance-admin__btn--primary" type="submit">اعمال بازه</button>
  <a class="finance-admin__btn" href="/admin/financial-center">ماه جاری</a>
  <span class="finance-admin__muted">بازه محاسباتی: <bdi dir="ltr"><?=$h($from)?></bdi> تا <bdi dir="ltr"><?=$h(substr($to,0,10))?></bdi></span>
 </form>
 <div class="finance-admin__notice finance-admin__notice--warning">توجه: «فاکتور صادرشده»، «دریافت تأییدشده»، «تراکنش درگاه» و «عودت واقعی» رویدادهای جدا هستند و نباید با هم جمع شوند. این داشبورد گزارش مدیریتی است و جایگزین دفتر کل تطبیق‌شده یا اظهارنامه مالیاتی نیست.</div>
 <section class="finance-admin__grid" aria-label="شاخص‌های مالی">
  <div class="finance-admin__metric"><small>فاکتورهای صادرشده در بازه</small><strong><?=number_format((int)($sales['invoice_count']??0))?></strong><span><?=$money($sales['total']??0)?></span></div>
  <div class="finance-admin__metric"><small>دریافت‌های تأییدشده غیردرگاهی</small><strong><?=number_format((int)($receipts['receipt_count']??0))?></strong><span><?=$money($receipts['amount']??0)?></span></div>
  <div class="finance-admin__metric"><small>تراکنش‌های سداد</small><strong><?=number_format((int)($sadad['total_attempts']??0))?></strong><span><?=number_format((int)($sadad['verified_count']??0))?> موفق · <?=number_format((int)($sadad['failed_count']??0))?> ناموفق</span></div>
  <div class="finance-admin__metric"><small>مبلغ پرداخت موفق سداد</small><strong><?=$money($sadad['verified_amount']??0)?></strong><span><?=number_format((int)($sadad['verified_count']??0))?> تراکنش تأییدشده</span></div>
  <div class="finance-admin__metric"><small>مبلغ تلاش‌های ناموفق سداد</small><strong><?=$money($sadad['failed_amount']??0)?></strong><span><?=number_format((int)($sadad['pending_count']??0))?> مورد در انتظار</span></div>
  <div class="finance-admin__metric"><small>عودت واقعی تکمیل‌شده</small><strong><?=$money($refunds['amount']??0)?></strong><span><?=number_format((int)($refunds['refund_count']??0))?> تراکنش</span></div>
  <div class="finance-admin__metric"><small>تعهد عودت پرداخت‌نشده</small><strong><?=$money($refundDue['amount']??0)?></strong><span><?=number_format((int)($refundDue['item_count']??0))?> مورد در انتظار</span></div>
  <div class="finance-admin__metric"><small>پرونده‌های مغایرت باز</small><strong><?=number_format((int)($incidents['open_count']??0))?></strong><span><?=number_format((int)($incidents['total']??0))?> پرونده ایجادشده در بازه</span></div>
  <div class="finance-admin__metric"><small>مغایرت‌های فوری باز</small><strong><?=number_format((int)($incidents['urgent_count']??0))?></strong><span>نیازمند پیگیری سریع</span></div>
 </section>
 <div class="finance-admin__split">
  <section class="finance-admin__panel">
   <h2>آخرین دریافت‌های تأییدشده</h2>
   <?php if(!$latestReceipts):?><div class="finance-admin__empty">در این بازه دریافت تأییدشده‌ای ثبت نشده است.</div><?php else:?>
   <div class="finance-admin__table-wrap"><table><thead><tr><th>تاریخ</th><th>فاکتور / سفارش</th><th>خریدار</th><th>روش</th><th>مبلغ</th></tr></thead><tbody>
   <?php foreach($latestReceipts as $r):?><tr><td><?=$h(fin_jalali($r['verified_at']))?></td><td><?=$h($r['invoice_number'])?><br><small><?=$h($r['order_number'])?></small></td><td><?=$h($r['full_name'])?></td><td><?=$h($r['method'])?></td><td><?=$money($r['verified_amount'])?></td></tr><?php endforeach;?>
   </tbody></table></div><?php endif;?>
  </section>
  <section class="finance-admin__panel">
   <h2>آخرین عودت‌های واقعی</h2>
   <?php if(!$latestRefunds):?><div class="finance-admin__empty">عودت تکمیل‌شده‌ای در این بازه ثبت نشده است.</div><?php else:?>
   <div class="finance-admin__table-wrap"><table><thead><tr><th>تاریخ</th><th>فاکتور / سفارش</th><th>مشتری</th><th>سند / پیگیری</th><th>مبلغ</th></tr></thead><tbody>
   <?php foreach($latestRefunds as $r):?><tr><td><?=$h(fin_jalali($r['completed_at']))?></td><td><?=$h($r['invoice_number'])?><br><small><?=$h($r['order_number'])?></small></td><td><?=$h($r['full_name'])?></td><td><?=$h($r['document_no']?:$r['reference_no']?:'ثبت نشده')?></td><td><?=$money($r['amount'])?></td></tr><?php endforeach;?>
   </tbody></table></div><?php endif;?>
  </section>
 </div>
 <section class="finance-admin__panel">
  <div class="finance-admin__head"><h2>تلاش‌های سداد نیازمند بررسی</h2><a class="finance-admin__btn" href="/admin/payment-incidents">ثبت یا پیگیری پرونده</a></div>
  <?php if(!$failedSadad):?><div class="finance-admin__empty">تراکنش ناموفق یا در انتظار در این بازه پیدا نشد.</div><?php else:?>
  <div class="finance-admin__table-wrap"><table><thead><tr><th>تاریخ</th><th>مشتری</th><th>فاکتور / سفارش</th><th>شناسه سفارش سداد</th><th>وضعیت</th><th>مبلغ</th><th>پیگیری</th></tr></thead><tbody>
  <?php foreach($failedSadad as $r):?><tr><td><?=$h(fin_jalali($r['created_at']))?></td><td><?=$h($r['full_name'])?></td><td><?=$h($r['invoice_number'])?> / <?=$h($r['order_number'])?></td><td><bdi dir="ltr"><?=$h($r['sadad_order_id'])?></bdi></td><td><span class="finance-admin__badge <?=$r['status']==='failed'||$r['status']==='verify_failed'?'finance-admin__badge--bad':'finance-admin__badge--warn'?>"><?=$h($r['status'])?></span></td><td><?=$money($r['amount_toman'])?></td><td><?=$h($r['retrieval_ref_no']?:$r['system_trace_no']?:'—')?></td></tr><?php endforeach;?>
  </tbody></table></div><?php endif;?>
 </section>
 <section class="finance-admin__grid">
  <a class="finance-admin__card-link" href="/admin/financial-settings"><strong>تنظیمات مالی و مالیاتی</strong><span>پرونده مؤدی حقیقی، حساب‌های بانکی و قواعد مالیاتی</span></a>
  <a class="finance-admin__card-link" href="/admin/financial-posting"><strong>سندگذاری رویدادهای مالی</strong><span>ثبت کنترل‌شده اسناد فروش، دریافت و عودت</span></a>
  <a class="finance-admin__card-link" href="/admin/accounting-journals"><strong>دفتر اسناد حسابداری</strong><span>مشاهده اسناد دوطرفه ثبت‌شده</span></a>
  <a class="finance-admin__card-link" href="/admin/financial-statements"><strong>صورت‌های مالی</strong><span>تراز آزمایشی، سود و زیان و کنترل مالیاتی</span></a>
 </section>
</main>
<?php
$content=ob_get_clean();
require ROOT_PATH.'/views/layouts/admin.php';
