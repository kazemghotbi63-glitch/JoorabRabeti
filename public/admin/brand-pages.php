<?php

declare(strict_types=1);

/* Rabeti — مدیریت صفحات اختصاصی برندها */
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
$errors = [];
$success = '';

$profiles = [];
try {
  $profiles = $db->query("SELECT * FROM brand_profiles ORDER BY sort_order, id")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
  error_log('Brand profiles table is unavailable: ' . $e->getMessage());
}
$selectedKey = trim((string)($_GET['brand'] ?? ($profiles[0]['brand_key'] ?? '')));
$profile = null;
foreach ($profiles as $row) {
  if ($row['brand_key'] === $selectedKey) {
    $profile = $row;
    break;
  }
}
if (!$profile && $profiles) {
  $profile = $profiles[0];
  $selectedKey = $profile['brand_key'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();
  $key = trim((string)($_POST['brand_key'] ?? ''));
  $stmt = $db->prepare("SELECT * FROM brand_profiles WHERE brand_key = ? LIMIT 1");
  $stmt->execute([$key]);
  $profile = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$profile) {
    $errors[] = 'برند انتخاب‌شده معتبر نیست.';
  } else {
    $nameFa = trim((string)($_POST['name_fa'] ?? ''));
    $nameEn = trim((string)($_POST['name_en'] ?? ''));
    $tagline = trim((string)($_POST['tagline'] ?? ''));
    $introHeading = trim((string)($_POST['intro_heading'] ?? ''));
    $introText = trim((string)($_POST['intro_text'] ?? ''));
    $storyHeading = trim((string)($_POST['story_heading'] ?? ''));
    $storyText = trim((string)($_POST['story_text'] ?? ''));
    $metaTitle = trim((string)($_POST['meta_title'] ?? ''));
    $metaDescription = trim((string)($_POST['meta_description'] ?? ''));
    $aliasesRaw = trim((string)($_POST['aliases'] ?? ''));
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $hasLandingPage = isset($_POST['has_landing_page']) ? 1 : 0;

    if ($nameFa === '' || $nameEn === '' || $introHeading === '') {
      $errors[] = 'نام فارسی، نام لاتین و تیتر معرفی الزامی هستند.';
    }
    if (mb_strlen($metaTitle) > 255) $errors[] = 'عنوان متا نباید بیشتر از ۲۵۵ نویسه باشد.';
    if (mb_strlen($metaDescription) > 320) $errors[] = 'توضیحات متا نباید بیشتر از ۳۲۰ نویسه باشد.';

    $heroImage = (string)($profile['hero_image'] ?? '');
    $ogImage = (string)($profile['og_image'] ?? '');

    if (!$errors && !empty($_FILES['hero_image']['name'])) {
      $upload = upload_image_ex($_FILES['hero_image'], 'brands', 4096);
      if (!$upload['ok']) $errors[] = 'تصویر اصلی: ' . $upload['error'];
      else $heroImage = $upload['path'];
    }
    if (!$errors && !empty($_FILES['og_image']['name'])) {
      $upload = upload_image_ex($_FILES['og_image'], 'brands', 4096);
      if (!$upload['ok']) $errors[] = 'تصویر اشتراک‌گذاری: ' . $upload['error'];
      else $ogImage = $upload['path'];
    }

    $aliases = preg_split('/[\r\n,،]+/u', $aliasesRaw) ?: [];
    $aliases = array_values(array_unique(array_filter(array_map('trim', $aliases), static fn($v) => $v !== '')));
    if (!$aliases) $errors[] = 'حداقل یک مقدار برند برای اتصال محصولات وارد کنید.';

    if (!$errors) {
      try {
        $db->beginTransaction();
        $db->prepare("
                    UPDATE brand_profiles SET
                        name_fa = ?, name_en = ?, tagline = ?, intro_heading = ?,
                        intro_text = ?, story_heading = ?, story_text = ?,
                        hero_image = ?, meta_title = ?, meta_description = ?,
                        og_image = ?, is_active = ?, has_landing_page = ?, updated_at = NOW()
                    WHERE brand_key = ?
                ")->execute([
          $nameFa,
          $nameEn,
          $tagline,
          $introHeading,
          $introText,
          $storyHeading,
          $storyText,
          $heroImage ?: null,
          $metaTitle,
          $metaDescription,
          $ogImage ?: null,
          $isActive,
          $hasLandingPage,
          $key
        ]);

        $profileId = (int)$profile['id'];
        $db->prepare("DELETE FROM brand_profile_aliases WHERE brand_profile_id = ?")->execute([$profileId]);
        $insertAlias = $db->prepare("INSERT INTO brand_profile_aliases (brand_profile_id, alias_value) VALUES (?, ?)");
        foreach ($aliases as $alias) $insertAlias->execute([$profileId, $alias]);

        $db->commit();
        header('Location: /admin/brand-pages?brand=' . rawurlencode($key) . '&saved=1');
        exit;
      } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Brand page settings save failed: ' . $e->getMessage());
        $errors[] = 'ذخیره تنظیمات انجام نشد. مقادیر تکراری برند یا خطای پایگاه داده را بررسی کنید.';
      }
    }

    $profile = array_merge($profile, [
      'name_fa' => $nameFa,
      'name_en' => $nameEn,
      'tagline' => $tagline,
      'intro_heading' => $introHeading,
      'intro_text' => $introText,
      'story_heading' => $storyHeading,
      'story_text' => $storyText,
      'hero_image' => $heroImage,
      'meta_title' => $metaTitle,
      'meta_description' => $metaDescription,
      'og_image' => $ogImage,
      'is_active' => $isActive,
      'has_landing_page' => $hasLandingPage
    ]);
  }
}

