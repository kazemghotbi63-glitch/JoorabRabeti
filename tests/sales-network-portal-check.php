<?php
declare(strict_types=1);
function expectSalesUi(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, $message . PHP_EOL); exit(1); } }
$admin = file_get_contents(__DIR__ . '/../public/admin/sales-network.php');
$portal = file_get_contents(__DIR__ . '/../public/marketer.php');
$layout = file_get_contents(__DIR__ . '/../views/layouts/admin.php');
$routes = file_get_contents(__DIR__ . '/../public/.htaccess');
expectSalesUi($admin !== false && strpos($admin, 'create_plan') !== false && strpos($admin, 'change_status') !== false, 'Admin must manage plans and marketer approvals.');
expectSalesUi(strpos($admin, 'sales_commissions') !== false && strpos($admin, 'marketer_wallet_entries') !== false, 'Admin must expose commission and wallet reporting.');
expectSalesUi($portal !== false && strpos($portal, 'marketer.application.created') !== false && strpos($portal, 'parent_marketer_id') !== false, 'Marketer portal must support referral-based applications.');
expectSalesUi(strpos($layout, "'key' => 'sales-network'") !== false, 'Admin navigation must expose sales network.');
expectSalesUi(strpos($routes, 'RewriteRule ^marketer/?$') !== false, 'Marketer portal route must be registered.');
echo "Sales network portal and admin checks passed." . PHP_EOL;
