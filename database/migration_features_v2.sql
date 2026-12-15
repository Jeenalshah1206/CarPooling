-- ============================================================
-- RideShare — Features v2 Additive Migration
-- Safe to run once on an existing Carpooling database.
-- Run: mysql -u root -p Carpooling < database/migration_features_v2.sql
-- ============================================================

SET NAMES utf8mb4;

-- 1. Feature 4a: User gender (NULL allowed for existing users)
ALTER TABLE `users`
  ADD COLUMN `gender` ENUM('male','female','other') NULL DEFAULT NULL AFTER `phone`;

-- 2. Feature 4b: Vehicle category (defaults to four_wheeler for existing vehicles)
ALTER TABLE `vehicles`
  ADD COLUMN `vehicle_category` ENUM('two_wheeler','three_wheeler','four_wheeler') NOT NULL DEFAULT 'four_wheeler' AFTER `driver_id`;

-- 3. Feature 4a & 2: Ride gender preference and urgent relist deadline
ALTER TABLE `rides`
  ADD COLUMN `gender_preference` ENUM('any','male','female') NOT NULL DEFAULT 'any' AFTER `status`,
  ADD COLUMN `urgent_until` DATETIME NULL DEFAULT NULL AFTER `gender_preference`,
  ADD INDEX `idx_urgent_until` (`urgent_until`);

-- 4. Feature 5: Contact message read status for admin viewer
ALTER TABLE `contact_messages`
  ADD COLUMN `is_read` TINYINT(1) NOT NULL DEFAULT 0 AFTER `message`;

-- 5. Feature 3: System-wide activity audit logs
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id`    INT UNSIGNED NULL DEFAULT NULL,
  `actor_role`  ENUM('passenger','driver','admin','system') NOT NULL,
  `action`      VARCHAR(60) NOT NULL,
  `entity_type` VARCHAR(30) NOT NULL,
  `entity_id`   INT UNSIGNED NULL DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL,
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_logs_created` (`created_at`),
  INDEX `idx_logs_actor`   (`actor_id`),
  INDEX `idx_logs_action`  (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
