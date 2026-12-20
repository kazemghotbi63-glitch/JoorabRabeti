# ممیزی مرحله ۱۵ — گسترش پالت خنثی مشترک مدیریت

تاریخ: ۲۰ دسامبر ۲۰۲۶

## دامنه

پالت خنثی مرکزی `--rbt-admin-neutral-*` که در مرحله قبل ایجاد شده بود، به سایر ماژول‌های پنل مدیریت گسترش یافت. مقادیر literal دقیقاً با مقدار قبلی برابرند؛ هیچ تغییر تم یا بازطراحی بصری انجام نشده است.

## فایل‌های جدید اصلاح‌شده

`admin-accounting-creditors.css`, `admin-accounting-journals.css`, `admin-analytics.css`, `admin-announcements.css`, `admin-banners.css`, `admin-brand-pages.css`, `admin-brand-settings.css`, `admin-custom-order-settings.css`, `admin-customers.css`, `admin-e2e-integrity-audit.css`, `admin-financial-statements.css`, `admin-magazine.css`, `admin-order-detail.css`, `admin-product-brands.css`, `admin-product-featured.css`, `admin-refund-workflow.css`, `admin-security-readiness.css`, `admin-shipments.css`, `admin-shipping-settings.css`, `admin-stock-adjust.css`, `admin-stock-in.css`, `admin-tax-reconciliation.css`, `admin-users.css`.

به‌همراه هشت فایل مرحله قبل، مجموعاً ۳۱ فایل CSS مدیریت از توکن‌های خنثی مشترک استفاده می‌کنند. `admin-login.css` به‌دلیل پالت مستقل ورود مدیریت عمداً از این migration خارج است.

## مقادیر منتقل‌شده

رنگ‌های تکراری سفید، متن اصلی/کم‌رنگ، پس‌زمینه‌های خنثی، سطوح پنل و حاشیه‌ها به توکن‌های مرکزی زیر متصل شدند:

`--rbt-admin-neutral-white`, `--rbt-admin-neutral-ink`, `--rbt-admin-neutral-text`, `--rbt-admin-neutral-muted`, `--rbt-admin-neutral-muted-soft`, `--rbt-admin-neutral-border`, `--rbt-admin-neutral-border-strong`, `--rbt-admin-neutral-page`, `--rbt-admin-neutral-surface-soft`, `--rbt-admin-neutral-panel`, `--rbt-admin-neutral-border-subtle`, `--rbt-admin-neutral-border-muted`, `--rbt-admin-neutral-text-muted`, `--rbt-admin-neutral-placeholder`.

## اعتبارسنجی ساختاری

- تمام ۲۳ فایل جدید بررسی شدند؛ در آن‌ها literalهای منتقل‌شده باقی نمانده و ارجاع به توکن مرکزی وجود دارد.
- تست `tests/css-design-token-contract-check.php` به ۳۱ فایل توسعه یافت و وجود توکن مشترک و حذف literalهای منتقل‌شده را برای هر فایل الزام می‌کند.
- هیچ منطق PHP، JavaScript، سفارش، پرداخت یا داده‌ای تغییر نکرده است.
- CI پس از ایجاد PR اجرا خواهد شد.

## محدودیت

این migration فقط مقادیر رنگ یکسان را جایگزین می‌کند و ظاهر نهایی را تغییر نمی‌دهد. تست بصری مرورگر و Lighthouse اجرا نشده‌اند.
