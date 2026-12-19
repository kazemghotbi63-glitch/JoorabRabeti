<?php
declare(strict_types=1);

/* Rabeti — مدیریت برندهای محصولات */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_admin();

$db = db();
$errors = [];
$success = '';
$editId = (int)($_GET['edit'] ?? 0);
$editBrand = null;

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

try {
    $db->query("SELECT id FROM brand_profiles LIMIT 1");
    $db->query("SELECT alias_value FROM brand_profile_aliases LIMIT 1");
} catch (Throwable $e) {
    http_response_code(500);
    $pageTitle = 'مدیریت برندهای محصولات';
    ob_start();
    echo '<div class="admin-card">جداول برندها در دیتابیس پیدا نشدند. ابتدا Migration شماره 080 را اجرا کنید.</div>';
    $content = ob_get_clean();
    require ROOT_PATH . '/views/layouts/admin.php';
    exit;
}

$categories = $db->query("SELECT name FROM categories WHERE parent_id IS NULL AND is_active = 1 ORDER BY sort_order, name")->fetchAll(PDO::FETCH_COLUMN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $key = strtolower(trim((string)($_POST['brand_key'] ?? '')));
        $hasLandingPage = isset($_POST['has_landing_page']) ? 1 : 0;
        $slugInput = strtolower(trim((string)($_POST['slug'] ?? '')));
        $slug = $hasLandingPage ? $slugInput : null;
        $nameFa = trim((string)($_POST['name_fa'] ?? ''));
        $nameEn = strtoupper(trim((string)($_POST['name_en'] ?? '')));
        $rootCategory = trim((string)($_POST['root_category_name'] ?? ''));
        $sort = max(0, (int)($_POST['sort_order'] ?? 0));
        $active = isset($_POST['is_active']) ? 1 : 0;
        $aliasesRaw = trim((string)($_POST['aliases'] ?? ''));

        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,39}$/', $key)) $errors[] = 'شناسه برند باید انگلیسی و شامل حروف کوچک، عدد، خط تیره یا زیرخط باشد (حداقل ۲ و حداکثر ۴۰ نویسه).';
        if ($hasLandingPage && !preg_match('/^[a-z0-9][a-z0-9-]{1,79}$/', $slugInput)) $errors[] = 'برای انتشار صفحه اختصاصی، آدرس صفحه الزامی است و باید فقط شامل حروف انگلیسی کوچک، عدد و خط تیره باشد.';
        if (!$hasLandingPage) $slug = null;
        if ($nameFa === '' || $nameEn === '') $errors[] = 'نام فارسی و نام انگلیسی برند الزامی است.';
        if ($rootCategory === '') $errors[] = 'دسته‌بندی اصلی مرتبط با برند را انتخاب کنید.';

        $aliasesInput = preg_split('/[\r\n,،]+/u', $aliasesRaw) ?: [];
        // دیتابیس با collation غیرحساس به حروف کار می‌کند؛ تکرارهای Adidas/ADIDAS
        // را پیش از INSERT با همان منطق حذف می‌کنیم.
        $aliasMap = [];
        foreach ($aliasesInput as $aliasValue) {
            $aliasValue = trim((string)$aliasValue);
            if ($aliasValue !== '') $aliasMap[strtolower($aliasValue)] = $aliasValue;
        }
        $aliasMap[strtolower($nameEn)] = $nameEn;
        $aliases = array_values($aliasMap);

        if (!$errors) {
            try {
                $db->beginTransaction();
                $dup = $db->prepare("SELECT id, brand_key, name_en, name_fa, slug FROM brand_profiles
                    WHERE id <> ? AND (
                        LOWER(brand_key) = LOWER(?) OR
                        LOWER(name_en) = LOWER(?) OR
                        (? IS NOT NULL AND LOWER(slug) = LOWER(?))
                    ) LIMIT 1");
                $dup->execute([$id, $key, $nameEn, $slug, $slug]);
                $duplicateBrand = $dup->fetch(PDO::FETCH_ASSOC);
                if ($duplicateBrand) {
                    $duplicateFields = [];
                    if (strcasecmp((string)$duplicateBrand['brand_key'], $key) === 0) $duplicateFields[] = 'شناسه برند';
                    if (strcasecmp((string)$duplicateBrand['name_en'], $nameEn) === 0) $duplicateFields[] = 'نام انگلیسی';
                    if ($slug !== null && strcasecmp((string)$duplicateBrand['slug'], $slug) === 0) $duplicateFields[] = 'آدرس صفحه';
                    throw new RuntimeException('این اطلاعات قبلاً برای برند «' . $duplicateBrand['name_fa'] . '» ثبت شده است: ' . implode('، ', $duplicateFields) . '. لطفاً اطلاعات را اصلاح کنید.');
                }

                $aliasCheck = $db->prepare("SELECT bpa.alias_value, bp.name_fa
                    FROM brand_profile_aliases bpa
                    INNER JOIN brand_profiles bp ON bp.id = bpa.brand_profile_id
                    WHERE bpa.brand_profile_id <> ?
                      AND LOWER(TRIM(bpa.alias_value)) = LOWER(TRIM(?))
                    LIMIT 1");
                foreach ($aliases as $alias) {
                    $aliasCheck->execute([$id, $alias]);
                    $aliasOwner = $aliasCheck->fetch(PDO::FETCH_ASSOC);
                    if ($aliasOwner) {
                        throw new RuntimeException('مقدار جایگزین «' . $alias . '» قبلاً به برند «' . $aliasOwner['name_fa'] . '» اختصاص داده شده است. این مقدار را از برند قبلی بررسی کنید یا نام جایگزین دیگری وارد کنید.');
                    }
                }

                if ($id > 0) {
                    $check = $db->prepare("SELECT id FROM brand_profiles WHERE id = ? LIMIT 1");
                    $check->execute([$id]);
                    if (!$check->fetchColumn()) throw new RuntimeException('برند موردنظر پیدا نشد.');
                    $db->prepare("UPDATE brand_profiles SET brand_key=?, slug=?, name_fa=?, name_en=?, root_category_name=?, has_landing_page=?, sort_order=?, is_active=?, updated_at=NOW() WHERE id=?")
                        ->execute([$key, $slug, $nameFa, $nameEn, $rootCategory, $hasLandingPage, $sort, $active, $id]);
                    $brandId = $id;
                } else {
                    $db->prepare("INSERT INTO brand_profiles (brand_key, slug, name_fa, name_en, root_category_name, has_landing_page, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?)")
                        ->execute([$key, $slug, $nameFa, $nameEn, $rootCategory, $hasLandingPage, $sort, $active]);
                    $brandId = (int)$db->lastInsertId();
                }

                $db->prepare("DELETE FROM brand_profile_aliases WHERE brand_profile_id = ?")->execute([$brandId]);
                $ins = $db->prepare("INSERT INTO brand_profile_aliases (brand_profile_id, alias_value) VALUES (?, ?)");
                foreach ($aliases as $alias) $ins->execute([$brandId, $alias]);
                $db->commit();
                header('Location: /admin/product-brands?saved=1');
                exit;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                if ($e instanceof RuntimeException) {
                    $errors[] = $e->getMessage();
                } elseif ($e instanceof PDOException && (string)$e->getCode() === '23000') {
                    $errors[] = 'اطلاعات تکراری است. شناسه برند، نام انگلیسی، آدرس صفحه یا یکی از مقادیر جایگزین قبلاً ثبت شده است. اطلاعات برندهای موجود را بررسی کنید.';
                } else {
                    $errors[] = 'ذخیره برند انجام نشد. لطفاً اطلاعات را بررسی کنید و دوباره تلاش کنید.';
                }
                error_log('Product brand save failed: ' . $e->getMessage());
            }
        }
        $editBrand = ['id'=>$id,'brand_key'=>$key,'slug'=>$slug,'has_landing_page'=>$hasLandingPage,'name_fa'=>$nameFa,'name_en'=>$nameEn,'root_category_name'=>$rootCategory,'sort_order'=>$sort,'is_active'=>$active,'aliases_text'=>implode("\n",$aliases)];
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) $db->prepare("UPDATE brand_profiles SET is_active = 1 - is_active, updated_at=NOW() WHERE id=?")->execute([$id]);
        header('Location: /admin/product-brands?status=changed');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $db->prepare("SELECT id, name_en FROM brand_profiles WHERE id=? LIMIT 1");
        $stmt->execute([$id]);
        $brand = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($brand) {
            $stmt = $db->prepare("SELECT alias_value FROM brand_profile_aliases WHERE brand_profile_id=?");
            $stmt->execute([$id]);
            $aliases = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $aliases[] = (string)$brand['name_en'];
            $aliases = array_values(array_unique($aliases));
            $placeholders = implode(',', array_fill(0, count($aliases), '?'));
            $stmt = $db->prepare("SELECT COUNT(*) FROM products WHERE brand IN ($placeholders)");
            $stmt->execute($aliases);
            $used = (int)$stmt->fetchColumn();
            if ($used > 0) {
                $errors[] = "این برند به {$used} محصول متصل است؛ برای حفظ ارتباط محصولات، حذف آن مجاز نیست. به‌جای حذف، برند را غیرفعال کنید.";
            } else {
                $db->prepare("DELETE FROM brand_profiles WHERE id=?")->execute([$id]);
                header('Location: /admin/product-brands?deleted=1');
                exit;
            }
        }
    }
}

