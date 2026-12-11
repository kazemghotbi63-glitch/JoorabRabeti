<?php
$__bp = [
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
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
require_once ROOT_PATH . '/app/services/PricingService.php';
require_once ROOT_PATH . '/app/services/SmartCartPlanner.php';

$h = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$numFa = static function ($value): string {
    return strtr(number_format((float)$value, 0, '.', ','), [
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ',' => '٬',
    ]);
};
$moneyFa = static function ($value) use ($numFa): string {
    return $numFa($value) . ' تومان';
};
$normalizeDigits = static function ($value): string {
    return strtr((string)$value, [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        '٬'=>'', ','=>' ', ' '=>'',
    ]);
};

$packageOptions = [
    'economic' => ['label' => 'اقتصادی', 'popular' => 20, 'new' => 5, 'total' => 25, 'description' => '۲۰ محصول پرفروش + ۵ محصول تازه'],
    'balanced' => ['label' => 'متعادل', 'popular' => 30, 'new' => 10, 'total' => 40, 'description' => '۳۰ محصول پرفروش + ۱۰ محصول تازه'],
    'professional' => ['label' => 'حرفه‌ای', 'popular' => 40, 'new' => 15, 'total' => 55, 'description' => '۴۰ محصول پرفروش + ۱۵ محصول تازه'],
];
$packageKey = isset($_GET['package']) && is_scalar($_GET['package']) ? (string)$_GET['package'] : 'economic';
if (!isset($packageOptions[$packageKey])) $packageKey = 'economic';
$package = $packageOptions[$packageKey];
$genderFilter = isset($_GET['gender']) && is_scalar($_GET['gender']) ? (string)$_GET['gender'] : 'all';
if (!in_array($genderFilter, ['all', 'women', 'men', 'kids'], true)) $genderFilter = 'all';
$genderLabels = ['all' => 'همه', 'women' => 'زنانه', 'men' => 'مردانه', 'kids' => 'بچگانه'];
$budget = 5000000000;
$hasBudget = true;
$maxProducts = (int)$package['total'];
$genderSql = '';
if ($genderFilter === 'women') {
    $genderSql = " AND (c.name LIKE '%زنانه%' OR parent.name LIKE '%زنانه%' OR c.name LIKE '%بانوان%' OR parent.name LIKE '%بانوان%')";
} elseif ($genderFilter === 'men') {
    $genderSql = " AND (c.name LIKE '%مردانه%' OR parent.name LIKE '%مردانه%' OR c.name LIKE '%آقایان%' OR parent.name LIKE '%آقایان%' OR c.name LIKE '%اقایان%' OR parent.name LIKE '%اقایان%')";
} elseif ($genderFilter === 'kids') {
    $genderSql = " AND (c.name LIKE '%بچگانه%' OR parent.name LIKE '%بچگانه%' OR c.name LIKE '%بچه گانه%' OR parent.name LIKE '%بچه گانه%' OR c.name LIKE '%بچه%' OR parent.name LIKE '%بچه%' OR c.name LIKE '%کودک%' OR parent.name LIKE '%کودک%' OR c.name LIKE '%نوزاد%' OR parent.name LIKE '%نوزاد%' OR c.name LIKE '%نوجوان%' OR parent.name LIKE '%نوجوان%' OR c.name LIKE '%دخترانه%' OR parent.name LIKE '%دخترانه%' OR c.name LIKE '%پسرانه%' OR parent.name LIKE '%پسرانه%')";
}
$maxProducts = isset($_GET['items']) && is_scalar($_GET['items']) ? (int)$_GET['items'] : 6;
$maxProducts = max(3, min(12, $maxProducts));

$plan = ['items' => [], 'total' => 0, 'remaining' => 0, 'budget' => $budget];
$eligibleCount = 0;
$userGroup = current_user_group();
$customerId = is_customer_logged_in() ? (int)($_SESSION['customer_id'] ?? 0) : 0;

if ($hasBudget) {
    $sql = "
        SELECT
            p.id, p.code, p.name, p.slug, p.base_moq, p.base_price, p.unit, p.created_at,
            c.name AS category_name,
            COALESCE(parent.id, c.id) AS category_group_id,
            COALESCE(parent.name, c.name) AS category_group_name,
            GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available,
            COALESCE(sold.total_sold, 0) AS sales_score,
            COALESCE(personal.personal_sold, 0) AS personal_sales_score,
            (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
            (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_main DESC, pi.sort_order ASC LIMIT 1) AS image_path
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id AND c.is_active = 1
        LEFT JOIN categories parent ON parent.id = c.parent_id AND parent.is_active = 1
        LEFT JOIN inventory inv ON inv.product_id = p.id
        LEFT JOIN (
            SELECT oi.product_id, SUM(GREATEST(0, oi.qty - COALESCE(oi.qty_cancelled, 0))) AS total_sold
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')
              GROUP BY oi.product_id
        ) sold ON sold.product_id = p.id
        LEFT JOIN (
            SELECT oi.product_id, SUM(GREATEST(0, oi.qty - COALESCE(oi.qty_cancelled, 0))) AS personal_sold
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            WHERE o.user_id = ?
              AND o.status IN ('delivered', 'shipped', 'shipped-pik', 'shipped-post', 'shipped-tipax', 'shipped-barbari')
              GROUP BY oi.product_id
        ) personal ON personal.product_id = p.id
        WHERE p.is_active = 1
          AND p.status = 'active'
          {$genderSql}
        ORDER BY personal_sales_score DESC, sales_score DESC, p.id DESC
        LIMIT 120
    ";
    $productStmt = db()->prepare($sql);
    $productStmt->execute([$customerId]);
    $rows = $productStmt->fetchAll(PDO::FETCH_ASSOC);
    // Add a newest-first window so recently added products are not hidden by bestseller ranking.
    $newestSql = preg_replace(
        '/ORDER BY personal_sales_score DESC, sales_score DESC, p.id DESC\s+LIMIT 120/',
        'ORDER BY p.created_at DESC, p.id DESC LIMIT 160',
        $sql
    );
    if (is_string($newestSql) && $newestSql !== $sql) {
        $newestStmt = db()->prepare($newestSql);
        $newestStmt->execute([$customerId]);
        $rowsById = [];
        foreach (array_merge($rows, $newestStmt->fetchAll(PDO::FETCH_ASSOC)) as $row) {
            $rowsById[(int)$row['id']] = $row;
        }
        $rows = array_values($rowsById);
    }
    $candidates = [];

    foreach ($rows as $row) {
        $moq = max(1, (int)$row['base_moq']);
        $stock = max(0, (int)$row['qty_available']);
        if ($stock < $moq) {
            continue;
        }

        $pricing = PricingService::calculate(db(), (int)$row['id'], $moq, $userGroup);
        $unitPrice = max(0, (int)($pricing['unit_price'] ?? 0));
        if ($unitPrice < 1 || ($unitPrice * $moq) > $budget) {
            continue;
        }

        $row['moq'] = $moq;
        $row['stock'] = $stock;
        $row['unit_price'] = $unitPrice;
        $row['line_total'] = $unitPrice * $moq;
        $row['category_group_id'] = (int)$row['category_group_id'];
        $row['sales_score'] = (int)$row['sales_score'];
        $row['personal_sales_score'] = (int)$row['personal_sales_score'];
        $row['unit_label'] = unit_label($row['unit_code'] ?: $row['unit']);
        $candidates[] = $row;
    }

    $eligibleCount = count($candidates);

    // Build the available category mix from eligible, server-priced products only.
    $categoryOptions = [];
    foreach ($candidates as $candidate) {
        $categoryId = (int)$candidate['category_group_id'];
        if ($categoryId > 0 && !isset($categoryOptions[$categoryId])) {
            $categoryOptions[$categoryId] = (string)$candidate['category_group_name'];
        }
    }
    ksort($categoryOptions);

    // Normalize user slider weights to exactly 100; never trust submitted percentages.
    $submittedShares = isset($_GET['share']) && is_array($_GET['share']) ? $_GET['share'] : [];
    $shareWeights = [];
    foreach ($categoryOptions as $categoryId => $categoryName) {
        $rawShare = $submittedShares[$categoryId] ?? $submittedShares[(string)$categoryId] ?? null;
        $shareWeights[$categoryId] = is_scalar($rawShare) && preg_match('/^\\d{1,3}$/', (string)$rawShare)
            ? min(100, (int)$rawShare)
            : 0;
    }
    $weightTotal = array_sum($shareWeights);
    if ($weightTotal < 1 && $categoryOptions) {
        $shareWeights = array_fill_keys(array_keys($categoryOptions), 1);
        $weightTotal = count($categoryOptions);
    }

    $categoryShares = [];
    $categoryBudgets = [];
    $shareAssigned = 0;
    $budgetAssigned = 0;
    $categoryCount = count($categoryOptions);
    $categoryIndex = 0;
    foreach ($categoryOptions as $categoryId => $categoryName) {
        $categoryIndex++;
        $share = $weightTotal > 0 ? (int)floor(($shareWeights[$categoryId] * 100) / $weightTotal) : 0;
        if ($categoryIndex === $categoryCount) {
            $share = 100 - $shareAssigned;
        }
        $shareAssigned += $share;
        $categoryShares[$categoryId] = $share;

        $allocation = intdiv($budget * $share, 100);
        $budgetAssigned += $allocation;
        $categoryBudgets[$categoryId] = $allocation;
    }

    // Curate the requested package from best-selling and newest eligible products.
    $popularCandidates = $candidates;
    usort($popularCandidates, static function (array $a, array $b): int {
        $personal = (int)$b['personal_sales_score'] <=> (int)$a['personal_sales_score'];
        if ($personal !== 0) return $personal;
        $sales = (int)$b['sales_score'] <=> (int)$a['sales_score'];
        return $sales !== 0 ? $sales : ((int)$b['id'] <=> (int)$a['id']);
    });
    $popularSelected = array_slice($popularCandidates, 0, (int)$package['popular']);
    $selectedIds = [];
    foreach ($popularSelected as &$popularItem) {
        $popularItem['is_new'] = 0;
        $selectedIds[(int)$popularItem['id']] = true;
    }
    unset($popularItem);

    $newestCandidates = $candidates;
    usort($newestCandidates, static function (array $a, array $b): int {
        $date = strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        return $date !== 0 ? $date : ((int)$b['id'] <=> (int)$a['id']);
    });
    $newSelected = [];
    foreach ($newestCandidates as $newItem) {
        $id = (int)$newItem['id'];
        if (isset($selectedIds[$id])) continue;
        $newItem['is_new'] = 1;
        $newSelected[] = $newItem;
        $selectedIds[$id] = true;
        if (count($newSelected) >= (int)$package['new']) break;
    }
    $collectionCandidates = array_merge($popularSelected, $newSelected);
    $collectionBudget = array_sum(array_map(static fn(array $item): int => (int)$item['line_total'], $collectionCandidates)) + 1;
    $plan = SmartCartPlanner::plan($collectionCandidates, $collectionBudget, max(1, count($collectionCandidates)), []);
}

$pageTitle = 'سبد خرید هوشمند | رابطی';
$pageDescription = 'پیشنهاد ترکیب خرید عمده بر اساس بودجه، موجودی، حداقل سفارش، قیمت معتبر مشتری و فروش واقعی محصولات و سوابق خرید مشتری.';
$pageRobots = 'noindex,follow';

ob_start();
?>
<section class="smart-cart-page">
    <header class="sc-hero">
        <span class="sc-eyebrow">ابزار هوشمند خرید عمده</span>
        <h1>بودجه‌ات را مشخص کن؛ ترکیب خریدت را ببین</h1>
        <p>رابطی با توجه به قیمت قابل اعمال برای شما، حداقل سفارش، موجودی فعلی و فروش واقعی کالاها یک ترکیب پیشنهادی و متنوع می‌سازد. <?php if ($customerId > 0): ?>سابقه خریدهای تحویل‌شده شما نیز در اولویت پیشنهاد لحاظ می‌شود.<?php else: ?>برای خرید مهمان، محبوبیت واقعی کالاها مبنای پیشنهاد است.<?php endif; ?></p>
    </header>

    <form method="get" action="/smart-cart" class="sc-budget-form">
        <div class="sc-budget-field">
            <label for="scBudget">بودجه خرید (تومان)</label>
            <input id="scBudget" name="budget" type="text" inputmode="numeric" pattern="[0-9۰-۹٬, ]*"
                value="<?= $hasBudget ? $numFa($budget) : '' ?>" placeholder="مثلاً ۱۵٬۰۰۰٬۰۰۰" required>
        </div>
        <div class="sc-count-field">
            <label for="scItems">تعداد تنوع کالا</label>
            <select id="scItems" name="items">
                <?php foreach ([3,4,5,6,8,10,12] as $count): ?>
                    <option value="<?= $count ?>" <?= $maxProducts === $count ? 'selected' : '' ?>><?= $numFa($count) ?> کالا</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="sc-gender-field">
            <label for="scGender">گروه محصولات</label>
            <select id="scGender" name="gender">
                <?php foreach ($genderLabels as $genderKey => $genderLabel): ?>
                    <option value="<?= $h($genderKey) ?>" <?= $genderFilter === $genderKey ? 'selected' : '' ?>><?= $h($genderLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit">ساخت ترکیب پیشنهادی</button>
    </form>

    <?php if ($rawBudget !== '' && !$hasBudget): ?>
        <p class="sc-form-error" role="alert">بودجه را به‌صورت عددی و حداقل ۱۰۰٬۰۰۰ تومان وارد کنید.</p>
    <?php endif; ?>

    <?php if ($hasBudget): ?>
        <section class="sc-results" aria-labelledby="sc-results-title">
            <div class="sc-results-heading">
                <div>
                    <span class="sc-eyebrow">پیشنهاد بر پایه داده‌های واقعی</span>
                    <h2 id="sc-results-title">ترکیب پیشنهادی خرید</h2>
                    <p>اولویت با کالاهای پرفروش‌تر در دسته‌های متنوع است؛ هر کالا با حداقل سفارش خودش محاسبه شده است.</p>
                </div>
                <span class="sc-count"><?= $numFa(count($plan['items'])) ?> قلم</span>
            </div>

            <?php if ($categoryOptions): ?>
                <form method="get" action="/smart-cart" class="sc-category-allocation" id="scCategoryAllocation">
                    <input type="hidden" name="budget" value="<?= (int)$budget ?>">
                    <input type="hidden" name="items" value="<?= (int)$maxProducts ?>">
                    <input type="hidden" name="gender" value="<?= $h($genderFilter) ?>">
                    <div class="sc-allocation-heading">
                        <div>
                            <strong>بودجه‌ات را بین دسته‌ها تقسیم کن</strong>
                            <p>اهرم هر دسته را با لمس جابه‌جا کن؛ سهم‌ها خودکار روی ۱۰۰٪ تنظیم می‌شوند.</p>
                        </div>
                        <span>مجموع <b id="scShareTotal">۱۰۰٪</b></span>
                    </div>
                    <div class="sc-allocation-list">
                        <?php foreach ($categoryOptions as $categoryId => $categoryName): ?>
                            <label class="sc-allocation-item" for="scShare<?= (int)$categoryId ?>">
                                <span class="sc-allocation-name"><?= $h($categoryName) ?></span>
                                <span class="sc-allocation-value"><b class="sc-share-value"><?= $numFa($categoryShares[$categoryId] ?? 0) ?>٪</b><small class="sc-share-money"><?= $moneyFa($categoryBudgets[$categoryId] ?? 0) ?></small></span>
                                <input class="sc-share-slider" id="scShare<?= (int)$categoryId ?>" type="range" min="0" max="100" step="1"
                                    name="share[<?= (int)$categoryId ?>]" value="<?= (int)($categoryShares[$categoryId] ?? 0) ?>"
                                    data-budget="<?= (int)$budget ?>" aria-label="سهم بودجه <?= $h($categoryName) ?>">
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="sc-allocation-actions">
                        <button type="submit" class="sc-apply-allocation">اعمال تقسیم بودجه و ساخت ترکیب</button>
                        <a class="sc-reset-allocation" href="/smart-cart?budget=<?= (int)$budget ?>&amp;items=<?= (int)$maxProducts ?>&amp;gender=<?= $h($genderFilter) ?>">تقسیم مساوی</a>
                    </div>
                </form>
            <?php endif; ?>

            <div class="sc-totals">
                <div><span>بودجه شما</span><strong><?= $moneyFa($budget) ?></strong></div>
                <div><span>جمع کالاهای پیشنهادی</span><strong><?= $moneyFa($plan['total']) ?></strong></div>
                <div><span>بودجه باقی‌مانده</span><strong><?= $moneyFa($plan['remaining']) ?></strong></div>
            </div>

            <?php if ($plan['items']): ?>
                <div class="sc-product-list">
                    <?php foreach ($plan['items'] as $item): ?>
                        <article class="sc-product" data-product-id="<?= (int)$item['id'] ?>" data-qty="<?= (int)$item['moq'] ?>">
                            <?php if (!empty($item['image_path'])): ?>
                                <img src="<?= $h($item['image_path']) ?>" alt="" loading="lazy" width="72" height="72">
                            <?php endif; ?>
                            <div class="sc-product-main">
                                <span class="sc-category"><?= $h($item['category_group_name']) ?><?= (int)$item['personal_sales_score'] > 0 ? ' · خرید قبلی شما' : '' ?></span>
                                <a href="/product/<?= $h($item['slug']) ?>" class="sc-product-name"><?= $h($item['name']) ?></a>
                                <span class="sc-code">کد <?= $h($item['code']) ?> · <?= $numFa($item['sales_score']) ?> عدد فروش ثبت‌شده</span>
                                <span class="sc-product-meta">حداقل سفارش: <?= $numFa($item['moq']) ?> <?= $h($item['unit_label']) ?> · موجودی فعلی: <?= $numFa($item['stock']) ?></span>
                            </div>
                            <div class="sc-product-price">
                                <strong><?= $moneyFa($item['line_total']) ?></strong>
                                <span><?= $numFa($item['moq']) ?> × <?= $moneyFa($item['unit_price']) ?></span>
                                <button type="button" class="sc-add-one">افزودن به سبد</button>
                                <span class="sc-item-status" role="status" aria-live="polite"></span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <div class="sc-add-all-wrap">
                    <p>افزودن کالاها به سبد، مقدار فعلی همان کالاها را افزایش می‌دهد. موجودی و قیمت هنگام افزودن و در مرحله تسویه دوباره کنترل می‌شوند.</p>
                    <button type="button" id="scAddAll">افزودن همه پیشنهادها به سبد خرید</button>
                    <a href="/cart">مشاهده سبد خرید</a>
                </div>
            <?php else: ?>
                <div class="sc-empty">
                    <h3>با این بودجه ترکیب قابل سفارشی پیدا نشد</h3>
                    <p>بودجه را افزایش دهید یا تعداد تنوع کالا را کمتر کنید. کالاهای بدون موجودی کافی یا بدون قیمت معتبر وارد پیشنهاد نمی‌شوند.</p>
                </div>
            <?php endif; ?>
        </section>
        <p class="sc-disclaimer">این ابزار پیشنهاددهنده است، نه تضمین بهترین ترکیب یا ثبت سفارش. امتیاز فروش از سفارش‌های ارسال‌شده و تحویل‌شده محاسبه شده است. هزینه ارسال، تخفیف‌های احتمالی سطح سبد و تغییرات بعدی موجودی در این برآورد نیست؛ قیمت و موجودی نهایی در سبد خرید و تسویه مجدداً محاسبه می‌شود.</p>
    <?php else: ?>
        <div class="sc-intro-note">
            <strong>چطور کار می‌کند؟</strong>
            <p>بودجه و تعداد تنوع دلخواه را وارد کنید. پیشنهادها از محصولات فعال و قابل سفارش انتخاب می‌شوند و برای جلوگیری از تمرکز روی یک دسته، ترکیب تا حد امکان بین دسته‌های اصلی پخش می‌شود.</p>
        </div>
    <?php endif; ?>
</section>

<script>
(function () {
    'use strict';
    var allocationForm = document.getElementById('scCategoryAllocation');
    if (allocationForm) {
        var sliders = Array.from(allocationForm.querySelectorAll('.sc-share-slider'));
        var totalLabel = document.getElementById('scShareTotal');
        var formatFa = function (value) { return new Intl.NumberFormat('fa-IR').format(Math.round(value)); };
        var updateAllocationLabels = function () {
            var total = 0;
            sliders.forEach(function (slider) {
                var value = Math.max(0, Math.min(100, parseInt(slider.value, 10) || 0));
                total += value;
                var item = slider.closest('.sc-allocation-item');
                var share = item.querySelector('.sc-share-value');
                var money = item.querySelector('.sc-share-money');
                share.textContent = formatFa(value) + '٪';
                money.textContent = formatFa(Math.floor((Number(slider.dataset.budget) * value) / 100)) + ' تومان';
                slider.style.setProperty('--share-progress', value + '%');
            });
            if (totalLabel) totalLabel.textContent = formatFa(total) + '٪';
        };
        if (sliders.length === 1) {
            sliders[0].value = '100';
            sliders[0].disabled = true;
        }
        sliders.forEach(function (active) {
            active.addEventListener('input', function () {
                var target = Math.max(0, Math.min(100, parseInt(active.value, 10) || 0));
                var others = sliders.filter(function (slider) { return slider !== active; });
                if (!others.length) {
                    active.value = '100';
                    updateAllocationLabels();
                    return;
                }
                var remaining = 100 - target;
                var weight = others.reduce(function (sum, slider) { return sum + Math.max(0, parseInt(slider.value, 10) || 0); }, 0);
                var assigned = 0;
                others.forEach(function (slider, index) {
                    var next = index === others.length - 1
                        ? remaining - assigned
                        : (weight > 0
                            ? Math.floor(remaining * Math.max(0, parseInt(slider.value, 10) || 0) / weight)
                            : Math.floor(remaining / others.length));
                    slider.value = String(Math.max(0, next));
                    assigned += Math.max(0, next);
                });
                updateAllocationLabels();
            });
        });
        updateAllocationLabels();
    }

    var addAll = document.getElementById('scAddAll');
    var addAllWrap = document.querySelector('.sc-add-all-wrap');
    if (!addAll || !addAllWrap) return;

    var rows = Array.from(document.querySelectorAll('.sc-product'));
    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? meta.content : '';

    function addProduct(row) {
        var data = new FormData();
        data.append('action', 'add');
        data.append('product_id', row.dataset.productId);
        data.append('qty', row.dataset.qty);
        return fetch('/api/cart', {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': token}
        }).then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok || !body || !body.ok) {
                    throw new Error(body && body.error ? body.error : 'افزودن کالا انجام نشد.');
                }
                return body;
            });
        });
    }

    addAllWrap.addEventListener('click', async function (event) {
        var target = event.target;
        var singleButton = target && target.closest ? target.closest('.sc-add-one') : null;
        if (!singleButton && (!target || target.id !== 'scAddAll')) return;
        var selected = singleButton ? [singleButton.closest('.sc-product')] : rows.filter(function (row) {
            var itemButton = row.querySelector('.sc-add-one');
            return itemButton && !itemButton.disabled;
        });
        if (!selected.length) return;
        if (!token) {
            window.alert('نشست امنیتی صفحه معتبر نیست. صفحه را تازه‌سازی کنید.');
            return;
        }

        addAll.disabled = true;
        var success = 0;
        var failed = 0;

        for (var i = 0; i < selected.length; i++) {
            var row = selected[i];
            if (!row) continue;
            var button = row.querySelector('.sc-add-one');
            var status = row.querySelector('.sc-item-status');
            button.disabled = true;
            status.textContent = 'در حال افزودن…';
            try {
                var result = await addProduct(row);
                success++;
                status.textContent = 'به سبد اضافه شد.';
                status.classList.add('is-success');
                if (window.updateCartBadges) window.updateCartBadges(result.count);
            } catch (error) {
                failed++;
                status.textContent = error && error.message ? error.message : 'خطا در افزودن.';
                status.classList.add('is-error');
                button.disabled = false;
            }
        }

        addAll.disabled = false;
        if (!singleButton) {
            addAll.textContent = success
                ? success + ' قلم اضافه شد' + (failed ? '؛ ' + failed + ' مورد ناموفق' : '')
                : 'تلاش دوباره برای افزودن پیشنهادها';
        }
        if (success && window.showToast) window.showToast('✓ ' + success + ' قلم به سبد اضافه شد');
    });
})();
</script>
<?php
$content = ob_get_clean();
$pageCss = ['/assets/css/smart-cart.css?v=2'];
require ROOT_PATH . '/views/layouts/main.php';
