<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/app/services/jalali.php';

$cases = [
    '1405/09/20' => '2026-12-11',
    '1405/01/01' => '2026-03-21',
    '1404/12/29' => '2026-03-20',
    '1403/12/30' => '2025-03-20',
    '1399/01/01' => '2020-03-20',
];
$checks = [];
foreach ($cases as $jalali => $gregorian) {
    $checks['Jalali conversion ' . $jalali] = jalali_to_gregorian($jalali) === $gregorian;
}
$checks['invalid non-leap Esfand 30 is rejected'] = jalali_to_gregorian('1404/12/30') === null;
$checks['Gregorian-to-Jalali display round-trips'] = to_jalali('2026-12-11') === '۱۴۰۵/۰۹/۲۰';

$magazine = file_get_contents($root . '/public/magazine.php');
$adminMagazine = file_get_contents($root . '/public/admin/magazine.php');
$financial = file_get_contents($root . '/public/financial-statements.php');
$adminFinancial = file_get_contents($root . '/public/admin/financial-statements.php');
$marketer = file_get_contents($root . '/public/marketer.php');

$checks['public magazine displays Jalali publication dates'] =
    str_contains($magazine, 'to_jalali(') && !str_contains($magazine, "date('Y/m/d'");
$checks['public and admin financial statements display Jalali invoice dates'] =
    str_contains($financial, "to_jalali((string)$m['issued_at']") &&
    str_contains($adminFinancial, "to_jalali((string)$m['issued_at']");
$checks['magazine editor accepts Jalali date/time and stores Gregorian'] =
    str_contains($adminMagazine, 'jalali_to_gregorian($dateParts[1])') &&
    str_contains($adminMagazine, 'type="text" name="published_at"') &&
    str_contains($adminMagazine, 'to_jalali((string)$article[\\'published_at\\'], true)') &&
    !str_contains($adminMagazine, 'type="datetime-local" name="published_at"');
$checks['marketer order and withdrawal dates are Jalali'] = str_contains($marketer, 'to_jalali(');

$failed = [];
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$passed) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . ' Jalali date checks failed.' . PHP_EOL);
    exit(1);
}
echo 'Jalali date checks passed.' . PHP_EOL;
