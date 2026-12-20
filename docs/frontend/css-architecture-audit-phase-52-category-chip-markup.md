# ممیزی مرحله ۵۲ — اصلاح classهای تکراری لینک زیر‌دسته‌ها

تاریخ: ۲۰ دسامبر ۲۰۲۶  
دامنه: public/products.php و استایل‌های product-listing.css / catalog-filters.css

## یافته

عنصر لینک زیر‌دسته در products.php دو ویژگی class جداگانه داشت:
- prod-subcat-chip
- rbt-category-chip-link

در HTML، ویژگی تکراری معتبر نیست و parser مرورگر یکی از آن‌ها را نادیده می‌گیرد؛ در نتیجه کلاس دوم که selector طراحی چیپ به آن وابسته است ممکن بود روی عنصر اعمال نشود.

## اصلاح

هر دو کلاس در یک ویژگی واحد ادغام شدند:
- حفظ prod-subcat-chip برای هویت کامپوننت.
- حفظ rbt-category-chip-link برای استایل لینک.
- حفظ rbt-category-chip-image و prod-subcat-count بدون تغییر.

## کنترل کیفیت

تست tests/product-listing-category-chip-contract-check.php یکتایی class attribute، حضور هر دو کلاس، وجود selectorهای CSS و بارگذاری stylesheet را کنترل می‌کند. تست به workflow معماری CSS افزوده شد.

## حفظ رفتار

فقط markup کلاس لینک اصلاح شده است. URL زیر‌دسته، پارامتر cat، queryهای دسته‌بندی، داده تصویر، تعداد محصولات و منطق PHP تغییر نکرده‌اند.
