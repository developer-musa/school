<?php
/**
 * Exam & Results Module - Helper Functions
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/init_db.php';

/**
 * Get standard classes list
 */
function get_exam_classes_list($pdo = null) {
    $standard = get_classes_list();
    if ($pdo) {
        try {
            $stmt = $pdo->query("SELECT DISTINCT class FROM students WHERE class IS NOT NULL AND class != '' ORDER BY class ASC");
            $dbClasses = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($dbClasses)) {
                $merged = array_unique(array_merge($standard, $dbClasses));
                return array_values($merged);
            }
        } catch (PDOException $e) {}
    }
    return $standard;
}

/**
 * Get standard sections list
 */
function get_exam_sections_list($pdo = null) {
    $standard = get_sections_list();
    if ($pdo) {
        try {
            $stmt = $pdo->query("SELECT DISTINCT section FROM students WHERE section IS NOT NULL AND section != '' ORDER BY section ASC");
            $dbSections = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($dbSections)) {
                $merged = array_unique(array_merge($standard, $dbSections));
                return array_values($merged);
            }
        } catch (PDOException $e) {}
    }
    return $standard;
}

/**
 * Get default academic years (current year ± 2)
 */
function get_academic_years() {
    $currYear = (int)date('Y');
    return [
        ($currYear + 1) . '-' . ($currYear + 2),
        $currYear . '-' . ($currYear + 1),
        ($currYear - 1) . '-' . $currYear,
        ($currYear - 2) . '-' . ($currYear - 1),
    ];
}

/**
 * Get standard subjects pool (combining teacher subjects and common curriculum)
 */
function get_exam_standard_subjects($pdo = null) {
    $pool = [
        'English',
        'Mathematics',
        'Urdu',
        'Science',
        'Physics',
        'Chemistry',
        'Biology',
        'Computer Science',
        'Islamiat',
        'Social Studies',
        'General Science',
        'Pakistan Studies',
        'Art / Drawing'
    ];
    if ($pdo) {
        try {
            $stmt = $pdo->query("SELECT DISTINCT subject FROM teachers WHERE subject IS NOT NULL AND subject != '' ORDER BY subject ASC");
            $teacherSubjects = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($teacherSubjects)) {
                $pool = array_unique(array_merge($pool, $teacherSubjects));
            }
        } catch (PDOException $e) {}
    }
    sort($pool);
    return array_values($pool);
}

/**
 * Calculate grade and grade point from percentage
 */
function calculate_grade($percentage) {
    $p = round((float)$percentage, 2);
    $passPct = (float)get_setting('passing_percentage', 40);
    if ($p >= 90) return ['grade' => 'A+', 'gpa' => '4.0', 'remarks' => 'Outstanding', 'badge_class' => 'badge-success'];
    if ($p >= 80) return ['grade' => 'A',  'gpa' => '3.7', 'remarks' => 'Excellent',   'badge_class' => 'badge-success'];
    if ($p >= 70) return ['grade' => 'B',  'gpa' => '3.0', 'remarks' => 'Very Good',   'badge_class' => 'badge-primary'];
    if ($p >= 60) return ['grade' => 'C',  'gpa' => '2.5', 'remarks' => 'Good',        'badge_class' => 'badge-info'];
    if ($p >= 50) return ['grade' => 'D',  'gpa' => '2.0', 'remarks' => 'Fair',        'badge_class' => 'badge-warning'];
    if ($p >= $passPct) return ['grade' => 'E',  'gpa' => '1.0', 'remarks' => 'Pass',        'badge_class' => 'badge-warning'];
    return               ['grade' => 'F',  'gpa' => '0.0', 'remarks' => 'Fail',        'badge_class' => 'badge-danger'];
}

/**
 * Format status badge
 */
function format_exam_status_badge($status) {
    switch (strtolower($status)) {
        case 'completed':
            return '<span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Completed</span>';
        case 'in progress':
            return '<span class="badge badge-info"><i class="fa-solid fa-spinner fa-spin"></i> In Progress</span>';
        case 'draft':
        default:
            return '<span class="badge badge-warning"><i class="fa-solid fa-pen-ruler"></i> Draft</span>';
    }
}