if (!$profile) {
  http_response_code(500);
  $pageTitle = 'مدیریت صفحات برندها';
  ob_start();
  echo '<div class="admin-card">ابتدا Migration 080 صفحات برند را اجرا کنید.</div>';
  $content = ob_get_clean();
  require ROOT_PATH . '/views/layouts/admin.php';
  exit;
}

$stmt = $db->prepare("SELECT alias_value FROM brand_profile_aliases WHERE brand_profile_id = ? ORDER BY id");
$stmt->execute([(int)$profile['id']]);
$aliasesText = implode("\n", $stmt->fetchAll(PDO::FETCH_COLUMN));
if (isset($_GET['saved'])) $success = 'تنظیمات صفحه برند با موفقیت ذخیره شد.';

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$activeMenu = 'brand-pages';
$pageTitle = 'مدیریت صفحات برندها';
ob_start();
?>
<style>
  .bp-admin {
    max-width: 1180px;
    margin: 0 auto;
    padding: 22px;
    color: #24313b
  }

  .bp-head {
    margin-bottom: 20px
  }

  .bp-head h1 {
    font-size: 21px;
    margin: 0 0 7px
  }

  .bp-head p {
    font-size: 13px;
    color: #71808a;
    margin: 0;
    line-height: 1.9
  }

  .bp-tabs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin: 18px 0
  }

  .bp-tabs a {
    padding: 9px 16px;
    border: 1px solid #e6e9eb;
    border-radius: 999px;
    text-decoration: none;
    color: #40515b;
    background: #fff;
    font-size: 13px
  }

  .bp-tabs a.active {
    background: #edf5f4;
    border-color: #a8cbc5;
    color: #145c58;
    font-weight: 700
  }

  .bp-alert {
    padding: 12px 15px;
    border-radius: 10px;
    margin: 12px 0;
    font-size: 13px
  }

  .bp-ok {
    background: #ecfdf5;
    color: #065f46
  }

  .bp-err {
    background: #fff1f2;
    color: #9f1239
  }

  .bp-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.3fr) minmax(260px, .7fr);
    gap: 18px
  }

  .bp-card {
    background: #fff;
    border: 1px solid #e6eaed;
    border-radius: 15px;
    padding: 19px;
    margin-bottom: 16px
  }

  .bp-card h2 {
    font-size: 15px;
    margin: 0 0 16px
  }

  .bp-field {
    margin-bottom: 14px
  }

  .bp-field label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 6px;
    color: #42515a
  }

  .bp-field input,
  .bp-field textarea {
    width: 100%;
    border: 1px solid #dfe5e8;
    border-radius: 9px;
    padding: 11px 12px;
    font: inherit;
    font-size: 13px;
    box-sizing: border-box;
    background: #fff
  }

  .bp-field textarea {
    min-height: 100px;
    line-height: 1.9;
    resize: vertical
  }

  .bp-field .hint {
    display: block;
    color: #8a969d;
    font-size: 11px;
    margin-top: 5px;
    line-height: 1.7
  }

  .bp-preview {
    width: 100%;
    max-height: 210px;
    object-fit: cover;
    border-radius: 10px;
    background: #f4f4f4;
    border: 1px solid #edf0f1
  }

  .bp-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    margin-top: 18px
  }

  .bp-btn {
    border: 0;
    border-radius: 9px;
    padding: 11px 20px;
    font: inherit;
    font-weight: 700;
    cursor: pointer;
    background: #155e63;
    color: #fff
  }

  .bp-link {
    display: inline-block;
    margin-top: 12px;
    color: #17666b;
    font-size: 12px
  }

  .bp-check {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    margin: 10px 0
  }

  @media(max-width:800px) {
    .bp-grid {
      grid-template-columns: 1fr
    }

    .bp-admin {
      padding: 14px
    }
  }
