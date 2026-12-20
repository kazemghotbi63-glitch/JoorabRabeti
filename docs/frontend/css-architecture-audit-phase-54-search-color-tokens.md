# ممیزی مرحله ۵۴ — متمرکزسازی رنگ‌های تکراری جستجوی پریمیوم

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: design-tokens.css و search-premium.css

## یافته

در ماژول جستجوی پریمیوم، چند رنگ دقیقاً تکرارشونده در shadow، border، hover، حالت active و متن وجود داشتند. بخشی از این مقادیر token مرکزی معادل داشتند و بخشی مختص این ماژول بودند.

## اصلاح

- تعریف tokenهای معنایی search برای رنگ‌های تکراری highlight، inset shadow، brand soft/border/emphasis، hover/focus/active shadow، shimmer و muted text.
- استفاده از token موجود --rbt-color-border-soft برای چهار مصرف رنگ rgba(107,74,47,.06).
- استفاده از --rbt-color-on-dark برای سه متن سفید و --rbt-color-surface برای سطح سفید چیپ.
- حفظ دقیق مقدار تمام رنگ‌ها؛ هیچ رنگ یا opacity تغییر نکرد.

## کنترل کیفیت

تست tests/search-premium-semantic-color-token-contract-check.php تعریف یکتای tokenها، تعداد مصرف‌کننده‌های هر token، نبود مقادیر خام مهاجرت‌داده‌شده، استفاده از tokenهای موجود و ترتیب بارگذاری را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

رنگ‌های تک‌مصرف، gradientها، shadow geometry، transitionها، breakpointها، markup و JavaScript دست‌نخورده باقی مانده‌اند.
