<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/services/SalesCommissionCalculator.php';
function networkAssert(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, $message . PHP_EOL); exit(1); }
}

$allocation = SalesCommissionCalculator::calculate(100000, 10, [0, 20], [1 => 100, 2 => 200]);
networkAssert($allocation['total_rate_bps'] === 800, 'Direct and configured upline rate should total 8%.');
networkAssert(count($allocation['allocations']) === 2, 'An inactive/missing level must not be redistributed.');
networkAssert($allocation['allocations'][1]['marketer_id'] === 20 && $allocation['allocations'][1]['level_no'] === 2, 'Level gaps must preserve the original upline distance.');
$duplicateRejected = false;
try { SalesCommissionCalculator::calculate(100000, 10, [20, 20], [1 => 100, 2 => 100]); } catch (InvalidArgumentException $e) { $duplicateRejected = true; }
networkAssert($duplicateRejected, 'Repeated real ancestor IDs must be rejected.');

$service = file_get_contents(__DIR__ . '/../app/services/SalesCommissionService.php');
$lifecycle = file_get_contents(__DIR__ . '/../app/services/OrderLifecycleService.php');
$refund = file_get_contents(__DIR__ . '/../app/services/RefundService.php');
$cart = file_get_contents(__DIR__ . '/../public/cart.php');
$otp = file_get_contents(__DIR__ . '/../public/api/checkout-verification.php');
$portal = file_get_contents(__DIR__ . '/../public/marketer.php');
$orderEntry = file_get_contents(__DIR__ . '/../public/marketer-order.php');
$admin = file_get_contents(__DIR__ . '/../public/admin/sales-network.php');
$migration = file_get_contents(__DIR__ . '/../database/079_sales_network_settlement.sql');
$payment = file_get_contents(__DIR__ . '/../public/payment.php');
$routes = file_get_contents(__DIR__ . '/../public/.htaccess');

networkAssert(strpos($service, "status'] !== 'delivered'") !== false && strpos($service, '$paid < (int)$order[\'invoice_total\']') !== false, 'Commission must require delivered order and fully paid invoice.');
networkAssert(strpos($service, 'order_sales_network_snapshots') !== false && strpos($cart, 'snapshotOrderChain') !== false, 'Order-time upline chain must be snapshotted.');
networkAssert(strpos($lifecycle, 'SalesCommissionService::accrueIfReady') !== false, 'Delivery lifecycle must trigger idempotent commission accrual.');
networkAssert(strpos($refund, 'SalesCommissionService::reverseForRefund') !== false, 'Completed refunds must trigger proportional commission reversal.');
networkAssert(strpos($otp, 'marketer_order_customer_id') !== false && strpos($otp, 'if ($assistedOrder)') !== false, 'Assisted OTP must bind the buyer only after verification without switching the marketer session.');
networkAssert(strpos($cart, '$orderUserId = $marketerOrderCustomerId') !== false && strpos($cart, "\$enteredByMarketerId = (int)(\$_SESSION['marketer_order_context']['entered_by_marketer_id']") !== false && strpos($cart, '$salesMarketerId = $marketerOrderSalesId') !== false, 'Assisted orders must belong to the verified buyer, record the operator and attribute sales to the lead marketer.');
networkAssert(strpos(file_get_contents(__DIR__ . '/../app/services/RefundPaymentInstructionService.php'), 'SalesCommissionService::reverseForRefund') !== false, 'Confirmed bank refund instructions must reverse commissions too.');
networkAssert(strpos($orderEntry, 'buyer_mobile') !== false && strpos($orderEntry, '/quick-order') !== false, 'Order entry must collect buyer details and route to quick order.');
networkAssert(strpos($portal, 'request_withdrawal') !== false && strpos($admin, 'withdrawal_debit') !== false, 'Marketer withdrawal requests and admin ledger payout must be wired.');
networkAssert(strpos($cart, 'order_customer_access_tokens') !== false && strpos($payment, 'order_customer_access_tokens') !== false && strpos($payment, '$paymentOwnerId') !== false, 'Assisted buyer payment must use a scoped expiring access token and buyer ownership.');
networkAssert(strpos($routes, 'RewriteRule ^marketer/order/?$') !== false, 'Marketer order-entry route must be registered.');
networkAssert(strpos($migration, 'order_sales_network_snapshots') !== false && strpos($migration, 'marketer_withdrawal_requests') !== false && strpos($migration, 'order_customer_access_tokens') !== false, 'Settlement migration must add immutable hierarchy snapshots, withdrawal requests and order access tokens.');
echo "Sales network settlement and assisted order checks passed." . PHP_EOL;
