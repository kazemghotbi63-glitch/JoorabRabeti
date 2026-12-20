# ممیزی مرحله ۵۰ — حذف declarationهای responsive تکراری برند

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: public/assets/css/brand-landing.css و markup برند در public/products.php

## یافته

قاعده پایه .brand-landing-image ابعاد 142×177px و aspect-ratio برابر 142/177 را تعیین می‌کند. در breakpoint حداکثر 680px همین سه مقدار بدون تغییر دوباره تعریف شده بودند؛ تنها تغییر واقعی در موبایل، order برابر -1 برای قرارگیری تصویر قبل از متن بود.

## اصلاح

- حذف width، height و aspect-ratio تکراری از قاعده موبایل.
- حفظ order:-1 و تبدیل چیدمان hero به یک ستون.
- حفظ ابعاد تصویر، object-fit، border-radius و background در قاعده پایه.
- عدم تغییر markup، queryهای برند، داده‌های تصویر یا شرط بارگذاری CSS.

## کنترل کیفیت

تست tests/brand-landing-responsive-contract-check.php مالکیت ابعاد در قاعده پایه، نبود تکرار در breakpoint موبایل، تک‌ستونه شدن hero و شرط‌های رندر/بارگذاری صفحه برند را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ PHP، JavaScript، API، SEO metadata یا منطق برند تغییر نکرده است. فقط declarationهای تکراری و بی‌اثر حذف شده‌اند.

## محدودیت

این تست ساختاری است؛ مشاهده واقعی چیدمان برند در موبایل و دسکتاپ در مرورگر انجام نشده است.
