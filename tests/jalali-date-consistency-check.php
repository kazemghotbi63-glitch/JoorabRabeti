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
$checks['shared Jalali date parser accepts Persian digits'] = jalali_input_to_gregorian('۱۴۰۵/۰۹/۲۰') === '2026-12-11';
$checks['shared Jalali date parser preserves legacy Gregorian filters'] = jalali_input_to_gregorian('2026-12-11') === '2026-12-11';
$checks['shared Jalali date-time parser converts Persian date and time'] = jalali_input_to_gregorian('۱۴۰۵/۰۹/۲۰ ۱۲:۳۰', true) === '2026-12-11 12:30:00';
$checks['shared Jalali input formatter returns date and time'] = jalali_input_value('2026-12-11 12:30:00', true) === '۱۴۰۵/۰۹/۲۰ ۱۲:۳۰';
$checks['Gregorian-to-Jalali display round-trips'] = to_jalali('2026-12-11') === '۱۴۰۵/۰۹/۲۰';

$magazine = file_get_contents($root . '/public/magazine.php');
$adminMagazine = file_get_contents($root . '/public/admin/magazine.php');
$financial = file_get_contents($root . '/public/financial-statements.php');
$adminFinancial = file_get_contents($root . '/public/admin/financial-statements.php');
$marketer = file_get_contents($root . '/public/marketer.php');
$accountProfile = file_get_contents($root . '/public/account-profile.php');
$announcements = file_get_contents($root . '/public/admin/announcements.php');
$dateFilterPages = [
    'public/financial-statements.php',
    'public/admin/financial-statements.php',
    'public/admin/inventory-movements.php',
    'public/admin/audit.php',
    'public/admin/accounting-journals.php',
    'public/admin/receivables.php',
    'public/admin/shipments.php',
];

$checks['public magazine displays Jalali publication dates'] =
    str_contains($magazine, 'to_jalali(') && !str_contains($magazine, "date('Y/m/d'");
$checks['public and admin financial statements display Jalali invoice dates'] =
    str_contains($financial, 'to_jalali(') && str_contains($financial, 'issued_at') &&
    str_contains($adminFinancial, 'to_jalali(') && str_contains($adminFinancial, 'issued_at');
$checks['magazine editor accepts Jalali date/time and stores Gregorian'] =
    str_contains($adminMagazine, 'jalali_input_to_gregorian($dateInput, true)') &&
    str_contains($adminMagazine, 'type="text" name="published_at"') &&
    str_contains($adminMagazine, 'jalali_input_value(') &&
    !str_contains($adminMagazine, 'type="datetime-local" name="published_at"');
$checks['marketer order and withdrawal dates are Jalali'] = str_contains($marketer, 'to_jalali(');
$checks['customer birth date is entered and displayed in Jalali'] =
    str_contains($accountProfile, 'jalali_input_to_gregorian($birthDateInput)') &&
    str_contains($accountProfile, 'jalali_input_value') && str_contains($accountProfile, 'birth_date') &&
    !str_contains($accountProfile, 'name="birth_date" type="date"');
$checks['announcement schedule fields use Jalali date-time input'] =
    str_contains($announcements, 'jalali_input_to_gregorian($value, true)') &&
    str_contains($announcements, 'jalali_input_value') && str_contains($announcements, 'starts_at') &&
    !str_contains($announcements, 'type="datetime-local"');
$checks['financial, inventory, audit, receivable and shipment date filters use shared Jalali parser'] = true;
foreach ($dateFilterPages as $datePage) {
    $source = file_get_contents($root . '/' . $datePage);
    if (!str_contains($source, 'jalali_input_to_gregorian(') || !str_contains($source, 'jalali_input_value(') || str_contains($source, 'type="date" name="from"')) {
        $checks['financial, inventory, audit, receivable and shipment date filters use shared Jalali parser'] = false;
        break;
    }
}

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
