-- ============================================================================
-- BloodConnect - Bouira | Mohamed Boudiaf Hospital (Bouira, Algeria)
-- Complete MySQL / MariaDB Schema & Demonstration Seed Script
-- Compatible with XAMPP (MariaDB 10.4+ / MySQL 8.0+)
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+01:00";
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `bloodconnect_bouira`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `bloodconnect_bouira`;

-- Drop tables in reverse dependency order for clean re-import
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `donations`;
DROP TABLE IF EXISTS `appointments`;
DROP TABLE IF EXISTS `blood_requests`;
DROP TABLE IF EXISTS `blood_stock_movements`;
DROP TABLE IF EXISTS `blood_stock`;
DROP TABLE IF EXISTS `donors`;
DROP TABLE IF EXISTS `administrators`;
DROP TABLE IF EXISTS `blood_groups`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. users: Unified authentication & role table
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('donor', 'staff', 'admin', 'super_admin') NOT NULL DEFAULT 'donor',
  `full_name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `preferred_lang` ENUM('ar', 'fr') NOT NULL DEFAULT 'fr',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. blood_groups: Reference table for ABO/Rh blood types
-- ----------------------------------------------------------------------------
CREATE TABLE `blood_groups` (
  `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(5) NOT NULL,
  `label_fr` VARCHAR(50) NOT NULL,
  `label_ar` VARCHAR(50) NOT NULL,
  `can_donate_to` VARCHAR(80) NOT NULL,
  `can_receive_from` VARCHAR(80) NOT NULL,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blood_groups_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. administrators: Hospital staff & admin profiles + granular permissions
-- ----------------------------------------------------------------------------
CREATE TABLE `administrators` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `employee_code` VARCHAR(32) NOT NULL,
  `department` VARCHAR(120) NOT NULL DEFAULT 'Centre de Transfusion Sanguine (CTS)',
  `job_title_fr` VARCHAR(120) NOT NULL,
  `job_title_ar` VARCHAR(120) NOT NULL,
  `staff_role` ENUM('super_admin', 'blood_bank_manager', 'medical_staff', 'reception_staff') NOT NULL DEFAULT 'medical_staff',
  `can_manage_stock` TINYINT(1) NOT NULL DEFAULT 0,
  `can_review_requests` TINYINT(1) NOT NULL DEFAULT 0,
  `can_manage_appointments` TINYINT(1) NOT NULL DEFAULT 0,
  `can_assess_donors` TINYINT(1) NOT NULL DEFAULT 0,
  `can_manage_staff` TINYINT(1) NOT NULL DEFAULT 0,
  `can_export_reports` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admin_user` (`user_id`),
  UNIQUE KEY `uq_admin_employee_code` (`employee_code`),
  CONSTRAINT `fk_admin_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. donors: Registered blood donors (medical eligibility assessed by staff only)
