# ممیزی مرحله ۳۸ — حذف selectorهای بدون مصرف از smart-cart.css

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/smart-cart.css` و `public/smart-cart.php`

## یافته

CSS شامل کلاس‌هایی از نسخه قدیمی رابط دستیار خرید بود که در markup و JavaScript صفحه فعلی وجود نداشتند. ۱۴ کلاس legacy شناسایی شد؛ از جمله گروه‌بندی قدیمی، خلاصه بودجه قدیمی، چک‌باکس انتخاب قدیمی و intro قدیمی mode.

## اصلاح

- حذف ۴۹ rule که فقط کلاس‌های بدون مصرف را هدف می‌گرفتند.
- حذف پنج selector بدون مصرف از گروه‌های چندتایی، بدون حذف selectorهای فعال:
  - حفظ `.sc-engine-note` و `.sc-availability-note` و حذف فقط `.sc-budget-warning`.
  - حفظ انیمیشن بخش‌های فعال محصول و حذف فقط شاخه `.sc-product-select`.
- حفظ تمام کلاس‌های فعلی که در `smart-cart.php` یا JavaScript درون همان صفحه استفاده می‌شوند.

## کنترل کیفیت

تست `tests/smart-cart-css-class-contract-check.php` نبود کلاس‌های legacy و باقی‌ماندن اجزای فعلی hero، فرم تنظیم، دسته‌ها، محصولات، dock انتخاب و انیمیشن بازگشت را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ PHP، JavaScript، SmartCartPlanner، API، محاسبه بودجه، سهم دسته‌ها یا افزودن محصولات تغییر نکرده است. فقط CSSهای بدون مصرف حذف شده‌اند.

## محدودیت

مبنای تشخیص، کل فایل `smart-cart.php` شامل markup و JavaScript درون‌صفحه است. تست بصری مرورگر واقعی همچنان در مرحله QA لازم است.
