<?php
declare(strict_types=1);

$__bp=[__DIR__.'/../../sock-b2b/config/bootstrap.php',__DIR__.'/../../config/bootstrap.php'];
foreach($__bp as $__b){if(is_file($__b)){require_once $__b;break;}}
unset($__bp,$__b);
require_once ROOT_PATH.'/config/database.php';
require_once ROOT_PATH.'/config/auth.php';
require_once ROOT_PATH.'/app/services/RefundInstructionService.php';
require_admin();

$db=db();
$adminId=(int)($_SESSION['admin_id']??0);
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$money=static fn($v)=>number_format((int)$v).' تومان';
$csrf=csrf_token();

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!hash_equals($csrf,(string)($_POST['csrf']??''))){http_response_code(403);exit('درخواست نامعتبر است.');}
    $action=(string)($_POST['action']??'');
    try{
        if($action==='approve'){
            RefundInstructionService::approveRequest($db,(int)($_POST['request_id']??0),$adminId,trim((string)($_POST['note']??'')));
            $msg='درخواست استرداد تأیید شد؛ هنوز هیچ وجهی منتقل یا ثبت نهایی نشده است.';
        }elseif($action==='issue'){
            $digits=strtr(trim((string)($_POST['amount']??'')),['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
            $amount=filter_var(str_replace([',','٬',' '],'',$digits),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($amount===false)throw new InvalidArgumentException('مبلغ دستور معتبر نیست.');
            $id=RefundInstructionService::issue($db,(int)($_POST['request_id']??0),(int)$amount,(string)($_POST['method']??''),$adminId);
            $msg='دستور پرداخت با شناسه '.$id.' صادر شد. این دستور به‌تنهایی به معنی انتقال وجه نیست.';
        }elseif($action==='confirm'){
            $txn=RefundInstructionService::confirm($db,(int)($_POST['instruction_id']??0),$adminId,(string)($_POST['document_no']??''),(string)($_POST['reference_no']??''));
            $msg='انتقال وجه تأیید شد و سند مالی شماره '.$txn.' ثبت گردید.';
        }elseif($action==='cancel'){
            RefundInstructionService::cancel($db,(int)($_POST['instruction_id']??0),$adminId,(string)($_POST['reason']??''));
            $msg='دستور پرداخت لغو شد؛ هیچ عودت مالی ثبت نشد.';
        }else throw new InvalidArgumentException('عملیات ناشناخته است.');
        header('Location:/admin/refund-workflow?success='.urlencode($msg));exit;
    }catch(Throwable $e){
        error_log('REFUND INSTRUCTION WORKFLOW: '.$e->getMessage());
        header('Location:/admin/refund-workflow?error='.urlencode($e->getMessage()));exit;
    }
}

$todayStart = date('Y-m-d 00:00:00');
$tomorrowStart = date('Y-m-d 00:00:00', strtotime('+1 day'));
$refundStatsStmt = $db->prepare("
 SELECT
   SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending_count,
   SUM(CASE WHEN status IN ('approved','partially_paid') THEN 1 ELSE 0 END) AS processing_count,
   SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END) AS today_count
 FROM refund_requests
 WHERE request_source='customer'
");
$refundStatsStmt->execute([$todayStart, $tomorrowStart]);
$refundStats = $refundStatsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$requests=$db->query("
 SELECT rr.*,o.order_number,i.invoice_number,u.full_name,u.mobile,
        COALESCE(pi.issued_total,0) issued_total,
        COALESCE(pi.confirmed_total,0) confirmed_total
 FROM refund_requests rr
 JOIN orders o ON o.id=rr.order_id
 JOIN invoices i ON i.id=rr.invoice_id
 JOIN users u ON u.id=rr.user_id
 LEFT JOIN (
   SELECT refund_request_id,
     SUM(CASE WHEN status='issued' THEN amount ELSE 0 END) issued_total,
     SUM(CASE WHEN status='confirmed' THEN amount ELSE 0 END) confirmed_total
   FROM refund_payment_instructions GROUP BY refund_request_id
 ) pi ON pi.refund_request_id=rr.id
 WHERE rr.status IN ('pending','approved','partially_paid')
 ORDER BY FIELD(rr.status,'pending','approved','partially_paid'),rr.created_at ASC
 LIMIT 250
")->fetchAll(PDO::FETCH_ASSOC);

$instructions=$db->query("
 SELECT p.*,rr.request_number,rr.refund_amount,rr.paid_total,o.order_number,i.invoice_number,u.full_name
 FROM refund_payment_instructions p
 JOIN refund_requests rr ON rr.id=p.refund_request_id
 JOIN orders o ON o.id=rr.order_id
 JOIN invoices i ON i.id=p.invoice_id
 JOIN users u ON u.id=p.user_id
 ORDER BY p.id DESC LIMIT 150
")->fetchAll(PDO::FETCH_ASSOC);

$success=trim((string)($_GET['success']??''));$error=trim((string)($_GET['error']??''));
$pageTitle='درخواست‌های بازگشت وجه';$activeMenu='refund-workflow';
$pageStyles=<<<'CSS'
<style>
.rp{max-width:1180px;margin:auto;color:#182230}.rp *{box-sizing:border-box}.rp h1{font-size:1.45rem;margin:0 0 8px}.rp .lead{color:#667085;line-height:1.9;margin:0 0 18px}.rp .alert{padding:12px 15px;border-radius:12px;margin:12px 0}.rp .ok{background:#ecfdf3;color:#067647}.rp .err{background:#fef3f2;color:#b42318}.rp .note{padding:13px 15px;border:1px solid #b2ddff;background:#eff8ff;border-radius:12px;line-height:1.9;margin:14px 0}.rp .card{border:1px solid #e4e7ec;border-radius:15px;background:#fff;padding:16px;margin:12px 0}.rp .head{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.rp h2{font-size:1rem;margin:0 0 5px}.rp .muted{font-size:.82rem;color:#667085;line-height:1.8}.rp .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px;margin:14px 0}.rp .stat{background:#f8fafc;padding:10px;border-radius:10px}.rp .stat small{display:block;color:#667085}.rp .stat b{display:block;margin-top:5px}.rp form{display:flex;gap:8px;align-items:end;flex-wrap:wrap;margin-top:10px;padding-top:10px;border-top:1px solid #eaecf0}.rp label{font-size:.78rem;display:block;font-weight:700;margin-bottom:4px}.rp input,.rp select{min-height:40px;border:1px solid #d0d5dd;border-radius:8px;padding:7px 9px;font:inherit;max-width:100%}.rp button{border:0;border-radius:8px;padding:10px 14px;background:#175cd3;color:white;font:inherit;font-weight:700;cursor:pointer}.rp button.secondary{background:#475467}.rp button.danger{background:#b42318}.rp .pill{background:#f2f4f7;border-radius:20px;padding:5px 9px;font-size:.78rem}.rp .section{margin-top:28px}.rp .empty{padding:20px;border:1px dashed #d0d5dd;border-radius:12px;color:#667085;text-align:center}
</style>
CSS;
ob_start();
?>
<main class="rp">
<h1>درخواست‌های بازگشت وجه</h1>
<p class="lead">درخواست‌های ثبت‌شده توسط مشتریان را پیگیری کنید. صدور دستور پرداخت با تأیید انتقال واقعی وجه متفاوت است؛ فقط انتقال تأییدشده سند عودت قطعی در حسابداری ایجاد می‌کند.</p>
<div class="stats" aria-label="خلاصه درخواست‌های بازگشت وجه">
 <div class="stat"><small>درخواست جدید و نیازمند بررسی</small><b><?= number_format((int)($refundStats['pending_count'] ?? 0)) ?></b></div>
 <div class="stat"><small>در حال انجام</small><b><?= number_format((int)($refundStats['processing_count'] ?? 0)) ?></b></div>
 <div class="stat"><small>ثبت‌شده امروز</small><b><?= number_format((int)($refundStats['today_count'] ?? 0)) ?></b></div>
</div>
<?php if($success!==''):?><div class="alert ok"><?= $h($success) ?></div><?php endif;?>
<?php if($error!==''):?><div class="alert err"><?= $h($error) ?></div><?php endif;?>
<div class="note"><b>قاعده مالی:</b> صدور دستور، رزرو/تعهد پرداخت است و به‌معنی کسر قطعی از بانک نیست. تا زمانی که واحد مالی شماره سند بانکی یا شناسه پیگیری انتقال واقعی را وارد و تأیید نکند، هیچ تراکنش `refund` با وضعیت completed ساخته نمی‌شود.</div>

<section class="section">
<h2>درخواست‌های مشتری</h2>
<?php if(!$requests):?><div class="empty">درخواست باز استردادی وجود ندارد.</div><?php endif;?>
<?php foreach($requests as $r):
$remaining=max(0,(int)$r['refund_amount']-(int)$r['paid_total']);
$available=max(0,$remaining-(int)$r['issued_total']);
?>
<article class="card">
<div class="head">
 <div><h2>درخواست <?= $h($r['request_number']) ?> · سفارش <bdi dir="ltr"><?= $h($r['order_number']) ?></bdi></h2>
 <div class="muted">فاکتور <?= $h($r['invoice_number']) ?> · <?= $h($r['full_name']) ?> · <?= $h($r['mobile']) ?> · نوع: <?= $h($r['type']) ?></div></div>
 <span class="pill"><?= $h($r['status']) ?></span>
</div>
<div class="stats">
 <div class="stat"><small>مبلغ درخواست</small><b><?= $money($r['refund_amount']) ?></b></div>
 <div class="stat"><small>پرداخت قطعی‌شده</small><b><?= $money($r['paid_total']) ?></b></div>
 <div class="stat"><small>دستور صادرشده و باز</small><b><?= $money($r['issued_total']) ?></b></div>
 <div class="stat"><small>مانده قابل صدور دستور</small><b><?= $money($available) ?></b></div>
</div>
<div class="muted">
روش انتخابی مشتری: <b><?= $h(['sheba'=>'واریز به شبا','card_to_card'=>'کارت به کارت','cash'=>'دریافت نقدی حضوری'][$r['refund_method']??'sheba']??'نامشخص') ?></b><br>
علت درخواست: <?= $h($r['reason']) ?><br>
مقصد ثبت‌شده: <?= $h($r['bank_name']??'') ?> · <?= $h($r['account_holder']??'') ?><br>
<?php if(!empty($r['iban'])): ?>شبا: <bdi dir="ltr"><?= $h($r['iban']) ?></bdi><br><?php endif; ?>
<?php if(!empty($r['card_number'])): ?>شماره کارت: <bdi dir="ltr"><?= $h($r['card_number']) ?></bdi><br><?php endif; ?>
<?php if(!empty($r['account_number'])): ?>شماره حساب: <bdi dir="ltr"><?= $h($r['account_number']) ?></bdi><?php endif; ?>
</div>
<?php if($r['status']==='pending'):?>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="approve"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
<div><label>یادداشت بررسی مالی (اختیاری)</label><input name="note" maxlength="300" placeholder="نتیجه بررسی درخواست"></div>
<button type="submit" onclick="return confirm('درخواست از نظر مالی تأیید شود؟ هنوز پرداختی انجام نمی‌شود.')">تأیید درخواست</button></form>
<?php elseif($available>0):?>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="issue"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
<div><label>مبلغ دستور (تومان)</label><input type="number" name="amount" min="1" max="<?= $available ?>" value="<?= $available ?>" required></div>
<div><label>روش انتقال (مطابق انتخاب مشتری)</label><select name="method" required>
<?php $requestedRefundMethod=(string)($r['refund_method']??'sheba'); ?>
<option value="<?= $h($requestedRefundMethod) ?>" selected><?= $h(['sheba'=>'واریز شبا','card_to_card'=>'کارت به کارت','cash'=>'تحویل نقدی حضوری'][$requestedRefundMethod]??'روش نامشخص') ?></option>
</select></div>
<button type="submit" onclick="return confirm('دستور پرداخت صادر شود؟ این کار انتقال وجه را تأیید نمی‌کند.')">صدور دستور پرداخت</button></form>
<?php endif;?>
</article>
<?php endforeach;?>
</section>

<section class="section">
<h2>دستورهای پرداخت صادرشده و سوابق</h2>
<?php if(!$instructions):?><div class="empty">هنوز دستور پرداختی ثبت نشده است.</div><?php endif;?>
<?php foreach($instructions as $p):?>
<article class="card">
<div class="head"><div><h2><?= $h($p['instruction_number']) ?> · <?= $money($p['amount']) ?></h2><div class="muted">سفارش <?= $h($p['order_number']) ?> · درخواست <?= $h($p['request_number']) ?> · مشتری <?= $h($p['full_name']) ?></div></div><span class="pill"><?= $h($p['status']) ?></span></div>
<div class="muted">مقصد: <?= $h($p['destination_account_holder']??'') ?> ·
<?php if(!empty($p['destination_card_number'])): ?><bdi dir="ltr"><?= $h($p['destination_card_number']) ?></bdi><?php else: ?><bdi dir="ltr"><?= $h($p['destination_iban']??$p['destination_account_number']??'') ?></bdi><?php endif; ?>
· روش: <?= $h($p['method']) ?><br>سند بانکی: <?= $h($p['bank_document_no']??'—') ?> · پیگیری: <?= $h($p['bank_reference_no']??'—') ?> · تراکنش مالی: <?= $h($p['financial_transaction_id']??'—') ?></div>
<?php if($p['status']==='issued'):?>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="confirm"><input type="hidden" name="instruction_id" value="<?= (int)$p['id'] ?>">
<div><label>شماره سند بانکی</label><input name="document_no" maxlength="100" placeholder="شماره سند"></div><div><label>شناسه پیگیری بانکی</label><input name="reference_no" maxlength="100" placeholder="شماره پیگیری"></div>
<button type="submit" onclick="return confirm('<?= ($p['method']??'')==='cash' ? 'آیا وجه نقد واقعاً تحویل مشتری شده و رسید آن ثبت شده است؟' : 'آیا انتقال واقعی وجه در بانک انجام شده و قابل مشاهده است؟ فقط در صورت اطمینان تأیید کنید.' ?>')"><?= ($p['method']??'')==='cash' ? 'تأیید تحویل نقدی و ثبت سند' : 'تأیید انتقال واقعی و ثبت سند' ?></button></form>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="instruction_id" value="<?= (int)$p['id'] ?>"><div><label>دلیل لغو دستور</label><input name="reason" maxlength="500" required></div><button class="danger" type="submit" onclick="return confirm('دستور پرداخت لغو شود؟ هیچ سند عودتی ثبت نخواهد شد.')">لغو دستور</button></form>
<?php endif;?>
</article>
<?php endforeach;?>
</section>
</main>
<?php
$content=ob_get_clean();
require ROOT_PATH.'/views/layouts/admin.php';
