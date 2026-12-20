<?php
declare(strict_types=1);

/**
 * CLI ONLY: Run schema migration & idempotent seed of the 13 existing SOMOOD jobs.
 * Usage:
 *   php scripts/migrate.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

require_once dirname(__DIR__) . '/api/bootstrap.php';

$pdo = somood_db();
$apiDir = dirname(__DIR__) . '/api';

foreach (['schema.sql', 'seed.sql'] as $file) {
    $path = $apiDir . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing SQL file: {$path}\n");
        exit(1);
    }
    $sql = file_get_contents($path);
    if ($sql === false) {
        fwrite(STDERR, "Unable to read: {$path}\n");
        exit(1);
    }
    $pdo->exec($sql);
    echo "Applied {$file} successfully.\n";
}

$count = (int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
echo "Total jobs currently in database: {$count}\n";
