# ممیزی مرحله ۴۲ — حذف selectorهای بدون مصرف در cart.css

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/cart.css` و `public/cart.php`

## یافته

مقایسه selectorهای cart.css با markup و JavaScript صفحه و فایل‌های مرتبط نشان داد چهار کلاس دیگر در نسخه فعلی صفحه هیچ مصرفی ندارند:

- `.addr-change-details` (در گروه‌های مشترک با `.addr-new-details` و در ruleهای مستقل)
- `.summary-note`
- `.checkout-disclaimer`
- `.addr-list-mini`

در این بررسی کل JavaScriptهای عمومی و view کنترل سبد خرید نیز برای این کلاس‌ها بررسی شدند؛ ارجاع فعالی یافت نشد.

## اصلاح

- حذف ۸ rule که فقط کلاس‌های بدون مصرف را هدف می‌گرفتند.
- حذف چهار شاخه selector مربوط به `.addr-change-details` از ruleهای گروهی.
- حفظ تمام شاخه‌های فعال `.addr-new-details` و اجزای فعلی summary، payment و address picker.

## کنترل کیفیت

تست `tests/cart-css-class-usage-contract-check.php` نبود کلاس‌های legacy و باقی‌ماندن اجزای فعال سبد خرید را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ PHP، JavaScript، API، آدرس انتخاب‌شده، checkout یا محاسبه سفارش تغییر نکرده است. فقط CSS کلاس‌هایی که در markup و اسکریپت‌های مرتبط مصرف نداشتند حذف شدند.

## محدودیت

این بررسی بر runtime markup و JSهای فعلی cart استوار است؛ تست بصری مرورگر واقعی همچنان در مرحله QA لازم است.
