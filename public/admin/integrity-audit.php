<?php

declare(strict_types=1);

$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) { require_once $__b; break; }
}
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/app/services/IntegrityAuditService.php';
require_admin();

$db = db();
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$report = IntegrityAuditService::run($db);

$labels = [
    'critical' => 'بحرانی',
    'warning' => 'نیازمند بررسی',
    'blocked' => 'کنترل اجرا نشد',
    'info' => 'اطلاعاتی',
];
$colors = [
    'critical' => '#b42318',
    'warning' => '#b54708',
    'blocked' => '#475467',
    'info' => '#027a48',
];

$pageTitle = 'ممیزی یکپارچگی رابطی';
$activeMenu = 'integrity-audit';
ob_start();
?>
<div style="max-width:1180px;margin:0 auto;padding:10px 0;color:#172033">
    <h1 style="font-size:1.45rem;margin:0 0 8px">ممیزی یکپارچگی سفارش، پرداخت، انبار و حسابداری</h1>
    <p style="color:#667085;line-height:1.9;margin:0 0 18px">
        این گزارش فقط داده‌ها را می‌خواند و هیچ تغییری در سفارش، پرداخت، موجودی، فاکتور یا اسناد مالی ایجاد نمی‌کند.
        زمان اجرا: <?= $h($report['generated_at']) ?>
    </p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:18px">
        <?php foreach ([
            ['عنوان کنترل‌ها','checks','#344054'],
            ['بحرانی','critical','#b42318'],
            ['نیازمند بررسی','warnings','#b54708'],
            ['کنترل اجرا نشده','blocked','#475467'],
        ] as [$label,$key,$color]): ?>
            <div style="border:1px solid #e4e7ec;border-radius:12px;padding:14px;background:#fff">
                <div style="font-size:.8rem;color:#667085"><?= $h($label) ?></div>
                <strong style="display:block;font-size:1.55rem;color:<?= $h($color) ?>"><?= (int)$report['summary'][$key] ?></strong>
            </div>
        <?php endforeach; ?>
    </div>

    <div style="padding:13px 15px;border:1px solid #b2ddff;background:#eff8ff;color:#1849a9;border-radius:12px;line-height:1.8;margin-bottom:18px">
        <strong>حالت فقط‌خواندنی:</strong>
        این صفحه هیچ دکمه اصلاح خودکار ندارد. هر مغایرت باید با سند بانکی، فاکتور، گردش انبار و سابقه ممیزی تطبیق داده شود؛ اصلاح کورکورانه ممنوع است.
    </div>

    <?php foreach ($report['checks'] as $check): ?>
        <section style="border:1px solid #e4e7ec;border-radius:14px;background:#fff;padding:15px;margin:12px 0">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
                <div>
                    <h2 style="font-size:1rem;margin:0 0 6px"><?= $h($check['title']) ?></h2>
                    <div style="font-size:.75rem;color:#98a2b3;direction:ltr;text-align:right"><?= $h($check['code']) ?></div>
                </div>
                <span style="display:inline-block;padding:5px 9px;border-radius:20px;background:#f2f4f7;color:<?= $h($colors[$check['severity']] ?? '#344054') ?>;font-size:.78rem;font-weight:700">
                    <?= $h($labels[$check['severity']] ?? $check['severity']) ?> · <?= (int)$check['count'] ?>
                </span>
            </div>
            <p style="margin:10px 0 0;line-height:1.85;color:#475467;font-size:.88rem"><?= $h($check['description']) ?></p>
            <?php if (!empty($check['samples'])): ?>
                <details style="margin-top:10px">
                    <summary style="cursor:pointer;color:#175cd3;font-size:.84rem">مشاهده نمونه رکوردها (حداکثر ۳۰ مورد)</summary>
                    <div style="overflow:auto;margin-top:8px">
                        <table style="width:100%;border-collapse:collapse;font-size:.78rem">
                            <thead><tr>
                                <?php foreach (array_keys($check['samples'][0]) as $column): ?>
                                    <th style="text-align:right;padding:8px;border-bottom:1px solid #e4e7ec;background:#f9fafb"><?= $h($column) ?></th>
                                <?php endforeach; ?>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($check['samples'] as $sample): ?>
                                    <tr>
                                        <?php foreach ($sample as $value): ?>
                                            <td style="padding:8px;border-bottom:1px solid #f2f4f7;white-space:nowrap"><?= $h($value) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </details>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>

    <p style="font-size:.78rem;color:#667085;line-height:1.8;margin-top:18px">
        این ممیزی جایگزین تطبیق حساب بانکی، تأییدیه رسمی سامانه مالیاتی یا تست عملی درگاه پرداخت نیست.
        برای بررسی نهایی، خروجی این گزارش همراه با لاگ‌های همان بازه نگهداری شود.
    </p>
</div>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
