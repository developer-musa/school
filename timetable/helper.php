<?php
/**
 * Timetable Management Module - Helper Functions & Conflict Engine
 */
require_once __DIR__ . '/../config.php';

/**
 * Initialize timetable database table if not exists
 */
function init_timetable_tables($pdo) {
    static $initialized = false;
    if ($initialized) return true;

    try {
        $pdo->exec("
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
        ");
        $initialized = true;
        return true;
    } catch (PDOException $e) {
        error_log("Timetable init error: " . $e->getMessage());
        return false;
    }
}

// Auto-init on include
init_timetable_tables($pdo);

/**
 * Format 24-hr time to 12-hr display (e.g. 08:30:00 -> 08:30 AM)
 */
function format_time_12hr($timeStr) {
    if (empty($timeStr)) return '-';
    $timestamp = strtotime($timeStr);
    return $timestamp ? date('h:i A', $timestamp) : $timeStr;
}

/**
 * Format start and end time range (e.g. 08:00 AM - 08:45 AM)
 */
function format_time_range($start, $end) {
    if (empty($start) || empty($end)) return '-';
    return format_time_12hr($start) . ' - ' . format_time_12hr($end);
}

/**
 * Get configured school week days
 */
function get_school_week_days($pdo = null) {
    $weekType = get_setting('timetable_week_type', 'mon_sat');
    if ($weekType === 'mon_fri') {
        return ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    } elseif ($weekType === 'all_7') {
        return ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    }
    // Default Monday to Saturday
    return ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
}

/**
 * Get distinct subjects pool combining teacher subjects, standard subjects, and existing timetable entries
 */
function get_timetable_subjects($pdo) {
    $pool = [
        'English',
        'Mathematics',
        'Urdu',
        'General Science',
        'Physics',
        'Chemistry',
        'Biology',
        'Computer Science',
        'Islamiat',
        'Pakistan Studies',
        'Social Studies',
        'Art / Drawing',
        'Physical Education',
        'Ethics / Civics',
        'Arabic',
        'Tarjuma-tul-Quran'
    ];

    try {
        // Teacher primary subjects
        $stmt = $pdo->query("SELECT DISTINCT subject FROM teachers WHERE subject IS NOT NULL AND TRIM(subject) != ''");
        $tSubjects = $stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tSubjects as $ts) {
            $pool[] = ucwords(trim($ts));
        }

        // Existing timetable subjects
        $stmt2 = $pdo->query("SELECT DISTINCT subject FROM timetable WHERE subject IS NOT NULL AND TRIM(subject) != ''");
        $ttSubjects = $stmt2->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ttSubjects as $tts) {
            $pool[] = trim($tts);
        }

        // Exam subjects if any
        $stmt3 = $pdo->query("SELECT DISTINCT subject_name FROM exam_subjects WHERE subject_name IS NOT NULL AND TRIM(subject_name) != ''");
        $exSubjects = $stmt3->fetchAll(PDO::FETCH_COLUMN);
        foreach ($exSubjects as $exs) {
            $pool[] = trim($exs);
        }
    } catch (PDOException $e) {}

    // Deduplicate case-insensitively
    $uniqueMap = [];
    foreach ($pool as $sub) {
        $clean = trim($sub);
        if ($clean !== '') {
            $lower = strtolower($clean);
            if (!isset($uniqueMap[$lower])) {
                $uniqueMap[$lower] = $clean;
            }
        }
    }

    $result = array_values($uniqueMap);
    sort($result, SORT_NATURAL | SORT_FLAG_CASE);
    return $result;
}

/**
 * Get academic sessions list
 */
function get_timetable_academic_sessions($pdo) {
    $current = get_setting('academic_session', '2024-2025');
    $currYear = (int)date('Y');
    $sessions = [
        $current,
        ($currYear) . '-' . ($currYear + 1),
        ($currYear + 1) . '-' . ($currYear + 2),
        ($currYear - 1) . '-' . ($currYear),
        ($currYear - 2) . '-' . ($currYear - 1),
    ];

    try {
        $stmt = $pdo->query("SELECT DISTINCT academic_session FROM timetable WHERE academic_session IS NOT NULL AND academic_session != ''");
        $dbSessions = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $sessions = array_merge($sessions, $dbSessions);
    } catch (PDOException $e) {}

    $sessions = array_values(array_unique(array_filter($sessions)));
    return $sessions;
}

