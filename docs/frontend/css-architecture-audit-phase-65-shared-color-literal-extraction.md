# ممیزی مرحله ۶۵ — استخراج رنگ‌های literal مشترک به توکن‌های سراسری

تاریخ: ۲۲ دسامبر ۲۰۲۶  
دامنه: `design-tokens.css`، ۶۲ فایل ماژول CSS و دو صفحه PHP مستقل چاپ

## یافته

پس از ۶۴ مرحله مهاجرت، هنوز حدود ۲,۱۴۸ رنگ hex hardcoded در فایل‌های ماژول باقی مانده بود (بدون احتساب فایل توکن و stylesheetهای مستقل). پرتکرارترین‌ها:

- `#ffffff` با ۲۲۹ occurrence در ۲۶ فایل؛ بدون تفکیک معنایی surface/on-dark.
- مقیاس خنثی gray و slate (مثل #e5e7eb، #6b7280، #1f2937، #64748b) به‌صورت literal تکرار می‌شد.
- رنگ‌های وضعیت موفقیت/خطا/هشدار/اطلاع‌رسانی (مثل #166534، #c62828، #d97706، #2563eb) در ماژول‌های مختلف تکرار می‌شدند.
- خانواده سفید گرم cream (مثل #fffdf9 با ۱۹ occurrence در ۱۲ فایل) literal مانده بود.
- دو باگ بارگذاری: `invoice-print.php` در شاخه اصلی هیچ stylesheet ای لود نمی‌کرد و `preview-invoice.php` فایل design-tokens.css را بارگذاری نمی‌کرد؛ در نتیجه ۴۴ ارجاع `--invoice-print-*` و یک ارجاع `--rbt-color-action-soft` در این صفحات به توکن تعریف‌نشده اشاره می‌کردند و رنگ‌های مربوطه عملاً بی‌اثر بودند.

## اصلاح

- افزودن ۸۹ توکن مشترک جدید به `design-tokens.css` در یک بخش واحد «Shared neutral scale, tint, cream and feedback palettes»: مقیاس خنثی `--rbt-neutral-*` و `--rbt-neutral-slate-*`، خانواده `--rbt-cream-*`، رنگ‌های بازخورد `--rbt-danger-*`، `--rbt-success-*`، `--rbt-warn-*`، `--rbt-info-*`، رنگ‌های مرکبی `--rbt-color-ink-*` و `--rbt-admin-color-ink-*`، و `--rbt-color-white`/`--rbt-color-black` خام.
- ۹۱۶ جایگزینی literal با `var(--token)` در ۶۲ فایل ماژول؛ هر مقدار توکن دقیقاً برابر همان literal استخراج‌شده است.
- نگاشت هوشمند #fff بر اساس property: `background` به `--rbt-color-surface`، `color` به `--rbt-color-on-dark` و سایر مصارف (border، سایه، گرادیان) به `--rbt-color-white` خام — تا تغییر تم سطح یا متنِ روی پس‌زمینه تیره به‌صورت مستقل کنترل شود.
- اصلاح `invoice-print.php`: افزودن لینک `design-tokens.css` و `invoice-print.css` به head شاخه اصلی و لینک tokens به شاخه «فاکتور پیدا نشد».
- اصلاح `preview-invoice.php`: بارگذاری `design-tokens.css` پس از `typography.css` و پیش از stylesheet صفحه.
- مقادیر تک‌مصرف یا کم‌تکرارِ خاصِ هر صفحه (مجاز طبق معماری) در همان ماژول باقی مانده‌اند.

## کنترل کیفیت

- اجرای `node tools/css-architecture-audit.js`: گذران کامل guard بدون violation؛ بدون تعریف تکراری یا `:root` جدید.
- پورت پایتونی `tests/css-design-token-contract-check.php`: هر ۱۲۶ چک پاس (یکتایی توکن‌ها، تک‌بلوک root، نبود literal پالت برند و خنثی مدیریت، resolution کامل ارجاع‌ها).
- راستی‌آزمایی جفتی مقادیر روی کل diff: هر ۱,۰۹۹ آیتم رنگ با موفقیت مطابقت یافت — هر literal حذف‌شده دقیقاً برابر مقدار resolved توکن جایگزین است (تغییر بصری صفر).
- محتوای `design-tokens.css` تنها فایل دارای بلوک `:root` باقی می‌ماند؛ فایل‌های مستقل email/PDF/print-custom/payment-callback دست‌نخورده ماندند.

## حفظ رفتار

هیچ مقدار رنگی تغییر نکرده است؛ همه ۹۱۶ جایگزینی نگاشت بی‌افت بصری به همان مقدار است. تغییر تم اکنون فقط با ویرایش `design-tokens.css` ممکن است، بدون نیاز به تغییر فایل‌های ماژول. منطق PHP، JavaScript و markup صفحات تغییر نکرده است؛ تنها دو لینک stylesheet به صفحه‌های چاپی مستقل افزوده شد.