-- ----------------------------------------------------------------------------
CREATE TABLE `donors` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `donor_reference` VARCHAR(32) NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `date_of_birth` DATE NOT NULL,
  `gender` ENUM('male', 'female') NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `blood_group_id` TINYINT UNSIGNED NOT NULL,
  `wilaya_code` VARCHAR(4) NOT NULL DEFAULT '10',
  `wilaya` VARCHAR(100) NOT NULL DEFAULT 'Bouira',
  `municipality` VARCHAR(120) NOT NULL,
  `address` VARCHAR(255) NOT NULL,
  `previous_donation_date` DATE DEFAULT NULL,
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `medical_eligibility_status` ENUM('pending_staff_assessment', 'cleared_by_staff', 'temporarily_deferred', 'permanently_deferred') NOT NULL DEFAULT 'pending_staff_assessment',
  `medical_assessment_notes` TEXT DEFAULT NULL,
  `assessed_by_admin_id` INT UNSIGNED DEFAULT NULL,
  `assessed_at` DATETIME DEFAULT NULL,
  `privacy_consent` TINYINT(1) NOT NULL DEFAULT 0,
  `privacy_consent_at` DATETIME DEFAULT NULL,
  `total_donations` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_demo_data` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_donors_user` (`user_id`),
  UNIQUE KEY `uq_donors_ref` (`donor_reference`),
  UNIQUE KEY `uq_donors_phone` (`phone`),
  UNIQUE KEY `uq_donors_email` (`email`),
  KEY `idx_donors_search` (`blood_group_id`, `wilaya_code`, `is_available`, `medical_eligibility_status`),
  KEY `idx_donors_municipality` (`municipality`),
  CONSTRAINT `fk_donor_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_donor_blood_group` FOREIGN KEY (`blood_group_id`) REFERENCES `blood_groups` (`id`),
  CONSTRAINT `fk_donor_assessed_by` FOREIGN KEY (`assessed_by_admin_id`) REFERENCES `administrators` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_donor_consent` CHECK (`privacy_consent` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. blood_stock: Current blood inventory per blood group
-- ----------------------------------------------------------------------------
CREATE TABLE `blood_stock` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `blood_group_id` TINYINT UNSIGNED NOT NULL,
  `units_available` INT UNSIGNED NOT NULL DEFAULT 0,
  `target_capacity` INT UNSIGNED NOT NULL DEFAULT 50,
  `low_stock_threshold` INT UNSIGNED NOT NULL DEFAULT 15,
  `critical_threshold` INT UNSIGNED NOT NULL DEFAULT 7,
  `data_source` ENUM('demonstration', 'verified_hospital') NOT NULL DEFAULT 'demonstration',
  `is_demo_data` TINYINT(1) NOT NULL DEFAULT 1,
  `last_updated_by` INT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stock_blood_group` (`blood_group_id`),
  CONSTRAINT `fk_stock_blood_group` FOREIGN KEY (`blood_group_id`) REFERENCES `blood_groups` (`id`),
  CONSTRAINT `fk_stock_updated_by` FOREIGN KEY (`last_updated_by`) REFERENCES `administrators` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_stock_capacity` CHECK (`target_capacity` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. blood_stock_movements: Immutable audit trail of all stock changes
-- ----------------------------------------------------------------------------
CREATE TABLE `blood_stock_movements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `blood_group_id` TINYINT UNSIGNED NOT NULL,
  `movement_type` ENUM('addition', 'deduction', 'adjustment', 'expiry_removal', 'verification_sync') NOT NULL,
  `units_delta` INT NOT NULL,
  `units_before` INT UNSIGNED NOT NULL,
  `units_after` INT UNSIGNED NOT NULL,
  `reference_type` ENUM('manual_stock_update', 'donation', 'blood_request', 'inventory_audit') NOT NULL DEFAULT 'manual_stock_update',
  `reference_id` INT UNSIGNED DEFAULT NULL,
  `reason` VARCHAR(255) NOT NULL,
  `performed_by_admin_id` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_movements_group_date` (`blood_group_id`, `created_at`),
  CONSTRAINT `fk_movement_blood_group` FOREIGN KEY (`blood_group_id`) REFERENCES `blood_groups` (`id`),
  CONSTRAINT `fk_movement_admin` FOREIGN KEY (`performed_by_admin_id`) REFERENCES `administrators` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. blood_requests: Hospital & patient blood requests requiring staff review
-- ----------------------------------------------------------------------------
CREATE TABLE `blood_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_reference` VARCHAR(32) NOT NULL,
  `patient_reference` VARCHAR(64) NOT NULL,
  `blood_group_id` TINYINT UNSIGNED NOT NULL,
  `units_requested` TINYINT UNSIGNED NOT NULL,
  `units_approved` TINYINT UNSIGNED DEFAULT NULL,
  `department` VARCHAR(100) NOT NULL,
  `urgency` ENUM('routine', 'urgent', 'critical') NOT NULL DEFAULT 'urgent',
  `needed_date` DATE NOT NULL,
  `contact_name` VARCHAR(120) NOT NULL,
  `contact_phone` VARCHAR(30) NOT NULL,
  `extra_info` TEXT DEFAULT NULL,
  `status` ENUM('Pending', 'Under Review', 'Approved', 'Rejected', 'Completed') NOT NULL DEFAULT 'Pending',
  `staff_notes` TEXT DEFAULT NULL,
  `submitted_by_user_id` INT UNSIGNED DEFAULT NULL,
  `reviewed_by_admin_id` INT UNSIGNED DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `is_demo_data` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_request_ref` (`request_reference`),
  KEY `idx_requests_status_urgency` (`status`, `urgency`, `needed_date`),
  KEY `idx_requests_blood_group` (`blood_group_id`),
  CONSTRAINT `fk_request_blood_group` FOREIGN KEY (`blood_group_id`) REFERENCES `blood_groups` (`id`),
  CONSTRAINT `fk_request_user` FOREIGN KEY (`submitted_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_request_admin` FOREIGN KEY (`reviewed_by_admin_id`) REFERENCES `administrators` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_units_requested` CHECK (`units_requested` BETWEEN 1 AND 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. appointments: Donor appointment bookings with slot capacity & staff approval
-- ----------------------------------------------------------------------------
CREATE TABLE `appointments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appointment_reference` VARCHAR(32) NOT NULL,
  `donor_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `visitor_name` VARCHAR(150) NOT NULL,
  `visitor_phone` VARCHAR(30) NOT NULL,
  `visitor_email` VARCHAR(190) DEFAULT NULL,
  `blood_group_id` TINYINT UNSIGNED DEFAULT NULL,
  `appointment_date` DATE NOT NULL,
  `time_slot` VARCHAR(20) NOT NULL,
  `status` ENUM('Pending', 'Confirmed', 'Cancelled', 'Completed') NOT NULL DEFAULT 'Pending',
  `notes` TEXT DEFAULT NULL,
  `admin_notes` TEXT DEFAULT NULL,
  `managed_by_admin_id` INT UNSIGNED DEFAULT NULL,
  `is_demo_data` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appointment_ref` (`appointment_reference`),
  KEY `idx_appointments_slot` (`appointment_date`, `time_slot`, `status`),
  KEY `idx_appointments_phone` (`visitor_phone`, `status`),
  CONSTRAINT `fk_appointment_donor` FOREIGN KEY (`donor_id`) REFERENCES `donors` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_appointment_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_appointment_blood_group` FOREIGN KEY (`blood_group_id`) REFERENCES `blood_groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_appointment_admin` FOREIGN KEY (`managed_by_admin_id`) REFERENCES `administrators` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. donations: Verified donation history records recorded by authorized staff
-- ----------------------------------------------------------------------------
CREATE TABLE `donations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `donation_reference` VARCHAR(32) NOT NULL,
  `donor_id` INT UNSIGNED NOT NULL,
  `appointment_id` INT UNSIGNED DEFAULT NULL,
  `blood_group_id` TINYINT UNSIGNED NOT NULL,
  `donation_date` DATE NOT NULL,
  `volume_ml` SMALLINT UNSIGNED NOT NULL DEFAULT 450,
  `units_collected` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `status` ENUM('Recorded', 'Screened', 'Cleared & Stocked', 'Deferred') NOT NULL DEFAULT 'Cleared & Stocked',
  `department` VARCHAR(120) NOT NULL DEFAULT 'Centre de Transfusion Sanguine (CTS)',
  `recorded_by_admin_id` INT UNSIGNED NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `is_demo_data` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_donation_ref` (`donation_reference`),
  KEY `idx_donations_donor_date` (`donor_id`, `donation_date`),
  KEY `idx_donations_date` (`donation_date`),
  CONSTRAINT `fk_donation_donor` FOREIGN KEY (`donor_id`) REFERENCES `donors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_donation_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_donation_blood_group` FOREIGN KEY (`blood_group_id`) REFERENCES `blood_groups` (`id`),
  CONSTRAINT `fk_donation_admin` FOREIGN KEY (`recorded_by_admin_id`) REFERENCES `administrators` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. activity_logs: Security & operational audit trail
-- ----------------------------------------------------------------------------
CREATE TABLE `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `actor_role` VARCHAR(40) NOT NULL DEFAULT 'system',
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(60) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(500) NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_created` (`created_at`),
  KEY `idx_logs_action` (`action`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA (CLEARLY MARKED AS DEMONSTRATION DATA WHERE APPLICABLE)
-- ============================================================================

INSERT INTO `blood_groups` (`id`, `code`, `label_fr`, `label_ar`, `can_donate_to`, `can_receive_from`, `sort_order`) VALUES
(1, 'A+',  'Groupe A Positif',   'فصيلة A موجب',  'A+, AB+',                'A+, A-, O+, O-',         1),
(2, 'A-',  'Groupe A Négatif',   'فصيلة A سالب',  'A+, A-, AB+, AB-',       'A-, O-',                 2),
(3, 'B+',  'Groupe B Positif',   'فصيلة B موجب',  'B+, AB+',                'B+, B-, O+, O-',         3),
(4, 'B-',  'Groupe B Négatif',   'فصيلة B سالب',  'B+, B-, AB+, AB-',       'B-, O-',                 4),
(5, 'AB+', 'Groupe AB Positif',  'فصيلة AB موجب', 'AB+',                    'Tous / الكل',            5),
(6, 'AB-', 'Groupe AB Négatif',  'فصيلة AB سالب', 'AB+, AB-',               'A-, B-, AB-, O-',        6),
(7, 'O+',  'Groupe O Positif',   'فصيلة O موجب',  'O+, A+, B+, AB+',        'O+, O-',                 7),
(8, 'O-',  'Groupe O Négatif',   'فصيلة O سالب',  'Tous / الكل (Donneur univ.)', 'O-',                 8);

-- Demo Accounts:
-- 1) Super Admin: admin@hopital-bouira.dz / Admin@Bouira2026!
-- 2) Medical Staff: cts.staff@hopital-bouira.dz / Staff@Bouira2026!
-- 3) Demo Donor 1: karim.donor@example.dz / Donor@Bouira2026!
-- 4) Demo Donor 2: amina.donor@example.dz / Donor@Bouira2026!
-- 5) Demo Donor 3: yacine.donor@example.dz / Donor@Bouira2026!

