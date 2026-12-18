<?php
/**
 * Alert Scheduler — CLI Dispatcher
 *
 * Intended to be run every minute by cron:
 *   * * * * * www-data php /var/www/ncc/public/api/alert_dispatch.php
 *
 * Fires all active alerts whose scheduled_at is now or in the past.
 * Recurring alerts have their scheduled_at advanced automatically.
 * Results are logged to stdout for cron mail / logging pipelines.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "This script may only be run from the command line.\n";
    exit(1);
}

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/alert_helpers.php';

$db     = get_db();
$counts = dispatch_due_alerts($db);

$ts = date('Y-m-d H:i:s');
echo "[{$ts}] Dispatched: {$counts['sent']} sent, {$counts['failed']} failed\n";

exit(0);
