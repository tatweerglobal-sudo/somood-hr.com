<?php
/**
 * SOMOOD Job Manager — External Configuration Template
 *
 * RECOMMENDED HOSTINGER LAYOUT (COMPLETELY OUTSIDE GIT DEPLOY FOLDERS):
 *   /home/USER/somood-config/
 *       staging.php        <- copy this file for staging.somood-hr.com
 *       production.php     <- copy this file for somood-hr.com
 *   /home/USER/somood-data/
 *       staging/uploads/jobs/
 *       production/uploads/jobs/
 *
 * Alternative: set environment variable `SOMOOD_CONFIG_PATH` pointing to the
 * exact absolute path of your config file.
 *
 * SECURITY RULES:
 *   - NEVER commit real config files or passwords to GitHub.
 *   - NEVER share the same database or uploads directory between Staging & Production.
 *   - NEVER link this database to Somood Recruitment CRM.
 */

declare(strict_types=1);

return [
    // Environment: 'staging' | 'production' | 'development'
    'env' => 'staging',

    // Standalone SOMOOD Website Jobs Database (separate DB for staging vs production!)
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'CHANGE_ME_STAGING_OR_PROD_DB',
        'user' => 'CHANGE_ME_DB_USER',
        'pass' => 'CHANGE_ME_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    // Session & Security Settings
    'session' => [
        'name' => 'SOMOOD_JM_STAGING_SID', // use 'SOMOOD_JM_PROD_SID' in production!
        'idle_timeout' => 7200,            // 2 hours idle timeout
        'absolute_timeout' => 43200,       // 12 hours max session lifetime
        // Set true on HTTPS production/staging (auto-detected if null)
        'secure_cookie' => true,
    ],

    // Login Rate Limiting
    'rate_limit' => [
        'max_attempts' => 5,
        'window_seconds' => 900, // 15 minutes
    ],

    // Absolute path OUTSIDE the Git deployment folder so redeploys can NEVER delete images!
    // Images are served securely via `GET /api/media/{filename}` (no symlink required).
    'uploads' => [
        'dir' => '/home/CHANGE_ME_USER/somood-data/staging/uploads/jobs',
        // In production use: '/home/CHANGE_ME_USER/somood-data/production/uploads/jobs'
        'public_prefix' => 'api/media/',
        'max_bytes' => 3 * 1024 * 1024, // 3 MB
    ],

    // Optional CORS allowed origins for local development only (empty in same-origin production)
    'allowed_origins' => [],
];
