<?php
$__bp = [__DIR__ . '/../../sock-b2b/config/bootstrap.php', __DIR__ . '/../../config/bootstrap.php'];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/upload.php';
require_admin();

$db = db();
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$errors = [];
$success = '';

function magazine_admin_clean_html(string $html): string
{
    $allowed = ['p','h2','h3','h4','ul','ol','li','strong','b','em','i','u','blockquote','a','img','figure','figcaption','table','thead','tbody','tr','th','td','hr','br','pre','code'];
    if (!class_exists(DOMDocument::class)) {
        $html = preg_replace('~<(script|style|iframe|object|embed|form)[^>]*>.*?</\\1>~is', '', $html) ?? '';
        $html = strip_tags($html, '<' . implode('><', $allowed) . '>');
        return preg_replace_callback('~<([a-z0-9]+)\\b[^>]*>~i', static function ($match) use ($allowed) {
            $tag = strtolower($match[1]);
            return in_array($tag, $allowed, true) ? '<' . $tag . '>' : '';
        }, $html) ?? '';
    }

    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8"><div id="magazine-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $roots = $document->getElementsByTagName('div');
    $root = $roots->item(0);
    if (!$root) return '';

    $walk = function (DOMNode $node) use (&$walk, $allowed): void {
        for ($child = $node->firstChild; $child; ) {
            $next = $child->nextSibling;
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (!in_array($tag, $allowed, true)) {
                    while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                    $node->removeChild($child);
                } else {
                    $keep = match ($tag) {
                        'a' => ['href', 'title'],
                        'img' => ['src', 'alt', 'width', 'height'],
                        'th', 'td' => ['colspan', 'rowspan'],
                        default => [],
                    };
                    foreach (iterator_to_array($child->attributes) as $attribute) {
                        $name = strtolower($attribute->name);
                        if (!in_array($name, $keep, true)) {
                            $child->removeAttribute($attribute->name);
                            continue;
                        }
                        if (in_array($name, ['href', 'src'], true)) {
                            $value = trim($attribute->value);
                            $safeUrl = str_starts_with($value, '/') || (bool)preg_match('~^(https?://|mailto:)~i', $value);
                            if (!$safeUrl || str_starts_with($value, '//')) $child->removeAttribute($attribute->name);
                        }
                    }
                    if ($tag === 'a' && $child->hasAttribute('href') && preg_match('~^https?://~i', $child->getAttribute('href'))) {
                        $child->setAttribute('rel', 'nofollow noopener noreferrer');
                        $child->setAttribute('target', '_blank');
                    }
                    if ($tag === 'img') $child->setAttribute('loading', 'lazy');
                    $walk($child);
                }
            } elseif (!($child instanceof DOMText)) {
                $node->removeChild($child);
            }
            $child = $next;
        }
    };
    $walk($root);
    $output = '';
    foreach ($root->childNodes as $child) $output .= $document->saveHTML($child);
    return $output;
}
function magazine_admin_slug(string $value): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(trim($value))) ?? '', '-');
}

