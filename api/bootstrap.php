<?php
declare(strict_types=1);

/**
 * SOMOOD Job Manager — Core Bootstrap, Security, PDO & Reference Data
 */

define('SOMOOD_API_INIT', true);

function somood_detect_env(): string
{
    $envVar = getenv('SOMOOD_ENV');
    if (is_string($envVar)) {
        $v = strtolower(trim($envVar));
        if (in_array($v, ['production', 'staging', 'development'], true)) {
            return $v;
        }
    }
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host) ?? '';
    if ($host === 'staging.somood-hr.com' || strpos($host, 'staging.') === 0) {
        return 'staging';
    }
    if ($host === 'somood-hr.com' || $host === 'www.somood-hr.com') {
        return 'production';
    }
    return 'default';
}

function somood_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $envPath = getenv('SOMOOD_CONFIG_PATH');
    $detectedEnv = somood_detect_env();
    $parentRoot = dirname(__DIR__, 2);

    $candidates = [];
    if (is_string($envPath) && trim($envPath) !== '') {
        $candidates[] = trim($envPath);
    }
    // Explicit environment-isolated configs outside deployment folders
    if ($detectedEnv === 'staging') {
        $candidates[] = $parentRoot . '/somood-config/staging.php';
        $candidates[] = dirname($parentRoot) . '/somood-config/staging.php';
    } elseif ($detectedEnv === 'production') {
        $candidates[] = $parentRoot . '/somood-config/production.php';
        $candidates[] = dirname($parentRoot) . '/somood-config/production.php';
    }
    // Generic fallback paths (only when explicit env file isn't present)
    $candidates[] = $parentRoot . '/somood-jobs-config.php';
    $candidates[] = __DIR__ . '/config.php';

    $configPath = null;
    foreach ($candidates as $cand) {
        if (is_file($cand)) {
            $configPath = $cand;
            break;
        }
    }
    if ($configPath === null) {
        somood_json_error('Database configuration file is missing. Place your environment config in somood-config/' . ($detectedEnv === 'default' ? 'production' : $detectedEnv) . '.php or set SOMOOD_CONFIG_PATH.', 503, 'CONFIG_MISSING');
    }

    $loaded = require $configPath;
    if (!is_array($loaded)) {
        somood_json_error('Invalid server configuration.', 500, 'CONFIG_INVALID');
    }

    $config = $loaded;
    return $config;
}

function somood_uploads_dir(): string
{
    $cfg = somood_config();
    $dir = (string)($cfg['uploads']['dir'] ?? '');
    if ($dir !== '') {
        return rtrim($dir, '/\\');
    }
    return dirname(__DIR__) . '/uploads/jobs';
}

function somood_uploads_prefix(): string
{
    $cfg = somood_config();
    $prefix = (string)($cfg['uploads']['public_prefix'] ?? 'api/media/');
    return rtrim($prefix, '/') . '/';
}

function somood_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    return false;
}

function somood_send_security_headers(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

function somood_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function somood_json_error(string $message, int $status = 400, string $code = 'ERROR', array $extra = []): never
{
    $body = array_merge([
        'ok' => false,
        'error' => $message,
        'code' => $code,
    ], $extra);
    somood_json($body, $status);
}

function somood_client_ip(): string
{
    // Prefer REMOTE_ADDR to prevent spoofed X-Forwarded-For bypass of rate limits.
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function somood_db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $cfg = somood_config();
    $db = $cfg['db'] ?? [];
    $host = (string)($db['host'] ?? '127.0.0.1');
    $port = (int)($db['port'] ?? 3306);
    $name = (string)($db['name'] ?? '');
    $user = (string)($db['user'] ?? '');
    $pass = (string)($db['pass'] ?? '');
    $charset = (string)($db['charset'] ?? 'utf8mb4');

    if ($name === '' || $name === 'CHANGE_ME_SOMOOD_JOBS_DB') {
        somood_json_error('Database credentials are not configured yet.', 503, 'DB_NOT_CONFIGURED');
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);
    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ]);
    } catch (Throwable $e) {
        error_log('SOMOOD DB Connection Error: ' . $e->getMessage());
        somood_json_error('Unable to connect to the jobs database.', 503, 'DB_CONNECTION_ERROR');
    }

    return $pdo;
}

function somood_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $cfg = somood_config();
    $sessCfg = $cfg['session'] ?? [];
    $name = (string)($sessCfg['name'] ?? 'SOMOOD_JM_SID');
    $secure = array_key_exists('secure_cookie', $sessCfg) && $sessCfg['secure_cookie'] !== null
        ? (bool)$sessCfg['secure_cookie']
        : somood_is_https();

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name($name);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    $now = time();
    $idleLimit = (int)($sessCfg['idle_timeout'] ?? 7200);
    $absLimit = (int)($sessCfg['absolute_timeout'] ?? 43200);

    if (isset($_SESSION['admin_id'])) {
        $lastActive = (int)($_SESSION['last_activity'] ?? $now);
        $loginTime = (int)($_SESSION['login_time'] ?? $now);
        if (($now - $lastActive) > $idleLimit || ($now - $loginTime) > $absLimit) {
            somood_destroy_session();
            session_start();
        } else {
            $_SESSION['last_activity'] = $now;
        }
    }

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function somood_destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'] ?? '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool)($params['secure'] ?? false),
                'httponly' => true,
                'samesite' => 'Lax',
            ]
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function somood_csrf_token(): string
{
    somood_start_session();
    return (string)$_SESSION['csrf_token'];
}

