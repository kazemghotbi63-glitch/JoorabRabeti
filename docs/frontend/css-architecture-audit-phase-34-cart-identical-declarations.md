# ممیزی مرحله ۳۴ — حذف declarationهای یکسان در CSS سبد خرید

تاریخ: ۲۰ دسامبر ۲۰۲۶  
شاخه مبنا: `main`  
دامنه: `cart.css` و `smart-cart.css`

## یافته

پس از پاک‌سازی قواعد کاملاً superseded در مرحله ۱۹، هنوز declarationهای دقیقاً یکسان در ruleهای تکراری با همان selector و همان at-rule context وجود داشتند. این تکرارها با تفاوت breakpoint یا تفاوت اولویت اشتباه گرفته نشدند.

## اصلاح

- `cart.css`: حذف ۱۲ occurrence تکراری.
- `smart-cart.css`: حذف ۱۲ occurrence تکراری.
- مجموع: ۲۴ declaration تکراری حذف شد.

مبنای حذف، تطابق دقیق selector، context، نام property، مقدار و وضعیت `!important` بود. فقط occurrenceهای قبلی حذف شدند و آخرین occurrence باقی ماند. هیچ rule جابه‌جا یا بازنویسی نشد.

## حفظ رفتار

- قواعد breakpointهای متفاوت با هم مقایسه یا ادغام نشدند.
- shorthand و longhand معادل فرض نشدند.
- مقادیر fallback و اولویت‌های متفاوت حفظ شدند.
- PHP، JavaScript، API، محاسبات قیمت و منطق سفارش تغییر نکردند.
- loader مرکزی CSS همچنان نسخه فایل را با `filemtime` و `filesize` تولید می‌کند؛ شمارنده‌های query دستی در صفحه، نسخه نهایی را تعیین نمی‌کنند.

## کنترل کیفیت

ابزار `tools/cart-css-duplicate-declaration-audit.js` اضافه شد تا تکرار دقیق declaration در این دو فایل را با توجه به selector و context تشخیص دهد. اجرای آن به workflow معماری CSS افزوده شد.

## محدودیت

این مرحله فقط تکرارهای دقیق و اثبات‌شده را حذف می‌کند. بازآرایی ruleهای متفاوت، کاهش `!important` و یکپارچه‌سازی رنگ‌ها نیازمند بررسی جداگانه cascade و آزمون بصری مرورگر است.
