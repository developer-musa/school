-- ============================================================
-- School Management System - Full Database Backup
-- Generated On: 2026-10-29 05:51:49
-- School: Madina Public School
-- Database: school
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";


-- ------------------------------------------------------------
-- Table structure for table `admins`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `admins`;
CREATE TABLE `admins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL DEFAULT 'Administrator',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `admins`
INSERT INTO `admins` (`id`, `username`, `password_hash`, `full_name`, `created_at`) VALUES ('1', 'madina', '$2y$10$/ZWuc.nTrzIuy/CPCX8OsO//YvnU2LAMlj958ZiYLfehSmuGBfTpi', 'School Administrator', '2026-09-05 19:32:23');
INSERT INTO `admins` (`id`, `username`, `password_hash`, `full_name`, `created_at`) VALUES ('2', 'madinaa', '$2y$10$Hc9oGUHffNfKQjR04l0nDOFQtxNpg7/mn9NfRB48ZCkRWL2n6eGaW', 'Musa Khan', '2026-10-29 13:12:44');


-- ------------------------------------------------------------
-- Table structure for table `attendance`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `attendance`;
CREATE TABLE `attendance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `class` varchar(50) NOT NULL,
  `section` varchar(50) NOT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `status` enum('Present','Absent','Late','Leave') NOT NULL DEFAULT 'Present',
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_student_date` (`student_id`,`attendance_date`),
  KEY `fk_attendance_student` (`student_id`),
  KEY `idx_att_class_sec_date` (`class`,`section`,`attendance_date`),
  KEY `fk_att_teacher` (`teacher_id`),
  CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_attendance_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=50 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `attendance`
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('1', '1', '2026-10-24', 'Class 1', 'A', '1', 'Present', 'API save test', '2026-10-25 02:37:41', '2026-10-25 13:09:20');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('2', '3', '2026-10-24', 'Class 1', 'A', '1', 'Present', NULL, '2026-10-25 02:37:41', '2026-10-25 13:09:20');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('3', '4', '2026-10-24', 'Class 1', 'A', '1', 'Present', NULL, '2026-10-25 02:37:41', '2026-10-25 13:09:20');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('4', '15', '2026-10-24', 'Class 1', 'A', '1', 'Present', NULL, '2026-10-25 02:37:41', '2026-10-25 13:09:20');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('24', '1', '2026-10-25', 'Class 1', 'A', NULL, 'Present', NULL, '2026-10-25 13:15:31', '2026-10-25 13:15:38');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('25', '3', '2026-10-25', 'Class 1', 'A', NULL, 'Leave', NULL, '2026-10-25 13:15:31', '2026-10-25 13:15:38');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('26', '4', '2026-10-25', 'Class 1', 'A', NULL, 'Present', NULL, '2026-10-25 13:15:31', '2026-10-25 13:15:38');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('27', '15', '2026-10-25', 'Class 1', 'A', NULL, 'Absent', NULL, '2026-10-25 13:15:31', '2026-10-25 13:15:38');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('32', '5', '2026-10-25', 'Class 2', 'A', NULL, 'Present', NULL, '2026-10-25 13:16:56', '2026-10-25 13:18:39');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('33', '7', '2026-10-25', 'Class 2', 'A', NULL, 'Absent', NULL, '2026-10-25 13:16:56', '2026-10-25 13:18:39');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('34', '12', '2026-10-25', 'Class 2', 'A', NULL, 'Absent', NULL, '2026-10-25 13:16:56', '2026-10-25 13:18:39');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('44', '6', '2026-10-25', 'Class 1', 'B', NULL, 'Present', NULL, '2026-10-25 13:19:41', '2026-10-25 13:19:41');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('45', '9', '2026-10-25', 'Class 1', 'B', NULL, 'Absent', NULL, '2026-10-25 13:19:41', '2026-10-25 13:19:41');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('46', '10', '2026-10-25', 'Class 1', 'B', NULL, 'Absent', NULL, '2026-10-25 13:19:41', '2026-10-25 13:19:41');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('47', '16', '2026-10-25', 'Class 1', 'B', NULL, 'Present', NULL, '2026-10-25 13:19:41', '2026-10-25 13:19:41');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('48', '8', '2026-10-25', 'Class 2', 'B', NULL, 'Present', NULL, '2026-10-25 13:21:25', '2026-10-25 13:21:25');
INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `class`, `section`, `teacher_id`, `status`, `remarks`, `created_at`, `updated_at`) VALUES ('49', '11', '2026-10-25', 'Class 2', 'B', NULL, 'Leave', NULL, '2026-10-25 13:21:25', '2026-10-25 13:21:25');


-- ------------------------------------------------------------
-- Table structure for table `classes`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `classes`;
CREATE TABLE `classes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `class_name` varchar(50) NOT NULL,
  `numeric_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `class_name` (`class_name`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `classes`
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('1', 'Class 1', '1', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('2', 'Class 2', '2', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('3', 'Class 3', '3', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('4', 'Class 4', '4', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('5', 'Class 5', '5', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('6', 'Class 6', '6', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('7', 'Class 7', '7', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('8', 'Class 8', '8', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('9', 'Class 9', '9', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('10', 'Class 10', '10', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('11', 'Class 11', '11', '2026-10-29 10:12:55');
INSERT INTO `classes` (`id`, `class_name`, `numeric_order`, `created_at`) VALUES ('12', 'Class 12', '12', '2026-10-29 10:12:55');


-- ------------------------------------------------------------
-- Table structure for table `exam_marks`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `exam_marks`;
CREATE TABLE `exam_marks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `exam_subject_id` int(11) NOT NULL,
  `obtained_marks` decimal(6,2) DEFAULT NULL,
  `is_absent` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('Pass','Fail','Absent','Pending') NOT NULL DEFAULT 'Pending',
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_exam_student_subject` (`exam_id`,`student_id`,`exam_subject_id`),
  KEY `idx_marks_exam` (`exam_id`),
  KEY `idx_marks_student` (`student_id`),
  KEY `idx_marks_subj` (`exam_subject_id`),
  CONSTRAINT `exam_marks_ibfk_1` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE CASCADE,
  CONSTRAINT `exam_marks_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `exam_marks_ibfk_3` FOREIGN KEY (`exam_subject_id`) REFERENCES `exam_subjects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=97 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- Table structure for table `exam_subjects`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `exam_subjects`;
CREATE TABLE `exam_subjects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_id` int(11) NOT NULL,
  `subject_name` varchar(100) NOT NULL,
  `class` varchar(50) NOT NULL DEFAULT 'All',
  `total_marks` decimal(6,2) NOT NULL DEFAULT 100.00,
  `pass_marks` decimal(6,2) NOT NULL DEFAULT 40.00,
  `teacher_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_exam_subj_exam` (`exam_id`),
  KEY `idx_exam_subj_class` (`class`),
  KEY `teacher_id` (`teacher_id`),
  CONSTRAINT `exam_subjects_ibfk_1` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE CASCADE,
  CONSTRAINT `exam_subjects_ibfk_2` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- Table structure for table `exams`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `exams`;
CREATE TABLE `exams` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_name` varchar(150) NOT NULL,
  `academic_year` varchar(30) NOT NULL DEFAULT '2026-2027',
  `exam_type` varchar(50) NOT NULL DEFAULT 'Monthly Test',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `class` varchar(50) NOT NULL DEFAULT 'All',
  `section` varchar(50) NOT NULL DEFAULT 'All',
  `status` enum('Draft','In Progress','Completed') NOT NULL DEFAULT 'Draft',
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_exams_class` (`class`),
  KEY `idx_exams_status` (`status`),
  KEY `idx_exams_dates` (`start_date`,`end_date`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- Table structure for table `fee_payments`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `fee_payments`;
CREATE TABLE `fee_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `fee_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `payment_type` varchar(50) NOT NULL DEFAULT 'Due Payment',
  `original_fee` decimal(10,2) NOT NULL,
  `previous_paid` decimal(10,2) NOT NULL,
  `previous_due` decimal(10,2) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL,
  `remaining_due` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_payment_fee` (`fee_id`),
  KEY `fk_payment_student` (`student_id`),
  CONSTRAINT `fk_feepay_fee` FOREIGN KEY (`fee_id`) REFERENCES `fees` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_feepay_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `fee_payments`
