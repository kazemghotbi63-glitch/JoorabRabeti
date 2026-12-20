<?php
$__bp = [__DIR__ . '/../sock-b2b/config/bootstrap.php', __DIR__ . '/../config/bootstrap.php'];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$perPage = 12;
$page = max(1, (int)($_GET['page'] ?? 1));
$categorySlug = trim((string)($_GET['category'] ?? ''));
$search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100, 'UTF-8');

$categories = db()->query("SELECT id,name,slug,description FROM magazine_categories WHERE is_active=1 ORDER BY sort_order,id")->fetchAll(PDO::FETCH_ASSOC);
$where = ["a.status='published'", "a.published_at IS NOT NULL", "a.published_at<=NOW()"];
$params = [];
$activeCategory = null;

if ($categorySlug !== '') {
    $stmt = db()->prepare("SELECT id,name,slug,description FROM magazine_categories WHERE slug=? AND is_active=1 LIMIT 1");
    $stmt->execute([$categorySlug]);
    $activeCategory = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$activeCategory) { http_response_code(404); $where[] = '1=0'; }
    else { $where[] = 'a.category_id=?'; $params[] = (int)$activeCategory['id']; }
}
if ($search !== '') {
    $where[] = "(a.title LIKE ? OR a.excerpt LIKE ? OR a.body_html LIKE ?)";
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term);
}
$whereSql = implode(' AND ', $where);
$stmt = db()->prepare("SELECT COUNT(*) FROM magazine_articles a WHERE $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$stmt = db()->prepare("SELECT a.id,a.title,a.slug,a.excerpt,a.cover_image,a.cover_alt,a.author_name,a.published_at,c.name category_name,c.slug category_slug
    FROM magazine_articles a LEFT JOIN magazine_categories c ON c.id=a.category_id
    WHERE $whereSql ORDER BY a.published_at DESC,a.id DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$articles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = $activeCategory
    ? $activeCategory['name'] . ' | مجله رابطی'
    : ($search !== '' ? 'جست‌وجوی ' . $search . ' | مجله رابطی' : 'مجله رابطی | دانش و آموزش صنعت جوراب و نساجی');
$pageDescription = $activeCategory
    ? (trim((string)($activeCategory['description'] ?? '')) ?: 'مطالب تخصصی و آموزشی مجله رابطی درباره ' . $activeCategory['name'] . ' و صنعت جوراب.')
    : 'مقالات آموزشی و تخصصی درباره جوراب، نخ و الیاف، ماشین‌آلات جوراب‌بافی، راه‌اندازی کارگاه و سلامت پا.';
$pageCanonical = rtrim(SITE_URL, '/') . ($activeCategory ? '/magazine/category/' . $activeCategory['slug'] : '/magazine');
if ($page > 1) {
    $pageCanonical .= '?page=' . $page;
}
$pageRobots = (
    $search !== ''
    || ($categorySlug !== '' && !$activeCategory)
    || ($activeCategory && $total === 0)
)
    ? 'noindex,follow'
    : 'index,follow,max-image-preview:large';
$pageOgImage = '/Image/logo3.jpg';
$pageCss = ['/assets/css/magazine.css?v=1'];

ob_start();
?>
<section class="magazine-page">
    <header class="magazine-hero">
        <div class="magazine-hero-copy">
            <span class="magazine-kicker">RABETI KNOWLEDGE</span>
            <h1><?= $activeCategory ? $h($activeCategory['name']) : 'مجله رابطی' ?></h1>
            <p><?= $activeCategory ? $h($activeCategory['description'] ?? '') : 'دانش، آموزش و نگاهی تخصصی به دنیای جوراب، نخ، ماشین‌آلات نساجی و سلامت پا.' ?></p>
            <form class="magazine-search" method="get" action="/magazine">
                <?php if ($categorySlug !== ''): ?><input type="hidden" name="category" value="<?= $h($categorySlug) ?>"><?php endif; ?>
                <input type="search" name="q" value="<?= $h($search) ?>" placeholder="دنبال چه موضوعی هستید؟" aria-label="جست‌وجو در مقالات">
                <button type="submit">جست‌وجو</button>
            </form>
        </div>
<div class="magazine-hero-art" aria-hidden="true">
    <img src="/Image/majale.jpg" alt="لوگوی مجله رابطی">
</div>
</div>
</header>

    <nav class="magazine-categories" aria-label="دسته‌بندی مقالات">
        <a class="<?= !$activeCategory ? 'is-active' : '' ?>" href="/magazine">همه مطالب</a>
        <?php foreach ($categories as $cat): ?>
            <a class="<?= $activeCategory && $activeCategory['slug'] === $cat['slug'] ? 'is-active' : '' ?>" href="/magazine/category/<?= $h($cat['slug']) ?>"><?= $h($cat['name']) ?></a>
        <?php endforeach; ?>
    </nav>

    <div class="magazine-section-heading">
        <div><span class="magazine-kicker">EDITORIAL LIBRARY</span><h2><?= $search !== '' ? 'نتایج جست‌وجو' : 'تازه‌ترین مطالب' ?></h2></div>
        <span><?= number_format($total) ?> مقاله</span>
    </div>

    <?php if ($articles): ?>
        <div class="magazine-grid">
            <?php foreach ($articles as $item): ?>
                <article class="magazine-card">
                    <a class="magazine-card-image" href="/magazine/<?= $h($item['slug']) ?>">
                        <?php if ($item['cover_image']): ?><img src="<?= $h($item['cover_image']) ?>" alt="<?= $h($item['cover_alt'] ?: $item['title']) ?>" loading="lazy"><?php else: ?><span class="magazine-image-placeholder">مجله رابطی</span><?php endif; ?>
                    </a>
                    <div class="magazine-card-body">
                        <?php if ($item['category_name']): ?><a class="magazine-card-category" href="/magazine/category/<?= $h($item['category_slug']) ?>"><?= $h($item['category_name']) ?></a><?php endif; ?>
                        <h3><a href="/magazine/<?= $h($item['slug']) ?>"><?= $h($item['title']) ?></a></h3>
                        <p><?= $h(mb_substr(trim(strip_tags((string)$item['excerpt'])), 0, 190, 'UTF-8')) ?></p>
                        <div class="magazine-card-meta"><span><?= $h($item['author_name']) ?></span><span><?= $h(to_jalali((string)$item['published_at'])) ?></span></div>
                        <a class="magazine-read-more" href="/magazine/<?= $h($item['slug']) ?>">ادامه مطلب ←</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($pages > 1): ?>
            <nav class="magazine-pagination" aria-label="صفحه‌بندی">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <a class="<?= $i === $page ? 'is-active' : '' ?>" href="/magazine?<?= $h(http_build_query(array_filter(['category' => $categorySlug, 'q' => $search, 'page' => $i], static fn($v) => $v !== ''))) ?>"><?= $i ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="magazine-empty"><h2>مطلبی پیدا نشد</h2><p>با تغییر عبارت جست‌وجو یا انتخاب دسته دیگری دوباره امتحان کنید.</p><a href="/magazine">مشاهده همه مطالب</a></div>
    <?php endif; ?>
</section>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
