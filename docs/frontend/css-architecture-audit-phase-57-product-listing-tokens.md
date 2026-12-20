# ممیزی مرحله ۵۷ — مهاجرت product-listing.css به tokenهای canonical

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: public/assets/css/product-listing.css

## یافته

استایل لینک چیپ زیر‌دسته از سطح سفید خام #fff استفاده می‌کرد. همچنین رنگ متن از alias قدیمی --teal-800 با fallback به --rbt-color-brand-strong استفاده می‌کرد؛ در حالی که design-tokens.css همیشه پیش از CSS صفحه بارگذاری شده و alias قدیمی نیز به همان token canonical اشاره می‌کند.

## اصلاح

- جایگزینی background:#fff با var(--rbt-color-surface).
- جایگزینی var(--teal-800,var(--rbt-color-brand-strong)) با var(--rbt-color-brand-strong).
- حفظ border، radius، spacing، typography، transition و اندازه تصویر.

## کنترل کیفیت

تست tests/product-listing-semantic-token-contract-check.php مصرف tokenهای canonical، حذف وابستگی به alias، حفظ markup کلاس‌های چیپ و ترتیب بارگذاری را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

مقادیر computed رنگ دقیقاً یکسان‌اند؛ هیچ markup، JavaScript، مسیر دسته‌بندی یا منطق محصول تغییر نکرده است.