/**
 * Timetable Conflict Detection Engine
 * 
 * Verifies server-side:
 * 1. Start time < End time
 * 2. Class & Section overlap conflict
 * 3. Teacher overlap conflict (unless break period)
 * 4. Room overlap conflict (if room specified and not break)
 * 5. Duplicate period number for same class/section on the same day
 *
 * @param PDO $pdo
 * @param array $data Form data
 * @param int|null $excludeId ID to exclude when editing
 * @return array List of error/conflict messages (empty if valid)
 */
function check_timetable_conflicts($pdo, array $data, $excludeId = null) {
    $errors = [];

    $session    = trim($data['academic_session'] ?? '');
    $class      = trim($data['class'] ?? '');
    $section    = trim($data['section'] ?? '');
    $day        = trim($data['day_of_week'] ?? '');
    $periodNum  = (int)($data['period_number'] ?? 0);
    $startTime  = trim($data['start_time'] ?? '');
    $endTime    = trim($data['end_time'] ?? '');
    $subject    = trim($data['subject'] ?? '');
    $teacherId  = !empty($data['teacher_id']) ? (int)$data['teacher_id'] : null;
    $room       = trim($data['room_number'] ?? '');
    $isBreak    = !empty($data['is_break']) ? 1 : 0;

    // 1. Basic time validation
    if (empty($startTime) || empty($endTime)) {
        $errors[] = "Both Start Time and End Time are required.";
        return $errors;
    }

    $startTimestamp = strtotime("1970-01-01 " . $startTime);
    $endTimestamp   = strtotime("1970-01-01 " . $endTime);

    if (!$startTimestamp || !$endTimestamp) {
        $errors[] = "Invalid time format provided.";
        return $errors;
    }

    if ($endTimestamp <= $startTimestamp) {
        $errors[] = "Invalid Time: End Time (" . format_time_12hr($endTime) . ") must be after Start Time (" . format_time_12hr($startTime) . ").";
    }

    // Convert to standard H:i:s
    $startFormatted = date('H:i:s', $startTimestamp);
    $endFormatted   = date('H:i:s', $endTimestamp);

    // 2. Class & Section Duplicate Period Number Check on the same day
    if ($periodNum > 0 && !empty($class) && !empty($section) && !empty($day)) {
        $pSql = "SELECT id, period_name, subject, start_time, end_time 
                 FROM timetable 
                 WHERE academic_session = :session 
                   AND class = :class 
                   AND section = :section 
                   AND day_of_week = :day 
                   AND period_number = :pnum";
        $pParams = [
            ':session' => $session,
            ':class'   => $class,
            ':section' => $section,
            ':day'     => $day,
            ':pnum'    => $periodNum
        ];
        if ($excludeId) {
            $pSql .= " AND id != :exclude_id";
            $pParams[':exclude_id'] = (int)$excludeId;
        }
        $pStmt = $pdo->prepare($pSql);
        $pStmt->execute($pParams);
        $dupPeriod = $pStmt->fetch();
        if ($dupPeriod) {
            $errors[] = "Duplicate Period Number: Period {$periodNum} is already allocated for {$class} ({$section}) on {$day} ({$dupPeriod['subject']}, " . format_time_range($dupPeriod['start_time'], $dupPeriod['end_time']) . "). Please assign a different period number.";
        }
    }

    // 3. Class & Section Time Overlap Conflict
    // A class and section cannot have two subjects during the same time slot on the same day.
    if (!empty($class) && !empty($section) && !empty($day)) {
        $cSql = "SELECT id, period_number, period_name, subject, start_time, end_time, is_break 
                 FROM timetable 
                 WHERE academic_session = :session 
                   AND class = :class 
                   AND section = :section 
                   AND day_of_week = :day 
                   AND (start_time < :end_time AND end_time > :start_time)";
        $cParams = [
            ':session'    => $session,
            ':class'      => $class,
            ':section'    => $section,
            ':day'        => $day,
            ':start_time' => $startFormatted,
            ':end_time'   => $endFormatted
        ];
        if ($excludeId) {
            $cSql .= " AND id != :exclude_id";
            $cParams[':exclude_id'] = (int)$excludeId;
        }
        $cStmt = $pdo->prepare($cSql);
        $cStmt->execute($cParams);
        $clsConflict = $cStmt->fetch();
        if ($clsConflict) {
            $confLabel = $clsConflict['is_break'] ? 'Break / ' . $clsConflict['subject'] : $clsConflict['subject'];
            $errors[] = "Class Overlap Conflict: {$class} (Section {$section}) already has a period scheduled on {$day} from " . format_time_12hr($clsConflict['start_time']) . " to " . format_time_12hr($clsConflict['end_time']) . " ({$confLabel}, Period #{$clsConflict['period_number']}).";
        }
    }

    // 4. Teacher Time Overlap Conflict (if teacher assigned and not a break)
    if ($teacherId && !$isBreak && !empty($day)) {
        $tSql = "SELECT t.id, t.class, t.section, t.subject, t.period_number, t.start_time, t.end_time, tc.teacher_name 
                 FROM timetable t 
                 JOIN teachers tc ON t.teacher_id = tc.id 
                 WHERE t.day_of_week = :day 
                   AND t.teacher_id = :teacher_id 
                   AND (t.start_time < :end_time AND t.end_time > :start_time)";
        $tParams = [
            ':day'        => $day,
            ':teacher_id' => $teacherId,
            ':start_time' => $startFormatted,
            ':end_time'   => $endFormatted
        ];
        if ($excludeId) {
            $tSql .= " AND t.id != :exclude_id";
            $tParams[':exclude_id'] = (int)$excludeId;
        }
        $tStmt = $pdo->prepare($tSql);
        $tStmt->execute($tParams);
        $tchConflict = $tStmt->fetch();
        if ($tchConflict) {
            $errors[] = "Teacher Conflict: Teacher <strong>" . htmlspecialchars($tchConflict['teacher_name']) . "</strong> is already assigned to <strong>{$tchConflict['class']} ({$tchConflict['section']})</strong> on {$day} from " . format_time_12hr($tchConflict['start_time']) . " to " . format_time_12hr($tchConflict['end_time']) . " ({$tchConflict['subject']}). A teacher cannot teach two classes simultaneously.";
        }
    }

    // 5. Room Time Overlap Conflict (if room number specified and not a break)
    if ($room !== '' && !$isBreak && !empty($day)) {
        $rSql = "SELECT id, class, section, subject, period_number, start_time, end_time, room_number 
                 FROM timetable 
                 WHERE day_of_week = :day 
                   AND LOWER(TRIM(room_number)) = LOWER(TRIM(:room)) 
                   AND (start_time < :end_time AND end_time > :start_time)";
        $rParams = [
            ':day'        => $day,
            ':room'       => $room,
            ':start_time' => $startFormatted,
            ':end_time'   => $endFormatted
        ];
        if ($excludeId) {
            $rSql .= " AND id != :exclude_id";
            $rParams[':exclude_id'] = (int)$excludeId;
        }
        $rStmt = $pdo->prepare($rSql);
        $rStmt->execute($rParams);
        $roomConflict = $rStmt->fetch();
        if ($roomConflict) {
            $errors[] = "Classroom Conflict: Room <strong>" . htmlspecialchars($room) . "</strong> is already occupied by <strong>{$roomConflict['class']} ({$roomConflict['section']})</strong> on {$day} from " . format_time_12hr($roomConflict['start_time']) . " to " . format_time_12hr($roomConflict['end_time']) . " ({$roomConflict['subject']}).";
        }
    }

    return $errors;
}

