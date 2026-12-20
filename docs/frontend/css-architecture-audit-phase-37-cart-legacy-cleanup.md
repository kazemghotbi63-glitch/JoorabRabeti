# ممیزی مرحله ۳۷ — حذف CSSهای قدیمی و متغیرهای تعریف‌نشده سبد خرید

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/cart.css` و markup فعلی `public/cart.php`

## یافته

نسخه فعلی صفحه از ساختار `cart-merged-container`، `cart-merged-main`، `cart-merged-sidebar` و `summary-row` استفاده می‌کند. تعدادی selector متعلق به ساختار قدیمی cart در CSS باقی مانده بود اما در markup و اسکریپت همین صفحه استفاده نمی‌شد:

- `.cart-list`
- `.cart-summary` و خانواده `.cart-summary-row`
- `.cart-checkout-btn`
- `.cart-continue`

همچنین سه declaration قدیمی به متغیرهای تعریف‌نشده `--r2`، `--cta-d` و `--no` ارجاع می‌دادند. در selectorهای قیمت و هشدار، رنگ متن در قواعد بعدی تعیین شده بود؛ در دکمه حذف نیز رنگ با token موجود `--cart-danger` جایگزین شد.

## اصلاح

- حذف ۱۲ rule متعلق به selectorهای legacy بدون استفاده در صفحه فعلی.
- حذف سه declaration نامعتبر متکی به متغیرهای تعریف‌نشده.
- جایگزینی رنگ دکمه حذف با token مرکزی `--cart-danger`.
- حفظ tokenهای فعال cart که در `design-tokens.css` تعریف شده‌اند.
- حفظ markup و کلاس‌های فعلی، به‌خصوص خلاصه سفارش، هشدار موجودی و کنترل تعداد.

## کنترل کیفیت

تست `tests/cart-css-legacy-selector-contract-check.php` حذف selectorهای قدیمی، نبود سه متغیر تعریف‌نشده و باقی‌ماندن tokenها و اجزای فعال را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ PHP، JavaScript، API یا منطق سفارش تغییر نکرده است. فقط CSSهای بدون مصرف در صفحه فعلی و declarationهای نامعتبر قدیمی حذف شدند.

## محدودیت

این بررسی بر markup و اسکریپت موجود در `cart.php` و stylesheetهای بارگذاری‌شده متکی است؛ تست بصری مرورگر واقعی همچنان در مرحله QA لازم است.