INSERT INTO `fee_payments` (`id`, `fee_id`, `student_id`, `payment_type`, `original_fee`, `previous_paid`, `previous_due`, `amount_paid`, `remaining_due`, `payment_date`, `remarks`, `created_at`) VALUES ('3', '12', '1', 'Due Payment', '2000.00', '1500.00', '500.00', '500.00', '0.00', '2026-09-05', 'Due payment collected', '2026-09-05 19:12:01');
INSERT INTO `fee_payments` (`id`, `fee_id`, `student_id`, `payment_type`, `original_fee`, `previous_paid`, `previous_due`, `amount_paid`, `remaining_due`, `payment_date`, `remarks`, `created_at`) VALUES ('4', '5', '8', 'Due Payment', '2000.00', '1500.00', '500.00', '500.00', '0.00', '2026-09-05', 'Due payment collected', '2026-09-05 19:12:58');
INSERT INTO `fee_payments` (`id`, `fee_id`, `student_id`, `payment_type`, `original_fee`, `previous_paid`, `previous_due`, `amount_paid`, `remaining_due`, `payment_date`, `remarks`, `created_at`) VALUES ('7', '15', '9', 'Due Payment', '400.00', '200.00', '200.00', '100.00', '100.00', '2026-10-20', 'Due payment collected', '2026-10-20 14:07:18');
INSERT INTO `fee_payments` (`id`, `fee_id`, `student_id`, `payment_type`, `original_fee`, `previous_paid`, `previous_due`, `amount_paid`, `remaining_due`, `payment_date`, `remarks`, `created_at`) VALUES ('8', '15', '9', 'Due Payment', '400.00', '300.00', '100.00', '100.00', '0.00', '2026-10-24', 'Due payment collected', '2026-10-24 17:37:35');
INSERT INTO `fee_payments` (`id`, `fee_id`, `student_id`, `payment_type`, `original_fee`, `previous_paid`, `previous_due`, `amount_paid`, `remaining_due`, `payment_date`, `remarks`, `created_at`) VALUES ('9', '22', '15', 'Due Payment', '2000.00', '1000.00', '1000.00', '1000.00', '0.00', '2026-10-24', 'Due payment collected', '2026-10-24 21:41:38');


