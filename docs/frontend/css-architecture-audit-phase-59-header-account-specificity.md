# ممیزی مرحله ۵۹ — حذف !important از حساب کاربری هدر

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: public/assets/css/header-refinements.css و shared layout

## یافته

قاعده .r6-header-account برای display:inline-flex از !important استفاده می‌کرد، در حالی که:
- این selector کلاس اختصاصی و بدون رقیب مهم‌تر در لایه‌های قبلی دارد.
- header-refinements.css بعد از core و pageCss بارگذاری می‌شود.
- قواعد نام کاربری با selector .r6-header-account .header-account-name specificity بالاتری از قاعده عمومی موبایل core برای مخفی‌کردن نام دارند؛ بنابراین نمایش نام کاربر در این کامپوننت بدون !important حفظ می‌شود.

## اصلاح

- حذف !important از display:inline-flex در .r6-header-account.
- حفظ gap، alignment، white-space، نمایش نام کاربر و ابعاد logout در موبایل.

## کنترل کیفیت

تست tests/header-account-specificity-contract-check.php ترتیب بارگذاری stylesheet، markup واقعی حساب کاربر، specificity selector نام، ابعاد logout و نبود !important را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

هیچ markup، PHP، JavaScript، احراز هویت، logout endpoint یا داده حساب تغییر نکرده است.
