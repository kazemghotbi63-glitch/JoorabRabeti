<?php
/* public/api/reorder.php — تکرار سفارش فقط برای سفارش تسویه‌شده */
$__bp = [__DIR__ . '/../../sock-b2b/config/bootstrap.php', __DIR__ . '/../../config/bootstrap.php'];
foreach ($__bp as $__b) { if (is_file($__b)) { require_once $__b; break; } }
unset($__bp, $__b);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';

if (!is_customer_logged_in()) { header('Location: /login'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /account-orders'); exit; }
verify_csrf();

$userId = (int)$_SESSION['customer_id'];
$orderId = (int)($_POST['order_id'] ?? 0);
if ($orderId <= 0) { header('Location: /account-orders'); exit; }
$db = db();
$report = ['added'=>0, 'skipped_oos'=>0, 'skipped_off'=>0, 'adjusted'=>0];

try {
    $db->beginTransaction();
    $lock = $db->prepare("SELECT o.id,o.status,i.total AS invoice_total,i.paid_total,i.status AS invoice_status
        FROM orders o JOIN invoices i ON i.order_id=o.id
        WHERE o.id=? AND o.user_id=? ORDER BY i.id DESC LIMIT 1 FOR UPDATE");
    $lock->execute([$orderId,$userId]);
    $order = $lock->fetch(PDO::FETCH_ASSOC);
    $eligibleStatuses = ['processing','packed','shipping','shipped','shipped-pik','shipped-post','shipped-barbari','shipped-tipax','delivered'];
    if (!$order || !in_array((string)$order['status'],$eligibleStatuses,true)) {
        throw new RuntimeException('فقط سفارش‌های پرداخت‌شده و واردشده به مرحله پردازش یا ارسال قابل تکرار هستند.');
    }
    if ((int)$order['paid_total'] < (int)$order['invoice_total'] && !in_array((string)$order['invoice_status'],['paid','overpaid'],true)) {
        throw new RuntimeException('این سفارش هنوز تسویه کامل نشده است و امکان تکرار آن وجود ندارد.');
    }

    // Atomic upsert is safe with UNIQUE(carts.user_id), including concurrent requests.
    $db->prepare("INSERT INTO carts (user_id,status,created_at) VALUES (?,'active',NOW())
        ON DUPLICATE KEY UPDATE status='active'")->execute([$userId]);
    $cartLock = $db->prepare("SELECT id FROM carts WHERE user_id=? LIMIT 1 FOR UPDATE");
    $cartLock->execute([$userId]);
    $cartId = (int)$cartLock->fetchColumn();
    if ($cartId <= 0) throw new RuntimeException('سبد خرید مشتری قابل بازیابی نیست.');

    $itemsStmt = $db->prepare("SELECT oi.product_id,oi.qty AS old_qty,p.is_active,p.base_moq,
        GREATEST(0,COALESCE(inv.qty_physical,0)-COALESCE(inv.reserved,0)-COALESCE(inv.unsellable,0)) AS available
        FROM order_items oi JOIN products p ON p.id=oi.product_id
        LEFT JOIN inventory inv ON inv.product_id=oi.product_id
        WHERE oi.order_id=? AND COALESCE(oi.qty_cancelled,0)=0 FOR UPDATE");
    $itemsStmt->execute([$orderId]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$items) throw new RuntimeException('اقلام قابل تکرار برای این سفارش وجود ندارد.');

    $find = $db->prepare("SELECT id,qty FROM cart_items WHERE cart_id=? AND product_id=? LIMIT 1 FOR UPDATE");
    $insert = $db->prepare("INSERT INTO cart_items (cart_id,product_id,qty,added_at) VALUES (?,?,?,NOW())");
    $update = $db->prepare("UPDATE cart_items SET qty=? WHERE id=? AND cart_id=?");

    foreach ($items as $item) {
        $pid=(int)$item['product_id']; $avail=(int)$item['available']; $moq=max(1,(int)$item['base_moq']);
        if (!(int)$item['is_active']) { $report['skipped_off']++; continue; }
        if ($avail < $moq) { $report['skipped_oos']++; continue; }
        $qty=(int)$item['old_qty'];
        if ($qty < $moq) { $report['adjusted']++; continue; }
        $find->execute([$cartId,$pid]); $existing=$find->fetch(PDO::FETCH_ASSOC);
        $finalQty=$qty+(int)($existing['qty'] ?? 0);
        if ($finalQty > $avail) {
            $report['skipped_oos']++;
            continue;
        }
        if ($existing) $update->execute([$finalQty,(int)$existing['id'],$cartId]);
        else $insert->execute([$cartId,$pid,$qty]);
        $report['added']++;
    }
    if ($report['added']===0) throw new RuntimeException('هیچ‌یک از اقلام این سفارش در حال حاضر با حداقل سفارش و موجودی قابل افزودن نیست.');
    $_SESSION['reorder_report']=$report;
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    $_SESSION['reorder_report']=['error'=>true,'message'=>$e->getMessage()];
    header('Location: /account-orders?reorder=error'); exit;
}
header('Location: /cart'); exit;
