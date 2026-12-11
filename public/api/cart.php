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
    if (!isset($_SESSION['guest_cart']) || !is_array($_SESSION['guest_cart'])) $_SESSION['guest_cart'] = [];
    return $_SESSION['guest_cart'];
}
function saveGuestCart(array $cart): void { $_SESSION['guest_cart'] = $cart; }
function guestCartCount(): int { return array_sum(array_map('intval', getGuestCart())); }

function getOrCreateCart(PDO $db, int $userId): int
{
    $stmt = $db->prepare("SELECT id FROM carts WHERE user_id = ? AND status='active' LIMIT 1");
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    if ($id) return (int)$id;
    $stmt = $db->prepare("SELECT id FROM carts WHERE user_id = ? LIMIT 1");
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
function cartSnapshot(PDO $db, bool $isCustomer, int $userId, ?int $cartId = null): array
{
    if (!$isCustomer || $userId <= 0) {
        $items = [];
        foreach (getGuestCart() as $pid => $qty) {
            $qty = max(0, (int)$qty);
            if ($qty > 0) $items[(string)(int)$pid] = $qty;
        }
        $subtotal = 0;
        foreach ($items as $productId => $qty) {
            try {
                $pricing = PricingService::calculate($db, (int)$productId, (int)$qty, 'regular');
                $subtotal += max(0, (int)($pricing['line_total'] ?? 0));
            } catch (Throwable $e) {
                // A deleted or unpriceable item remains visible for removal, but never contributes a guessed amount.
                error_log('[guest-cart-snapshot] ' . $e->getMessage());
            }
        }
        return [
            'items' => $items,
            'count' => array_sum($items),
            'product_count' => count($items),
            'subtotal' => $subtotal
        ];
    }

    if (!$cartId) {
        $stmt = $db->prepare("SELECT id FROM carts WHERE user_id=? AND status='active' LIMIT 1");
        $stmt->execute([$userId]);
        $cartId = (int)($stmt->fetchColumn() ?: 0);
    }

    if ($cartId <= 0) {
        return ['items' => [], 'count' => 0, 'product_count' => 0, 'subtotal' => 0];
    }

    $stmt = $db->prepare("SELECT product_id, qty FROM cart_items WHERE cart_id=? ORDER BY id ASC");
    $stmt->execute([$cartId]);
    $items = [];
    $count = 0;
    $subtotal = 0;
    $groupCode = current_user_group();

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $productId = (int)$row['product_id'];
        $qty = max(0, (int)$row['qty']);
        if ($productId <= 0 || $qty <= 0) continue;
        $items[(string)$productId] = $qty;
        $count += $qty;
        $pricing = PricingService::calculate($db, $productId, $qty, $groupCode);
        $subtotal += (int)($pricing['line_total'] ?? 0);
    }

    return [
        'items' => $items,
        'count' => $count,
        'product_count' => count($items),
        'subtotal' => $subtotal
    ];
}

function productCartRules(PDO $db, int $productId): array
{
    $stmt = $db->prepare("
        SELECT p.id, p.base_moq, p.is_active,
               GREATEST(0, COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)) AS stock
        FROM products p
        LEFT JOIN inventory inv ON inv.product_id=p.id
        WHERE p.id=? AND p.is_active=1 LIMIT 1
    ");
    $stmt->execute([$productId]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product || !(int)$product['is_active']) cartJson(['ok'=>false,'error'=>'این محصول در دسترس نیست.'], 404);
    $product['moq'] = max(1, (int)$product['base_moq']);
    $product['stock'] = max(0, (int)$product['stock']);
    $availableStock = $product['stock'];
    if ($availableStock < $product['moq']) cartJson(['ok'=>false,'error'=>'موجودی محصول کمتر از حداقل سفارش است.'], 422);
    return $product;
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'GET') {
    $cartId = $isCustomer ? getOrCreateCart($db, $userId) : null;
    cartJson(array_merge(['ok' => true], cartSnapshot($db, $isCustomer, $userId, $cartId)));
}
if ($method !== 'POST') cartJson(['ok'=>false,'error'=>'روش درخواست پشتیبانی نمی‌شود.'], 405);

verify_csrf();
$action = strtolower(trim((string)($_POST['action'] ?? 'add')));
$productId = (int)($_POST['product_id'] ?? 0);
$qtyRaw = $_POST['qty'] ?? null;
$qty = $qtyRaw === null ? 0 : (int)$qtyRaw;
if (!in_array($action, ['add','update','remove'], true)) cartJson(['ok'=>false,'error'=>'عملیات سبد نامعتبر است.'], 422);
if ($productId < 1) cartJson(['ok'=>false,'error'=>'شناسه محصول نامعتبر است.'], 422);

