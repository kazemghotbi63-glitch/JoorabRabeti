# گزارش ممیزی تکمیلی معماری CSS — مرحله ۸

تاریخ: ۲۰ دسامبر ۲۰۲۶  
مخزن: `kazemghotbi63-glitch/JoorabRabeti`  
شاخه مبنا: `main`  
کامیت مبنا: `6675b5ca72618d49d3efb170f0b872839b1ee785`

## ۱. تأیید وضعیت مخزن

درخت Git شاخه `main` مستقیماً از GitHub دریافت شد. شمارش فایل‌های ثبت‌شده در این revision:

- کل فایل‌ها: ۵۶۳
- PHP: ۱۸۴
- JavaScript: ۱۷
- CSS: ۸۹

این اعداد شمارش کل فایل‌های نسخه فعلی مخزن‌اند و نباید با تعداد فایل‌های بارگذاری‌شده در هر صفحه اشتباه گرفته شوند.

## ۲. بررسی فایل‌های JavaScript

هر ۱۷ فایل JavaScript زیر به‌صورت مستقیم از `main` خوانده و برای دست‌کاری style بررسی شدند:

- `admin-stories.js`
- `admin.js`
- `app.js`
- `brand-showcase.js`
- `categories-premium.js`
- `custom-order.js`
- `desktop-cart-float.js`
- `hero-slider.js`
- `home-hero.js`
- `home-ig.js`
- `instagram-gallery.js`
- `jalali.js`
- `product-cart.js`
- `product-gallery.js`
- `product-page.js`
- `search-autocomplete.js`
- `story-highlights.js`

نتیجه بررسی الگوهای `.style.property =`، `.style.setProperty()` و `.style.cssText`:

- `admin.js`: متغیر موقعیت اسکرول برای قفل اسکرول بدنه.
- `brand-showcase.js`: عرض محاسبه‌شده کارت برای حرکت track.
- `product-gallery.js`: مختصات pointer و متغیرهای زوم/حرکت گالری.
- `product-page.js`: مختصات زوم گالری.
- `story-highlights.js`: درصد پیشرفت segment جاری.

در ۱۲ فایل دیگر هیچ‌یک از این الگوهای مستقیم مشاهده نشد. موارد یافت‌شده، مقادیر runtime و داده‌محورند؛ نه تعریف رنگ، فونت، فاصله، حاشیه یا ظاهر ثابت. انتقال آن‌ها به کلاس ثابت، رفتار تعاملی را از بین می‌برد. قرارداد فعلی custom property برای این داده‌ها حفظ می‌شود.

## ۳. صفحات مدیریت بررسی‌شده

صفحات زیر از نظر تگ `<style>` و ویژگی `style=` بررسی شدند:

`categories.php`, `orders.php`, `order-detail.php`, `users.php`, `shipping.php`, `shipping-settings.php`, `delivery.php`, `custom-order-settings.php`, `payments.php`, `receivables.php`, `fulfillment.php`, `shipments.php`, `stock-in.php`, `stock-adjust.php`, `inventory-movements.php`, `product-brands.php`, `brand-settings.php`, `analytics.php`, `index.php`, `custom-orders.php`.

در این مجموعه، تگ داخلی style مشاهده نشد. صفحات فهرست‌شده به‌جز `analytics.php` فاقد ویژگی inline style بودند. در `analytics.php` فقط عرض نوار نمودار با custom property و مقدار محاسبه‌شده PHP تنظیم می‌شود؛ این مورد داده پویا است و نباید با CSS ثابت جایگزین شود.

## ۴. صفحات عمومی بررسی‌شده

صفحات عمومی زیر بررسی شدند:

`about.php`, `account-orders.php`, `account-profile.php`, `contact.php`, `custom-invoice-print.php`, `custom-order.php`, `custom-order-track.php`, `custom-order-track-actions.php`, `edit-order.php`, `financial-statements.php`, `invoice-pdf.php`, `invoice-print.php`, `marketer-order.php`, `marketer.php`, `payment.php`, `payments.php`, `preview-invoice.php`, `product.php`, `products.php`, `quick-order.php`, `referral.php`, `refund-request.php`, `register.php`, `smart-cart.php`.

نتایج مهم:

- در صفحات بررسی‌شده، بلوک style داخلی در markup عادی مشاهده نشد؛ استثنای `invoice-pdf.php` است که CSS فایل مستقل `invoice-pdf.css` را برای سازگاری TCPDF در HTML سند تزریق می‌کند.
- موارد inline باقی‌مانده در `account-profile.php`، `custom-invoice-print.php`، `invoice-print.php`، `products.php` و `smart-cart.php` مقادیر custom property داده‌محور هستند.
- `preview-invoice.php` از `data-style` به‌عنوان نام ویژگی داده‌ای JavaScript استفاده می‌کند؛ این ویژگی HTML، inline CSS نیست.

## ۵. اختلاف فایل‌های پایه core

مقایسه مستقیم `public/assets/css/core.css` و `public/assets/css/core.min.css` روی `main`:

