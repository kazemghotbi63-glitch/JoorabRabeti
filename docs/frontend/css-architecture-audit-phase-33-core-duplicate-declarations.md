# ممیزی مرحله ۳۳ — حذف declarationهای تکراری در core.css

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/core.css`

## یافته و اصلاح

- `.container` در breakpoint حداکثر ۷۶۰px دوباره `padding-top:1px` را تعریف می‌کرد، در حالی که همین مقدار در قاعده پایه وجود داشت؛ فقط `padding-inline:1px` که واقعاً در موبایل تغییر می‌کند باقی ماند.
- `.prod-name` در breakpoint حداکثر ۴۸۰px دوباره `font-size:12px` را تعریف می‌کرد، در حالی که همین مقدار در breakpoint حداکثر ۷۶۰px اعمال شده بود؛ ارتفاع و حداقل ارتفاع اختصاصی موبایل حفظ شد و font-size تکراری حذف شد.

## کنترل کیفیت

تست `tests/core-duplicate-declarations-contract-check.php` یکتایی مالکیت این declarationها را کنترل می‌کند و به workflow معماری CSS افزوده شده است.

## حفظ رفتار

مقادیر نهایی محاسبه‌شده در breakpointها تغییر نمی‌کنند؛ فقط declarationهای تکراری حذف شده‌اند. هیچ PHP، HTML یا JavaScript تغییر نکرده است.