function somood_require_csrf(): void
{
    somood_start_session();
    $expected = (string)($_SESSION['csrf_token'] ?? '');
    $provided = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($provided === '' && isset($_POST['csrf_token'])) {
        $provided = (string)$_POST['csrf_token'];
    }
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        somood_json_error('رمز الحماية (CSRF) غير صالح. أعد تحميل الصفحة وحاول مرة أخرى.', 403, 'CSRF_INVALID');
    }
}

function somood_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        somood_json_error('Invalid JSON request payload.', 400, 'INVALID_JSON');
    }
    return $decoded;
}

function somood_sectors(): array
{
    return [
        ['id' => 0, 'ar' => 'الهندسة', 'en' => 'Engineering'],
        ['id' => 1, 'ar' => 'المقاولات والتشييد', 'en' => 'Construction'],
        ['id' => 2, 'ar' => 'الصناعة والإنتاج', 'en' => 'Manufacturing'],
        ['id' => 3, 'ar' => 'البترول والطاقة', 'en' => 'Oil & energy'],
        ['id' => 4, 'ar' => 'الصيانة والفنيون', 'en' => 'Technical trades'],
        ['id' => 5, 'ar' => 'الفنادق والسياحة', 'en' => 'Hospitality'],
        ['id' => 6, 'ar' => 'المطاعم والإعاشة', 'en' => 'Catering'],
        ['id' => 7, 'ar' => 'الزراعة', 'en' => 'Agriculture'],
        ['id' => 8, 'ar' => 'القطاع الطبي', 'en' => 'Healthcare'],
        ['id' => 9, 'ar' => 'الإدارة والمحاسبة', 'en' => 'Administration & finance'],
        ['id' => 10, 'ar' => 'تكنولوجيا المعلومات', 'en' => 'IT'],
        ['id' => 11, 'ar' => 'النقل واللوجستيات', 'en' => 'Logistics'],
        ['id' => 12, 'ar' => 'التعليم والتدريب', 'en' => 'Education'],
        ['id' => 13, 'ar' => 'الخدمات العامة', 'en' => 'Facilities services'],
        ['id' => 14, 'ar' => 'المبيعات والتجارة', 'en' => 'Sales & retail'],
    ];
}

function somood_markets(): array
{
    return [
        ['id' => 0, 'ar' => 'مصر', 'en' => 'Egypt', 'target' => false],
        ['id' => 1, 'ar' => 'السعودية', 'en' => 'Saudi Arabia', 'target' => false],
        ['id' => 2, 'ar' => 'ليبيا', 'en' => 'Libya', 'target' => false],
        ['id' => 3, 'ar' => 'الإمارات', 'en' => 'UAE', 'target' => false],
        ['id' => 4, 'ar' => 'العراق', 'en' => 'Iraq', 'target' => false],
        ['id' => 5, 'ar' => 'الجزائر', 'en' => 'Algeria', 'target' => false],
        ['id' => 6, 'ar' => 'صربيا', 'en' => 'Serbia', 'target' => true],
        ['id' => 7, 'ar' => 'أوروبا', 'en' => 'Europe', 'target' => true],
    ];
}

function somood_currencies(): array
{
    return ['EGP', 'SAR', 'AED', 'LYD', 'IQD', 'DZD', 'KWD', 'QAR', 'OMR', 'BHD', 'USD', 'EUR'];
}

function somood_whatsapp_numbers(): array
{
    return ['+201015341539', '+201508796034'];
}

function somood_audit(string $action, ?int $entityId = null, ?string $summary = null): void
{
    try {
        $pdo = somood_db();
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (admin_user_id, action, entity_id, summary, ip_address) VALUES (:uid, :action, :eid, :summary, :ip)'
        );
        $stmt->execute([
            ':uid' => isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null,
            ':action' => mb_substr($action, 0, 60),
            ':eid' => $entityId,
            ':summary' => $summary !== null ? mb_substr($summary, 0, 255) : null,
            ':ip' => somood_client_ip(),
        ]);
    } catch (Throwable $e) {
        error_log('SOMOOD Audit Error: ' . $e->getMessage());
    }
}

function somood_hash_password(string $plain): string
{
    if (defined('PASSWORD_ARGON2ID')) {
        return password_hash($plain, PASSWORD_ARGON2ID);
    }
    return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
}

function somood_validate_image_url(?string $url): ?string
{
    if ($url === null) {
        return null;
    }
    $url = trim($url);
    if ($url === '') {
        return null;
    }
    // Reject dangerous schemes
    if (preg_match('/^\s*(javascript|data|vbscript|file):/i', $url)) {
        return null;
    }
    // Allow relative safe paths under assets/, uploads/jobs/, or api/media/
    if (preg_match('#^(assets|uploads/jobs|api/media)/[A-Za-z0-9._/-]+$#', $url) && strpos($url, '..') === false) {
        return $url;
    }
    // Allow explicit https/http URLs
    if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) {
        return mb_substr($url, 0, 255);
    }
    return null;
}

function somood_auto_expire_jobs(): int
{
    try {
        $pdo = somood_db();
        $stmt = $pdo->prepare(
            "UPDATE jobs
             SET status = 'closed', updated_at = NOW()
             WHERE status = 'published'
               AND expires_at IS NOT NULL
               AND expires_at < CURDATE()"
        );
        $stmt->execute();
        return $stmt->rowCount();
    } catch (Throwable $e) {
        error_log('SOMOOD Auto-Expire Error: ' . $e->getMessage());
        return 0;
    }
}
