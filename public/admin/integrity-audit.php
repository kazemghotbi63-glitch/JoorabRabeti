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
<div class="integrity-audit__page">
    <h1 class="integrity-audit__title">ممیزی یکپارچگی سفارش، پرداخت، انبار و حسابداری</h1>
    <p class="integrity-audit__intro">
        این گزارش فقط داده‌ها را می‌خواند و هیچ تغییری در سفارش، پرداخت، موجودی، فاکتور یا اسناد مالی ایجاد نمی‌کند.
        زمان اجرا: <?= $h($report['generated_at']) ?>
    </p>
    <div class="integrity-audit__summary-grid">
        <?php foreach ([
            ['عنوان کنترل‌ها','checks','#344054'],
            ['بحرانی','critical','#b42318'],
            ['نیازمند بررسی','warnings','#b54708'],
            ['کنترل اجرا نشده','blocked','#475467'],
        ] as [$label,$key,$color]): ?>
            <div class="integrity-audit__summary-card">
                <div class="integrity-audit__summary-label"><?= $h($label) ?></div>
                <strong class="admin-audit-metric" style="--audit-metric-color: <?= $h($color) ?>"><?= (int)$report['summary'][$key] ?></strong>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="integrity-audit__notice">
        <strong>حالت فقط‌خواندنی:</strong>
        این صفحه هیچ دکمه اصلاح خودکار ندارد. هر مغایرت باید با سند بانکی، فاکتور، گردش انبار و سابقه ممیزی تطبیق داده شود؛ اصلاح کورکورانه ممنوع است.
    </div>

    <?php foreach ($report['checks'] as $check): ?>
        <section class="integrity-audit__check-card">
            <div class="integrity-audit__check-header">
                <div>
                    <h2 class="integrity-audit__check-title"><?= $h($check['title']) ?></h2>
                    <div class="integrity-audit__check-code"><?= $h($check['code']) ?></div>
                </div>
                <span class="admin-audit-severity" style="--audit-severity-color: <?= $h($colors[$check['severity']] ?? '#344054') ?>">
                    <?= $h($labels[$check['severity']] ?? $check['severity']) ?> · <?= (int)$check['count'] ?>
                </span>
            </div>
            <p class="integrity-audit__check-description"><?= $h($check['description']) ?></p>
            <?php if (!empty($check['samples'])): ?>
                <details class="integrity-audit__samples">
                    <summary class="integrity-audit__samples-toggle">مشاهده نمونه رکوردها (حداکثر ۳۰ مورد)</summary>
                    <div class="integrity-audit__samples-table-wrap">
                        <table class="integrity-audit__samples-table">
                            <thead><tr>
                                <?php foreach (array_keys($check['samples'][0]) as $column): ?>
                                    <th class="integrity-audit__samples-header"><?= $h($column) ?></th>
                                <?php endforeach; ?>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($check['samples'] as $sample): ?>
                                    <tr>
                                        <?php foreach ($sample as $value): ?>
                                            <td class="integrity-audit__samples-cell"><?= $h($value) ?></td>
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

    <p class="integrity-audit__footnote">
        این ممیزی جایگزین تطبیق حساب بانکی، تأییدیه رسمی سامانه مالیاتی یا تست عملی درگاه پرداخت نیست.
        برای بررسی نهایی، خروجی این گزارش همراه با لاگ‌های همان بازه نگهداری شود.
    </p>
</div>
<?php
$content = ob_get_clean();
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-integrity-audit.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-integrity-audit.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