| شاخص | core.css | core.min.css |
|---|---:|---:|
| اندازه واقعی Git blob | ۱۰۹٬۰۴۲ بایت | ۹۳٬۵۸۲ بایت |
| خطوط | ۵٬۶۴۷ | ۴٬۷۸۹ |
| بلوک‌های rule در اسکن ساختاری | ۷۷۴ | ۷۶۰ |
| کلیدهای selector/context یکتا | ۷۵۰ | ۷۵۸ |
| selector یکتا فقط در همان فایل | ۰ | ۸ |
| selectorهای مشترک با declaration متفاوت | ۵۸ | ۵۸ |
| رخدادهای !important | ۲۴۷ | ۲۴۷ |
| تعریف متغیر CSS | ۱۱۶ | ۱۱۶ |

اسکن ساختاری نشان داد همه selectorهای یکتای `core.css` در `core.min.css` نیز وجود دارند؛ `core.min.css` هشت selector/context یکتا دارد که در `core.css` دیده نمی‌شوند و ۵۸ selector مشترک declarationهای متفاوت دارند. بنابراین اختلاف، صرفاً تفاوت فشرده‌سازی نیست. اسکن، ساختار ruleها و contextهای at-rule را بررسی می‌کند اما جایگزین parser استاندارد CSS و تست مرورگر نیست. اندازه‌های فایل از metadata درخت Git (بایت واقعی) و شمارش ruleها از محتوای دریافت‌شده محاسبه شده‌اند.

**اقدام ایمن:** هیچ فایل پایه‌ای حذف، بازنویسی یا جایگزین نشد. پیش از تعیین source of truth باید AST/parser واقعی CSS، قواعد تو در تو، media queryها، ترتیب بارگذاری و تفاوت declarationها مقایسه شوند. همسان‌سازی با کپی یک فایل روی دیگری پرریسک است.

## ۶. نتیجه و کارهای باقیمانده

این مرحله، ممیزی تکمیلی نمونه‌های منتخب و تمام فایل‌های JavaScript را ثبت می‌کند؛ ادعای ممیزی خط‌به‌خط تمام ۱۸۴ فایل PHP یا تمام ۸۹ فایل CSS ندارد.

گام‌های فنی بعدی برای تکمیل مأموریت:

1. پیمایش ماشینی همه PHPها برای تگ‌های style، ویژگی‌های inline ثابت و مقادیر runtime؛ طبقه‌بندی هر مورد قبل از تغییر.
2. پیمایش همه ۸۹ فایل CSS با parser واقعی برای duplicate selector، declaration conflict، specificity، media query و توکن‌های تکراری.
3. ساخت جدول نگاشت aliasهای قدیمی به `--rbt-*` و حذف فقط aliasهایی که مصرف‌کننده و fallback آن‌ها اثبات شده باشد.
4. بررسی تمام نقاط بارگذاری CSS در layoutها، صفحات مستقل، چاپ، PDF و پنل مدیریت.
5. اجرای PHP lint، تست‌های موجود، مسیرهای حیاتی خرید/پرداخت، و تست مرورگر در viewportهای ۳۶۰، ۳۹۰، ۷۶۸، ۱۰۲۴، ۱۲۸۰، ۱۴۴۰ و ۱۹۲۰ پیکسل.
6. اجرای Lighthouse و ثبت مقادیر واقعی LCP، INP و CLS.

## ۸. محدودیت‌های راستی‌آزمایی

این مرحله با خواندن فایل‌ها و درخت GitHub انجام شد. در این محیط، PHP CLI، مرورگر واقعی، XAMPP، parser نصب‌شده CSS و Lighthouse اجرا نشده‌اند؛ بنابراین هیچ نتیجه‌ای برای آن‌ها ادعا نمی‌شود.


## ۹. انتقال مالکیت root tokenها به design-tokens.css

در مرحله بعدی، بلوک root هر دو فایل `core.css` و `core.min.css` مقایسه شد. هر دو بلوک شامل ۱۱۰ متغیر و از نظر مقدار declarationها یکسان بودند. این متغیرها به `design-tokens.css` منتقل شدند؛ aliasهایی که از قبل در فایل توکن وجود داشتند دوباره تعریف نشدند و مقدارهای تکراری به توکن canonical ارجاع داده شدند.

نتیجه پس از تغییر:
- `design-tokens.css`: دقیقاً یک بلوک `:root`.
- `core.css`: بدون بلوک `:root`.
- `core.min.css`: بدون بلوک `:root`.
- هر ۱۱۰ متغیر legacy قبلی در design tokens تعریف یا به توکن canonical متصل شده‌اند.
- دو متغیر مصرف‌شده اما تعریف‌نشده `--text-2` و `--dark` نیز شناسایی و به‌ترتیب به متن muted و رنگ brand-strong متصل شدند.
- مسیرهای بارگذاری بررسی شدند: `register.php` ابتدا design tokens و سپس `core.css` را بارگذاری می‌کند؛ layout عمومی و صفحه ورود مدیریت نیز design tokens را پیش از `core.min.css` بارگذاری می‌کنند.

تست خودکار `css-design-token-contract-check.php` اکنون وجود یک root مرکزی، حذف rootهای core و resolve شدن متغیرهای CSS در این فایل‌ها را بررسی می‌کند.
