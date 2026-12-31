-- Mechavision Dental v2 upgrade (additive only, safe to run on existing DB)
-- Import in phpMyAdmin with file character set utf8mb4.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
INSERT IGNORE INTO settings (skey, svalue) VALUES
('tg_notify_appointment','1'), ('tg_notify_approval','1'), ('tg_notify_patient','1'),
('tg_notify_payment','1'), ('tg_notify_receipt','1');
