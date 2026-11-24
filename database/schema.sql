-- Fix syntax error in schema - backtick issue in businesses table
-- Run this corrected version:

CREATE DATABASE IF NOT EXISTS `admindai`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `admindai`;

CREATE TABLE IF NOT EXISTS `users` (
    `id`             INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    `full_name`      VARCHAR(100)   NOT NULL,
    `email`          VARCHAR(191)   NOT NULL UNIQUE,
    `password_hash`  VARCHAR(255)   NOT NULL,
    `role`           ENUM('user','admin') NOT NULL DEFAULT 'user',
    `is_active`      TINYINT(1)     NOT NULL DEFAULT 1,
    `avatar`         VARCHAR(255)            DEFAULT NULL,
    `reset_token`    VARCHAR(255)            DEFAULT NULL,
    `reset_expires`  DATETIME                DEFAULT NULL,
    `last_login`     DATETIME                DEFAULT NULL,
    `created_at`     DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_email` (`email`),
    INDEX `idx_role`  (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `users` (`full_name`, `email`, `password_hash`, `role`, `is_active`, `created_at`)
VALUES ('Admin', 'admin@admindai.com',
        '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'admin', 1, NOW());

CREATE TABLE IF NOT EXISTS `businesses` (
    `id`                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`           INT UNSIGNED  NOT NULL,
    `business_name`     VARCHAR(200)  NOT NULL,
    `industry`          VARCHAR(100)           DEFAULT NULL,
    `location`          VARCHAR(200)           DEFAULT NULL,
    `website_url`       VARCHAR(500)           DEFAULT NULL,
    `products_services` TEXT                   DEFAULT NULL,
    `target_audience`   TEXT                   DEFAULT NULL,
    `marketing_goals`   TEXT                   DEFAULT NULL,
    `monthly_budget`    DECIMAL(12,2)          DEFAULT 0,
    `currency`          VARCHAR(10)            DEFAULT 'PKR',
    `logo_path`         VARCHAR(500)           DEFAULT NULL,
    `created_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user` (`user_id`),
    CONSTRAINT `fk_biz_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `campaigns` (
    `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    `user_id`      INT UNSIGNED   NOT NULL,
    `business_id`  INT UNSIGNED            DEFAULT NULL,
    `name`         VARCHAR(200)   NOT NULL,
    `objective`    VARCHAR(100)            DEFAULT 'awareness',
    `platform`     VARCHAR(50)             DEFAULT 'meta',
    `status`       ENUM('draft','active','paused','completed','archived') NOT NULL DEFAULT 'draft',
    `budget`       DECIMAL(12,2)           DEFAULT 0,
    `spend`        DECIMAL(12,2)           DEFAULT 0,
    `impressions`  INT UNSIGNED            DEFAULT 0,
    `clicks`       INT UNSIGNED            DEFAULT 0,
    `conversions`  INT UNSIGNED            DEFAULT 0,
    `start_date`   DATE                    DEFAULT NULL,
    `end_date`     DATE                    DEFAULT NULL,
    `notes`        TEXT                    DEFAULT NULL,
    `is_demo`      TINYINT(1)              DEFAULT 1,
    `created_at`   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user`     (`user_id`),
    INDEX `idx_status`   (`status`),
    INDEX `idx_platform` (`platform`),
    CONSTRAINT `fk_camp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ad_sets` (
    `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `campaign_id`   INT UNSIGNED  NOT NULL,
    `name`          VARCHAR(200)  NOT NULL,
    `audience`      TEXT                   DEFAULT NULL,
    `placement`     VARCHAR(200)           DEFAULT NULL,
    `age_min`       TINYINT UNSIGNED       DEFAULT 18,
    `age_max`       TINYINT UNSIGNED       DEFAULT 65,
    `gender`        ENUM('all','male','female') DEFAULT 'all',
    `daily_budget`  DECIMAL(10,2)          DEFAULT 0,
    `created_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_campaign` (`campaign_id`),
    CONSTRAINT `fk_adset_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `advertisements` (
    `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `ad_set_id`    INT UNSIGNED           DEFAULT NULL,
    `campaign_id`  INT UNSIGNED           DEFAULT NULL,
    `user_id`      INT UNSIGNED  NOT NULL,
    `headline`     VARCHAR(255)           DEFAULT NULL,
    `primary_text` TEXT                   DEFAULT NULL,
    `description`  TEXT                   DEFAULT NULL,
    `cta`          VARCHAR(100)           DEFAULT 'Learn More',
    `media_url`    VARCHAR(500)           DEFAULT NULL,
    `ad_type`      ENUM('image','video','carousel','text') DEFAULT 'image',
    `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user`     (`user_id`),
    INDEX `idx_campaign` (`campaign_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `keywords` (
    `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`      INT UNSIGNED  NOT NULL,
    `business_id`  INT UNSIGNED           DEFAULT NULL,
    `keyword`      VARCHAR(255)  NOT NULL,
    `type`         ENUM('broad','exact','phrase','negative','longtail') DEFAULT 'broad',
    `category`     VARCHAR(100)           DEFAULT NULL,
    `est_cpc`      DECIMAL(8,2)           DEFAULT NULL,
    `est_volume`   VARCHAR(50)            DEFAULT NULL,
    `is_saved`     TINYINT(1)             DEFAULT 1,
    `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user`    (`user_id`),
    INDEX `idx_keyword` (`keyword`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_recommendations` (
    `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`        INT UNSIGNED  NOT NULL,
    `campaign_id`    INT UNSIGNED           DEFAULT NULL,
    `type`           VARCHAR(100)           DEFAULT 'optimization',
    `recommendation` TEXT                   DEFAULT NULL,
    `status`         ENUM('pending','approved','rejected','executed') DEFAULT 'pending',
    `approved_at`    DATETIME               DEFAULT NULL,
    `executed_at`    DATETIME               DEFAULT NULL,
    `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user`     (`user_id`),
    INDEX `idx_campaign` (`campaign_id`),
    INDEX `idx_status`   (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id`          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`     INT UNSIGNED           DEFAULT NULL,
    `campaign_id` INT UNSIGNED           DEFAULT NULL,
    `action`      VARCHAR(100)  NOT NULL,
    `details`     TEXT                   DEFAULT NULL,
    `ip_address`  VARCHAR(45)            DEFAULT NULL,
    `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user`   (`user_id`),
    INDEX `idx_action` (`action`),
    INDEX `idx_date`   (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_connections` (
    `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`      INT UNSIGNED  NOT NULL,
    `platform`     VARCHAR(50)   NOT NULL,
    `access_token` TEXT                   DEFAULT NULL,
    `token_expiry` DATETIME               DEFAULT NULL,
    `account_id`   VARCHAR(100)           DEFAULT NULL,
    `status`       ENUM('active','expired','demo') DEFAULT 'demo',
    `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_user_platform` (`user_id`, `platform`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_strategies` (
    `id`          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`     INT UNSIGNED  NOT NULL,
    `business_id` INT UNSIGNED           DEFAULT NULL,
    `strategy`    LONGTEXT               DEFAULT NULL,
    `type`        ENUM('marketing','keyword','adcopy','optimization') DEFAULT 'marketing',
    `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ─── Sessions (For Vercel Serverless Persistence) ────────────────────────────
CREATE TABLE IF NOT EXISTS `sessions` (
    `id`          VARCHAR(128) NOT NULL,
    `data`        MEDIUMTEXT   NOT NULL,
    `last_access` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_last_access` (`last_access`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