-- ------------------------------------------------------------
-- Table structure for table `fees`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `fees`;
CREATE TABLE `fees` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `fee_month` varchar(20) NOT NULL,
  `fee_amount` decimal(10,2) NOT NULL,
  `paid_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `due_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('Paid','Partial','Unpaid') NOT NULL DEFAULT 'Unpaid',
  `payment_date` date NOT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_student_fee` (`student_id`),
  CONSTRAINT `fk_fees_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `fees`
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('5', '8', '2026-09', '2000.00', '2000.00', '0.00', 'Paid', '2026-09-05', NULL, '2026-09-05 14:43:03');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('6', '4', '2026-09', '2000.00', '2000.00', '0.00', 'Paid', '2026-09-05', 'easypisa', '2026-09-05 14:46:16');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('7', '7', '2026-09', '2000.00', '2000.00', '0.00', 'Paid', '2026-09-05', 'bank', '2026-09-05 14:48:56');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('11', '10', '2026-09', '2000.00', '2000.00', '0.00', 'Paid', '2026-09-05', 'easepisa', '2026-09-05 15:46:21');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('12', '1', '2026-09', '2000.00', '2000.00', '0.00', 'Paid', '2026-09-05', NULL, '2026-09-05 15:53:34');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('15', '9', '2026-10', '400.00', '400.00', '0.00', 'Paid', '2026-10-24', NULL, '2026-10-20 14:05:50');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('16', '3', '2026-10', '2000.00', '2000.00', '0.00', 'Paid', '2026-10-24', NULL, '2026-10-24 17:33:32');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('17', '1', '2026-10', '2000.00', '2000.00', '0.00', 'Paid', '2026-10-24', NULL, '2026-10-24 17:38:12');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('18', '6', '2026-10', '2000.00', '2000.00', '0.00', 'Paid', '2026-10-24', NULL, '2026-10-24 19:00:10');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('19', '10', '2026-10', '2000.00', '2000.00', '0.00', 'Paid', '2026-10-24', NULL, '2026-10-24 19:00:32');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('20', '4', '2026-10', '2000.00', '2000.00', '0.00', 'Paid', '2026-10-24', NULL, '2026-10-24 19:06:58');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('21', '5', '2026-10', '5000.00', '5000.00', '0.00', 'Paid', '2026-10-24', NULL, '2026-10-24 19:15:03');
INSERT INTO `fees` (`id`, `student_id`, `fee_month`, `fee_amount`, `paid_amount`, `due_amount`, `payment_status`, `payment_date`, `remarks`, `created_at`) VALUES ('22', '15', '2026-10', '2000.00', '2000.00', '0.00', 'Paid', '2026-10-24', NULL, '2026-10-24 21:40:05');


