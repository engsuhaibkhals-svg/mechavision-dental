-- Mechavision Dental — database (InfinityFree + XAMPP compatible)
-- InfinityFree: create the database in the control panel, select it in phpMyAdmin,
-- import this file and choose file character set: utf8mb4 (protects Kurdish/Arabic).
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET CHARACTER SET utf8mb4;
SET collation_connection = 'utf8mb4_unicode_ci';
SET SESSION sql_mode = '';
SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = '+03:00';

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  role ENUM('owner','doctor','secretary') NOT NULL DEFAULT 'secretary',
  active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS doctors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, specialty VARCHAR(120) DEFAULT '',
  phone VARCHAR(40) DEFAULT '', email VARCHAR(120) DEFAULT '',
  working_hours VARCHAR(80) DEFAULT '', active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, phone VARCHAR(40) DEFAULT '', email VARCHAR(120) DEFAULT '',
  age INT NULL, gender VARCHAR(10) DEFAULT '', address VARCHAR(200) DEFAULT '',
  allergies VARCHAR(200) DEFAULT '', medical_notes TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_name (name), INDEX idx_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, description VARCHAR(255) DEFAULT '',
  price DECIMAL(14,2) NOT NULL DEFAULT 0, duration_min INT NOT NULL DEFAULT 30,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL, doctor_id INT UNSIGNED NULL, service_id INT UNSIGNED NULL,
  appt_date DATE NOT NULL, appt_time TIME NOT NULL,
  status ENUM('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  notes VARCHAR(255) DEFAULT '',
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
  price DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tr_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_tr_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL,
  CONSTRAINT fk_tr_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL, amount DECIMAL(14,2) NOT NULL,
  method ENUM('cash','card','transfer') NOT NULL DEFAULT 'cash', notes VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pay_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tooth_chart (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL, tooth_number INT NOT NULL,
  status ENUM('healthy','caries','filled','crown','root_canal','implant','extracted','missing') NOT NULL DEFAULT 'healthy',
  note VARCHAR(255) DEFAULT '', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_patient_tooth (patient_id, tooth_number),
  CONSTRAINT fk_tooth_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  skey VARCHAR(80) PRIMARY KEY, svalue TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL, action VARCHAR(80) NOT NULL, details VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS telegram_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chat_id VARCHAR(40) DEFAULT '', message TEXT,
  status ENUM('sent','pending','failed') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL, ip VARCHAR(45) DEFAULT '', success TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_time (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default owner account: username "admin". The password is NOT stored anywhere in
-- this repository; it is given to the owner privately and must be changed at first login.
INSERT IGNORE INTO users (username, password_hash, full_name, role, must_change_password)
VALUES ('admin', '$2y$10$Xv93CNTA1RD7qKHmFhSkDOL3D/oygJ4K6jU/CyxlkYrjWEjWv7is2', 'Clinic Owner', 'owner', 1);

INSERT IGNORE INTO settings (skey, svalue) VALUES
('clinic_name','Mechavision Dental'), ('clinic_phone',''), ('currency','IQD'),
('working_hours','09:00–17:00'), ('telegram_bot_token',''), ('telegram_chat_id',''),
('tg_notify_appointment','1'), ('tg_notify_approval','1'), ('tg_notify_patient','1'),
('tg_notify_payment','1'), ('tg_notify_receipt','1');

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

SET FOREIGN_KEY_CHECKS = 1;
