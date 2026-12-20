# ممیزی مرحله ۶۳ — حذف اولویت‌های اجباری و pseudo-element خاموش فوتر

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: core.css، home.css و ترتیب بارگذاری footer

## یافته

- قواعد .r6-footer، .r6-footer .container و .r6-footer-box از !important استفاده می‌کردند، در حالی که selectorهای scoped آن‌ها specificity بالاتری از قواعد عمومی دارند و در core مالکیت مشخص دارند.
- margin-top در breakpointهای 980px و 480px با همان selector پایه در media query تغییر می‌کند؛ ترتیب cascade برای override کافی است.
- pseudo-element .r6-footer-box::before در core با display:none!important خاموش شده بود و home.css همان display:none!important را دوباره تکرار می‌کرد؛ هیچ صفحه‌ای آن را نمایش نمی‌داد.

## اصلاح

- حذف !important از margin/padding ریشه فوتر، اندازه و spacing کانتینر و margin/box-shadow جعبه فوتر.
- حفظ مقادیر صفر و full-width دقیق.
- حفظ margin-top موبایل 40px و 30px.
- حذف pseudo-element خاموش از core و duplicate override آن از home.css.

## کنترل کیفیت

تست tests/footer-root-cascade-contract-check.php مقادیر computed مورد انتظار، responsive spacing، نبود pseudo-element خاموش، ترتیب بارگذاری و markup فوتر را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ محتوای فوتر، لینک، شماره تماس، ساختار HTML، SEO، PHP یا JavaScript تغییر نکرده است. فقط !importantهای غیرضروری و pseudo-elementی که در تمام مسیرها خاموش بود حذف شده‌اند.
