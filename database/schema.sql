-- ---------------------------------------------------------------------------
-- Dedicated Server Cart - custom tables
--
-- These are the ONLY tables the cart creates. Everything else (clients,
-- products, orders, services, invoices, promotions, tax) reuses the existing
-- WHMCS schema. Run this against your WHMCS database.
--
-- Charset/collation matches WHMCS defaults (utf8mb4 / utf8mb4_general_ci).
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- custom_cart
-- Persistent cart contents keyed by session (guest) and/or client (logged in).
-- cart_data holds the serialized cart engine state (items, promo, currency).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `custom_cart` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id`   VARCHAR(128) NOT NULL,
    `client_id`    INT UNSIGNED NULL DEFAULT NULL,
    `cart_data`    LONGTEXT NOT NULL,
    `item_count`   INT UNSIGNED NOT NULL DEFAULT 0,
    `cart_total`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `currency_id`  INT UNSIGNED NOT NULL DEFAULT 1,
    `status`       ENUM('active','converted','abandoned','recovered') NOT NULL DEFAULT 'active',
    `email`        VARCHAR(191) NULL DEFAULT NULL,
    `ip_address`   VARCHAR(45) NULL DEFAULT NULL,
    `user_agent`   VARCHAR(255) NULL DEFAULT NULL,
    `order_id`     INT UNSIGNED NULL DEFAULT NULL,
    `last_activity` TIMESTAMP NULL DEFAULT NULL,
    `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_session` (`session_id`),
    KEY `idx_client` (`client_id`),
    KEY `idx_status` (`status`),
    KEY `idx_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------------
-- custom_cart_recovery
-- Tracks abandoned-cart reminder emails sent for a given cart.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `custom_cart_recovery` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cart_id`        BIGINT UNSIGNED NOT NULL,
    `email_sent`     INT UNSIGNED NOT NULL DEFAULT 0,
    `last_sent`      TIMESTAMP NULL DEFAULT NULL,
    `recovery_token` VARCHAR(64) NOT NULL,
    `recovered_at`   TIMESTAMP NULL DEFAULT NULL,
    `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cart` (`cart_id`),
    UNIQUE KEY `uq_token` (`recovery_token`),
    KEY `idx_last_sent` (`last_sent`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------------
-- custom_activity_logs
-- Lightweight analytics / audit trail for cart events (product views, add to
-- cart, checkout step reached, order created, payment, etc.).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `custom_activity_logs` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_type` VARCHAR(64) NOT NULL,
    `event_data` LONGTEXT NULL,
    `client_id`  INT UNSIGNED NULL DEFAULT NULL,
    `session_id` VARCHAR(128) NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_event_type` (`event_type`),
    KEY `idx_client` (`client_id`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS = 1;
