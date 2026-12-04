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

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

const STORY_VIDEO_MAX_BYTES = 50 * 1024 * 1024; // 50MB  
const STORY_UPLOAD_DIR = 'assets/uploads/stories';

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
        throw new RuntimeException('آپلود فایل کامل نشد؛ حجم فایل یا محدودیت سرور را بررسی کنید.');
    }

    $allowed = $kind === 'video'
        ? ['mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime']
        : ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowed[$ext])) {
        throw new RuntimeException('فرمت فایل مجاز نیست.');
    }

    $maxBytes = $kind === 'video' ? STORY_VIDEO_MAX_BYTES : 10 * 1024 * 1024;
    if ((int)($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException($kind === 'video' ? 'حجم ویدیو بیش از ۵۰ مگابایت است.' : 'حجم تصویر کاور بیش از ۱۰ مگابایت است.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowed, true)) {
        throw new RuntimeException('نوع فایل معتبر نیست.');
    }

    $dir = ROOT_PATH . '/public/' . STORY_UPLOAD_DIR;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $name = 'story_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('آپلود ناموفق بود.');
    }

    return '/' . STORY_UPLOAD_DIR . '/' . $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

        header('Location: /admin/stories');
        exit;
    }

    if ($do === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            db()->prepare("DELETE FROM story_highlights WHERE id=?")->execute([$id]);
        }
        header('Location: /admin/stories');
        exit;
    }
}

$stories = db()->query("  
    SELECT * FROM story_highlights  
    ORDER BY sort_order ASC, id ASC  
")->fetchAll();

$activeMenu = 'stories';
$pageTitle  = 'استوری‌های صفحه اصلی';

ob_start();
?>
<div class="banner-page">
    <div class="banner-page-head">
        <div>
            <h2>استوری‌های صفحه اصلی</h2>
            <p>دایره‌های هایلایت بالای بنر صفحه اصلی. ویدیو: mp4/webm/mov تا ۵۰ مگابایت.</p>
        </div>
    </div>

    <?php foreach ($stories as $s): ?>
        <form method="post" enctype="multipart/form-data" class="banner-card">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="save">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">

            <div class="banner-card-head">
                <div class="banner-card-title">
                    <strong>استوری #<?= (int)$s['id'] ?></strong>
                    <span class="banner-meta">ترتیب <?= (int)$s['sort_order'] ?> — <?= $h($s['media_type']) ?></span>
                </div>
                <span class="banner-status <?= (int)$s['is_active'] === 1 ? 'active' : 'inactive' ?>">
                    ● <?= (int)$s['is_active'] === 1 ? 'فعال' : 'غیرفعال' ?>
                </span>
            </div>

            <div class="banner-form-grid">
                <div class="form-field">
                    <label>عنوان (زیر دایره)</label>
                    <input type="text" name="title" value="<?= $h($s['title']) ?>">
                </div>

                <div class="banner-three">
                    <div class="form-field">
                        <label>لینک (اختیاری)</label>
                        <input type="text" name="link_url" dir="ltr" value="<?= $h($s['link_url'] ?? '') ?>">
                    </div>
                    <div class="form-field">
                        <label>نوع مدیا</label>
                        <select name="media_type">
                            <option value="image" <?= $s['media_type'] === 'image' ? 'selected' : '' ?>>تصویر</option>
                            <option value="video" <?= $s['media_type'] === 'video' ? 'selected' : '' ?>>ویدیو</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>ترتیب نمایش</label>
                        <input type="number" name="sort_order" min="0" value="<?= (int)$s['sort_order'] ?>">
                    </div>
                </div>

                <div class="banner-three">
                    <div class="form-field">
                        <label>شروع نمایش (اختیاری)</label>
                        <input type="text" name="starts_at" dir="ltr" value="<?= $h($s['starts_at'] ?? '') ?>" placeholder="2026-01-01 00:00:00">
                    </div>
                    <div class="form-field">
                        <label>پایان نمایش (اختیاری)</label>
                        <input type="text" name="ends_at" dir="ltr" value="<?= $h($s['ends_at'] ?? '') ?>" placeholder="2026-02-01 00:00:00">
                    </div>
                    <div class="form-field">
                        <label>وضعیت</label>
                        <select name="is_active">
                            <option value="1" <?= (int)$s['is_active'] === 1 ? 'selected' : '' ?>>فعال</option>
                            <option value="0" <?= (int)$s['is_active'] === 0 ? 'selected' : '' ?>>غیرفعال</option>
                        </select>
                    </div>
                </div>

                <div class="banner-media-grid">
                    <div class="banner-media">
                        <div class="banner-media-label"><span>تصویر کاور دایره</span></div>
                        <div class="banner-preview">
                            <?php if (!empty($s['cover_image'])): ?>
                                <img src="<?= $h($s['cover_image']) ?>" alt="">
                            <?php else: ?>
                                <span class="banner-empty-preview">کاور ثبت نشده</span>
                            <?php endif; ?>
                        </div>
                        <input class="banner-file" type="file" name="cover_image" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="banner-media">
                        <div class="banner-media-label"><span>فایل استوری (تصویر/ویدیو)</span></div>
                        <div class="banner-preview">
                            <?php if (!empty($s['media_path']) && $s['media_type'] === 'video'): ?>
                                <video src="<?= $h($s['media_path']) ?>" muted style="max-width:100%;max-height:100%"></video>
                            <?php elseif (!empty($s['media_path'])): ?>
                                <img src="<?= $h($s['media_path']) ?>" alt="">
                            <?php else: ?>
                                <span class="banner-empty-preview">مدیا ثبت نشده</span>
                            <?php endif; ?>
                        </div>
                        <input class="banner-file" type="file" name="media_file" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime">
                        <span class="field-hint">ویدیو: mp4/webm/mov — حداکثر ۵۰MB</span>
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
        <div class="banner-empty">هنوز استوری‌ای ثبت نشده است.</div>
    <?php endif; ?>

    <div class="banner-create">
        <div class="banner-create-head">
            <div class="banner-create-icon">+</div>
            <div>
                <h3>افزودن استوری جدید</h3>
                <p>کاور مربعی/دایره‌ای پیشنهاد می‌شود (مثلاً ۳۰۰×۳۰۰).</p>
            </div>
        </div>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="save">
            <div class="banner-form-grid">
                <div class="form-field">
                    <label>عنوان</label>
                    <input type="text" name="title" required>
                </div>
                <div class="banner-three">
                    <div class="form-field">
                        <label>لینک (اختیاری)</label>
                        <input type="text" name="link_url" dir="ltr">
                    </div>
                    <div class="form-field">
                        <label>نوع مدیا</label>
                        <select name="media_type">
                            <option value="image">تصویر</option>
                            <option value="video">ویدیو</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>ترتیب نمایش</label>
                        <input type="number" name="sort_order" min="0" value="0">
                    </div>
                </div>
                <input type="hidden" name="is_active" value="1">
                <div class="banner-media-grid">
                    <div class="banner-media">
                        <div class="banner-media-label"><span>تصویر کاور دایره</span></div>
                        <input class="banner-file" type="file" name="cover_image" accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <div class="banner-media">
                        <div class="banner-media-label"><span>فایل استوری</span></div>
                        <input class="banner-file" type="file" name="media_file" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" required>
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