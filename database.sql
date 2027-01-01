-- Mechavision Dental — database (InfinityFree + XAMPP compatible)
-- InfinityFree: create the database in the control panel, select it in phpMyAdmin,
-- import this file and choose file character set: utf8mb4 (protects Kurdish/Arabic).
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET CHARACTER SET utf8mb4;
SET collation_connection = 'utf8mb4_unicode_ci';
SET SESSION sql_mode = '';
SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = '+03:00';

CREATE TABLE IF NOT EXISTS clinics (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, phone VARCHAR(40) DEFAULT '', address VARCHAR(200) DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  status ENUM('active','suspended','archived') NOT NULL DEFAULT 'active',
  package_id INT UNSIGNED NULL,
  package_status ENUM('active','trial') NOT NULL DEFAULT 'active',
  package_start DATE NULL, package_end DATE NULL,
  notes VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Packages (پاکێج) sold to clinics; managed in Super Admin
CREATE TABLE IF NOT EXISTS packages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_ku VARCHAR(120) NOT NULL DEFAULT '', name_ar VARCHAR(120) NOT NULL DEFAULT '',
  name_en VARCHAR(120) NOT NULL DEFAULT '',
  price DECIMAL(14,2) NOT NULL DEFAULT 0,
  duration_months INT NOT NULL DEFAULT 1,
  max_users INT NOT NULL DEFAULT 0, max_doctors INT NOT NULL DEFAULT 0,
  feat_telegram TINYINT(1) NOT NULL DEFAULT 1,
  feat_booking TINYINT(1) NOT NULL DEFAULT 1,
  feat_inventory TINYINT(1) NOT NULL DEFAULT 1,
  feat_prescriptions TINYINT(1) NOT NULL DEFAULT 1,
  feat_reports TINYINT(1) NOT NULL DEFAULT 1,
  feat_multi_clinic TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1, sort INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  role ENUM('superadmin','owner','doctor','secretary') NOT NULL DEFAULT 'secretary',
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login TIMESTAMP NULL, login_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS doctors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, specialty VARCHAR(120) DEFAULT '',
  phone VARCHAR(40) DEFAULT '', email VARCHAR(120) DEFAULT '',
  working_hours VARCHAR(80) DEFAULT '', active TINYINT(1) NOT NULL DEFAULT 1,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, phone VARCHAR(40) DEFAULT '', email VARCHAR(120) DEFAULT '',
  age INT NULL, gender VARCHAR(10) DEFAULT '', address VARCHAR(200) DEFAULT '',
  allergies VARCHAR(200) DEFAULT '', medical_notes TEXT,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_name (name), INDEX idx_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, description VARCHAR(255) DEFAULT '',
  price DECIMAL(14,2) NOT NULL DEFAULT 0, duration_min INT NOT NULL DEFAULT 30,
  active TINYINT(1) NOT NULL DEFAULT 1, clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL, doctor_id INT UNSIGNED NULL, service_id INT UNSIGNED NULL,
  appt_date DATE NOT NULL, appt_time TIME NOT NULL,
  status ENUM('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  notes VARCHAR(255) DEFAULT '', clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  plan_id INT UNSIGNED NULL, plan_session INT NULL,
  source VARCHAR(20) NOT NULL DEFAULT 'clinic',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_date (appt_date), INDEX idx_status (status),
  CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL,
  CONSTRAINT fk_appt_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS treatments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL, doctor_id INT UNSIGNED NULL, service_id INT UNSIGNED NULL,
  tooth_number INT NULL, description VARCHAR(255) DEFAULT '',
  price DECIMAL(14,2) NOT NULL DEFAULT 0, clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tr_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_tr_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL,
  CONSTRAINT fk_tr_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL, amount DECIMAL(14,2) NOT NULL,
  method ENUM('cash','card','transfer') NOT NULL DEFAULT 'cash', notes VARCHAR(255) DEFAULT '',
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1, plan_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pay_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tooth_chart (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL, tooth_number INT NOT NULL,
  status ENUM('healthy','caries','filled','crown','root_canal','implant','extracted','missing') NOT NULL DEFAULT 'healthy',
  note VARCHAR(255) DEFAULT '', clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_patient_tooth (patient_id, tooth_number),
  CONSTRAINT fk_tooth_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  skey VARCHAR(80) PRIMARY KEY, svalue TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL, clinic_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL, details VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_clinic_time (clinic_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS telegram_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chat_id VARCHAR(40) DEFAULT '', message TEXT,
  status ENUM('sent','pending','failed') NOT NULL DEFAULT 'pending',
  appointment_id INT UNSIGNED NULL,
  clinic_id INT UNSIGNED NOT NULL DEFAULT 1,
  event VARCHAR(40) NOT NULL DEFAULT '',
  sent_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_status_clinic (status, clinic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Multi-tenant single bot: each clinic/user links its own Telegram chat.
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

-- Basic per-IP rate limiting for api-bot.php (Python Telegram bot)
CREATE TABLE IF NOT EXISTS bot_api_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip_time (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL, ip VARCHAR(45) DEFAULT '', success TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_time (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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


-- Default owner account: username "admin". The password is NOT stored anywhere in
-- this repository; it is given to the owner privately and must be changed at first login.
INSERT IGNORE INTO clinics (id, name) VALUES (1, 'Mechavision Dental');
-- Example packages (edit in Super Admin → Packages). Prices are examples in IQD/month.
INSERT IGNORE INTO packages (id, name_ku, name_ar, name_en, price, duration_months, max_users, max_doctors,
  feat_telegram, feat_booking, feat_inventory, feat_prescriptions, feat_reports, feat_multi_clinic, sort) VALUES
(1,'بنەڕەتی','الأساسية','Basic',50000,1,3,2,0,0,0,0,1,0,1),
(2,'پرۆ','الاحترافية','Pro',100000,1,10,5,1,1,1,1,1,0,2),
(3,'پریمیۆم','المميزة','Premium',200000,1,0,0,1,1,1,1,1,1,3);
-- SUPER ADMIN: after first login, promote your own account in phpMyAdmin:
-- UPDATE users SET role='superadmin' WHERE username='admin';
INSERT IGNORE INTO users (username, password_hash, full_name, role, must_change_password)
VALUES ('admin', '$2y$10$Xv93CNTA1RD7qKHmFhSkDOL3D/oygJ4K6jU/CyxlkYrjWEjWv7is2', 'Clinic Owner', 'owner', 1);

INSERT IGNORE INTO settings (skey, svalue) VALUES
('clinic_name','Mechavision Dental'), ('clinic_phone',''), ('currency','IQD'),
('working_hours','09:00–17:00'), ('telegram_bot_token',''), ('telegram_chat_id',''),
('tg_notify_appointment','1'), ('tg_notify_approval','1'), ('tg_notify_patient','1'),
('tg_notify_payment','1'), ('tg_notify_receipt','1'),
('booking_enabled','1'), ('slot_minutes','30'),
('reminder_enabled','1'), ('reminder_hour','18'),
('tg_notify_booking','1'), ('tg_notify_reminder','1'),
('tg_notify_inventory','1'), ('tg_notify_reschedule','1'),
('bot_api_key',''), ('bot_last_ping',''), ('telegram_bot_username','');

-- Demo data (deletable from the panel)
INSERT INTO doctors (name, specialty, phone, working_hours) VALUES
('Dr. Demo One','General Dentistry','0750 000 0001','09:00–17:00'),
('Dr. Demo Two','Orthodontics','0750 000 0002','10:00–18:00');
INSERT INTO services (name, description, price, duration_min) VALUES
('Checkup','General examination',25000,30), ('Cleaning','Teeth cleaning & polish',50000,45),
('Filling','Composite filling',75000,45), ('Extraction','Tooth extraction',60000,30),
('Root Canal','Endodontic treatment',150000,60), ('Crown','Porcelain crown',250000,60),
('Implant','Dental implant',900000,90), ('Whitening','Teeth whitening',200000,60);
INSERT INTO patients (name, phone, age, gender, address) VALUES
('Demo Patient A','0750 111 1111',28,'male','Erbil'),
('Demo Patient B','0750 222 2222',34,'female','Erbil'),
('Demo Patient C','0750 333 3333',19,'male','Soran');
INSERT INTO appointments (patient_id, doctor_id, service_id, appt_date, appt_time, status) VALUES
(1,1,2,CURDATE(),'10:00','approved'), (2,1,3,CURDATE(),'11:30','pending'),
(3,2,1,DATE_ADD(CURDATE(),INTERVAL 1 DAY),'09:30','pending');
INSERT INTO treatments (patient_id, doctor_id, service_id, tooth_number, price) VALUES (1,1,2,NULL,50000),(2,1,3,15,75000);
INSERT INTO payments (patient_id, amount, method) VALUES (1,50000,'cash'),(2,40000,'cash');
INSERT INTO tooth_chart (patient_id, tooth_number, status) VALUES (2,15,'caries'),(2,16,'filled'),(1,30,'crown');

INSERT INTO inventory_items (clinic_id, name, unit, quantity, min_level) VALUES
(1,'Composite A2','syringe',12,3),(1,'Anesthetic carpules','pcs',40,10),(1,'Gloves (box)','box',2,5);

SET FOREIGN_KEY_CHECKS = 1;
