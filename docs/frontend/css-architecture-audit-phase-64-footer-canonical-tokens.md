# ممیزی مرحله ۶۴ — انتقال رنگ‌های فوتر به tokenهای canonical

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: design-tokens.css و بخش فوتر در core.css

## یافته

بخش فوتر core.css هنوز از aliasهای قدیمی --bg-alt، --text، --line-gold، --brand، --gold و --gold-light استفاده می‌کرد؛ design-tokens.css برای همه آن‌ها token canonical با همان مقدار دارد.

همچنین رنگ متن muted برابر #7a6244 در سه بخش توضیحات برند، لینک‌های فوتر و متن پایانی تکرار شده بود.

## اصلاح

- جایگزینی aliasهای قدیمی با --rbt-color-page-alt، --rbt-color-text، --rbt-color-border-gold، --rbt-color-brand، --rbt-color-gold و --rbt-color-gold-soft.
- افزودن --rbt-color-footer-muted با مقدار دقیق #7a6244 و استفاده در سه مصرف‌کننده.
- حفظ رنگ تک‌مصرف #8a6d2f و سایه rgba(201,169,97,0.6).

## کنترل کیفیت

تست tests/footer-canonical-color-token-contract-check.php تعداد مصرف‌کننده‌های tokenها، حذف aliasهای قدیمی از footer، مقدار دقیق token muted و ترتیب بارگذاری design tokens را بررسی می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ مقدار رنگی تغییر نکرده است. فقط نام‌گذاری مصرف‌کننده‌ها از alias قدیمی به token canonical منتقل شده است.