-- ------------------------------------------------------------
-- Table structure for table `school_settings`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `school_settings`;
CREATE TABLE `school_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `school_settings`
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('academic_session', '2024-2025', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('currency_symbol', 'Rs.', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('date_format', 'd M Y', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('passing_percentage', '40', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('principal_name', 'Dr. Muhammad Tariq', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('school_address', 'Main Campus, Education City', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('school_email', 'info@edumanage.edu', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('school_logo', 'logo_1793243217_1e45154a.jpeg', '2026-10-29 13:06:57');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('school_name', 'Madina Public School', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('school_phone', '+92 (51) 111-222-333', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('school_tagline', 'Excellence in Education', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('show_logo_header', '1', '2026-10-29 10:12:55');
INSERT INTO `school_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES ('theme_color', '#1E3A5F', '2026-10-29 10:12:55');


-- ------------------------------------------------------------
-- Table structure for table `sections`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `sections`;
CREATE TABLE `sections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `section_name` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `section_name` (`section_name`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `sections`
INSERT INTO `sections` (`id`, `section_name`, `created_at`) VALUES ('1', 'A', '2026-10-29 10:12:55');
INSERT INTO `sections` (`id`, `section_name`, `created_at`) VALUES ('2', 'B', '2026-10-29 10:12:55');
INSERT INTO `sections` (`id`, `section_name`, `created_at`) VALUES ('3', 'C', '2026-10-29 10:12:55');
INSERT INTO `sections` (`id`, `section_name`, `created_at`) VALUES ('4', 'D', '2026-10-29 10:12:55');
INSERT INTO `sections` (`id`, `section_name`, `created_at`) VALUES ('5', 'Rose', '2026-10-29 10:12:55');
INSERT INTO `sections` (`id`, `section_name`, `created_at`) VALUES ('6', 'Tulip', '2026-10-29 10:12:55');


-- ------------------------------------------------------------
-- Table structure for table `students`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `students`;
CREATE TABLE `students` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_name` varchar(100) NOT NULL,
  `father_name` varchar(100) NOT NULL,
  `gender` varchar(20) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `class` varchar(50) DEFAULT NULL,
  `section` varchar(50) DEFAULT NULL,
  `roll_number` varchar(50) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `admission_date` date DEFAULT NULL,
  `student_photo` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `students`
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('1', 'Musa khan', 'khan ali', 'Male', '2025-02-05', 'Class 1', 'A', '1', '03465340082', 'mkd', '2026-09-03', 'student_1788427662_143695e1d4c0.png', '2026-09-03 19:27:42');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('3', 'jaan', 'jaan ali', 'Male', '2002-02-02', 'Class 1', 'A', '2', '89567', 'mkd', '2026-09-03', 'student_1788428890_123cadf14279.png', '2026-09-03 19:48:10');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('4', 'mn', 'mnbvc', 'Male', '2004-02-03', 'Class 1', 'A', '3', '09876', 'mnbh', '2026-09-03', 'student_1788429090_0323eed79cc4.png', '2026-09-03 19:51:30');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('5', 'jaam', 'jaan ali', 'Male', '2005-02-22', 'Class 2', 'A', '1', '56789', 'mkh', '2026-09-03', 'student_1788429491_714c9892ad16.jpeg', '2026-09-03 19:58:11');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('6', 'jaam', 'saan', 'Male', '2004-02-02', 'Class 1', 'B', '1', '89567', 'bala', '2026-09-04', 'student_1788504254_49374dcdec14.jpeg', '2026-09-04 16:44:14');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('7', 'khan', 'aki', 'Male', '2005-02-04', 'Class 2', 'A', '4', '56789', 'nbgh', '2026-09-04', NULL, '2026-09-04 17:05:19');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('8', 'jaam', 'jaan ali', 'Male', '2004-02-05', 'Class 2', 'B', '1', '03465340082', 'mnjkl', '2026-09-04', NULL, '2026-09-04 17:07:26');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('9', 'kiuy', 'iuy', 'Male', '2005-02-04', 'Class 1', 'B', '2', '15302', 'mkh', '2026-09-05', NULL, '2026-09-05 15:00:09');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('10', 'nbvg', 'mlijo', 'Male', '2000-02-03', 'Class 1', 'B', '3', '15302', 'mnkh', '2026-09-05', NULL, '2026-09-05 15:01:43');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('11', 'Musa Khan', 'ali', 'Male', '2003-02-02', 'Class 2', 'B', '3', '03465340082', 'der', '2026-09-05', NULL, '2026-09-05 15:05:38');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('12', 'musa', 'jaan ali', 'Male', '2003-02-03', 'Class 2', 'A', '7', '56789', 'mkd', '2026-09-05', 'student_1788587830_949cbbd5f2a5.png', '2026-09-05 15:57:10');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('15', 'sultan', 'ali jan', 'Male', '2009-02-22', 'Class 1', 'A', '7', '09876', 'mkd', '2026-10-24', NULL, '2026-10-24 21:33:43');
INSERT INTO `students` (`id`, `student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`, `created_at`) VALUES ('16', 'khan ali', 'jaan ali', 'Male', '2010-02-02', 'Class 1', 'B', '5', '03465340082', 'bala', '2026-10-24', NULL, '2026-10-24 21:35:38');


