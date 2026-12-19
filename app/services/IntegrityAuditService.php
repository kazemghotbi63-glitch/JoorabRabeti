<?php

declare(strict_types=1);

/**
 * Read-only cross-module integrity audit.
 * This service never writes, repairs, cancels, refunds, reserves or releases data.
 */
final class IntegrityAuditService
{
    private static function tableExists(PDO $db, string $table): bool
    {
        $s = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");
        $s->execute([$table]);
        return (int)$s->fetchColumn() > 0;
    }

    private static function columnsExist(PDO $db, string $table, array $columns): bool
    {
        if (!$columns) return true;
        $marks = implode(',', array_fill(0, count($columns), '?'));
        $s = $db->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name IN ($marks)");
        $s->execute(array_merge([$table], $columns));
        return (int)$s->fetchColumn() === count($columns);
    }

    private static function add(array &$checks, string $code, string $title, string $severity, int $count, string $description, array $samples = []): void
    {
        $checks[] = [
            'code'=>$code, 'title'=>$title, 'severity'=>$severity,
            'count'=>$count, 'description'=>$description, 'samples'=>$samples
        ];
    }

    private static function rows(PDO $db, string $sql, array $params = []): array
    {
        $s = $db->prepare($sql);
        $s->execute($params);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function run(PDO $db): array
    {
        $checks = [];
        $required = [
            'orders'=>['id','status','user_id'],
            'invoices'=>['id','order_id','user_id','total','paid_total','status'],
            'payment_submissions'=>['id','invoice_id','status'],
            'payment_verifications'=>['id','invoice_id','verified_amount','status'],
            'financial_transactions'=>['id','invoice_id','type','amount','status'],
            'order_items'=>['id','order_id','product_id','qty_reserved','qty_delivered','qty_cancelled'],
            'inventory'=>['product_id','reserved','qty_physical','unsellable'],
            'stock_movements'=>['id','product_id','movement_type','quantity','reference_type','reference_id','order_id','order_item_id'],
            'refund_requests'=>['id','invoice_id','order_id','refund_amount','paid_total','status'],
        ];
        foreach ($required as $table=>$columns) {
            if (!self::tableExists($db,$table) || !self::columnsExist($db,$table,$columns)) {
                self::add($checks,'schema.'.$table,'ساختار جدول '.$table,'blocked',1,
                    'جدول یا ستون‌های موردنیاز برای کنترل کامل موجود نیست؛ این کنترل اجرا نشد.');
            }
        }

        $coreReady = true;
        foreach (['orders','invoices','payment_submissions','payment_verifications','financial_transactions'] as $table) {
            if (!self::tableExists($db,$table)) $coreReady = false;
        }
        if ($coreReady && self::columnsExist($db,'payment_verifications',['invoice_id','verified_amount','status'])
            && self::columnsExist($db,'financial_transactions',['invoice_id','type','amount','status'])) {
            $over = self::rows($db, "
                SELECT i.id AS invoice_id, i.invoice_number, i.order_id,
                       COALESCE(v.gross_paid,0) AS gross_paid,
                       COALESCE(r.refunded,0) AS refunded
                FROM invoices i
                LEFT JOIN (
                    SELECT invoice_id, SUM(verified_amount) gross_paid
                    FROM payment_verifications
                    WHERE status IN ('verified','adjusted')
                    GROUP BY invoice_id
                ) v ON v.invoice_id=i.id
                LEFT JOIN (
                    SELECT invoice_id, SUM(amount) refunded
                    FROM financial_transactions
                    WHERE type IN ('refund','creditor_settlement') AND status='completed'
                    GROUP BY invoice_id
                ) r ON r.invoice_id=i.id
                WHERE COALESCE(r.refunded,0) > COALESCE(v.gross_paid,0)
                ORDER BY (COALESCE(r.refunded,0)-COALESCE(v.gross_paid,0)) DESC
                LIMIT 20
            ");
            self::add($checks,'finance.over_refund','عودت ثبت‌شده بیش از دریافت تأییدشده','critical',count($over),
                'جمع تراکنش‌های عودت تکمیل‌شده از مجموع پرداخت‌های تأییدشده بیشتر است. قبل از هر اصلاح، اسناد بانکی و تراکنش‌ها بررسی شوند.',$over);

            $netMismatch = self::rows($db, "
                SELECT i.id AS invoice_id, i.invoice_number, i.order_id, i.paid_total,
                       GREATEST(0,COALESCE(v.gross_paid,0)-COALESCE(r.refunded,0)) AS expected_net_paid
                FROM invoices i
                LEFT JOIN (
                    SELECT invoice_id,SUM(verified_amount) gross_paid
                    FROM payment_verifications WHERE status IN ('verified','adjusted') GROUP BY invoice_id
                ) v ON v.invoice_id=i.id
                LEFT JOIN (
                    SELECT invoice_id,SUM(amount) refunded
                    FROM financial_transactions WHERE type IN ('refund','creditor_settlement') AND status='completed' GROUP BY invoice_id
                ) r ON r.invoice_id=i.id
                WHERE i.paid_total <> GREATEST(0,COALESCE(v.gross_paid,0)-COALESCE(r.refunded,0))
                ORDER BY i.id DESC LIMIT 20
            ");
            self::add($checks,'finance.invoice_paid_total_mismatch','عدم تطبیق مانده پرداخت فاکتور','warning',count($netMismatch),
                'paid_total با دریافت تأییدشده منهای عودت تکمیل‌شده برابر نیست. ممکن است برخی گردش‌های قدیمی یا تعدیلات دستی نیازمند بررسی باشند.',$netMismatch);
        }

        if (self::tableExists($db,'refund_requests') && self::columnsExist($db,'refund_requests',['id','request_number','refund_amount','paid_total','status'])) {
            $badRequests = self::rows($db,"
                SELECT id,request_number,refund_amount,paid_total,status
                FROM refund_requests
                WHERE paid_total > refund_amount OR (status='paid' AND paid_total < refund_amount)
                ORDER BY id DESC LIMIT 20
            ");
            self::add($checks,'refund.request_amount_mismatch','عدم تطبیق مبلغ درخواست استرداد','critical',count($badRequests),
                'مبلغ پرداخت‌شده درخواست از مبلغ مصوب بیشتر است یا درخواست paid شده ولی کامل تسویه نشده است.',$badRequests);
        }

        if (self::tableExists($db,'orders') && self::tableExists($db,'payment_submissions')) {
            $cancelledPending = self::rows($db,"
                SELECT o.id AS order_id,o.order_number,ps.id AS payment_submission_id,ps.status
                FROM orders o
                JOIN invoices i ON i.order_id=o.id
                JOIN payment_submissions ps ON ps.invoice_id=i.id
                WHERE o.status IN ('cancelled','expired') AND ps.status='pending'
                ORDER BY o.id DESC LIMIT 20
            ");
            self::add($checks,'orders.cancelled_with_pending_payment','سفارش بسته‌شده با درخواست پرداخت در انتظار','critical',count($cancelledPending),
                'برای سفارش لغوشده یا منقضی‌شده هنوز درخواست پرداخت pending وجود دارد. وضعیت رسید و علت را بررسی کنید.',$cancelledPending);
        }

        if (self::tableExists($db,'order_items') && self::tableExists($db,'orders')
            && self::columnsExist($db,'order_items',['qty_reserved','qty_delivered','qty_cancelled'])) {
            $openCancelled = self::rows($db,"
                SELECT o.id AS order_id,o.order_number,oi.id AS order_item_id,oi.product_id,
                       GREATEST(0,oi.qty_reserved-oi.qty_delivered-oi.qty_cancelled) AS open_reserved
                FROM orders o JOIN order_items oi ON oi.order_id=o.id
                WHERE o.status IN ('cancelled','expired')
                  AND GREATEST(0,oi.qty_reserved-oi.qty_delivered-oi.qty_cancelled)>0
                ORDER BY o.id DESC LIMIT 20
            ");
            self::add($checks,'stock.cancelled_order_open_reservation','رزرو باز روی سفارش بسته‌شده','critical',count($openCancelled),
                'سفارش بسته‌شده هنوز در قلم سفارش مقدار رزروشده باز دارد. پیش از هر اصلاح، گردش انبار و رزروهای هم‌زمان بررسی شود.',$openCancelled);
        }

        if (self::tableExists($db,'inventory') && self::tableExists($db,'order_items')
            && self::columnsExist($db,'order_items',['product_id','qty_reserved','qty_delivered','qty_cancelled'])) {
            $reservationMismatch = self::rows($db,"
                SELECT inv.product_id,inv.reserved AS inventory_reserved,
                       COALESCE(x.open_reserved,0) AS order_open_reserved
                FROM inventory inv
                LEFT JOIN (
                    SELECT product_id,
                           SUM(GREATEST(0,qty_reserved-qty_delivered-qty_cancelled)) AS open_reserved
                    FROM order_items GROUP BY product_id
                ) x ON x.product_id=inv.product_id
                WHERE inv.reserved <> COALESCE(x.open_reserved,0)
                ORDER BY ABS(inv.reserved-COALESCE(x.open_reserved,0)) DESC LIMIT 30
            ");
            self::add($checks,'stock.reservation_ledger_mismatch','عدم تطبیق رزرو انبار با اقلام سفارش','warning',count($reservationMismatch),
                'عدد رزرو جدول inventory با مجموع رزرو باز order_items برابر نیست. رزروهای خارج از سفارش یا گردش‌های قدیمی نیز باید بررسی شوند.',$reservationMismatch);
        }

        if (self::tableExists($db,'stock_movements') && self::tableExists($db,'refund_requests')
            && self::columnsExist($db,'refund_requests',['id','return_status','return_qty','order_item_id'])) {
            $returnMismatch = self::rows($db,"
                SELECT rr.id AS refund_request_id,rr.order_id,rr.order_item_id,rr.return_qty,rr.return_status,
                       COALESCE(sm.movement_qty,0) AS stock_movement_qty
                FROM refund_requests rr
                LEFT JOIN (
                    SELECT reference_id,SUM(quantity) movement_qty
                    FROM stock_movements
                    WHERE reference_type='refund' AND movement_type IN ('return_sellable','return_unsellable')
                    GROUP BY reference_id
                ) sm ON sm.reference_id=rr.id
                WHERE rr.return_status IN ('received_sellable','received_unsellable')
                  AND rr.return_qty <> COALESCE(sm.movement_qty,0)
                ORDER BY rr.id DESC LIMIT 20
            ");
            self::add($checks,'returns.stock_movement_mismatch','عدم تطبیق مرجوعی با گردش انبار','critical',count($returnMismatch),
                'مقدار دریافت‌شده در درخواست مرجوعی با مجموع گردش‌های انبار ثبت‌شده برای همان درخواست برابر نیست.',$returnMismatch);
        }

        if (self::tableExists($db,'refund_payment_instructions')) {
            $instructionIssues = self::rows($db,"
                SELECT id,instruction_number,refund_request_id,invoice_id,amount,status,financial_transaction_id
                FROM refund_payment_instructions
                WHERE (status='confirmed' AND financial_transaction_id IS NULL)
                   OR (status='issued' AND financial_transaction_id IS NOT NULL)
                ORDER BY id DESC LIMIT 20
            ");
            self::add($checks,'refund.instruction_link_mismatch','عدم تطبیق دستور پرداخت عودت با سند مالی','critical',count($instructionIssues),
                'دستور پرداخت تأییدشده باید به تراکنش مالی مرتبط باشد؛ دستور صرفاً صادرشده نباید تراکنش نهایی داشته باشد.',$instructionIssues);
        } else {
            self::add($checks,'schema.refund_payment_instructions','جدول دستور پرداخت عودت موجود نیست','blocked',1,
                'Migration 056 باید در محیط هدف اجرا شده باشد تا کنترل دستورهای بانکی قابل انجام شود.');
        }

        if (self::tableExists($db,'seller_tax_profiles') && self::columnsExist($db,'seller_tax_profiles',['id','is_active','verification_status'])) {
            $tax = self::rows($db,"SELECT id,taxpayer_type,verification_status,is_active FROM seller_tax_profiles ORDER BY id DESC LIMIT 20");
            $activeVerified = 0;
            foreach ($tax as $row) {
                if ((int)$row['is_active'] === 1 && in_array((string)$row['verification_status'],['authority_verified','verified'],true)) $activeVerified++;
            }
            $severity = $activeVerified > 0 ? 'info' : 'warning';
            self::add($checks,'tax.seller_profile_readiness','آمادگی پروفایل مالیاتی فروشنده',$severity,
                $activeVerified > 0 ? 0 : 1,
                $activeVerified > 0
                    ? 'حداقل یک پروفایل فعال با وضعیت تأیید مرجع پیدا شد؛ اتصال واقعی به سامانه مالیاتی از این کنترل قابل اثبات نیست.'
                    : 'پروفایل فروشنده فعال و تأییدشده توسط مرجع پیدا نشد؛ صحت اتصال سامانه مالیاتی از این گزارش قابل تأیید نیست.',
                $tax);
        } else {
            self::add($checks,'schema.seller_tax_profiles','ساختار پروفایل مالیاتی فروشنده موجود نیست','blocked',1,
                'جدول یا ستون‌های پروفایل مالیاتی فروشنده موجود نیست.');
        }

        $critical = count(array_filter($checks,static fn($c)=>$c['severity']==='critical'));
        $warnings = count(array_filter($checks,static fn($c)=>$c['severity']==='warning'));
        $blocked = count(array_filter($checks,static fn($c)=>$c['severity']==='blocked'));
        return [
            'generated_at'=>date('Y-m-d H:i:s'),
            'read_only'=>true,
            'summary'=>['checks'=>count($checks),'critical'=>$critical,'warnings'=>$warnings,'blocked'=>$blocked],
            'checks'=>$checks,
        ];
    }
}
