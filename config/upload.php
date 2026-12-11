<?php

function upload_image(array $file, string $subdir, int $maxKB = 2048): ?string
{
    $r = upload_image_ex($file, $subdir, $maxKB);
    return $r['ok'] ? $r['path'] : null;
}

/**
 * ⭐ تبدیل خودکار هر تصویر آپلودی به WebP کم‌حجم و باکیفیت (درخواست مالک).
 *
 * - JPG/PNG ورودی → WebP با کیفیت ۸۲ و حداکثر ضلع ۲۰۰۰ پیکسل
 * - شفافیت PNG حفظ می‌شود
 * - اگر WebP کوچک‌تر نشد (نادر)، فایل اصلی نگه داشته می‌شود
 * - WebP ورودی و GIF (متحرک) و SVG دست‌نخورده می‌مانند
 * - اگر GD/WebP روی هاست نبود، فایل اصلی ذخیره می‌شود (هیچ‌چیز نمی‌شکند)
 *
 * خروجی: مسیر مطلق نهایی فایل روی دیسک.
 */
function convert_uploaded_image_to_webp(string $absPath, int $quality = 82, int $maxSide = 2000): string
{
    if (!function_exists('imagewebp') || !is_file($absPath)) {
        return $absPath;
    }

    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    if (in_array($ext, ['webp', 'gif', 'svg'], true)) {
        return $absPath;
    }

    $info = @getimagesize($absPath);
    if ($info === false) {
        return $absPath;
    }

    switch ($info[2]) {
        case IMAGETYPE_JPEG:
            $img = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($absPath) : false;
            break;
        case IMAGETYPE_PNG:
            $img = function_exists('imagecreatefrompng') ? @imagecreatefrompng($absPath) : false;
            break;
        default:
            return $absPath;
    }
    if (!$img) {
        return $absPath;
    }

    $w = imagesx($img);
    $h = imagesy($img);

    /* فقط بزرگ‌نمایی نمی‌کنیم؛ کاهش ابعاد خیلی بزرگ برای حجم کمتر */
    if (max($w, $h) > $maxSide) {
        $scale = $maxSide / max($w, $h);
        $nw    = max(1, (int)round($w * $scale));
        $nh    = max(1, (int)round($h * $scale));

        $res = imagecreatetruecolor($nw, $nh);
        imagealphablending($res, false);
        imagesavealpha($res, true);
        $transparent = imagecolorallocatealpha($res, 0, 0, 0, 127);
        imagefilledrectangle($res, 0, 0, $nw, $nh, $transparent);
        imagecopyresampled($res, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $img = $res;
    }

    $outPath = preg_replace('/\.(jpe?g|png)$/i', '', $absPath) . '.webp';
    $ok = @imagewebp($img, $outPath, $quality);
    imagedestroy($img);

    if (!$ok || !is_file($outPath) || filesize($outPath) < 100) {
        if (is_file($outPath)) {
            @unlink($outPath);
        }
        return $absPath;
    }

    @unlink($absPath);
    @chmod($outPath, 0644);
    return $outPath;
}

function upload_image_ex(array $file, string $subdir, int $maxKB = 2048): array
{
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($code === UPLOAD_ERR_NO_FILE)
        return ['ok' => false, 'error' => 'no file selected'];
    if ($code !== UPLOAD_ERR_OK)
        return ['ok' => false, 'error' => 'upload error code ' . $code];
    if (($file['size'] ?? 0) > $maxKB * 1024)
        return ['ok' => false, 'error' => 'file too large'];

    $allowed = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowed[$ext]))
        return ['ok' => false, 'error' => 'bad extension'];

    if (!function_exists('finfo_open'))
        return ['ok' => false, 'error' => 'fileinfo extension missing'];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if ($mime !== $allowed[$ext])
        return ['ok' => false, 'error' => 'mime mismatch'];

    $dimensions = @getimagesize($file['tmp_name']);
    if (
        $dimensions === false ||
        (int)$dimensions[0] < 1 ||
        (int)$dimensions[1] < 1 ||
        (int)$dimensions[0] > 12000 ||
        (int)$dimensions[1] > 12000 ||
        ((int)$dimensions[0] * (int)$dimensions[1]) > 40000000
    ) {
        return ['ok' => false, 'error' => 'ابعاد تصویر معتبر یا قابل قبول نیست'];
    }

    if (in_array($ext, ['jpg', 'jpeg', 'png'], true) && !function_exists('imagewebp')) {
        return ['ok' => false, 'error' => 'تبدیل WebP روی سرور فعال نیست؛ افزونه GD با پشتیبانی WebP لازم است'];
    }

    // Treat the destination as an application-controlled relative path, never as user input.
    $normalizedSubdir = str_replace('\\', '/', trim($subdir, '/'));
    if (
        $normalizedSubdir === '' ||
        str_contains($normalizedSubdir, '..') ||
        !preg_match('#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$#D', $normalizedSubdir)
    ) {
        return ['ok' => false, 'error' => 'invalid upload directory'];
    }

    $uploadRoot = PUBLIC_PATH . '/uploads';
    if (!is_dir($uploadRoot) && !mkdir($uploadRoot, 0775, true)) {
        return ['ok' => false, 'error' => 'upload root unavailable'];
    }
    $realUploadRoot = realpath($uploadRoot);
    if ($realUploadRoot === false) {
        return ['ok' => false, 'error' => 'upload root unavailable'];
    }

    $dir = $realUploadRoot . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $normalizedSubdir);
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        return ['ok' => false, 'error' => 'mkdir failed'];
    }
    $realDir = realpath($dir);
    if (
        $realDir === false ||
        !str_starts_with($realDir, $realUploadRoot . DIRECTORY_SEPARATOR) ||
        !is_writable($realDir)
    ) {
        return ['ok' => false, 'error' => 'unsafe or unwritable upload directory'];
    }
    $dir = $realDir;

    $name = bin2hex(random_bytes(16)) . '.' . $ext;

    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name))
        return ['ok' => false, 'error' => 'move failed'];

    /* تبدیل اجباری JPG/PNG به WebP؛ در صورت شکست، آپلود ناقص باقی نمی‌ماند. */
    $storedPath = $dir . '/' . $name;
    $finalPath = convert_uploaded_image_to_webp($storedPath, 84, 2000);
    $finalExt = strtolower(pathinfo($finalPath, PATHINFO_EXTENSION));

    if (in_array($ext, ['jpg', 'jpeg', 'png'], true) && $finalExt !== 'webp') {
        @unlink($storedPath);
        return ['ok' => false, 'error' => 'تبدیل تصویر به WebP انجام نشد؛ تصویر ذخیره نشد'];
    }

    $finalName = basename($finalPath);
    return ['ok' => true, 'path' => '/uploads/' . $normalizedSubdir . '/' . $finalName];
}
