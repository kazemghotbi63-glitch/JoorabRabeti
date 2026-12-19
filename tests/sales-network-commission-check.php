<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/services/SalesCommissionCalculator.php';

function expectCommission(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$result = SalesCommissionCalculator::calculate(1000000, 10, [20, 30, 40], [
    1 => 300,
    2 => 150,
    3 => 50,
]);
expectCommission($result['total_rate_bps'] === 1000, 'Direct plus upline rates must be capped at 10%.');
expectCommission($result['total_amount'] === 100000, 'The complete network commission must not exceed 10% of the eligible base.');
expectCommission($result['allocations'][0]['amount'] === 50000, 'Direct seller must receive exactly 5%.');
expectCommission($result['allocations'][1]['amount'] === 30000, 'Level one must use the manager-configured rate.');
expectCommission($result['allocations'][2]['amount'] === 15000, 'Level two must use the manager-configured rate.');
expectCommission($result['allocations'][3]['amount'] === 5000, 'Level three must use the manager-configured rate.');

$missingAncestor = SalesCommissionCalculator::calculate(1000000, 10, [20], [1 => 200, 2 => 200]);
expectCommission($missingAncestor['total_amount'] === 70000, 'Missing ancestors must not cause their allocated share to be redistributed.');
expectCommission(count($missingAncestor['allocations']) === 2, 'Only existing upline levels should receive commission.');

$smallAmount = SalesCommissionCalculator::calculate(199, 10, [20], [1 => 500]);
expectCommission($smallAmount['total_amount'] === 18, 'Integer toman rounding must be deterministic and must not round up beyond the configured rate.');

$largeAmount = SalesCommissionCalculator::calculate(PHP_INT_MAX, 10, [], []);
expectCommission($largeAmount['allocations'][0]['amount'] === intdiv(PHP_INT_MAX, 20), 'Percentage calculation must avoid integer overflow.');

$thrown = false;
try {
    SalesCommissionCalculator::calculate(100000, 10, [20, 30], [1 => 300, 2 => 250]);
} catch (InvalidArgumentException) {
    $thrown = true;
}
expectCommission($thrown, 'Upline rates above the 5% cap must be rejected.');

$thrown = false;
try {
    SalesCommissionCalculator::calculate(100000, 10, [10], [1 => 100]);
} catch (InvalidArgumentException) {
    $thrown = true;
}
expectCommission($thrown, 'Direct seller cannot also be paid as their own upline.');

$thrown = false;
try {
    SalesCommissionCalculator::calculate(100000, 10, [20, 20], [1 => 100, 2 => 100]);
} catch (InvalidArgumentException) {
    $thrown = true;
}
expectCommission($thrown, 'Duplicate ancestors must be rejected.');

$page = file_get_contents(__DIR__ . '/../database/078_sales_network_commission_foundation.sql');
expectCommission($page !== false && strpos($page, 'marketer_profiles') !== false, 'Migration must define marketer hierarchy.');
expectCommission(strpos($page, 'marketer_wallet_entries') !== false, 'Migration must define append-only wallet entries.');
expectCommission(strpos($page, 'referral_code_snapshot') !== false, 'Orders must snapshot referral attribution.');
expectCommission(strpos($page, 'commission_plan_id') !== false, 'Orders must retain the applied commission plan version.');

echo "Sales network commission foundation checks passed." . PHP_EOL;
