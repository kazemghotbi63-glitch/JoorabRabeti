# ممیزی مرحله ۳۱ — حذف overrideهای بی‌اثر منوی موبایل از core.css

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/core.css`

## یافته

در breakpoint حداکثر ۷۶۰px یک بلوک قدیمی `.r6-drawer` موقعیت، عرض و فاصله‌های drawer را تعیین می‌کرد. اما markup واقعی layout برای drawer از `aside.r6-drawer#drawer` استفاده می‌کند و قواعد canonical بعدی با specificity بالاتر و `!important` مالک position، inset، width و max-width هستند. بنابراین آن بلوک قدیمی هیچ اثری بر drawer واقعی نداشت.

همچنین padding برابر ۸px برای `.r6-drawer .drawer-user-box` با قواعد canonical دارای `!important` در لایه drawer مغلوب بود. در همان breakpoint، padding عمودی/افقی لینک‌ها نیز توسط shorthand بعدی `padding: 14px 14px !important` بازنویسی می‌شد.

## اصلاح

- بلوک قدیمی موقعیت/عرض drawer حذف شد.
- padding بی‌اثر user box حذف شد.
- فقط paddingهای لینک که بعداً بازنویسی می‌شدند حذف شدند؛ `min-height: 39px` به‌عنوان رفتار موبایل حفظ شد.
- قواعد canonical drawer، حالت باز، overlay و breakpointهای 767.98px و 768px بدون تغییر باقی ماندند.

## کنترل کیفیت

تست `tests/core-drawer-cascade-contract-check.php` حذف overrideهای قدیمی و باقی‌ماندن مالکیت canonical drawer را کنترل می‌کند. تست به workflow معماری CSS اضافه شده است.

## محدودیت

این تغییر محدود به قواعدی است که با specificity و ترتیب cascade فعلی مغلوب‌اند. هیچ markup یا JavaScript منو تغییر نکرده است. آزمون بصری مرورگر واقعی در این محیط اجرا نشده است.
