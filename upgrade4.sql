-- Mechavision Dental upgrade 4 — SUPER ADMIN + packages (additive, safe to re-run)
-- Import once on an existing v4 database. Fresh installs use database.sql instead.
-- InfinityFree: select your database in phpMyAdmin, import, file charset utf8mb4.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET CHARACTER SET utf8mb4;
SET collation_connection = 'utf8mb4_unicode_ci';
SET SESSION sql_mode = '';

-- 1) Super admin role (above owner). No password is created here.
ALTER TABLE users MODIFY role ENUM('superadmin','owner','doctor','secretary') NOT NULL DEFAULT 'secretary';
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login TIMESTAMP NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS login_count INT UNSIGNED NOT NULL DEFAULT 0;

-- >>> PROMOTE YOURSELF TO SUPER ADMIN <<<
-- After importing, run this ONE line in phpMyAdmin SQL tab, replacing 'admin'
-- with your own username. Only you can do this; nobody else becomes super admin.
-- UPDATE users SET role='superadmin' WHERE username='admin';

-- 2) Packages (پاکێج)
CREATE TABLE IF NOT EXISTS packages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_ku VARCHAR(120) NOT NULL DEFAULT '', name_ar VARCHAR(120) NOT NULL DEFAULT '',
  name_en VARCHAR(120) NOT NULL DEFAULT '',
  price DECIMAL(14,2) NOT NULL DEFAULT 0,
  duration_months INT NOT NULL DEFAULT 1,
  max_users INT NOT NULL DEFAULT 0,      -- 0 = unlimited
  max_doctors INT NOT NULL DEFAULT 0,    -- 0 = unlimited
  feat_telegram TINYINT(1) NOT NULL DEFAULT 1,
  feat_booking TINYINT(1) NOT NULL DEFAULT 1,
  feat_inventory TINYINT(1) NOT NULL DEFAULT 1,
  feat_prescriptions TINYINT(1) NOT NULL DEFAULT 1,
  feat_reports TINYINT(1) NOT NULL DEFAULT 1,
  feat_multi_clinic TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Example packages (edit prices in Super Admin → Packages)
INSERT IGNORE INTO packages (id, name_ku, name_ar, name_en, price, duration_months, max_users, max_doctors,
  feat_telegram, feat_booking, feat_inventory, feat_prescriptions, feat_reports, feat_multi_clinic, sort) VALUES
(1,'بنەڕەتی','الأساسية','Basic',   50000,1,3, 2, 0,0,0,0,1,0,1),
(2,'پرۆ','الاحترافية','Pro',       100000,1,10,5, 1,1,1,1,1,0,2),
(3,'پریمیۆم','المميزة','Premium',   200000,1,0, 0, 1,1,1,1,1,1,3);

-- 3) Clinic subscription + status
ALTER TABLE clinics ADD COLUMN IF NOT EXISTS status ENUM('active','suspended','archived') NOT NULL DEFAULT 'active';
ALTER TABLE clinics ADD COLUMN IF NOT EXISTS package_id INT UNSIGNED NULL;
ALTER TABLE clinics ADD COLUMN IF NOT EXISTS package_status ENUM('active','trial') NOT NULL DEFAULT 'active';
ALTER TABLE clinics ADD COLUMN IF NOT EXISTS package_start DATE NULL;
ALTER TABLE clinics ADD COLUMN IF NOT EXISTS package_end DATE NULL;
ALTER TABLE clinics ADD COLUMN IF NOT EXISTS notes VARCHAR(255) DEFAULT '';

-- Subscription history (assign / renew / extend audit trail)
CREATE TABLE IF NOT EXISTS subscription_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL, package_id INT UNSIGNED NULL,
  action VARCHAR(30) NOT NULL DEFAULT 'assign',
  start_date DATE NULL, end_date DATE NULL,
  price DECIMAL(14,2) NOT NULL DEFAULT 0,
  note VARCHAR(255) DEFAULT '', created_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_clinic (clinic_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4) Usage analytics: activity per clinic
ALTER TABLE activity_log ADD COLUMN IF NOT EXISTS clinic_id INT UNSIGNED NULL;
ALTER TABLE activity_log ADD INDEX IF NOT EXISTS idx_clinic_time (clinic_id, created_at);
