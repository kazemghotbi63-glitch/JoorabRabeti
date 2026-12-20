# ممیزی مرحله ۴۱ — ممیزی inline CSS در لایه PHP و JavaScript

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: فایل‌های runtime در `public/`، `views/` و JavaScriptهای `public/assets/js/`

## یافته

ممیزی صفحات cart و smart-cart نشان داد style attributeهای موجود فقط برای CSS custom propertyهای داده‌محور استفاده می‌شوند؛ مانند درصد پیشرفت، ترتیب reveal، رنگ swatch و رنگ‌های وضعیت. در اسکریپت‌های مرتبط نیز تغییرات style با `setProperty` و `removeProperty` روی custom propertyها انجام می‌شود، نه با دستکاری مستقیم ویژگی‌هایی مانند display، width یا margin.

ممیزی گسترده‌تر لایه PHP/JS همین الگو را تأیید کرد. یک استثنای معماری وجود دارد: `public/invoice-pdf.php` برای تولید سند PDF، CSS تولیدشده را داخل HTML خروجی قرار می‌دهد؛ این رفتار برای self-contained بودن سند PDF حفظ می‌شود.

## اصلاح

در این مرحله ظاهر صفحات تغییر نکرد. ابزار `tools/php-inline-style-audit.js` اضافه شد تا:
- style attributeهای دارای property عادی را رد کند.
- فقط custom propertyهای داده‌محور را در style attribute مجاز بداند.
- دستکاری مستقیم `element.style.property` و `cssText` را رد کند.
- فقط custom propertyها را در `setProperty/removeProperty` مجاز بداند.
- inline style block را فقط برای CSS تولیدشده PDF و فقط در فایل مجاز بپذیرد.

## کنترل کیفیت

این ابزار به workflow معماری CSS اضافه شده و در هر اجرا فایل‌های PHP داخل `public/` و `views/` و JavaScriptهای داخل `public/assets/js/` را بررسی می‌کند.

## حفظ رفتار

هیچ template، JavaScript، PDF، checkout یا business logic تغییر نکرده است. این مرحله یک guard معماری برای جلوگیری از بازگشت CSS پراکنده ایجاد می‌کند.

## محدودیت

CSSهای ایمیل و PDF در سرویس‌های backend خارج از محدوده view runtime این guard هستند؛ آن‌ها باید در ممیزی مستقل قالب‌های ایمیل/PDF بررسی شوند.
