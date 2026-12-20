# ممیزی و پاک‌سازی استایل‌های inline — مرحله ۱۰

تاریخ: ۲۰ دسامبر ۲۰۲۶  
شاخه مبنا: `main` در revision `38c781bcdd1ce597f9e575da7dcabf1a4f5746ec`

## تغییر اجرایی

در `views/layouts/main.php` دو ویژگی ثابت `style="display:none;"` از badge سبد خرید حذف شدند و به attribute استاندارد `hidden` تبدیل شدند:

- `#cartBadge` در هدر عمومی
- `#cartBadgeBottom` در نوار ناوبری پایین موبایل

این تغییر با معماری موجود سازگار است:
- `public/assets/css/interaction-states.css` از قبل برای `#cartBadge[hidden]` و `#cartBadgeBottom[hidden]` قانون `display:none` دارد.
- `public/assets/js/app.js` از قبل وضعیت را با `el.hidden = !hasCount` مدیریت می‌کند.
- بنابراین CSS و JavaScript جدیدی لازم نشد و هیچ رفتار جدیدی به صفحه تحمیل نشد.
- badge صفحه جزئیات محصول نیز از قبل از `hidden` استفاده می‌کرد و بدون تغییر باقی ماند.

## نتیجه ممیزی فایل‌های صفحه‌ای PHP

در پیمایش فایل‌های عمومی و مدیریت، inlineهای باقی‌مانده عمدتاً داده‌های runtime هستند که به CSS custom property منتقل می‌شوند و نباید به مقادیر ثابت CSS تبدیل شوند:

| مسیر | داده پویا | دلیل حفظ |
|---|---|---|
| `public/account-profile.php` | `--profile-completion` | درصد تکمیل حساب |
| `public/cart.php` | `--free-shipping-progress` | درصد پیشرفت ارسال رایگان |
| `public/products.php` | `--catalog-swatch-color` | رنگ واقعی variant محصول |
| `public/smart-cart.php` | `--reveal-order` | ترتیب نمایشی گروه‌های پویا |
| `public/custom-invoice-print.php` | `--invoice-doc-color` | رنگ انتخاب‌شده برای سند |
| `public/invoice-print.php` | `--invoice-recommendation-color` | رنگ توصیه/وضعیت محاسبه‌شده |
| `public/admin/analytics.php` | `--sa-bar-width` | عرض نوار نمودار |
| `public/admin/integrity-audit.php` | `--audit-metric-color`, `--audit-severity-color` | رنگ بر اساس severity و داده گزارش |
| `public/admin/report-discounts.php` | `--group-badge-bg`, `--group-badge-border` | رنگ گروه تخفیف |
| `public/admin/report-ledger.php` | `--ledger-status-color` | رنگ وضعیت سطر دفتر |

`public/invoice-pdf.php` CSS مستقل `invoice-pdf.css` را در HTML موقت TCPDF قرار می‌دهد. این تگ style برای تحویل stylesheet به موتور PDF لازم است و منبع استایل همچنان فایل CSS مستقل است؛ تبدیل آن به link معمولی بدون اثبات پشتیبانی TCPDF، ریسک رندر PDF دارد.

در `public/preview-invoice.php` عبارت `data-style` ویژگی داده‌ای است و inline CSS محسوب نمی‌شود.

## JavaScript: مقادیر پویا

موارد `style.setProperty` شناسایی‌شده در فایل‌های JavaScript شامل مختصات pointer/zoom گالری، عرض محاسبه‌شده کارت carousel، پیشرفت داستان و موقعیت scroll lock هستند. این‌ها مقدار runtime هستند، نه قواعد ثابت presentation؛ نگهداری آن‌ها به‌عنوان custom property یا متغیر موقعیت برای حفظ رفتار تعاملی لازم است.

## اعتبارسنجی انجام‌شده

- فایل PHP و CSS/JS مرتبط از GitHub خوانده شدند.
- وجود selectorهای `[hidden]` در interaction-states.css تأیید شد.
- وجود setter مربوط به `el.hidden` در app.js تأیید شد.
- در نسخه اصلاح‌شده `views/layouts/main.php` تعداد ارجاع‌های `style="display:none;"` برای badgeها صفر است.
- منطق سبد خرید، API، محاسبه تعداد، سفارش و پرداخت تغییر نکرده است.

## محدودیت

این تغییر با بررسی کد و وابستگی‌های موجود انجام شد. تست PHP CLI، مرورگر واقعی و XAMPP در این محیط اجرا نشده‌اند؛ CI مربوط به PR باید قبل از ادغام بررسی شود.
