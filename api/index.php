<?php
declare(strict_types=1);

/**
 * SOMOOD Job Manager — REST API Front Controller
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/jobs_service.php';
require_once __DIR__ . '/upload_service.php';
require_once __DIR__ . '/backup_service.php';

somood_send_security_headers();

// Optional CORS allowlist for local development only
$cfg = somood_config();
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && !empty($cfg['allowed_origins']) && in_array($origin, $cfg['allowed_origins'], true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Resolve route from ?route=... (mod_rewrite) or PATH_INFO
$rawRoute = (string)($_GET['route'] ?? '');
if ($rawRoute === '' && !empty($_SERVER['PATH_INFO'])) {
    $rawRoute = (string)$_SERVER['PATH_INFO'];
}
$route = '/' . trim($rawRoute, '/');
if ($route === '/index.php') {
    $route = '/';
}

try {
    // Public endpoints
    if ($method === 'GET' && $route === '/meta') {
        somood_handle_public_meta();
    }
    if ($method === 'GET' && $route === '/jobs') {
        somood_handle_public_list_jobs();
    }
    if ($method === 'GET' && preg_match('#^/jobs/([A-Za-z0-9_-]{1,120})$#', $route, $m)) {
        somood_handle_public_get_job($m[1]);
    }
    if ($method === 'GET' && preg_match('#^/media/(job_[a-f0-9]{16,40}\.(?:jpg|jpeg|png|webp))$#i', $route, $m)) {
        somood_handle_media($m[1]);
    }

    // Auth endpoints
    if ($method === 'GET' && $route === '/auth/me') {
        somood_handle_auth_me();
    }
    if ($method === 'POST' && $route === '/auth/login') {
        somood_handle_login();
    }
    if ($method === 'POST' && $route === '/auth/logout') {
        somood_handle_logout();
    }
    if ($method === 'POST' && $route === '/auth/change-password') {
        somood_handle_change_password();
    }

    // Admin endpoints
    if ($method === 'GET' && $route === '/admin/stats') {
        somood_handle_admin_stats();
    }
    if ($method === 'GET' && $route === '/admin/jobs') {
        somood_handle_admin_list_jobs();
    }
    if ($method === 'POST' && $route === '/admin/jobs') {
        somood_handle_admin_create_job();
    }
    if ($method === 'GET' && preg_match('#^/admin/jobs/(\d+)$#', $route, $m)) {
        somood_handle_admin_get_job((int)$m[1]);
    }
    if (($method === 'PUT' || $method === 'PATCH') && preg_match('#^/admin/jobs/(\d+)$#', $route, $m)) {
        somood_handle_admin_update_job((int)$m[1]);
    }
    if ($method === 'DELETE' && preg_match('#^/admin/jobs/(\d+)$#', $route, $m)) {
        somood_handle_admin_delete_job((int)$m[1]);
    }
    if ($method === 'POST' && preg_match('#^/admin/jobs/(\d+)/duplicate$#', $route, $m)) {
        somood_handle_admin_duplicate_job((int)$m[1]);
    }
    if ($method === 'PATCH' && preg_match('#^/admin/jobs/(\d+)/status$#', $route, $m)) {
        somood_handle_admin_patch_status((int)$m[1]);
    }
    if ($method === 'PATCH' && preg_match('#^/admin/jobs/(\d+)/flags$#', $route, $m)) {
        somood_handle_admin_patch_flags((int)$m[1]);
    }
    if ($method === 'POST' && $route === '/admin/upload') {
        somood_handle_admin_upload();
    }
    if ($method === 'GET' && $route === '/admin/backup') {
        somood_handle_admin_backup();
    }
    if ($method === 'POST' && $route === '/admin/restore') {
        somood_handle_admin_restore();
    }
    if ($method === 'GET' && $route === '/admin/audit') {
        somood_handle_admin_audit();
    }

    somood_json_error('Endpoint not found.', 404, 'NOT_FOUND');
} catch (Throwable $e) {
    error_log('SOMOOD API Unhandled Error: ' . $e->getMessage());
    somood_json_error('حدث خطأ غير متوقع في الخادم.', 500, 'SERVER_ERROR');
}
