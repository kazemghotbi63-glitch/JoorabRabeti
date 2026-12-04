<?php
// Run from CLI every 5 minutes (or invoke through your hosting cron).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
$rootCandidates = [dirname(__DIR__), dirname(__DIR__, 2) . '/sock-b2b'];
foreach ($rootCandidates as $candidate) {
    if (is_file($candidate . '/config/bootstrap.php')) {
        require_once $candidate . '/config/bootstrap.php';
        break;
    }
}
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/app/services/OrderExpiryService.php';
$count = OrderExpiryService::expireDue(db(), 200);
echo date('Y-m-d H:i:s') . " expired={$count}\n";
