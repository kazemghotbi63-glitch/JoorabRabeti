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
<div class="rbt-u-cdb07922">
    <h1 class="rbt-u-ec129079">ممیزی یکپارچگی سفارش، پرداخت، انبار و حسابداری</h1>
    <p class="rbt-u-582d5818">
        این گزارش فقط داده‌ها را می‌خواند و هیچ تغییری در سفارش، پرداخت، موجودی، فاکتور یا اسناد مالی ایجاد نمی‌کند.
        زمان اجرا: <?= $h($report['generated_at']) ?>
    </p>
    <div class="rbt-u-7711ae5a">
        <?php foreach ([
            ['عنوان کنترل‌ها','checks','#344054'],
            ['بحرانی','critical','#b42318'],
            ['نیازمند بررسی','warnings','#b54708'],
            ['کنترل اجرا نشده','blocked','#475467'],
        ] as [$label,$key,$color]): ?>
            <div class="rbt-u-35b75def">
                <div class="rbt-u-43e86f61"><?= $h($label) ?></div>
                <strong style="display:block;font-size:1.55rem;color:<?= $h($color) ?>"><?= (int)$report['summary'][$key] ?></strong>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="rbt-u-e72bd173">
        <strong>حالت فقط‌خواندنی:</strong>
        این صفحه هیچ دکمه اصلاح خودکار ندارد. هر مغایرت باید با سند بانکی، فاکتور، گردش انبار و سابقه ممیزی تطبیق داده شود؛ اصلاح کورکورانه ممنوع است.
    </div>

    <?php foreach ($report['checks'] as $check): ?>
        <section class="rbt-u-ba1fd05e">
            <div class="rbt-u-4b9f6148">
                <div>
                    <h2 class="rbt-u-df260880"><?= $h($check['title']) ?></h2>
                    <div class="rbt-u-4276b228"><?= $h($check['code']) ?></div>
                </div>
                <span style="display:inline-block;padding:5px 9px;border-radius:20px;background:#f2f4f7;color:<?= $h($colors[$check['severity']] ?? '#344054') ?>;font-size:.78rem;font-weight:700">
                    <?= $h($labels[$check['severity']] ?? $check['severity']) ?> · <?= (int)$check['count'] ?>
                </span>
            </div>
            <p class="rbt-u-608c2c8f"><?= $h($check['description']) ?></p>
            <?php if (!empty($check['samples'])): ?>
                <details class="rbt-u-67563604">
                    <summary class="rbt-u-ba022d00">مشاهده نمونه رکوردها (حداکثر ۳۰ مورد)</summary>
                    <div class="rbt-u-c2d33573">
                        <table class="rbt-u-dd179e5c">
                            <thead><tr>
                                <?php foreach (array_keys($check['samples'][0]) as $column): ?>
                                    <th class="rbt-u-f397c0b5"><?= $h($column) ?></th>
                                <?php endforeach; ?>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($check['samples'] as $sample): ?>
                                    <tr>
                                        <?php foreach ($sample as $value): ?>
                                            <td class="rbt-u-1a3a7443"><?= $h($value) ?></td>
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

    <p class="rbt-u-2b5c5bde">
        این ممیزی جایگزین تطبیق حساب بانکی، تأییدیه رسمی سامانه مالیاتی یا تست عملی درگاه پرداخت نیست.
        برای بررسی نهایی، خروجی این گزارش همراه با لاگ‌های همان بازه نگهداری شود.
    </p>
</div>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
