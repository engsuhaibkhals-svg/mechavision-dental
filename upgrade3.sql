-- Mechavision Dental upgrade 3 — Python Telegram bot API (additive only, safe to re-run)
-- Import once on an existing v3 database. Fresh installs use database.sql instead.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET CHARACTER SET utf8mb4;
SET collation_connection = 'utf8mb4_unicode_ci';
SET SESSION sql_mode = '';

-- telegram_log: link a queued notification to its appointment + clinic so the
-- Python bot can attach Approve/Reject buttons and stay clinic-scoped.
ALTER TABLE telegram_log ADD COLUMN IF NOT EXISTS appointment_id INT UNSIGNED NULL;
ALTER TABLE telegram_log ADD COLUMN IF NOT EXISTS clinic_id INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE telegram_log ADD COLUMN IF NOT EXISTS event VARCHAR(40) NOT NULL DEFAULT '';
ALTER TABLE telegram_log ADD COLUMN IF NOT EXISTS sent_at TIMESTAMP NULL;
ALTER TABLE telegram_log ADD INDEX IF NOT EXISTS idx_status_clinic (status, clinic_id);

-- Basic per-IP rate limiting for api-bot.php
CREATE TABLE IF NOT EXISTS bot_api_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip_time (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bot API settings. The API key itself is generated in Settings at runtime;
-- it is never shipped in any file.
INSERT IGNORE INTO settings (skey, svalue) VALUES
('bot_api_key',''), ('bot_last_ping','');

-- Multi-tenant single bot: each clinic/user links its own Telegram chat.
-- One chat belongs to exactly one clinic (UNIQUE chat_id); re-link replaces.
CREATE TABLE IF NOT EXISTS telegram_links (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  chat_id VARCHAR(40) NOT NULL UNIQUE,
  telegram_username VARCHAR(80) DEFAULT '',
  linked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  INDEX idx_clinic (clinic_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-time link codes generated in Settings (only the hash is stored).
CREATE TABLE IF NOT EXISTS telegram_link_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  code_hash CHAR(64) NOT NULL UNIQUE,
  expires_at TIMESTAMP NOT NULL,
  used_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_clinic (clinic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (skey, svalue) VALUES ('telegram_bot_username','');
