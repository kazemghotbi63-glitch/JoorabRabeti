<?php
declare(strict_types=1);

// Run from CLI every 5 minutes (see docs/operations/cron-jobs.md).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

/* جلوگیری از اجرای هم‌زمان چند نوبت Cron. */
$lockPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
    . DIRECTORY_SEPARATOR . 'rabeti-order-expiry-' . substr(hash('sha256', __DIR__), 0, 16) . '.lock';
$lockHandle = @fopen($lockPath, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    if (is_resource($lockHandle)) fclose($lockHandle);
    echo "Another unpaid-order expiry run is active; skipping.\n";
    exit(0);
}
register_shutdown_function(static function () use ($lockHandle): void {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
});

$rootCandidates = [dirname(__DIR__), dirname(__DIR__, 2) . '/sock-b2b'];
$bootstrapLoaded = false;
foreach ($rootCandidates as $candidate) {
    if (is_file($candidate . '/config/bootstrap.php')) {
        require_once $candidate . '/config/bootstrap.php';
        $bootstrapLoaded = true;
        break;
    }
}
if (!$bootstrapLoaded || !defined('ROOT_PATH')) {
    fwrite(STDERR, "Unable to locate the application bootstrap.\n");
    exit(1);
}

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/app/services/OrderExpiryService.php';

try {
    $count = OrderExpiryService::expireDue(db(), 200);
    echo date('Y-m-d H:i:s') . " expired={$count}\n";
} catch (Throwable $e) {
    error_log('[order-expiry-cron] ' . $e->getMessage());
    fwrite(STDERR, "Order expiry job failed; see server error log.\n");
    exit(1);
}