</style>
<section class="bp-admin">
  <header class="bp-head">
    <h1>مدیریت صفحات اختصاصی برندها</h1>
    <p>تصویر، معرفی، داستان، عنوان سئو، توضیحات متا و مقادیر اتصال محصولات هر برند را از این قسمت مدیریت کنید.</p>
  </header>
  <nav class="bp-tabs" aria-label="انتخاب برند">
    <?php foreach ($profiles as $item): ?>
      <a class="<?= $item['brand_key'] === $profile['brand_key'] ? 'active' : '' ?>" href="/admin/brand-pages?brand=<?= $h($item['brand_key']) ?>"><?= $h($item['name_fa']) ?> (<?= $h($item['name_en']) ?>)</a>
    <?php endforeach; ?>
  </nav>
  <?php if ($success): ?><div class="bp-alert bp-ok"><?= $h($success) ?></div><?php endif; ?>
  <?php if ($errors): ?><div class="bp-alert bp-err">
      <ul><?php foreach ($errors as $error): ?><li><?= $h($error) ?></li><?php endforeach; ?></ul>
    </div><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="brand_key" value="<?= $h($profile['brand_key']) ?>">
    <div class="bp-grid">
      <div>
        <section class="bp-card">
          <h2>محتوای صفحه برند</h2>
          <div class="bp-field"><label>نام فارسی برند</label><input name="name_fa" maxlength="120" required value="<?= $h($profile['name_fa']) ?>"></div>
          <div class="bp-field"><label>نام لاتین برند</label><input name="name_en" maxlength="120" required dir="ltr" value="<?= $h($profile['name_en']) ?>"></div>
          <div class="bp-field"><label>شعار کوتاه</label><input name="tagline" maxlength="255" value="<?= $h($profile['tagline']) ?>"></div>
          <div class="bp-field"><label>تیتر معرفی (H1)</label><input name="intro_heading" maxlength="255" required value="<?= $h($profile['intro_heading']) ?>"></div>
          <div class="bp-field"><label>متن معرفی ابتدای صفحه</label><textarea name="intro_text"><?= $h($profile['intro_text']) ?></textarea><span class="hint">متن قابل مشاهده برای مشتری؛ از ادعاهای تأییدنشده درباره تاریخچه یا کیفیت برند خودداری کنید.</span></div>
          <div class="bp-field"><label>تیتر داستان برند</label><input name="story_heading" maxlength="255" value="<?= $h($profile['story_heading']) ?>"></div>
          <div class="bp-field"><label>داستان و توضیحات تکمیلی</label><textarea name="story_text" style="min-height:180px"><?= $h($profile['story_text']) ?></textarea><span class="hint">می‌توانید چند پاراگراف بنویسید؛ خط‌های جدید در صفحه حفظ می‌شوند.</span></div>
        </section>
        <section class="bp-card">
          <h2>تنظیمات سئو</h2>
          <div class="bp-field"><label>عنوان متا (Meta Title)</label><input name="meta_title" maxlength="255" value="<?= $h($profile['meta_title']) ?>"><span class="hint">بهتر است عنوان روشن، یکتا و متناسب با عبارت جست‌وجوی همان برند باشد.</span></div>
          <div class="bp-field"><label>توضیحات متا (Meta Description)</label><textarea name="meta_description" maxlength="320"><?= $h($profile['meta_description']) ?></textarea></div>
        </section>
        <section class="bp-card">
          <h2>اتصال محصولات به برند</h2>
          <div class="bp-field"><label>مقادیر برند ذخیره‌شده در محصولات</label><textarea name="aliases" dir="auto" required><?= $h($aliasesText) ?></textarea><span class="hint">هر مقدار را در یک خط بنویسید. محصولات فقط زمانی در این صفحه می‌آیند که مقدار فیلد brand آن‌ها دقیقاً با یکی از این مقادیر برابر باشد.</span></div>
          <label class="bp-check"><input type="checkbox" name="is_active" value="1" <?= !empty($profile['is_active']) ? 'checked' : '' ?>> صفحه اختصاصی برند فعال باشد</label>
          <label class="bp-check"><input type="checkbox" name="has_landing_page" value="1" <?= !empty($profile['has_landing_page']) ? 'checked' : '' ?>> این برند در صفحه اصلی نمایش داده شود</label>
          <span class="hint">برای نمایش در بخش «برندهای رابطی» صفحه اصلی، هر دو گزینه فعال باشند.</span>
        </section>
      </div>
      <aside>
        <section class="bp-card">
          <h2>تصویر اصلی صفحه</h2>
          <?php if (!empty($profile['hero_image'])): ?><img class="bp-preview" src="<?= $h($profile['hero_image']) ?>" alt="تصویر اصلی <?= $h($profile['name_fa']) ?>"><?php endif; ?>
          <div class="bp-field"><label>بارگذاری تصویر اصلی</label><input type="file" name="hero_image" accept="image/jpeg,image/png,image/webp"><span class="hint">JPG، PNG یا WebP؛ حداکثر ۴ مگابایت. تصویر قبلی با خالی‌گذاشتن این فیلد حفظ می‌شود.</span></div>
        </section>
        <section class="bp-card">
          <h2>تصویر اشتراک‌گذاری</h2>
          <?php if (!empty($profile['og_image'])): ?><img class="bp-preview" src="<?= $h($profile['og_image']) ?>" alt="تصویر اشتراک‌گذاری <?= $h($profile['name_fa']) ?>"><?php endif; ?>
          <div class="bp-field"><label>بارگذاری تصویر OG</label><input type="file" name="og_image" accept="image/jpeg,image/png,image/webp"><span class="hint">برای پیش‌نمایش لینک در شبکه‌های اجتماعی؛ اگر خالی باشد تصویر اصلی صفحه استفاده می‌شود.</span></div>
        </section>
        <section class="bp-card">
          <h2>آدرس صفحه</h2>
          <div dir="ltr" style="font-size:12px;word-break:break-all;color:#17666b">https://joorabrabeti.ir/brands/<?= $h($profile['slug']) ?></div>
          <a class="bp-link" href="/brands/<?= $h($profile['slug']) ?>" target="_blank" rel="noopener">مشاهده صفحه در سایت ↗</a>
        </section>
      </aside>
    </div>
    <div class="bp-actions"><button class="bp-btn" type="submit">ذخیره تنظیمات برند</button></div>
  </form>
</section>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