/**
 * Timetable Conflict Detection for Whole Week
 * 
 * Tests conflict rules for all working school days configured.
 *
 * @param PDO $pdo
 * @param array $data Form data
 * @param array|null $schoolDays Optional custom days array
 * @return array
 */
function check_whole_week_conflicts($pdo, array $data, $schoolDays = null) {
    if ($schoolDays === null) {
        $schoolDays = get_school_week_days($pdo);
    }

    $availableDays = [];
    $conflicts = [];

    foreach ($schoolDays as $day) {
        $dayData = $data;
        $dayData['day_of_week'] = $day;
        $dayErrors = check_timetable_conflicts($pdo, $dayData);
        if (!empty($dayErrors)) {
            $conflicts[$day] = $dayErrors;
        } else {
            $availableDays[] = $day;
        }
    }

    return [
        'working_days'   => $schoolDays,
        'available_days' => $availableDays,
        'conflicts'      => $conflicts,
        'has_conflicts'  => !empty($conflicts),
        'all_conflicted' => empty($availableDays),
        'all_clear'      => empty($conflicts),
    ];
}

/**
 * Persist whole week timetable entries inside a database transaction
 *
 * @param PDO $pdo
 * @param array $formData Form data
 * @param array $targetDays Days to assign
 * @return array ['success' => bool, 'assigned_count' => int, 'assigned_days' => array, 'errors' => array]
 */
