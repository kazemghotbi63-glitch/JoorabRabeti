<?php
/* Auto-detect bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) { require_once $__b; break; }
}
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/app/services/PricingService.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$db = db();
$isCustomer = is_customer_logged_in();
$userId = $isCustomer ? (int)($_SESSION['customer_id'] ?? 0) : 0;

function cartJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getGuestCart(): array
{
    if (!isset($_SESSION['guest_cart']) || !is_array($_SESSION['guest_cart'])) {
        $_SESSION['guest_cart'] = [];
    }
    return $_SESSION['guest_cart'];
}

function saveGuestCart(array $cart): void
{
    $_SESSION['guest_cart'] = $cart;
}

function guestCartCount(): int
{
    return array_sum(array_map('intval', getGuestCart()));
}

function getOrCreateCart(PDO $db, int $userId): int
{
    $stmt = $db->prepare("SELECT id FROM carts WHERE user_id = ? AND status='active' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    if ($id) return (int)$id;

    $stmt = $db->prepare("SELECT id FROM carts WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    if ($id) {
        $db->prepare("UPDATE carts SET status='active' WHERE id=?")->execute([$id]);
        return (int)$id;
    }

    $db->prepare("INSERT INTO carts (user_id) VALUES (?)")->execute([$userId]);
    return (int)$db->lastInsertId();
}

function cartCount(PDO $db, int $cartId): int
{
    $stmt = $db->prepare("SELECT COALESCE(SUM(qty),0) FROM cart_items WHERE cart_id=?");
    $stmt->execute([$cartId]);
    return (int)$stmt->fetchColumn();
}

/**
 * ساخت snapshot کامل سبد برای پاسخ API
 * - برای مهمان: از $_SESSION['guest_cart'] با محاسبه‌ی قیمت
 * - برای مشتری لاگین‌شده: از جدول cart_items با محاسبه‌ی قیمت
 */
function cartSnapshot(PDO $db, bool $isCustomer, int $userId, ?int $cartId = null): array
{
    /* ─────────────── شاخه‌ی مهمان ─────────────── */
    if (!$isCustomer || $userId <= 0) {
        $items     = [];
        $count     = 0;
        $subtotal  = 0;
        $groupCode = current_user_group();

        foreach (getGuestCart() as $pid => $qty) {
            $productId = (int)$pid;
            $qty       = max(0, (int)$qty);

            if ($productId <= 0 || $qty <= 0) {
                continue;
            }

            $items[(string)$productId] = $qty;
            $count += $qty;

            $pricing   = PricingService::calculate($db, $productId, $qty, $groupCode);
            $subtotal += (int)($pricing['line_total'] ?? 0);
        }

        return [
            'items'         => $items,
            'count'         => $count,
            'product_count' => count($items),
            'subtotal'      => $subtotal,
        ];
    }

    /* ─────────────── شاخه‌ی مشتری لاگین‌شده ─────────────── */
    if (!$cartId) {
        $stmt = $db->prepare("SELECT id FROM carts WHERE user_id=? AND status='active' ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId]);
        $cartId = (int)($stmt->fetchColumn() ?: 0);
    }

    if ($cartId <= 0) {
        return [
            'items'         => [],
            'count'         => 0,
            'product_count' => 0,
            'subtotal'      => 0,
        ];
    }

    $stmt = $db->prepare("SELECT product_id, qty FROM cart_items WHERE cart_id=? ORDER BY id ASC");
    $stmt->execute([$cartId]);

    $items     = [];
    $count     = 0;
    $subtotal  = 0;
    $groupCode = current_user_group();

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $productId = (int)$row['product_id'];
        $qty       = max(0, (int)$row['qty']);

        if ($productId <= 0 || $qty <= 0) {
            continue;
        }

        $items[(string)$productId] = $qty;
        $count += $qty;

        $pricing   = PricingService::calculate($db, $productId, $qty, $groupCode);
        $subtotal += (int)($pricing['line_total'] ?? 0);
    }

    return [
        'items'         => $items,
        'count'         => $count,
        'product_count' => count($items),
        'subtotal'      => $subtotal,
    ];
}

