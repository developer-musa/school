-- ========================================================================
-- School Management System - Teacher Attendance Migration
-- Safe Migration Script to add the Teacher Attendance System
-- Compatible with MySQL 5.7+, MySQL 8.0+, and MariaDB 10.3+ (XAMPP)
-- Database: `school`
-- ========================================================================

USE `school`;

DELIMITER $$

DROP PROCEDURE IF EXISTS `migrate_teacher_attendance_system`$$

CREATE PROCEDURE `migrate_teacher_attendance_system`()
BEGIN
    DECLARE tbl_exists INT;
    DECLARE idx_exists INT;
    DECLARE fk_exists INT;

    -- 1. Create `teacher_attendance` Table if not exists
    CREATE TABLE IF NOT EXISTS `teacher_attendance` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `teacher_id` INT(11) NOT NULL,
        `attendance_date` DATE NOT NULL,
        `status` ENUM('Present', 'Absent', 'Late', 'Leave') NOT NULL DEFAULT 'Present',
        `check_in_time` TIME NULL DEFAULT NULL,
        `notes` VARCHAR(255) NULL DEFAULT NULL,
        `recorded_by` VARCHAR(100) NULL DEFAULT 'Admin',
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- 2. Deduplicate existing records if table already existed (safety check)
    DELETE t1 FROM `teacher_attendance` t1
    INNER JOIN `teacher_attendance` t2 
    WHERE t1.teacher_id = t2.teacher_id 
      AND t1.attendance_date = t2.attendance_date 
      AND t1.id < t2.id;

    -- 3. Add UNIQUE KEY on (teacher_id, attendance_date) if missing
    SELECT COUNT(*) INTO idx_exists 
    FROM information_schema.STATISTICS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_attendance' AND INDEX_NAME = 'unique_teacher_date';
    IF idx_exists = 0 THEN
        ALTER TABLE `teacher_attendance` ADD UNIQUE KEY `unique_teacher_date` (`teacher_id`, `attendance_date`);
    END IF;

    -- 4. Add Index on (attendance_date, status) if missing
    SELECT COUNT(*) INTO idx_exists 
    FROM information_schema.STATISTICS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_attendance' AND INDEX_NAME = 'idx_tatt_date_status';
    IF idx_exists = 0 THEN
        ALTER TABLE `teacher_attendance` ADD KEY `idx_tatt_date_status` (`attendance_date`, `status`);
    END IF;

    -- 5. Add Foreign Key fk_tatt_teacher if missing
    SELECT COUNT(*) INTO fk_exists 
    FROM information_schema.TABLE_CONSTRAINTS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_attendance' AND CONSTRAINT_NAME = 'fk_tatt_teacher';
    IF fk_exists = 0 THEN
        ALTER TABLE `teacher_attendance` ADD CONSTRAINT `fk_tatt_teacher` 
            FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE;
    END IF;

    -- 6. Insert initial seed attendance records for active teachers if table is currently empty
    SELECT COUNT(*) INTO tbl_exists FROM `teacher_attendance`;
    IF tbl_exists = 0 THEN
        -- Seed today's attendance for existing active teachers
        INSERT INTO `teacher_attendance` (`teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`)
        SELECT `id`, CURDATE(), 'Present', '08:00:00', 'On time morning arrival', 'Admin'
        FROM `teachers` WHERE `status` = 'Active' LIMIT 3;

        -- Seed 1 Late and 1 Leave if enough teachers exist
        INSERT INTO `teacher_attendance` (`teacher_id`, `attendance_date`, `status`, `check_in_time`, `notes`, `recorded_by`)
        SELECT `id`, CURDATE(), 'Late', '08:35:00', 'Traffic congestion', 'Admin'
        FROM `teachers` WHERE `status` = 'Active' ORDER BY `id` DESC LIMIT 1;
    END IF;

END$$

DELIMITER ;

-- Execute Migration
CALL `migrate_teacher_attendance_system`();

-- Clean up
DROP PROCEDURE IF EXISTS `migrate_teacher_attendance_system`;