-- ------------------------------------------------------------
-- Table structure for table `teacher_attendance`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `teacher_attendance`;
CREATE TABLE `teacher_attendance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `teacher_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('Present','Absent','Late','Leave') NOT NULL DEFAULT 'Present',
  `check_in_time` time DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `recorded_by` varchar(100) DEFAULT 'Admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_date` (`teacher_id`,`attendance_date`),
  KEY `idx_tatt_date_status` (`attendance_date`,`status`),
  CONSTRAINT `fk_tatt_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `teacher_attendance`
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('1', '1', '2026-10-25', 'Present', '08:00:00', 'On time morning arrival', 'School Administrator', '2026-10-25 15:04:24', '2026-10-25 19:06:31');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('2', '2', '2026-10-25', 'Present', '08:00:00', 'On time morning arrival', 'School Administrator', '2026-10-25 15:04:24', '2026-10-25 19:06:31');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('3', '3', '2026-10-25', 'Present', '08:00:00', 'On time morning arrival', 'School Administrator', '2026-10-25 15:04:24', '2026-10-25 19:06:31');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('4', '5', '2026-10-25', 'Present', '08:35:00', 'Traffic congestion', 'School Administrator', '2026-10-25 15:04:24', '2026-10-25 19:06:31');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('5', '1', '2026-10-24', 'Present', '08:05:00', 'Punctual arrival test', 'Admin', '2026-10-25 15:44:10', '2026-10-25 15:44:10');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('6', '2', '2026-10-24', 'Leave', NULL, 'Approved emergency leave', 'Admin', '2026-10-25 15:44:10', '2026-10-25 15:44:10');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('9', '4', '2026-10-25', 'Present', '08:00:00', NULL, 'School Administrator', '2026-10-25 19:05:04', '2026-10-25 19:06:31');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('15', '1', '2026-10-26', 'Present', '08:00:00', NULL, 'School Administrator', '2026-10-26 20:03:26', '2026-10-26 20:03:26');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('16', '2', '2026-10-26', 'Present', '08:00:00', NULL, 'School Administrator', '2026-10-26 20:03:26', '2026-10-26 20:03:26');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('17', '3', '2026-10-26', 'Present', '08:00:00', NULL, 'School Administrator', '2026-10-26 20:03:26', '2026-10-26 20:03:26');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('18', '4', '2026-10-26', 'Leave', '08:00:00', NULL, 'School Administrator', '2026-10-26 20:03:26', '2026-10-26 20:03:26');
INSERT INTO `teacher_attendance` (`id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`, `created_at`, `updated_at`) VALUES ('19', '5', '2026-10-26', 'Absent', '08:00:00', NULL, 'School Administrator', '2026-10-26 20:03:26', '2026-10-26 20:03:26');


-- ------------------------------------------------------------
-- Table structure for table `teacher_classes`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `teacher_classes`;
CREATE TABLE `teacher_classes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `teacher_id` int(11) NOT NULL,
  `class` varchar(50) NOT NULL,
  `section` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_class_section` (`teacher_id`,`class`,`section`),
  KEY `fk_tc_teacher` (`teacher_id`),
  CONSTRAINT `fk_tc_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `teacher_classes`
INSERT INTO `teacher_classes` (`id`, `teacher_id`, `class`, `section`, `created_at`) VALUES ('1', '1', 'Class 1', 'A', '2026-10-25 02:13:40');
INSERT INTO `teacher_classes` (`id`, `teacher_id`, `class`, `section`, `created_at`) VALUES ('2', '2', 'Class 1', 'B', '2026-10-25 02:13:40');
INSERT INTO `teacher_classes` (`id`, `teacher_id`, `class`, `section`, `created_at`) VALUES ('3', '3', 'Class 2', 'A', '2026-10-25 02:13:40');
INSERT INTO `teacher_classes` (`id`, `teacher_id`, `class`, `section`, `created_at`) VALUES ('4', '4', 'Class 2', 'B', '2026-10-25 02:13:40');
INSERT INTO `teacher_classes` (`id`, `teacher_id`, `class`, `section`, `created_at`) VALUES ('5', '5', 'Class 3', 'A', '2026-10-25 02:13:40');
INSERT INTO `teacher_classes` (`id`, `teacher_id`, `class`, `section`, `created_at`) VALUES ('6', '5', 'Class 1', 'B', '2026-10-25 13:14:12');


