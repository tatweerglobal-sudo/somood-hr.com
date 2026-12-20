<?php
declare(strict_types=1);

/**
 * CLI ONLY: Create or reset a SOMOOD Job Manager administrator account.
 * Usage:
 *   php scripts/create-admin.php <username> <password> [display_name]
 *
 * Security: Refuses to run from a web server.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

require_once dirname(__DIR__) . '/api/bootstrap.php';

$username = trim((string)($argv[1] ?? ''));
$password = (string)($argv[2] ?? '');
$displayName = trim((string)($argv[3] ?? 'مدير الموقع'));

if ($username === '' || $password === '') {
    fwrite(STDERR, "Usage: php scripts/create-admin.php <username> <password> [display_name]\n");
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username)) {
    fwrite(STDERR, "Error: Username must be 3-60 chars (letters, digits, _, ., -).\n");
    exit(1);
}
if (strlen($password) < 10) {
    fwrite(STDERR, "Error: Password must be at least 10 characters long.\n");
    exit(1);
}

$pdo = somood_db();
$hash = somood_hash_password($password);

$check = $pdo->prepare('SELECT id FROM admin_users WHERE username = :u LIMIT 1');
$check->execute([':u' => $username]);
$existingId = $check->fetchColumn();

if ($existingId) {
    $upd = $pdo->prepare(
        'UPDATE admin_users SET password_hash = :h, display_name = :d, is_active = 1, updated_at = NOW() WHERE id = :id'
    );
    $upd->execute([':h' => $hash, ':d' => $displayName, ':id' => (int)$existingId]);
    echo "Updated password for existing admin user '{$username}'.\n";
} else {
    $ins = $pdo->prepare(
        'INSERT INTO admin_users (username, display_name, password_hash, is_active) VALUES (:u, :d, :h, 1)'
    );
    $ins->execute([':u' => $username, ':d' => $displayName, ':h' => $hash]);
    echo "Created admin user '{$username}' successfully.\n";
}