$article = [
    'id' => 0, 'category_id' => '', 'title' => '', 'slug' => '', 'excerpt' => '',
    'body_html' => '', 'cover_image' => '', 'cover_alt' => '',
    'author_name' => 'تحریریه رابطی', 'status' => 'draft', 'published_at' => '',
    'meta_title' => '', 'meta_description' => '', 'canonical_url' => '', 'allow_index' => 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'save_category') {
            $name = trim((string)($_POST['category_name'] ?? ''));
            $slug = magazine_admin_slug((string)($_POST['category_slug'] ?? ''));
            $description = trim((string)($_POST['category_description'] ?? ''));
            if ($name === '' || $slug === '') throw new RuntimeException('نام دسته و شناسه انگلیسی الزامی است.');
            $stmt = $db->prepare("INSERT INTO magazine_categories(name,slug,description,sort_order,is_active) VALUES(?,?,?,?,1)");
            $stmt->execute([$name, $slug, $description ?: null, (int)($_POST['category_sort'] ?? 100)]);
            header('Location: /admin/magazine?category_saved=1'); exit;
        }
        if ($action === 'toggle_category') {
            $db->prepare("UPDATE magazine_categories SET is_active=1-is_active WHERE id=?")->execute([(int)($_POST['category_id'] ?? 0)]);
            header('Location: /admin/magazine'); exit;
        }
        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new RuntimeException('شناسه مقاله معتبر نیست.');
            $db->prepare("DELETE FROM magazine_articles WHERE id=?")->execute([$id]);
            header('Location: /admin/magazine?deleted=1'); exit;
        }
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $slug = magazine_admin_slug((string)($_POST['slug'] ?? ''));
            $excerpt = trim((string)($_POST['excerpt'] ?? ''));
            $body = magazine_admin_clean_html((string)($_POST['body_html'] ?? ''));
            $categoryId = (int)($_POST['category_id'] ?? 0) ?: null;
            $coverAlt = trim((string)($_POST['cover_alt'] ?? ''));
            $author = trim((string)($_POST['author_name'] ?? 'تحریریه رابطی')) ?: 'تحریریه رابطی';
            $status = (string)($_POST['status'] ?? 'draft');
            $dateInput = trim(en_digits((string)($_POST['published_at'] ?? '')));
            $metaTitle = trim((string)($_POST['meta_title'] ?? ''));
            $metaDescription = trim((string)($_POST['meta_description'] ?? ''));
            $canonical = trim((string)($_POST['canonical_url'] ?? ''));
            $allowIndex = isset($_POST['allow_index']) ? 1 : 0;

            if ($title === '' || mb_strlen($title, 'UTF-8') > 220) throw new RuntimeException('عنوان مقاله الزامی و حداکثر ۲۲۰ نویسه است.');
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) throw new RuntimeException('آدرس مقاله باید انگلیسی، یکتا و شامل حروف کوچک، عدد و خط تیره باشد.');
            if (mb_strlen($excerpt, 'UTF-8') > 600) throw new RuntimeException('خلاصه مقاله حداکثر ۶۰۰ نویسه باشد.');
            if (trim(strip_tags($body)) === '') throw new RuntimeException('متن مقاله خالی است.');
            if (!in_array($status, ['draft', 'scheduled', 'published'], true)) $status = 'draft';
            if ($canonical !== '' && !preg_match('~^https://~i', $canonical)) throw new RuntimeException('Canonical باید با https:// شروع شود.');

            $publishedAt = null;
            if ($dateInput !== '') {
                // Admin enters Jalali date/time; the database continues storing Gregorian DATETIME.
                $normalizedInput = str_replace(['—', 'T'], ' ', $dateInput);
                $normalizedInput = preg_replace('/\s+/u', ' ', trim($normalizedInput)) ?? trim($normalizedInput);
                if (
                    preg_match('/^(\d{4}[\/\.-]\d{1,2}[\/\.-]\d{1,2})\s+((?:[01]\d|2[0-3]):[0-5]\d)$/', $normalizedInput, $dateParts)
                    && (int)substr($dateParts[1], 0, 4) >= 1200
                    && (int)substr($dateParts[1], 0, 4) <= 1599
                ) {
                    $gregorianDate = jalali_to_gregorian($dateParts[1]);
                    if (!$gregorianDate) throw new RuntimeException('تاریخ شمسی انتشار معتبر نیست.');
                    $publishedAt = $gregorianDate . ' ' . $dateParts[2] . ':00';
                } else {
                    // Accept the old ISO value during the transition, but show Jalali in the UI.
                    $date = DateTime::createFromFormat('Y-m-d\TH:i', $normalizedInput)
                        ?: DateTime::createFromFormat('Y-m-d H:i', $normalizedInput);
                    if (!$date) throw new RuntimeException('تاریخ انتشار باید به شکل شمسی ۱۴۰۵/۰۹/۲۰ ۱۲:۰۰ وارد شود.');
                    $publishedAt = $date->format('Y-m-d H:i:s');
                }
            }
            if ($status === 'published' && !$publishedAt) $publishedAt = date('Y-m-d H:i:s');
            if ($status === 'scheduled' && (!$publishedAt || strtotime($publishedAt) <= time())) throw new RuntimeException('برای زمان‌بندی، تاریخ آینده وارد کنید.');

            $cover = trim((string)($_POST['existing_cover'] ?? '')) ?: null;
            if (!empty($_FILES['cover_image']['name'])) {
                $upload = upload_image_ex($_FILES['cover_image'], 'magazine', 4096);
                if (!$upload['ok']) throw new RuntimeException('آپلود تصویر ناموفق بود: ' . $upload['error']);
                $cover = $upload['path'];
            }

            $metaTitle = $metaTitle ?: $title;
            $metaDescription = $metaDescription ?: mb_substr($excerpt, 0, 320, 'UTF-8');
            $values = [$categoryId, $title, $slug, $excerpt ?: null, $body, $cover, $coverAlt ?: null, $author, $status, $publishedAt, $metaTitle, $metaDescription ?: null, $canonical ?: null, $allowIndex];
            if ($id) {
                $values[] = (int)($_SESSION['admin_id'] ?? 0);
                $values[] = $id;
                $db->prepare("UPDATE magazine_articles SET category_id=?,title=?,slug=?,excerpt=?,body_html=?,cover_image=?,cover_alt=?,author_name=?,status=?,published_at=?,meta_title=?,meta_description=?,canonical_url=?,allow_index=?,updated_by=?,updated_at=NOW() WHERE id=?")->execute($values);
            } else {
                $values[] = (int)($_SESSION['admin_id'] ?? 0);
                $values[] = (int)($_SESSION['admin_id'] ?? 0);
                $db->prepare("INSERT INTO magazine_articles(category_id,title,slug,excerpt,body_html,cover_image,cover_alt,author_name,status,published_at,meta_title,meta_description,canonical_url,allow_index,created_by,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute($values);
                $id = (int)$db->lastInsertId();
            }
            header('Location: /admin/magazine?edit=' . $id . '&saved=1'); exit;
        }
    } catch (Throwable $e) {
        $errors[] = $e instanceof PDOException && $e->getCode() === '23000'
            ? 'این آدرس قبلاً استفاده شده است؛ یک slug یکتا انتخاب کنید.'
            : $e->getMessage();
    }
}

