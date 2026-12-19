<?php
$__bp = [__DIR__ . '/../sock-b2b/config/bootstrap.php', __DIR__ . '/../config/bootstrap.php'];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';

$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$slug = trim((string)($_GET['slug'] ?? ''));
$stmt = db()->prepare("SELECT a.*,c.name category_name,c.slug category_slug
    FROM magazine_articles a LEFT JOIN magazine_categories c ON c.id=a.category_id
    WHERE a.slug=? AND a.status='published' AND a.published_at IS NOT NULL AND a.published_at<=NOW() LIMIT 1");
$stmt->execute([$slug]);
$article = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$article) {
    http_response_code(404);
    $pageTitle = 'مقاله پیدا نشد | مجله رابطی';
    $pageRobots = 'noindex,follow';
    $pageCss = ['/assets/css/magazine.css?v=3'];
    ob_start();
    ?>
    <section class="magazine-empty"><h1>این مقاله پیدا نشد</h1><p>ممکن است آدرس مقاله تغییر کرده یا مطلب از دسترس خارج شده باشد.</p><a href="/magazine">بازگشت به مجله رابطی</a></section>
    <?php
    $content = ob_get_clean();
    require ROOT_PATH . '/views/layouts/main.php';
    exit;
}

db()->prepare("UPDATE magazine_articles SET view_count=view_count+1 WHERE id=?")->execute([(int)$article['id']]);
$plain = trim(preg_replace('/\s+/u', ' ', strip_tags($article['body_html'])));
$words = preg_match_all('/[\p{L}\p{N}]+/u', $plain);
$reading = max(1, (int)ceil(($words ?: 0) / 180));
$pageCanonical = trim((string)$article['canonical_url']) ?: rtrim(SITE_URL, '/') . '/magazine/' . $article['slug'];
$pageTitle = trim((string)$article['meta_title']) ?: $article['title'] . ' | مجله رابطی';
$pageDescription = trim((string)$article['meta_description']) ?: mb_substr(trim(strip_tags((string)$article['excerpt'])), 0, 320, 'UTF-8');
$pageOgImage = $article['cover_image'] ?: '/Image/logo3.jpg';
$ogType = 'article';
$pageRobots = !empty($article['allow_index']) ? 'index,follow,max-image-preview:large' : 'noindex,follow';
$pageCss = ['/assets/css/magazine.css?v=3'];

$related = [];
if ($article['category_id']) {
    $stmt = db()->prepare("SELECT title,slug,cover_image,cover_alt FROM magazine_articles
        WHERE category_id=? AND id<>? AND status='published' AND published_at IS NOT NULL AND published_at<=NOW()
        ORDER BY published_at DESC,id DESC LIMIT 3");
    $stmt->execute([(int)$article['category_id'], (int)$article['id']]);
    $related = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$schema = [
    '@context' => 'https://schema.org', '@type' => 'Article',
    'headline' => $article['title'], 'description' => $pageDescription,
    'datePublished' => date(DATE_ATOM, strtotime($article['published_at'])),
    'dateModified' => date(DATE_ATOM, strtotime($article['updated_at'])),
    'author' => ['@type' => 'Organization', 'name' => $article['author_name'] ?: 'تحریریه رابطی'],
    'publisher' => ['@type' => 'Organization', 'name' => 'رابطی', 'url' => rtrim(SITE_URL, '/')],
    'mainEntityOfPage' => $pageCanonical,
];
if ($article['cover_image']) $schema['image'] = [preg_match('~^https?://~i', $article['cover_image']) ? $article['cover_image'] : rtrim(SITE_URL, '/') . '/' . ltrim($article['cover_image'], '/')];

ob_start();
?>
<script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<article class="magazine-article">
    <nav class="magazine-breadcrumb"><a href="/">خانه</a><span>›</span><a href="/magazine">مجله رابطی</a>
        <?php if ($article['category_name']): ?><span>›</span><a href="/magazine/category/<?= $h($article['category_slug']) ?>"><?= $h($article['category_name']) ?></a><?php endif; ?>
    </nav>
    <header class="magazine-article-head">
        <?php if ($article['category_name']): ?><a class="magazine-card-category" href="/magazine/category/<?= $h($article['category_slug']) ?>"><?= $h($article['category_name']) ?></a><?php endif; ?>
        <h1><?= $h($article['title']) ?></h1>
        <?php if ($article['excerpt']): ?><p class="magazine-article-excerpt"><?= $h($article['excerpt']) ?></p><?php endif; ?>
        <div class="magazine-article-meta"><span>نویسنده: <?= $h($article['author_name']) ?></span><span>انتشار: <?= fa_digits(to_jalali($article['published_at'])) ?></span><span>زمان مطالعه: <?= number_format($reading) ?> دقیقه</span></div>
    </header>
    <?php if ($article['cover_image']): ?><figure class="magazine-article-cover"><img src="<?= $h($article['cover_image']) ?>" alt="<?= $h($article['cover_alt'] ?: $article['title']) ?>" fetchpriority="high"><?php if ($article['cover_alt']): ?><figcaption><?= $h($article['cover_alt']) ?></figcaption><?php endif; ?></figure><?php endif; ?>
    <div class="magazine-article-layout">
        <div class="magazine-article-content"><?= $article['body_html'] ?></div>
        <aside class="magazine-article-aside"><div class="magazine-aside-card"><strong>در مجله رابطی</strong><p>آموزش‌های کاربردی درباره جوراب، نخ و الیاف، ماشین‌آلات تولید و سلامت پا.</p><a href="/magazine">مطالعه سایر مقاله‌ها</a></div></aside>
    </div>
    <?php if ($related): ?>
        <section class="magazine-related"><div class="magazine-section-heading"><div><span class="magazine-kicker">KEEP READING</span><h2>مطالب مرتبط</h2></div></div>
            <div class="magazine-related-grid"><?php foreach ($related as $item): ?><a class="magazine-related-card" href="/magazine/<?= $h($item['slug']) ?>"><?php if ($item['cover_image']): ?><img src="<?= $h($item['cover_image']) ?>" alt="<?= $h($item['cover_alt'] ?: $item['title']) ?>" loading="lazy"><?php endif; ?><strong><?= $h($item['title']) ?></strong><span>ادامه مطلب ←</span></a><?php endforeach; ?></div>
        </section>
    <?php endif; ?>
</article>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
