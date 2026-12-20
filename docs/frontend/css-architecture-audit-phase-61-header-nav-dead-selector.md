# ممیزی مرحله ۶۱ — حذف selector خروج دسکتاپ بدون مصرف

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: public/assets/css/header-search.css و shared layout

## یافته

قاعده .r6-desktop-nav a.r6-desktop-logout و حالت hover آن در CSS وجود داشت، اما:
- markup ناوبری دسکتاپ هیچ عنصر با کلاس r6-desktop-logout ندارد.
- خروج حساب کاربر در markup واقعی با کلاس r6-header-logout در کامپوننت حساب قرار دارد.
- JavaScript جستجو نیز این کلاس را تولید نمی‌کند.
- selector واقعی خروج از قبل در header-refinements.css استایل دارد.

بنابراین rule قدیمی مربوط به خروج داخل desktop nav dead CSS بود.

## اصلاح

- حذف دو rule مربوط به .r6-desktop-logout.
- حفظ نمایش desktop nav، استایل عمومی لینک‌های آن و خروج واقعی حساب با .r6-header-logout.

## کنترل کیفیت

تست tests/header-nav-dead-selector-contract-check.php نبود کلاس بلااستفاده در CSS/markup/JS، حفظ desktop nav و استایل خروج واقعی حساب را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ لینک ناوبری، مسیر خروج، احراز هویت، markup یا JavaScript تغییر نکرده است. فقط CSS بدون مصرف حذف شده است.