INSERT INTO `users` (`id`, `email`, `password_hash`, `role`, `full_name`, `phone`, `preferred_lang`, `is_active`) VALUES
(1, 'admin@hopital-bouira.dz',     '$2y$12$6aAonmeNkJ3K9jlzybs8vuGBbhXAxXFfSeogHhAOyl1m3Wl/rOH4S', 'super_admin', 'Dr. Nabil Mansouri',    '026940100', 'fr', 1),
(2, 'cts.staff@hopital-bouira.dz', '$2y$12$YYbjwIXs0VREAqqBm3JyR.HfuVq8DSDoZ9qWLY5q.x.pHMDURGkta', 'staff',       'Dr. Samira Benali',     '026940105', 'ar', 1),
(3, 'karim.donor@example.dz',      '$2y$12$/xPscbBV5Uqqr1gTKXIjbOI1rLYEAQ2s2o19bqexpmYyo0WVcrfKK', 'donor',       'Karim Boudjemaa',       '0551234567', 'fr', 1),
(4, 'amina.donor@example.dz',      '$2y$12$/xPscbBV5Uqqr1gTKXIjbOI1rLYEAQ2s2o19bqexpmYyo0WVcrfKK', 'donor',       'Amina Haddad',          '0662345678', 'ar', 1),
(5, 'yacine.donor@example.dz',     '$2y$12$/xPscbBV5Uqqr1gTKXIjbOI1rLYEAQ2s2o19bqexpmYyo0WVcrfKK', 'donor',       'Yacine Ait Ouaret',     '0773456789', 'fr', 1);

