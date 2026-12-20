# ممیزی مرحله ۶۲ — حذف استایل‌های قدیمی و هم‌پوشان تماس فوتر

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: core.css، footer-contact.css و markup فوتر

## یافته

فوتر فعلی از کامپوننت‌های rbt-footer-contact-* استفاده می‌کند. در عین حال core.css هنوز استایل‌های قدیمی r6-footer-contact-item، icon، body و num را نگه داشته بود که در markup فعلی هیچ مصرف‌کننده‌ای ندارند.

همچنین wrapper دارای هر دو کلاس r6-footer-contact و rbt-footer-contact-grid است. فایل footer-contact.css بعد از core بارگذاری می‌شود و مالک display، grid-template-columns و gap است؛ بنابراین همین declarationها در core تکراری و بی‌اثر بودند.

## اصلاح

- حفظ padding و border-bottom wrapper در core.
- حذف display/grid-template/gap تکراری از قاعده پایه wrapper.
- حفظ padding موبایل 20px 0 و حذف grid-template/gap تکراری از breakpoint.
- حذف ruleهای بلااستفاده r6-footer-contact-item، hover، icon، body، body small، body span و num.
- حذف overrideهای موبایل برای item/icon قدیمی.
- حفظ فایل footer-contact.css به‌عنوان مالک grid، کارت‌ها، آیکون‌ها، متن، شماره‌ها و breakpoint 575px.

## کنترل کیفیت

تست tests/footer-contact-module-contract-check.php مالکیت grid در فایل اختصاصی، باقی‌ماندن spacing/separator wrapper، نبود selectorهای legacy، تعداد سه کارت تماس و ترتیب بارگذاری را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ نشانی، شماره تلفن، لینک تماس، markup، PHP، JavaScript یا داده تجاری تغییر نکرده است. فقط CSSهای بدون مصرف و declarationهای مغلوب حذف شده‌اند.
