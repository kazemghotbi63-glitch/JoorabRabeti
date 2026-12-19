<?php
declare(strict_types=1);
function expectReferral(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, $message . PHP_EOL); exit(1); } }
$landing = file_get_contents(__DIR__ . '/../public/referral.php');
$cart = file_get_contents(__DIR__ . '/../public/cart.php');
$portal = file_get_contents(__DIR__ . '/../public/marketer.php');
$routes = file_get_contents(__DIR__ . '/../public/.htaccess');
expectReferral(strpos($landing, "status='active'") !== false && strpos($landing, 'sales_referral_marketer_id') !== false, 'Referral landing must only accept active marketers and store session attribution.');
expectReferral(strpos($cart, 'sales_marketer_id') !== false && strpos($cart, 'referral_code_snapshot') !== false && strpos($cart, 'commission_plan_id') !== false, 'Checkout must snapshot validated referral and commission plan.');
expectReferral(strpos($cart, 'sales_referral_at') !== false && strpos($cart, '$sessionMarketerId !== ($orderUserId ?? $userId)') !== false && strpos($cart, '!$marketerOrderMode') !== false, 'Checkout must expire stale attribution and reject self-referrals.');
expectReferral(strpos($portal, '/referral?code=') !== false && strpos($portal, '/marketer?ref=') !== false, 'Marketer portal must expose separate sales and recruitment links.');
expectReferral(strpos($routes, 'RewriteRule ^referral/?$') !== false, 'Referral landing route must be registered.');
echo "Sales referral order attribution checks passed." . PHP_EOL;
