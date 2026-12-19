<?php
/* Quick bulk ordering for wholesale buyers — guest and signed-in carts use the same cart API. */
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

$query = isset($_GET['q']) && is_scalar($_GET['q']) ? trim((string)$_GET['q']) : '';
$query = function_exists('mb_substr') ? mb_substr($query, 0, 80, 'UTF-8') : substr($query, 0, 240);

$sql = "
    SELECT
        p.id, p.code, p.name, p.slug, p.base_moq, p.base_price,
        c.name AS category_name,
        GREATEST(0, COALESCE(inv.qty_physical, 0) - COALESCE(inv.reserved, 0) - COALESCE(inv.unsellable, 0)) AS qty_available,
        (SELECT spec_value FROM product_specs WHERE product_id = p.id AND spec_key = 'واحد سفارش' LIMIT 1) AS unit_code,
        (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_main DESC, pi.sort_order ASC LIMIT 1) AS image_path
    FROM products p
    INNER JOIN categories c ON c.id = p.category_id AND c.is_active = 1
    LEFT JOIN inventory inv ON inv.product_id = p.id
    WHERE p.is_active = 1
";
$params = [];
if ($query !== '') {
    $sql .= " AND (
        REPLACE(REPLACE(p.name, 'ي', 'ی'), 'ك', 'ک') LIKE ?
        OR p.code LIKE ?
        OR REPLACE(REPLACE(COALESCE(p.brand, ''), 'ي', 'ی'), 'ك', 'ک') LIKE ?
        OR REPLACE(REPLACE(c.name, 'ي', 'ی'), 'ك', 'ک') LIKE ?
    ) ";
    $normalizedQuery = strtr($query, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']);
    $like = '%' . $normalizedQuery . '%';
    $params = [$like, $like, $like, $like];
}
$sql .= " ORDER BY p.id DESC LIMIT 40";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$userGroup = current_user_group();
$marketerOrderContext = $_SESSION['marketer_order_context'] ?? null;
$assistedOrderMode = false;
if (is_array($marketerOrderContext)) {
    $contextMarketerId = (int)($marketerOrderContext['marketer_id'] ?? 0);
    $contextEnteredById = (int)($marketerOrderContext['entered_by_marketer_id'] ?? ($_SESSION['customer_id'] ?? 0));
    $operatorId = (int)($_SESSION['customer_id'] ?? 0);
    $operatorStmt = db()->prepare("SELECT profile_type,parent_marketer_id,status FROM marketer_profiles WHERE user_id=? LIMIT 1");
    $operatorStmt->execute([$operatorId]);
    $operatorProfile = $operatorStmt->fetch(PDO::FETCH_ASSOC);
    $validOperator = $operatorProfile && $operatorProfile['status'] === 'active'
        && $contextEnteredById === $operatorId
        && (
            ($operatorProfile['profile_type'] === 'marketer' && $contextMarketerId === $operatorId)
            || ($operatorProfile['profile_type'] === 'assistant' && (int)$operatorProfile['parent_marketer_id'] === $contextMarketerId)
        );
    $ownerStmt = db()->prepare("SELECT 1 FROM marketer_profiles WHERE user_id=? AND status='active' AND profile_type='marketer' LIMIT 1");
    $ownerStmt->execute([$contextMarketerId]);
    if ($validOperator && $contextMarketerId > 0 && $ownerStmt->fetchColumn()
        && (int)($marketerOrderContext['started_at'] ?? 0) >= time() - 3600) {
        $assistedOrderMode = true;
        $buyerStmt = db()->prepare("SELECT id,customer_group FROM users WHERE mobile=? AND role='customer' AND is_active=1 LIMIT 1");
        $buyerStmt->execute([(string)($marketerOrderContext['buyer_mobile'] ?? '')]);
        $buyerPreview = $buyerStmt->fetch(PDO::FETCH_ASSOC);
        if ($buyerPreview) {
            $buyerGroup = (string)($buyerPreview['customer_group'] ?? '');
            if ($buyerGroup === '') {
                $companyStmt = db()->prepare("SELECT c.customer_group FROM company_users cu JOIN companies c ON c.id=cu.company_id WHERE cu.user_id=? ORDER BY c.id DESC LIMIT 1");
                $companyStmt->execute([(int)$buyerPreview['id']]);
                $buyerGroup = (string)($companyStmt->fetchColumn() ?: '');
            }
            $userGroup = $buyerGroup !== '' ? $buyerGroup : 'regular';
        } else {
            $userGroup = 'regular';
        }
    }
}
$pageTitle = 'سفارش سریع عمده | رابطی';
$pageDescription = 'ثبت هم‌زمان چند قلم جوراب عمده با جستجوی کد یا نام محصول، کنترل حداقل سفارش و افزودن سریع به سبد خرید.';
$pageRobots = 'noindex,follow';

