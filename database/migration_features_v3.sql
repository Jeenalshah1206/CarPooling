-- ============================================================
-- RideShare — Features v3 Additive Migration
-- Adds passenger ride-completion confirmation and driver ratings/reviews.
-- Run: mysql -u root -p Carpooling < database/migration_features_v3.sql
-- ============================================================

SET NAMES utf8mb4;

-- 1. Track when passenger confirms a completed ride
ALTER TABLE `bookings`
  ADD COLUMN `passenger_confirmed_at` DATETIME NULL DEFAULT NULL AFTER `status`;

-- 2. Driver ratings & reviews (one per completed & confirmed booking)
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
