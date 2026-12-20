# ممیزی مرحله ۴۶ — حذف CSS کارت‌های محصول بدون مصرف از product-cart.css

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: `public/assets/css/product-cart.css` و `public/product.php`

## یافته

صفحه جزئیات محصول از کارت‌های توصیه‌شده `rabeti-rec-card` و کنترل‌های `rabeti-cart` استفاده می‌کند. در مقابل، مجموعه قواعد `.prod-card` برای قیمت نهایی/پایه، badge داخل سبد و تثبیت ارتفاع price box متعلق به product listing بود و در markup یا JavaScript صفحه جزئیات مصرف نمی‌شد.

## اصلاح

- حذف ۱۰ rule وابسته به `.prod-card`، `.prod-price-now` و `.in-cart-badge`.
- حذف دو comment قدیمی مربوط به product listing.
- حفظ کنترل افزودن/کاهش تعداد، حالت busy، دکمه حذف و CTA مشاهده محصول مرتبط.

## کنترل کیفیت

تست `tests/product-cart-css-class-usage-contract-check.php` نبود selectorهای legacy و باقی‌ماندن کنترل‌های فعلی product detail و recommendation را کنترل می‌کند. تست به workflow CSS افزوده شد.

## حفظ رفتار

هیچ PHP، JavaScript، API یا منطق سبد خرید تغییر نکرده است. فقط CSSهای مربوط به product listing که در صفحه جزئیات بارگذاری‌شده مصرف نداشتند حذف شدند.

## محدودیت

این بررسی بر صفحه جزئیات محصول و اسکریپت‌های مرتبط استوار است؛ CSS کارت‌های product listing در stylesheet اختصاصی listing بررسی خواهد شد.
