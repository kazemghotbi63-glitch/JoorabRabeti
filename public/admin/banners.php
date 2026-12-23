<?php
/* Auto-detect bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
// banners.php

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/upload.php';

require_admin();

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$normalizeBannerLink = static function ($value): string {
    $value = trim((string)$value);

    if ($value === '') {
        return '/products';
    }

    // مسیر داخلی سایت مجاز است؛ آدرس‌های protocol-relative و نویسه‌های کنترلی رد می‌شوند.
    if (
        isset($value[0]) &&
        $value[0] === '/' &&
        substr($value, 0, 2) !== '//' &&
        !preg_match('/[\x00-\x20]/', $value) &&
        strpos($value, '\\') === false
    ) {
        return $value;
    }

    // لینک خارجی فقط با پروتکل امن HTTP یا HTTPS پذیرفته می‌شود.
    $parts = parse_url($value);
    if (
        is_array($parts) &&
        isset($parts['scheme'], $parts['host']) &&
        in_array(strtolower($parts['scheme']), ['http', 'https'], true) &&
        filter_var($value, FILTER_VALIDATE_URL)
    ) {
        return $value;
    }

    return '/products';
};


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();


    $do = $_POST['do'] ?? '';

    // ============================================================
    // ذخیره / افزودن بنر
    // ============================================================
    if ($do === 'save') {

        $id        = (int)($_POST['id'] ?? 0);
        $link      = $normalizeBannerLink($_POST['link'] ?? '/products');
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $isActive  = ((int)($_POST['is_active'] ?? 0) === 1) ? 1 : 0;

        $desktopImgPath = null;
        $mobileImgPath  = null;

        // --------------------------------------------------------
        // آپلود تصویر دسکتاپ
        // --------------------------------------------------------
        if (
            isset($_FILES['image']) &&
            !empty($_FILES['image']['name'])
        ) {
            $desktopImgPath = upload_image(
                $_FILES['image'],
                'products'
            );
        }

        // --------------------------------------------------------
        // آپلود تصویر موبایل
        // --------------------------------------------------------
        if (
            isset($_FILES['mobile_image']) &&
            !empty($_FILES['mobile_image']['name'])
        ) {
            $mobileImgPath = upload_image(
                $_FILES['mobile_image'],
                'products'
            );
        }

        // --------------------------------------------------------
        // ویرایش بنر موجود
        // --------------------------------------------------------
        if ($id > 0) {

            $sql = "
                UPDATE banners
                SET
                    link = ?,
                    sort_order = ?,
                    is_active = ?
            ";

            $params = [
                $link,
                $sortOrder,
                $isActive
            ];

            if ($desktopImgPath) {
                $sql .= ", image_path = ?";
                $params[] = $desktopImgPath;
            }

            if ($mobileImgPath) {
                $sql .= ", mobile_image_path = ?";
                $params[] = $mobileImgPath;
            }

            $sql .= " WHERE id = ? AND position = 'hero'";
            $params[] = $id;

            db()->prepare($sql)->execute($params);
        } else {

            // ----------------------------------------------------
            // افزودن بنر جدید
            // ----------------------------------------------------
            db()->prepare("
                INSERT INTO banners
                (
                    title,
                    subtitle,
                    image_path,
                    mobile_image_path,
                    link,
                    position,
                    sort_order,
                    is_active
                )
                VALUES (?, ?, ?, ?, ?, 'hero', ?, ?)
            ")->execute([
                '',
                null,
                $desktopImgPath,
                $mobileImgPath,
                $link,
                $sortOrder,
                $isActive
            ]);
        }

        header('Location: /admin/banners');
        exit;
    }

    // ============================================================
    // حذف بنر
    // ============================================================
    if ($do === 'delete') {

        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {
            db()->prepare("
                DELETE FROM banners
                WHERE id = ?
                  AND position = 'hero'
            ")->execute([$id]);
        }

        header('Location: /admin/banners');
        exit;
    }
}

// ================================================================
// دریافت تمام بنرهای Hero
// ================================================================
$banners = db()->query("
    SELECT *
    FROM banners
    WHERE position = 'hero'
    ORDER BY sort_order ASC, id ASC
")->fetchAll();

$activeMenu = 'banners';
$pageTitle  = 'بنر صفحه اصلی';

ob_start();
?>



<div class="banner-page">

    <!-- ========================================================
         عنوان صفحه
    ========================================================= -->

    <div class="banner-page-head">
        <div>
            <h2>بنرهای صفحه اصلی</h2>
            <p>
                تصاویر دسکتاپ و موبایل را جداگانه تنظیم کنید تا هر دستگاه
                نسخه مناسب را نمایش دهد.
            </p>
        </div>
    </div>

    <!-- ========================================================
         بنرهای موجود
    ========================================================= -->

    <?php if (!empty($banners)): ?>

        <?php foreach ($banners as $b): ?>

            <form
                method="post"
                enctype="multipart/form-data"
                class="banner-card">
                <?= csrf_field() ?>

                <input type="hidden" name="do" value="save">
                <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">

                <!-- سربرگ -->
                <div class="banner-card-head">

                    <div class="banner-card-title">
                        <strong>
                            بنر #<?= (int)$b['id'] ?>
                        </strong>

                        <span class="banner-meta">
                            ترتیب <?= (int)$b['sort_order'] ?>
                        </span>
                    </div>

                    <?php if ((int)$b['is_active'] === 1): ?>

                        <span class="banner-status active">
                            ● فعال
                        </span>

                    <?php else: ?>

                        <span class="banner-status inactive">
                            ● غیرفعال
                        </span>

                    <?php endif; ?>

                </div>

                <div class="banner-form-grid">

                    <!-- لینک مقصد + ترتیب + وضعیت -->
                    <div class="banner-three">

                        <div class="form-field">

                            <label>لینک مقصد بنر</label>

                            <input
                                type="text"
                                name="link"
                                dir="ltr"
                                value="<?= $h($b['link'] ?? '/products') ?>">
                            <span class="field-hint">با کلیک روی تصویر بنر، این آدرس باز می‌شود.</span>

                        </div>

                        <div class="form-field">

                            <label>ترتیب نمایش</label>

                            <input
                                type="number"
                                name="sort_order"
                                min="0"
                                value="<?= (int)$b['sort_order'] ?>">

                            <span class="field-hint">
                                عدد کمتر = نمایش زودتر
                            </span>

                        </div>

                        <div class="form-field">

                            <label>وضعیت</label>

                            <select name="is_active">

                                <option
                                    value="1"
                                    <?= (int)$b['is_active'] === 1 ? 'selected' : '' ?>>
                                    فعال
                                </option>

                                <option
                                    value="0"
                                    <?= (int)$b['is_active'] === 0 ? 'selected' : '' ?>>
                                    غیرفعال
                                </option>

                            </select>

                        </div>

                    </div>

                    <!-- تصاویر -->
                    <div class="banner-media-grid">

                        <!-- دسکتاپ -->
                        <div class="banner-media">

                            <div class="banner-media-label">
                                <span>تصویر دسکتاپ</span>
                                <span class="banner-media-badge">
                                    Desktop
                                </span>
                            </div>

                            <div class="banner-preview">

                                <?php if (!empty($b['image_path'])): ?>

                                    <img
                                        src="<?= $h($b['image_path']) ?>"
                                        alt="">

                                <?php else: ?>

                                    <span class="banner-empty-preview">
                                        تصویر دسکتاپ ثبت نشده
                                    </span>

                                <?php endif; ?>

                            </div>

                            <input
                                class="banner-file"
                                type="file"
                                name="image"
                                accept="image/jpeg,image/png,image/webp">

                            <span class="field-hint">
                                پیشنهاد: 1600×800 یا 1200×600 پیکسل
                            </span>

                        </div>

                        <!-- موبایل -->
                        <div class="banner-media">

                            <div class="banner-media-label">
                                <span>تصویر موبایل</span>
                                <span class="banner-media-badge">
                                    Mobile
                                </span>
                            </div>

                            <div class="banner-preview mobile-preview">

                                <?php if (!empty($b['mobile_image_path'])): ?>

                                    <img
                                        src="<?= $h($b['mobile_image_path']) ?>"
                                        alt="">

                                <?php else: ?>

                                    <span class="banner-empty-preview">
                                        تصویر موبایل ثبت نشده
                                    </span>

                                <?php endif; ?>

                            </div>

                            <input
                                class="banner-file"
                                type="file"
                                name="mobile_image"
                                accept="image/jpeg,image/png,image/webp">

                            <span class="field-hint">
                                پیشنهاد: 800×1000 یا 1080×1350 پیکسل
                            </span>

                        </div>

                    </div>

                    <span class="field-hint">
                        اگر تصویر جدیدی انتخاب نکنید، تصویر قبلی حفظ می‌شود.
                        بهتر است نسخه موبایل، کادر و ترکیب‌بندی مخصوص خودش را داشته باشد.
                    </span>

                </div>

                <!-- دکمه‌ها -->
                <div class="banner-actions">

                    <button
                        type="submit"
                        class="banner-save">
                        ذخیره تغییرات
                    </button>

                    <button
                        type="submit"
                        name="do"
                        value="delete"
                        class="banner-delete"
                        onclick="return confirm('آیا از حذف این بنر مطمئن هستید؟');">
                        حذف بنر
                    </button>

                </div>

            </form>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="banner-empty">
            هنوز هیچ بنر Hero ثبت نشده است.
        </div>

    <?php endif; ?>

    <!-- ========================================================
         افزودن بنر جدید
    ========================================================= -->

    <div class="banner-create">

        <div class="banner-create-head">

            <div class="banner-create-icon">
                +
            </div>

            <div>
                <h3>افزودن بنر جدید</h3>
                <p>
                    برای بهترین نمایش، نسخه دسکتاپ و موبایل را جداگانه بارگذاری کنید.
                </p>
            </div>

        </div>

        <form
            method="post"
            enctype="multipart/form-data">
            <?= csrf_field() ?>

            <input
                type="hidden"
                name="do"
                value="save">

            <div class="banner-form-grid">

                    <!-- لینک مقصد + ترتیب + وضعیت -->
                <div class="banner-three">

                    <div class="form-field">

                        <label>لینک مقصد بنر</label>

                        <input
                            type="text"
                            name="link"
                            dir="ltr"
                            value="/products">
                            <span class="field-hint">با کلیک روی تصویر بنر، این آدرس باز می‌شود.</span>

                    </div>

                    <div class="form-field">

                        <label>ترتیب نمایش</label>

                        <input
                            type="number"
                            name="sort_order"
                            min="0"
                            value="0">

                    </div>

                    <div class="form-field">

                        <label>وضعیت</label>

                        <select name="is_active">

                            <option value="1" selected>
                                فعال
                            </option>

                            <option value="0">
                                غیرفعال
                            </option>

                        </select>

                    </div>

                </div>

                <!-- تصاویر جدید -->
                <div class="banner-media-grid">

                    <div class="banner-media">

                        <div class="banner-media-label">
                            <span>تصویر دسکتاپ</span>
                            <span class="banner-media-badge">
                                Desktop
                            </span>
                        </div>

                        <div class="banner-preview">
                            <span class="banner-empty-preview">
                                انتخاب تصویر دسکتاپ
                            </span>
                        </div>

                        <input
                            class="banner-file"
                            type="file"
                            name="image"
                            accept="image/jpeg,image/png,image/webp"
                            required>

                        <span class="field-hint">
                            پیشنهاد: 1600×800 یا 1200×600 پیکسل
                        </span>

                    </div>

                    <div class="banner-media">

                        <div class="banner-media-label">
                            <span>تصویر موبایل</span>
                            <span class="banner-media-badge">
                                Mobile
                            </span>
                        </div>

                        <div class="banner-preview mobile-preview">
                            <span class="banner-empty-preview">
                                انتخاب تصویر موبایل
                            </span>
                        </div>

                        <input
                            class="banner-file"
                            type="file"
                            name="mobile_image"
                            accept="image/jpeg,image/png,image/webp">

                        <span class="field-hint">
                            پیشنهاد: 800×1000 یا 1080×1350 پیکسل
                        </span>

                    </div>

                </div>

                <span class="field-hint">
                    تصویر موبایل اختیاری است؛ اگر نداشته باشید، در مرحله بعد می‌توانیم
                    fallback خودکار به تصویر دسکتاپ اضافه کنیم.
                </span>

            </div>

            <div class="banner-actions">

                <button
                    type="submit"
                    class="banner-save">
                    افزودن بنر
                </button>

            </div>

        </form>

    </div>

</div>

<?php
$content = ob_get_clean();

$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-banners.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-banners.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
?>
