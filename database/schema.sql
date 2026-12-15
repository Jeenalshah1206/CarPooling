-- ============================================================
-- RideShare — Carpooling Database Schema
-- Database : Carpooling (must already exist)
-- Engine   : InnoDB | Charset: utf8mb4_unicode_ci
-- Run      : mysql -u root -p Carpooling < database/schema.sql
-- SAFE     : Uses IF NOT EXISTS — will not drop existing tables
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ── users ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(120)     NOT NULL,
  `email`         VARCHAR(255)     NOT NULL,
  `phone`         VARCHAR(30)          NULL DEFAULT NULL,
  `gender`        ENUM('male','female','other') NULL DEFAULT NULL,
  `password_hash` VARCHAR(255)     NOT NULL,
  `role`          ENUM('passenger','driver','admin') NOT NULL DEFAULT 'passenger',
  `status`        ENUM('active','suspended')         NOT NULL DEFAULT 'active',
  `created_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── vehicles ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `vehicles` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `driver_id`           INT UNSIGNED NOT NULL,
  `vehicle_category`    ENUM('two_wheeler','three_wheeler','four_wheeler') NOT NULL DEFAULT 'four_wheeler',
  `make_model`          VARCHAR(120) NOT NULL,
  `registration_number` VARCHAR(50)      NULL DEFAULT NULL,
  `color`               VARCHAR(50)      NULL DEFAULT NULL,
  `seat_capacity`       TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reg` (`registration_number`),
  KEY `idx_driver` (`driver_id`),
  CONSTRAINT `fk_vehicles_driver`
    FOREIGN KEY (`driver_id`) REFERENCES `users`(`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── rides ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `rides` (
  `id`                INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  `driver_id`         INT UNSIGNED      NOT NULL,
  `vehicle_id`        INT UNSIGNED          NULL DEFAULT NULL,
  `origin`            VARCHAR(255)      NOT NULL,
  `destination`       VARCHAR(255)      NOT NULL,
  `departure_at`      DATETIME          NOT NULL,
  `total_seats`       TINYINT UNSIGNED  NOT NULL,
  `available_seats`   TINYINT UNSIGNED  NOT NULL,
  `price_per_seat`    DECIMAL(10,2)     NOT NULL,
  `status`            ENUM('published','cancelled','completed') NOT NULL DEFAULT 'published',
  `gender_preference` ENUM('any','male','female') NOT NULL DEFAULT 'any',
  `urgent_until`      DATETIME              NULL DEFAULT NULL,
  `notes`             TEXT                  NULL DEFAULT NULL,
  `created_at`        DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_origin`       (`origin`(50)),
  KEY `idx_destination`  (`destination`(50)),
  KEY `idx_departure`    (`departure_at`),
  KEY `idx_status`       (`status`),
  KEY `idx_driver`       (`driver_id`),
  KEY `idx_urgent_until` (`urgent_until`),
  CONSTRAINT `fk_rides_driver`
    FOREIGN KEY (`driver_id`)  REFERENCES `users`(`id`)     ON DELETE RESTRICT,
  CONSTRAINT `fk_rides_vehicle`
    FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── bookings ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `bookings` (
  `id`                      INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `ride_id`                 INT UNSIGNED     NOT NULL,
  `passenger_id`            INT UNSIGNED     NOT NULL,
  `seats_requested`         TINYINT UNSIGNED NOT NULL,
  `price_per_seat_snapshot` DECIMAL(10,2)    NOT NULL,
  `total_price`             DECIMAL(10,2)    NOT NULL,
  `status`  ENUM('pending','confirmed','rejected','cancelled','completed')
            NOT NULL DEFAULT 'pending',
  `passenger_confirmed_at` DATETIME NULL DEFAULT NULL,
  `message` TEXT NULL DEFAULT NULL,
  `pickup_lat` DECIMAL(10,7) NULL DEFAULT NULL,
  `pickup_lng` DECIMAL(10,7) NULL DEFAULT NULL,
  `pickup_maps_url` VARCHAR(500) NULL DEFAULT NULL,
  `pickup_address` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_passenger` (`passenger_id`),
  KEY `idx_ride`      (`ride_id`),
  KEY `idx_status`    (`status`),
  CONSTRAINT `chk_bookings_pickup_lat` CHECK (`pickup_lat` IS NULL OR (`pickup_lat` >= -90 AND `pickup_lat` <= 90)),
  CONSTRAINT `chk_bookings_pickup_lng` CHECK (`pickup_lng` IS NULL OR (`pickup_lng` >= -180 AND `pickup_lng` <= 180)),
  CONSTRAINT `fk_bookings_ride`
    FOREIGN KEY (`ride_id`)      REFERENCES `rides`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_bookings_passenger`
    FOREIGN KEY (`passenger_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── contact_messages ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(120) NOT NULL,
  `email`      VARCHAR(255) NOT NULL,
  `subject`    VARCHAR(255)     NULL DEFAULT NULL,
  `message`    TEXT         NOT NULL,
  `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── activity_logs ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id`    INT UNSIGNED        NULL DEFAULT NULL,
  `actor_role`  ENUM('passenger','driver','admin','system') NOT NULL,
  `action`      VARCHAR(60)     NOT NULL,
  `entity_type` VARCHAR(30)     NOT NULL,
  `entity_id`   INT UNSIGNED        NULL DEFAULT NULL,
  `description` VARCHAR(255)    NOT NULL,
  `created_at`  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_logs_created` (`created_at`),
  INDEX `idx_logs_actor`   (`actor_id`),
  INDEX `idx_logs_action`  (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── driver_reviews ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `driver_reviews` (
  `id`           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `booking_id`   INT UNSIGNED     NOT NULL,
  `ride_id`      INT UNSIGNED     NOT NULL,
  `driver_id`    INT UNSIGNED     NOT NULL,
  `passenger_id` INT UNSIGNED     NOT NULL,
  `rating`       TINYINT UNSIGNED NOT NULL,
  `review_text`  TEXT                 NULL DEFAULT NULL,
  `created_at`   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_booking_review` (`booking_id`),
  KEY `idx_driver_rating` (`driver_id`),
  CONSTRAINT `fk_reviews_booking`   FOREIGN KEY (`booking_id`)   REFERENCES `bookings`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_ride`      FOREIGN KEY (`ride_id`)      REFERENCES `rides`(`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_driver`    FOREIGN KEY (`driver_id`)    REFERENCES `users`(`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_passenger` FOREIGN KEY (`passenger_id`) REFERENCES `users`(`id`)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