-- ------------------------------------------------------------
-- Table structure for table `teacher_salaries`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `teacher_salaries`;
CREATE TABLE `teacher_salaries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `teacher_id` int(11) NOT NULL,
  `salary_month` varchar(7) NOT NULL COMMENT 'Format: YYYY-MM e.g. 2024-10',
  `basic_salary` decimal(10,2) NOT NULL DEFAULT 0.00,
  `allowances` decimal(10,2) NOT NULL DEFAULT 0.00,
  `bonuses` decimal(10,2) NOT NULL DEFAULT 0.00,
  `deductions` decimal(10,2) NOT NULL DEFAULT 0.00,
  `advances` decimal(10,2) NOT NULL DEFAULT 0.00,
  `net_salary` decimal(10,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `remaining_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('Unpaid','Partial','Paid') NOT NULL DEFAULT 'Unpaid',
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `generated_by` varchar(100) NOT NULL DEFAULT 'Admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_month` (`teacher_id`,`salary_month`),
  KEY `idx_salary_month` (`salary_month`),
  KEY `idx_salary_status` (`payment_status`),
  KEY `fk_sal_teacher` (`teacher_id`),
  CONSTRAINT `fk_sal_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `teacher_salaries`
INSERT INTO `teacher_salaries` (`id`, `teacher_id`, `salary_month`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `paid_amount`, `remaining_amount`, `payment_status`, `payment_method`, `payment_date`, `reference_no`, `remarks`, `generated_by`, `created_at`, `updated_at`) VALUES ('1', '1', '2026-10', '65000.00', '5000.00', '3500.00', '1500.00', '2000.00', '70000.00', '70000.00', '0.00', 'Paid', 'Bank Transfer', '2026-10-28', 'TX-FINAL-2', 'Bonus increased for annual performance', 'Admin', '2026-10-28 04:07:51', '2026-10-28 04:07:51');
INSERT INTO `teacher_salaries` (`id`, `teacher_id`, `salary_month`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `paid_amount`, `remaining_amount`, `payment_status`, `payment_method`, `payment_date`, `reference_no`, `remarks`, `generated_by`, `created_at`, `updated_at`) VALUES ('4', '2', '2026-10', '85000.00', '0.00', '0.00', '0.00', '0.00', '85000.00', '85000.00', '0.00', 'Paid', 'Cash', '2026-10-28', '', '', 'School Administrator', '2026-10-28 14:32:51', '2026-10-28 14:38:11');
INSERT INTO `teacher_salaries` (`id`, `teacher_id`, `salary_month`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `paid_amount`, `remaining_amount`, `payment_status`, `payment_method`, `payment_date`, `reference_no`, `remarks`, `generated_by`, `created_at`, `updated_at`) VALUES ('5', '3', '2026-10', '55000.00', '0.00', '0.00', '0.00', '0.00', '55000.00', '55000.00', '0.00', 'Paid', 'Cash', '2026-10-28', '', '', 'School Administrator', '2026-10-28 14:32:51', '2026-10-28 19:33:02');
INSERT INTO `teacher_salaries` (`id`, `teacher_id`, `salary_month`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `paid_amount`, `remaining_amount`, `payment_status`, `payment_method`, `payment_date`, `reference_no`, `remarks`, `generated_by`, `created_at`, `updated_at`) VALUES ('6', '4', '2026-10', '50000.00', '500.00', '500.00', '0.00', '25000.00', '26000.00', '26000.00', '0.00', 'Paid', 'Cash', '2026-10-28', '', '', 'School Administrator', '2026-10-28 14:32:51', '2026-10-28 19:32:41');
INSERT INTO `teacher_salaries` (`id`, `teacher_id`, `salary_month`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `paid_amount`, `remaining_amount`, `payment_status`, `payment_method`, `payment_date`, `reference_no`, `remarks`, `generated_by`, `created_at`, `updated_at`) VALUES ('7', '5', '2026-10', '50000.00', '0.00', '0.00', '0.00', '0.00', '50000.00', '50000.00', '0.00', 'Paid', 'Cash', '2026-10-28', '', '', 'School Administrator', '2026-10-28 14:32:51', '2026-10-28 14:45:25');


-- ------------------------------------------------------------
-- Table structure for table `teacher_salary_payments`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `teacher_salary_payments`;
CREATE TABLE `teacher_salary_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `salary_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL,
  `previous_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `previous_due` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_date` date NOT NULL,
  `payment_method` varchar(50) NOT NULL DEFAULT 'Cash',
  `reference_no` varchar(100) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `paid_by` varchar(100) NOT NULL DEFAULT 'Admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_spay_salary` (`salary_id`),
  KEY `fk_spay_teacher` (`teacher_id`),
  CONSTRAINT `fk_spay_salary` FOREIGN KEY (`salary_id`) REFERENCES `teacher_salaries` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_spay_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `teacher_salary_payments`
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('1', '1', '1', '30000.00', '0.00', '70000.00', '2026-10-27', 'Cash', 'REC-PARTIAL-1', NULL, 'Admin', '2026-10-28 04:07:51');
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('2', '1', '1', '40000.00', '30000.00', '40000.00', '2026-10-28', 'Bank Transfer', 'TX-FINAL-2', NULL, 'Admin', '2026-10-28 04:07:51');
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('3', '4', '2', '80000.00', '0.00', '85000.00', '2026-10-28', 'Cash', '', '', 'School Administrator', '2026-10-28 14:34:17');
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('4', '4', '2', '3000.00', '80000.00', '5000.00', '2026-10-28', 'Bank Transfer', '', '', 'School Administrator', '2026-10-28 14:37:32');
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('5', '4', '2', '2000.00', '83000.00', '2000.00', '2026-10-28', 'Cash', '', '', 'School Administrator', '2026-10-28 14:38:11');
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('6', '7', '5', '50000.00', '0.00', '50000.00', '2026-10-28', 'Cash', '', '', 'School Administrator', '2026-10-28 14:45:25');
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('7', '6', '4', '25000.00', '0.00', '50000.00', '2026-10-28', 'Cash', '', '', 'School Administrator', '2026-10-28 19:06:25');
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('8', '6', '4', '1000.00', '25000.00', '1000.00', '2026-10-28', 'Cash', '', '', 'School Administrator', '2026-10-28 19:32:41');
INSERT INTO `teacher_salary_payments` (`id`, `salary_id`, `teacher_id`, `amount_paid`, `previous_paid`, `previous_due`, `payment_date`, `payment_method`, `reference_no`, `remarks`, `paid_by`, `created_at`) VALUES ('9', '5', '3', '55000.00', '0.00', '55000.00', '2026-10-28', 'Cash', '', '', 'School Administrator', '2026-10-28 19:33:02');


