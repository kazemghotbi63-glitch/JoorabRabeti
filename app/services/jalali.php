<?php

declare(strict_types=1);


if (!function_exists('fa_digits')) {
    function fa_digits(string $s): string
    {
        return strtr($s, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }
}

if (!function_exists('en_digits')) {
    function en_digits(string $s): string
    {
        return strtr($s, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }
}

if (!function_exists('to_jalali')) {
 
    function to_jalali(?string $mysqlDate, bool $withTime = false): string
    {
        if (!$mysqlDate || $mysqlDate === '' || $mysqlDate === '0000-00-00 00:00:00') {
            return '—';
        }

        $ts = strtotime($mysqlDate);
        if ($ts === false) {
            return '—';
        }

        $gy = (int)date('Y', $ts);
        $gm = (int)date('n', $ts);
        $gd = (int)date('j', $ts);

        $g = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];

        $jy = ($gy <= 1600) ? 0 : 979;
        $gy -= ($gy <= 1600) ? 621 : 1600;
        $gy2 = ($gm > 2) ? $gy + 1 : $gy;

        $d = (365 * $gy)
           + intdiv($gy2 + 3, 4)
           - intdiv($gy2 + 99, 100)
           + intdiv($gy2 + 399, 400)
           - 80
           + $gd
           + $g[$gm - 1];

        $jy += 33 * intdiv($d, 12053);
        $d %= 12053;

        $jy += 4 * intdiv($d, 1461);
        $d %= 1461;

        if ($d > 365) {
            $jy += intdiv($d - 1, 365);
            $d = ($d - 1) % 365;
        }

        $jm = ($d < 186) ? 1 + intdiv($d, 31) : 7 + intdiv($d - 186, 30);
        $jd = 1 + (($d < 186) ? ($d % 31) : (($d - 186) % 30));

        $out = $jy . '/'
             . str_pad((string)$jm, 2, '0', STR_PAD_LEFT) . '/'
             . str_pad((string)$jd, 2, '0', STR_PAD_LEFT);

        if ($withTime) {
            $out .= ' — ' . date('H:i', $ts);
        }

        return fa_digits($out);
    }
}

if (!function_exists('jalali_to_gregorian')) {

    function jalali_to_gregorian(string $jDate): ?string
    {
        $jDate = trim(en_digits($jDate));
        if (!preg_match('/^(\d{4})[-\/\.](\d{1,2})[-\/\.](\d{1,2})$/', $jDate, $m)) {
            return null;
        }

        $jy = (int)$m[1];
        $jm = (int)$m[2];
        $jd = (int)$m[3];
        if ($jy < 1 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) {
            return null;
        }

        // Jalaali day count, converted to the Gregorian epoch.
        $jy += 1595;
        $days = -355668
            + (365 * $jy)
            + (intdiv($jy, 33) * 8)
            + intdiv(($jy % 33) + 3, 4)
            + $jd;

        $days += $jm < 7
            ? ($jm - 1) * 31
            : (($jm - 7) * 30) + 186;

        $gy = 400 * intdiv($days, 146097);
        $days %= 146097;

        if ($days > 36524) {
            $gy += 100 * intdiv(--$days, 36524);
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }

        $gy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $gy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        $monthDays = [
            31,
            (($gy % 4 === 0 && $gy % 100 !== 0) || $gy % 400 === 0) ? 29 : 28,
            31, 30, 31, 30, 31, 31, 30, 31, 30, 31,
        ];
        $gm = 0;
        while ($gm < 12 && $days >= $monthDays[$gm]) {
            $days -= $monthDays[$gm];
            $gm++;
        }
        if ($gm >= 12) {
            return null;
        }

        $gd = $days + 1;
        $gregorian = sprintf('%04d-%02d-%02d', $gy, $gm + 1, $gd);

        // Round-trip validation rejects impossible dates such as Esfand 30 in a non-leap year.
        $expectedJalali = sprintf('%04d/%02d/%02d', (int)$m[1], $jm, $jd);
        if (en_digits(to_jalali($gregorian)) !== $expectedJalali) {
            return null;
        }

        return $gregorian;
    }
}

if (!function_exists('jalali_input_to_gregorian')) {
    /**
     * Parse a user-entered Jalali date (optionally with time) to a DB-safe Gregorian value.
     * Gregorian ISO input remains accepted for bookmarked/older forms during migration.
     */
    function jalali_input_to_gregorian(string $input, bool $withTime = false): ?string
    {
        $input = trim(en_digits($input));
        if ($input === '') {
            return null;
        }

        $input = str_replace(['—', 'T'], ' ', $input);
        $input = preg_replace('/\s+/u', ' ', trim($input)) ?? trim($input);

        if ($withTime) {
            if (preg_match('/^(\d{4}[\/\.-]\d{1,2}[\/\.-]\d{1,2})\s+((?:[01]\d|2[0-3]):[0-5]\d)$/', $input, $m)) {
                $year = (int)substr($m[1], 0, 4);
                if ($year >= 1200 && $year <= 1599) {
                    $gregorian = jalali_to_gregorian($m[1]);
                    return $gregorian ? $gregorian . ' ' . $m[2] . ':00' : null;
                }
            }

            foreach (['!Y-m-d H:i', '!Y-m-d H:i:s'] as $format) {
                $date = DateTimeImmutable::createFromFormat($format, $input);
                if ($date && $date->format($format === '!Y-m-d H:i' ? 'Y-m-d H:i' : 'Y-m-d H:i:s') === $input) {
                    return $date->format('Y-m-d H:i:s');
                }
            }
            return null;
        }

        if (preg_match('/^(\d{4}[\/\.-]\d{1,2}[\/\.-]\d{1,2})$/', $input, $m)) {
            $year = (int)substr($m[1], 0, 4);
            if ($year >= 1200 && $year <= 1599) {
                return jalali_to_gregorian($m[1]);
            }
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input);
        if (!$date || $date->format('Y-m-d') !== $input) {
            return null;
        }
        return $date->format('Y-m-d');
    }
}

if (!function_exists('jalali_input_value')) {
    function jalali_input_value(?string $mysqlDate, bool $withTime = false): string
    {
        if (!$mysqlDate || $mysqlDate === '0000-00-00' || $mysqlDate === '0000-00-00 00:00:00') {
            return '';
        }
        return str_replace(' — ', ' ', to_jalali($mysqlDate, $withTime));
    }
}

if (!function_exists('jalali_today')) {
    function jalali_today(): string
    {
        return to_jalali(date('Y-m-d H:i:s'));
    }
}