if (isset($_GET['saved'])) $success = 'مقاله با موفقیت ذخیره شد.';
if (isset($_GET['deleted'])) $success = 'مقاله حذف شد.';
if (isset($_GET['category_saved'])) $success = 'دسته‌بندی جدید ثبت شد.';

$editId = (int)($_GET['edit'] ?? 0);
if ($editId) {
    $stmt = $db->prepare("SELECT * FROM magazine_articles WHERE id=?");
    $stmt->execute([$editId]);
    $article = $stmt->fetch(PDO::FETCH_ASSOC) ?: $article;
}
$categories = $db->query("SELECT * FROM magazine_categories ORDER BY sort_order,id")->fetchAll(PDO::FETCH_ASSOC);
$articles = $db->query("SELECT a.id,a.title,a.slug,a.status,a.published_at,a.view_count,c.name category_name FROM magazine_articles a LEFT JOIN magazine_categories c ON c.id=a.category_id ORDER BY a.updated_at DESC,a.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);

$activeMenu = 'magazine';
$pageTitle = 'مجله رابطی';
$pageStyles = '<style>
.mag-admin{max-width:1450px;margin:auto}.mag-head{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:18px}.mag-admin h1{font-size:22px;margin:0}.mag-admin p,.mag-muted{color:#71808a;font-size:12px;line-height:1.9}.mag-grid{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(280px,.6fr);gap:16px}.mag-card{background:#fff;border:1px solid #e6eaed;border-radius:14px;padding:17px;margin-bottom:16px}.mag-card h2{font-size:15px;margin:0 0 14px}.mag-field{margin-bottom:12px}.mag-field label{display:block;font-size:12px;font-weight:700;margin-bottom:6px}.mag-field input,.mag-field textarea,.mag-field select{box-sizing:border-box;width:100%;border:1px solid #dfe5e8;border-radius:8px;padding:10px;font:inherit;font-size:12px}.mag-field textarea{min-height:80px;line-height:1.9}.mag-field textarea[name=body_html]{min-height:330px;direction:rtl}.mag-btn{border:0;border-radius:8px;padding:9px 13px;background:#155b5c;color:#fff;font:inherit;font-size:12px;cursor:pointer;text-decoration:none;display:inline-block}.mag-alert{padding:11px;border-radius:8px;background:#eff8f5;color:#165c49;margin:10px 0}.mag-error{background:#fff0f0;color:#9a3030}.mag-table{width:100%;border-collapse:collapse;font-size:11px}.mag-table th,.mag-table td{padding:9px;border-bottom:1px solid #edf0f1;text-align:right}.mag-row{display:flex;gap:7px;align-items:center}.mag-row form{margin:0}.mag-category{display:flex;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px solid #eee;font-size:11px}.mag-check{display:flex;align-items:center;gap:7px;font-size:12px}.mag-seo{background:#f7faf8;padding:10px;border-radius:8px}.mag-seo strong{display:block;color:#1a633b}.mag-seo span{color:#54765d;font-size:10px}@media(max-width:850px){.mag-grid{grid-template-columns:1fr}.mag-head{align-items:flex-start;flex-direction:column}}
</style>';

ob_start();
?>
<section class="mag-admin">
    <header class="mag-head"><div><h1>مجله رابطی</h1><p>مدیریت مقاله‌ها، دسته‌بندی‌ها، وضعیت انتشار و اطلاعات سئو.</p></div><a class="mag-btn" href="/magazine" target="_blank" rel="noopener">مشاهده مجله</a></header>
    <?php if ($success): ?><div class="mag-alert"><?= $h($success) ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="mag-alert mag-error"><?= $h($error) ?></div><?php endforeach; ?>

    <section class="mag-card">
        <h2><?= $article['id'] ? 'ویرایش مقاله' : 'افزودن مقاله جدید' ?></h2>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?=(int)$article['id']?>">
            <input type="hidden" name="existing_cover" value="<?=$h($article['cover_image'] ?? '')?>">
            <div class="mag-grid">
                <div>
                    <div class="mag-field"><label>عنوان مقاله</label><input name="title" maxlength="220" required value="<?=$h($article['title'])?>"></div>
                    <div class="mag-field"><label>آدرس اختصاصی انگلیسی</label><input name="slug" dir="ltr" required value="<?=$h($article['slug'])?>" placeholder="how-socks-are-made"><small>آدرس نهایی: /magazine/your-article-slug</small></div>
                    <div class="mag-field"><label>خلاصه مقاله</label><textarea name="excerpt" maxlength="600"><?=$h($article['excerpt'])?></textarea></div>
                    <div class="mag-field"><label>متن مقاله (HTML مجاز)</label><textarea name="body_html" required><?=$h($article['body_html'])?></textarea><small>تگ‌های ناامن و ویژگی‌های اجرایی هنگام ذخیره حذف می‌شوند. تگ‌های مجاز: پاراگراف، تیتر، فهرست، لینک، تصویر، جدول و نقل‌قول.</small></div>
                </div>
                <aside>
                    <div class="mag-field"><label>دسته‌بندی</label><select name="category_id"><option value="">بدون دسته</option><?php foreach ($categories as $category): ?><option value="<?=(int)$category['id']?>" <?=(int)$article['category_id']===(int)$category['id']?'selected':''?>><?=$h($category['name'])?></option><?php endforeach; ?></select></div>
                    <div class="mag-field"><label>وضعیت</label><select name="status"><option value="draft" <?=$article['status']==='draft'?'selected':''?>>پیش‌نویس</option><option value="published" <?=$article['status']==='published'?'selected':''?>>منتشرشده</option><option value="scheduled" <?=$article['status']==='scheduled'?'selected':''?>>زمان‌بندی‌شده</option></select></div>
                    <div class="mag-field"><label>زمان انتشار (شمسی)</label><input type="text" name="published_at" inputmode="numeric" autocomplete="off" placeholder="۱۴۰۵/۰۹/۲۰ ۱۲:۰۰" value="<?=$article['published_at']?$h(str_replace(' — ', ' ', to_jalali((string)$article['published_at'], true))):''?>"><small>فرمت: سال/ماه/روز ساعت:دقیقه. برای انتشار فوری، وضعیت منتشرشده و زمان را خالی بگذارید.</small></div>
                    <div class="mag-field"><label>نویسنده</label><input name="author_name" maxlength="120" value="<?=$h($article['author_name'])?>"></div>
                    <div class="mag-field"><label>تصویر شاخص (حداکثر ۴ مگابایت)</label><input type="file" name="cover_image" accept=".jpg,.jpeg,.png,.webp"><?php if ($article['cover_image']): ?><p><img src="<?=$h($article['cover_image'])?>" alt="" style="max-width:160px;max-height:90px;object-fit:cover"></p><?php endif; ?></div>
                    <div class="mag-field"><label>متن جایگزین تصویر</label><input name="cover_alt" maxlength="220" value="<?=$h($article['cover_alt'])?>"></div>
                    <div class="mag-field"><label>عنوان سئو</label><input name="meta_title" maxlength="255" value="<?=$h($article['meta_title'])?>"></div>
                    <div class="mag-field"><label>توضیحات متا</label><textarea name="meta_description" maxlength="320"><?=$h($article['meta_description'])?></textarea></div>
                    <div class="mag-field"><label>Canonical اختصاصی (اختیاری)</label><input name="canonical_url" dir="ltr" value="<?=$h($article['canonical_url'])?>" placeholder="https://joorabrabeti.ir/magazine/..."></div>
                    <label class="mag-check"><input type="checkbox" name="allow_index" value="1" <?=!empty($article['allow_index'])?'checked':''?>> اجازه ایندکس در موتورهای جست‌وجو</label>
                </aside>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px"><button class="mag-btn">ذخیره مقاله</button><a class="mag-btn" style="background:#718087" href="/admin/magazine">مقاله جدید</a></div>
        </form>
    </section>

    <div class="mag-grid">
        <section class="mag-card"><h2>مقاله‌های ثبت‌شده</h2><div style="overflow:auto"><table class="mag-table"><thead><tr><th>عنوان</th><th>دسته</th><th>وضعیت</th><th>بازدید</th><th>عملیات</th></tr></thead><tbody>
            <?php foreach ($articles as $item): ?><tr><td><?=$h($item['title'])?><div class="mag-muted">/magazine/<?=$h($item['slug'])?></div></td><td><?=$h($item['category_name'] ?? '—')?></td><td><?=['draft'=>'پیش‌نویس','scheduled'=>'زمان‌بندی‌شده','published'=>'منتشرشده'][$item['status']]?></td><td><?=number_format((int)$item['view_count'])?></td><td><div class="mag-row"><a href="/admin/magazine?edit=<?=(int)$item['id']?>">ویرایش</a><?php if ($item['status']==='published'): ?><a target="_blank" rel="noopener" href="/magazine/<?=$h($item['slug'])?>">مشاهده</a><?php endif; ?><form method="post" onsubmit="return confirm('مقاله حذف شود؟')"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$item['id']?>"><button type="submit">حذف</button></form></div></td></tr><?php endforeach; ?>
            <?php if (!$articles): ?><tr><td colspan="5">هنوز مقاله‌ای ثبت نشده است.</td></tr><?php endif; ?>
        </tbody></table></div></section>
        <aside class="mag-card"><h2>دسته‌بندی‌ها</h2>
            <?php foreach ($categories as $category): ?><div class="mag-category"><span><?=$h($category['name'])?> <small class="mag-muted">(<?=$h($category['slug'])?>)</small></span><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="toggle_category"><input type="hidden" name="category_id" value="<?=(int)$category['id']?>"><button type="submit"><?=$category['is_active']?'غیرفعال‌کردن':'فعال‌کردن'?></button></form></div><?php endforeach; ?>
            <hr><h2>افزودن دسته</h2><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save_category"><div class="mag-field"><label>نام دسته</label><input name="category_name" required></div><div class="mag-field"><label>شناسه انگلیسی</label><input name="category_slug" dir="ltr" required placeholder="textile-news"></div><div class="mag-field"><label>توضیح</label><textarea name="category_description"></textarea></div><div class="mag-field"><label>ترتیب</label><input type="number" name="category_sort" value="100"></div><button class="mag-btn">ثبت دسته</button></form>
        </aside>
    </div>
</section>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