if (!$editBrand && $editId > 0) {
    $stmt = $db->prepare("SELECT * FROM brand_profiles WHERE id=? LIMIT 1");
    $stmt->execute([$editId]);
    $editBrand = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($editBrand) {
        $stmt = $db->prepare("SELECT alias_value FROM brand_profile_aliases WHERE brand_profile_id=? ORDER BY id");
        $stmt->execute([$editId]);
        $editBrand['aliases_text'] = implode("\n", $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
if (!$editBrand) $editBrand = ['id'=>0,'brand_key'=>'','slug'=>'','has_landing_page'=>0,'name_fa'=>'','name_en'=>'','root_category_name'=>'','sort_order'=>10,'is_active'=>1,'aliases_text'=>''];

$brands = $db->query("
    SELECT bp.*,
           (SELECT COUNT(*) FROM products p WHERE UPPER(p.brand)=UPPER(bp.name_en)) AS product_count
    FROM brand_profiles bp
    ORDER BY bp.sort_order, bp.id
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['saved'])) $success = 'اطلاعات برند ذخیره شد. از این پس برند فعال در فهرست کشویی فرم محصول نمایش داده می‌شود.';
if (isset($_GET['deleted'])) $success = 'برند حذف شد.';
if (isset($_GET['status'])) $success = 'وضعیت برند تغییر کرد.';

$activeMenu = 'product-brands';
$pageTitle = 'مدیریت برندهای محصولات';
ob_start();
?>
<style>
.pb-page{width:100%;max-width:100%;margin:0;padding:10px 0 28px;color:var(--admin-text);box-sizing:border-box}
.pb-head{margin-bottom:16px}.pb-head h1{font-size:21px;margin:0 0 7px}.pb-head p{font-size:13px;color:var(--admin-text-muted);margin:0;line-height:1.9}
.pb-grid{display:grid;grid-template-columns:minmax(280px,.85fr) minmax(0,1.35fr);gap:14px;align-items:start}
.pb-card{min-width:0;background:var(--admin-surface);border:1px solid var(--admin-border);border-radius:var(--admin-radius-lg);padding:16px;box-shadow:var(--admin-shadow-sm)}
.pb-card h2{font-size:15px;margin:0 0 16px}.pb-field{margin-bottom:13px}.pb-field label{display:block;font-size:12px;font-weight:700;margin-bottom:6px}
.pb-field input,.pb-field select,.pb-field textarea{width:100%;box-sizing:border-box;border:1px solid var(--admin-border);border-radius:9px;padding:10px 12px;background:var(--admin-surface);color:var(--admin-text);font:inherit;font-size:13px}
.pb-field textarea{min-height:90px;line-height:1.8}.pb-hint{display:block;color:var(--admin-text-muted);font-size:11px;line-height:1.7;margin-top:5px}
.pb-check{display:flex;align-items:center;gap:8px;font-size:13px;margin:10px 0}
.pb-actions{display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:16px}
.pb-btn{border:0;border-radius:9px;padding:10px 15px;font:inherit;font-size:12px;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}
.pb-primary{background:var(--admin-primary);color:#fff}.pb-light{background:var(--admin-surface-soft);color:var(--admin-text);border:1px solid var(--admin-border)}
.pb-alert{padding:12px 14px;border-radius:10px;margin:12px 0;font-size:12px;line-height:1.8}.pb-ok{background:var(--admin-success-soft);color:var(--admin-success)}.pb-err{background:var(--admin-danger-soft);color:var(--admin-danger)}
.pb-table-wrap{width:100%;overflow:visible}.pb-table{width:100%;min-width:0;table-layout:fixed;border-collapse:collapse;font-size:11px}.pb-table th,.pb-table td{padding:8px 5px;border-bottom:1px solid var(--admin-border);text-align:right;white-space:normal;overflow-wrap:anywhere;vertical-align:middle}.pb-table th{color:var(--admin-text-muted);font-weight:700}.pb-table th:nth-child(1){width:20%}.pb-table th:nth-child(2){width:15%}.pb-table th:nth-child(3){width:16%}.pb-table th:nth-child(4){width:9%}.pb-table th:nth-child(5){width:11%}.pb-table th:nth-child(6){width:29%}.pb-status{font-size:10px;padding:4px 8px;border-radius:999px;background:var(--admin-success-soft);color:var(--admin-success)}.pb-status.off{background:var(--admin-surface-soft);color:var(--admin-text-muted)}
.pb-row-actions{display:flex;gap:4px;align-items:center;justify-content:flex-start;flex-wrap:wrap}.pb-row-actions .pb-btn{padding:6px 8px;font-size:10px;white-space:nowrap}.pb-inline{display:inline-flex;margin:0}
@media(max-width:1100px){.pb-grid{grid-template-columns:minmax(0,1fr)}}
@media(max-width:620px){.pb-page{padding:8px 0}.pb-card{padding:12px}.pb-table th,.pb-table td{font-size:10px;padding:6px 3px}.pb-row-actions .pb-btn{padding:5px 6px;font-size:9px}}
</style>
<section class="pb-page">
<header class="pb-head"><h1>مدیریت برندهای محصولات</h1><p>برندهای قابل انتخاب در فرم افزودن و ویرایش محصول را مدیریت کنید. این اطلاعات مستقیماً از جدول brand_profiles خوانده می‌شود.</p></header>
<?php if($success): ?><div class="pb-alert pb-ok"><?= $h($success) ?></div><?php endif; ?>
<?php if($errors): ?><div class="pb-alert pb-err"><ul><?php foreach($errors as $e): ?><li><?= $h($e) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="pb-grid">
<section class="pb-card">
<h2><?= (int)$editBrand['id'] > 0 ? 'ویرایش برند' : 'افزودن برند جدید' ?></h2>
<form method="post">
<?= csrf_field() ?>
<input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$editBrand['id'] ?>">
<div class="pb-field"><label>شناسه انگلیسی برند (brand_key)</label><input name="brand_key" required maxlength="40" dir="ltr" value="<?= $h($editBrand['brand_key']) ?>" placeholder="newbrand"><span class="pb-hint">شناسه یکتا؛ فقط حروف کوچک انگلیسی، عدد، خط تیره و زیرخط.</span></div>
<label class="pb-check"><input type="checkbox" name="has_landing_page" value="1" <?= !empty($editBrand['has_landing_page'])?'checked':'' ?>> برای این برند صفحه اختصاصی در سایت ایجاد شود</label>
<div class="pb-field"><label>آدرس صفحه برند (slug) <small>فقط در صورت فعال بودن صفحه</small></label><input name="slug" maxlength="80" dir="ltr" value="<?= $h($editBrand['slug'] ?? '') ?>" placeholder="مثلاً adidas"><span class="pb-hint">اگر صفحه اختصاصی نمی‌خواهید، تیک بالا را بردارید و این قسمت را خالی بگذارید.</span></div>
<div class="pb-field"><label>نام فارسی برند</label><input name="name_fa" required maxlength="120" value="<?= $h($editBrand['name_fa']) ?>"></div>
<div class="pb-field"><label>نام انگلیسی برند (مقدار ذخیره‌شده در محصول)</label><input name="name_en" required maxlength="120" dir="ltr" value="<?= $h($editBrand['name_en']) ?>"></div>
<div class="pb-field"><label>دسته‌بندی اصلی مرتبط</label><select name="root_category_name" required><option value="">انتخاب کنید</option><?php foreach($categories as $cat): ?><option value="<?= $h($cat) ?>" <?= $editBrand['root_category_name']===$cat?'selected':'' ?>><?= $h($cat) ?></option><?php endforeach; ?></select></div>
<div class="pb-field"><label>مقادیر جایگزین برای اتصال محصولات (هر مقدار در یک خط)</label><textarea name="aliases" dir="auto" placeholder="نام انگلیسی کوتاه یا شکل‌های قدیمی ثبت‌شده"><?= $h($editBrand['aliases_text']) ?></textarea><span class="pb-hint">نام انگلیسی اصلی به‌صورت خودکار اضافه می‌شود. مقادیر جایگزین کمک می‌کنند محصولات قدیمی نیز به صفحه برند متصل شوند.</span></div>
<div class="pb-field"><label>ترتیب نمایش</label><input type="number" name="sort_order" min="0" value="<?= (int)$editBrand['sort_order'] ?>"></div>
<label class="pb-check"><input type="checkbox" name="is_active" value="1" <?= !empty($editBrand['is_active'])?'checked':'' ?>> فعال و قابل انتخاب در فرم محصول</label>
<div class="pb-actions"><button class="pb-btn pb-primary" type="submit">ذخیره برند</button><a class="pb-btn pb-light" href="/admin/product-brands">افزودن جدید / انصراف</a></div>
</form>
</section>
<section class="pb-card">
<h2>برندهای ثبت‌شده (<?= count($brands) ?>)</h2>
<div class="pb-table-wrap"><table class="pb-table"><thead><tr><th>برند</th><th>شناسه</th><th>دسته</th><th>محصول</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
<?php if(!$brands): ?><tr><td colspan="6">هنوز برندی ثبت نشده است.</td></tr><?php endif; ?>
<?php foreach($brands as $brand): ?><tr>
<td><strong><?= $h($brand['name_fa']) ?></strong><br><small dir="ltr"><?= $h($brand['name_en']) ?></small></td>
<td dir="ltr"><?= $h($brand['brand_key']) ?></td><td><?= $h($brand['root_category_name']) ?></td><td><?= number_format((int)$brand['product_count']) ?></td>
<td><span class="pb-status <?= empty($brand['is_active'])?'off':'' ?>"><?= !empty($brand['is_active'])?'فعال':'غیرفعال' ?></span></td>
<td><div class="pb-row-actions">
<a class="pb-btn pb-light" href="/admin/product-brands?edit=<?= (int)$brand['id'] ?>">ویرایش</a>
<form class="pb-inline" method="post" onsubmit="return confirm('وضعیت این برند تغییر کند؟')"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$brand['id'] ?>"><button class="pb-btn pb-light" type="submit"><?= !empty($brand['is_active'])?'غیرفعال‌سازی':'فعال‌سازی' ?></button></form>
<form class="pb-inline" method="post" onsubmit="return confirm('حذف این برند فقط در صورت نداشتن محصول متصل انجام می‌شود. ادامه می‌دهید؟')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$brand['id'] ?>"><button class="pb-btn pb-light" type="submit">حذف</button></form>
</div></td>
</tr><?php endforeach; ?>
</tbody></table></div>
<p class="pb-hint">اگر برندی به محصولی متصل باشد، حذف آن مسدود می‌شود؛ در این حالت آن را غیرفعال کنید تا در فرم محصولات جدید نمایش داده نشود، اما اطلاعات و ارتباط محصولات قبلی حفظ شود.</p>
</section>
</div>
</section>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
