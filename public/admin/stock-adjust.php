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
require_once ROOT_PATH . '/app/services/OrderService.php';

require_admin();

$db       = db();
$adminId  = (int)$_SESSION['admin_id'];
$flash    = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $productId   = (int)($_POST['product_id'] ?? 0);
    $newPhysical = (int)($_POST['new_physical'] ?? -1);
    $reason      = trim((string)($_POST['reason'] ?? ''));

    if ($productId < 1) {
        $flashErr = 'محصول را انتخاب کنید';
    } elseif ($newPhysical < 0) {
        $flashErr = 'مقدار موجودی باید یک عدد صحیح مثبت یا صفر باشد';
    } elseif (mb_strlen($reason) < 5) {
        $flashErr = 'دلیل اصلاح الزامی است (حداقل ۵ کاراکتر)';
    } else {
        try {
            $db->beginTransaction();
            OrderService::adjustPhysical($db, $productId, $newPhysical, $reason, $adminId);
            $db->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip)
                VALUES (?, 'inventory.adjust', 'product', ?, ?)
            ")->execute([$adminId, $productId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
            $db->commit();
            $flash = 'موجودی اصلاح شد.';
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $flashErr = $e->getMessage();
        }
    }
}

/* فهرست محصولات با موجودی فعلی */
$products = $db->query("
    SELECT p.id, p.code, p.name,
           COALESCE(inv.qty_physical, 0) AS qty_physical,
           COALESCE(inv.reserved, 0)     AS qty_reserved,
           COALESCE(inv.unsellable, 0)    AS qty_unsellable,
           COALESCE(inv.qty_available, 0) AS qty_available_legacy
    FROM products p
    LEFT JOIN inventory inv ON inv.product_id = p.id
    WHERE p.is_active = 1
    ORDER BY p.name
")->fetchAll();

$activeMenu = 'inventory-stock-adjust';
$pageTitle  = 'اصلاح موجودی';

ob_start();
?>

<div class="admin-page-intro">
    <div>
        <span class="admin-kicker">عملیات</span>
        <h1>اصلاح موجودی (فیزیکی)</h1>
        <p>این فرم مقدار <b>فیزیکی</b> موجودی را با مقدار صحیح جدید جایگزین می‌کند و یک رکورد در گردش موجودی ثبت می‌کند.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-success" style="background:#e8f5ee;color:#1a7f4b;padding:12px 16px;border-radius:8px;margin-bottom:16px;">
        ✓ <?= htmlspecialchars($flash) ?>
    </div>
<?php endif; ?>
<?php if ($flashErr): ?>
    <div class="alert alert-error" style="background:#fff0f0;color:#c62828;padding:12px 16px;border-radius:8px;margin-bottom:16px;">
        ✗ <?= htmlspecialchars($flashErr) ?>
    </div>
<?php endif; ?>

<form method="post" class="stock-product-form">
    <?= csrf_field() ?>

    <div class="stock-picker-field">
        <label for="stockAdjustProductSearch">محصول موردنظر:</label>
        <div class="stock-picker">
            <input type="search" id="stockAdjustProductSearch" autocomplete="off"
                placeholder="نام یا کد محصول را تایپ کنید و از نتایج انتخاب کنید…"
                role="combobox" aria-autocomplete="list" aria-expanded="false"
                aria-controls="stockAdjustProductResults">
            <input type="hidden" name="product_id" id="stockAdjustProductId" required>
            <div class="stock-picker-results" id="stockAdjustProductResults" role="listbox" hidden>
                <?php foreach ($products as $p): ?>
                    <?php
                    $productLabel = (string)$p['code'] . ' — ' . (string)$p['name'];
                    $currentQty = (int)($p['qty_physical'] > 0 ? $p['qty_physical'] : $p['qty_available_legacy']);
                    ?>
                    <button type="button" class="stock-picker-option" role="option"
                        data-id="<?= (int)$p['id'] ?>"
                        data-search="<?= htmlspecialchars($productLabel, ENT_QUOTES, 'UTF-8') ?>"
                        data-label="<?= htmlspecialchars($productLabel, ENT_QUOTES, 'UTF-8') ?>"
                        data-current="<?= $currentQty ?>"
                        data-reserved="<?= (int)$p['qty_reserved'] ?>"
                        data-unsellable="<?= (int)$p['qty_unsellable'] ?>">
                        <span><?= htmlspecialchars($productLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        <small>فیزیکی: <?= number_format($currentQty) ?> | رزرو: <?= number_format((int)$p['qty_reserved']) ?></small>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <small class="stock-picker-help" id="stockAdjustProductStatus">برای جست‌وجو، نام یا کد محصول را وارد کنید.</small>
        <div class="stock-selected" id="stockAdjustSelected" hidden>
            <span>محصول انتخاب‌شده:</span>
            <b id="stockAdjustSelectedLabel"></b>
            <button type="button" id="stockAdjustClear" aria-label="تغییر محصول">تغییر</button>
        </div>
        <p class="stock-current-info">
            موجودی فعلی: <b id="current_stock">—</b>
            <span>|</span> رزرو شده: <b id="current_reserved">—</b>
            <span>|</span> غیرقابل‌فروش: <b id="current_unsellable">—</b>
            <span>|</span> قابل فروش: <b id="current_avail">—</b>
        </p>
    </div>

    <div class="stock-picker-field">
        <label for="stockAdjustPhysical">موجودی صحیح فیزیکی:</label>
        <input type="number" name="new_physical" id="stockAdjustPhysical" required min="0" class="stock-number-input">
    </div>
    <div class="stock-picker-field">
        <label for="stockAdjustReason">دلیل اصلاح (الزامی):</label>
        <textarea name="reason" id="stockAdjustReason" required rows="3" maxlength="500"
            placeholder="مثلاً: شمارش فیزیکی انبار و مغایرت با مقدار ثبت‌شده در سیستم" class="stock-full-input"></textarea>
    </div>

    <button type="submit" class="stock-submit"
        onclick="return document.getElementById('stockAdjustProductId').value !== '' && confirm('تأیید اصلاح موجودی؟ این عملیات در گردش موجودی ثبت می‌شود.');">
        ثبت اصلاح
    </button>
</form>

<style>
.stock-product-form{background:#fff;border:1px solid var(--card-border,#e2e8f0);border-radius:14px;padding:20px;max-width:760px;display:grid;gap:16px}
.stock-picker-field{display:grid;gap:7px;min-width:0}
.stock-picker-field>label{font-size:.84rem;font-weight:800;color:#334155}
.stock-picker{position:relative}
.stock-picker input[type=search],.stock-full-input,.stock-number-input{width:100%;min-height:42px;padding:10px 12px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;font:inherit;font-size:.86rem;box-sizing:border-box}
.stock-number-input{max-width:220px}
.stock-picker-results{position:absolute;z-index:30;top:calc(100% + 5px);right:0;left:0;max-height:300px;overflow:auto;background:#fff;border:1px solid #cbd5e1;border-radius:10px;box-shadow:0 12px 30px rgba(15,23,42,.14);padding:5px}
.stock-picker-results[hidden],.stock-selected[hidden]{display:none}
.stock-picker-option{display:flex;width:100%;justify-content:space-between;align-items:center;gap:12px;padding:10px;border:0;border-radius:7px;background:#fff;color:#1f2937;text-align:right;font:inherit;cursor:pointer}
.stock-picker-option:hover,.stock-picker-option:focus{background:#eff6ff;outline:none}
.stock-picker-option small{color:#64748b;white-space:nowrap}
.stock-picker-help{color:#64748b;font-size:.75rem}
.stock-selected{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:10px 12px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:9px;font-size:.8rem}
.stock-selected b{color:#065f46}
.stock-selected button{margin-right:auto;border:0;background:transparent;color:#0f766e;font:inherit;font-weight:800;cursor:pointer}
.stock-current-info{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin:2px 0 0;color:#64748b;font-size:.78rem}
.stock-current-info b{color:#0f172a}
.stock-submit{justify-self:start;padding:10px 22px;background:var(--teal-700,#0f766e);color:#fff;border:0;border-radius:8px;cursor:pointer;font-weight:800}
</style>

<script>
(function () {
    const search = document.getElementById('stockAdjustProductSearch');
    const hidden = document.getElementById('stockAdjustProductId');
    const results = document.getElementById('stockAdjustProductResults');
    const status = document.getElementById('stockAdjustProductStatus');
    const selected = document.getElementById('stockAdjustSelected');
    const selectedLabel = document.getElementById('stockAdjustSelectedLabel');
    const clear = document.getElementById('stockAdjustClear');
    if (!search || !hidden || !results) return;

    const options = Array.from(results.querySelectorAll('.stock-picker-option'));
    let activeIndex = -1;

    function normalize(value) {
        return String(value || '').toLocaleLowerCase('fa')
            .replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').trim();
    }
    function closeResults() {
        results.hidden = true;
        search.setAttribute('aria-expanded', 'false');
        activeIndex = -1;
    }
    function clearCurrent() {
        ['current_stock','current_reserved','current_unsellable','current_avail'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.textContent = '—';
        });
    }
    function choose(option) {
        if (!option) return;
        hidden.value = option.dataset.id || '';
        search.value = option.dataset.label || option.textContent.trim();
        selectedLabel.textContent = search.value;
        selected.hidden = false;
        const physical = parseInt(option.dataset.current || '0', 10);
        const reserved = parseInt(option.dataset.reserved || '0', 10);
        const unsellable = parseInt(option.dataset.unsellable || '0', 10);
        document.getElementById('current_stock').textContent = physical.toLocaleString('fa-IR');
        document.getElementById('current_reserved').textContent = reserved.toLocaleString('fa-IR');
        document.getElementById('current_unsellable').textContent = unsellable.toLocaleString('fa-IR');
        document.getElementById('current_avail').textContent = Math.max(0, physical - reserved - unsellable).toLocaleString('fa-IR');
        status.textContent = 'محصول انتخاب شد. برای تغییر، دکمه «تغییر» را بزنید.';
        closeResults();
    }
    function render() {
        if (hidden.value) { closeResults(); return; }
        const query = normalize(search.value);
        if (!query) {
            results.hidden = true;
            search.setAttribute('aria-expanded', 'false');
            status.textContent = 'برای جست‌وجو، نام یا کد محصول را وارد کنید.';
            return;
        }
        let shown = 0;
        options.forEach(function (option) {
            const match = normalize(option.dataset.search).includes(query);
            option.hidden = !match;
            if (match) shown++;
        });
        Array.from(results.children).forEach(function (el) { el.style.display = el.hidden ? 'none' : ''; });
        results.hidden = shown === 0;
        search.setAttribute('aria-expanded', shown > 0 ? 'true' : 'false');
        status.textContent = shown
            ? shown.toLocaleString('fa-IR') + ' نتیجه پیدا شد؛ یک مورد را انتخاب کنید.'
            : 'محصولی با این نام یا کد پیدا نشد.';
        activeIndex = -1;
    }
    search.addEventListener('input', function () {
        hidden.value = '';
        selected.hidden = true;
        clearCurrent();
        render();
    });
    search.addEventListener('focus', render);
    search.addEventListener('keydown', function (event) {
        const visible = options.filter(function (o) { return !o.hidden; });
        if (event.key === 'ArrowDown' && visible.length) {
            event.preventDefault();
            activeIndex = Math.min(activeIndex + 1, visible.length - 1);
            visible[activeIndex].focus();
        } else if (event.key === 'Escape') {
            closeResults();
        } else if (event.key === 'Enter' && visible.length === 1) {
            event.preventDefault();
            choose(visible[0]);
        }
    });
    options.forEach(function (option) { option.addEventListener('click', function () { choose(option); }); });
    clear.addEventListener('click', function () {
        hidden.value = '';
        search.value = '';
        selected.hidden = true;
        clearCurrent();
        status.textContent = 'برای جست‌وجو، نام یا کد محصول را وارد کنید.';
        search.focus();
    });
    document.addEventListener('click', function (event) {
        if (!event.target.closest('.stock-picker')) closeResults();
    });
})();
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/admin.php';
