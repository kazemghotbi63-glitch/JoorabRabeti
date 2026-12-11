<?php
declare(strict_types=1);

/**
 * F-08: reconcile pending Sadad transactions every 10 minutes.
 * Install via cron-jobs.md only after deploying and testing this code.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

/* Prevent overlapping reconciliation runs for this project. */
$lockPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
    . DIRECTORY_SEPARATOR . 'rabeti-sadad-reverify-' . substr(hash('sha256', __DIR__), 0, 16) . '.lock';
$lockHandle = @fopen($lockPath, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    if (is_resource($lockHandle)) fclose($lockHandle);
    echo "Another Sadad reconciliation run is active; skipping.\n";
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
require_once ROOT_PATH . '/app/services/SadadGatewayService.php';
require_once ROOT_PATH . '/app/services/OrderLifecycleService.php';
require_once ROOT_PATH . '/app/services/SadadReconciliationService.php';

try {
    $summary = SadadReconciliationService::run(
        db(),
        static fn(string $token): array => SadadGatewayService::verify($token),
        50
    );

    printf(
        "%s pending=%d verified=%d failed=%d errors=%d\n",
        date('Y-m-d H:i:s'),
        $summary['pending'],
        $summary['verified'],
        $summary['failed'],
        $summary['errors']
    );

    // A non-zero exit lets the host's cron monitor detect transient API/DB errors.
    exit($summary['errors'] > 0 ? 1 : 0);
} catch (Throwable $e) {
    error_log('[sadad-reconciliation-cron] ' . $e->getMessage());
    fwrite(STDERR, "Sadad reconciliation job failed; see server error log.\n");
    exit(1);
}
