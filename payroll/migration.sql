-- ============================================================
-- Teacher Salary & Payroll Module — Database Migration
-- School Management System (EduManage)
-- Run this ONCE in phpMyAdmin or MySQL CLI.
-- Safe: uses CREATE TABLE IF NOT EXISTS — will not overwrite
-- existing data if run again.
-- ============================================================

USE `school`;

-- ============================================================
-- Table 1: teacher_salary_setup
-- One row per teacher. Stores the salary configuration.
-- ============================================================
CREATE TABLE IF NOT EXISTS `teacher_salary_setup` (
  `id`               INT(11)        NOT NULL AUTO_INCREMENT,
  `teacher_id`       INT(11)        NOT NULL,
  `basic_salary`     DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `allowances`       DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `bonuses`          DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `deductions`       DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `advances`         DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `net_salary`       DECIMAL(10,2)  NOT NULL DEFAULT 0.00
    COMMENT 'basic_salary + allowances + bonuses - deductions - advances',
  `allowance_notes`  TEXT           DEFAULT NULL,
  `deduction_notes`  TEXT           DEFAULT NULL,
  `created_at`       TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_setup` (`teacher_id`),
  KEY `fk_setup_teacher` (`teacher_id`),
  CONSTRAINT `fk_setup_teacher`
    FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Table 2: teacher_salaries
-- One row per teacher per salary month.
-- Prevents duplicates via UNIQUE KEY (teacher_id, salary_month).
-- ============================================================
CREATE TABLE IF NOT EXISTS `teacher_salaries` (
  `id`               INT(11)        NOT NULL AUTO_INCREMENT,
  `teacher_id`       INT(11)        NOT NULL,
  `salary_month`     VARCHAR(7)     NOT NULL COMMENT 'Format: YYYY-MM e.g. 2024-10',
  `basic_salary`     DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `allowances`       DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `bonuses`          DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `deductions`       DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `advances`         DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `net_salary`       DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `paid_amount`      DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `remaining_amount` DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `payment_status`   ENUM('Unpaid','Partial','Paid') NOT NULL DEFAULT 'Unpaid',
  `payment_method`   VARCHAR(50)    DEFAULT NULL,
  `payment_date`     DATE           DEFAULT NULL,
  `reference_no`     VARCHAR(100)   DEFAULT NULL,
  `remarks`          TEXT           DEFAULT NULL,
  `generated_by`     VARCHAR(100)   NOT NULL DEFAULT 'Admin',
  `created_at`       TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_teacher_month` (`teacher_id`, `salary_month`),
  KEY `idx_salary_month`   (`salary_month`),
  KEY `idx_salary_status`  (`payment_status`),
  KEY `fk_sal_teacher`     (`teacher_id`),
  CONSTRAINT `fk_sal_teacher`
    FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Table 3: teacher_salary_payments
-- Transaction log — one row per payment event.
-- Supports partial payments accurately.
-- ============================================================
CREATE TABLE IF NOT EXISTS `teacher_salary_payments` (
  `id`             INT(11)        NOT NULL AUTO_INCREMENT,
  `salary_id`      INT(11)        NOT NULL,
  `teacher_id`     INT(11)        NOT NULL,
  `amount_paid`    DECIMAL(10,2)  NOT NULL,
  `previous_paid`  DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `previous_due`   DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
  `payment_date`   DATE           NOT NULL,
  `payment_method` VARCHAR(50)    NOT NULL DEFAULT 'Cash',
  `reference_no`   VARCHAR(100)   DEFAULT NULL,
  `remarks`        TEXT           DEFAULT NULL,
  `paid_by`        VARCHAR(100)   NOT NULL DEFAULT 'Admin',
  `created_at`     TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_spay_salary`  (`salary_id`),
  KEY `fk_spay_teacher` (`teacher_id`),
  CONSTRAINT `fk_spay_salary`
    FOREIGN KEY (`salary_id`) REFERENCES `teacher_salaries` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_spay_teacher`
    FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
