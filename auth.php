<?php
/**
 * School Management System - Authentication Guard
 * Protects all administrative and portal pages and actions
 */

// Ensure configuration is loaded
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/config.php';
}

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Require any authenticated user (Admin or Teacher)
 */
function require_auth() {
    if (!is_logged_in()) {
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
                  (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isAjax) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Session expired or unauthorized. Please log in.']);
            exit;
        }

        set_flash('warning', 'Please log in with your credentials to access the portal.');
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

/**
 * Require Administrator Privileges
 */
function require_admin() {
    if (!is_admin()) {
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
                  (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isAjax) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Administrative privileges required.']);
            exit;
        }

        if (is_teacher()) {
            set_flash('danger', 'Access restricted: Administrative privileges are required for this section.');
            header('Location: ' . BASE_URL . '/attendance/index.php');
            exit;
        }

        set_flash('warning', 'Please log in with your admin credentials to access the portal.');
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

/**
 * Require Teacher Privileges
 */
function require_teacher() {
    if (!is_teacher()) {
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
                  (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isAjax) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Teacher privileges required.']);
            exit;
        }

        set_flash('warning', 'Teacher credentials required to access this portal.');
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

// In CLI mode, skip web session guards
if (php_sapi_name() === 'cli') {
    return;
}

// Automatic Route-Aware Security Guard:
// Pages that permit teachers (Attendance index, take, reports, and API) require general authentication.
// All other administrative sections (Students, Teachers, Fees, Dashboard, Manage Assignments) strictly require admin.
$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$teacherPermittedEndpoints = [
    '/attendance/index.php',
    '/attendance/take.php',
    '/attendance/reports.php',
    '/attendance/register.php',
    '/api/attendance.php',
    '/teacher_attendance/index.php',
    '/teacher_attendance/my_attendance.php',
    '/teacher_attendance/register.php',
    '/api/teacher_attendance.php',
    '/timetable/class_timetable.php',
    '/timetable/teacher_timetable.php',
    '/settings/users.php'
];

$isTeacherPermitted = false;
foreach ($teacherPermittedEndpoints as $endpoint) {
    if (substr($currentScript, -strlen($endpoint)) === $endpoint) {
        $isTeacherPermitted = true;
        break;
    }
}

// If visiting an attendance page allowed for teachers, require general login (Admin or Teacher).
// Otherwise, require full admin privileges (blocking unauthorized teachers from students, teachers, fees, dashboard).
if ($isTeacherPermitted) {
    if (substr($currentScript, -strlen('/api/attendance.php')) !== '/api/attendance.php' &&
        substr($currentScript, -strlen('/api/teacher_attendance.php')) !== '/api/teacher_attendance.php') {
        require_auth();
    }
} else {
    require_admin();
}
