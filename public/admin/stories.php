<?php
/* Auto-detect bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);
// stories.php — مدیریت هایلایت‌های استوری صفحه اصلی  

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/upload.php';

require_admin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

const STORY_VIDEO_MAX_BYTES = 60 * 1024 * 1024; // 60MB  
const STORY_IMAGE_MAX_BYTES = 15 * 1024 * 1024; // 15MB  
const STORY_UPLOAD_DIR = 'uploads/stories';

/**  
 * اگر ffmpeg روی سرور موجود باشد، ویدیو را برای پخش روان وب بهینه می‌کند:  
 * - movflags +faststart → moov atom به ابتدای فایل منتقل می‌شود (رفع پخش تکه‌تکه)  
 * - کدک H.264 + AAC → سازگار با همه مرورگرها  
 * - محدودسازی ارتفاع به 1080 و CRF 26 → کاهش حجم و بیت‌ریت  
 * در صورت نبود ffmpeg یا شکست تبدیل، false برمی‌گردد و فایل اصلی حفظ می‌شود.  
 */
function optimize_story_video(string $sourcePath): bool
{
    // Shared cPanel hosting may disable process execution or may not provide FFmpeg.
    // In that case, keep the uploaded original and let the admin use a browser-ready MP4.
    if (!function_exists('exec') || !is_file($sourcePath) || !is_readable($sourcePath)) {
        return false;
    }

    $disabled = array_filter(array_map(
        'trim',
        explode(',', strtolower((string)ini_get('disable_functions')))
    ));
    if (in_array('exec', $disabled, true)) {
        return false;
    }

    $ffmpeg = null;
    foreach (['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg', 'ffmpeg'] as $candidate) {
        $out = [];
        $code = 1;
        @exec(escapeshellarg($candidate) . ' -version 2>&1', $out, $code);
        if ($code === 0 && $out) {
            $ffmpeg = $candidate;
            break;
        }
    }
    if ($ffmpeg === null) {
        return false;
    }

    $tmpOut = $sourcePath . '.opt.mp4';
    $cmd = sprintf(
        '%s -nostdin -y -i %s -vf "scale=-2:min(1080\\,ih)" -c:v libx264 -crf 26 -preset veryfast -c:a aac -b:a 96k -movflags +faststart %s 2>&1',
        escapeshellarg($ffmpeg),
        escapeshellarg($sourcePath),
        escapeshellarg($tmpOut)
    );
    $output = [];
    $code = 1;
    @exec($cmd, $output, $code);

    if ($code !== 0 || !is_file($tmpOut) || (int)@filesize($tmpOut) < 1) {
        @unlink($tmpOut);
        return false;
    }

    // Keep the source safe until the finished MP4 has been moved successfully.
    $sourceExt = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
    $targetPath = $sourceExt === 'mp4'
        ? $sourcePath
        : (preg_replace('/\\.[^.]+$/', '', $sourcePath) . '.mp4');

    if (!@rename($tmpOut, $targetPath)) {
        @unlink($tmpOut);
        return false;
    }

    // For non-MP4 uploads, remove the original only after the new MP4 is in place.
    if ($targetPath !== $sourcePath) {
        @unlink($sourcePath);
    }

    return true;
}

/**  
 * آپلود امن ویدیو/تصویر استوری — فقط پسوند و MIME مجاز.  
 */
