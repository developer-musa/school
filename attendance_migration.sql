-- ========================================================================
-- School Management System - Safe Attendance Migration
-- Compatible with MySQL 5.7+, MySQL 8.0+, and MariaDB 10.3+ (XAMPP)
-- ========================================================================

USE `school`;

DELIMITER $$

DROP PROCEDURE IF EXISTS `migrate_school_attendance_system`$$

CREATE PROCEDURE `migrate_school_attendance_system`()
BEGIN
    DECLARE col_count INT;
    DECLARE idx_count INT;
    DECLARE fk_count INT;

    -- 1. Unify Database Collations
    ALTER TABLE `students` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    ALTER TABLE `teachers` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

    -- 2. Upgrade `teachers` Table with Login Credentials (if not present)
    SELECT COUNT(*) INTO col_count 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teachers' AND COLUMN_NAME = 'username';
    IF col_count = 0 THEN
        ALTER TABLE `teachers` ADD COLUMN `username` VARCHAR(50) NULL AFTER `email`;
    END IF;

    SELECT COUNT(*) INTO col_count 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teachers' AND COLUMN_NAME = 'password_hash';
    IF col_count = 0 THEN
        ALTER TABLE `teachers` ADD COLUMN `password_hash` VARCHAR(255) NULL AFTER `username`;
    END IF;

    -- Check and add unique index on teachers.username
    SELECT COUNT(*) INTO idx_count 
    FROM information_schema.STATISTICS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teachers' AND INDEX_NAME = 'unique_teacher_username';
    IF idx_count = 0 THEN
        ALTER TABLE `teachers` ADD UNIQUE KEY `unique_teacher_username` (`username`);
    END IF;

    -- 3. Create `teacher_classes` Table (if missing)
    CREATE TABLE IF NOT EXISTS `teacher_classes` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `teacher_id` INT(11) NOT NULL,
        `class` VARCHAR(50) NOT NULL,
        `section` VARCHAR(50) NOT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- Add unique constraint on teacher_classes (teacher_id, class, section) if missing
    SELECT COUNT(*) INTO idx_count 
    FROM information_schema.STATISTICS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_classes' AND INDEX_NAME = 'unique_teacher_class_section';
    IF idx_count = 0 THEN
        ALTER TABLE `teacher_classes` ADD UNIQUE KEY `unique_teacher_class_section` (`teacher_id`, `class`, `section`);
    END IF;

    -- Add foreign key fk_tc_teacher if missing
    SELECT COUNT(*) INTO fk_count 
    FROM information_schema.TABLE_CONSTRAINTS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_classes' AND CONSTRAINT_NAME = 'fk_tc_teacher';
    IF fk_count = 0 THEN
        ALTER TABLE `teacher_classes` ADD CONSTRAINT `fk_tc_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE;
    END IF;

    -- 4. Create `attendance` Table (if missing)
    CREATE TABLE IF NOT EXISTS `attendance` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `student_id` INT(11) NOT NULL,
        `attendance_date` DATE NOT NULL,
        `class` VARCHAR(50) NOT NULL,
        `section` VARCHAR(50) NOT NULL,
        `teacher_id` INT(11) NULL,
        `status` ENUM('Present', 'Absent', 'Late', 'Leave') NOT NULL DEFAULT 'Present',
        `remarks` VARCHAR(255) NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- Verify and add missing columns to `attendance` table if table pre-existed with older schema
    SELECT COUNT(*) INTO col_count 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'class';
    IF col_count = 0 THEN
        ALTER TABLE `attendance` ADD COLUMN `class` VARCHAR(50) NOT NULL AFTER `attendance_date`;
    END IF;

    SELECT COUNT(*) INTO col_count 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'section';
    IF col_count = 0 THEN
        ALTER TABLE `attendance` ADD COLUMN `section` VARCHAR(50) NOT NULL AFTER `class`;
    END IF;

    SELECT COUNT(*) INTO col_count 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'teacher_id';
    IF col_count = 0 THEN
        ALTER TABLE `attendance` ADD COLUMN `teacher_id` INT(11) NULL AFTER `section`;
    END IF;

    SELECT COUNT(*) INTO col_count 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'remarks';
    IF col_count = 0 THEN
        ALTER TABLE `attendance` ADD COLUMN `remarks` VARCHAR(255) NULL AFTER `status`;
    END IF;

    SELECT COUNT(*) INTO col_count 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'updated_at';
    IF col_count = 0 THEN
        ALTER TABLE `attendance` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;
    END IF;

    -- Ensure status ENUM has all 4 valid states
    ALTER TABLE `attendance` MODIFY COLUMN `status` ENUM('Present', 'Absent', 'Late', 'Leave') NOT NULL DEFAULT 'Present';

    -- 5. Deduplicate existing attendance records before adding unique constraint (keeps newest record per student & date)
    DELETE a1 FROM `attendance` a1
    INNER JOIN `attendance` a2 
    WHERE a1.student_id = a2.student_id 
      AND a1.attendance_date = a2.attendance_date 
      AND a1.id < a2.id;

    -- Add UNIQUE KEY `unique_student_date` on (student_id, attendance_date) if missing
    SELECT COUNT(*) INTO idx_count 
    FROM information_schema.STATISTICS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND INDEX_NAME = 'unique_student_date';
    IF idx_count = 0 THEN
        ALTER TABLE `attendance` ADD UNIQUE KEY `unique_student_date` (`student_id`, `attendance_date`);
    END IF;

    -- Add index on (class, section, attendance_date) if missing
    SELECT COUNT(*) INTO idx_count 
    FROM information_schema.STATISTICS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND INDEX_NAME = 'idx_att_class_sec_date';
    IF idx_count = 0 THEN
        ALTER TABLE `attendance` ADD KEY `idx_att_class_sec_date` (`class`, `section`, `attendance_date`);
    END IF;

    -- Add foreign key fk_att_student if missing
    SELECT COUNT(*) INTO fk_count 
    FROM information_schema.TABLE_CONSTRAINTS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND CONSTRAINT_NAME = 'fk_att_student';
    IF fk_count = 0 THEN
        ALTER TABLE `attendance` ADD CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;
    END IF;

    -- Add foreign key fk_att_teacher if missing
    SELECT COUNT(*) INTO fk_count 
    FROM information_schema.TABLE_CONSTRAINTS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND CONSTRAINT_NAME = 'fk_att_teacher';
    IF fk_count = 0 THEN
        ALTER TABLE `attendance` ADD CONSTRAINT `fk_att_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL;
    END IF;

END$$

DELIMITER ;

-- Execute Migration
CALL `migrate_school_attendance_system`();

-- Clean up migration procedure
DROP PROCEDURE IF EXISTS `migrate_school_attendance_system`;
