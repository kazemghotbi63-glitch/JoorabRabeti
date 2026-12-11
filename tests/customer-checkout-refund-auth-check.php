<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/app/services/RefundRequestService.php';

$checks = [];
$assert = static function (bool $ok, string $label) use (&$checks): void {
    $checks[$label] = $ok;
};

$files = [
    'login_api' => $root . '/public/api/login.php',
    'auth_layout' => $root . '/views/layouts/main.php',
    'register_page' => $root . '/public/register.php',
    'register_api' => $root . '/public/api/register.php',
    'auth_service' => $root . '/config/auth.php',
    'refund_page' => $root . '/public/account-orders.php',
    'refund_admin' => $root . '/public/admin/refund-workflow.php',
    'creditors_admin' => $root . '/public/admin/accounting-creditors.php',
    'legacy_refund_service' => $root . '/app/services/RefundPaymentInstructionService.php',
    'cart' => $root . '/public/cart.php',
    'migration' => $root . '/database/073_customer_refund_destination_choices.sql',
    'refund_instruction_service' => $root . '/app/services/RefundInstructionService.php',
];
$source = [];
foreach ($files as $name => $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "Missing test input: {$name}\n");
        exit(1);
    }
    $source[$name] = file_get_contents($path);
}

$assert(
    str_contains($source['login_api'], 'attempt_customer_login($mobile, $password)') &&
    str_contains($source['auth_service'], 'WHERE mobile = ?') &&
    str_contains($source['auth_service'], "AND role = 'customer'") &&
    !str_contains($source['login_api'], 'national_code = ?'),
    'customer login queries mobile only'
);
$assert(
    str_contains($source['auth_layout'], '<label for="loginMobile">شماره موبایل</label>') &&
    !str_contains($source['auth_layout'], 'name="national_code"') &&
    !str_contains($source['auth_layout'], 'name="economic_code"'),
    'auth modal has no national/economic identifier inputs'
);
$assert(
    !str_contains($source['register_page'], 'name="national_code"') &&
    !str_contains($source['register_page'], 'name="economic_code"') &&
    !str_contains($source['register_page'], 'name="entity_national_id"'),
    'standalone registration has no national/economic identifier inputs'
);
$assert(
    !str_contains($source['register_api'], '$isValidNationalCode') &&
    !str_contains($source['register_api'], 'national_code') &&
    !str_contains($source['register_api'], 'economic_code'),
    'registration API does not require tax identifiers'
);
$authStart = strpos($source['auth_service'], 'function register_customer(');
$authEnd = strpos($source['auth_service'], 'function require_admin()', $authStart ?: 0);
$registerAuth = ($authStart !== false && $authEnd !== false)
    ? substr($source['auth_service'], $authStart, $authEnd - $authStart)
    : '';
