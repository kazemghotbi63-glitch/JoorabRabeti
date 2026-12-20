# ممیزی مرحله ۱۳ — متمرکزسازی پالت خنثی پنل مدیریت

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: پوسته مدیریت و ماژول‌های پرتکرار

## هدف

پس از متمرکزسازی توکن‌های صفحه‌ای، مقایسه چند ماژول مدیریت نشان داد مقادیر خنثی مشترک مانند سفید، متن اصلی، متن کم‌رنگ، حاشیه و سطح پس‌زمینه در چندین فایل تکرار شده‌اند. این مرحله همان مقادیر را بدون تغییر رنگ نهایی به توکن‌های مشترک منتقل می‌کند.

## توکن‌های مرکزی افزوده‌شده

- سفید: `--rbt-admin-neutral-white`
- متن تیره: `--rbt-admin-neutral-ink`
- متن اصلی: `--rbt-admin-neutral-text`
- متن کم‌رنگ: `--rbt-admin-neutral-muted`
- متن کم‌رنگ‌تر: `--rbt-admin-neutral-muted-soft`
- حاشیه: `--rbt-admin-neutral-border`
- حاشیه قوی: `--rbt-admin-neutral-border-strong`
- پس‌زمینه صفحه: `--rbt-admin-neutral-page`
- سطح نرم: `--rbt-admin-neutral-surface-soft`
- سطح پنل: `--rbt-admin-neutral-panel`
- حاشیه ظریف: `--rbt-admin-neutral-border-subtle`
- حاشیه کم‌رنگ: `--rbt-admin-neutral-border-muted`
- متن ثانویه: `--rbt-admin-neutral-text-muted`
- placeholder: `--rbt-admin-neutral-placeholder`

## فایل‌های مصرف‌کننده

`admin.css`, `admin-orders.css`, `admin-shipping.css`, `admin-utilities.css`, `admin-products.css`, `admin-product-form.css`, `admin-stories-page.css`, `admin-categories.css`.

مقادیر literal متناظر در این فایل‌ها به `var(--rbt-admin-neutral-*)` تبدیل شدند. مقادیر توکن‌ها دقیقاً با رنگ‌های قبلی برابرند؛ این مرحله تغییر تم یا بازطراحی رنگی انجام نمی‌دهد.

## کنترل‌های کیفیت

- تعداد تعریف‌های design tokens پس از افزودن پالت: ۴۳۶.
- تعریف تکراری در design tokens: صفر.
- بلوک `:root` خارج از design tokens: صفر طبق ممیزی ساختاری مرحله قبل.
- فایل‌های اصلاح‌شده فاقد literalهای خنثی منتقل‌شده هستند.
- تست قرارداد گسترش یافت تا هر هشت فایل مصرف‌کننده را بررسی کند و وجود توکن مشترک و حذف literalهای منتقل‌شده را الزام کند.

## محدودیت

این تغییر فقط مقادیر تکراری یکسان را متمرکز می‌کند و ظاهر یا معنای رنگی صفحات را بازطراحی نمی‌کند. تست مرورگر واقعی و Lighthouse در محیط فعلی اجرا نشده‌اند.
