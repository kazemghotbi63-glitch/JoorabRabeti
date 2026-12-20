# ممیزی مرحله ۴۳ — اصلاح specificity در product-page.css

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/product-page.css` و CSS resetهای scoped

## یافته

قاعده پایه `body.pd-page-body a` و `body.pd-page-body button/input` specificity بالایی داشت و رنگ و اندازه تایپوگرافی کامپوننت‌های محصول را مجبور می‌کرد با `!important` بازنویسی شوند. در حالی که این فایل فقط روی صفحه جزئیات محصول بارگذاری می‌شود و component selectors اختصاصی همان صفحه باید بتوانند مقادیر خود را تعیین کنند.

## اصلاح

- کاهش specificity reset لینک و کنترل‌ها با `:where()`؛ مقدارهای inherited همچنان حفظ می‌شوند اما قواعد کامپوننت می‌توانند آن‌ها را override کنند.
- حذف ۲۱ مورد `!important` غیرضروری از رنگ‌ها، اندازه تایپوگرافی و ابعاد تصویر.
- حفظ ۶ مورد ضروری: سه حفاظت `[hidden]`، دو override برای بازنشانی zoom تصویر در موبایل و یک override برای `prefers-reduced-motion`.
- تمام رنگ‌ها، اندازه‌ها، breakpointها و مقادیر ظاهری بدون تغییر باقی ماندند.

## کنترل کیفیت

تست `tests/product-page-cascade-contract-check.php` specificity resetها، تعداد `!important`های باقی‌مانده، sizing تصویر و ترتیب بارگذاری CSS اختصاصی محصول را کنترل می‌کند. تست به workflow CSS افزوده شد.

## حفظ رفتار

هیچ PHP، JavaScript، API، قیمت‌گذاری، سبد خرید یا منطق سفارش تغییر نکرده است. فقط اولویت cascade اصلاح شده است.

## محدودیت

تست ساختاری CI جایگزین مشاهده واقعی صفحه در عرض‌های موبایل و دسکتاپ نیست؛ تست مرورگر در مرحله QA لازم است.