-- ------------------------------------------------------------
-- Table structure for table `teacher_salary_setup`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `teacher_salary_setup`;
CREATE TABLE `teacher_salary_setup` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `teacher_id` int(11) NOT NULL,
  `basic_salary` decimal(10,2) NOT NULL DEFAULT 0.00,
  `allowances` decimal(10,2) NOT NULL DEFAULT 0.00,
  `bonuses` decimal(10,2) NOT NULL DEFAULT 0.00,
  `deductions` decimal(10,2) NOT NULL DEFAULT 0.00,
  `advances` decimal(10,2) NOT NULL DEFAULT 0.00,
  `net_salary` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'basic_salary + allowances + bonuses - deductions - advances',
  `allowance_notes` text DEFAULT NULL,
  `deduction_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_setup` (`teacher_id`),
  KEY `fk_setup_teacher` (`teacher_id`),
  CONSTRAINT `fk_setup_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `teacher_salary_setup`
INSERT INTO `teacher_salary_setup` (`id`, `teacher_id`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `allowance_notes`, `deduction_notes`, `created_at`, `updated_at`) VALUES ('1', '1', '65000.00', '5000.00', '2500.00', '1500.00', '2000.00', '69000.00', 'Medical & Transport', 'Tax deduction', '2026-10-28 04:07:51', '2026-10-28 04:07:51');
INSERT INTO `teacher_salary_setup` (`id`, `teacher_id`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `allowance_notes`, `deduction_notes`, `created_at`, `updated_at`) VALUES ('2', '5', '45000.00', '5000.00', '0.00', '0.00', '0.00', '50000.00', '', '', '2026-10-28 14:48:19', '2026-10-28 14:48:19');
INSERT INTO `teacher_salary_setup` (`id`, `teacher_id`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `allowance_notes`, `deduction_notes`, `created_at`, `updated_at`) VALUES ('3', '2', '85000.00', '0.00', '0.00', '0.00', '0.00', '85000.00', NULL, NULL, '2026-10-28 19:13:39', '2026-10-28 19:13:39');
INSERT INTO `teacher_salary_setup` (`id`, `teacher_id`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `allowance_notes`, `deduction_notes`, `created_at`, `updated_at`) VALUES ('4', '4', '50000.00', '0.00', '0.00', '0.00', '0.00', '50000.00', NULL, NULL, '2026-10-28 19:13:39', '2026-10-28 19:13:39');
INSERT INTO `teacher_salary_setup` (`id`, `teacher_id`, `basic_salary`, `allowances`, `bonuses`, `deductions`, `advances`, `net_salary`, `allowance_notes`, `deduction_notes`, `created_at`, `updated_at`) VALUES ('5', '3', '55000.00', '0.00', '0.00', '0.00', '0.00', '55000.00', NULL, NULL, '2026-10-28 19:13:39', '2026-10-28 19:13:39');


-- ------------------------------------------------------------
-- Table structure for table `teachers`
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `teachers`;
CREATE TABLE `teachers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `teacher_name` varchar(100) NOT NULL,
  `gender` enum('Male','Female','Other') NOT NULL,
  `phone` varchar(30) NOT NULL,
  `email` varchar(100) NOT NULL,
  `username` varchar(50) DEFAULT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `qualification` varchar(100) NOT NULL,
  `subject` varchar(100) NOT NULL,
  `experience` varchar(50) NOT NULL,
  `joining_date` date NOT NULL,
  `salary` decimal(10,2) NOT NULL DEFAULT 0.00,
  `address` text NOT NULL,
  `teacher_photo` varchar(255) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dumping data for table `teachers`