function productCartRules(PDO $db, int $productId): array
{
    $stmt = $db->prepare("
        SELECT p.id, p.base_moq, p.is_active,
               GREATEST(0, COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)) AS stock
        FROM products p
        LEFT JOIN inventory inv ON inv.product_id=p.id
        WHERE p.id=? LIMIT 1
    ");
    $stmt->execute([$productId]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product || !(int)$product['is_active']) {
        cartJson(['ok' => false, 'error' => 'این محصول در دسترس نیست.'], 404);
    }
    $product['moq']   = max(1, (int)$product['base_moq']);
    $product['stock'] = max(0, (int)$product['stock']);
    if ($product['stock'] < $product['moq']) {
        cartJson(['ok' => false, 'error' => 'موجودی محصول کمتر از حداقل سفارش است.'], 422);
    }
    return $product;
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/* ═══════════ GET — خواندن وضعیت سبد ═══════════ */
if ($method === 'GET') {
    $cartId = $isCustomer ? getOrCreateCart($db, $userId) : null;
    cartJson(array_merge(
        ['ok' => true],
        cartSnapshot($db, $isCustomer, $userId, $cartId)
    ));
}

if ($method !== 'POST') {
    cartJson(['ok' => false, 'error' => 'روش درخواست پشتیبانی نمی‌شود.'], 405);
}

/* ═══════════ POST — افزودن/به‌روزرسانی/حذف ═══════════ */
verify_csrf();

$action    = strtolower(trim((string)($_POST['action'] ?? 'add')));
$productId = (int)($_POST['product_id'] ?? 0);
$qtyRaw    = $_POST['qty'] ?? null;
$qty       = $qtyRaw === null ? 0 : (int)$qtyRaw;

if (!in_array($action, ['add', 'update', 'remove'], true)) {
    cartJson(['ok' => false, 'error' => 'عملیات سبد نامعتبر است.'], 422);
}
if ($productId < 1) {
    cartJson(['ok' => false, 'error' => 'شناسه محصول نامعتبر است.'], 422);
}

/* ── حذف کامل ── */
if ($action === 'remove' || ($action === 'update' && $qty <= 0)) {
    if ($isCustomer) {
        $cartId = getOrCreateCart($db, $userId);
        $db->prepare("DELETE FROM cart_items WHERE cart_id=? AND product_id=?")
           ->execute([$cartId, $productId]);
        cartJson(array_merge(
            ['ok' => true, 'removed' => true, 'qty' => 0],
            cartSnapshot($db, true, $userId, $cartId)
        ));
    }
    $cart = getGuestCart();
    unset($cart[$productId]);
    saveGuestCart($cart);
    cartJson(array_merge(
        ['ok' => true, 'removed' => true, 'qty' => 0],
        cartSnapshot($db, false, 0)
    ));
}

if ($qty < 1) {
    cartJson(['ok' => false, 'error' => 'تعداد درخواستی معتبر نیست.'], 422);
}

/* ── شاخه‌ی مهمان ── */
if (!$isCustomer) {
    $product = productCartRules($db, $productId);
    $cart    = getGuestCart();
    $current = max(0, (int)($cart[$productId] ?? 0));
    $next    = $action === 'add' ? $current + $qty : $qty;

    if ($next < $product['moq']) {
        cartJson([
            'ok'    => false,
            'error' => 'حداقل سفارش این محصول ' . number_format($product['moq']) . ' عدد است.',
        ], 422);
    }
    if ($next > $product['stock']) {
        cartJson([
            'ok'    => false,
            'error' => 'موجودی کافی نیست؛ حداکثر قابل سفارش ' . number_format($product['stock']) . ' عدد است.',
        ], 422);
    }

    $cart[$productId] = $next;
    saveGuestCart($cart);

    cartJson(array_merge(
        ['ok' => true, 'qty' => $next, 'msg' => 'به سبد اضافه شد.'],
        cartSnapshot($db, false, 0)
    ));
}

/* ── شاخه‌ی مشتری لاگین‌شده (با تراکنش و قفل) ── */
$cartId = getOrCreateCart($db, $userId);
try {
    $db->beginTransaction();

    $lockCart = $db->prepare("SELECT id FROM carts WHERE id=? AND user_id=? AND status='active' FOR UPDATE");
    $lockCart->execute([$cartId, $userId]);
    if (!$lockCart->fetchColumn()) {
        throw new RuntimeException('سبد خرید فعال پیدا نشد.');
    }

    /* ترتیب قفل با checkout یکسان: carts -> cart_items -> products -> inventory */
    $itemStmt = $db->prepare("SELECT qty FROM cart_items WHERE cart_id=? AND product_id=? FOR UPDATE");
    $itemStmt->execute([$cartId, $productId]);
    $current = (int)($itemStmt->fetchColumn() ?: 0);

    $productStmt = $db->prepare("SELECT id, base_moq, is_active FROM products WHERE id=? LIMIT 1 FOR UPDATE");
    $productStmt->execute([$productId]);
    $product = $productStmt->fetch(PDO::FETCH_ASSOC);
    if (!$product || !(int)$product['is_active']) {
        throw new RuntimeException('این محصول در دسترس نیست.');
    }
    $moq = max(1, (int)$product['base_moq']);

    $inventoryStmt = $db->prepare("
        SELECT GREATEST(0, COALESCE(qty_physical,0)-COALESCE(reserved,0)-COALESCE(unsellable,0))
        FROM inventory WHERE product_id=? FOR UPDATE
    ");
    $inventoryStmt->execute([$productId]);
    $stockValue = $inventoryStmt->fetchColumn();
    $stock      = max(0, (int)($stockValue === false ? 0 : $stockValue));

    if ($stock < $moq) {
        throw new RuntimeException('موجودی محصول کمتر از حداقل سفارش است.');
    }

    $next = $action === 'add' ? $current + $qty : $qty;

    if ($next < $moq) {
        throw new RuntimeException('حداقل سفارش این محصول ' . number_format($moq) . ' عدد است.');
    }
    if ($next > $stock) {
        throw new RuntimeException('موجودی کافی نیست؛ حداکثر قابل سفارش ' . number_format($stock) . ' عدد است.');
    }

    if ($current > 0) {
        $db->prepare("UPDATE cart_items SET qty=? WHERE cart_id=? AND product_id=?")
           ->execute([$next, $cartId, $productId]);
    } else {
        $db->prepare("INSERT INTO cart_items (cart_id, product_id, qty) VALUES (?,?,?)")
           ->execute([$cartId, $productId, $next]);
    }

    $db->commit();

    cartJson(array_merge(
        ['ok' => true, 'qty' => $next, 'msg' => 'به سبد اضافه شد.'],
        cartSnapshot($db, true, $userId, $cartId)
    ));
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('CART_API_ERROR: ' . $e->getMessage());
    $status = $e instanceof RuntimeException ? 422 : 500;
    cartJson([
        'ok'    => false,
        'error' => $e instanceof RuntimeException
            ? $e->getMessage()
            : 'خطایی در به‌روزرسانی سبد خرید رخ داد.',
    ], $status);
}