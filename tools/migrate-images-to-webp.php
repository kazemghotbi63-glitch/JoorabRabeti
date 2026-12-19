<?php

declare(strict_types=1);

/**
 * ⭐ ابزار مهاجرت تصاویر موجود به WebP (درخواست مالک) — فقط از CLI اجرا شود:
 *   php tools/migrate-images-to-webp.php            (اجرا واقعی)
 *   php tools/migrate-images-to-webp.php --dry      (فقط گزارش، بدون تغییر)
 *
 * کاری که می‌کند:
 *   ۱) همهٔ JPG/PNGهای پوشه‌های آپلود را به WebP کم‌حجم (کیفیت ۸۴، حداکثر ضلع ۲۰۰۰) تبدیل می‌کند.
 *   ۲) ارجاع‌های دیتابیس را روی ستون‌های شناخته‌شدهٔ تصویر، به مسیر webp جدید به‌روز می‌کند.
 *   ۳) اگر GD/WebP روی هاست نبود، همه‌چیز دست‌نخورده می‌ماند.
 *
 * پیشنهاد: قبل از اجرا یک بکاپ از دیتابیس و پوشهٔ uploads بگیرید.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

$rootCandidates = [dirname(__DIR__), dirname(__DIR__, 2) . '/sock-b2b'];
foreach ($rootCandidates as $candidate) {
    if (is_file($candidate . '/config/bootstrap.php')) {
        require_once $candidate . '/config/bootstrap.php';
        break;
    }
}
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/upload.php'; // convert_uploaded_image_to_webp()

$dry = in_array('--dry', $argv, true);

/* پوشه‌های اسکن + ستون‌های دیتابیس که به مسیر تصویر اشاره می‌کنند
 * (کلید = پوشهٔ نسبی زیر uploads یا assets/uploads) */
$scanDirs = [
    'uploads/products',
    'uploads/categories',
    'uploads/banners',
    'uploads/brands',
    'uploads/instagram',
    'uploads/stories',
];

$dbColumns = [
    'product_images.image_path'            => ['product_images', 'image_path'],
    'banners.image_path'                   => ['banners', 'image_path'],
    'banners.mobile_image_path'            => ['banners', 'mobile_image_path'],
    'categories.image_path'                => ['categories', 'image_path'],
    'categories.small_image_path'          => ['categories', 'small_image_path'],
    'instagram_posts.image_path'           => ['instagram_posts', 'image_path'],
    'story_highlights.cover_image'         => ['story_highlights', 'cover_image'],
    'story_highlights.media_path'          => ['story_highlights', 'media_path'],
    'brand_profiles.hero_image'            => ['brand_profiles', 'hero_image'],
    'brand_profiles.og_image'              => ['brand_profiles', 'og_image'],
];

$publicRoot = PUBLIC_PATH;
$converted  = 0;   // فایل تبدیل‌شده
$kept       = 0;   // فایل دست‌نخورده (webp بود یا تبدیل صرفه نداشت)
$updates    = 0;   // رکورد دیتابیس به‌روزشده

echo ($dry ? "[DRY RUN] " : "") . "Scanning under: {$publicRoot}\n";

foreach ($scanDirs as $relDir) {
    $absDir = $publicRoot . '/' . $relDir;
    if (!is_dir($absDir)) {
        continue;
    }

    $dirKey = basename($relDir); /* مثلا products — برای REPLACE دیتابیس */
    foreach (glob($absDir . '/*.{jpg,jpeg,JPG,JPEG,png,PNG}', GLOB_BRACE) ?: [] as $file) {
        $base = basename($file);
        if ($dry) {
            echo "  would convert: {$relDir}/{$base}\n";
            $converted++;
            continue;
        }

        $final = convert_uploaded_image_to_webp($file, 84, 2000);
        if ($final === $file) {
            $kept++;
            continue;
        }

        $newBase = basename($final);
        $converted++;

        /* به‌روزرسانی ارجاع‌های دیتابیس: oldBase → newBase در ستون‌های شناخته‌شده */
        foreach ($dbColumns as $pair) {
            [$table, $col] = $pair;
            try {
                $st = db()->prepare(
                    "UPDATE `{$table}` SET `{$col}` = REPLACE(`{$col}`, ?, ?)
                     WHERE `{$col}` LIKE ?"
                );
                $st->execute([
                    $dirKey . '/' . $base,
                    $dirKey . '/' . $newBase,
                    '%' . $dirKey . '/' . $base . '%',
                ]);
                $updates += $st->rowCount();
            } catch (Throwable $e) {
                /* جدول شاید روی این نصب نباشد — ادامه می‌دهیم */
                echo "  ! skip {$table}.{$col}: " . $e->getMessage() . "\n";
            }
        }

        echo "  converted: {$relDir}/{$base} → {$newBase}\n";
    }
}

echo "\nDone. converted={$converted} kept={$kept} db_rows_updated={$updates}\n";
if (!$dry && $converted > 0) {
    echo "نکته: کش بندانگشتی‌ها از قبل منسوخ شده‌اند؛ در صورت نیاز پاک کنید:\n";
    echo "  rm -f {$publicRoot}/uploads/thumbs/*.webp\n";
}
