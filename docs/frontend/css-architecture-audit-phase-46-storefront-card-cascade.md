# ممیزی مرحله ۴۶ — حذف هم‌پوشانی‌های بی‌اثر در cascade کارت محصول

تاریخ: ۲۰ دسامبر ۲۰۲۶  
شاخه مبنا: `main`  
دامنه: `public/assets/css/storefront-elite.css`، `core.css` و ترتیب بارگذاری صفحات خانه/کاتالوگ

## یافته

بررسی cascade واقعی نشان داد `core.css` پیش از `storefront-elite.css` بارگذاری می‌شود. در نتیجه:

1. `.prod-card` در لایه storefront دوباره `min-width:0` و `overflow:hidden` را تعریف می‌کرد؛ هر دو مقدار در قاعده canonical کارت در core وجود دارند. declaration متمایز `transition` حفظ شد.
2. قاعده `.prod-img img` در storefront فقط چهار declaration `display/width/height/object-fit` را تکرار می‌کرد؛ هر چهار مورد در قاعده canonical تصویر در core وجود دارند. کل قاعده تکراری حذف شد و position/inset/max-width/transition در core دست‌نخورده باقی ماند.
3. در breakpointهای 760px و 380px، padding عمومی `.prod-info` با `!important` اعمال می‌شد، در حالی که این عنصر در markup واقعی داخل `.prod-card` قرار دارد و فایل storefront بعد از core بارگذاری می‌شود. selector به `.prod-card .prod-info` محدود شد و `!important` حذف شد؛ specificity بالاتر رفتار موردنظر را بدون اولویت اجباری حفظ می‌کند.

## اصلاح

- حذف دو declaration تکراری از قاعده `.prod-card` در storefront.
- حذف یک قاعده کامل تکراری برای تصویر محصول.
- تبدیل دو selector موبایل `.prod-info` به `.prod-card .prod-info` و حذف دو `!important`.
- حفظ transition اختصاصی، hover، radius، grid، تایپوگرافی و همه مقادیر padding.
- عدم تغییر `core.css`، markup، JavaScript، pricing، cart API و منطق سفارش.

## کنترل کیفیت

تست `tests/storefront-product-card-cascade-contract-check.php` مالکیت canonical در core، نبود rule تکراری، selectorهای scoped موبایل، نبود `!important` و ترتیب بارگذاری CSS را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## محدودیت

این تست قرارداد ساختاری و cascade را بررسی می‌کند. آزمون بصری مرورگر واقعی در عرض‌های 360، 390، 768، 1024 و دسکتاپ هنوز اجرا نشده است.