INSERT INTO `administrators` (`id`, `user_id`, `employee_code`, `department`, `job_title_fr`, `job_title_ar`, `staff_role`, `can_manage_stock`, `can_review_requests`, `can_manage_appointments`, `can_assess_donors`, `can_manage_staff`, `can_export_reports`) VALUES
(1, 1, 'EMP-CTS-001', 'Centre de Transfusion Sanguine (CTS)', 'Chef de Service CTS / Administrateur', 'رئيس مصلحة مركز حقن الدم / مدير النظام', 'super_admin', 1, 1, 1, 1, 1, 1),
(2, 2, 'EMP-CTS-002', 'Centre de Transfusion Sanguine (CTS)', 'Médecin Hémobiologiste', 'طبيبة مختصة في أمراض الدم', 'medical_staff', 1, 1, 1, 1, 0, 1);

INSERT INTO `donors` (`id`, `user_id`, `donor_reference`, `full_name`, `date_of_birth`, `gender`, `phone`, `email`, `blood_group_id`, `wilaya_code`, `wilaya`, `municipality`, `address`, `previous_donation_date`, `is_available`, `medical_eligibility_status`, `medical_assessment_notes`, `assessed_by_admin_id`, `assessed_at`, `privacy_consent`, `privacy_consent_at`, `total_donations`, `is_demo_data`) VALUES
(1, 3, 'BLD-BR-2026-0001', 'Karim Boudjemaa',   '1992-05-14', 'male',   '0551234567', 'karim.donor@example.dz',  8, '10', 'Bouira', 'Bouira',         'Cité 11 Décembre, Bouira',         '2026-06-15', 1, 'cleared_by_staff',         'Évaluation médicale validée au CTS (donneur régulier - démonstration).', 2, '2026-06-15 09:30:00', 1, '2026-01-10 10:00:00', 2, 1),
(2, 4, 'BLD-BR-2026-0002', 'Amina Haddad',      '1996-11-22', 'female', '0662345678', 'amina.donor@example.dz',  1, '10', 'Bouira', 'Lakhdaria',      'Quartier Centre, Lakhdaria',       '2026-08-03', 1, 'cleared_by_staff',         'Aptitude validée lors du dernier don (démonstration).', 2, '2026-08-03 10:15:00', 1, '2026-02-05 11:20:00', 1, 1),
(3, 5, 'BLD-BR-2026-0003', 'Yacine Ait Ouaret', '1989-02-09', 'male',   '0773456789', 'yacine.donor@example.dz', 7, '10', 'Bouira', 'Sour El Ghozlane','Rue de la Gare, Sour El Ghozlane', NULL,         1, 'pending_staff_assessment', 'En attente de bilan pré-don au CTS.', NULL, NULL, 1, '2026-11-20 14:00:00', 0, 1);

