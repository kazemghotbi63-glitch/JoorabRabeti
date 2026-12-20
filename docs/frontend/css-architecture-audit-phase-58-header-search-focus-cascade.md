# ممیزی مرحله ۵۸ — رفع تعارض فوکوس و حذف !importantهای غیرضروری هدر جستجو

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: header-search.css و storefront-elite.css

## یافته

- utility بصری مخفی .r6-header-search-sr برای ۹ declaration از !important استفاده می‌کرد؛ selector اختصاصی و ترتیب بارگذاری بعد از core برای حفظ این وضعیت کافی است.
- reset ورودی جستجو برای border، outline، background و box-shadow از !important استفاده می‌کرد؛ selector .r6-header-search input[type=search] specificity بالاتری از قواعد عمومی فرم دارد.
- header-search.css حلقه فوکوس طلایی را برای :focus-visible تعریف کرده بود، اما storefront-elite.css با selector هم‌سطح و !important آن را به outline:none تبدیل می‌کرد؛ این تعارض حلقه فوکوس صفحه‌کلید را پنهان می‌کرد.

## اصلاح

- حذف !important از ۹ declaration utility مخفی label.
- حذف !important از چهار declaration reset ورودی جستجو.
- حذف !important از outline فوکوس و حفظ outline طلایی 2px با offset برابر 3px.
- حذف rule متأخر storefront-elite که حلقه فوکوس را خنثی می‌کرد.
- ۸ !important باقی‌مانده در header-search.css مربوط به چیدمان responsive، حالت صفحه محصولات، desktop hamburger و reduced motion هستند و در این مرحله دست‌نخورده ماندند تا جداگانه با همه page-specific CSSها بررسی شوند.

## کنترل کیفیت

تست tests/header-search-focus-cascade-contract-check.php utility مخفی، reset ورودی، focus ring، نبود override متأخر و ترتیب بارگذاری CSS را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

markup، فرم جستجو، endpoint، autocomplete، breakpointها و منطق ورود/ارسال فرم تغییر نکرده‌اند. تغییر رفتاری فقط بازگرداندن حلقه فوکوس قابل مشاهده برای کیبورد است.
