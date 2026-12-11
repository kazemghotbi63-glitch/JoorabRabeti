<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/admin/customers.php');

$checks = [
    'company approval, rejection, suspension and reactivation remain available' =>
        str_contains($page, "'approve' => 'active'") &&
        str_contains($page, "'reject' => 'rejected'") &&
        str_contains($page, "'suspend' => 'suspended'") &&
        str_contains($page, "'activate' => 'active'"),
    'company changes are row-locked and written to the audit log' =>
        str_contains($page, 'SELECT id FROM companies WHERE id=? FOR UPDATE') &&
        str_contains($page, "'company', ?, ?"),
    'company group, credit limit, due days, payment terms and internal notes can be updated' =>
        str_contains($page, 'credit_limit=?') &&
        str_contains($page, 'due_days=?') &&
        str_contains($page, 'payment_terms=?') &&
        str_contains($page, 'internal_notes=?'),
    'company pricing tier is synchronized to its attached customer accounts' =>
        str_contains($page, 'UPDATE users u') &&
        str_contains($page, 'INNER JOIN company_users cu ON cu.user_id=u.id') &&
        str_contains($page, 'WHERE cu.company_id=? AND u.role=\'customer\''),
    'company list includes owner identity, account status and member count' =>
        str_contains($page, 'FROM companies c') &&
        str_contains($page, 'AS owner_name') &&
        str_contains($page, 'AS owner_mobile') &&
        str_contains($page, 'AS user_count'),
    'individual customer accounts can still be activated or disabled with audit logging' =>
        str_contains($page, 'toggle_user_active') &&
        str_contains($page, 'UPDATE users SET is_active=? WHERE id=? AND role=\'customer\'') &&
        str_contains($page, 'u.is_active'),
    'customer tier settings and per-user tier assignment remain available' =>
        str_contains($page, 'update_customer_group') &&
        str_contains($page, 'bronze_discount_percent') &&
        str_contains($page, 'silver_discount_percent') &&
        str_contains($page, 'gold_discount_percent'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " company/customer administration checks failed." . PHP_EOL);
    exit(1);
}
echo "Company and customer administration checks passed." . PHP_EOL;
