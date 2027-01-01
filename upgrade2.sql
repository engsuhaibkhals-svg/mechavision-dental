-- Mechavision Dental v3 upgrade (additive only — run ONCE on an existing v2 database)
-- phpMyAdmin: select your database, Import this file, file character set: utf8mb4.
-- InfinityFree compatible: no CREATE DATABASE / USE. Nothing is dropped or deleted.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET CHARACTER SET utf8mb4;
SET collation_connection = 'utf8mb4_unicode_ci';
SET SESSION sql_mode = '';
SET FOREIGN_KEY_CHECKS = 0;

-- Multi-clinic foundation
CREATE TABLE IF NOT EXISTS clinics (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, phone VARCHAR(40) DEFAULT '', address VARCHAR(200) DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO clinics (id, name) VALUES (1, 'Mechavision Dental');

ALTER TABLE users        ADD COLUMN clinic_id INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE doctors      ADD COLUMN clinic_id INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE doctors      ADD COLUMN commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0;
ALTER TABLE patients     ADD COLUMN clinic_id INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE services     ADD COLUMN clinic_id INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE appointments ADD COLUMN clinic_id INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE appointments ADD COLUMN plan_id INT UNSIGNED NULL;
ALTER TABLE appointments ADD COLUMN plan_session INT NULL;
ALTER TABLE appointments ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT 'clinic';
ALTER TABLE treatments   ADD COLUMN clinic_id INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE payments     ADD COLUMN clinic_id INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE payments     ADD COLUMN plan_id INT UNSIGNED NULL;
ALTER TABLE tooth_chart  ADD COLUMN clinic_id INT UNSIGNED NOT NULL DEFAULT 1;

-- Public booking anti-spam
CREATE TABLE IF NOT EXISTS booking_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) DEFAULT '', phone VARCHAR(40) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip_time (ip, created_at), INDEX idx_phone_time (phone, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Automatic reminders (one row per appointment/channel/day = no duplicates)
CREATE TABLE IF NOT EXISTS reminders_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  appointment_id INT UNSIGNED NOT NULL,
  channel VARCHAR(20) NOT NULL DEFAULT 'telegram',
  reminder_date DATE NOT NULL,
  whatsapp_link VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reminder (appointment_id, channel, reminder_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Patient uploads (X-ray images / PDFs)
CREATE TABLE IF NOT EXISTS patient_uploads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) DEFAULT '', stored_name VARCHAR(120) NOT NULL,
  mime VARCHAR(80) DEFAULT '', size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
  kind VARCHAR(20) NOT NULL DEFAULT 'image', uploaded_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_patient (patient_id),
  CONSTRAINT fk_up_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Treatment plans + sessions
CREATE TABLE IF NOT EXISTS treatment_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL, doctor_id INT UNSIGNED NULL,
  title VARCHAR(160) NOT NULL DEFAULT '',
  total_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_sessions INT NOT NULL DEFAULT 1,
  status ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active',
  notes VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_patient (patient_id),
  CONSTRAINT fk_plan_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_plan_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plan_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  plan_id INT UNSIGNED NOT NULL, session_no INT NOT NULL,
  title VARCHAR(160) DEFAULT '',
  status ENUM('pending','done') NOT NULL DEFAULT 'pending',
  appointment_id INT UNSIGNED NULL,
  done_at TIMESTAMP NULL,
  UNIQUE KEY uq_plan_session (plan_id, session_no),
  CONSTRAINT fk_ps_plan FOREIGN KEY (plan_id) REFERENCES treatment_plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inventory
CREATE TABLE IF NOT EXISTS inventory_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  name VARCHAR(140) NOT NULL, unit VARCHAR(30) DEFAULT 'pcs',
  quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
  min_level DECIMAL(12,2) NOT NULL DEFAULT 0,
  notes VARCHAR(255) DEFAULT '', active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_movements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  item_id INT UNSIGNED NOT NULL,
  type ENUM('in','out') NOT NULL, quantity DECIMAL(12,2) NOT NULL,
  note VARCHAR(255) DEFAULT '', user_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_item (item_id),
  CONSTRAINT fk_mv_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prescriptions
CREATE TABLE IF NOT EXISTS prescriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  patient_id INT UNSIGNED NOT NULL, doctor_id INT UNSIGNED NULL,
  diagnosis VARCHAR(255) DEFAULT '', notes VARCHAR(255) DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_patient (patient_id),
  CONSTRAINT fk_rx_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_rx_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prescription_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prescription_id INT UNSIGNED NOT NULL,
  medicine VARCHAR(160) NOT NULL, dosage VARCHAR(80) DEFAULT '',
  frequency VARCHAR(80) DEFAULT '', duration VARCHAR(80) DEFAULT '',
  notes VARCHAR(160) DEFAULT '',
  CONSTRAINT fk_rxi_rx FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v3 settings (cron_secret is generated by the system on first use, never shipped)
INSERT IGNORE INTO settings (skey, svalue) VALUES
('booking_enabled','1'), ('slot_minutes','30'),
('reminder_enabled','1'), ('reminder_hour','18'),
('tg_notify_booking','1'), ('tg_notify_reminder','1'),
('tg_notify_inventory','1'), ('tg_notify_reschedule','1');

-- Demo inventory (deletable from the panel)
INSERT INTO inventory_items (clinic_id, name, unit, quantity, min_level) VALUES
(1,'Composite A2','syringe',12,3),(1,'Anesthetic carpules','pcs',40,10),(1,'Gloves (box)','box',2,5);

SET FOREIGN_KEY_CHECKS = 1;