-- Demonstration stock records (explicitly marked data_source='demonstration', is_demo_data=1)
INSERT INTO `blood_stock` (`blood_group_id`, `units_available`, `target_capacity`, `low_stock_threshold`, `critical_threshold`, `data_source`, `is_demo_data`, `last_updated_by`, `notes`) VALUES
(1, 34, 50, 15, 7, 'demonstration', 1, 1, 'Données de démonstration initiales - à remplacer par l''inventaire vérifié du CTS'),
(2, 6,  30, 12, 6, 'demonstration', 1, 1, 'Données de démonstration initiales (seuil critique simulé)'),
(3, 22, 40, 14, 7, 'demonstration', 1, 1, 'Données de démonstration initiales'),
(4, 9,  25, 10, 5, 'demonstration', 1, 1, 'Données de démonstration initiales (stock bas simulé)'),
(5, 18, 25, 10, 5, 'demonstration', 1, 1, 'Données de démonstration initiales'),
(6, 5,  20, 8,  4, 'demonstration', 1, 1, 'Données de démonstration initiales'),
(7, 38, 60, 18, 8, 'demonstration', 1, 1, 'Données de démonstration initiales'),
(8, 4,  35, 15, 7, 'demonstration', 1, 1, 'Données de démonstration initiales (urgence O- simulée)');

INSERT INTO `blood_stock_movements` (`blood_group_id`, `movement_type`, `units_delta`, `units_before`, `units_after`, `reference_type`, `reason`, `performed_by_admin_id`) VALUES
(1, 'adjustment', 34, 0, 34, 'inventory_audit', 'Initialisation de démonstration (A+)', 1),
(2, 'adjustment', 6,  0, 6,  'inventory_audit', 'Initialisation de démonstration (A-)', 1),
(3, 'adjustment', 22, 0, 22, 'inventory_audit', 'Initialisation de démonstration (B+)', 1),
(4, 'adjustment', 9,  0, 9,  'inventory_audit', 'Initialisation de démonstration (B-)', 1),
(5, 'adjustment', 18, 0, 18, 'inventory_audit', 'Initialisation de démonstration (AB+)', 1),
(6, 'adjustment', 5,  0, 5,  'inventory_audit', 'Initialisation de démonstration (AB-)', 1),
(7, 'adjustment', 38, 0, 38, 'inventory_audit', 'Initialisation de démonstration (O+)', 1),
(8, 'adjustment', 4,  0, 4,  'inventory_audit', 'Initialisation de démonstration (O-)', 1);

