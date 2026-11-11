<?php
/**
 * Teacher Attendance System - RESTful API Endpoint
 * Provides JSON data endpoints for Web AJAX and Future Teacher Mobile PWA.
 */
require_once __DIR__ . '/../config.php';

// Set JSON headers
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
}

// Start session if not active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Helper: send standard JSON response and exit
function api_response(bool $success, $data = null, int $statusCode = 200, string $error = '') {
    http_response_code($statusCode);
    $response = ['success' => $success];
    if (!$success && $error !== '') {
        $response['error'] = $error;
    }
    if ($data !== null) {
        if (is_array($data)) {
            $response = array_merge($response, $data);
        } else {
            $response['data'] = $data;
        }
    }
    echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Parse request body
$rawInput = file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true);
$requestData = is_array($jsonInput) ? $jsonInput : $_POST;

$action = trim($_GET['action'] ?? ($requestData['action'] ?? ''));

// ========================================================================
// AUTHENTICATION GUARD
// ========================================================================
$authenticatedUser = null;

if (is_admin()) {
    $authenticatedUser = [
        'role' => 'admin',
        'id'   => (int)($_SESSION['admin_id'] ?? 1),
        'name' => $_SESSION['admin_name'] ?? 'Administrator'
    ];
} elseif (is_teacher()) {
    $authenticatedUser = [
        'role'    => 'teacher',
        'id'      => (int)($_SESSION['teacher_id'] ?? 0),
        'name'    => $_SESSION['teacher_name'] ?? 'Teacher',
        'subject' => $_SESSION['teacher_subject'] ?? ''
    ];
} else {
    // Check Basic Auth header
    $authUser = $_SERVER['PHP_AUTH_USER'] ?? '';
    $authPass = $_SERVER['PHP_AUTH_PW'] ?? '';

    if ($authUser !== '' && $authPass !== '') {
        // Admin
        $aCheck = $pdo->prepare("SELECT id, username, password_hash, full_name FROM admins WHERE username = :u LIMIT 1");
        $aCheck->execute([':u' => $authUser]);
        $adm = $aCheck->fetch();
        if ($adm && password_verify($authPass, $adm['password_hash'])) {
            $authenticatedUser = [
                'role' => 'admin',
                'id'   => (int)$adm['id'],
                'name' => $adm['full_name']
            ];
        } else {
            // Teacher
            $tCheck = $pdo->prepare("SELECT id, teacher_name, password_hash, subject, status FROM teachers WHERE (username = :u OR email = :u) LIMIT 1");
            $tCheck->execute([':u' => $authUser]);
            $tch = $tCheck->fetch();
            if ($tch && password_verify($authPass, $tch['password_hash']) && $tch['status'] === 'Active') {
                $authenticatedUser = [
                    'role'    => 'teacher',
                    'id'      => (int)$tch['id'],
                    'name'    => $tch['teacher_name'],
                    'subject' => $tch['subject']
                ];
            }
        }
    }
}

if (!$authenticatedUser) {
    api_response(false, null, 401, 'Unauthorized access. Please log in or provide valid credentials.');
}