INSERT INTO `teachers` (`id`, `teacher_name`, `gender`, `phone`, `email`, `username`, `password_hash`, `qualification`, `subject`, `experience`, `joining_date`, `salary`, `address`, `teacher_photo`, `status`, `created_at`) VALUES ('1', 'Prof. Muhammad Tariq', 'Male', '+92 300 5551234', 'tariq.math@edumanage.com', 'tariq.math', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'M.Sc Mathematics', 'Mathematics', '8 Years', '2020-03-15', '65000.00', 'House 22, Street 4, F-8/2, Islamabad', NULL, 'Active', '2026-09-04 20:22:44');
INSERT INTO `teachers` (`id`, `teacher_name`, `gender`, `phone`, `email`, `username`, `password_hash`, `qualification`, `subject`, `experience`, `joining_date`, `salary`, `address`, `teacher_photo`, `status`, `created_at`) VALUES ('2', 'Dr. Ayesha Siddiqa', 'Female', '+92 321 4445678', 'ayesha.sci@edumanage.com', 'ayesha.sci', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'Ph.D Physics', 'Physics', '10 Years', '2019-08-01', '85000.00', 'Flat 102, Executive Heights, Gulberg III, Lahore', NULL, 'Active', '2026-09-04 20:22:44');
INSERT INTO `teachers` (`id`, `teacher_name`, `gender`, `phone`, `email`, `username`, `password_hash`, `qualification`, `subject`, `experience`, `joining_date`, `salary`, `address`, `teacher_photo`, `status`, `created_at`) VALUES ('3', 'Sir Kamran Raza', 'Male', '+92 333 7778899', 'kamran.eng@edumanage.com', 'kamran.eng', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'M.A English Literature', 'English', '5 Years', '2021-09-10', '55000.00', 'Street 11, Clifton Block 2, Karachi', NULL, 'Active', '2026-09-04 20:22:44');
INSERT INTO `teachers` (`id`, `teacher_name`, `gender`, `phone`, `email`, `username`, `password_hash`, `qualification`, `subject`, `experience`, `joining_date`, `salary`, `address`, `teacher_photo`, `status`, `created_at`) VALUES ('4', 'Ms. Samina Bilal', 'Female', '+92 345 6663322', 'samina.bio@edumanage.com', 'samina.bio', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'M.Sc Biology', 'Biology', '4 Years', '2022-01-15', '50000.00', 'Sector H-12, Near NUST, Islamabad', NULL, 'Active', '2026-09-04 20:22:44');
INSERT INTO `teachers` (`id`, `teacher_name`, `gender`, `phone`, `email`, `username`, `password_hash`, `qualification`, `subject`, `experience`, `joining_date`, `salary`, `address`, `teacher_photo`, `status`, `created_at`) VALUES ('5', 'Mr. Usman Farooq', 'Male', '+92 312 8889900', 'usman.chem@edumanage.com', 'usman.chem', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'B.Sc Chemistry', 'Chemistry', '3 Years', '2023-04-01', '45000.00', 'Model Town Extension, Lahore', NULL, 'Active', '2026-09-04 20:22:44');

SET FOREIGN_KEY_CHECKS = 1;
-- ============================================================
-- Backup completed: 17 tables dumped.
-- ============================================================
