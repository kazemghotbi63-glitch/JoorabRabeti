<?php

declare(strict_types=1);

/**
 * Rabeti first-party, privacy-minimal page-view counter.
 *
 * Counts public GET page views and daily unique PHP sessions.
 * It deliberately stores no IP address, user ID, mobile number, referrer or user-agent.
 */
final class SiteAnalyticsService
{
    public static function recordPageView(
        PDO $db,
        string $requestPath,
        array $query,
        array $server
    ): void {
        if (strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        if (
            (string)($server['HTTP_DNT'] ?? '') === '1'
            || (string)($server['HTTP_SEC_GPC'] ?? '') === '1'
        ) {
            return;
        }

        $purpose = strtolower(
            (string)($server['HTTP_PURPOSE'] ?? '')
            . ' '
            . (string)($server['HTTP_SEC_PURPOSE'] ?? '')
        );
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return;
        }

        $userAgent = strtolower((string)($server['HTTP_USER_AGENT'] ?? ''));
        if (
            $userAgent !== ''
            && preg_match(
                '/bot|crawler|spider|slurp|bingpreview|facebookexternalhit|whatsapp|telegrambot|discordbot|headlesschrome|uptime|monitoring/i',
                $userAgent
            )
        ) {
            return;
        }

        $path = parse_url($requestPath, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        // Admin pages are never counted, even if a public layout is accidentally reused.
        if ($path === '/admin' || str_starts_with($path, '/admin/')) {
            return;
        }

        if (function_exists('mb_substr')) {
            $path = mb_substr($path, 0, 190, 'UTF-8');
        } else {
            $path = substr($path, 0, 190);
        }

        // A random value inside the existing PHP session is used as a daily pseudonymous key.
        if (
            empty($_SESSION['_rabeti_analytics_visitor'])
            || !is_string($_SESSION['_rabeti_analytics_visitor'])
        ) {
            $_SESSION['_rabeti_analytics_visitor'] = bin2hex(random_bytes(32));
        }

        $visitorHash = hash('sha256', (string)$_SESSION['_rabeti_analytics_visitor']);
        $visitDate = date('Y-m-d');

        $isProductView = preg_match('~^/product/[^/]+/?$~', $path) === 1 ? 1 : 0;
        $isCategoryView = (
            $path === '/products'
            && isset($query['cat'])
            && is_scalar($query['cat'])
            && trim((string)$query['cat']) !== ''
        ) ? 1 : 0;
        $isCartView = in_array($path, ['/cart', '/checkout'], true) ? 1 : 0;

        $ownsTransaction = !$db->inTransaction();

        try {
            if ($ownsTransaction) {
                $db->beginTransaction();
            }

            $visitorStmt = $db->prepare("
                INSERT IGNORE INTO site_analytics_visitors (visit_date, visitor_hash)
                VALUES (?, ?)
            ");
            $visitorStmt->execute([$visitDate, $visitorHash]);
            $isNewDailyVisitor = $visitorStmt->rowCount() === 1 ? 1 : 0;

            $dailyStmt = $db->prepare("
                INSERT INTO site_analytics_daily (
                    visit_date,
                    page_views,
                    unique_visitors,
                    product_views,
                    category_views,
                    cart_views
                ) VALUES (?, 1, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    page_views = page_views + 1,
                    unique_visitors = unique_visitors + VALUES(unique_visitors),
                    product_views = product_views + VALUES(product_views),
                    category_views = category_views + VALUES(category_views),
                    cart_views = cart_views + VALUES(cart_views)
            ");
            $dailyStmt->execute([
                $visitDate,
                $isNewDailyVisitor,
                $isProductView,
                $isCategoryView,
                $isCartView,
            ]);

            $pageStmt = $db->prepare("
                INSERT INTO site_analytics_pages_daily (visit_date, page_path, page_views)
                VALUES (?, ?, 1)
                ON DUPLICATE KEY UPDATE page_views = page_views + 1
            ");
            $pageStmt->execute([$visitDate, $path]);

            if ($ownsTransaction) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }

            // Before Migration 075 is installed, analytics stays silently inactive.
            if ($e instanceof PDOException && (string)$e->getCode() === '42S02') {
                return;
            }

            throw $e;
        }
    }
}
