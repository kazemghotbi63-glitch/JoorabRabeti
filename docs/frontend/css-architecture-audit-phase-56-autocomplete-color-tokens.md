# ممیزی مرحله ۵۶ — متمرکزسازی رنگ‌های autocomplete

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: design-tokens.css و search-autocomplete.css

## یافته

دو رنگ دقیقاً تکرارشونده در پیشنهادهای زنده جستجو وجود داشت:
- #9a8052 برای heading گروه نتایج و badge نوع نتیجه.
- #3b2b20 برای عنوان پیشنهاد و متن برجسته‌شده داخل mark.

این دو رنگ token مرکزی معادل نداشتند.

## اصلاح

- افزودن --rbt-search-autocomplete-color-accent با مقدار دقیق #9a8052.
- افزودن --rbt-search-autocomplete-color-text با مقدار دقیق #3b2b20.
- جایگزینی هر دو مصرف‌کننده هر رنگ با token متناظر.
- حفظ سایر رنگ‌های تک‌مصرف، backgroundها، borderها، shadowها و breakpointها.

## کنترل کیفیت

تست tests/search-autocomplete-semantic-color-token-contract-check.php تعریف یکتای tokenها، تعداد مصرف‌کننده‌ها، نبود رنگ خام مهاجرت‌داده‌شده، حفظ رنگ‌های تک‌مصرف و ترتیب بارگذاری design tokens را بررسی می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ JavaScript، markup، API، hidden state، stacking یا منطق پیشنهاد جستجو تغییر نکرده است. فقط رنگ‌های تکراری به tokenهای مرکزی منتقل شده‌اند.
