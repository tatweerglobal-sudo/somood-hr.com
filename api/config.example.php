<?php
/**
 * SOMOOD Job Manager — Configuration Template
 *
 * 1. Copy this file to `api/config.php` on your Hostinger server.
 * 2. Fill in your standalone MariaDB/MySQL database credentials.
 * 3. NEVER commit `api/config.php` to GitHub (it is listed in .gitignore).
 * 4. Do NOT link this database to the Somood Recruitment CRM database.
 */

declare(strict_types=1);

return [
    // Environment: 'production' | 'development'
    'env' => 'production',

    // Standalone SOMOOD Website Jobs Database (MariaDB / MySQL)
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'CHANGE_ME_SOMOOD_JOBS_DB',
        'user' => 'CHANGE_ME_DB_USER',
        'pass' => 'CHANGE_ME_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    // Session & Security Settings
    'session' => [
        'name' => 'SOMOOD_JM_SID',
        'idle_timeout' => 7200,      // 2 hours idle timeout
        'absolute_timeout' => 43200, // 12 hours max session lifetime
        // Set true on HTTPS production (auto-detected if null)
        'secure_cookie' => null,
    ],

    // Login Rate Limiting
    'rate_limit' => [
        'max_attempts' => 5,
        'window_seconds' => 900, // 15 minutes
    ],

    // Upload Constraints (relative to website root)
    'uploads' => [
        'dir' => dirname(__DIR__) . '/uploads/jobs',
        'public_prefix' => 'uploads/jobs/',
        'max_bytes' => 3 * 1024 * 1024, // 3 MB
    ],

    // Optional CORS allowed origins for local development only (empty in same-origin production)
    'allowed_origins' => [],
];