INSERT INTO `blood_requests` (`request_reference`, `patient_reference`, `blood_group_id`, `units_requested`, `units_approved`, `department`, `urgency`, `needed_date`, `contact_name`, `contact_phone`, `extra_info`, `status`, `staff_notes`, `reviewed_by_admin_id`, `reviewed_at`, `is_demo_data`) VALUES
('REQ-BR-2026-0001', 'PAT-URG-2611', 8, 2, NULL, 'Urgences Médico-Chirurgicales', 'critical', '2026-12-03', 'Dr. Khelifi (Garde UMC)', '026940120', 'Besoin urgent pour prise en charge traumatologique (démonstration).', 'Under Review', 'Vérification de compatibilité croisée en cours.', 2, '2026-12-02 18:15:00', 1),
('REQ-BR-2026-0002', 'PAT-MAT-2604', 1, 2, 2,    'Gynécologie-Obstétrique',       'urgent',   '2026-12-03', 'Service Maternité',       '026940135', 'Préparation bloc obstétrical (démonstration).', 'Approved', '2 poches A+ réservées.', 2, '2026-12-02 16:40:00', 1),
('REQ-BR-2026-0003', 'PAT-CHI-2598', 3, 1, NULL, 'Chirurgie Générale',            'routine',  '2026-12-05', 'Infirmier Chef Bloc B',   '026940148', 'Intervention programmée (démonstration).', 'Pending', NULL, NULL, NULL, 1);

INSERT INTO `appointments` (`appointment_reference`, `donor_id`, `user_id`, `visitor_name`, `visitor_phone`, `visitor_email`, `blood_group_id`, `appointment_date`, `time_slot`, `status`, `notes`, `admin_notes`, `managed_by_admin_id`, `is_demo_data`) VALUES
('APT-BR-2026-0001', 1, 3, 'Karim Boudjemaa',   '0551234567', 'karim.donor@example.dz',  8, '2026-12-05', '09:30', 'Confirmed', 'Disponible le matin.', 'Confirmé par le secrétariat CTS.', 2, 1),
('APT-BR-2026-0002', 3, 5, 'Yacine Ait Ouaret', '0773456789', 'yacine.donor@example.dz', 7, '2026-12-06', '10:30', 'Pending',   'Premier don au CTS Mohamed Boudiaf.', NULL, NULL, 1);

INSERT INTO `donations` (`donation_reference`, `donor_id`, `appointment_id`, `blood_group_id`, `donation_date`, `volume_ml`, `units_collected`, `status`, `department`, `recorded_by_admin_id`, `notes`, `is_demo_data`) VALUES
('DON-BR-2026-0001', 1, NULL, 8, '2026-02-10', 450, 1, 'Cleared & Stocked', 'Centre de Transfusion Sanguine (CTS)', 2, 'Don complet sans incident (démonstration).', 1),
('DON-BR-2026-0002', 1, NULL, 8, '2026-06-15', 450, 1, 'Cleared & Stocked', 'Centre de Transfusion Sanguine (CTS)', 2, 'Don complet qualifié et mis en stock (démonstration).', 1),
('DON-BR-2026-0003', 2, NULL, 1, '2026-08-03', 450, 1, 'Cleared & Stocked', 'Collecte Mobile - Lakhdaria',          2, 'Collecte mobile validée (démonstration).', 1);

INSERT INTO `activity_logs` (`user_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `description`, `ip_address`) VALUES
(1, 'super_admin', 'SEED_INIT', 'system', NULL, 'Base de données BloodConnect - Bouira initialisée avec données de démonstration.', '127.0.0.1'),
(2, 'staff', 'DONATION_RECORDED', 'donations', 2, 'Don DON-BR-2026-0002 enregistré par Dr. Samira Benali (démonstration).', '127.0.0.1');