if ($action === 'remove' || ($action === 'update' && $qty <= 0)) {
    if ($isCustomer) {
        $cartId = getOrCreateCart($db, $userId);
        $db->prepare("DELETE FROM cart_items WHERE cart_id=? AND product_id=?")->execute([$cartId, $productId]);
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
if ($qty < 1) cartJson(['ok'=>false,'error'=>'تعداد درخواستی معتبر نیست.'], 422);

if (!$isCustomer) {
    $product = productCartRules($db,$productId);
    $availableStock = max(0, (int)$product['stock']);
    $cart = getGuestCart();
    $current = max(0,(int)($cart[$productId]??0));
    $targetQty = $action === 'add' ? $current + $qty : $qty;
    if ($targetQty < $product['moq']) cartJson(['ok'=>false,'error'=>'حداقل سفارش این محصول '.number_format($product['moq']).' عدد است.'],422);
    if ($targetQty > $availableStock) cartJson(['ok'=>false,'error'=>'موجودی کافی نیست؛ حداکثر قابل سفارش '.number_format($availableStock).' عدد است.'],422);
    $cart[$productId] = $targetQty;
    saveGuestCart($cart);
    cartJson(array_merge(
        ['ok' => true, 'qty' => $targetQty, 'msg' => 'به سبد اضافه شد.'],
        cartSnapshot($db, false, 0)
    ));
}

$cartId = getOrCreateCart($db,$userId);
try {
    $db->beginTransaction();
    $lockCart = $db->prepare("SELECT id FROM carts WHERE id=? AND user_id=? AND status='active' FOR UPDATE");
    $lockCart->execute([$cartId,$userId]);
    if (!$lockCart->fetchColumn()) throw new RuntimeException('سبد خرید فعال پیدا نشد.');

    /* ترتیب قفل با checkout یکسان نگه داشته می‌شود: carts -> cart_items -> products -> inventory. */
    $itemStmt = $db->prepare("SELECT qty FROM cart_items WHERE cart_id=? AND product_id=? FOR UPDATE");
    $itemStmt->execute([$cartId,$productId]);
    $current = (int)($itemStmt->fetchColumn() ?: 0);

    $productStmt = $db->prepare("SELECT id,base_moq,is_active FROM products WHERE id=? AND is_active=1 LIMIT 1 FOR UPDATE");
    $productStmt->execute([$productId]);
    $product = $productStmt->fetch(PDO::FETCH_ASSOC);
    if (!$product || !(int)$product['is_active']) throw new RuntimeException('این محصول در دسترس نیست.');
    $moq = max(1,(int)$product['base_moq']);

    /* قفل مستقل ردیف موجودی؛ از ابهام قفل‌گذاری روی سمت nullable در LEFT JOIN جلوگیری می‌کند. */
    $inventoryStmt = $db->prepare("
        SELECT GREATEST(0,COALESCE(qty_physical,0)-COALESCE(reserved,0)-COALESCE(unsellable,0))
        FROM inventory WHERE product_id=? FOR UPDATE
    ");
    $inventoryStmt->execute([$productId]);
    $stockValue = $inventoryStmt->fetchColumn();
    $stock = max(0,(int)($stockValue === false ? 0 : $stockValue));
    if ($stock < $moq) throw new RuntimeException('موجودی محصول کمتر از حداقل سفارش است.');

    $targetQty = $action === 'add' ? $current + $qty : $qty;
    $availableStock = $stock;
    if ($targetQty < $moq) throw new RuntimeException('حداقل سفارش این محصول '.number_format($moq).' عدد است.');
    if ($targetQty > $availableStock) throw new RuntimeException('موجودی کافی نیست؛ حداکثر قابل سفارش '.number_format($availableStock).' عدد است.');

    if ($current > 0) {
        $db->prepare("UPDATE cart_items SET qty=? WHERE cart_id=? AND product_id=?")->execute([$targetQty,$cartId,$productId]);
    } else {
        $db->prepare("INSERT INTO cart_items (cart_id,product_id,qty) VALUES (?,?,?)")->execute([$cartId,$productId,$targetQty]);
    }
    $db->commit();
    cartJson(array_merge(
        ['ok' => true, 'qty' => $targetQty, 'msg' => 'به سبد اضافه شد.'],
        cartSnapshot($db, true, $userId, $cartId)
    ));
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('CART_API_ERROR: '.$e->getMessage());
    $status = $e instanceof RuntimeException ? 422 : 500;
    cartJson(['ok'=>false,'error'=>$e instanceof RuntimeException ? $e->getMessage() : 'خطایی در به‌روزرسانی سبد خرید رخ داد.'],$status);
}
