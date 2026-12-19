<?php

declare(strict_types=1);
$__bp = [__DIR__ . '/../../sock-b2b/config/bootstrap.php', __DIR__ . '/../../config/bootstrap.php'];
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_admin();
$db = db();
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$money = static fn($v) => number_format((int)$v) . ' تومان';
$fromInput = trim((string)($_GET['from'] ?? ''));
$toInput = trim((string)($_GET['to'] ?? ''));
$from = $fromInput !== '' ? jalali_input_to_gregorian($fromInput) : null;
$to = $toInput !== '' ? jalali_input_to_gregorian($toInput) : null;
if (!$from) $from = date('Y-m-01');
if (!$to) $to = date('Y-m-d');
$toEnd = $to . ' 23:59:59';
$journalTotals = $db->prepare("SELECT COALESCE(SUM(total_debit),0) debit,COALESCE(SUM(total_credit),0) credit,COUNT(*) journals
 FROM accounting_journals WHERE status='posted' AND journal_date BETWEEN ? AND ?");
$journalTotals->execute([$from, $to]);
$jt = $journalTotals->fetch(PDO::FETCH_ASSOC) ?: [];
$trial = $db->query("SELECT a.id,a.account_code,a.account_name,a.account_type,a.normal_balance,
 COALESCE(SUM(CASE WHEN j.status='posted' THEN l.debit ELSE 0 END),0) debit,
 COALESCE(SUM(CASE WHEN j.status='posted' THEN l.credit ELSE 0 END),0) credit
 FROM accounting_accounts a LEFT JOIN accounting_journal_lines l ON l.account_id=a.id
 LEFT JOIN accounting_journals j ON j.id=l.journal_id
 GROUP BY a.id ORDER BY a.account_code")->fetchAll(PDO::FETCH_ASSOC);
$revenue = $db->prepare("SELECT COALESCE(SUM(l.credit-l.debit),0) amount FROM accounting_journal_lines l
 JOIN accounting_journals j ON j.id=l.journal_id JOIN accounting_accounts a ON a.id=l.account_id
 WHERE j.status='posted' AND j.journal_date BETWEEN ? AND ? AND a.account_type='revenue'");
$revenue->execute([$from, $to]);
$rev = (int)$revenue->fetchColumn();
$expense = $db->prepare("SELECT COALESCE(SUM(l.debit-l.credit),0) amount FROM accounting_journal_lines l
 JOIN accounting_journals j ON j.id=l.journal_id JOIN accounting_accounts a ON a.id=l.account_id
 WHERE j.status='posted' AND j.journal_date BETWEEN ? AND ? AND a.account_type='expense'");
$expense->execute([$from, $to]);
$exp = (int)$expense->fetchColumn();
$tax = $db->prepare("SELECT COUNT(*) count_rows,COALESCE(SUM(total),0) total,COALESCE(SUM(vat_amount),0) vat
 FROM invoices WHERE issued_at BETWEEN ? AND ?");
$tax->execute([$from . ' 00:00:00', $toEnd]);
$taxSummary = $tax->fetch(PDO::FETCH_ASSOC) ?: [];
$taxMissing = $db->prepare("SELECT i.id,i.invoice_number,i.total,i.vat_amount,i.status,i.issued_at,o.order_number
 FROM invoices i JOIN orders o ON o.id=i.order_id WHERE i.issued_at BETWEEN ? AND ?
 AND (i.tax_system_tracking_id IS NULL OR i.tax_system_tracking_id='')
 ORDER BY i.issued_at DESC LIMIT 100");
$taxMissing->execute([$from . ' 00:00:00', $toEnd]);
$missing = $taxMissing->fetchAll(PDO::FETCH_ASSOC);
$creditMissing = $db->query("SELECT i.id,i.invoice_number,i.total,i.vat_amount,i.credit_note_number,i.voided_at,o.order_number
 FROM invoices i JOIN orders o ON o.id=i.order_id WHERE (i.status='void' OR o.status IN ('cancelled','expired'))
 AND (i.credit_note_number IS NULL OR i.credit_note_number='') ORDER BY i.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$refundNoEvidence = $db->query("SELECT ft.id,ft.invoice_id,ft.amount,ft.method,ft.completed_at,ft.document_no,ft.reference_no,i.invoice_number
 FROM financial_transactions ft JOIN invoices i ON i.id=ft.invoice_id
 WHERE ft.type='refund' AND ft.status='completed'
 AND (COALESCE(ft.document_no,'')='' AND COALESCE(ft.reference_no,'')='')
 ORDER BY ft.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$unposted = $db->query("SELECT 'invoice' source_type,CAST(i.id AS CHAR) source_id,i.invoice_number label,i.issued_at event_at
 FROM invoices i LEFT JOIN accounting_journals j
   ON j.source_type COLLATE utf8mb4_unicode_ci = 'invoice_issue' COLLATE utf8mb4_unicode_ci
  AND j.source_id COLLATE utf8mb4_unicode_ci = CAST(i.id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci
 WHERE i.status<>'void' AND j.id IS NULL
 UNION ALL
 SELECT 'payment_verification',CAST(v.id AS CHAR),i.invoice_number,v.verified_at
 FROM payment_verifications v JOIN invoices i ON i.id=v.invoice_id
 LEFT JOIN accounting_journals j
   ON j.source_type COLLATE utf8mb4_unicode_ci = 'payment_verification' COLLATE utf8mb4_unicode_ci
  AND j.source_id COLLATE utf8mb4_unicode_ci = CAST(v.id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci
 WHERE v.status IN ('verified','adjusted') AND j.id IS NULL
 ORDER BY event_at DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'گزارش‌های مالی و مالیاتی';
$activeMenu = '';
$pageStyles = <<<'CSS'
<style>
.r680{max-width:1250px;margin:auto;color:#182230}.r680 *{box-sizing:border-box}.r680 h1{font-size:1.4rem;margin:0 0 8px}.r680 h2{font-size:1.05rem;margin:22px 0 10px}.r680 .muted{color:#667085;font-size:.82rem;line-height:1.8}.r680 .note{padding:13px;border:1px solid #b2ddff;background:#eff8ff;border-radius:12px;line-height:1.9;margin:14px 0}.r680 .warn{padding:11px;border-radius:10px;background:#fffaeb;color:#93370d;margin:8px 0}.r680 .filters,.r680 .cards{display:flex;gap:9px;flex-wrap:wrap;margin:15px 0}.r680 label{display:block;font-size:.8rem;margin-bottom:4px}.r680 input{padding:8px;border:1px solid #d0d5dd;border-radius:8px;min-height:38px}.r680 button{padding:9px 14px;border:0;border-radius:8px;background:#175cd3;color:white;font-weight:700}.r680 .metric{border:1px solid #e4e7ec;border-radius:12px;padding:13px;min-width:170px;background:#fff}.r680 .metric small{display:block;color:#667085}.r680 .metric b{display:block;margin-top:7px}.r680 .wrap{overflow:auto;border:1px solid #eaecf0;border-radius:12px;background:white}.r680 table{width:100%;border-collapse:collapse;white-space:nowrap;font-size:.8rem}.r680 th,.r680 td{text-align:right;padding:9px;border-bottom:1px solid #eaecf0}.r680 th{background:#f9fafb}.r680 .empty{padding:14px;border:1px dashed #d0d5dd;border-radius:10px;color:#667085}
</style>
CSS;
ob_start();
?>
<main class="r680">
<style>
<style>
.r680{max-width:1250px;margin:auto;color:#182230}.r680 *{box-sizing:border-box}.r680 h1{font-size:1.4rem;margin:0 0 8px}.r680 h2{font-size:1.05rem;margin:22px 0 10px}.r680 .muted{color:#667085;font-size:.82rem;line-height:1.8}.r680 .note{padding:13px;border:1px solid #b2ddff;background:#eff8ff;border-radius:12px;line-height:1.9;margin:14px 0}.r680 .warn{padding:11px;border-radius:10px;background:#fffaeb;color:#93370d;margin:8px 0}.r680 .filters,.r680 .cards{display:flex;gap:9px;flex-wrap:wrap;margin:15px 0}.r680 label{display:block;font-size:.8rem;margin-bottom:4px}.r680 input{padding:8px;border:1px solid #d0d5dd;border-radius:8px;min-height:38px}.r680 button{padding:9px 14px;border:0;border-radius:8px;background:#175cd3;color:white;font-weight:700}.r680 .metric{border:1px solid #e4e7ec;border-radius:12px;padding:13px;min-width:170px;background:#fff}.r680 .metric small{display:block;color:#667085}.r680 .metric b{display:block;margin-top:7px}.r680 .wrap{overflow:auto;border:1px solid #eaecf0;border-radius:12px;background:white}.r680 table{width:100%;border-collapse:collapse;white-space:nowrap;font-size:.8rem}.r680 th,.r680 td{text-align:right;padding:9px;border-bottom:1px solid #eaecf0}.r680 th{background:#f9fafb}.r680 .empty{padding:14px;border:1px dashed #d0d5dd;border-radius:10px;color:#667085}
</style>
</style>
    <h1>گزارش‌های دفتر کل، عملکرد و کنترل مالیاتی</h1>
    <p class="muted">فازهای ۰۶۸ و ۰۶۹ — گزارش بر مبنای اسناد posted و فیلدهای مالیاتی موجود در فاکتورها.</p>
    <div class="note"><b>محدودیت گزارش:</b> سود و زیان و تراز آزمایشی فقط بر اساس اسناد ثبت‌شده در دفتر کل محاسبه می‌شوند. تا وقتی افتتاحیه و اتصال همه رویدادهای قدیمی تکمیل و تطبیق نشده، این گزارش تصویر کامل و قطعی شرکت نیست. این صفحه هیچ صورتحسابی به سامانه مؤدیان ارسال نمی‌کند.</div>
    <form class="filters" method="get">
        <div><label>از تاریخ (شمسی)</label><input type="text" inputmode="numeric" name="from" placeholder="۱۴۰۵/۰۹/۰۱" value="<?= $h(jalali_input_value($from)) ?>"></div>
        <div><label>تا تاریخ (شمسی)</label><input type="text" inputmode="numeric" name="to" placeholder="۱۴۰۵/۰۹/۳۰" value="<?= $h(jalali_input_value($to)) ?>"></div>
        <button>اعمال بازه</button>
    </form>
    <div class="cards">
        <div class="metric"><small>اسناد posted</small><b><?= number_format((int)($jt['journals'] ?? 0)) ?></b></div>
        <div class="metric"><small>جمع بدهکار اسناد</small><b><?= $money($jt['debit'] ?? 0) ?></b></div>
        <div class="metric"><small>جمع بستانکار اسناد</small><b><?= $money($jt['credit'] ?? 0) ?></b></div>
        <div class="metric"><small>درآمد ثبت‌شده در دفتر</small><b><?= $money($rev) ?></b></div>
        <div class="metric"><small>هزینه ثبت‌شده در دفتر</small><b><?= $money($exp) ?></b></div>
        <div class="metric"><small>نتیجه عملیاتی دفتری</small><b><?= $money($rev - $exp) ?></b></div>
    </div>
    <h2>۰۶۸ — تراز آزمایشی تجمعی حساب‌ها</h2>
    <div class="wrap">
        <table>
            <thead>
                <tr>
                    <th>کد</th>
                    <th>حساب</th>
                    <th>نوع</th>
                    <th>بدهکار</th>
                    <th>بستانکار</th>
                    <th>مانده بدهکار</th>
                    <th>مانده بستانکار</th>
                </tr>
            </thead>
            <tbody>
                <?php $tbD = 0;
                $tbC = 0;
                foreach ($trial as $a): $d = (int)$a['debit'];
                    $c = (int)$a['credit'];
                    $bal = $d - $c;
                    $tbD += $d;
                    $tbC += $c; ?>
                    <tr>
                        <td><?= $h($a['account_code']) ?></td>
                        <td><?= $h($a['account_name']) ?></td>
                        <td><?= $h($a['account_type']) ?></td>
                        <td><?= $money($d) ?></td>
                        <td><?= $money($c) ?></td>
                        <td><?= $money(max(0, $bal)) ?></td>
                        <td><?= $money(max(0, -$bal)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="3">جمع گردش تجمعی</th>
                    <th><?= $money($tbD) ?></th>
                    <th><?= $money($tbC) ?></th>
                    <th colspan="2"><?= $tbD === $tbC ? 'تراز' : 'مغایرت؛ بررسی لازم' ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="muted">تراز بالا گردش تجمعی اسناد posted است؛ اسناد reversed به‌همراه سند معکوس جداگانه دیده می‌شوند و برای تراز، فقط وضعیت posted لحاظ شده است.</p>
    <h2>۰۶۹ — خلاصه فاکتورهای صادرشده و مالیات ثبت‌شده</h2>
    <div class="cards">
        <div class="metric"><small>تعداد فاکتور صادرشده</small><b><?= number_format((int)$taxSummary['count_rows']) ?></b></div>
        <div class="metric"><small>جمع مبلغ فاکتورها</small><b><?= $money($taxSummary['total']) ?></b></div>
        <div class="metric"><small>مالیات ثبت‌شده در فاکتورها</small><b><?= $money($taxSummary['vat']) ?></b></div>
    </div>
    <h2>فاکتورهای فاقد شناسه رهگیری مالیاتی</h2>
    <?php if (!$missing): ?><div class="empty">موردی پیدا نشد.</div><?php else: ?><div class="wrap">
            <table>
                <thead>
                    <tr>
                        <th>فاکتور</th>
                        <th>سفارش</th>
                        <th>مبلغ</th>
                        <th>مالیات</th>
                        <th>وضعیت</th>
                        <th>تاریخ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($missing as $m): ?><tr>
                            <td><?= $h($m['invoice_number']) ?></td>
                            <td><?= $h($m['order_number']) ?></td>
                            <td><?= $money($m['total']) ?></td>
                            <td><?= $money($m['vat_amount']) ?></td>
                            <td><?= $h($m['status']) ?></td>
                            <td><?= $h(to_jalali((string)$m['issued_at'], true)) ?></td>
                        </tr><?php endforeach; ?>
                </tbody>
            </table>
        </div><?php endif; ?>
    <h2>فاکتورهای باطل/سفارش لغوشده بدون شماره سند اصلاحی</h2>
    <?php if (!$creditMissing): ?><div class="empty">موردی پیدا نشد.</div><?php else: ?><div class="wrap">
            <table>
                <thead>
                    <tr>
                        <th>فاکتور</th>
                        <th>سفارش</th>
                        <th>مبلغ</th>
                        <th>مالیات</th>
                        <th>شماره سند اصلاحی</th>
                        <th>زمان ابطال</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($creditMissing as $m): ?><tr>
                            <td><?= $h($m['invoice_number']) ?></td>
                            <td><?= $h($m['order_number']) ?></td>
                            <td><?= $money($m['total']) ?></td>
                            <td><?= $money($m['vat_amount']) ?></td>
                            <td><?= $h($m['credit_note_number'] ?: '—') ?></td>
                            <td><?= $h($m['voided_at'] ?: '—') ?></td>
                        </tr><?php endforeach; ?>
                </tbody>
            </table>
        </div><?php endif; ?>
    <h2>عودت‌های تکمیل‌شده فاقد شماره سند/پیگیری بانکی</h2>
    <?php if (!$refundNoEvidence): ?><div class="empty">موردی پیدا نشد.</div><?php else: ?><div class="wrap">
            <table>
                <thead>
                    <tr>
                        <th>تراکنش</th>
                        <th>فاکتور</th>
                        <th>مبلغ</th>
                        <th>روش</th>
                        <th>تاریخ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($refundNoEvidence as $m): ?><tr>
                            <td><?= (int)$m['id'] ?></td>
                            <td><?= $h($m['invoice_number']) ?></td>
                            <td><?= $money($m['amount']) ?></td>
                            <td><?= $h($m['method']) ?></td>
                            <td><?= $h($m['completed_at']) ?></td>
                        </tr><?php endforeach; ?>
                </tbody>
            </table>
        </div><?php endif; ?>
    <h2>رویدادهای فروش/دریافت بدون سند دفتر کل</h2>
    <?php if (!$unposted): ?><div class="empty">در این کنترل موردی پیدا نشد.</div><?php else: ?><div class="wrap">
            <table>
                <thead>
                    <tr>
                        <th>نوع رویداد</th>
                        <th>شناسه منبع</th>
                        <th>فاکتور</th>
                        <th>تاریخ رویداد</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($unposted as $m): ?><tr>
                            <td><?= $h($m['source_type']) ?></td>
                            <td><?= $h($m['source_id']) ?></td>
                            <td><?= $h($m['label']) ?></td>
                            <td><?= $h($m['event_at']) ?></td>
                        </tr><?php endforeach; ?>
                </tbody>
            </table>
        </div><?php endif; ?>
</main>
<?php $content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
