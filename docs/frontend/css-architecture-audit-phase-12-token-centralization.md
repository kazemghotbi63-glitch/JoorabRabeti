# ممیزی مرحله ۱۲ — انتقال توکن‌های ماژولی به مرجع مرکزی

تاریخ: ۲۰ دسامبر ۲۰۲۶  
شاخه مبنا: `main`  
دامنه: فایل‌های CSS با بلوک `:root` و مالکیت متغیرهای سراسری

## هدف

پس از انتقال root tokenهای legacy از `core.css` و `core.min.css`، ممیزی کل ۸۲ فایل CSS نشان داد چند ماژول دیگر هنوز بلوک `:root` مستقل داشتند. این مرحله بلوک‌های صفحه‌ای را به فایل مرکزی توکن منتقل می‌کند و aliasهای مصرف‌شده را برای سازگاری حفظ می‌کند.

## فایل‌های اصلاح‌شده

- `design-tokens.css`: مرجع واحد متغیرهای سراسری و aliasهای سازگاری.
- `home.css` و `storefront-elite.css`: انتقال aliasهای صفحه اصلی و توکن‌های focus/card به design tokens.
- `admin.css`: انتقال aliasهای prefixed به design tokens؛ aliasهای عمومی legacy مانند `--muted` و `--card-border` در دامنه `.admin-body` نگه داشته شدند تا روی صفحات فروشگاه اثر نگذارند.
- `cart.css`: انتقال `--cart-*`.
- `categories-premium.css`: انتقال `--rp-*`.
- `custom-order.css`: انتقال `--co-*`.
- `invoice-print.css`: انتقال توکن‌ها به نام‌های ایزوله `--invoice-print-*` و حذف وابستگی به نام‌های عمومی متعارض `--ink`، `--muted`، `--line`، `--soft`، `--accent`، `--success`، `--warning` و `--danger`.
- `product-page.css`: انتقال `--pd-*`؛ قواعد مختص صفحه `color-scheme` و `font-family` به `.pd-page-body` منتقل شدند تا global نشوند.
- `typography.css`: انتقال `--rbt-font-family` به design tokens؛ تعریف‌های `@font-face` در فایل تایپوگرافی باقی ماندند.

## کنترل‌های ساختاری

در نسخه شاخه پس از تغییرات:
- `design-tokens.css`: یک بلوک `:root`.
- فایل‌های ماژولی اصلاح‌شده: بدون بلوک `:root`.
- تعداد تعریف‌های custom property در design tokens: ۴۲۲.
- نام متغیرهای تکراری در design tokens: صفر.
- ارجاع‌های invoice print به نام‌های عمومی قدیمی: صفر.

تست `tests/css-design-token-contract-check.php` گسترش یافت تا تمام فایل‌های `public/assets/css/*.css` را بررسی کند و وجود بلوک root را فقط در design tokens مجاز بداند. همچنین تکرار نام متغیرها در فایل توکن را رد می‌کند و انتقال aliasهای homepage را کنترل می‌کند.

## ملاحظات سازگاری

- هیچ selector یا declaration ظاهری از ماژول‌ها حذف نشده است؛ فقط مالکیت custom propertyها منتقل شده است.
- aliasهای قدیمی حفظ شده‌اند تا مصرف‌کنندگان فعلی تغییر نکنند.
- aliasهای عمومی پنل مدیریت به `.admin-body` محدود شده‌اند تا scope قبلی admin-only حفظ شود.
- توکن‌های invoice print نام‌گذاری اختصاصی دارند تا با توکن‌های سراسری فروشگاه تداخل نکنند.
- مقادیر runtime مانند `--pd-zoom-x`، `--pd-zoom-y`، `--admin-scroll-lock-top` و `--invoice-recommendation-color` همچنان runtime باقی می‌مانند و نباید به مقدار ثابت تبدیل شوند.

## اعتبارسنجی

در این مرحله، ساختار فایل‌ها، تعداد بلوک‌های root، تکرار تعریف متغیرها و نام‌های ارجاعی با خواندن فایل‌های GitHub بررسی شدند. نتیجه CI و اجرای تست قرارداد پس از ایجاد PR ثبت خواهد شد. تست بصری مرورگر، XAMPP و Lighthouse هنوز اجرا نشده‌اند و در این گزارش موفق اعلام نمی‌شوند.
