<?php
declare(strict_types=1);

/**
 * Optional Hostinger Cron Job: Automatically closes expired published jobs.
 * Note: The REST API also runs auto-expiry automatically on requests.
 * Example cron (daily 00:05):
 *   5 0 * * * /usr/bin/php /home/USER/domains/somood-hr.com/public_html/scripts/cron-expire.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

require_once dirname(__DIR__) . '/api/bootstrap.php';

$closed = somood_auto_expire_jobs();
echo date('Y-m-d H:i:s') . " — Closed expired jobs: {$closed}\n";
