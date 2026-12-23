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
$adminId=(int)($_SESSION['admin_id']??0);
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$money=static fn($v)=>number_format((int)$v).' تومان';
$digits=static fn(string $v):string=>strtr(trim($v),['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8']);
$csrf=csrf_token();
$types=['sadad_debit_not_confirmed','duplicate_payment','refund_not_received','amount_mismatch','manual_payment_dispute','other'];
$statuses=['open','investigating','waiting_bank','resolved','closed'];
$typeLabels=['sadad_debit_not_confirmed'=>'کسر وجه بدون تأیید سایت','duplicate_payment'=>'پرداخت تکراری','refund_not_received'=>'عدم دریافت وجه عودتی','amount_mismatch'=>'اختلاف مبلغ','manual_payment_dispute'=>'اختلاف پرداخت دستی','other'=>'سایر'];
$statusLabels=['open'=>'باز','investigating'=>'در حال بررسی','waiting_bank'=>'در انتظار پاسخ بانک','resolved'=>'حل‌شده','closed'=>'بسته'];
$priorityLabels=['normal'=>'عادی','high'=>'بالا','urgent'=>'فوری'];
$messages=[];
$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new RuntimeException('توکن امنیتی نامعتبر است.');
  $action=(string)($_POST['action']??'');
  if($action==='create'){
   $type=(string)($_POST['incident_type']??'other');
   $priority=(string)($_POST['priority']??'normal');
   if(!in_array($type,$types,true))throw new InvalidArgumentException('نوع پرونده معتبر نیست.');
   if(!in_array($priority,['normal','high','urgent'],true))throw new InvalidArgumentException('اولویت معتبر نیست.');
   $customerId=max(0,(int)($_POST['customer_id']??0));
   $orderId=max(0,(int)($_POST['order_id']??0));
   $invoiceId=max(0,(int)($_POST['invoice_id']??0));
   $orderNumber=trim((string)($_POST['order_number']??''));
   $invoiceNumber=trim((string)($_POST['invoice_number']??''));
   if($orderId===0&&$orderNumber!==''){$s=$db->prepare("SELECT id FROM orders WHERE order_number=? LIMIT 1");$s->execute([$orderNumber]);$orderId=(int)$s->fetchColumn();if($orderId===0)throw new InvalidArgumentException('شماره سفارش پیدا نشد.');}
   if($invoiceId===0&&$invoiceNumber!==''){$s=$db->prepare("SELECT id FROM invoices WHERE invoice_number=? LIMIT 1");$s->execute([$invoiceNumber]);$invoiceId=(int)$s->fetchColumn();if($invoiceId===0)throw new InvalidArgumentException('شماره فاکتور پیدا نشد.');}
   $customerName=trim((string)($_POST['customer_name']??''));
   $phone=trim((string)($_POST['customer_phone']??''));
   $description=trim((string)($_POST['description']??''));
   if($description===''||mb_strlen($description)>5000)throw new InvalidArgumentException('شرح پرونده الزامی و حداکثر ۵۰۰۰ نویسه است.');
   if($customerId>0){
    $s=$db->prepare("SELECT full_name,mobile FROM users WHERE id=? LIMIT 1");$s->execute([$customerId]);$u=$s->fetch(PDO::FETCH_ASSOC);
    if(!$u)throw new InvalidArgumentException('مشتری انتخاب‌شده وجود ندارد.');
    if($customerName==='')$customerName=(string)$u['full_name'];
    if($phone==='')$phone=(string)$u['mobile'];
   }
   if($orderId>0){
    $s=$db->prepare("SELECT user_id FROM orders WHERE id=? LIMIT 1");$s->execute([$orderId]);$owner=(int)$s->fetchColumn();
    if(!$owner)throw new InvalidArgumentException('سفارش پیدا نشد.');
    if($customerId>0&&$owner!==$customerId)throw new InvalidArgumentException('سفارش متعلق به مشتری انتخاب‌شده نیست.');
    if($customerId===0)$customerId=$owner;
   }
   if($invoiceId>0){
    $s=$db->prepare("SELECT user_id,order_id FROM invoices WHERE id=? LIMIT 1");$s->execute([$invoiceId]);$inv=$s->fetch(PDO::FETCH_ASSOC);
    if(!$inv)throw new InvalidArgumentException('فاکتور پیدا نشد.');
    if($customerId>0&&(int)$inv['user_id']!==$customerId)throw new InvalidArgumentException('فاکتور متعلق به مشتری انتخاب‌شده نیست.');
    if($orderId>0&&(int)$inv['order_id']!==$orderId)throw new InvalidArgumentException('فاکتور و سفارش با هم مطابقت ندارند.');
    if($customerId===0)$customerId=(int)$inv['user_id'];
    if($orderId===0)$orderId=(int)$inv['order_id'];
   }
   $amountRaw=strtr((string)($_POST['claimed_amount']??''),['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٬'=>'',','=>'']);
   $amount=$amountRaw!==''?filter_var($amountRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
   if($amountRaw!==''&&$amount===false)throw new InvalidArgumentException('مبلغ ادعایی معتبر نیست.');
   $claimedAt=trim($digits((string)($_POST['claimed_at']??'')));
   if($claimedAt!==''){
    $dateTimeParts=preg_split('/\s+/', $claimedAt, 2);
    $claimDate=fin_parseDateInput((string)($dateTimeParts[0]??''));
    $claimTime=(string)($dateTimeParts[1]??'00:00:00');
    if($claimDate===''||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/',$claimTime))throw new InvalidArgumentException('تاریخ یا ساعت ادعای پرداخت معتبر نیست.');
    if(strlen($claimTime)===5)$claimTime.=':00';
    $claimedAt=$claimDate.' '.$claimTime;
   }else{$claimedAt=null;}
   $reference=trim((string)($_POST['bank_reference']??''));
   $sadadOrder=trim((string)($_POST['sadad_order_id']??''));
   $method=trim((string)($_POST['payment_method']??''));
   $number='FIN-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
   $db->beginTransaction();
   $s=$db->prepare("INSERT INTO finance_payment_incidents (incident_number,incident_type,status,priority,customer_id,order_id,invoice_id,customer_name,customer_phone,claimed_amount,claimed_at,payment_method,bank_reference,sadad_order_id,description,created_by) VALUES (?,?, 'open', ?,?,?,?,?,?,?,?,?,?,?,?,?)");
   $s->execute([$number,$type,$priority,$customerId?:null,$orderId?:null,$invoiceId?:null,$customerName?:null,$phone?:null,$amount?:null,$claimedAt,$method?:null,$reference?:null,$sadadOrder?:null,$description,$adminId]);
   $id=(int)$db->lastInsertId();
   $db->prepare("INSERT INTO finance_payment_incident_events (incident_id,event_type,new_status,note,actor_id) VALUES (?,'created','open',?,?)")->execute([$id,'ثبت اولیه پرونده '.$number,$adminId]);
   $db->prepare("INSERT INTO finance_admin_audit (actor_id,action_key,entity_type,entity_id,after_data,ip_address,user_agent) VALUES (?,?,?,?,?,?,?)")->execute([$adminId,'incident_created','payment_incident',(string)$id,json_encode(['incident_number'=>$number,'type'=>$type,'priority'=>$priority],JSON_UNESCAPED_UNICODE),substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255)]);
   $db->commit();
   header('Location:/admin/payment-incidents?created='.urlencode($number));exit;
  }
  if($action==='update'){
   $id=(int)($_POST['incident_id']??0);$newStatus=(string)($_POST['status']??'');$note=trim((string)($_POST['note']??''));
   if($id<=0||!in_array($newStatus,$statuses,true))throw new InvalidArgumentException('پرونده یا وضعیت معتبر نیست.');
   if(in_array($newStatus,['resolved','closed'],true)&&$note==='')throw new InvalidArgumentException('برای حل یا بستن پرونده، شرح نتیجه الزامی است.');
   $db->beginTransaction();
   $s=$db->prepare("SELECT status FROM finance_payment_incidents WHERE id=? FOR UPDATE");$s->execute([$id]);$old=$s->fetchColumn();
   if($old===false)throw new RuntimeException('پرونده پیدا نشد.');
   $resolved=in_array($newStatus,['resolved','closed'],true);
   $db->prepare("UPDATE finance_payment_incidents SET status=?,resolution_note=CASE WHEN ?=1 THEN ? ELSE resolution_note END,resolved_by=CASE WHEN ?=1 THEN ? ELSE resolved_by END,resolved_at=CASE WHEN ?=1 THEN CURRENT_TIMESTAMP ELSE resolved_at END,updated_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$newStatus,$resolved?1:0,$note,$resolved?1:0,$adminId,$resolved?1:0,$id]);
   $db->prepare("INSERT INTO finance_payment_incident_events (incident_id,event_type,old_status,new_status,note,actor_id) VALUES (?,'status_changed',?,?,?,?)")->execute([$id,(string)$old,$newStatus,$note?:null,$adminId]);
   $db->prepare("INSERT INTO finance_admin_audit (actor_id,action_key,entity_type,entity_id,before_data,after_data,reason,ip_address,user_agent) VALUES (?,?,?,?,?,?,?,?,?)")->execute([$adminId,'incident_status_changed','payment_incident',(string)$id,json_encode(['status'=>$old]),json_encode(['status'=>$newStatus]),$note?:null,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255)]);
   $db->commit();
   header('Location:/admin/payment-incidents?updated=1');exit;
  }
  throw new InvalidArgumentException('عملیات ناشناخته است.');
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('[finance-payment-incidents] '.$e->getMessage());$errors[]=$e->getMessage();}
}
$filter=(string)($_GET['status']??'active');
$where=$filter==='all'?'1=1':($filter==='closed'?"status IN ('resolved','closed')":"status IN ('open','investigating','waiting_bank')");
$rows=$db->query("SELECT x.*,o.order_number,i.invoice_number,u.full_name AS linked_customer FROM finance_payment_incidents x LEFT JOIN orders o ON o.id=x.order_id LEFT JOIN invoices i ON i.id=x.invoice_id LEFT JOIN users u ON u.id=x.customer_id WHERE $where ORDER BY FIELD(x.priority,'urgent','high','normal'),x.created_at DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
$events=$db->query("SELECT e.*,u.full_name,x.incident_number FROM finance_payment_incident_events e JOIN users u ON u.id=e.actor_id JOIN finance_payment_incidents x ON x.id=e.incident_id ORDER BY e.id DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
$pageTitle='مغایرت‌ها و شکایات پرداخت';$activeMenu='payment-incidents';
$pageStyles='<link rel="stylesheet" href="/assets/css/admin-finance-control-center.css?v='.(int)@filemtime(ROOT_PATH.'/public/assets/css/admin-finance-control-center.css').'">';
ob_start();
?>
<main class="finance-admin">
 <header class="finance-admin__head"><div><h1>مرکز مغایرت‌ها و شکایات پرداخت</h1><p class="finance-admin__lead">ثبت و پیگیری ادعای کسر وجه، پرداخت تکراری، عدم بازگشت وجه و اختلاف مبلغ. ثبت پرونده به‌تنهایی وضعیت بانکی یا پرداخت مشتری را تغییر نمی‌دهد.</p></div><a class="finance-admin__btn" href="/admin/financial-center">بازگشت به مرکز مالی</a></header>
 <?php if(isset($_GET['created'])):?><div class="finance-admin__notice finance-admin__notice--success">پرونده <?= $h($_GET['created']) ?> ثبت شد.</div><?php endif;?>
 <?php if(isset($_GET['updated'])):?><div class="finance-admin__notice finance-admin__notice--success">وضعیت پرونده به‌روزرسانی شد.</div><?php endif;?>
 <?php foreach($errors as $e):?><div class="finance-admin__notice finance-admin__notice--danger"><?=$h($e)?></div><?php endforeach;?>
 <section class="finance-admin__panel">
  <h2>ثبت پرونده جدید</h2>
  <form method="post" class="finance-admin__form-grid">
   <input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="create">
   <div class="finance-admin__field"><label>نوع مغایرت</label><select name="incident_type"><?php foreach($types as $t):?><option value="<?=$h($t)?>"><?=$h($typeLabels[$t])?></option><?php endforeach;?></select></div>
   <div class="finance-admin__field"><label>اولویت</label><select name="priority"><option value="normal">عادی</option><option value="high">بالا</option><option value="urgent">فوری</option></select></div>
   <div class="finance-admin__field"><label>شناسه مشتری (اختیاری)</label><input name="customer_id" inputmode="numeric"></div>
   <div class="finance-admin__field"><label>نام مشتری</label><input name="customer_name" maxlength="150"></div>
   <div class="finance-admin__field"><label>شماره تماس</label><input name="customer_phone" maxlength="30"></div>
   <div class="finance-admin__field"><label>شماره سفارش</label><input name="order_number" maxlength="20" placeholder="شماره سفارش رابطی"></div>
   <div class="finance-admin__field"><label>شماره فاکتور</label><input name="invoice_number" maxlength="30" placeholder="شماره فاکتور"></div>
   <div class="finance-admin__field"><label>مبلغ ادعایی (تومان)</label><input name="claimed_amount" inputmode="numeric"></div>
   <div class="finance-admin__field"><label>تاریخ ادعای پرداخت</label><input name="claimed_at" placeholder="1405-09-23 14:30:00"></div>
   <div class="finance-admin__field"><label>روش پرداخت</label><select name="payment_method"><option value="">انتخاب نشده</option><option value="online">سداد / آنلاین</option><option value="card_to_card">کارت‌به‌کارت</option><option value="sheba">شبا</option><option value="cash">نقدی</option></select></div>
   <div class="finance-admin__field"><label>شماره پیگیری بانکی</label><input name="bank_reference" maxlength="120"></div>
   <div class="finance-admin__field"><label>شناسه سفارش سداد</label><input name="sadad_order_id" maxlength="80"></div>
   <div class="finance-admin__field finance-admin__field--full"><label>شرح تماس، ادعا و مدارک ارائه‌شده</label><textarea name="description" required maxlength="5000"></textarea></div>
   <div class="finance-admin__field finance-admin__field--full"><button class="finance-admin__btn finance-admin__btn--primary" type="submit">ثبت پرونده و ایجاد سابقه</button></div>
  </form>
 </section>
 <section class="finance-admin__panel">
  <div class="finance-admin__head"><h2>پرونده‌های مغایرت</h2><form method="get" class="finance-admin__inline"><select name="status"><option value="active" <?=$filter==='active'?'selected':''?>>باز و در حال پیگیری</option><option value="closed" <?=$filter==='closed'?'selected':''?>>حل‌شده و بسته</option><option value="all" <?=$filter==='all'?'selected':''?>>همه</option></select><button class="finance-admin__btn" type="submit">فیلتر</button></form></div>
  <?php if(!$rows):?><div class="finance-admin__empty">پرونده‌ای برای این فیلتر وجود ندارد.</div><?php else:?>
  <div class="finance-admin__table-wrap"><table><thead><tr><th>شماره پرونده</th><th>مشتری / تماس</th><th>فاکتور / سفارش</th><th>نوع و مبلغ ادعا</th><th>وضعیت</th><th>ثبت</th><th>رسیدگی</th></tr></thead><tbody>
  <?php foreach($rows as $r):?><tr><td><bdi dir="ltr"><?=$h($r['incident_number'])?></bdi><br><span class="finance-admin__badge <?=$r['priority']==='urgent'?'finance-admin__badge--bad':($r['priority']==='high'?'finance-admin__badge--warn':'')?>"><?=$h($priorityLabels[$r['priority']]??$r['priority'])?></span></td><td><?=$h($r['customer_name']?:$r['linked_customer']?:'—')?><br><small><?=$h($r['customer_phone']?:'')?></small></td><td><?=$h($r['invoice_number']?:'—')?> / <?=$h($r['order_number']?:'—')?></td><td><?=$h($typeLabels[$r['incident_type']]??$r['incident_type'])?><br><?=$money($r['claimed_amount']??0)?></td><td><span class="finance-admin__badge"><?=$h($statusLabels[$r['status']]??$r['status'])?></span></td><td><?=$h($r['created_at'])?></td><td>
   <form method="post" class="finance-admin__stack"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="update"><input type="hidden" name="incident_id" value="<?=(int)$r['id']?>"><select name="status"><?php foreach($statuses as $s):?><option value="<?=$h($s)?>" <?=$s===$r['status']?'selected':''?>><?=$h($statusLabels[$s]??$s)?></option><?php endforeach;?></select><input name="note" maxlength="2000" placeholder="شرح اقدام / نتیجه" value=""><button class="finance-admin__btn" type="submit">ثبت تغییر</button></form>
  </td></tr><?php endforeach;?>
  </tbody></table></div><?php endif;?>
 </section>
 <section class="finance-admin__panel"><h2>آخرین اقدامات ثبت‌شده</h2><?php if(!$events):?><div class="finance-admin__empty">هنوز رویدادی ثبت نشده است.</div><?php else:?><div class="finance-admin__table-wrap"><table><thead><tr><th>پرونده</th><th>رویداد</th><th>وضعیت قبلی</th><th>وضعیت جدید</th><th>شرح</th><th>کاربر</th><th>زمان</th></tr></thead><tbody><?php foreach($events as $e):?><tr><td><bdi dir="ltr"><?=$h($e['incident_number'])?></bdi></td><td><?=$h($e['event_type'])?></td><td><?=$h($e['old_status']?:'—')?></td><td><?=$h($e['new_status']?:'—')?></td><td><?=$h($e['note']?:'—')?></td><td><?=$h($e['full_name'])?></td><td><?=$h($e['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
</main>
<?php $content=ob_get_clean();require ROOT_PATH.'/views/layouts/admin.php';
