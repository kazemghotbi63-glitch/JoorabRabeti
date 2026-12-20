<?php
/* Auto-detect bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/settings.php';
require_once ROOT_PATH . '/config/upload.php';

require_admin();

$errors  = [];
$success = '';

/* ═══ پردازش فرم ═══ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $labels = [
        'site_logo'          => 'لوگو اصلی',
        'site_favicon'       => 'Favicon',
        'og_default_image'   => 'og:image',
        'custom_order_image' => 'تصویر سفارش اختصاصی',
    ];

    $changed = 0;

    foreach ($labels as $key => $label) {

        if (empty($_FILES[$key]['name'])) {
            continue;
        }

        $result = upload_image_ex($_FILES[$key], 'brand');

        if (!$result['ok']) {
            $errors[] = $label . ': ' . $result['error'];
            continue;
        }

        /* حذف فایل قدیمی اگه توی uploads/brand بود */
        $oldPath = Setting::get($key, '');
        if ($oldPath && str_starts_with($oldPath, '/uploads/brand/')) {
            $oldFull = PUBLIC_PATH . $oldPath;
            if (is_file($oldFull)) {
                @unlink($oldFull);
            }
        }

        Setting::set($key, $result['path']);
        $changed++;
    }

    if (!$errors && $changed > 0) {
        $success = "✅ $changed تصویر با موفقیت ذخیره شد";
    } elseif (!$errors && $changed === 0) {
        $errors[] = 'هیچ فایلی انتخاب نشده بود';
    }
}

/* ═══ مقادیر فعلی ═══ */
$images = [
    'site_logo' => [
        'label' => 'لوگو اصلی هدر',
        'hint'  => 'JPG، PNG یا WebP — حداکثر ۲MB — مربع توصیه می‌شود',
        'value' => Setting::get('site_logo', '/Image/logo3.jpg'),
    ],
    'site_favicon' => [
        'label' => 'Favicon',
        'hint'  => 'آیکون کوچک تب مرورگر — مربع (مثلاً 512×512)',
        'value' => Setting::get('site_favicon', '/Image/logo3.jpg'),
    ],
    'og_default_image' => [
        'label' => 'og:image پیش‌فرض',
        'hint'  => 'تصویری که در اشتراک‌گذاری واتساپ/تلگرام نمایش داده می‌شود',
        'value' => Setting::get('og_default_image', '/Image/logo3.jpg'),
    ],
    'custom_order_image' => [
        'label' => 'تصویر سفارش اختصاصی',
        'hint'  => 'تصویر بخش «سفارش اختصاصی» در صفحهٔ اصلی',
        'value' => Setting::get('custom_order_image', '/Image/1.webp'),
    ],
];

$adminPageTitle = 'تنظیمات برند';
$activeMenu     = 'brand-settings';

ob_start();
?>



<section class="bs-page">

    <header class="bs-head">
        <h1>🎨 تنظیمات برند</h1>
        <p>لوگو، favicon و تصاویر اشتراک‌گذاری سایت را از اینجا مدیریت کنید</p>
    </header>

    <?php if ($success): ?>
        <div class="bs-alert bs-alert-success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="bs-alert bs-alert-error">
            <strong>خطاها:</strong>
            <ul>
                <?php foreach ($errors as $e): ?>
                    <li><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>

        <div class="bs-grid">
            <?php foreach ($images as $key => $img): ?>
                <div class="bs-card">
                    <div class="bs-card-head">
                        <strong><?= htmlspecialchars($img['label'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <small><?= htmlspecialchars($img['hint'], ENT_QUOTES, 'UTF-8') ?></small>
                    </div>

                    <div class="bs-preview" id="preview_<?= $key ?>">
                        <img src="<?= htmlspecialchars($img['value'], ENT_QUOTES, 'UTF-8') ?>"
                            alt=""
                            onerror="this.parentElement.classList.add('is-empty')">
                    </div>

                    <div class="bs-upload">
                        <input type="file"
                            name="<?= $key ?>"
                            id="file_<?= $key ?>"
                            accept="image/jpeg,image/png,image/webp"
                            onchange="bsFileChange('<?= $key ?>')">

                        <label for="file_<?= $key ?>" class="bs-upload-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                <polyline points="17 8 12 3 7 8"></polyline>
                                <line x1="12" y1="3" x2="12" y2="15"></line>
                            </svg>
                            انتخاب فایل
                        </label>

                        <span class="bs-filename" id="name_<?= $key ?>">فایلی انتخاب نشده</span>
                    </div>

                    <div class="bs-path"><?= htmlspecialchars($img['value'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="bs-actions">
            <button type="submit" class="bs-btn bs-btn-primary">
                💾 ذخیره تغییرات
            </button>
        </div>
    </form>

</section>

<script>
    function bsFileChange(key) {
        var input = document.getElementById('file_' + key);
        var nameEl = document.getElementById('name_' + key);
        var preview = document.getElementById('preview_' + key);

        if (!input.files || !input.files[0]) {
            nameEl.textContent = 'فایلی انتخاب نشده';
            return;
        }

        var file = input.files[0];
        nameEl.textContent = file.name;

        var reader = new FileReader();
        reader.onload = function(e) {
            preview.classList.remove('is-empty');
            var img = preview.querySelector('img');
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    }
</script>

<?php
$content = ob_get_clean();
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-brand-settings.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-brand-settings.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
