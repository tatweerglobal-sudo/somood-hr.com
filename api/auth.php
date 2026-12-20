<?php
declare(strict_types=1);

/**
 * SOMOOD Job Manager — Admin Authentication & Rate Limiting
 */

if (!defined('SOMOOD_API_INIT')) {
    http_response_code(403);
    exit;
}

function somood_current_admin(): ?array
{
    somood_start_session();
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    return [
        'id' => (int)$_SESSION['admin_id'],
        'username' => (string)($_SESSION['admin_username'] ?? ''),
        'displayName' => (string)($_SESSION['admin_display_name'] ?? 'مدير الموقع'),
    ];
}

function somood_require_admin(): array
{
    $admin = somood_current_admin();
    if ($admin === null) {
        somood_json_error('يجب تسجيل الدخول للوصول إلى لوحة التحكم.', 401, 'UNAUTHORIZED');
    }
    return $admin;
}

function somood_check_rate_limit(string $ip, string $username): void
{
    $cfg = somood_config();
    $rl = $cfg['rate_limit'] ?? [];
    $maxAttempts = (int)($rl['max_attempts'] ?? 5);
    $window = (int)($rl['window_seconds'] ?? 900);

    $pdo = somood_db();

    // Opportunistically prune old attempts
    $pruneCutoff = date('Y-m-d H:i:s', time() - 86400);
    $prune = $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < :cutoff');
    $prune->execute([':cutoff' => $pruneCutoff]);

    $since = date('Y-m-d H:i:s', time() - $window);
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE attempted_at >= :since
           AND (ip_address = :ip OR (username <> "" AND username = :user))'
    );
    $stmt->bindValue(':since', $since, PDO::PARAM_STR);
    $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
    $stmt->bindValue(':user', $username, PDO::PARAM_STR);
    $stmt->execute();

    $count = (int)$stmt->fetchColumn();
    if ($count >= $maxAttempts) {
        header('Retry-After: ' . $window);
        somood_json_error(
            'تم تجاوز الحد المسموح لمحاولات تسجيل الدخول. يرجى الانتظار 15 دقيقة والمحاولة مجددًا.',
            429,
            'RATE_LIMITED'
        );
    }
}

function somood_record_failed_attempt(string $ip, string $username): void
{
    $pdo = somood_db();
    $stmt = $pdo->prepare('INSERT INTO login_attempts (ip_address, username) VALUES (:ip, :user)');
    $stmt->execute([
        ':ip' => $ip,
        ':user' => mb_substr($username, 0, 60),
    ]);
}

function somood_clear_attempts(string $ip, string $username): void
{
    $pdo = somood_db();
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = :ip OR username = :user');
    $stmt->execute([
        ':ip' => $ip,
        ':user' => mb_substr($username, 0, 60),
    ]);
}

function somood_handle_auth_me(): never
{
    $admin = somood_current_admin();
    somood_json([
        'ok' => true,
        'authenticated' => $admin !== null,
        'user' => $admin,
        'csrfToken' => somood_csrf_token(),
    ]);
}

function somood_handle_login(): never
{
    somood_start_session();
    $body = somood_read_json_body();
    $username = trim((string)($body['username'] ?? ''));
    $password = (string)($body['password'] ?? '');

    if ($username === '' || $password === '') {
        somood_json_error('يرجى إدخال اسم المستخدم وكلمة المرور.', 400, 'MISSING_CREDENTIALS');
    }

    $ip = somood_client_ip();
    somood_check_rate_limit($ip, $username);

    $pdo = somood_db();
    $stmt = $pdo->prepare(
        'SELECT id, username, display_name, password_hash, is_active FROM admin_users WHERE username = :user LIMIT 1'
    );
    $stmt->execute([':user' => $username]);
    $user = $stmt->fetch();

    $valid = false;
    if ($user && (int)$user['is_active'] === 1) {
        $valid = password_verify($password, (string)$user['password_hash']);
    } else {
        // Timing equalization dummy verify
        password_verify($password, '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
    }

    if (!$valid) {
        somood_record_failed_attempt($ip, $username);
        somood_json_error('بيانات تسجيل الدخول غير صحيحة.', 401, 'INVALID_CREDENTIALS');
    }

    // Rehash automatically if algorithm/cost upgraded
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    if (password_needs_rehash((string)$user['password_hash'], $algo)) {
        $newHash = somood_hash_password($password);
        $rehash = $pdo->prepare('UPDATE admin_users SET password_hash = :h WHERE id = :id');
        $rehash->execute([':h' => $newHash, ':id' => (int)$user['id']]);
    }

    somood_clear_attempts($ip, $username);

    // Prevent session fixation
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$user['id'];
    $_SESSION['admin_username'] = (string)$user['username'];
    $_SESSION['admin_display_name'] = (string)$user['display_name'];
    $_SESSION['login_time'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $upd = $pdo->prepare('UPDATE admin_users SET last_login_at = NOW() WHERE id = :id');
    $upd->execute([':id' => (int)$user['id']]);

    somood_audit('login', (int)$user['id'], 'Admin signed in');

    somood_json([
        'ok' => true,
        'authenticated' => true,
        'user' => [
            'id' => (int)$user['id'],
            'username' => (string)$user['username'],
            'displayName' => (string)$user['display_name'],
        ],
        'csrfToken' => (string)$_SESSION['csrf_token'],
    ]);
}

function somood_handle_logout(): never
{
    somood_require_csrf();
    $admin = somood_current_admin();
    if ($admin !== null) {
        somood_audit('logout', $admin['id'], 'Admin signed out');
    }
    somood_destroy_session();
    somood_start_session();
    somood_json([
        'ok' => true,
        'authenticated' => false,
        'csrfToken' => somood_csrf_token(),
    ]);
}

function somood_handle_change_password(): never
{
    $admin = somood_require_admin();
    somood_require_csrf();

    $body = somood_read_json_body();
    $current = (string)($body['currentPassword'] ?? '');
    $newPass = (string)($body['newPassword'] ?? '');

    if ($current === '' || $newPass === '') {
        somood_json_error('يرجى إدخال كلمة المرور الحالية والجديدة.', 400, 'MISSING_FIELDS');
    }
    if (mb_strlen($newPass) < 10) {
        somood_json_error('كلمة المرور الجديدة يجب ألا تقل عن 10 أحرف.', 400, 'WEAK_PASSWORD');
    }

    $pdo = somood_db();
    $stmt = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $admin['id']]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($current, (string)$row['password_hash'])) {
        somood_json_error('كلمة المرور الحالية غير صحيحة.', 401, 'WRONG_PASSWORD');
    }

    $upd = $pdo->prepare('UPDATE admin_users SET password_hash = :h, updated_at = NOW() WHERE id = :id');
    $upd->execute([
        ':h' => somood_hash_password($newPass),
        ':id' => $admin['id'],
    ]);

    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    somood_audit('change_password', $admin['id'], 'Admin password changed');

    somood_json([
        'ok' => true,
        'message' => 'تم تحديث كلمة المرور بنجاح.',
        'csrfToken' => (string)$_SESSION['csrf_token'],
    ]);
}
