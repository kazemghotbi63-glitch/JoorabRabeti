<?php

declare(strict_types=1);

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
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/upload.php';

require_admin();

$db = db();

$error   = '';
$success = '';

/* ═══════════════════════════════════════════════════════════
   عملیات POST
   ═══════════════════════════════════════════════════════════ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $do = $_POST['do'] ?? '';

    /* ─── افزودن ─── */
    if ($do === 'add') {

        $name      = trim($_POST['name'] ?? '');
        $metaTitle = trim((string)($_POST['meta_title'] ?? ''));
        $metaDescription = trim((string)($_POST['meta_description'] ?? ''));
        $seoIntro = trim((string)($_POST['seo_intro'] ?? ''));
        $icon      = trim($_POST['icon'] ?? '');
        $sortOrder = max(0, (int)($_POST['sort_order'] ?? 99));
        $parentId  = (int)($_POST['parent_id'] ?? 0);
        $parentId  = $parentId > 0 ? $parentId : null;

        if (
            mb_strlen($name) < 2
            || mb_strlen($metaTitle) > 200
            || mb_strlen($metaDescription) > 320
            || mb_strlen($seoIntro) > 12000
        ) {
            $error = 'نام دسته‌بندی یا اطلاعات سئوی آن معتبر نیست.';
        } else {

            /* اگر والد ارسال شده، باید واقعاً یک دستهٔ ریشه باشد */
            if ($parentId !== null) {
                $stmt = $db->prepare("SELECT id FROM categories WHERE id = ? AND parent_id IS NULL LIMIT 1");
                $stmt->execute([$parentId]);
                if (!$stmt->fetchColumn()) {
                    $parentId = null;
                }
            }

            $imagePath = upload_image($_FILES['icon_img'] ?? [], 'categories');
            if ($icon === '') $icon = '🧦';

            $maxId = (int)$db->query("SELECT COALESCE(MAX(id),0) FROM categories")->fetchColumn();
            $slug  = 'cat-' . ($maxId + 1);

            $db->prepare("
                INSERT INTO categories
                    (name, slug, meta_title, meta_description, seo_intro, icon, image_path, sort_order, parent_id, is_active)
                VALUES
                    (?,?,?,?,?,?,?,?,?,1)
            ")->execute([$name, $slug, $metaTitle ?: null, $metaDescription ?: null, $seoIntro ?: null, $icon, $imagePath, $sortOrder, $parentId]);

            header('Location: /admin/categories?success=added');
            exit;
        }
    }

    /* ─── ویرایش ─── */
    if ($do === 'edit') {

        $id        = (int)($_POST['id'] ?? 0);
        $name      = trim($_POST['name'] ?? '');
        $metaTitle = trim((string)($_POST['meta_title'] ?? ''));
        $metaDescription = trim((string)($_POST['meta_description'] ?? ''));
        $seoIntro = trim((string)($_POST['seo_intro'] ?? ''));
        $icon      = trim($_POST['icon'] ?? '');
        $sortOrder = max(0, (int)($_POST['sort_order'] ?? 99));
        $parentId  = (int)($_POST['parent_id'] ?? 0);
        $parentId  = $parentId > 0 ? $parentId : null;

        if (
            $id <= 0
            || mb_strlen($name) < 2
            || mb_strlen($metaTitle) > 200
            || mb_strlen($metaDescription) > 320
            || mb_strlen($seoIntro) > 12000
        ) {
            $error = 'اطلاعات ویرایش یا فیلدهای سئو نامعتبر است.';
        } else {

            /* جلوگیری از حلقه: نه خودش، نه زیرمجموعه‌اش */
            if ($parentId === $id) {
                $error = 'یک دسته نمی‌تواند والد خودش باشد.';
            } elseif ($parentId !== null && self_is_descendant($db, $parentId, $id)) {
                $error = 'یک دسته نمی‌تواند زیرمجموعه‌ی خودش شود.';
            } else {

                $stmt = $db->prepare("SELECT icon, image_path FROM categories WHERE id=? LIMIT 1");
                $stmt->execute([$id]);
                $category = $stmt->fetch();

                if (!$category) {
                    $error = 'دسته‌بندی پیدا نشد.';
                } else {

                    $imagePath = trim($category['image_path'] ?? '');
                    $newImagePath = upload_image($_FILES['icon_img'] ?? [], 'categories');
                    if ($newImagePath) $imagePath = $newImagePath;

                    if ($icon === '') {
                        $oldIcon = trim($category['icon'] ?? '');
                        /* آیکون قبلی اگر مسیر عکس است، با ایموجی پیش‌فرض جایگزین کن */
                        $icon = (substr($oldIcon, 0, 9) === '/uploads/')
                            ? '🧦'
                            : $oldIcon;
                    }

                    $db->prepare("
                        UPDATE categories
                        SET name=?, meta_title=?, meta_description=?, seo_intro=?,
                            icon=?, image_path=?, sort_order=?, parent_id=?
                        WHERE id=?
                    ")->execute([
                        $name,
                        $metaTitle ?: null,
                        $metaDescription ?: null,
                        $seoIntro ?: null,
                        $icon,
                        $imagePath !== '' ? $imagePath : null,
                        $sortOrder,
                        $parentId,
                        $id
                    ]);

                    header('Location: /admin/categories?success=edited');
                    exit;
                }
            }
        }
    }

    /* ─── فعال/غیرفعال ─── */
    if ($do === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $db->prepare("UPDATE categories SET is_active = 1 - is_active WHERE id=?")
                ->execute([$id]);
            header('Location: /admin/categories?success=toggle');
            exit;
        }
    }

    /* ─── حذف ─── */
    if ($do === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {

            $stmt = $db->prepare("SELECT COUNT(*) FROM products WHERE category_id=?");
            $stmt->execute([$id]);
            $productCount = (int)$stmt->fetchColumn();

            $stmt = $db->prepare("SELECT COUNT(*) FROM categories WHERE parent_id=?");
            $stmt->execute([$id]);
            $childCount = (int)$stmt->fetchColumn();

            if ($productCount > 0) {
                $error = 'این دسته دارای ' . number_format($productCount) . ' محصول است و قابل حذف نیست.';
            } elseif ($childCount > 0) {
                $error = 'این دسته ' . $childCount . ' زیرمجموعه دارد. اول زیرمجموعه‌ها را منتقل یا حذف کنید.';
            } else {
                $db->prepare("DELETE FROM categories WHERE id=?")->execute([$id]);
                header('Location: /admin/categories?success=deleted');
                exit;
            }
        }
    }

    /* ─── جابه‌جایی ترتیب (▲▼) — فقط بین هم‌خانواده‌ها ─── */
    if ($do === 'move') {

        $id  = (int)($_POST['id'] ?? 0);
        $dir = ($_POST['dir'] ?? '') === 'up' ? 'up' : 'down';

        $stmt = $db->prepare("SELECT id, sort_order, parent_id FROM categories WHERE id=? LIMIT 1");
        $stmt->execute([$id]);
        $current = $stmt->fetch();

        if ($current) {

            if ($current['parent_id'] === null) {
                $parentClause = "parent_id IS NULL";
                $bindParent = [];
            } else {
                $parentClause = "parent_id = ?";
                $bindParent = [(int)$current['parent_id']];
            }

            if ($dir === 'up') {
                $stmt = $db->prepare("
                    SELECT id, sort_order FROM categories
                    WHERE $parentClause AND sort_order < ?
                    ORDER BY sort_order DESC, id DESC LIMIT 1
                ");
            } else {
                $stmt = $db->prepare("
                    SELECT id, sort_order FROM categories
                    WHERE $parentClause AND sort_order > ?
                    ORDER BY sort_order ASC, id ASC LIMIT 1
                ");
            }

            $stmt->execute(array_merge($bindParent, [(int)$current['sort_order']]));
            $neighbor = $stmt->fetch();

            if ($neighbor) {
                $db->prepare("UPDATE categories SET sort_order = -1 WHERE id=?")
                    ->execute([$current['id']]);

                $db->prepare("UPDATE categories SET sort_order = ? WHERE id=?")
                    ->execute([(int)$current['sort_order'], $neighbor['id']]);

                $db->prepare("UPDATE categories SET sort_order = ? WHERE id=?")
                    ->execute([(int)$neighbor['sort_order'], $current['id']]);
            }
        }

        header('Location: /admin/categories');
        exit;
    }
}

/* ─── پیام موفقیت ─── */
if (isset($_GET['success'])) {
    $success = [
        'added'   => 'دسته‌بندی اضافه شد.',
        'edited'  => 'دسته‌بندی ویرایش شد.',
        'deleted' => 'حذف شد.',
        'toggle'  => 'وضعیت تغییر کرد.',
    ][$_GET['success']] ?? '';
}

/* ═══════════════════════════════════════════════════════════
   توابع کمکی
   ═══════════════════════════════════════════════════════════ */

/**
 * چک می‌کند که $candidate زیرمجموعه‌ی $ancestor باشد یا نه.
 */
function self_is_descendant(PDO $db, int $candidate, int $ancestor): bool
{
    $cur = $candidate;
    $guard = 0;

    while ($cur > 0 && $guard < 50) {

        $stmt = $db->prepare("SELECT parent_id FROM categories WHERE id=? LIMIT 1");
        $stmt->execute([$cur]);
        $row = $stmt->fetch();

        if (!$row) return false;

        $parent = $row['parent_id'];
        if ($parent === null) return false;
        if ((int)$parent === $ancestor) return true;

        $cur = (int)$parent;
        $guard++;
    }

    return false;
}

/**
 * لیست دسته‌های اصلی (ریشه) + فرزندهای هر یک + تعداد محصولات تجمیعی.
 */
function load_category_hierarchy(PDO $db): array
{
    $rows = $db->query("
        SELECT
            c.*,
            (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS own_products
        FROM categories c
        ORDER BY c.sort_order ASC, c.id ASC
    ")->fetchAll();

    $roots    = [];
    $children = [];   // parentId => [rows]

    foreach ($rows as $r) {
        if ($r['parent_id'] === null) {
            $roots[] = $r;
        } else {
            $children[(int)$r['parent_id']][] = $r;
        }
    }

    /* محاسبهٔ تعداد محصولات تجمیعی هر والد */
    foreach ($roots as &$root) {
        $childRows = $children[(int)$root['id']] ?? [];
        $childSum  = (int)$root['own_products'];
        foreach ($childRows as $ch) {
            $childSum += (int)$ch['own_products'];
        }
        $root['product_count'] = $childSum;
    }
    unset($root);

    return [$roots, $children];
}

[$rootCategories, $childrenByParent] = load_category_hierarchy($db);

$activeMenu = 'categories';
$pageTitle  = 'دسته‌بندی‌ها';

/* آماده‌سازی دادهٔ فرم در حالت خطا (برای بازگردانی مقادیر) */
$lastForm = [
    'name'       => '',
    'meta_title' => '',
    'meta_description' => '',
    'seo_intro' => '',
    'icon'       => '',
    'sort_order' => 99,
    'parent_id'  => 0,
];

ob_start();
?>



<div class="cat-page">

    <?php if ($error): ?>
        <div class="cat-alert error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="cat-alert success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <!-- ═══════════════════════════════════════════════════════════
         بخش ۱: دسته‌های اصلی (ریشه)
         ═══════════════════════════════════════════════════════════ -->
    <div class="cat-section">

        <div class="cat-section-head">
            <h2>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 5.5A1.5 1.5 0 0 1 5.5 4H10l2 2h6.5A1.5 1.5 0 0 1 20 7.5v11a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18.5v-13Z" />
                </svg>
                دسته‌های اصلی
            </h2>
            <span class="cat-section-count"><?= count($rootCategories) ?> دسته</span>
        </div>

        <div class="cat-section-body">

            <?php if (empty($rootCategories)): ?>
                <div class="cat-empty-state">
                    هنوز هیچ دستهٔ اصلی ثبت نشده است.<br>
                    از فرم زیر اولین دستهٔ اصلی (مثلاً «مردانه»، «زنانه»، «بچگانه») را اضافه کنید.
                </div>
            <?php else: ?>

                <div class="cat-root-grid">

                    <?php foreach ($rootCategories as $root):

                        $rootId    = (int)$root['id'];
                        $imagePath = trim($root['image_path'] ?? '');
                        $iconVal   = trim($root['icon'] ?? '');
                        if (substr($iconVal, 0, 9) === '/uploads/') $iconVal = '🧦';

                        $childRows = $childrenByParent[$rootId] ?? [];
                        $childCount = count($childRows);
                        $isActive  = (int)$root['is_active'] === 1;
                        $sortOrder = (int)$root['sort_order'];
                    ?>

                        <div class="cat-root-card <?= $isActive ? '' : 'is-inactive' ?>">

                            <span class="cat-badge-status <?= $isActive ? 'on' : 'off' ?>">
                                <?= $isActive ? 'فعال' : 'غیرفعال' ?>
                            </span>

                            <div class="cat-root-thumb">
                                <?php if ($imagePath !== ''): ?>
                                    <img src="<?= htmlspecialchars($imagePath, ENT_QUOTES, 'UTF-8') ?>" alt="">
                                <?php else: ?>
                                    <span class="emoji"><?= htmlspecialchars($iconVal ?: '🧦', ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="cat-root-name"><?= htmlspecialchars($root['name'], ENT_QUOTES, 'UTF-8') ?></div>

                            <div class="cat-root-meta">
                                <span>📦 <?= number_format((int)$root['product_count']) ?> محصول</span>
                                <span>↳ <?= $childCount ?> زیرمجموعه</span>
                                <span>#=<?= $sortOrder ?></span>
                            </div>

                            <div class="cat-root-actions">

                                <button type="button"
                                   class="btn btn-add-sub cat-add-sub-btn cat-add-sub-btn--root"
                                    data-parent-id="<?= $rootId ?>"
                                    data-parent-name="<?= htmlspecialchars($root['name'], ENT_QUOTES, 'UTF-8') ?>"
                                   >
                                    + افزودن زیرمجموعه
                                </button>

                                <div class="cat-root-btnrow">
                                    <button type="button" class="btn cat-edit-btn cat-edit-btn--small"
                                        data-id="<?= $rootId ?>"
                                        data-name="<?= htmlspecialchars($root['name'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-meta-title="<?= htmlspecialchars($root['meta_title'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        data-meta-description="<?= htmlspecialchars($root['meta_description'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        data-seo-intro="<?= htmlspecialchars($root['seo_intro'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        data-icon="<?= htmlspecialchars($iconVal, ENT_QUOTES, 'UTF-8') ?>"
                                        data-sort="<?= $sortOrder ?>"
                                        data-parent="0"
                                       >
                                        ✏️ ویرایش
                                    </button>

                                    <form class="cat-inline-form" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="do" value="move">
                                        <input type="hidden" name="id" value="<?= $rootId ?>">
                                        <input type="hidden" name="dir" value="up">
                                        <button type="submit" title="بالا" class="btn cat-sort-button">▲</button>
                                    </form>

                                    <form class="cat-inline-form" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="do" value="move">
                                        <input type="hidden" name="id" value="<?= $rootId ?>">
                                        <input type="hidden" name="dir" value="down">
                                        <button type="submit" title="پایین" class="btn cat-sort-button">▼</button>
                                    </form>

                                    <form class="cat-inline-form" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="do" value="toggle">
                                        <input type="hidden" name="id" value="<?= $rootId ?>">
                                        <button class="btn cat-toggle-button">
                                            <?= $isActive ? 'غیرفعال' : 'فعال' ?>
                                        </button>
                                    </form>

                                    <form class="cat-inline-form" method="post" onsubmit="return confirm('حذف «<?= htmlspecialchars($root['name'], ENT_QUOTES, 'UTF-8') ?>»؟');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="do" value="delete">
                                        <input type="hidden" name="id" value="<?= $rootId ?>">
                                        <button class="btn cat-delete-button">🗑</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <!-- فرم افزودن دستهٔ اصلی (بدون فیلد والد) -->
            <div class="cat-import-panel">
                <h3 class="cat-panel-title">
                    ➕ افزودن دستهٔ اصلی جدید
                </h3>

                <form method="post" enctype="multipart/form-data" class="cat-add-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="add">
                    <input type="hidden" name="parent_id" value="0">

                    <div>
                        <label class="pf-field-label">نام دستهٔ اصلی</label>
                        <input type="text" name="name" required placeholder="مثلاً: مردانه"
                            value="<?= htmlspecialchars($lastForm['name'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div>
                        <label class="pf-field-label">عنوان سئو (اختیاری)</label>
                        <input type="text" name="meta_title" maxlength="200" value="<?= htmlspecialchars($lastForm['meta_title'], ENT_QUOTES, 'UTF-8') ?>" placeholder="عنوان اختصاصی صفحه دسته‌بندی">
                    </div>

                    <div>
                        <label class="pf-field-label">توضیحات سئو (اختیاری)</label>
                        <textarea name="meta_description" rows="2" maxlength="320" placeholder="خلاصه اختصاصی برای نتیجه گوگل"><?= htmlspecialchars($lastForm['meta_description'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="cat-field-full">
                        <label class="pf-field-label">معرفی دسته‌بندی برای مشتری و گوگل</label>
                        <textarea name="seo_intro" rows="4" maxlength="12000" placeholder="توضیح واقعی درباره محصولات، کاربردها، جنس‌ها و شرایط خرید عمده این دسته..."><?= htmlspecialchars($lastForm['seo_intro'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        <small class="field-hint">اگر خالی بماند، معرفی کوتاه از نام دسته و تعداد واقعی محصولات فعال ساخته می‌شود. برای متن اختصاصی، فقط ویژگی‌های تأییدشده همین دسته را بنویسید.</small>
                    </div>

                    <div>
                        <label class="pf-field-label">ایموجی</label>
                        <input class="cat-icon-input" type="text" name="icon" placeholder="🧦">
                    </div>

                    <div>
                        <label class="pf-field-label">عکس (اختیاری)</label>
                        <input class="cat-file-input" type="file" name="icon_img" accept="image/jpeg,image/png,image/webp">
                    </div>

                    <div>
                        <label class="pf-field-label">ترتیب</label>
                        <input class="cat-order-input" type="number" name="sort_order" value="99" min="0">
                    </div>

                    <button type="submit" class="btn btn-orange cat-add-submit cat-submit-button">
                        + افزودن دسته
                    </button>
                </form>
            </div>

        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════════
         بخش ۲: زیرمجموعه‌ها (نمای کلی، تفکیک‌شده بر اساس والد)
         ═══════════════════════════════════════════════════════════ -->
    <div class="cat-section">

        <div class="cat-section-head">
            <h2>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 17V7l-3 3" />
                    <path d="M9 7h6" />
                    <path d="M15 7v10l3-3" />
                </svg>
                زیرمجموعه‌ها (بر اساس دستهٔ اصلی)
            </h2>
            <span class="cat-section-count">
                <?= number_format(array_sum(array_map('count', $childrenByParent))) ?> زیرمجموعه
            </span>
        </div>

        <div class="cat-section-body">

            <?php if (empty($rootCategories)): ?>
                <div class="cat-empty-state--compact">
                    ابتدا یک دستهٔ اصلی بسازید تا بتوانید زیرمجموعه اضافه کنید.
                </div>
            <?php else: ?>
                <?php foreach ($rootCategories as $root):
                    $rootId = (int)$root['id'];
                    $childRows = $childrenByParent[$rootId] ?? [];
                ?>
                    <div class="cat-sub-wrap <?= empty($childRows) ? 'is-empty' : '' ?> "
                       >

                        <div class="cat-sub-head">
                            <h4>
                                <?= htmlspecialchars($root['name'], ENT_QUOTES, 'UTF-8') ?>
                                <span>(<?= count($childRows) ?> زیرمجموعه)</span>
                            </h4>
                            <button type="button" class="btn btn-add-sub cat-add-sub-btn cat-add-sub-btn--compact"
                                data-parent-id="<?= $rootId ?>"
                                data-parent-name="<?= htmlspecialchars($root['name'], ENT_QUOTES, 'UTF-8') ?>"
                               >
                                + افزودن زیرمجموعه
                            </button>
                        </div>

                        <?php if (empty($childRows)): ?>
                            <div class="cat-help-text">
                                هنوز زیرمجموعه‌ای برای این دسته ثبت نشده است.
                            </div>
                        <?php else: ?>
                            <div class="cat-sub-list">
                                <?php foreach ($childRows as $ch):
                                    $chImage = trim($ch['image_path'] ?? '');
                                    $chIcon  = trim($ch['icon'] ?? '');
                                    if (substr($chIcon, 0, 9) === '/uploads/') $chIcon = '🧦';
                                    $chActive = (int)$ch['is_active'] === 1;
                                ?>
                                    <div class="cat-sub-item <?= $chActive ? '' : 'is-inactive' ?>">

                                        <div class="cat-sub-thumb">
                                            <?php if ($chImage !== ''): ?>
                                                <img src="<?= htmlspecialchars($chImage, ENT_QUOTES, 'UTF-8') ?>" alt="">
                                            <?php else: ?>
                                                <span class="emoji"><?= htmlspecialchars($chIcon ?: '🧦', ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="cat-sub-info">
                                            <div class="cat-sub-name"><?= htmlspecialchars($ch['name'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <div class="cat-sub-meta">
                                                <span>📦 <?= number_format((int)$ch['own_products']) ?> محصول</span>
                                                <span>#= <?= (int)$ch['sort_order'] ?></span>
                                            </div>
                                        </div>

                                        <div class="cat-sub-actions">
                                            <button type="button" class="btn cat-edit-btn"
                                                data-id="<?= (int)$ch['id'] ?>"
                                                data-name="<?= htmlspecialchars($ch['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-meta-title="<?= htmlspecialchars($ch['meta_title'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-meta-description="<?= htmlspecialchars($ch['meta_description'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-seo-intro="<?= htmlspecialchars($ch['seo_intro'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-icon="<?= htmlspecialchars($chIcon, ENT_QUOTES, 'UTF-8') ?>"
                                                data-sort="<?= (int)$ch['sort_order'] ?>"
                                                data-parent="<?= $rootId ?>"
                                                title="ویرایش">✏️</button>

                                            <form class="cat-inline-form" method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="do" value="move">
                                                <input type="hidden" name="id" value="<?= (int)$ch['id'] ?>">
                                                <input type="hidden" name="dir" value="up">
                                                <button type="submit" title="انتقال به بالا" class="btn">▲</button>
                                            </form>

                                            <form class="cat-inline-form" method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="do" value="move">
                                                <input type="hidden" name="id" value="<?= (int)$ch['id'] ?>">
                                                <input type="hidden" name="dir" value="down">
                                                <button type="submit" title="انتقال به پایین" class="btn">▼</button>
                                            </form>

                                            <form class="cat-inline-form" method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="do" value="toggle">
                                                <input type="hidden" name="id" value="<?= (int)$ch['id'] ?>">
                                                <button type="submit" title="<?= $chActive ? 'غیرفعال کردن' : 'فعال کردن' ?>" class="btn">
                                                    <?= $chActive ? '👁️' : '🔇' ?>
                                                </button>
                                            </form>

                                            <form class="cat-inline-form" method="post"
                                                onsubmit="return confirm('حذف «<?= htmlspecialchars($ch['name'], ENT_QUOTES, 'UTF-8') ?>»؟');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="do" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$ch['id'] ?>">
                                                <button type="submit" class="btn" title="حذف">🗑</button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════════════════════════
     مودال افزودن زیرمجموعه
     ═══════════════════════════════════════════════════════════ -->
<div id="addSubModal" class="cat-modal-overlay">
    <div class="cat-modal">

        <div class="cat-modal-head">
            <h3 id="addSubTitle">افزودن زیرمجموعه</h3>
            <button type="button" class="cat-modal-close" id="addSubClose" aria-label="بستن">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6L6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="cat-modal-body">

            <form method="post" enctype="multipart/form-data" id="addSubForm">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="add">
                <input type="hidden" name="parent_id" id="addSubParentId" value="0">

                <div class="cat-modal-field">
                    <label>نام زیرمجموعه <span class="cat-danger-text">*</span></label>
                    <input type="text" name="name" required placeholder="مثلاً: جوراب ساق‌بلند">
                </div>

                <div class="cat-modal-field">
                    <label>عنوان سئو (اختیاری)</label>
                    <input type="text" name="meta_title" maxlength="200" placeholder="عنوان اختصاصی صفحه دسته‌بندی">
                </div>

                <div class="cat-modal-field">
                    <label>توضیحات سئو (اختیاری)</label>
                    <textarea name="meta_description" rows="2" maxlength="320" placeholder="خلاصه اختصاصی برای نتیجه گوگل"></textarea>
                </div>

                <div class="cat-modal-field">
                    <label>معرفی دسته‌بندی برای مشتری و گوگل</label>
                    <textarea name="seo_intro" rows="4" maxlength="12000" placeholder="توضیح واقعی درباره محصولات، کاربردها، جنس‌ها و شرایط خرید عمده این دسته..."></textarea>
                    <small class="field-hint">در صورت خالی بودن، معرفی کوتاه بر اساس نام دسته و تعداد واقعی محصولات فعال ساخته می‌شود؛ ویژگی غیرواقعی وارد نکنید.</small>
                </div>

                <div class="cat-modal-row">
                    <div class="cat-modal-field">
                        <label>ایموجی</label>
                        <input class="cat-icon-input" type="text" name="icon" placeholder="🧦">
                    </div>
                    <div class="cat-modal-field">
                        <label>ترتیب</label>
                        <input class="cat-order-input" type="number" name="sort_order" value="99" min="0">
                    </div>
                </div>

                <div class="cat-modal-field">
                    <label>تصویر (اختیاری)</label>
                    <div class="cat-modal-file">
                        <label class="cat-file-btn" for="addSubImg">انتخاب تصویر</label>
                        <input type="file" name="icon_img" id="addSubImg"
                            accept="image/jpeg,image/png,image/webp" hidden>
                        <span class="cat-file-name" id="addSubImgName">تصویری انتخاب نشده</span>
                    </div>
                </div>

                <div class="cat-modal-actions">
                    <button type="button" class="btn" id="addSubCancel">انصراف</button>
                    <button type="submit" class="btn btn-orange">+ افزودن زیرمجموعه</button>
                </div>
            </form>

            <!-- لیست زیرمجموعه‌های موجود این والد -->
            <div class="cat-modal-existing">
                <h4>زیرمجموعه‌های موجود این دسته:</h4>
                <div class="cat-modal-existing-list" id="addSubExisting"></div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     مودال ویرایش
     ═══════════════════════════════════════════════════════════ -->
<div id="editCategoryModal" class="cat-modal-overlay">
    <div class="cat-modal">

        <div class="cat-modal-head">
            <h3>ویرایش دسته‌بندی</h3>
            <button type="button" class="cat-modal-close" id="editCatClose" aria-label="بستن">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6L6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="cat-modal-body">
            <form method="post" enctype="multipart/form-data" id="editCategoryForm">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="edit">
                <input type="hidden" name="id" id="edit_category_id">

                <div class="cat-modal-field">
                    <label>نام دسته‌بندی <span class="cat-danger-text">*</span></label>
                    <input type="text" name="name" id="edit_category_name" required>
                </div>

                <div class="cat-modal-field">
                    <label>عنوان سئو (Meta Title)</label>
                    <input type="text" name="meta_title" id="edit_category_meta_title" maxlength="200">
                </div>

                <div class="cat-modal-field">
                    <label>توضیحات سئو (Meta Description)</label>
                    <textarea name="meta_description" id="edit_category_meta_description" rows="2" maxlength="320"></textarea>
                </div>

                <div class="cat-modal-field">
                    <label>معرفی دسته‌بندی برای مشتری و گوگل</label>
                    <textarea name="seo_intro" id="edit_category_seo_intro" rows="4" maxlength="12000"></textarea>
                    <small class="field-hint">متن دستی بر متن خودکار اولویت دارد؛ فقط اطلاعات واقعی محصولات همین دسته را درج کنید.</small>
                </div>

                <div class="cat-modal-field" id="edit_parent_field">
                    <label>دستهٔ اصلی والد</label>
                    <select name="parent_id" id="edit_category_parent">
                        <option value="0">— این یک زیرمجموعهٔ مستقل است —</option>
                        <?php foreach ($rootCategories as $c): ?>
                            <option value="<?= (int)$c['id'] ?>">
                                <?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="cat-field-hint">
                        اگر این دسته خودش «دستهٔ اصلی» است، این گزینه را روی «مستقل» بگذارید.
                    </small>
                </div>

                <div class="cat-modal-row">
                    <div class="cat-modal-field">
                        <label>ایموجی</label>
                        <input class="cat-icon-input" type="text" name="icon" id="edit_category_icon" placeholder="🧦">
                    </div>
                    <div class="cat-modal-field">
                        <label>ترتیب</label>
                        <input class="cat-order-input" type="number" name="sort_order" id="edit_category_sort" min="0">
                    </div>
                </div>

                <div class="cat-modal-field">
                    <label>تصویر جدید (اختیاری)</label>
                    <div class="cat-modal-file">
                        <label class="cat-file-btn" for="edit_category_img">انتخاب تصویر</label>
                        <input type="file" name="icon_img" id="edit_category_img"
                            accept="image/jpeg,image/png,image/webp" hidden>
                        <span class="cat-file-name" id="edit_category_img_name">تصویری انتخاب نشده</span>
                    </div>
                    <small class="cat-field-hint">
                        اگر تصویر جدید انتخاب کنید، جایگزین تصویر فعلی می‌شود.
                    </small>
                </div>

                <div class="cat-modal-actions">
                    <button type="button" class="btn" id="editCatCancel">انصراف</button>
                    <button type="submit" class="btn btn-orange">💾 ذخیره تغییرات</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     دادهٔ زیرمجموعه‌ها برای JS
     ═══════════════════════════════════════════════════════════ -->
<script>
    (function() {
        'use strict';

        /* نقشهٔ parentId => [زیرمجموعه‌ها] — برای نمایش در مودال افزودن */
        var childrenByParent = <?= json_encode(
                                    array_map(function ($kids) {
                                        return array_map(function ($k) {
                                            return [
                                                'id'     => (int)$k['id'],
                                                'name'   => $k['name'],
                                                'icon'   => (substr((string)($k['icon'] ?? ''), 0, 9) === '/uploads/') ? '🧦' : ((string)($k['icon'] ?? '')),
                                                'image'  => (string)($k['image_path'] ?? ''),
                                                'count'  => (int)$k['own_products'],
                                                'active' => (int)$k['is_active'] === 1,
                                            ];
                                        }, $kids);
                                    }, $childrenByParent),
                                    JSON_UNESCAPED_UNICODE
                                ) ?>;

        /* ─── عناصر مشترک ─── */
        function openModal(id) {
            var el = document.getElementById(id);
            if (el) el.classList.add('is-open');
        }

        function closeModal(id) {
            var el = document.getElementById(id);
            if (el) el.classList.remove('is-open');
        }

        /* ─── مودال افزودن زیرمجموعه ─── */
        var addSubBtns = document.querySelectorAll('.cat-add-sub-btn');
        addSubBtns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                var pid = parseInt(btn.dataset.parentId, 10);
                var pname = btn.dataset.parentName || '';

                document.getElementById('addSubParentId').value = pid;
                document.getElementById('addSubTitle').textContent = 'افزودن زیرمجموعه به «' + pname + '»';

                /* پاک کردن فرم */
                var form = document.getElementById('addSubForm');
                form.reset();
                document.getElementById('addSubParentId').value = pid;
                document.getElementById('addSubImgName').textContent = 'تصویری انتخاب نشده';

                /* پر کردن لیست زیرمجموعه‌های موجود این والد */
                var list = document.getElementById('addSubExisting');
                var kids = childrenByParent[pid] || [];
                if (!kids.length) {
                    list.innerHTML = '<div class="cat-modal-existing-empty">هنوز زیرمجموعه‌ای ثبت نشده است.</div>';
                } else {
                    list.innerHTML = kids.map(function(k) {
                        var thumb = k.image ?
                            '<img class="cat-option-thumb" src="' + k.image + '" alt="">' :
                            '<span class="emoji">' + (k.icon || '🧦') + '</span>';
                        return '<div class="cat-modal-existing-item ' + (k.active ? '' : 'is-inactive') + '">' +
                            thumb +
                            '<b class="cat-option-name">' + k.name + '</b>' +
                            '<span class="cat-muted-meta">' + k.count + ' محصول</span>' +
                            '</div>';
                    }).join('');
                }

                openModal('addSubModal');
            });
        });

        document.getElementById('addSubClose').addEventListener('click', function() {
            closeModal('addSubModal');
        });
        document.getElementById('addSubCancel').addEventListener('click', function() {
            closeModal('addSubModal');
        });
        document.getElementById('addSubModal').addEventListener('click', function(e) {
            if (e.target === this) closeModal('addSubModal');
        });

        /* نمایش نام فایل انتخاب‌شده */
        var addSubImg = document.getElementById('addSubImg');
        addSubImg.addEventListener('change', function() {
            var name = (addSubImg.files && addSubImg.files.length) ?
                addSubImg.files[0].name :
                'تصویری انتخاب نشده';
            document.getElementById('addSubImgName').textContent = name;
        });

        /* ─── مودال ویرایش ─── */
        var editBtns = document.querySelectorAll('.cat-edit-btn');
        editBtns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = btn.dataset.id;
                var name = btn.dataset.name || '';
                var metaTitle = btn.dataset.metaTitle || '';
                var metaDescription = btn.dataset.metaDescription || '';
                var seoIntro = btn.dataset.seoIntro || '';
                var icon = btn.dataset.icon || '';
                var sort = btn.dataset.sort || 99;
                var parent = btn.dataset.parent || 0;

                document.getElementById('edit_category_id').value = id;
                document.getElementById('edit_category_name').value = name;
                document.getElementById('edit_category_meta_title').value = metaTitle;
                document.getElementById('edit_category_meta_description').value = metaDescription;
                document.getElementById('edit_category_seo_intro').value = seoIntro;
                document.getElementById('edit_category_icon').value = icon;
                document.getElementById('edit_category_sort').value = sort;
                document.getElementById('edit_category_parent').value = parent;

                /* اگر والد = 0 یعنی این یک دستهٔ اصلی است → فیلد والد را مخفی کن */
                var parentField = document.getElementById('edit_parent_field');
                parentField.hidden = parseInt(parent, 10) === 0;

                /* پاک کردن انتخاب فایل قبلی */
                document.getElementById('edit_category_img_name').textContent = 'تصویری انتخاب نشده';

                openModal('editCategoryModal');
            });
        });

        document.getElementById('editCatClose').addEventListener('click', function() {
            closeModal('editCategoryModal');
        });
        document.getElementById('editCatCancel').addEventListener('click', function() {
            closeModal('editCategoryModal');
        });
        document.getElementById('editCategoryModal').addEventListener('click', function(e) {
            if (e.target === this) closeModal('editCategoryModal');
        });

        /* نمایش نام فایل در مودال ویرایش */
        var editImg = document.getElementById('edit_category_img');
        editImg.addEventListener('change', function() {
            var name = (editImg.files && editImg.files.length) ?
                editImg.files[0].name :
                'تصویری انتخاب نشده';
            document.getElementById('edit_category_img_name').textContent = name;
        });

        /* ESC برای بستن مودال‌ها */
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal('addSubModal');
                closeModal('editCategoryModal');
            }
        });
    })();
</script>

<?php
$content = ob_get_clean();
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-categories.css?v=' . (int) @filemtime(ROOT_PATH . '/public/assets/css/admin-categories.css') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
