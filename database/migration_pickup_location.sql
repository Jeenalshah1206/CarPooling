-- ============================================================
-- Migration: Exact Pickup Location Sharing on bookings
-- Run: mysql -u root -p Carpooling < database/migration_pickup_location.sql
-- ============================================================

ALTER TABLE bookings
  ADD COLUMN pickup_lat DECIMAL(10,7) NULL,
  ADD COLUMN pickup_lng DECIMAL(10,7) NULL,
  ADD COLUMN pickup_maps_url VARCHAR(500) NULL,
  ADD COLUMN pickup_address VARCHAR(255) NULL,
  ADD CONSTRAINT chk_bookings_pickup_lat CHECK (pickup_lat IS NULL OR (pickup_lat >= -90 AND pickup_lat <= 90)),
  ADD CONSTRAINT chk_bookings_pickup_lng CHECK (pickup_lng IS NULL OR (pickup_lng >= -180 AND pickup_lng <= 180));