function save_whole_week_timetable($pdo, array $formData, array $targetDays) {
    if (empty($targetDays)) {
        return [
            'success' => false,
            'assigned_count' => 0,
            'assigned_days' => [],
            'errors' => ['No working days specified for weekly assignment.']
        ];
    }

    // Re-verify conflicts for target days before saving to ensure atomicity and zero race conditions
    $finalConflicts = [];
    foreach ($targetDays as $day) {
        $dayData = $formData;
        $dayData['day_of_week'] = $day;
        $errs = check_timetable_conflicts($pdo, $dayData);
        if (!empty($errs)) {
            $finalConflicts[$day] = $errs;
        }
    }

    if (!empty($finalConflicts)) {
        $flatErrors = [];
        foreach ($finalConflicts as $d => $errList) {
            foreach ($errList as $e) {
                $flatErrors[] = "{$d}: {$e}";
            }
        }
        return [
            'success' => false,
            'assigned_count' => 0,
            'assigned_days' => [],
            'errors' => $flatErrors
        ];
    }

    $startTimeFormatted = date('H:i:s', strtotime($formData['start_time']));
    $endTimeFormatted   = date('H:i:s', strtotime($formData['end_time']));

    $pdo->beginTransaction();
    try {
        $insStmt = $pdo->prepare("
            INSERT INTO timetable (
                academic_session, class, section, day_of_week, 
                period_number, period_name, is_break, start_time, 
                end_time, subject, teacher_id, room_number
            ) VALUES (
                :academic_session, :class, :section, :day_of_week, 
                :period_number, :period_name, :is_break, :start_time, 
                :end_time, :subject, :teacher_id, :room_number
            )
        ");

        $assignedDays = [];
        foreach ($targetDays as $day) {
            $insStmt->execute([
                ':academic_session' => $formData['academic_session'],
                ':class'            => $formData['class'],
                ':section'          => $formData['section'],
                ':day_of_week'      => $day,
                ':period_number'    => $formData['period_number'],
                ':period_name'      => $formData['period_name'],
                ':is_break'         => $formData['is_break'],
                ':start_time'       => $startTimeFormatted,
                ':end_time'         => $endTimeFormatted,
                ':subject'          => $formData['subject'],
                ':teacher_id'       => $formData['teacher_id'],
                ':room_number'      => !empty($formData['room_number']) ? $formData['room_number'] : null,
            ]);
            $assignedDays[] = $day;
        }

        $pdo->commit();
        return [
            'success' => true,
            'assigned_count' => count($assignedDays),
            'assigned_days' => $assignedDays,
            'errors' => []
        ];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [
            'success' => false,
            'assigned_count' => 0,
            'assigned_days' => [],
            'errors' => ['Database transaction failed: ' . $e->getMessage()]
        ];
    }
}