function upload_story_media(array $file, string $kind): ?string
{
    $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError === UPLOAD_ERR_NO_FILE || empty($file['name'])) {
        return null;
    }
    if ($uploadError !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE   => 'حجم فایل از محدودیت upload_max_filesize سرور بیشتر است.',
            UPLOAD_ERR_FORM_SIZE  => 'حجم فایل از محدودیت فرم بیشتر است.',
            UPLOAD_ERR_PARTIAL    => 'فایل ناقص آپلود شد؛ دوباره تلاش کنید.',
            UPLOAD_ERR_NO_TMP_DIR => 'پوشه موقت سرور در دسترس نیست.',
            UPLOAD_ERR_CANT_WRITE => 'سرور نتوانست فایل را روی دیسک بنویسد.',
        ];
        throw new RuntimeException($map[$uploadError] ?? 'آپلود فایل کامل نشد؛ حجم فایل یا محدودیت سرور را بررسی کنید.');
    }

    $allowed = $kind === 'video'
        ? [
            'mp4'  => 'video/mp4',
            'webm' => 'video/webm',
            'mov'  => 'video/quicktime',
            'm4v'  => 'video/x-m4v',
            'avi'  => 'video/x-msvideo',
            'mkv'  => 'video/x-matroska',
            'wmv'  => 'video/x-ms-asf',
            '3gp'  => 'video/3gpp',
        ]
        : [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            'bmp'  => 'image/bmp',
            'avif' => 'image/avif',
        ];

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowed[$ext])) {
        throw new RuntimeException(
            'فرمت «' . ($ext ?: 'نامشخص') . '» مجاز نیست. فرمت‌های قابل قبول: ' . implode('، ', array_keys($allowed))
        );
    }

    $maxBytes = $kind === 'video' ? STORY_VIDEO_MAX_BYTES : STORY_IMAGE_MAX_BYTES;
    if ((int)($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException($kind === 'video' ? 'حجم ویدیو بیش از ۶۰ مگابایت است.' : 'حجم تصویر کاور بیش از ۱۵ مگابایت است.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);

    // finfo برای بعضی کانتینرهای ویدیو MIME متفاوت برمی‌گرداند.  
    $videoFallbackMimes = ['application/octet-stream', 'video/vnd.avi', 'video/3gpp2', 'video/x-ms-wmv', 'video/x-msvideo'];
    $mimeOk = in_array($mime, $allowed, true)
        || ($kind === 'video' && in_array($mime, $videoFallbackMimes, true));
    if (!$mimeOk) {
        throw new RuntimeException('نوع فایل معتبر نیست (MIME: ' . $mime . ').');
    }

    // Reject oversized decoded images before GD conversion to limit memory exhaustion.  
    if ($kind === 'image') {
        $dimensions = @getimagesize($file['tmp_name']);
        if (
            $dimensions === false ||
            (int)$dimensions[0] < 1 ||
            (int)$dimensions[1] < 1 ||
            (int)$dimensions[0] > 12000 ||
            (int)$dimensions[1] > 12000 ||
            ((int)$dimensions[0] * (int)$dimensions[1]) > 40000000
        ) {
            throw new RuntimeException('ابعاد تصویر معتبر یا قابل قبول نیست.');
        }
    }

    $dir = rtrim(PUBLIC_PATH, '/\\') . DIRECTORY_SEPARATOR . STORY_UPLOAD_DIR;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $name = 'story_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destination = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('آپلود ناموفق بود.');
    }

    if ($kind === 'image') {
        $webpPath = convert_uploaded_image_to_webp($destination, 84, 2000);
        if (strtolower(pathinfo($webpPath, PATHINFO_EXTENSION)) !== 'webp') {
            if (is_file($destination)) {
                @unlink($destination);
            }
            throw new RuntimeException('تبدیل تصویر استوری به WebP انجام نشد؛ تصویر ذخیره نشد.');
        }
        $destination = $webpPath;
        @chmod($destination, 0644);
    }

    if ($kind === 'video') {
        // FFmpeg is optional on shared cPanel hosting; never require it for a browser-ready upload.
        $optimized = optimize_story_video($destination);
        if ($optimized) {
            $destination = preg_replace('/\.[^.]+$/', '', $destination) . '.mp4';
        } else {
            $browserReadyExtensions = ['mp4', 'm4v', 'webm'];
            if (!in_array($ext, $browserReadyExtensions, true)) {
                @unlink($destination);
                throw new RuntimeException(
                    'هاست امکان تبدیل این فرمت را نداشت. لطفاً ویدیو را به MP4 با کدک H.264 (و صدای AAC) یا WebM تبدیل و دوباره بارگذاری کنید.'
                );
            }
        }
        @chmod($destination, 0644);
    }

    return '/' . STORY_UPLOAD_DIR . '/' . basename($destination);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $do = $_POST['do'] ?? '';

        if ($do === 'save') {
            $id        = (int)($_POST['id'] ?? 0);
            $title     = trim($_POST['title'] ?? '');
            $link      = trim($_POST['link_url'] ?? '');
            $mediaType = ($_POST['media_type'] ?? 'image') === 'video' ? 'video' : 'image';
            $sortOrder = (int)($_POST['sort_order'] ?? 0);
            $isActive  = ((int)($_POST['is_active'] ?? 0) === 1) ? 1 : 0;
            $startsAt  = trim($_POST['starts_at'] ?? '') ?: null;
            $endsAt    = trim($_POST['ends_at'] ?? '') ?: null;

            $titleLength = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
            if ($title === '' || $titleLength > 120) {
                throw new RuntimeException('عنوان استوری باید بین ۱ تا ۱۲۰ نویسه باشد.');
            }
            if ($link !== '' && !preg_match('~^(?:/|https?://)~i', $link)) {
                throw new RuntimeException('لینک باید یک مسیر داخلی یا آدرس HTTP/HTTPS معتبر باشد.');
            }

            $coverPath = null;
            $mediaPath = null;

            if (!empty($_FILES['cover_image']['name'])) {
                $coverPath = upload_story_media($_FILES['cover_image'], 'image');
            }
            if (!empty($_FILES['media_file']['name'])) {
                $mediaPath = upload_story_media($_FILES['media_file'], $mediaType);
            }

            if ($id > 0) {
                $sql = "UPDATE story_highlights SET title=?, link_url=?,  
                        sort_order=?, is_active=?, starts_at=?, ends_at=?";
                $params = [$title, $link ?: null, $sortOrder, $isActive, $startsAt, $endsAt];

                // Keep the existing media type unless a replacement file is uploaded.  
                if ($mediaPath) {
                    $sql .= ", media_type=?, media_path=?";
                    $params[] = $mediaType;
                    $params[] = $mediaPath;
                }

                if ($coverPath) {
                    $sql .= ", cover_image=?";
                    $params[] = $coverPath;
                }
                $sql .= " WHERE id=?";
                $params[] = $id;
                db()->prepare($sql)->execute($params);
            } else {
                if (!$coverPath || !$mediaPath) {
                    throw new RuntimeException('برای استوری جدید، تصویر کاور و فایل اصلی استوری الزامی است.');
                }
                db()->prepare("  
                    INSERT INTO story_highlights  
                    (title, cover_image, media_type, media_path, link_url, sort_order, is_active, starts_at, ends_at)  
                    VALUES (?,?,?,?,?,?,?,?,?)  
                ")->execute([$title, $coverPath, $mediaType, $mediaPath, $link ?: null, $sortOrder, $isActive, $startsAt, $endsAt]);
            }

            $_SESSION['story_flash'] = ['type' => 'success', 'msg' => 'استوری با موفقیت ذخیره شد.'];
        } elseif ($do === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                db()->prepare("DELETE FROM story_highlights WHERE id=?")->execute([$id]);
            }
            $_SESSION['story_flash'] = ['type' => 'success', 'msg' => 'استوری حذف شد.'];
        }
    } catch (Throwable $e) {
        $_SESSION['story_flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
    }

    header('Location: /admin/stories');
    exit;
}

$flash = $_SESSION['story_flash'] ?? null;
unset($_SESSION['story_flash']);

$stories = db()->query("  
    SELECT * FROM story_highlights  
    ORDER BY sort_order ASC, id ASC  
")->fetchAll();

$activeMenu = 'stories';
$pageTitle  = 'استوری‌های صفحه اصلی';

ob_start();
?>
<style>
    /* Admin Story Highlights — scoped to stories.php only */
    .story-admin-page {
        width: 100%;
        max-width: 1180px;
        margin: 0 auto;
        padding: 12px 0 40px;
        color: #1f2d3d;
        direction: rtl
    }

    .story-admin-page * {
        box-sizing: border-box
    }

    /* ── Header ── */
    .story-admin-page .banner-page-head {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 20px;
        margin: 0 0 24px;
        padding-bottom: 18px;
        border-bottom: 2px solid #eef2f6
    }

    .story-admin-page .banner-page-head h2 {
        margin: 0 0 6px;
        color: #16222e;
        font-size: 22px;
        font-weight: 800;
        letter-spacing: -.2px
    }

    .story-admin-page .banner-page-head p {
        margin: 0;
        color: #7a8a99;
        font-size: 12.5px;
        line-height: 1.9;
        max-width: 560px
    }

    .story-admin-limit {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-width: 96px;
        padding: 10px 16px;
        border: 1px solid #e8dfd0;
        border-radius: 13px;
        background: #fbf8f2;
        color: #82643a
    }

    .story-admin-limit strong {
        font-size: 18px;
        line-height: 1.4
    }

    .story-admin-limit span {
        font-size: 10px
    }

    /* ── Flash alerts ── */
    .story-admin-page .story-alert {
        margin: 0 0 18px;
        padding: 13px 16px;
        border: 1px solid;
        border-radius: 12px;
        font-size: 12.5px;
        line-height: 1.9
    }

    .story-admin-page .story-alert-error {
        border-color: #f3c2bd;
        background: #fdf3f2;
        color: #9c3d35
    }

    .story-admin-page .story-alert-success {
        border-color: #bfe3cd;
        background: #eef9f2;
        color: #1a6b45
    }

    /* ── Cards ── */
    .story-admin-page .banner-card,
    .story-admin-page .banner-create {
        position: relative;
        margin: 0 0 18px;
        padding: 20px 22px;
        border: 1px solid #e6ebf1;
        border-radius: 16px;
        background: #fff;
        box-shadow: 0 1px 2px rgba(16, 30, 45, .04), 0 8px 24px -12px rgba(16, 30, 45, .08);
        transition: box-shadow .2s, border-color .2s
    }

    .story-admin-page .banner-card:hover {
        border-color: #d4dee7;
        box-shadow: 0 2px 4px rgba(16, 30, 45, .05), 0 14px 32px -12px rgba(16, 30, 45, .12)
    }

    .story-admin-page .banner-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin: 0 0 18px;
        padding-bottom: 14px;
        border-bottom: 1px solid #f0f3f7
    }

    .story-admin-page .banner-card-title {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0
    }

    .story-admin-page .banner-card-title strong {
        color: #1c2b3a;
        font-size: 14px;
        font-weight: 800
    }

    .story-number {
        display: grid;
        place-items: center;
        flex: 0 0 34px;
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #edf4f7;
        color: #426979;
        font-size: 12px;
        font-weight: 800
    }

    .story-admin-page .banner-meta {
        display: block;
        margin-top: 2px;
        color: #93a1af;
        font-size: 11px
    }

    .story-admin-page .banner-status {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 12px;
        border-radius: 999px;
        font-size: 10.5px;
        font-weight: 800
    }

    .story-admin-page .banner-status.active {
        background: #e8f7ee;
        color: #157347
    }

    .story-admin-page .banner-status.inactive {
        background: #f1f4f6;
        color: #7d8b97
    }

    /* ── Form grid ── */
    .story-admin-page .banner-form-grid {
        display: grid;
        gap: 14px
    }

    .story-admin-page .banner-three {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px
    }

    .story-admin-page .form-field {
        display: flex;
        flex-direction: column;
        gap: 6px;
        min-width: 0
    }

    .story-admin-page .form-field label {
        color: #4a5b6c;
        font-size: 11.5px;
        font-weight: 700
    }

    .story-admin-page .form-field input,
    .story-admin-page .form-field select {
        width: 100%;
        min-width: 0;
        height: 40px;
        padding: 8px 12px;
        border: 1px solid #dbe3eb;
        border-radius: 10px;
        outline: 0;
        background: #f8fafc;
        color: #1c2b3a;
        font: inherit;
        font-size: 12.5px;
        transition: border-color .15s, box-shadow .15s, background .15s
    }

    .story-admin-page .form-field input:hover,
    .story-admin-page .form-field select:hover {
        border-color: #c3d0dc
    }

    .story-admin-page .form-field input:focus,
    .story-admin-page .form-field select:focus {
        border-color: #4a7d96;
        background: #fff;
        box-shadow: 0 0 0 3px rgba(74, 125, 150, .14)
    }

    .story-admin-page .field-hint {
        color: #93a1af;
        font-size: 10px;
        line-height: 1.7
    }

    .story-admin-page .story-active-toggle {
        display: flex;
        align-items: center;
        gap: 8px;
        color: #4a5b6c;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer
    }

    .story-admin-page .story-active-toggle input {
        width: 16px;
        height: 16px;
        accent-color: #2e5d75;
        cursor: pointer
    }

    /* ── Media boxes ── */
    .story-admin-page .banner-media-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px
    }

    .story-admin-page .banner-media {
        display: flex;
        flex-direction: column;
        gap: 9px;
        min-width: 0;
        padding: 14px;
        border: 1px solid #e8edf2;
        border-radius: 12px;
        background: #fafbfc
    }

    .story-admin-page .banner-media-label {
        display: flex;
        align-items: center;
        justify-content: space-between;
        color: #42566a;
        font-size: 11.5px;
        font-weight: 700
    }

    .story-admin-page .banner-media-tag {
        padding: 2px 8px;
        border-radius: 20px;
        background: #eef3f6;
        color: #70818d;
        font-size: 9.5px;
        font-weight: 700
    }

    .story-admin-page .banner-preview {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        height: 130px;
        overflow: hidden;
        border: 1px solid #e5eaf0;
        border-radius: 10px;
        background: repeating-conic-gradient(#f2f5f8 0 25%, #e9eef3 0 50%) 0 0/16px 16px;
        color: #96a3b0;
        font-size: 10.5px
    }

    .story-admin-page .banner-preview img {
        display: block;
        width: 96px;
        height: 96px;
        border-radius: 50%;
        object-fit: cover;
        border: 3px solid #fff;
        box-shadow: 0 0 0 2px #d9a441, 0 4px 12px rgba(0, 0, 0, .12)
    }

    .story-admin-page .banner-preview img.banner-preview-media {
        width: 100%;
        height: 100%;
        border-radius: 8px;
        border: 0;
        box-shadow: none;
        object-fit: contain
    }

    .story-admin-page .banner-preview video {
        display: block;
        width: 100%;
        height: 100%;
        object-fit: contain;
        background: #0e141a;
        border-radius: 8px
    }

    .story-admin-page .banner-empty-preview {
        color: #96a3b0;
        font-size: 10.5px
    }

    .story-admin-page .banner-file {
        display: block;
        width: 100%;
        color: #64748b;
        font: inherit;
        font-size: 11px
    }

    .story-admin-page .banner-file::file-selector-button {
        margin-left: 8px;
        padding: 7px 12px;
        border: 1px solid #d5dfe7;
        border-radius: 8px;
        background: #fff;
        color: #3d5265;
        font: inherit;
        font-size: 10.5px;
        font-weight: 700;
        cursor: pointer;
        transition: background .15s
    }

    .story-admin-page .banner-file::file-selector-button:hover {
        background: #f0f4f7
    }

    /* ── Actions ── */
    .story-admin-page .banner-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px solid #f0f3f7
    }

    .story-admin-page .banner-save,
    .story-admin-page .banner-delete {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 38px;
        padding: 8px 18px;
        border: 1px solid transparent;
        border-radius: 10px;
        font-family: inherit;
        font-size: 11.5px;
        font-weight: 800;
        cursor: pointer;
        transition: background .15s, border-color .15s, transform .1s
    }

    .story-admin-page .banner-save:active,
    .story-admin-page .banner-delete:active {
        transform: translateY(1px)
    }

    .story-admin-page .banner-save {
        background: #2e5d75;
        border-color: #2e5d75;
        color: #fff
    }

    .story-admin-page .banner-save:hover {
        background: #234a5e;
        border-color: #234a5e
    }

    .story-admin-page .banner-delete {
        margin-inline-start: auto;
        min-height: 34px;
        padding: 6px 14px;
        border-color: #f0d4d0;
        background: #fff;
        color: #b04a42;
        font-size: 10.5px
    }

    .story-admin-page .banner-delete:hover {
        background: #fdf3f2;
        border-color: #e3a9a3
    }

    /* ── Create card ── */
    .story-admin-page .banner-create {
        background: linear-gradient(180deg, #fff, #f8fafc);
        border-style: dashed;
        border-color: #cfd9e2
    }

    .story-admin-page .banner-create-head {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px
    }

    .story-admin-page .banner-create-icon {
        display: grid;
        place-items: center;
        width: 38px;
        height: 38px;
        border-radius: 12px;
        background: #e8f1f5;
        color: #2e5d75;
        font-size: 22px;
        font-weight: 400
    }

    .story-admin-page .banner-create-head h3 {
        margin: 0 0 3px;
        color: #1c2b3a;
        font-size: 14px;
        font-weight: 800
    }

    .story-admin-page .banner-create-head p {
        margin: 0;
        color: #8494a2;
        font-size: 11px
    }

    .story-admin-page .banner-empty {
        margin-bottom: 18px;
        padding: 28px;
        border: 1px dashed #d3dde5;
        border-radius: 14px;
        background: #fafbfc;
        color: #7a8a99;
        font-size: 12.5px;
        text-align: center
    }

    .story-admin-page .banner-empty strong {
        display: block;
        color: #405362;
        font-size: 13px;
        margin-bottom: 4px
    }

    /* ── Responsive ── */
    @media(max-width:820px) {
        .story-admin-page .banner-three {
            grid-template-columns: 1fr
        }

        .story-admin-page .banner-media-grid {
            grid-template-columns: 1fr
        }

        .story-admin-page .banner-card,
        .story-admin-page .banner-create {
            padding: 14px
        }

        .story-admin-page .banner-page-head h2 {
            font-size: 18px
        }

        .story-admin-page .banner-delete {
            margin-inline-start: 0
        }

        .story-admin-page .banner-actions .banner-save {
            flex: 1
        }
    }
</style>

<div class="banner-page story-admin-page">
    <div class="banner-page-head">
        <div>
            <h2>استوری‌های صفحه اصلی</h2>
            <p>دایره‌های هایلایت بالای بنر صفحه اصلی. ویدیو: mp4/webm/mov/m4v/mkv تا ۶۰ مگابایت — کاور: jpg/png/webp/gif/avif تا ۱۵ مگابایت.</p>
        </div>
        <div class="story-admin-limit">
            <strong><?= count($stories) ?></strong>
            <span>استوری ثبت‌شده</span>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="story-alert story-alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>">
            <?= $h($flash['msg']) ?>
        </div>
    <?php endif; ?>

    <?php foreach ($stories as $i => $s): ?>
        <form method="post" enctype="multipart/form-data" class="banner-card">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="save">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">

            <div class="banner-card-head">
                <div class="banner-card-title">
                    <span class="story-number"><?= $i + 1 ?></span>
                    <div>
                        <strong><?= $h($s['title']) ?></strong>
                        <span class="banner-meta">#<?= (int)$s['id'] ?> — <?= $s['media_type'] === 'video' ? 'ویدیو' : 'تصویر' ?> — ترتیب <?= (int)$s['sort_order'] ?></span>
                    </div>
                </div>
                <span class="banner-status <?= (int)$s['is_active'] === 1 ? 'active' : 'inactive' ?>">
                    <?= (int)$s['is_active'] === 1 ? 'فعال' : 'غیرفعال' ?>
                </span>
            </div>

            <div class="banner-form-grid">
                <div class="banner-three">
                    <div class="form-field">
                        <label>عنوان (زیر دایره)</label>
                        <input type="text" name="title" value="<?= $h($s['title']) ?>" maxlength="120" required>
                    </div>
                    <div class="form-field">
                        <label>لینک (اختیاری)</label>
                        <input type="text" name="link_url" dir="ltr" value="<?= $h($s['link_url'] ?? '') ?>" placeholder="/products یا https://…">
                    </div>
                    <div class="form-field">
                        <label>ترتیب نمایش</label>
                        <input type="number" name="sort_order" min="0" value="<?= (int)$s['sort_order'] ?>">
                    </div>
                </div>

                <div class="banner-three">
                    <div class="form-field">
                        <label>نوع مدیا</label>
                        <select name="media_type">
                            <option value="image" <?= $s['media_type'] === 'image' ? 'selected' : '' ?>>تصویر</option>
                            <option value="video" <?= $s['media_type'] === 'video' ? 'selected' : '' ?>>ویدیو</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>شروع نمایش (اختیاری)</label>
                        <input type="text" name="starts_at" dir="ltr" value="<?= $h($s['starts_at'] ?? '') ?>" placeholder="2026-01-01 00:00:00">
                    </div>
                    <div class="form-field">
                        <label>پایان نمایش (اختیاری)</label>
                        <input type="text" name="ends_at" dir="ltr" value="<?= $h($s['ends_at'] ?? '') ?>" placeholder="2026-02-01 00:00:00">
                    </div>
                </div>

                <input type="hidden" name="is_active" value="0">
                <label class="story-active-toggle">
                    <input type="checkbox" name="is_active" value="1" <?= (int)$s['is_active'] === 1 ? 'checked' : '' ?>>
                    <span>نمایش فعال در صفحه اصلی</span>
                </label>

                <div class="banner-media-grid">
                    <div class="banner-media">
                        <div class="banner-media-label">
                            <span>تصویر کاور دایره</span>
                            <span class="banner-media-tag">jpg / png / webp / gif / avif</span>
                        </div>
                        <div class="banner-preview">
                            <?php if (!empty($s['cover_image'])): ?>
                                <img src="<?= $h($s['cover_image']) ?>" alt="">
                            <?php else: ?>
                                <span class="banner-empty-preview">کاور ثبت نشده</span>
                            <?php endif; ?>
                        </div>
                        <input class="banner-file" type="file" name="cover_image" accept="image/jpeg,image/png,image/webp,image/gif,image/avif,image/bmp">
                        <span class="field-hint">خالی بگذارید تا کاور فعلی حفظ شود.</span>
                    </div>
                    <div class="banner-media">
                        <div class="banner-media-label">
                            <span>فایل استوری (تصویر/ویدیو)</span>
                            <span class="banner-media-tag">حداکثر ۶۰MB</span>
                        </div>
                        <div class="banner-preview">
                            <?php if (!empty($s['media_path']) && $s['media_type'] === 'video'): ?>
                                <video src="<?= $h($s['media_path']) ?>" muted playsinline preload="metadata" controls></video>
                            <?php elseif (!empty($s['media_path'])): ?>
                                <img class="banner-preview-media" src="<?= $h($s['media_path']) ?>" alt="">
                            <?php else: ?>
                                <span class="banner-empty-preview">مدیا ثبت نشده</span>
                            <?php endif; ?>
                        </div>
                        <input class="banner-file" type="file" name="media_file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,video/x-m4v,video/x-matroska,video/x-msvideo,video/3gpp">
                        <span class="field-hint">خالی بگذارید تا فایل فعلی حفظ شود. ویدیوها پس از آپلود برای پخش روان بهینه می‌شوند.</span>
                    </div>
                </div>
            </div>

            <div class="banner-actions">
                <button type="submit" class="banner-save">ذخیره تغییرات</button>
                <button type="submit" name="do" value="delete" class="banner-delete"
                    onclick="return confirm('حذف این استوری؟');">حذف</button>
            </div>
        </form>
    <?php endforeach; ?>

    <?php if (empty($stories)): ?>
        <div class="banner-empty">
            <strong>هنوز استوری‌ای ثبت نشده است</strong>
            <span>اولین استوری را از فرم زیر اضافه کنید.</span>
        </div>
    <?php endif; ?>

    <div class="banner-create">
        <div class="banner-create-head">
            <div class="banner-create-icon">+</div>
            <div>
                <h3>افزودن استوری جدید</h3>
                <p>کاور مربعی پیشنهاد می‌شود (مثلاً ۳۰۰×۳۰۰) — در خروجی دایره‌ای نمایش داده می‌شود.</p>
            </div>
        </div>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="save">
            <input type="hidden" name="is_active" value="1">
            <div class="banner-form-grid">
                <div class="banner-three">
                    <div class="form-field">
                        <label>عنوان</label>
                        <input type="text" name="title" maxlength="120" required>
                    </div>
                    <div class="form-field">
                        <label>لینک (اختیاری)</label>
                        <input type="text" name="link_url" dir="ltr">
                    </div>
                    <div class="form-field">
                        <label>ترتیب نمایش</label>
                        <input type="number" name="sort_order" min="0" value="0">
                    </div>
                </div>
                <div class="form-field" style="max-width:220px">
                    <label>نوع مدیا</label>
                    <select name="media_type">
                        <option value="image">تصویر</option>
                        <option value="video">ویدیو</option>
                    </select>
                </div>
                <div class="banner-media-grid">
                    <div class="banner-media">
                        <div class="banner-media-label"><span>تصویر کاور دایره</span></div>
                        <input class="banner-file" type="file" name="cover_image" accept="image/jpeg,image/png,image/webp,image/gif,image/avif,image/bmp" required>
                    </div>
                    <div class="banner-media">
                        <div class="banner-media-label"><span>فایل استوری</span></div>
                        <input class="banner-file" type="file" name="media_file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,video/x-m4v,video/x-matroska,video/x-msvideo,video/3gpp" required>
                    </div>
                </div>
            </div>
            <div class="banner-actions">
                <button type="submit" class="banner-save">افزودن استوری</button>
            </div>
        </form>
    </div>
</div>
<?php
$content = ob_get_clean();
require_once ROOT_PATH . '/views/layouts/admin.php';