$assert(
    $registerAuth !== '' &&
    str_contains($registerAuth, 'WHERE mobile = ?') &&
    str_contains($registerAuth, '$nationalCode = null;') &&
    str_contains($registerAuth, '$economicCode = null;'),
    'new customer records leave existing tax identifier columns null'
);
$assert(
    !str_contains($source['auth_service'], 'کد ملی باید ۱۰ رقم باشد.') &&
    !str_contains($source['auth_service'], 'شناسه اقتصادی باید ۱۰ تا ۱۲ رقم باشد.'),
    'legacy registration helper no longer enforces national or economic identifiers'
);
$assert(
    str_contains($source['refund_page'], 'name="refund_method"') &&
    str_contains($source['refund_page'], 'value="sheba"') &&
    str_contains($source['refund_page'], 'value="card_to_card"') &&
    str_contains($source['refund_page'], 'value="cash"') &&
    str_contains($source['refund_page'], 'همان حسابی'),
    'refund form offers sheba card and cash with original-account warning'
);
$assert(
    str_contains($source['migration'], 'refund_method') &&
    str_contains($source['migration'], 'card_number') &&
    str_contains($source['refund_instruction_service'], "card_number']??null"),
    'refund destination migration and accounting handoff include card number'
);
$assert(
    str_contains($source['refund_admin'], 'destination_card_number') &&
    str_contains($source['refund_admin'], 'روش انتخابی مشتری'),
    'admin refund workflow displays selected method and card destination'
);
$assert(
    str_contains($source['creditors_admin'], 'refund_method') &&
    str_contains($source['creditors_admin'], 'card_number') &&
    str_contains($source['creditors_admin'], 'requestedRefundMethod') &&
    str_contains($source['legacy_refund_service'], "card_number'] ?: null"),
    'creditors accounting workflow preserves selected card or cash destination'
);
$assert(
    str_contains($source['cart'], 'id="addressPickerDialog"') &&
    str_contains($source['cart'], 'data-address-dialog-open') &&
    str_contains($source['cart'], 'data-address-add'),
    'cart uses responsive address picker dialog'
);
$assert(
    str_contains($source['cart'], 'width:calc(100vw - 24px)') &&
    str_contains($source['cart'], 'grid-template-columns:minmax(0,1fr)'),
    'cart expands to available viewport width on mobile'
);
$assert(
    !str_contains($source['register_page'], 'name="customer_type"') &&
    !str_contains($source['register_page'], 'نوع خریدار') &&
    str_contains($source['register_page'], 'نام فروشگاه / واحد تجاری (اختیاری)') &&
    !str_contains(substr($source['register_page'], strpos($source['register_page'], 'name="company_name"') - 100, 500), 'required'),
    'standalone registration has one account type and optional company name'
);
$assert(
    !str_contains($source['auth_layout'], 'data-utype=') &&
    str_contains($source['auth_layout'], 'name="company_name" autocomplete="organization">') &&
    str_contains($source['auth_layout'], 'pattern="[0-9]{4,}" minlength="4"') &&
    str_contains($source['auth_layout'], 'نام فروشگاه / واحد تجاری (اختیاری)'),
    'auth modal has unified registration, optional company name and PIN with four-digit minimum'
);
$assert(
    str_contains($source['refund_page'], 'class="rbt-iban-entry"') &&
    str_contains($source['refund_page'], 'IR ثابت است') &&
    str_contains($source['refund_page'], 'formatIban'),
    'refund IBAN field shows IR prefix and groups digits automatically'
);
$assert(
    str_contains($source['auth_service'], "preg_match('/^\\\\d{4,}$/', \$password)") &&
    str_contains($source['register_page'], "preg_match('/^\\\\d{4,}$/', \$password)") &&
    str_contains($source['register_api'], "preg_match('/^\\\\d{4,}$/', \$password)") &&
    str_contains($source['refund_page'], 'شماره شبا ناقص است'),
    'registration enforces a minimum of four numeric PIN digits and refund form validates IBAN length and checksum'
);

$method = new ReflectionMethod(RefundRequestService::class, 'normalizeIban');
$method->setAccessible(true);
$mod97 = static function (string $digits): int {
    $remainder = 0;
    foreach (str_split($digits) as $digit) {
        $remainder = (($remainder * 10) + (int)$digit) % 97;
    }
    return $remainder;
};
$bban = str_repeat('0', 22);
$remainder = $mod97($bban . '182700');
$checkDigits = str_pad((string)(98 - $remainder), 2, '0', STR_PAD_LEFT);
$validIban = 'IR' . $checkDigits . $bban;
try {
    $normalized = $method->invoke(null, $validIban);
    $assert($normalized === $validIban, 'valid IBAN passes ISO 13616 checksum');
} catch (Throwable $e) {
    $assert(false, 'valid IBAN passes ISO 13616 checksum');
}
$persianDigits = strtr(substr($validIban, 2), ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
$persianChars = preg_split('//u', $persianDigits, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$persian = 'IR' . implode(' ', array_map(static fn(array $group): string => implode('', $group), array_chunk($persianChars, 4)));
try {
    $normalized = $method->invoke(null, $persian);
    $assert($normalized === $validIban, 'Persian digits and spaces normalize to valid IBAN');
} catch (Throwable $e) {
    $assert(false, 'Persian digits and spaces normalize to valid IBAN');
}
try {
    $method->invoke(null, substr($validIban, 0, -1) . ($validIban[strlen($validIban)-1] === '0' ? '1' : '0'));
    $assert(false, 'invalid IBAN checksum is rejected');
} catch (InvalidArgumentException $e) {
    $assert(true, 'invalid IBAN checksum is rejected');
} catch (Throwable $e) {
    $assert(false, 'invalid IBAN checksum is rejected');
}

$failed = [];
foreach ($checks as $label => $ok) {
    echo ($ok ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$ok) $failed[] = $label;
}
if ($failed) {
    fwrite(STDERR, count($failed) . " customer/refund checks failed.\n");
    exit(1);
}
echo "All customer checkout, refund and authentication checks passed.\n";
