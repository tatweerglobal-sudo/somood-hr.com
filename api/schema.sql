-- SOMOOD Job Manager — Standalone MariaDB / MySQL Schema
-- Charset: utf8mb4 for full Arabic & English support
-- Compatible with MySQL 5.7+ / MySQL 8.0+ / MariaDB 10.3+ (Hostinger standard)
-- NOTE: This database is completely independent from any CRM system.

SET NAMES utf8mb4;
SET time_zone = '+02:00';

-- 1. Admin users (site administrator only — no candidate or employer accounts)
CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(60) NOT NULL,
    `display_name` VARCHAR(120) NOT NULL DEFAULT 'مدير الموقع',
    `password_hash` VARCHAR(255) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Jobs table (all SOMOOD website vacancies & requested occupations)
CREATE TABLE IF NOT EXISTS `jobs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(120) NOT NULL,
    `title_ar` VARCHAR(200) NOT NULL,
    `title_en` VARCHAR(200) NOT NULL,
    `description_ar` TEXT NULL DEFAULT NULL,
    `description_en` TEXT NULL DEFAULT NULL,

    -- Recruitment scope: local (Egypt), international (abroad), or both
    `employment_type` ENUM('local', 'international', 'both') NOT NULL DEFAULT 'both',
    -- Maps to website markets array: 0=Egypt, 1=Saudi Arabia, 2=Libya, 3=UAE, 4=Iraq, 5=Algeria, 6=Serbia, 7=Europe
    `market_index` TINYINT UNSIGNED NULL DEFAULT NULL,
    `country_ar` VARCHAR(120) NULL DEFAULT NULL,
    `country_en` VARCHAR(120) NULL DEFAULT NULL,
    `city_ar` VARCHAR(120) NULL DEFAULT NULL,
    `city_en` VARCHAR(120) NULL DEFAULT NULL,

    -- Maps to website sectors array (0..14)
    `sector_id` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `specialty_ar` VARCHAR(150) NULL DEFAULT NULL,
    `specialty_en` VARCHAR(150) NULL DEFAULT NULL,

    -- Employer name (hidden from public API when hide_employer = 1)
    `employer_name` VARCHAR(200) NULL DEFAULT NULL,
    `hide_employer` TINYINT(1) NOT NULL DEFAULT 0,

    -- Offer & requirements (all optional; empty fields are hidden from visitors)
    `headcount` INT UNSIGNED NULL DEFAULT NULL,
    `salary_text` VARCHAR(150) NULL DEFAULT NULL,
    `currency` VARCHAR(20) NULL DEFAULT NULL,
    `experience_years` VARCHAR(100) NULL DEFAULT NULL,
    `qualification_ar` VARCHAR(255) NULL DEFAULT NULL,
    `qualification_en` VARCHAR(255) NULL DEFAULT NULL,
    `requirements_ar` TEXT NULL DEFAULT NULL,
    `requirements_en` TEXT NULL DEFAULT NULL,

    -- Accommodation, meals & transportation: 'yes' | 'no' | 'unspecified'
    `housing_status` ENUM('unspecified', 'yes', 'no') NOT NULL DEFAULT 'unspecified',
    `meals_status` ENUM('unspecified', 'yes', 'no') NOT NULL DEFAULT 'unspecified',
    `transport_status` ENUM('unspecified', 'yes', 'no') NOT NULL DEFAULT 'unspecified',
    `extra_benefits_ar` TEXT NULL DEFAULT NULL,
    `extra_benefits_en` TEXT NULL DEFAULT NULL,

    -- Interview details
    `interview_date` DATETIME NULL DEFAULT NULL,
    `interview_location_ar` VARCHAR(255) NULL DEFAULT NULL,
    `interview_location_en` VARCHAR(255) NULL DEFAULT NULL,

    -- Publishing & lifecycle
    `published_at` DATE NULL DEFAULT NULL,
    `expires_at` DATE NULL DEFAULT NULL,
    `image_url` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('draft', 'published', 'hidden', 'closed', 'archived') NOT NULL DEFAULT 'draft',
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `featured_order` INT NOT NULL DEFAULT 0,
    `is_urgent` TINYINT(1) NOT NULL DEFAULT 0,

    -- Search aliases JSON array (preserves bilingual occupation search matching)
    `aliases_json` TEXT NULL DEFAULT NULL,

    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_jobs_slug` (`slug`),
    KEY `idx_jobs_status_expiry` (`status`, `expires_at`),
    KEY `idx_jobs_featured` (`status`, `is_featured`, `featured_order`),
    KEY `idx_jobs_type` (`status`, `employment_type`),
    KEY `idx_jobs_sector` (`status`, `sector_id`),
    KEY `idx_jobs_market` (`status`, `market_index`),
    KEY `idx_jobs_urgent` (`status`, `is_urgent`),
    CONSTRAINT `fk_jobs_created_by` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Failed login rate limiting
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip_address` VARCHAR(45) NOT NULL,
    `username` VARCHAR(60) NOT NULL DEFAULT '',
    `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_attempts_ip_time` (`ip_address`, `attempted_at`),
    KEY `idx_attempts_user_time` (`username`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Lightweight admin audit log (job management actions only)
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `action` VARCHAR(60) NOT NULL,
    `entity_id` INT UNSIGNED NULL DEFAULT NULL,
    `summary` VARCHAR(255) NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_created` (`created_at`),
    CONSTRAINT `fk_audit_admin` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Migration history (ensures one-time seeds never resurrect deleted jobs)
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration_name` VARCHAR(120) NOT NULL,
    `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_migration_name` (`migration_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
