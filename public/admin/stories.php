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
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-stories-page.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-stories-page.css') . '">';
require_once ROOT_PATH . '/views/layouts/admin.php';