ob_start();
?>
<section class="quick-order-page">
    <header class="qo-heading">
        <span class="qo-eyebrow">ویژه خرید عمده و همکاران</span>
        <h1>سفارش سریع</h1>
        <p>کد یا نام چند محصول را جستجو کنید، تعداد هرکدام را مشخص کنید و همه را یکجا به سبد اضافه کنید.</p>
    </header>

    <?php if (!$assistedOrderMode): ?><div class="qo-smart-entry"><div><strong>برای خرید با بودجه مشخص</strong><span>ترکیب پیشنهادی از دسته‌های متنوع، با قیمت و موجودی قابل سفارش</span></div><a href="/smart-cart">ساخت سبد هوشمند</a></div><?php endif; ?>

    <form method="get" action="/quick-order" class="qo-search" role="search" aria-label="جستجوی کالا برای سفارش سریع">
        <label for="qoSearch">جستجوی نام، کد کالا یا دسته‌بندی</label>
        <div class="qo-search-row">
            <input id="qoSearch" type="search" name="q" value="<?= $h($query) ?>" maxlength="80"
                placeholder="مثلاً W-724 یا جوراب مچی زنانه" autocomplete="off">
            <button type="submit">جستجو</button>
            <?php if ($query !== ''): ?>
                <a href="/quick-order" class="qo-clear">پاک کردن</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="qo-summary">
        <div>
            <strong><?= $numFa(count($products)) ?></strong>
            <span>محصول در این فهرست</span>
        </div>
        <a href="/products">مشاهده کاتالوگ کامل ←</a>
    </div>

    <?php if ($products): ?>
        <div class="qo-table-wrap">
            <table class="qo-table">
                <thead>
                    <tr>
                        <th scope="col">انتخاب</th>
                        <th scope="col">محصول</th>
                        <th scope="col">قیمت بسته</th>
                        <th scope="col">حداقل سفارش</th>
                        <th scope="col">موجودی قابل فروش</th>
                        <th scope="col">تعداد سفارش</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                        <?php
                        $productId = (int)$product['id'];
                        $moq = max(1, (int)$product['base_moq']);
                        $stock = max(0, (int)$product['qty_available']);
                        $canOrder = $stock >= $moq;
                        $pricing = PricingService::calculate(db(), $productId, $moq, $userGroup);
                        $unitPrice = (float)($pricing['unit_price'] ?? 0);
                        $priceAvailable = $unitPrice > 0;
                        $canAdd = $canOrder && $priceAvailable;
                        $unitLabel = unit_label($product['unit_code'] ?? 'جفتی');
                        ?>
                        <tr class="qo-row <?= $canAdd ? '' : 'is-disabled' ?>"
                            data-product-id="<?= $productId ?>" data-moq="<?= $moq ?>" data-stock="<?= $stock ?>">
                            <td>
                                <input class="qo-select" type="checkbox" aria-label="انتخاب <?= $h($product['code']) ?>"
                                    <?= $canAdd ? '' : 'disabled' ?>>
                            </td>
                            <td>
                                <div class="qo-product">
                                    <?php if (!empty($product['image_path'])): ?>
                                        <img src="<?= $h($product['image_path']) ?>" alt="" loading="lazy" width="56" height="56">
                                    <?php endif; ?>
                                    <div>
                                        <a href="/product/<?= $h($product['slug']) ?>" class="qo-product-name"><?= $h($product['name']) ?></a>
                                        <span class="qo-product-code">کد <?= $h($product['code']) ?> · <?= $h($product['category_name']) ?></span>
                                        <?php if (!$canOrder): ?>
                                            <span class="qo-row-note is-error">موجودی کمتر از حداقل سفارش است.</span>
                                        <?php elseif (!$priceAvailable): ?>
                                            <span class="qo-row-note is-warning">قیمت نیازمند استعلام است.</span>
                                        <?php endif; ?>
                                        <span class="qo-row-status" aria-live="polite"></span>
                                    </div>
                                </div>
                            </td>
                            <td class="qo-price" data-label="قیمت بسته"><?= $priceAvailable ? $moneyFa($unitPrice) : 'استعلام قیمت' ?></td>
                            <td data-label="حداقل سفارش"><?= $numFa($moq) ?> <?= $h($unitLabel) ?></td>
                            <td data-label="موجودی قابل فروش"><?= $numFa($stock) ?> <?= $h($unitLabel) ?></td>
                            <td data-label="تعداد سفارش">
                                <input class="qo-quantity" type="text" inputmode="numeric" pattern="[0-9۰-۹]*"
                                    value="<?= $numFa($moq) ?>" aria-label="تعداد سفارش <?= $h($product['code']) ?>"
                                    <?= $canAdd ? '' : 'disabled' ?>>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="qo-actions">
            <p>تعداد انتخاب‌شده باید حداقل به اندازه حداقل سفارش همان کالا باشد و از موجودی قابل فروش بیشتر نشود.</p>
            <button type="button" id="qoAddSelected" class="qo-add-selected">افزودن کالاهای انتخاب‌شده به سبد</button>
        </div>
        <div id="qoResult" class="qo-result" role="status" aria-live="polite"></div>
    <?php else: ?>
        <div class="qo-empty">
            <h2>محصولی پیدا نشد</h2>
            <p><?= $query !== '' ? 'کد یا عبارت دیگری را جستجو کنید.' : 'برای شروع، کد یا نام کالای موردنظر را جستجو کنید.' ?></p>
            <a href="/products">رفتن به کاتالوگ محصولات</a>
        </div>
    <?php endif; ?>
