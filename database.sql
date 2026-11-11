-- School Management System Database Setup
-- Database: `school`
-- Comprehensive schema for fresh installation

CREATE DATABASE IF NOT EXISTS `school` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `school`;

-- Drop tables in reverse dependency order
DROP TABLE IF EXISTS `teacher_attendance`;
DROP TABLE IF EXISTS `attendance`;
DROP TABLE IF EXISTS `teacher_classes`;
DROP TABLE IF EXISTS `fee_payments`;
DROP TABLE IF EXISTS `fees`;
DROP TABLE IF EXISTS `students`;
DROP TABLE IF EXISTS `teachers`;
DROP TABLE IF EXISTS `admins`;

-- ========================================================================
-- 1. Table structure for table `admins`
-- ========================================================================
CREATE TABLE `admins` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL DEFAULT 'Administrator',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default Admin Account (Username: madina, Password: saww - hashed securely)
INSERT INTO `admins` (`username`, `password_hash`, `full_name`) VALUES
('madina', '$2y$10$tZqJbYw0Z8k3y6f5k7c9.uE8PZ2o.eE6i1B0cM1J6V7l6eK9i9t9K', 'School Administrator');

-- ========================================================================
-- 2. Table structure for table `students`
-- ========================================================================
CREATE TABLE `students` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_name` VARCHAR(100) NOT NULL,
  `father_name` VARCHAR(100) NOT NULL,
  `gender` ENUM('Male', 'Female', 'Other') NOT NULL,
  `date_of_birth` DATE NOT NULL,
  `class` VARCHAR(50) NOT NULL,
  `section` VARCHAR(20) NOT NULL,
  `roll_number` VARCHAR(50) NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `address` TEXT NOT NULL,
  `admission_date` DATE NOT NULL,
  `student_photo` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_roll_class` (`class`, `section`, `roll_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample Seed Data for Students (Class 1 to Class 10)
INSERT INTO `students` (`student_name`, `father_name`, `gender`, `date_of_birth`, `class`, `section`, `roll_number`, `phone`, `address`, `admission_date`, `student_photo`) VALUES
('Amina Khan', 'Tariq Khan', 'Female', '2010-04-15', 'Class 10', 'A', '101', '+92 300 1234567', 'House 14, Street 3, Sector G-10, Islamabad', '2023-08-01', NULL),
('Zaid Ahmed', 'Muhammad Ahmed', 'Male', '2011-09-22', 'Class 9', 'B', '205', '+92 312 9876543', 'Flat 402, Al-Rahim Heights, Lahore', '2023-08-10', NULL),
('Fatima Noor', 'Noor Muhammad', 'Female', '2012-01-05', 'Class 8', 'A', '310', '+92 333 5551234', 'Plot 88, Model Town, Karachi', '2024-01-15', NULL),
('Bilal Hassan', 'Hassan Raza', 'Male', '2014-06-18', 'Class 5', 'A', '501', '+92 301 4447788', 'Street 7, DHA Phase 5, Lahore', '2024-02-01', NULL),
('Ali Raza', 'Ghulam Raza', 'Male', '2018-02-11', 'Class 1', 'A', '101', '+92 300 1122334', 'Street 4, Sector F-6, Islamabad', '2024-03-01', NULL),
('Sara Tariq', 'Tariq Mehmood', 'Female', '2018-05-19', 'Class 1', 'B', '102', '+92 301 2233445', 'House 12, Gulberg II, Lahore', '2024-03-01', NULL),
('Hamza Farooq', 'Farooq Azam', 'Male', '2017-08-14', 'Class 2', 'A', '201', '+92 302 3344556', 'Sector I-8/3, Islamabad', '2024-03-05', NULL),
('Zainab Bibi', 'Muhammad Asif', 'Female', '2017-11-20', 'Class 2', 'B', '202', '+92 303 4455667', 'Block C, North Nazimabad, Karachi', '2024-03-05', NULL);

-- ========================================================================
-- 3. Table structure for table `teachers`
-- ========================================================================
CREATE TABLE `teachers` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `teacher_name` VARCHAR(100) NOT NULL,
  `gender` ENUM('Male', 'Female', 'Other') NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) DEFAULT NULL,
  `password_hash` VARCHAR(255) DEFAULT NULL,
  `qualification` VARCHAR(100) NOT NULL,
  `subject` VARCHAR(100) NOT NULL,
  `experience` VARCHAR(50) NOT NULL,
  `joining_date` DATE NOT NULL,
  `salary` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `address` TEXT NOT NULL,
  `teacher_photo` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample Teachers (Default Password: teacher123)
INSERT INTO `teachers` (`teacher_name`, `gender`, `phone`, `email`, `username`, `password_hash`, `qualification`, `subject`, `experience`, `joining_date`, `salary`, `address`, `teacher_photo`, `status`) VALUES
('Prof. Muhammad Tariq', 'Male', '+92 300 5551234', 'tariq.math@edumanage.com', 'tariq.math', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'M.Sc Mathematics', 'Mathematics', '8 Years', '2020-03-15', 65000.00, 'House 22, Street 4, F-8/2, Islamabad', NULL, 'Active'),
('Dr. Ayesha Siddiqa', 'Female', '+92 321 4445678', 'ayesha.sci@edumanage.com', 'ayesha.sci', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'Ph.D Physics', 'Physics', '10 Years', '2019-08-01', 85000.00, 'Flat 102, Executive Heights, Gulberg III, Lahore', NULL, 'Active'),
('Sir Kamran Raza', 'Male', '+92 333 7778899', 'kamran.eng@edumanage.com', 'kamran.eng', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'M.A English Literature', 'English', '5 Years', '2021-09-10', 55000.00, 'Street 11, Clifton Block 2, Karachi', NULL, 'Active'),
('Ms. Samina Bilal', 'Female', '+92 345 6663322', 'samina.bio@edumanage.com', 'samina.bio', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'M.Sc Biology', 'Biology', '4 Years', '2022-01-15', 50000.00, 'Sector H-12, Near NUST, Islamabad', NULL, 'Active'),
('Mr. Usman Farooq', 'Male', '+92 312 8889900', 'usman.chem@edumanage.com', 'usman.chem', '$2y$10$gAqKdzLISLp76DxE/BEA1OJBuHOh3qTlltgUrsaUMs9fV/FSo/rmq', 'B.Sc Chemistry', 'Chemistry', '3 Years', '2023-04-01', 45000.00, 'Model Town Extension, Lahore', NULL, 'Inactive');

-- ========================================================================
-- 4. Table structure for table `teacher_classes` (Class & Section Assignments)
-- ========================================================================
CREATE TABLE `teacher_classes` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `teacher_id` INT(11) NOT NULL,
  `class` VARCHAR(50) NOT NULL,
  `section` VARCHAR(50) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_class_section` (`teacher_id`, `class`, `section`),
  KEY `fk_tc_teacher` (`teacher_id`),
  CONSTRAINT `fk_tc_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample Teacher Class Assignments
INSERT INTO `teacher_classes` (`teacher_id`, `class`, `section`) VALUES
(1, 'Class 1', 'A'),
(2, 'Class 1', 'B'),
(3, 'Class 2', 'A'),
(4, 'Class 2', 'B'),
(5, 'Class 3', 'A');

-- ========================================================================
-- 5. Table structure for table `fees`
-- ========================================================================
CREATE TABLE `fees` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `fee_month` VARCHAR(20) NOT NULL,
  `fee_amount` DECIMAL(10,2) NOT NULL,
  `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `due_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_status` ENUM('Paid', 'Partial', 'Unpaid') NOT NULL DEFAULT 'Unpaid',
  `payment_date` DATE NOT NULL,
  `remarks` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_student_fee` (`student_id`),
  CONSTRAINT `fk_fees_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================================================
-- 6. Table structure for table `fee_payments`
-- ========================================================================
CREATE TABLE `fee_payments` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `fee_id` INT(11) NOT NULL,
  `student_id` INT(11) NOT NULL,
  `payment_type` VARCHAR(50) NOT NULL DEFAULT 'Due Payment',
  `original_fee` DECIMAL(10,2) NOT NULL,
  `previous_paid` DECIMAL(10,2) NOT NULL,
  `previous_due` DECIMAL(10,2) NOT NULL,
  `amount_paid` DECIMAL(10,2) NOT NULL,
  `remaining_due` DECIMAL(10,2) NOT NULL,
  `payment_date` DATE NOT NULL,
  `remarks` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_payment_fee` (`fee_id`),
  KEY `fk_payment_student` (`student_id`),
  CONSTRAINT `fk_feepay_fee` FOREIGN KEY (`fee_id`) REFERENCES `fees` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_feepay_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================================================
-- 7. Table structure for table `attendance`
-- ========================================================================
CREATE TABLE `attendance` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `attendance_date` DATE NOT NULL,
  `class` VARCHAR(50) NOT NULL,
  `section` VARCHAR(50) NOT NULL,
  `teacher_id` INT(11) DEFAULT NULL,
  `status` ENUM('Present', 'Absent', 'Late', 'Leave') NOT NULL DEFAULT 'Present',
  `remarks` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_student_date` (`student_id`, `attendance_date`),
  KEY `idx_att_class_sec_date` (`class`, `section`, `attendance_date`),
  KEY `fk_att_teacher` (`teacher_id`),
  CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================================================
-- 8. Table structure for table `teacher_attendance`
-- ========================================================================
CREATE TABLE `teacher_attendance` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `teacher_id` INT(11) NOT NULL,
  `attendance_date` DATE NOT NULL,
  `status` ENUM('Present', 'Absent', 'Late', 'Leave') NOT NULL DEFAULT 'Present',
  `check_in_time` TIME DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `recorded_by` VARCHAR(100) DEFAULT 'Admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_date` (`teacher_id`, `attendance_date`),
  KEY `idx_tatt_date_status` (`attendance_date`, `status`),
  KEY `fk_tatt_teacher` (`teacher_id`),
  CONSTRAINT `fk_tatt_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample Seed Data for Teacher Attendance
INSERT INTO `teacher_attendance` (`teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`) VALUES
(1, CURDATE(), 'Present', '08:00:00', 'On time morning arrival', 'Admin'),
(2, CURDATE(), 'Present', '08:05:00', 'Morning session present', 'Admin'),
(3, CURDATE(), 'Present', '07:55:00', 'Early arrival', 'Admin'),
(4, CURDATE(), 'Leave', NULL, 'Official medical leave approved', 'Admin'),
(5, CURDATE(), 'Late', '08:35:00', 'Traffic delay reported', 'Admin');
