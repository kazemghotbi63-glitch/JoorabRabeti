<?php

declare(strict_types=1);

/**
 * Builds safe, category-aware SEO defaults from the real category hierarchy.
 *
 * Admin-authored metadata always takes precedence. Generated copy only uses
 * the category labels and active product count already loaded by the catalog.
 */
final class CategorySeoService
{
    /**
     * @return array{label:string,title:string,description:string,intro:string}
     */
    public static function build(array $category, string $parentName, int $activeProductCount): array
    {
        $categoryName = self::normalize((string)($category['name'] ?? ''));
        $parentName = self::normalize($parentName);

        $categoryPart = self::removeSocksPrefix($categoryName);
        $parentPart = self::removeSocksPrefix($parentName);

        if (
            $parentPart !== ''
            && $categoryPart !== ''
            && !self::contains($categoryPart, $parentPart)
        ) {
            $categoryPart = trim($parentPart . ' ' . $categoryPart);
        }

        if ($categoryPart === '') {
            $categoryPart = 'محصولات';
        }

        $label = 'جوراب ' . $categoryPart;

        $generatedTitle = 'خرید عمده ' . $label . ' | مدل‌ها و قیمت | رابطی';
        if (self::length($generatedTitle) > 70) {
            $generatedTitle = 'خرید عمده ' . $label . ' | رابطی';
        }
        $generatedTitle = self::truncate($generatedTitle, 70);

        $generatedDescription = 'مشاهده ' . $label
            . ' در کاتالوگ تولیدی جوراب رابطی؛ بررسی کد، مشخصات و حداقل سفارش هر محصول و ثبت خرید عمده مستقیم از تولیدکننده.';
        $generatedDescription = self::truncate($generatedDescription, 160);

        $manualIntro = self::normalize((string)($category['seo_intro'] ?? ''));
        $generatedIntro = '';
        if ($activeProductCount > 0) {
            $count = self::toPersianDigits(number_format($activeProductCount));
            $generatedIntro = 'در این دسته‌بندی، ' . $label
                . ' موجود در کاتالوگ رابطی را مشاهده می‌کنید. در حال حاضر '
                . $count . ' محصول فعال از این گروه در دسترس است. '
                . 'برای انتخاب و ثبت سفارش عمده، کد محصول، مشخصات و حداقل تعداد سفارش درج‌شده در صفحه هر محصول را بررسی کنید. '
                . 'رابطی محصولات تولیدی خود را به‌صورت مستقیم و عمده عرضه می‌کند.';
        }

        $manualTitle = self::normalize((string)($category['meta_title'] ?? ''));
        $manualDescription = self::normalize((string)($category['meta_description'] ?? ''));

        return [
            'label' => $label,
            'title' => $manualTitle !== '' ? $manualTitle : $generatedTitle,
            'description' => $manualDescription !== '' ? $manualDescription : $generatedDescription,
            'intro' => $manualIntro !== '' ? $manualIntro : $generatedIntro,
        ];
    }

    private static function normalize(string $value): string
    {
        $value = trim($value);
        $normalized = preg_replace('/\s+/u', ' ', $value);
        return is_string($normalized) ? $normalized : $value;
    }

    private static function removeSocksPrefix(string $value): string
    {
        $value = self::normalize($value);
        $cleaned = preg_replace('/^جوراب(?:\s|\x{200c})*/u', '', $value);
        return is_string($cleaned) ? trim($cleaned) : $value;
    }

    private static function contains(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }

        if (function_exists('mb_stripos')) {
            return mb_stripos($haystack, $needle, 0, 'UTF-8') !== false;
        }

        return stripos($haystack, $needle) !== false;
    }

    private static function length(string $value): int
    {
        return function_exists('mb_strlen')
            ? mb_strlen($value, 'UTF-8')
            : strlen($value);
    }

    private static function truncate(string $value, int $maxLength): string
    {
        if (self::length($value) <= $maxLength) {
            return $value;
        }

        return function_exists('mb_substr')
            ? mb_substr($value, 0, $maxLength, 'UTF-8')
            : substr($value, 0, $maxLength);
    }

    private static function toPersianDigits(string $value): string
    {
        return strtr($value, [
            '0' => '۰',
            '1' => '۱',
            '2' => '۲',
            '3' => '۳',
            '4' => '۴',
            '5' => '۵',
            '6' => '۶',
            '7' => '۷',
            '8' => '۸',
            '9' => '۹',
        ]);
    }
}
