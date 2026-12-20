# ممیزی استایل‌های PHP — مرحله ۱۱

تاریخ بررسی: ۲۰ دسامبر ۲۰۲۶  
مخزن: `kazemghotbi63-glitch/JoorabRabeti`  
revision مبنا: `9a2925666613ca75a93b7c3e66dbed38c202543f`  
دامنه: تمام ۱۸۴ فایل PHP ثبت‌شده در درخت Git

## نتیجه کلی

تمام ۱۸۴ فایل PHP در شاخه مبنا از طریق blobهای GitHub بررسی شدند. تمرکز بررسی بر تگ‌های `<style>`، ویژگی‌های `style=` و الگوهای دست‌کاری مستقیم style بود. موارد پیدا شده بر اساس نقش‌شان دسته‌بندی شدند؛ صرف وجود کلمه `style` به‌معنای CSS نمایشی تلقی نشد.

## ۱. استایل‌های ایمیل — تغییر پس از revision ممیزی

در revision اولیه ممیزی (`9a2925666613ca75a93b7c3e66dbed38c202543f`)، هفت style attribute در `MailService.php` و شش مورد در `NotifyService.php` وجود داشت. در تغییرات بعدی ثبت‌شده روی `main`، این مقادیر از PHP خارج شدند:

- `public/assets/css/email-templates.css` منبع واحد CSS ایمیل است.
- `app/services/EmailTemplateStyle.php` فایل CSS محلی را با کنترل وجود و قابلیت خواندن بارگذاری می‌کند.
- `MailService.php` و `NotifyService.php` CSS را در تگ `<style>` سند ایمیل قرار می‌دهند؛ در نسخه فعلی هیچ style attribute در این دو فایل باقی نمانده است.

این روش از لینک خارجی و وابستگی شبکه در زمان ارسال جلوگیری می‌کند و CSS را در یک فایل نگه می‌دارد. بااین‌حال پشتیبانی style block بین کلاینت‌های ایمیل متفاوت است؛ آزمون Gmail، Outlook و کلاینت موبایل هنوز باید اجرا شود.

## ۲. مقادیر پویا در HTML — حفظ‌شده

موارد زیر داده runtime را به CSS منتقل می‌کنند؛ مقدارها از PHP محاسبه می‌شوند و خود ظاهر در stylesheet تعریف می‌شود:

| فایل | custom property | داده |
|---|---|---|
| `public/account-profile.php` | `--profile-completion` | درصد تکمیل پروفایل |
| `public/admin/analytics.php` | `--sa-bar-width` | عرض نوار نمودار |
| `public/admin/integrity-audit.php` | `--audit-metric-color`، `--audit-severity-color` | رنگ داده‌محور شاخص و شدت |
| `public/admin/report-discounts.php` | `--group-badge-bg`، `--group-badge-border` | رنگ گروه تخفیف |
| `public/admin/report-ledger.php` | `--ledger-status-color` | رنگ وضعیت دفتر |
| `public/cart.php` | `--free-shipping-progress` | درصد پیشرفت ارسال رایگان |
| `public/custom-invoice-print.php` | `--invoice-doc-color` | رنگ سند انتخاب‌شده |
| `public/invoice-print.php` | `--invoice-recommendation-color` | رنگ پیشنهاد محاسبه‌شده |
| `public/products.php` | `--catalog-swatch-color` | رنگ swatch محصول |
| `public/smart-cart.php` | `--reveal-order` | ترتیب انیمیشن ورود گروه |

این ۱۱ ویژگی inline ثابت نیستند؛ مقادیر داده‌ای‌اند. انتقال آن‌ها به کلاس‌های ثابت یا حذف‌شان رفتار و نمایش داده را مختل می‌کند. قرارداد صحیح، نگهداری declaration در CSS و ارسال مقدار runtime از PHP است.

## ۳. PDF و HTML تولیدشده

### PDF مسیر عمومی

`public/invoice-pdf.php` محتوای فایل `public/assets/css/invoice-pdf.css` را در HTML ساخته‌شده برای موتور PDF قرار می‌دهد. تگ style در سند نهایی به‌دلیل نیاز renderer باقی می‌ماند؛ منبع CSS فایل مستقل است.

### PDF سرویس فاکتور

پیش از اصلاح، `app/services/PdfStyle.php` کل stylesheet را به‌صورت رشته PHP نگهداری می‌کرد و `PdfService.php` برای لوگو نیز style ثابت inline داشت.

در PR شماره ۱۱:
- CSS به `public/assets/css/pdf-service-invoice.css` منتقل شد.
- `PdfStyle::get()` فایل محلی را با کنترل وجود و قابلیت خواندن بارگذاری می‌کند.
- style ثابت تصویر لوگو حذف و ابعاد آن به CSS منتقل شد.
- تگ style در HTML نهایی TCPDF حفظ شد تا موتور PDF همان CSS را دریافت کند.

## ۴. false positiveهای بررسی متنی

در `public/preview-invoice.php` متغیری با نام `$style` از `data-style` خوانده می‌شود. این یک ویژگی داده‌ای HTML است، نه ویژگی CSS `style=`.

## ۵. نتیجه صفحات وب

