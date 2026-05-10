-- ─────────────────────────────────────────────
--  database.sql  –  Arduino Distance Dashboard
--  Run once: mysql -u root -p < database.sql
-- ─────────────────────────────────────────────

CREATE DATABASE IF NOT EXISTS arduino_iot
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE arduino_iot;

-- Stores every distance reading from the ESP32
CREATE TABLE IF NOT EXISTS distance_readings (
  id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  device_id   VARCHAR(50)     NOT NULL DEFAULT 'esp32-01',
  distance_cm DECIMAL(7,2)    NOT NULL,               -- e.g. 123.45
  recorded_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_device   (device_id),
  INDEX idx_recorded (recorded_at DESC)
) ENGINE=InnoDB;

-- Optional: keep a registry of devices
CREATE TABLE IF NOT EXISTS devices (
  device_id   VARCHAR(50)     NOT NULL,
  label       VARCHAR(100)    DEFAULT NULL,            -- human-friendly name
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen   DATETIME        DEFAULT NULL,
  PRIMARY KEY (device_id)
) ENGINE=InnoDB;

-- Seed default device
INSERT IGNORE INTO devices (device_id, label)
VALUES ('esp32-01', 'ESP32 Ultrasonic Sensor #1');
