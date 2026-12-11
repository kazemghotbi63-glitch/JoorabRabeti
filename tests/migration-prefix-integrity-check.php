<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$files = glob($root . '/database/*.sql') ?: [];
$seen = [];
$duplicates = [];

foreach ($files as $file) {
    $name = basename($file);
    if (!preg_match('/^(\d{3})_/', $name, $match)) {
        continue;
    }
    $prefix = $match[1];
    if (isset($seen[$prefix])) {
        $duplicates[$prefix] = [$seen[$prefix], $name];
    } else {
        $seen[$prefix] = $name;
    }
}

$required = [
    '091_marketer_assistants.sql',
    '092_customer_profile_birth_date.sql',
    '093_sadad_gateway_transactions.sql',
];
$missing = array_values(array_filter($required, static fn(string $name): bool => !is_file($root . '/database/' . $name)));
$assistants = is_file($root . '/database/091_marketer_assistants.sql')
    ? (string)file_get_contents($root . '/database/091_marketer_assistants.sql')
    : '';
$sadad = is_file($root . '/database/093_sadad_gateway_transactions.sql')
    ? (string)file_get_contents($root . '/database/093_sadad_gateway_transactions.sql')
    : '';
$setup = is_file($root . '/docs/SADAD-IPG-SETUP.md')
    ? (string)file_get_contents($root . '/docs/SADAD-IPG-SETUP.md')
    : '';
$release = is_file($root . '/docs/operations/release-checklist.md')
    ? (string)file_get_contents($root . '/docs/operations/release-checklist.md')
    : '';

$checks = [
    'migration numeric prefixes are unique' => $duplicates === [],
    'new migrations 091, 092 and 093 exist' => $missing === [],
    'marketer assistant migration safely re-runs without duplicate columns or indexes' =>
        str_contains($assistants, 'information_schema.COLUMNS') &&
        str_contains($assistants, 'information_schema.STATISTICS') &&
        str_contains($assistants, 'PREPARE rabeti_profile_type_stmt') &&
        str_contains($assistants, 'PREPARE rabeti_profile_type_idx_stmt'),
    'Sadad transaction evidence is protected from cascading deletion' =>
        str_contains($sadad, 'ON DELETE RESTRICT') && !str_contains($sadad, 'ON DELETE CASCADE'),
    'Sadad migration conditionally drops a legacy foreign key before enforcing RESTRICT' =>
        str_contains($sadad, 'information_schema.REFERENTIAL_CONSTRAINTS') &&
        str_contains($sadad, 'PREPARE rabeti_sadad_fk_drop') &&
        str_contains($sadad, 'EXECUTE rabeti_sadad_fk_drop') &&
        str_contains($sadad, 'DROP FOREIGN KEY fk_sadad_submission') &&
        str_contains($sadad, 'ADD CONSTRAINT fk_sadad_submission'),
    'Sadad setup guide references migration 093' =>
        str_contains($setup, 'database/093_sadad_gateway_transactions.sql'),
    'release checklist documents migrations 092 and 093' =>
        str_contains($release, '092_customer_profile_birth_date.sql') &&
        str_contains($release, '093_sadad_gateway_transactions.sql'),
];

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . ' migration integrity checks failed.' . PHP_EOL);
    exit(1);
}
echo 'Migration integrity checks passed.' . PHP_EOL;
