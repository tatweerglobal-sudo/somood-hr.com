<?php
declare(strict_types=1);

/**
 * CLI ONLY: Versioned, one-time database migrations using `schema_migrations`.
 * Running this script repeatedly will NEVER re-insert deleted seed jobs.
 *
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

// Always ensure the migration tracking table exists first
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `migration_name` VARCHAR(120) NOT NULL,
        `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_migration_name` (`migration_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$migrations = [
    '001_initial_schema' => $apiDir . '/schema.sql',
    '002_seed_initial_13_jobs' => $apiDir . '/seed.sql',
];

$appliedStmt = $pdo->query('SELECT migration_name FROM schema_migrations');
$applied = array_flip($appliedStmt->fetchAll(PDO::FETCH_COLUMN));

foreach ($migrations as $name => $path) {
    if (isset($applied[$name])) {
        echo "Skipped {$name} (already applied).\n";
        continue;
    }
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

    $rec = $pdo->prepare('INSERT IGNORE INTO schema_migrations (migration_name) VALUES (:name)');
    $rec->execute([':name' => $name]);
    echo "Applied {$name} successfully.\n";
}

$count = (int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
echo "Total jobs currently in database: {$count}\n";
