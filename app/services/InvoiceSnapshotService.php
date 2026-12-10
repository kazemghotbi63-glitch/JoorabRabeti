<?php

declare(strict_types=1);

/**
 * Captures invoice party and line-item data at invoice creation time.
 * Amounts remain in the application's existing stored unit (currently Toman).
 * This class does not calculate tax rates or claim tax-authority acceptance.
 */
final class InvoiceSnapshotService
{
    public static function capture(PDO $db, int $invoiceId): void
    {
        if ($invoiceId <= 0) {
            throw new InvalidArgumentException('شناسه فاکتور نامعتبر است.');
        }

        $stmt = $db->prepare("SELECT i.id, i.invoice_number, i.user_id, i.vat_rate, i.vat_amount,
                                     o.id AS order_id, o.company_id,
                                     o.shipping_name, o.shipping_mobile, o.shipping_province,
                                     o.shipping_city, o.shipping_address, o.shipping_postal,
                                     c.name AS trading_name, u.full_name, u.mobile, u.national_code, u.economic_code,
                                     u.company_name, u.customer_type
                              FROM invoices i
                              JOIN orders o ON o.id = i.order_id
                              JOIN users u ON u.id = i.user_id
                              LEFT JOIN companies c ON c.id = o.company_id
                              WHERE i.id = ? LIMIT 1");
        $stmt->execute([$invoiceId]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) {
            throw new RuntimeException('فاکتور برای تهیه تصویر ثابت پیدا نشد.');
        }

        $exists = $db->prepare('SELECT COUNT(*) FROM invoice_party_snapshots WHERE invoice_id = ? AND party_role = ?');
        $insertParty = $db->prepare("INSERT INTO invoice_party_snapshots
            (invoice_id, party_role, taxpayer_type, legal_name, full_name, national_code,
             economic_code, national_id, registration_no, mobile, province, city, address,
             postal_code, verification_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        // Capture the seller only when an administrator has configured a real tax profile.
        $exists->execute([$invoiceId, 'seller']);
        if ((int)$exists->fetchColumn() === 0) {
            $sellerStmt = $db->query('SELECT * FROM seller_tax_profiles WHERE is_active = 1 ORDER BY id DESC LIMIT 1');
            $seller = $sellerStmt->fetch(PDO::FETCH_ASSOC);
            if ($seller) {
                $insertParty->execute([
                    $invoiceId, 'seller', (string)$seller['taxpayer_type'],
                    (string)($seller['legal_name'] ?? ''), (string)($seller['full_name'] ?? ''),
                    (string)($seller['national_code'] ?? ''), (string)($seller['economic_code'] ?? ''),
                    (string)($seller['national_id'] ?? ''), (string)($seller['registration_no'] ?? ''),
                    null, (string)($seller['province'] ?? ''), (string)($seller['city'] ?? ''),
                    (string)($seller['address'] ?? ''), (string)($seller['postal_code'] ?? ''),
                    (string)($seller['verification_status'] ?? 'unverified'),
                ]);
            }
        }

        $exists->execute([$invoiceId, 'buyer']);
        if ((int)$exists->fetchColumn() === 0) {
            $tax = null;
            $location = null;
            $companyId = (int)($invoice['company_id'] ?? 0);
            if ($companyId > 0) {
                $taxStmt = $db->prepare('SELECT * FROM company_tax_profiles WHERE company_id = ? LIMIT 1');
                $taxStmt->execute([$companyId]);
                $tax = $taxStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                $locStmt = $db->prepare('SELECT * FROM company_business_locations WHERE company_id = ? ORDER BY is_default DESC, id ASC LIMIT 1');
                $locStmt->execute([$companyId]);
                $location = $locStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            $buyerType = (string)($tax['taxpayer_type'] ?? (($invoice['customer_type'] ?? 'real') === 'legal' ? 'legal' : 'individual'));

            // Guest customers have no company/address-book record. Preserve the
            // verified order delivery address in the immutable buyer snapshot.
            $buyerProvince = trim((string)($location['province'] ?? ''));
            $buyerCity = trim((string)($location['city'] ?? ''));
            $buyerAddress = trim((string)($location['address'] ?? ''));
            $buyerPostal = trim((string)($location['postal_code'] ?? ''));
            if ($buyerProvince === '') $buyerProvince = (string)($invoice['shipping_province'] ?? '');
            if ($buyerCity === '') $buyerCity = (string)($invoice['shipping_city'] ?? '');
            if ($buyerAddress === '') $buyerAddress = (string)($invoice['shipping_address'] ?? '');
            if ($buyerPostal === '') $buyerPostal = (string)($invoice['shipping_postal'] ?? '');

            $insertParty->execute([
                $invoiceId, 'buyer', $buyerType,
                $buyerType === 'legal' ? (string)($tax['legal_name'] ?? $invoice['trading_name'] ?? $invoice['company_name'] ?? '') : (string)$invoice['full_name'],
                (string)$invoice['full_name'],
                (string)($tax['national_code'] ?? $invoice['national_code'] ?? ''),
                (string)($tax['economic_code'] ?? $invoice['economic_code'] ?? ''),
                (string)($tax['national_id'] ?? ''),
                (string)($tax['registration_no'] ?? ''),
                (string)$invoice['mobile'],
                $buyerProvince,
                $buyerCity,
                $buyerAddress,
                $buyerPostal,
                (string)($tax['verification_status'] ?? 'unverified'),
            ]);
        }

        $itemCount = $db->prepare('SELECT COUNT(*) FROM invoice_items WHERE invoice_id = ?');
        $itemCount->execute([$invoiceId]);
        if ((int)$itemCount->fetchColumn() > 0) {
            return;
        }

        $itemsStmt = $db->prepare("SELECT oi.id, oi.product_id, oi.product_code, oi.product_name,
                                          oi.qty, oi.base_unit_price, oi.discount_amount, oi.unit_price,
                                          oi.line_total,
                                          (SELECT ps.spec_value FROM product_specs ps
                                           WHERE ps.product_id = oi.product_id AND ps.spec_key = 'واحد سفارش' LIMIT 1) AS unit_name
                                   FROM order_items oi WHERE oi.order_id = ? ORDER BY oi.id ASC");
        $itemsStmt->execute([(int)$invoice['order_id']]);
        $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$items) {
            return;
        }

        $taxTotal = max(0, (int)$invoice['vat_amount']);
        $basisTotal = array_sum(array_map(static fn(array $item): int => max(0, (int)$item['line_total']), $items));
        $remainingTax = $taxTotal;
        $remainingBasis = $basisTotal;
        $insertItem = $db->prepare("INSERT INTO invoice_items
            (invoice_id, source_order_item_id, product_id, product_code, product_name, quantity,
             unit_name, unit_price, gross_amount, discount_amount, taxable_base, vat_rate, vat_amount, line_total)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        foreach ($items as $index => $item) {
            $qty = max(0, (int)$item['qty']);
            $baseUnitPrice = max(0, (int)$item['base_unit_price']);
            if ($baseUnitPrice === 0) {
                $baseUnitPrice = max(0, (int)$item['unit_price']);
            }
            $gross = $baseUnitPrice * $qty;
            $lineTotal = max(0, (int)$item['line_total']);
            if ($index === count($items) - 1) {
                $lineTax = $remainingTax;
            } elseif ($basisTotal > 0) {
                $lineTax = (int)floor($taxTotal * $lineTotal / $basisTotal);
            } else {
                $lineTax = 0;
            }
            $remainingTax -= $lineTax;
            $insertItem->execute([
                $invoiceId,
                (int)$item['id'],
                $item['product_id'] !== null ? (int)$item['product_id'] : null,
                (string)$item['product_code'],
                (string)$item['product_name'],
                $qty,
                (string)($item['unit_name'] ?? ''),
                max(0, (int)$item['unit_price']),
                $gross,
                max(0, (int)$item['discount_amount']),
                $lineTotal,
                (string)$invoice['vat_rate'],
                max(0, $lineTax),
                $lineTotal + max(0, $lineTax),
            ]);
        }
    }
}
