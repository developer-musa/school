<?php
/**
 * Exam & Results Module - Database Initialization & Auto-Migration
 * Creates tables for exams, exam_subjects, and exam_marks if not already existing.
 */
require_once __DIR__ . '/../config.php';

function init_exam_tables($pdo) {
    // 1. exams table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `exams` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `exam_name` VARCHAR(150) NOT NULL,
            `academic_year` VARCHAR(30) NOT NULL DEFAULT '2026-2027',
            `exam_type` VARCHAR(50) NOT NULL DEFAULT 'Monthly Test',
            `start_date` DATE NOT NULL,
            `end_date` DATE NOT NULL,
            `class` VARCHAR(50) NOT NULL DEFAULT 'All',
            `section` VARCHAR(50) NOT NULL DEFAULT 'All',
            `status` ENUM('Draft', 'In Progress', 'Completed') NOT NULL DEFAULT 'Draft',
            `description` TEXT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_exams_class` (`class`),
            INDEX `idx_exams_status` (`status`),
            INDEX `idx_exams_dates` (`start_date`, `end_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 2. exam_subjects table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `exam_subjects` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `exam_id` INT NOT NULL,
            `subject_name` VARCHAR(100) NOT NULL,
            `class` VARCHAR(50) NOT NULL DEFAULT 'All',
            `total_marks` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
            `pass_marks` DECIMAL(6,2) NOT NULL DEFAULT 40.00,
            `teacher_id` INT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_exam_subj_exam` (`exam_id`),
            INDEX `idx_exam_subj_class` (`class`),
            FOREIGN KEY (`exam_id`) REFERENCES `exams`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 3. exam_marks table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `exam_marks` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `exam_id` INT NOT NULL,
            `student_id` INT NOT NULL,
            `exam_subject_id` INT NOT NULL,
            `obtained_marks` DECIMAL(6,2) NULL,
            `is_absent` TINYINT(1) NOT NULL DEFAULT 0,
            `status` ENUM('Pass', 'Fail', 'Absent', 'Pending') NOT NULL DEFAULT 'Pending',
            `remarks` VARCHAR(255) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_exam_student_subject` (`exam_id`, `student_id`, `exam_subject_id`),
            INDEX `idx_marks_exam` (`exam_id`),
            INDEX `idx_marks_student` (`student_id`),
            INDEX `idx_marks_subj` (`exam_subject_id`),
            FOREIGN KEY (`exam_id`) REFERENCES `exams`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`exam_subject_id`) REFERENCES `exam_subjects`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    return true;
}

// Auto-run if accessed directly or included
try {
    init_exam_tables($pdo);
    if (php_sapi_name() === 'cli') {
        echo "Exam tables initialized successfully!\n";
    }
} catch (PDOException $e) {
    if (php_sapi_name() === 'cli') {
        echo "Database error: " . $e->getMessage() . "\n";
    }
}
