<?php
declare(strict_types=1);

/**
 * CLI ONLY: Create or reset a SOMOOD Job Manager administrator account.
 * Prompts for password interactively with hidden input so secrets NEVER appear
 * in shell history (`~/.bash_history`) or process lists (`ps aux`).
 *
 * Usage:
 *   php scripts/create-admin.php <username> [display_name]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

require_once dirname(__DIR__) . '/api/bootstrap.php';

function somood_prompt_hidden(string $label, bool $isInteractive): string
{
    fwrite(STDOUT, $label);
    fflush(STDOUT);

    if (!$isInteractive) {
        $line = fgets(STDIN);
        return $line === false ? '' : rtrim($line, "\r\n");
    }

    $isWindows = stripos(PHP_OS_FAMILY, 'Windows') !== false;
    if ($isWindows) {
        // Hidden input via PowerShell SecureString (zero echo to console)
        $cmd = 'powershell -NoProfile -Command "$p = Read-Host -AsSecureString; $b = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($p); try { [System.Runtime.InteropServices.Marshal]::PtrToStringAuto($b) } finally { [System.Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }"';
        $val = shell_exec($cmd);
        return $val === null ? '' : rtrim($val, "\r\n");
    }

    // POSIX (Linux / Hostinger SSH / macOS): disable echo safely with finally restore
    $oldStty = trim((string)shell_exec('stty -g 2>/dev/null'));
    @system('stty -echo');
    try {
        $line = fgets(STDIN);
        fwrite(STDOUT, "\n");
        return $line === false ? '' : rtrim($line, "\r\n");
    } finally {
        if ($oldStty !== '') {
            @system('stty ' . escapeshellarg($oldStty));
        } else {
            @system('stty echo');
        }
    }
}

$username = trim((string)($argv[1] ?? ''));
$displayName = trim((string)($argv[2] ?? 'مدير الموقع'));

// Reject passing password as CLI argument to keep it out of shell history
if (count($argv) >= 4) {
    fwrite(STDERR, "Security error: Do NOT pass the password as a command-line argument.\n");
    fwrite(STDERR, "Usage: php scripts/create-admin.php <username> [display_name]\n");
    exit(1);
}

if ($username === '') {
    fwrite(STDOUT, "Enter admin username: ");
    fflush(STDOUT);
    $username = trim((string)fgets(STDIN));
}
if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username)) {
    fwrite(STDERR, "Error: Username must be 3-60 chars (letters, digits, _, ., -).\n");
    exit(1);
}

$isInteractive = function_exists('stream_isatty') ? stream_isatty(STDIN) : true;
$password = somood_prompt_hidden("Enter password (hidden, min 10 chars): ", $isInteractive);
if (strlen($password) < 10) {
    fwrite(STDERR, "Error: Password must be at least 10 characters long.\n");
    exit(1);
}

$confirm = somood_prompt_hidden("Confirm password (hidden): ", $isInteractive);
if (!hash_equals($password, $confirm)) {
    fwrite(STDERR, "Error: Passwords do not match.\n");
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