- در `views/layouts/main.php` و `views/layouts/admin.php` تگ داخلی style یا style attribute مشاهده نشد.
- پس از تغییرات بعدی main، `MailService.php` و `NotifyService.php` دیگر style attribute ندارند؛ هرکدام CSS را از `email-templates.css` در یک style block تعبیه می‌کنند.
- ویژگی‌های inline باقی‌مانده در صفحات وب عادی، مقادیر custom property داده‌محور جدول بالا هستند.
- استایل ثابت PDF از PHP خارج شد.
- inline CSS ایمیل‌ها به‌عنوان استثنای سازگاری مستند شد.

## ۶. موارد باز و کنترل‌های بعدی

1. تبدیل تدریجی custom propertyهای inline به قرارداد helper یا data attribute فقط در صورتی انجام شود که خوانایی و امنیت بهبود یابد؛ خود مقدار runtime باید باقی بماند.
2. پیمایش نهایی تمام CSSها با parser استاندارد برای duplicate selector، specificity و تعارض declarationها هنوز لازم است.
3. فایل `admin-stories.css` در ۵۲ فایل PHP مسیر مدیریت، layout مدیریت و ۱۷ فایل JavaScript ارجاعی نداشت؛ `public/admin/stories.php` به‌جای آن `admin-stories-page.css` را بارگذاری می‌کند. حذف فایل تا بررسی کامل importها و سایر entry pointها به تعویق افتاده است.
4. `core.css` در `public/register.php` به‌صورت مستقیم استفاده می‌شود، درحالی‌که layout عمومی برای صفحات عادی `core.min.css` را بارگذاری می‌کند. هر دو فایل فعلاً لازم‌اند و تا بازطراحی مسیر ثبت‌نام و تعیین منبع تولید CSS نباید حذف شوند.

## محدودیت

این ممیزی بررسی متنی همه ۱۸۴ فایل PHP است و جایگزین تست اجرای واقعی تمام صفحات، ایمیل‌ها و اسناد PDF نیست. PHP lint برای فایل‌های تغییرکرده از طریق GitHub Actions جداگانه بررسی می‌شود.


## ۷. حذف فایل‌های CSS بدون وابستگی runtime

پس از بررسی ارجاع‌ها در تمام ۱۸۴ فایل PHP، تمام ۱۷ فایل JavaScript، تمام ۸۹ فایل CSS از نظر `@import` و نبود فایل HTML مستقل، این شش فایل هیچ مصرف‌کننده‌ای در مخزن نداشتند و حذف شدند:

- `account.css` — صفحات حساب از `account-orders.css` و `account-profile.css` استفاده می‌کنند.
- `checkout.css` — مسیرهای فعلی سبد و پرداخت stylesheetهای اختصاصی خود را دارند.
- `critical.css` — هیچ بارگذاری یا خواندن runtime برای آن یافت نشد.
- `invoice.css` — مسیرهای چاپ و PDF از `invoice-print.css`، `invoice-pdf.css` و `pdf-service-invoice.css` استفاده می‌کنند.
- `product-detail.css` — صفحه محصول از `product-page.css` و `product-detail-components.css` استفاده می‌کند.
- `ui-v2.css` — در layout یا هیچ entry point دیگری بارگذاری نمی‌شد.

حجم metadata مجموع فایل‌های حذف‌شده: ۳۸٬۳۴۶ بایت. حذف فقط پس از بررسی وابستگی انجام شد و selector فعال یا فایل بارگذاری‌شده‌ای جایگزین نشد.

### فایل‌های نیازمند بررسی جداگانه

- `product-premium.css` و `product-gallery.css` به ساختار قدیمی `.pdg-*` و اجزای محصولی که در markup فعلی وجود ندارند متکی بودند؛ هیچ صفحه‌ای آن‌ها را بارگذاری نمی‌کرد. پس از جایگزینی تست stale با `product-page-css-contract-check.php`، این دو stylesheet حذف شدند.
- `product-gallery.js` نیز فقط selectorهای قدیمی `.pdg-*` را هدف می‌گرفت و در هیچ layout یا صفحه‌ای بارگذاری نمی‌شد؛ حذف شد.
- تست قدیمی `product-retail-calculator-check.php` به قابلیت retail calculator اشاره می‌کرد که در `product.php` فعلی وجود ندارد؛ با تست قرارداد CSS واقعی صفحه محصول جایگزین شد.
- `core.css` همچنان در `public/register.php` استفاده می‌شود؛ حذف آن مجاز نیست.


## الحاقیه مرحله ۱۷ — بازنگری وابستگی هسته ثبت‌نام

در ممیزی اولیه، `core.css` فقط به‌دلیل بارگذاری در `public/register.php` لازم تلقی شده بود. صفحه ثبت‌نام اکنون reset و کنترل‌های پایه موردنیاز را در `register.css` دارد و دیگر هسته کامل را بارگذاری نمی‌کند. پس از این تغییر، نسخه فعال هسته به یک فایل canonical یعنی `core.css` منتقل شد؛ layout فروشگاه و ورود مدیریت از آن استفاده می‌کنند و فایل موازی `core.min.css` حذف شد.
