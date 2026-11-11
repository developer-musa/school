-- ========================================================================
-- Timetable Management Module Migration Script
-- Database: `school`
-- ========================================================================

USE `school`;

CREATE TABLE IF NOT EXISTS `timetable` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `academic_session` VARCHAR(50) NOT NULL,
    `class` VARCHAR(50) NOT NULL,
    `section` VARCHAR(50) NOT NULL,
    `day_of_week` ENUM('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday') NOT NULL,
    `period_number` INT(11) NOT NULL,
    `period_name` VARCHAR(100) DEFAULT NULL,
    `is_break` TINYINT(1) NOT NULL DEFAULT 0,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `subject` VARCHAR(100) NOT NULL,
    `teacher_id` INT(11) DEFAULT NULL,
    `room_number` VARCHAR(50) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tt_class_day` (`academic_session`, `class`, `section`, `day_of_week`),
    KEY `idx_tt_teacher_day` (`teacher_id`, `day_of_week`),
    KEY `idx_tt_room_day` (`room_number`, `day_of_week`),
    KEY `idx_tt_times` (`day_of_week`, `start_time`, `end_time`),
    CONSTRAINT `fk_timetable_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Optional default settings for school week
INSERT IGNORE INTO `school_settings` (`setting_key`, `setting_value`) VALUES
('timetable_week_type', 'mon_sat'),
('timetable_period_duration', '45');
