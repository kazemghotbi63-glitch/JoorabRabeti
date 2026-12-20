# ممیزی مرحله ۶۰ — حذف !importantهای responsive هدر

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: public/assets/css/header-search.css، core.css و ترتیب بارگذاری CSS

## یافته

پس از بررسی ترتیب بارگذاری و selectorهای صفحه‌ای، ۸ !important باقی‌مانده در header-search.css غیرضروری تشخیص داده شدند:
- display، height و padding چیدمان موبایل .header-inner؛
- padding-inline در عرض 380px؛
- transition:none در reduced-motion؛
- مخفی‌سازی جستجوی هدر در صفحه محصولات؛
- grid-template-areas اختصاصی صفحه محصولات؛
- مخفی‌سازی hamburger در دسکتاپ.

## اصلاح

- حذف هر ۸ !important و حفظ دقیق declaration/valueها.
- حفظ specificity بالاتر body.is-products-page برای حالت صفحه محصولات.
- حفظ ترتیب بارگذاری core قبل از header-search.
- بررسی فایل‌های page-specific و shared که بعد از header-search بارگذاری می‌شوند؛ هیچ‌کدام .header-inner را دوباره تعریف نمی‌کنند.

## کنترل کیفیت

تست tests/header-responsive-specificity-contract-check.php نبود !important، layout موبایل، حالت products، hamburger دسکتاپ، reduced motion، ترتیب بارگذاری و نبود override متأخر .header-inner را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ markup، JavaScript، مسیر جستجو، فرم، navigation یا breakpointی تغییر نکرده است. فقط اولویت‌های اجباری با cascade و specificity صحیح جایگزین شدند.