</section>

<script>
(function () {
    'use strict';
    var button = document.getElementById('qoAddSelected');
    var result = document.getElementById('qoResult');
    if (!button || !result) return;

    function toEnglishDigits(value) {
        return String(value || '').replace(/[۰-۹٠-٩]/g, function (digit) {
            var persian = '۰۱۲۳۴۵۶۷۸۹';
            var arabic = '٠١٢٣٤٥٦٧٨٩';
            var index = persian.indexOf(digit);
            return index >= 0 ? String(index) : String(arabic.indexOf(digit));
        }).replace(/[,\u066C\s]/g, '');
    }

    button.addEventListener('click', async function () {
        var selectedRows = Array.from(document.querySelectorAll('.qo-row')).filter(function (row) {
            var checkbox = row.querySelector('.qo-select');
            return checkbox && checkbox.checked && !checkbox.disabled;
        });
        if (!selectedRows.length) {
            result.textContent = 'ابتدا حداقل یک کالای قابل سفارش را انتخاب کنید.';
            return;
        }

        var tokenMeta = document.querySelector('meta[name="csrf-token"]');
        var csrfToken = tokenMeta ? tokenMeta.content : '';
        if (!csrfToken) {
            result.textContent = 'نشست امنیتی صفحه معتبر نیست. صفحه را تازه‌سازی کنید.';
            return;
        }

        button.disabled = true;
        var added = 0;
        var failed = 0;
        result.textContent = 'در حال بررسی سبد و ثبت تعدادهای انتخاب‌شده…';

        var cartData;
        try {
            var cartResponse = await fetch('/api/cart', {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            cartData = await cartResponse.json();
            if (!cartResponse.ok || !cartData || !cartData.ok || !cartData.items) {
                throw new Error('خواندن سبد خرید ممکن نشد.');
            }
        } catch (error) {
            button.disabled = false;
            result.textContent = error && error.message ? error.message : 'خطا در خواندن سبد خرید.';
            return;
        }

        for (var i = 0; i < selectedRows.length; i++) {
            var row = selectedRows[i];
            var checkbox = row.querySelector('.qo-select');
            var quantityInput = row.querySelector('.qo-quantity');
            var status = row.querySelector('.qo-row-status');
            var qty = parseInt(toEnglishDigits(quantityInput.value), 10);
            var min = parseInt(row.dataset.moq, 10);
            var stock = parseInt(row.dataset.stock, 10);

            if (!Number.isInteger(qty) || qty < min || qty > stock) {
                failed++;
                status.textContent = 'تعداد باید بین ' + min + ' و ' + stock + ' باشد.';
                status.classList.add('is-error');
                continue;
            }

            var productId = String(row.dataset.productId);
            var currentQty = parseInt(cartData.items[productId] || '0', 10) || 0;
            var formData = new FormData();
            formData.append('action', currentQty > 0 ? 'update' : 'add');
            formData.append('product_id', productId);
            formData.append('qty', String(qty));

            try {
                var response = await fetch('/api/cart', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': csrfToken
                    },
                    credentials: 'same-origin'
                });
                var data = await response.json();
                if (!response.ok || !data || !data.ok) {
                    throw new Error(data && data.error ? data.error : 'افزودن کالا انجام نشد.');
                }
                added++;
                cartData.items[productId] = qty;
                checkbox.checked = false;
                status.textContent = currentQty > 0 ? 'تعداد سبد به‌روزرسانی شد.' : 'به سبد اضافه شد.';
                status.classList.remove('is-error');
                status.classList.add('is-success');
                if (window.updateCartBadges) window.updateCartBadges(data.count);
            } catch (error) {
                failed++;
                status.textContent = error && error.message ? error.message : 'خطا در افزودن کالا.';
                status.classList.add('is-error');
            }
        }

        button.disabled = false;
        result.textContent = added + ' کالا اضافه شد' + (failed ? '؛ ' + failed + ' مورد نیازمند بررسی است.' : '.');
        if (window.showToast && added) window.showToast('✓ ' + added + ' کالا به سبد اضافه شد');
    });
})();
</script>
<?php
$content = ob_get_clean();
$pageCss = ['/assets/css/quick-order.css?v=1'];
require ROOT_PATH . '/views/layouts/main.php';
