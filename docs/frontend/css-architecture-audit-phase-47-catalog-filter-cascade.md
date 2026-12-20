# ممیزی مرحله ۴۷ — حذف declaration تکراری از فیلترهای کاتالوگ

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/catalog-filters.css` و قرارداد markup در `public/products.php`

## یافته

قاعده پایه `.catalog-facet>summary` مقدار `min-height:40px` را تعیین می‌کند. در breakpoint حداکثر ۶۸۰px همین مقدار بدون تغییر دوباره تعریف شده بود؛ در نتیجه declaration موبایل هیچ تغییری در خروجی computed ایجاد نمی‌کرد.

## اصلاح

- حذف فقط `min-height:40px` تکراری از قاعده موبایل.
- حفظ `width:100%`، `padding:7px 9px` و `font-size:.78rem` اختصاصی موبایل.
- حفظ موقعیت پنل، max-height، overflow، سایه، چینش برند/رنگ و سایر قواعد فیلترها.
- عدم تغییر markup، JavaScript، پارامترهای GET، فیلترهای دیتابیس یا منطق مرتب‌سازی.

## کنترل کیفیت

تست `tests/catalog-filter-cascade-contract-check.php` مالکیت min-height در قاعده پایه، مقادیر اختصاصی موبایل، بارگذاری stylesheet، وجود markup فیلترها و رفتار بستن پنل با کلیک بیرون/Escape را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## محدودیت

این مرحله فقط یک declaration کاملاً تکراری و بی‌اثر را حذف می‌کند. آزمون بصری مرورگر واقعی و تست end-to-end فیلترها در این محیط اجرا نشده‌اند.
