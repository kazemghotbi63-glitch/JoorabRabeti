# ممیزی مرحله ۳۶ — کاهش !important در cart.css بر اساس cascade واقعی

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/cart.css` و قواعد عمومی quantity stepper در `core.css`

## یافته

`cart.css` در نسخه مبنا ۱۴۷ علامت `!important` داشت. CSS اختصاصی سبد خرید پس از `core.css` بارگذاری می‌شود و در فایل‌های عمومی دیگر selector اختصاصی برای اجزای cart وجود نداشت. استثنای واقعی، قواعد عمومی quantity stepper در `core.css` بود که برای `.stepper`، `.stepper .step` و `.stepper .step-input` از `!important` استفاده می‌کنند.

## اصلاح

- حذف ۱۳۹ علامت `!important` از قواعد اختصاصی cart که با ترتیب بارگذاری و specificity عادی برنده می‌شوند.
- حفظ ۸ override ضروری در دو selector:
  - `.cart-item-side .stepper`: display، justify-content و width.
  - `.cart-item-side .step-num, .cart-item-side .step-input`: width، height، padding، border و font-size.
- سایر مقادیر، selectorها، breakpointها و ترتیب قواعد بدون تغییر باقی ماندند.

## کنترل کیفیت

تست `tests/cart-css-important-contract-check.php` تعداد و محل overrideهای باقی‌مانده و حضور قواعد اصلی layout موبایل را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ PHP، JavaScript، API، محاسبه قیمت، تخفیف، موجودی، آدرس یا جریان ثبت سفارش تغییر نکرده است. این مرحله فقط اولویت cascade را در CSS اختصاصی cart ساده کرده است.

## محدودیت

آزمون ساختاری CI جایگزین تست بصری واقعی در مرورگر نیست؛ کنترل ظاهری در عرض‌های موبایل و دسکتاپ باید در مرحله QA مرورگر انجام شود.
