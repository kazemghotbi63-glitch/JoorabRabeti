# ممیزی مرحله ۵۵ — حذف !importantهای غیرضروری از autocomplete

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: public/assets/css/search-autocomplete.css، search-autocomplete.js و shared layout

## یافته

چهار declaration با !important در autocomplete وجود داشت:
- display:none برای حالت [hidden].
- z-index لایه autocomplete در صفحه محصولات.
- position و z-index چیپ‌ها در صفحه محصولات.

بررسی نشان داد:
1. JavaScript از property بومی panel.hidden برای باز و بسته کردن پنل استفاده می‌کند و CSS دیگری display پنل را تغییر نمی‌دهد؛ بنابراین rule اختصاصی [hidden] تکراری است.
2. selectorهای body.is-products-page .r6-search-autocomplete و body.is-products-page .rp-search-cats/.rp-chip نسبت به selectorهای عمومی specificity بالاتری دارند و در همان stylesheet بعد از قواعد پایه قرار گرفته‌اند؛ !important لازم نیست.

## اصلاح

- حذف rule اختصاصی .r6-search-autocomplete[hidden].
- حذف !important از z-index برابر 99999.
- حذف !important از position و z-index برابر 1 برای چیپ‌ها.
- حفظ z-index کانتینر جستجو برابر 1000 و z-index پایه autocomplete برابر 9999.

## کنترل کیفیت

تست tests/search-autocomplete-cascade-contract-check.php نبود !important، استفاده JavaScript از hidden، z-indexهای صفحه، body class و ترتیب بارگذاری stylesheetها را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ JavaScript، markup، API جستجو، ترتیب رویدادها، زمان‌بندی درخواست‌ها یا breakpointی تغییر نکرده است. فقط CSSهای redundant و priorityهای غیرضروری حذف شده‌اند.

## محدودیت

این تست قرارداد ساختاری و cascade را بررسی می‌کند؛ مشاهده dropdown در مرورگر واقعی و تست تعامل با صفحه‌کلید در این محیط انجام نشده است.
