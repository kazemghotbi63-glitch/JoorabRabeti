# ممیزی مرحله ۴۹ — حذف selectorهای بدون مصرف از search-premium.css

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: public/assets/css/search-premium.css، markup کاتالوگ و search-autocomplete.css

## یافته

دو شاخه selector در CSS جستجوی کاتالوگ مصرف فعلی نداشتند:

1. .rp-chip-count و حالت فعال آن در markup چیپ‌های فعلی، JavaScript جستجو یا autocomplete ساخته نمی‌شوند؛ چیپ‌های فعلی فقط نام دسته را نشان می‌دهند.
2. .rp-subcats-row با markup واقعی هم‌نام نبود؛ صفحه از .prod-subcats-row استفاده می‌کند. فایل search-autocomplete.css از قبل selector دقیق و scoped body.is-products-page .prod-subcats-row را برای قرار گرفتن زیر autocomplete تعریف کرده است.

## اصلاح

- حذف دو rule مربوط به شمارنده چیپ که در UI فعلی وجود ندارد.
- حذف شاخه اشتباه .rp-subcats-row از گروه stacking؛ .rp-search-cats و .prod-grid حفظ شدند.
- حفظ z-index کانتینر جستجو، لایه autocomplete، حالت active چیپ‌ها و تمام breakpointها.
- هیچ markup، JavaScript، API جستجو یا رفتار فیلتر تغییر نکرد.

## کنترل کیفیت

تست tests/search-premium-css-class-contract-check.php نبود کلاس‌های بلااستفاده، تطابق selector ردیف زیر‌دسته با markup واقعی، ترتیب بارگذاری CSS و قرارداد لایه‌بندی autocomplete را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

فقط CSSهای بدون مصرف حذف شده‌اند. ردیف زیر‌دسته‌ها همچنان با selector اختصاصی موجود در search-autocomplete.css در لایه پایین‌تر از autocomplete باقی می‌ماند.

## محدودیت

این تست قرارداد ساختاری و stacking را بررسی می‌کند؛ مشاهده واقعی dropdown در مرورگر و آزمون تعامل با صفحه‌کلید در این محیط انجام نشده است.
