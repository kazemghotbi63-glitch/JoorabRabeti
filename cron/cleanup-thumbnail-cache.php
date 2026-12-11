<?php
declare(strict_types=1);

/**
 * پاک‌سازی امن کش بندانگشتی‌ها — اجرای CLI هر شب.
 * Cron: 20 3 * * * php /PATH/TO/JoorabRabeti/cron/cleanup-thumbnail-cache.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

$projectRoot = dirname(__DIR__);
$hostPublic = dirname($projectRoot) . '/public_html';
$publicRoot = is_dir($hostPublic) ? $hostPublic : $projectRoot . '/public';
$cacheDir = $publicRoot . '/uploads/thumbs';
if (!is_dir($cacheDir)) {
    echo "Thumbnail cache directory does not exist; nothing to clean.\n";
    exit(0);
}

$realPublic = realpath($publicRoot);
$realCache = realpath($cacheDir);
if ($realPublic === false || $realCache === false
    || !str_starts_with($realCache, $realPublic . DIRECTORY_SEPARATOR)
    || basename($realCache) !== 'thumbs') {
    fwrite(STDERR, "Thumbnail cache directory is missing or outside the public uploads root.\n");
    exit(1);
}

$now = time();
$deleted = 0;
$bytes = 0;
$cutoff = $now - (30 * 86400);

// فقط فایل‌های cache تولیدشده و tempهای قدیمی حذف می‌شوند؛ فایل‌های اصلی دست‌نخورده‌اند.
foreach (glob($realCache . '/*.webp') ?: [] as $file) {
    if (!is_file($file) || is_link($file)) continue;
    if ((int)filemtime($file) < $cutoff) {
        $size = (int)filesize($file);
        if (@unlink($file)) {
            $deleted++;
            $bytes += $size;
        }
    }
}
foreach (glob($realCache . '/*.tmp') ?: [] as $file) {
    if (!is_file($file) || is_link($file)) continue;
    if ((int)filemtime($file) < $now - 3600 && @unlink($file)) {
        $deleted++;
    }
}
foreach ([$realCache . '/rabeti-thumb.log.old'] as $file) {
    if (is_file($file) && !is_link($file) && (int)filemtime($file) < $now - (14 * 86400)) {
        if (@unlink($file)) $deleted++;
    }
}

// سقف ثانویهٔ حجم کش: ۲۵۶ مگابایت؛ قدیمی‌ترین thumbها ابتدا حذف می‌شوند.
$files = array_values(array_filter(glob($realCache . '/*.webp') ?: [], static fn($f) => is_file($f) && !is_link($f)));
usort($files, static fn($a, $b) => (int)filemtime($a) <=> (int)filemtime($b));
$total = 0;
foreach ($files as $file) $total += (int)filesize($file);
$maxBytes = 256 * 1024 * 1024;
foreach ($files as $file) {
    if ($total <= $maxBytes) break;
    $size = (int)filesize($file);
    if (@unlink($file)) {
        $total -= $size;
        $deleted++;
        $bytes += $size;
    }
}

printf("Thumbnail cache cleanup: %d files removed, %.2f MB reclaimed, %.2f MB remain.\n",
    $deleted, $bytes / 1048576, $total / 1048576);
