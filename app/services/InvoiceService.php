<?php

declare(strict_types=1);

final class InvoiceService
{
    public static function find(PDO $db, int $invoiceId): ?array
    {
        $stmt = $db->prepare("
    SELECT
        i.id                AS invoice_id,
        i.invoice_number,
        i.issued_at,
        i.total             AS invoice_total,
        i.paid_total        AS paid_total,
        i.status            AS invoice_status,
        i.user_id,

        o.id                AS order_id,
        o.order_number,
        o.created_at        AS order_created_at,

        /* ⭐ گیرنده (از orders) */
        o.shipping_name,
        o.shipping_mobile,
        o.shipping_province,
        o.shipping_city,
        o.shipping_address,
        o.shipping_postal,

        /* ⭐ خریدار (از users) */
        u.full_name         AS buyer_full_name,
        u.mobile            AS buyer_mobile,
        u.national_code     AS buyer_national_code,
        u.company_name      AS buyer_company,
        u.economic_code     AS buyer_economic_code,
        u.customer_type     AS buyer_type,

        /* ⭐ مبالغ (از orders) — shipping_cost حذف شد */
        o.subtotal          AS order_subtotal,
        o.discount_total    AS order_discount_total,
        o.shipping_fee      AS order_shipping_fee,
        o.shipping_method   AS order_shipping_method

    FROM invoices i
    INNER JOIN orders o ON o.id = i.order_id
    LEFT  JOIN users  u ON u.id = i.user_id
    WHERE i.id = ?
    LIMIT 1
");
        $stmt->execute([$invoiceId]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$invoice) {
            return null;
        }

        // Prefer immutable invoice snapshots; legacy invoices fall back to their original order/user relations.
        try {
            $partyStmt = $db->prepare("SELECT * FROM invoice_party_snapshots WHERE invoice_id = ? AND party_role = 'buyer' LIMIT 1");
            $partyStmt->execute([$invoiceId]);
            $party = $partyStmt->fetch(PDO::FETCH_ASSOC);
            if ($party) {
                $invoice['buyer_full_name'] = $party['taxpayer_type'] === 'legal' ? ($party['legal_name'] ?: $party['full_name']) : ($party['full_name'] ?: $party['legal_name']);
                $invoice['buyer_national_code'] = $party['national_code'];
                $invoice['buyer_economic_code'] = $party['economic_code'];
                $invoice['buyer_company'] = $party['legal_name'];
                $invoice['buyer_type'] = $party['taxpayer_type'];
                $invoice['buyer_mobile'] = $party['mobile'];
                $invoice['buyer_postal_code'] = $party['postal_code'];
                $invoice['buyer_address'] = $party['address'];
                $invoice['buyer_province'] = $party['province'];
                $invoice['buyer_city'] = $party['city'];
                $invoice['buyer_verification_status'] = $party['verification_status'];
            }
        } catch (PDOException $e) {
            // Compatibility with databases before Migration 054.
        }

        $invoice['items']  = self::getItems($db, (int)$invoice['order_id'], $invoiceId);
        $invoice['totals'] = self::calculateTotals($invoice, $invoice['items']);

        return $invoice;
    }

    private static function getItems(PDO $db, int $orderId, int $invoiceId): array
    {
        try {
            $snapshot = $db->prepare("SELECT source_order_item_id AS id, product_id,
                                            product_code, product_name, quantity AS qty, unit_price,
                                            discount_amount, line_total, unit_name AS unit_code,
                                            0 AS discount_percent, NULL AS image, gross_amount AS base_unit_price
                                     FROM invoice_items WHERE invoice_id = ? ORDER BY id ASC");
            $snapshot->execute([$invoiceId]);
            $snapshotItems = $snapshot->fetchAll(PDO::FETCH_ASSOC);
            if ($snapshotItems) {
                return $snapshotItems;
            }
        } catch (PDOException $e) {
            // Legacy schema: read from order_items below.
        }

        $stmt = $db->prepare("
            SELECT
                oi.id,
                oi.order_id,
                oi.product_id,
                oi.product_code,
                oi.product_name,
                oi.qty,
                oi.base_unit_price,
                oi.discount_percent,
                oi.discount_amount,
                oi.unit_price,
                oi.line_total,
                (
                    SELECT spec_value FROM product_specs
                    WHERE product_id = oi.product_id AND spec_key = 'واحد سفارش'
                    LIMIT 1
                ) AS unit_code,
                (
                    SELECT pi.image_path
                    FROM product_images pi
                    WHERE pi.product_id = oi.product_id
                    ORDER BY pi.is_main DESC, pi.sort_order ASC
                    LIMIT 1
                ) AS image
            FROM order_items oi
            WHERE oi.order_id = ?
            ORDER BY oi.id ASC
        ");
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function calculateTotals(array $invoice, array $items): array
    {
        $itemsSubtotal = 0;
        $itemsDiscount = 0;
        $itemsTotal    = 0;

        foreach ($items as $item) {
            $qty            = (int)($item['qty'] ?? 0);
            $baseUnitPrice  = (int)($item['base_unit_price'] ?? 0);
            $discountAmount = (int)($item['discount_amount'] ?? 0);
            $lineTotal      = (int)($item['line_total'] ?? 0);

            if ($baseUnitPrice > 0 && $qty > 0) {
                $itemsSubtotal += $baseUnitPrice * $qty;
            } else {
                $itemsSubtotal += $lineTotal + $discountAmount;
            }

            $itemsDiscount += $discountAmount;
            $itemsTotal    += $lineTotal;
        }

        $orderSubtotal = (int)($invoice['order_subtotal'] ?? 0);
        $subtotal = $orderSubtotal > 0 ? $orderSubtotal : $itemsSubtotal;

        $orderDiscount = (int)($invoice['order_discount_total'] ?? 0);
        $discount = $orderDiscount > 0 ? $orderDiscount : $itemsDiscount;

        $afterDiscount = max(0, $subtotal - $discount);

        /* هزینه ارسال: فقط از shipping_fee */
        $shipping = (int)($invoice['order_shipping_fee'] ?? 0);

        $invoiceTotal = (int)($invoice['invoice_total'] ?? 0);
        $total = $invoiceTotal > 0 ? $invoiceTotal : ($afterDiscount + $shipping);

        $paid = (int)($invoice['paid_total'] ?? 0);
        $remaining = max(0, $total - $paid);

        return [
            'subtotal'       => $subtotal,
            'discount'       => $discount,
            'after_discount' => $afterDiscount,
            'shipping'       => $shipping,
            'tax'            => max(0, (int)($invoice['vat_amount'] ?? 0)),
            'total'          => $total,
            'paid'           => $paid,
            'remaining'      => $remaining,
        ];
    }

    public static function money(int|float $amount): string
    {
        return number_format((float)$amount) . ' تومان';
    }

    public static function faDigits(string $value): string
    {
        return strtr($value, [
            '0' => '۰',
            '1' => '۱',
            '2' => '۲',
            '3' => '۳',
            '4' => '۴',
            '5' => '۵',
            '6' => '۶',
            '7' => '۷',
            '8' => '۸',
            '9' => '۹',
        ]);
    }
}