try {
    switch ($action) {
        // ------------------------------------------------------------------
        // ACTION: my_attendance (Teacher views their own records)
        // ------------------------------------------------------------------
        case 'my_attendance':
            if ($authenticatedUser['role'] === 'teacher') {
                $teacherId = $authenticatedUser['id'];
            } else {
                // Admin can view any teacher by specifying teacher_id
                $teacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
                if ($teacherId <= 0) {
                    api_response(false, null, 400, 'Teacher ID is required for administrative lookup.');
                }
            }

            $startDate = trim($_GET['start_date'] ?? date('Y-m-01'));
            $endDate = trim($_GET['end_date'] ?? date('Y-m-d'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) $startDate = date('Y-m-01');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) $endDate = date('Y-m-d');

            // Summary metrics
            $sumStmt = $pdo->prepare("
                SELECT 
                    COUNT(*) AS total_days,
                    SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                    SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
                    SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count,
                    SUM(CASE WHEN status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
                FROM teacher_attendance
                WHERE teacher_id = :tid AND attendance_date BETWEEN :sd AND :ed
            ");
            $sumStmt->execute([':tid' => $teacherId, ':sd' => $startDate, ':ed' => $endDate]);
            $stats = $sumStmt->fetch(PDO::FETCH_ASSOC);

            $totalDays = (int)($stats['total_days'] ?? 0);
            $present = (int)($stats['present_count'] ?? 0);
            $absent = (int)($stats['absent_count'] ?? 0);
            $late = (int)($stats['late_count'] ?? 0);
            $leave = (int)($stats['leave_count'] ?? 0);
            $rate = ($totalDays > 0) ? round((($present + $late) / $totalDays) * 100, 1) : 0;

            // Records
            $logStmt = $pdo->prepare("
                SELECT id, attendance_date, status, check_in_time, notes, recorded_by, updated_at
                FROM teacher_attendance
                WHERE teacher_id = :tid AND attendance_date BETWEEN :sd AND :ed
                ORDER BY attendance_date DESC
            ");
            $logStmt->execute([':tid' => $teacherId, ':sd' => $startDate, ':ed' => $endDate]);
            $records = $logStmt->fetchAll(PDO::FETCH_ASSOC);

            api_response(true, [
                'teacher_id' => $teacherId,
                'period'     => ['start_date' => $startDate, 'end_date' => $endDate],
                'summary'    => [
                    'total_days' => $totalDays,
                    'present'    => $present,
                    'absent'     => $absent,
                    'late'       => $late,
                    'leave'      => $leave,
                    'rate'       => $rate
                ],
                'records'    => $records
            ]);
            break;

        // ------------------------------------------------------------------
        // ACTION: daily_roster (Admin views faculty attendance for a date)
        // ------------------------------------------------------------------
        case 'daily_roster':
            if ($authenticatedUser['role'] !== 'admin') {
                api_response(false, null, 403, 'Administrative privileges required to access full faculty roster.');
            }

            $date = trim($_GET['date'] ?? date('Y-m-d'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = date('Y-m-d');
            }

            $stmt = $pdo->prepare("
                SELECT 
                    t.id AS teacher_id, t.teacher_name, t.subject, t.qualification, t.email, t.phone,
                    ta.id AS attendance_id,
                    ta.status,
                    ta.check_in_time,
                    ta.notes,
                    ta.recorded_by
                FROM teachers t
                LEFT JOIN teacher_attendance ta ON ta.teacher_id = t.id AND ta.attendance_date = :dt
                WHERE t.status = 'Active'
                ORDER BY t.teacher_name ASC
            ");
            $stmt->execute([':dt' => $date]);
            $roster = $stmt->fetchAll(PDO::FETCH_ASSOC);

            api_response(true, [
                'date'   => $date,
                'total'  => count($roster),
                'roster' => $roster
            ]);
            break;

        // ------------------------------------------------------------------
        // ACTION: mark_attendance (Admin records / updates attendance)
        // ------------------------------------------------------------------
        case 'mark_attendance':
            if ($authenticatedUser['role'] !== 'admin') {
                api_response(false, null, 403, 'Unauthorized: Teachers cannot modify attendance records.');
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                api_response(false, null, 405, 'Method not allowed. Use POST.');
            }

            $date = trim($requestData['attendance_date'] ?? ($requestData['date'] ?? ''));
            $records = $requestData['attendance'] ?? [];
            $generalNotes = trim($requestData['general_notes'] ?? '');

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                api_response(false, null, 400, 'Invalid attendance date format (YYYY-MM-DD required).');
            }
            if ($date > date('Y-m-d')) {
                api_response(false, null, 400, 'Teacher attendance cannot be marked for future dates.');
            }
            if (empty($records) || !is_array($records)) {
                api_response(false, null, 400, 'No attendance records provided.');
            }

            // Verify active teachers
            $validTeachers = $pdo->query("SELECT id FROM teachers WHERE status = 'Active'")->fetchAll(PDO::FETCH_COLUMN);

            $pdo->beginTransaction();

            $upsert = $pdo->prepare("
                INSERT INTO teacher_attendance 
                    (teacher_id, attendance_date, status, check_in_time, notes, recorded_by)
                VALUES 
                    (:tid, :dt, :st, :cit, :nt, :rb)
                ON DUPLICATE KEY UPDATE
                    status = VALUES(status),
                    check_in_time = VALUES(check_in_time),
                    notes = VALUES(notes),
                    recorded_by = VALUES(recorded_by),
                    updated_at = CURRENT_TIMESTAMP
            ");

            $counts = ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Leave' => 0];

            foreach ($validTeachers as $tid) {
                $status = 'Present';
                $checkIn = null;
                $note = $generalNotes;

                if (isset($records[$tid])) {
                    $item = $records[$tid];
                    $status = $item['status'] ?? 'Present';
                    $checkIn = !empty($item['check_in_time']) ? trim($item['check_in_time']) : null;
                    $note = trim($item['notes'] ?? $generalNotes);
                }

                if (!in_array($status, ['Present', 'Absent', 'Late', 'Leave'], true)) {
                    $status = 'Present';
                }

                if ($checkIn !== null && preg_match('/^([01]\d|2[0-3]):([0-5]\d)/', $checkIn)) {
                    $checkIn = substr($checkIn, 0, 5) . ':00';
                } else {
                    $checkIn = ($status === 'Present' || $status === 'Late') ? '08:00:00' : null;
                }

                $upsert->execute([
                    ':tid' => $tid,
                    ':dt'  => $date,
                    ':st'  => $status,
                    ':cit' => $checkIn,
                    ':nt'  => ($note !== '' ? $note : null),
                    ':rb'  => $authenticatedUser['name']
                ]);

                $counts[$status]++;
            }

            $pdo->commit();

            api_response(true, [
                'message' => 'Teacher attendance successfully saved.',
                'date'    => $date,
                'counts'  => $counts,
                'total'   => array_sum($counts)
            ]);
            break;

        // ------------------------------------------------------------------
        // ACTION: summary (Overview stats)
        // ------------------------------------------------------------------
        case 'summary':
            $date = trim($_GET['date'] ?? date('Y-m-d'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = date('Y-m-d');
            }

            $sumStmt = $pdo->prepare("
                SELECT 
                    COUNT(*) AS total_recorded,
                    SUM(CASE WHEN ta.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                    SUM(CASE WHEN ta.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
                    SUM(CASE WHEN ta.status = 'Late' THEN 1 ELSE 0 END) AS late_count,
                    SUM(CASE WHEN ta.status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
                FROM teacher_attendance ta
                INNER JOIN teachers t ON ta.teacher_id = t.id
                WHERE ta.attendance_date = :dt AND t.status = 'Active'
            ");
            $sumStmt->execute([':dt' => $date]);
            $stats = $sumStmt->fetch(PDO::FETCH_ASSOC);

            $totalActive = (int)$pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'Active'")->fetchColumn();

            api_response(true, [
                'date'           => $date,
                'total_teachers' => $totalActive,
                'stats'          => [
                    'recorded' => (int)($stats['total_recorded'] ?? 0),
                    'present'  => (int)($stats['present_count'] ?? 0),
                    'absent'   => (int)($stats['absent_count'] ?? 0),
                    'late'     => (int)($stats['late_count'] ?? 0),
                    'leave'    => (int)($stats['leave_count'] ?? 0)
                ]
            ]);
            break;

        default:
            api_response(false, null, 400, 'Invalid action. Supported actions: my_attendance, daily_roster, mark_attendance, summary.');
            break;
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_response(false, null, 500, 'Server Error: ' . $e->getMessage());
}
