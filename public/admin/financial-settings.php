<?php
declare(strict_types=1);
$__bp=[__DIR__.'/../../sock-b2b/config/bootstrap.php',__DIR__.'/../../config/bootstrap.php'];
foreach($__bp as $__b){if(is_file($__b)){require_once $__b;break;}}
unset($__bp,$__b);
require_once ROOT_PATH.'/config/database.php';
require_once ROOT_PATH.'/config/auth.php';
require_once ROOT_PATH.'/public/admin/financial-helpers.php';
require_admin();
$db=db();$adminId=(int)($_SESSION['admin_id']??0);
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$money=static fn($v)=>number_format((int)$v).' تومان';
$csrf=csrf_token();$errors=[];$success='';
$reauthField='<div class="finance-admin__field"><label>رمز فعلی مدیر برای تأیید عملیات</label><input type="password" name="admin_password" required autocomplete="current-password"></div>';
$piiKeyRaw=(string)(getenv('FINANCE_PII_ENCRYPTION_KEY')?:'');
$piiKey=$piiKeyRaw!==''?base64_decode($piiKeyRaw,true):false;
$encryptPii=static function(string $value)use($piiKey):string{
 if(!is_string($piiKey)||strlen($piiKey)!==32)throw new RuntimeException('برای ذخیره امن اطلاعات هویتی و بانکی، FINANCE_PII_ENCRYPTION_KEY باید کلید Base64 معادل ۳۲ بایت باشد.');
 $iv=random_bytes(12);$tag='';$encKey=hash_hmac('sha256','rabeti-finance-pii-encryption-v1',$piiKey,true);
 $cipher=openssl_encrypt($value,'aes-256-gcm',$encKey,OPENSSL_RAW_DATA,$iv,$tag,'rabeti-finance-pii-v1');
 if($cipher===false)throw new RuntimeException('رمزنگاری اطلاعات حساس ناموفق بود.');
 return "\x01".$iv.$tag.$cipher;
};
$fingerprintPii=static function(string $value)use($piiKey):string{
 if(!is_string($piiKey)||strlen($piiKey)!==32)throw new RuntimeException('کلید رمزنگاری اطلاعات مالی تنظیم نشده است.');
 $fingerprintKey=hash_hmac('sha256','rabeti-finance-pii-fingerprint-v1',$piiKey,true);
 return hash_hmac('sha256',$value,$fingerprintKey);
};
$digits=static fn(string $v):string=>strtr(trim($v),['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
$validNationalId=static function(string $v):bool{
 if(!preg_match('/^\d{10}$/',$v)||preg_match('/^(\d)\1{9}$/',$v))return false;
 $sum=0;for($i=0;$i<9;$i++)$sum+=(int)$v[$i]*(10-$i);
 $r=$sum%11;$check=$r<2?$r:11-$r;return $check===(int)$v[9];
};
$audit=static function(string $action,string $entity,string $id,array $after,?array $before=null,?string $reason=null)use($db,$adminId):void{
 $s=$db->prepare("INSERT INTO finance_admin_audit (actor_id,action_key,entity_type,entity_id,before_data,after_data,reason,ip_address,user_agent) VALUES (?,?,?,?,?,?,?,?,?)");
 $s->execute([$adminId,$action,$entity,$id,$before?json_encode($before,JSON_UNESCAPED_UNICODE):null,json_encode($after,JSON_UNESCAPED_UNICODE),$reason,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255)]);
};
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new RuntimeException('توکن امنیتی نامعتبر است.');
  $action=(string)($_POST['action']??'');
   if(in_array($action,['save_profile','add_bank','bank_status','bank_default','add_tax_rule','create_period','close_period','reopen_period'],true))require_admin_reauthentication($db,$adminId,(string)($_POST['admin_password']??''),'finance_settings_'.$action);
  if($action==='save_profile'){
   $old=$db->query("SELECT * FROM finance_tax_profile WHERE id=1")->fetch(PDO::FETCH_ASSOC)?:[];
   $full=trim((string)($_POST['full_name']??''));$trade=trim((string)($_POST['trade_name']??''));
   $nid=$digits((string)($_POST['national_id']??''));
   if($full===''||mb_strlen($full)>150)throw new InvalidArgumentException('نام و نام خانوادگی مؤدی الزامی است.');
   if($nid!==''&&!$validNationalId($nid))throw new InvalidArgumentException('کد ملی واردشده معتبر نیست.');
   $nidCipher=$nid!==''?$encryptPii($nid):null;$nidLast4=$nid!==''?substr($nid,-4):null;
   $postal=$digits((string)($_POST['postal_code']??''));if($postal!==''&&!preg_match('/^\d{10}$/',$postal))throw new InvalidArgumentException('کد پستی باید ۱۰ رقم باشد.');
   $data=[$full,$trade?:null,$nidCipher,$nidLast4,$digits((string)($_POST['economic_number']??''))?:null,trim((string)($_POST['tax_memory_id']??''))?:null,$postal?:null,trim((string)($_POST['province']??''))?:null,trim((string)($_POST['city']??''))?:null,trim((string)($_POST['address']??''))?:null,trim((string)($_POST['phone']??''))?:null,trim((string)($_POST['email']??''))?:null,$adminId];
   $db->prepare("UPDATE finance_tax_profile SET full_name=?,trade_name=?,national_id_ciphertext=COALESCE(?,national_id_ciphertext),national_id_last4=COALESCE(?,national_id_last4),economic_number=?,tax_memory_id=?,postal_code=?,province=?,city=?,address=?,phone=?,email=?,verification_status='pending_review',updated_by=? WHERE id=1")->execute($data);
   $audit('tax_profile_updated','tax_profile','1',['full_name'=>$full,'trade_name'=>$trade,'national_id_last4'=>$nidLast4??($old['national_id_last4']??null),'verification_status'=>'pending_review'],['verification_status'=>$old['verification_status']??'incomplete']);
   $success='اطلاعات پرونده مؤدی ذخیره شد و وضعیت آن «نیازمند بررسی» است.';
  }elseif($action==='add_bank'){
   $bank=trim((string)($_POST['bank_name']??''));$title=trim((string)($_POST['account_title']??''));$iban=strtoupper(str_replace(' ','',$digits((string)($_POST['iban']??''))));
   $accountNo=$digits((string)($_POST['account_number']??''));$card=$digits((string)($_POST['card_last4']??''));$gl=(int)($_POST['accounting_account_id']??0);$isDefault=isset($_POST['is_default'])?1:0;
   if($bank===''||$title==='')throw new InvalidArgumentException('نام بانک و صاحب حساب الزامی است.');
   if($iban!==''&&!preg_match('/^IR\d{24}$/',$iban))throw new InvalidArgumentException('شماره شبا باید با IR و ۲۴ رقم وارد شود.');
   if($card!==''&&!preg_match('/^\d{4}$/',$card))throw new InvalidArgumentException('چهار رقم آخر کارت معتبر نیست.');
   if($iban===''&&$accountNo==='')throw new InvalidArgumentException('حداقل شماره شبا یا شماره حساب باید ثبت شود.');
   $ibanCipher=$iban!==''?$encryptPii($iban):null;$ibanHash=$iban!==''?$fingerprintPii($iban):null;
   $accountCipher=$accountNo!==''?$encryptPii($accountNo):null;
   $s=$db->prepare("SELECT id FROM accounting_accounts WHERE id=? AND is_active=1 AND account_type='asset' LIMIT 1");$s->execute([$gl]);if(!$s->fetchColumn())throw new InvalidArgumentException('سرفصل حسابداری فعال از گروه دارایی انتخاب کنید.');
   $db->beginTransaction();
   if($isDefault)$db->exec("UPDATE finance_bank_accounts SET is_default=0 WHERE status='active'");
   $s=$db->prepare("INSERT INTO finance_bank_accounts (bank_name,account_title,iban_ciphertext,iban_fingerprint,iban_last4,account_number_ciphertext,account_number_last4,card_last4,accounting_account_id,status,is_default,created_by) VALUES (?,?,?,?,?,?,?,?,?,'active',?,?)");
   $s->execute([$bank,$title,$ibanCipher,$ibanHash,$iban!==''?substr($iban,-4):null,$accountCipher,$accountNo!==''?substr($accountNo,-4):null,$card?:null,$gl,$isDefault,$adminId]);$id=(int)$db->lastInsertId();
   $audit('bank_account_created','bank_account',(string)$id,['bank_name'=>$bank,'account_title'=>$title,'iban_last4'=>$iban!==''?substr($iban,-4):null,'accounting_account_id'=>$gl,'is_default'=>$isDefault]);
   $db->commit();$success='حساب بانکی ثبت شد.';
  }elseif($action==='bank_status'){
   $id=(int)($_POST['bank_id']??0);$status=(string)($_POST['status']??'');
   if($id<=0||!in_array($status,['active','inactive'],true))throw new InvalidArgumentException('شناسه یا وضعیت حساب بانکی معتبر نیست.');
   $db->beginTransaction();$s=$db->prepare("SELECT id,status,is_default FROM finance_bank_accounts WHERE id=? FOR UPDATE");$s->execute([$id]);$old=$s->fetch(PDO::FETCH_ASSOC);if(!$old)throw new RuntimeException('حساب بانکی پیدا نشد.');
   $db->prepare("UPDATE finance_bank_accounts SET status=?,is_default=IF(?='inactive',0,is_default),updated_by=? WHERE id=?")->execute([$status,$status,$adminId,$id]);
   $audit('bank_account_status_changed','bank_account',(string)$id,['status'=>$status],$old);
   $db->commit();$success='وضعیت حساب بانکی تغییر کرد.';
  }elseif($action==='bank_default'){
   $id=(int)($_POST['bank_id']??0);$db->beginTransaction();
   $s=$db->prepare("SELECT id FROM finance_bank_accounts WHERE id=? AND status='active' FOR UPDATE");$s->execute([$id]);if(!$s->fetchColumn())throw new RuntimeException('فقط حساب فعال می‌تواند پیش‌فرض شود.');
   $db->exec("UPDATE finance_bank_accounts SET is_default=0 WHERE status='active'");
   $db->prepare("UPDATE finance_bank_accounts SET is_default=1,updated_by=? WHERE id=?")->execute([$adminId,$id]);
   $audit('bank_account_default_changed','bank_account',(string)$id,['is_default'=>1]);$db->commit();$success='حساب پیش‌فرض تغییر کرد.';
  }elseif($action==='add_tax_rule'){
   $code=strtoupper(trim((string)($_POST['rule_code']??'')));$title=trim((string)($_POST['rule_title']??''));$rate=str_replace(',','', $digits((string)($_POST['tax_rate']??'')));
   $from=fin_parseDateInput((string)($_POST['valid_from']??''));$toRaw=trim((string)($_POST['valid_to']??''));$to=$toRaw!==''?fin_parseDateInput($toRaw):null;
   $exempt=isset($_POST['is_exempt'])?1:0;$legal=trim((string)($_POST['legal_reference']??''));
   if(!preg_match('/^[A-Z0-9_-]{2,40}$/',$code)||$title==='')throw new InvalidArgumentException('کد و عنوان قاعده مالیاتی معتبر نیست.');
   if($rate===''||!is_numeric($rate)||(float)$rate<0||(float)$rate>100)throw new InvalidArgumentException('نرخ مالیات باید صریحاً بین صفر تا صد وارد شود.');
   if($exempt===1&&(float)$rate!==0.0)throw new InvalidArgumentException('برای قاعده معافیت، نرخ باید صفر باشد.');
   if($from===''||($to!==null&&($to===''||$to<$from)))throw new InvalidArgumentException('بازه اعتبار قاعده مالیاتی معتبر نیست.');
   $overlap=$db->prepare("SELECT COUNT(*) FROM finance_tax_rules WHERE rule_code=? AND (valid_to IS NULL OR valid_to>=?) AND (? IS NULL OR valid_from<=?)");$overlap->execute([$code,$from,$to,$to]);if((int)$overlap->fetchColumn()>0)throw new RuntimeException('بازه این قاعده با یک بازه ثبت‌شده هم‌پوشانی دارد.');
   $s=$db->prepare("INSERT INTO finance_tax_rules (rule_code,rule_title,tax_rate,is_exempt,valid_from,valid_to,legal_reference,status,created_by) VALUES (?,?,?,?,?,?,?,'draft',?)");
   $s->execute([$code,$title,(float)$rate,$exempt,$from,$to?:null,$legal?:null,$adminId]);$id=(int)$db->lastInsertId();
   $audit('tax_rule_created','tax_rule',(string)$id,['code'=>$code,'rate'=>(float)$rate,'status'=>'draft']);
   $success='قاعده مالیاتی به‌صورت پیش‌نویس ثبت شد؛ تا زمان بررسی و اتصال به محاسبه فاکتور، در فروش اعمال نمی‌شود.';
  }elseif($action==='create_period'){
   $code=trim((string)($_POST['period_code']??''));$name=trim((string)($_POST['period_name']??''));$from=fin_parseDateInput((string)($_POST['period_start']??''));$to=fin_parseDateInput((string)($_POST['period_end']??''));
   if(!preg_match('/^[A-Za-z0-9_-]{2,24}$/',$code)||$name===''||$from===''||$to===''||$to<$from)throw new InvalidArgumentException('اطلاعات دوره مالی معتبر نیست.');
   $s=$db->prepare("SELECT COUNT(*) FROM accounting_periods WHERE NOT(period_end<? OR period_start>?)");$s->execute([$from,$to]);if((int)$s->fetchColumn()>0)throw new RuntimeException('بازه دوره با یک دوره موجود هم‌پوشانی دارد.');
   $db->prepare("INSERT INTO accounting_periods (period_code,period_name,period_start,period_end,status,created_by) VALUES (?,?,?,?,'open',?)")->execute([$code,$name,$from,$to,$adminId]);
   $audit('accounting_period_created','accounting_period',$code,['start'=>$from,'end'=>$to,'status'=>'open']);$success='دوره مالی ایجاد شد.';
  }elseif($action==='close_period'){
   $id=(int)($_POST['period_id']??0);$db->beginTransaction();
   $s=$db->prepare("SELECT * FROM accounting_periods WHERE id=? FOR UPDATE");$s->execute([$id]);$period=$s->fetch(PDO::FETCH_ASSOC);if(!$period||$period['status']!=='open')throw new RuntimeException('دوره باز برای بستن پیدا نشد.');
   $s=$db->prepare("SELECT COUNT(*) FROM accounting_journals WHERE journal_date BETWEEN ? AND ? AND status='draft'");$s->execute([$period['period_start'],$period['period_end']]);if((int)$s->fetchColumn()>0)throw new RuntimeException('تا تعیین تکلیف اسناد پیش‌نویس، دوره بسته نمی‌شود.');

   $pendingSql="SELECT
      (SELECT COUNT(*) FROM invoices i LEFT JOIN accounting_journals j ON j.source_type='invoice_issue' AND j.source_id=CAST(i.id AS CHAR) WHERE i.status<>'void' AND DATE(i.issued_at) BETWEEN ? AND ? AND j.id IS NULL) +
      (SELECT COUNT(*) FROM payment_verifications v JOIN payment_submissions ps ON ps.id=v.payment_submission_id LEFT JOIN accounting_journals j ON j.source_type='payment_verification' AND j.source_id=CAST(v.id AS CHAR) WHERE v.status IN ('verified','adjusted') AND ps.status='verified' AND ps.method<>'online' AND DATE(v.verified_at) BETWEEN ? AND ? AND j.id IS NULL) +
      (SELECT COUNT(*) FROM sadad_gateway_transactions g JOIN payment_submissions ps ON ps.id=g.payment_submission_id LEFT JOIN accounting_journals j ON j.source_type='sadad_gateway_payment' AND j.source_id=CAST(g.id AS CHAR) WHERE g.status='verified' AND ps.status='verified' AND DATE(g.verified_at) BETWEEN ? AND ? AND j.id IS NULL) +
      (SELECT COUNT(*) FROM financial_transactions ft LEFT JOIN accounting_journals j ON j.source_type='refund_payable' AND j.source_id=CAST(ft.id AS CHAR) WHERE ft.type='refund_payable' AND ft.status='pending' AND DATE(ft.created_at) BETWEEN ? AND ? AND j.id IS NULL) +
      (SELECT COUNT(*) FROM financial_transactions ft LEFT JOIN accounting_journals j ON j.source_type='refund_payment' AND j.source_id=CONCAT('refund:',ft.id) WHERE ft.type='refund' AND ft.status='completed' AND DATE(ft.completed_at) BETWEEN ? AND ? AND j.id IS NULL)";
   $s=$db->prepare($pendingSql);$s->execute([$period['period_start'],$period['period_end'],$period['period_start'],$period['period_end'],$period['period_start'],$period['period_end'],$period['period_start'],$period['period_end'],$period['period_start'],$period['period_end']]);
   if((int)$s->fetchColumn()>0)throw new RuntimeException('دوره دارای رویدادهای مالی بدون سند است؛ ابتدا صف سندگذاری را کامل و تطبیق کنید.');
   $db->prepare("UPDATE accounting_periods SET status='closed',closed_at=CURRENT_TIMESTAMP,closed_by=? WHERE id=?")->execute([$adminId,$id]);
   $audit('accounting_period_closed','accounting_period',(string)$id,['status'=>'closed'],['status'=>'open']);$db->commit();$success='دوره مالی بسته شد.';
  }elseif($action==='reopen_period'){
   $id=(int)($_POST['period_id']??0);$reason=trim((string)($_POST['reason']??''));if(mb_strlen($reason)<10)throw new InvalidArgumentException('برای بازگشایی دوره، دلیل حداقل ۱۰ نویسه‌ای الزامی است.');
   $db->beginTransaction();$s=$db->prepare("SELECT * FROM accounting_periods WHERE id=? FOR UPDATE");$s->execute([$id]);$period=$s->fetch(PDO::FETCH_ASSOC);if(!$period||$period['status']!=='closed')throw new RuntimeException('دوره بسته‌شده پیدا نشد.');
   $db->prepare("UPDATE accounting_periods SET status='open',reopened_at=CURRENT_TIMESTAMP,reopened_by=?,reopen_reason=? WHERE id=?")->execute([$adminId,$reason,$id]);
   $audit('accounting_period_reopened','accounting_period',(string)$id,['status'=>'open'],['status'=>'closed'],$reason);$db->commit();$success='دوره مالی با ثبت دلیل بازگشایی شد.';
  }else throw new InvalidArgumentException('عملیات ناشناخته است.');
  if($db->inTransaction())$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('[finance-settings] '.$e->getMessage());$errors[]=$e->getMessage();}
}
$profile=$db->query("SELECT * FROM finance_tax_profile WHERE id=1")->fetch(PDO::FETCH_ASSOC)?:[];
$banks=$db->query("SELECT b.*,a.account_code,a.account_name FROM finance_bank_accounts b JOIN accounting_accounts a ON a.id=b.accounting_account_id ORDER BY b.status='active' DESC,b.is_default DESC,b.id DESC")->fetchAll(PDO::FETCH_ASSOC);
$accounts=$db->query("SELECT id,account_code,account_name FROM accounting_accounts WHERE is_active=1 AND account_type='asset' ORDER BY account_code")->fetchAll(PDO::FETCH_ASSOC);
$rules=$db->query("SELECT * FROM finance_tax_rules ORDER BY valid_from DESC,id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$periods=$db->query("SELECT * FROM accounting_periods ORDER BY period_start DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
$pageTitle='تنظیمات مالی و مالیاتی';$activeMenu='financial-settings';
$pageStyles='<link rel="stylesheet" href="/assets/css/admin-finance-control-center.css?v='.(int)@filemtime(ROOT_PATH.'/public/assets/css/admin-finance-control-center.css').'">';
ob_start();
?>
<main class="finance-admin">
 <header class="finance-admin__head"><div><h1>تنظیمات مالی و مالیاتی</h1><p class="finance-admin__lead">پرونده مؤدی حقیقی، حساب‌های بانکی، قواعد مالیاتی تاریخ‌دار و دوره‌های حسابداری.</p></div><a class="finance-admin__btn" href="/admin/financial-center">مرکز مدیریت مالی</a></header>
 <?php foreach($errors as $e):?><div class="finance-admin__notice finance-admin__notice--danger"><?=$h($e)?></div><?php endforeach;?>
 <?php if($success!==''):?><div class="finance-admin__notice finance-admin__notice--success"><?=$h($success)?></div><?php endif;?>
 <div class="finance-admin__notice finance-admin__notice--warning">نوع مؤدی در این صفحه «شخص حقیقی» است. اطلاعات هویتی و بانکی محرمانه‌اند. وضعیت «نیازمند بررسی» به معنی تأیید رسمی پرونده نیست. قواعد مالیاتی جدید ابتدا پیش‌نویس می‌شوند و تا اتصال و تأیید جداگانه، روی فاکتورهای فروش اثر نمی‌گذارند.</div>
 <section class="finance-admin__panel"><h2>پرونده مالیاتی فروشنده حقیقی</h2>
  <form method="post" class="finance-admin__form-grid"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="save_profile">
   <div class="finance-admin__field"><label>نام و نام خانوادگی قانونی</label><input name="full_name" required maxlength="150" value="<?=$h($profile['full_name']??'')?>"></div>
   <div class="finance-admin__field"><label>نام تجاری</label><input name="trade_name" maxlength="150" value="<?=$h($profile['trade_name']??'جوراب رابطی')?>"></div>
   <div class="finance-admin__field"><label>کد ملی (۱۰ رقم)</label><input name="national_id" inputmode="numeric" maxlength="10" placeholder="<?=!empty($profile['national_id_last4'])?'ثبت شده؛ چهار رقم آخر: '.$h($profile['national_id_last4']).' — برای حفظ محرمانگی خالی بگذارید':'کد ملی مؤدی'?>"></div>
   <div class="finance-admin__field"><label>شماره اقتصادی (در صورت تخصیص)</label><input name="economic_number" maxlength="30" value="<?=$h($profile['economic_number']??'')?>"></div>
   <div class="finance-admin__field"><label>شناسه یکتای حافظه مالیاتی (در صورت تخصیص)</label><input name="tax_memory_id" maxlength="100" value="<?=$h($profile['tax_memory_id']??'')?>"></div>
   <div class="finance-admin__field"><label>کد پستی</label><input name="postal_code" inputmode="numeric" maxlength="10" value="<?=$h($profile['postal_code']??'')?>"></div>
   <div class="finance-admin__field"><label>استان</label><input name="province" maxlength="80" value="<?=$h($profile['province']??'')?>"></div>
   <div class="finance-admin__field"><label>شهر</label><input name="city" maxlength="80" value="<?=$h($profile['city']??'')?>"></div>
   <div class="finance-admin__field"><label>تلفن</label><input name="phone" maxlength="30" value="<?=$h($profile['phone']??'')?>"></div>
   <div class="finance-admin__field"><label>ایمیل</label><input name="email" type="email" maxlength="190" value="<?=$h($profile['email']??'')?>"></div>
   <div class="finance-admin__field finance-admin__field--full"><label>نشانی قانونی</label><textarea name="address" maxlength="500"><?=$h($profile['address']??'')?></textarea></div>
   <?=$reauthField?>
   <div class="finance-admin__field finance-admin__field--full"><span class="finance-admin__badge"><?=$h($profile['verification_status']??'incomplete')?></span><button class="finance-admin__btn finance-admin__btn--primary" type="submit">ذخیره پرونده مؤدی</button></div>
  </form>
 </section>
 <section class="finance-admin__panel"><h2>حساب‌های بانکی فروشگاه</h2>
  <form method="post" class="finance-admin__form-grid"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="add_bank">
   <div class="finance-admin__field"><label>نام بانک</label><input name="bank_name" required maxlength="80"></div><div class="finance-admin__field"><label>نام صاحب حساب</label><input name="account_title" required maxlength="150"></div>
   <div class="finance-admin__field"><label>شماره شبا</label><input name="iban" dir="ltr" maxlength="26" placeholder="IR000000000000000000000000"></div><div class="finance-admin__field"><label>شماره حساب</label><input name="account_number" dir="ltr" maxlength="40"></div>
   <div class="finance-admin__field"><label>چهار رقم آخر کارت (اختیاری)</label><input name="card_last4" inputmode="numeric" maxlength="4"></div>
   <div class="finance-admin__field"><label>سرفصل حسابداری</label><select name="accounting_account_id" required><?php foreach($accounts as $a):?><option value="<?=(int)$a['id']?>"><?=$h($a['account_code'].' — '.$a['account_name'])?></option><?php endforeach;?></select></div>
   <?=$reauthField?>
   <div class="finance-admin__field finance-admin__field--full"><label><input type="checkbox" name="is_default" value="1"> حساب پیش‌فرض دریافت وجه باشد</label><button class="finance-admin__btn finance-admin__btn--primary" type="submit">افزودن حساب بانکی</button></div>
  </form>
  <div class="finance-admin__table-wrap"><table><thead><tr><th>بانک / صاحب حساب</th><th>شبا</th><th>شماره حساب</th><th>سرفصل</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
  <?php foreach($banks as $b):?><tr><td><?=$h($b['bank_name'])?><br><?=$h($b['account_title'])?></td><td><bdi dir="ltr"><?=$h($b['iban_last4']?'IR••••••••••••••••••••'.$b['iban_last4']:'—')?></bdi></td><td><bdi dir="ltr"><?=$h($b['account_number_last4']?'••••'.$b['account_number_last4']:'—')?></bdi></td><td><?=$h($b['account_code'].' '.$b['account_name'])?></td><td><span class="finance-admin__badge <?=$b['status']==='active'?'finance-admin__badge--ok':'finance-admin__badge--warn'?>"><?=$h($b['status'])?></span> <?=$b['is_default']?'<span class="finance-admin__badge finance-admin__badge--ok">پیش‌فرض</span>':''?></td><td><div class="finance-admin__inline"><?php if($b['status']==='active'&&!$b['is_default']):?><form method="post"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="bank_default"><input type="password" name="admin_password" required autocomplete="current-password" placeholder="رمز مدیر"><input type="hidden" name="bank_id" value="<?=(int)$b['id']?>"><button class="finance-admin__btn" type="submit">پیش‌فرض</button></form><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="bank_status"><input type="password" name="admin_password" required autocomplete="current-password" placeholder="رمز مدیر"><input type="hidden" name="bank_id" value="<?=(int)$b['id']?>"><input type="hidden" name="status" value="<?=$b['status']==='active'?'inactive':'active'?>"><button class="finance-admin__btn <?=$b['status']==='active'?'finance-admin__btn--danger':''?>" type="submit"><?=$b['status']==='active'?'غیرفعال‌سازی':'فعال‌سازی'?></button></form></div></td></tr><?php endforeach;?>
  <?php if(!$banks):?><tr><td colspan="6" class="finance-admin__empty">هنوز حساب بانکی ثبت نشده است.</td></tr><?php endif;?>
  </tbody></table></div>
 </section>
 <section class="finance-admin__panel"><h2>قواعد مالیاتی تاریخ‌دار</h2><p class="finance-admin__muted">هر قاعده جدید ابتدا پیش‌نویس است. تأیید نرخ و اتصال آن به فاکتور باید پس از بررسی مستند قانونی و الزامات مؤدی انجام شود.</p>
  <form method="post" class="finance-admin__form-grid"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="add_tax_rule">
   <div class="finance-admin__field"><label>کد قاعده</label><input name="rule_code" required maxlength="40" placeholder="VAT-GOODS-1405"></div><div class="finance-admin__field"><label>عنوان</label><input name="rule_title" required maxlength="150"></div>
   <div class="finance-admin__field"><label>نرخ درصدی</label><input name="tax_rate" inputmode="decimal" placeholder="نرخ مصوب؛ مثال ۱۰" required></div><div class="finance-admin__field"><label>از تاریخ (شمسی یا میلادی)</label><input name="valid_from" required placeholder="1405/01/01"></div>
   <div class="finance-admin__field"><label>تا تاریخ (اختیاری)</label><input name="valid_to" placeholder="خالی = بدون تاریخ پایان"></div><div class="finance-admin__field"><label><input type="checkbox" name="is_exempt" value="1"> قاعده معافیت است</label></div>
   <?=$reauthField?>
   <div class="finance-admin__field finance-admin__field--full"><label>مستند قانونی / توضیح</label><textarea name="legal_reference" maxlength="500"></textarea><button class="finance-admin__btn finance-admin__btn--primary" type="submit">ثبت پیش‌نویس قاعده</button></div>
  </form>
  <div class="finance-admin__table-wrap"><table><thead><tr><th>کد</th><th>عنوان</th><th>نرخ</th><th>اعتبار</th><th>وضعیت</th><th>مستند</th></tr></thead><tbody><?php foreach($rules as $r):?><tr><td><bdi dir="ltr"><?=$h($r['rule_code'])?></bdi></td><td><?=$h($r['rule_title'])?></td><td><?=$h($r['tax_rate'])?>٪ <?=$r['is_exempt']?'(معاف)':''?></td><td><?=$h(fin_jalali($r['valid_from']))?> تا <?=$h($r['valid_to']?fin_jalali($r['valid_to']):'بدون پایان')?></td><td><span class="finance-admin__badge"><?=$h($r['status'])?></span></td><td><?=$h($r['legal_reference']?:'—')?></td></tr><?php endforeach;?><?php if(!$rules):?><tr><td colspan="6" class="finance-admin__empty">قاعده‌ای ثبت نشده است.</td></tr><?php endif;?></tbody></table></div>
 </section>
 <section class="finance-admin__panel"><h2>دوره‌های مالی</h2>
  <form method="post" class="finance-admin__form-grid"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="create_period">
   <div class="finance-admin__field"><label>کد دوره</label><input name="period_code" required maxlength="24" placeholder="1405"></div><div class="finance-admin__field"><label>نام دوره</label><input name="period_name" required maxlength="100" placeholder="سال مالی ۱۴۰۵"></div>
   <div class="finance-admin__field"><label>شروع دوره</label><input name="period_start" required placeholder="1405/01/01"></div><div class="finance-admin__field"><label>پایان دوره</label><input name="period_end" required placeholder="1405/12/29"></div>
   <?=$reauthField?>
   <div class="finance-admin__field finance-admin__field--full"><button class="finance-admin__btn finance-admin__btn--primary" type="submit">ایجاد دوره باز</button></div>
  </form>
  <div class="finance-admin__table-wrap"><table><thead><tr><th>کد / نام</th><th>بازه</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody><?php foreach($periods as $p):?><tr><td><?=$h($p['period_code'])?><br><?=$h($p['period_name'])?></td><td><?=$h(fin_jalali($p['period_start']))?> تا <?=$h(fin_jalali($p['period_end']))?></td><td><span class="finance-admin__badge"><?=$h($p['status'])?></span></td><td><?php if($p['status']==='open'):?><form method="post"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="close_period"><input type="password" name="admin_password" required autocomplete="current-password" placeholder="رمز مدیر"><input type="hidden" name="period_id" value="<?=(int)$p['id']?>"><button class="finance-admin__btn" type="submit" onclick="return confirm('پس از بستن، ثبت سند در این بازه مسدود می‌شود. ادامه؟')">بستن دوره</button></form><?php else:?><form method="post" class="finance-admin__inline"><input type="hidden" name="csrf" value="<?=$h($csrf)?>"><input type="hidden" name="action" value="reopen_period"><input type="password" name="admin_password" required autocomplete="current-password" placeholder="رمز مدیر"><input type="hidden" name="period_id" value="<?=(int)$p['id']?>"><input name="reason" required minlength="10" placeholder="دلیل بازگشایی (حداقل ۱۰ حرف)"><button class="finance-admin__btn" type="submit">بازگشایی با دلیل</button></form><?php endif;?></td></tr><?php endforeach;?><?php if(!$periods):?><tr><td colspan="4" class="finance-admin__empty">هنوز دوره‌ای تعریف نشده است.</td></tr><?php endif;?></tbody></table></div>
 </section>
</main>
<?php $content=ob_get_clean();require ROOT_PATH.'/views/layouts/admin.php';
