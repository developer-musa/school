<?php
/**
 * School Management System - RESTful Attendance API
 * Provides JSON data endpoints for Web Application AJAX and Teacher Mobile PWA.
 */
require_once __DIR__ . '/../config.php';

// Set JSON response headers
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
}

// Ensure session is started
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

// Parse request payload (supports JSON body or standard $_POST)
$rawInput = file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true);
$requestData = is_array($jsonInput) ? $jsonInput : $_POST;

$action = trim($_GET['action'] ?? ($requestData['action'] ?? ''));

try {
    // ========================================================================
    // PUBLIC ACTION: login (Teacher or Admin API Authentication)
    // ========================================================================
    if ($action === 'login') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            api_response(false, null, 405, 'Method not allowed. Use POST for authentication.');
        }

        $username = trim($requestData['username'] ?? '');
        $password = (string)($requestData['password'] ?? '');

        if ($username === '' || $password === '') {
            api_response(false, null, 400, 'Username/Email and Password are required.');
        }

        // 1. Check Admin Account
        $adminStmt = $pdo->prepare("SELECT id, username, password_hash, full_name FROM admins WHERE username = :u LIMIT 1");
        $adminStmt->execute([':u' => $username]);
        $admin = $adminStmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_id']        = (int)$admin['id'];
            $_SESSION['admin_username']  = $admin['username'];
            $_SESSION['admin_name']      = $admin['full_name'];
            $_SESSION['user_role']       = 'admin';

            api_response(true, [
                'message' => 'Admin login successful.',
                'user' => [
                    'id'       => (int)$admin['id'],
                    'role'     => 'admin',
                    'name'     => $admin['full_name'],
                    'username' => $admin['username']
                ]
            ]);
        }

        // 2. Check Teacher Account
        $teacherStmt = $pdo->prepare("
            SELECT id, teacher_name, email, username, password_hash, subject, status 
            FROM teachers 
            WHERE (username = :u1 OR email = :u2) 
            LIMIT 1
        ");
        $teacherStmt->execute([':u1' => $username, ':u2' => $username]);
        $teacher = $teacherStmt->fetch();

        if ($teacher && !empty($teacher['password_hash']) && password_verify($password, $teacher['password_hash'])) {
            if ($teacher['status'] !== 'Active') {
                api_response(false, null, 403, 'Your teacher account is currently inactive. Please contact administration.');
            }

            session_regenerate_id(true);
            $_SESSION['teacher_logged_in'] = true;
            $_SESSION['teacher_id']        = (int)$teacher['id'];
            $_SESSION['teacher_name']      = $teacher['teacher_name'];
            $_SESSION['teacher_username']  = $teacher['username'];
            $_SESSION['teacher_email']     = $teacher['email'];
            $_SESSION['teacher_subject']   = $teacher['subject'];
            $_SESSION['user_role']         = 'teacher';

            $assigned = get_teacher_assigned_classes((int)$teacher['id']);

            api_response(true, [
                'message' => 'Teacher login successful.',
                'user' => [
                    'id'       => (int)$teacher['id'],
                    'role'     => 'teacher',
                    'name'     => $teacher['teacher_name'],
                    'username' => $teacher['username'],
                    'email'    => $teacher['email'],
                    'subject'  => $teacher['subject']
                ],
                'assigned_classes' => $assigned
            ]);
        }

        api_response(false, null, 401, 'Invalid username/email or password.');
    }

    // ========================================================================
    // PUBLIC ACTION: logout
    // ========================================================================
    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        session_destroy();
        api_response(true, ['message' => 'Logged out successfully.']);
    }

    // ========================================================================
    // AUTHENTICATION GUARD FOR PROTECTED ACTIONS
    // Supports existing PHP Session or HTTP Basic Authentication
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
        // Check for HTTP Basic Auth header
        $authUser = $_SERVER['PHP_AUTH_USER'] ?? '';
        $authPass = $_SERVER['PHP_AUTH_PW'] ?? '';

        if ($authUser !== '' && $authPass !== '') {
            // Check Admin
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
                // Check Teacher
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

    // ========================================================================
    // PROTECTED API ACTIONS
    // ========================================================================
    switch ($action) {
        // ------------------------------------------------------------------
        // ACTION: me (Get Current Authenticated User)
        // ------------------------------------------------------------------
        case 'me':
            $data = ['user' => $authenticatedUser];
            if ($authenticatedUser['role'] === 'teacher') {
                $data['assigned_classes'] = get_teacher_assigned_classes($authenticatedUser['id']);
            }
            api_response(true, $data);
            break;

        // ------------------------------------------------------------------
        // ACTION: my_classes (Get permitted classes for teacher or all for admin)
        // ------------------------------------------------------------------
        case 'my_classes':
            if ($authenticatedUser['role'] === 'teacher') {
                $stmt = $pdo->prepare("
                    SELECT tc.class, tc.section, COUNT(DISTINCT s.id) AS student_count
                    FROM teacher_classes tc
                    LEFT JOIN students s ON s.class = tc.class AND s.section = tc.section
                    WHERE tc.teacher_id = :tid
                    GROUP BY tc.class, tc.section
                    ORDER BY tc.class ASC, tc.section ASC
                ");
                $stmt->execute([':tid' => $authenticatedUser['id']]);
                $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                // Admin gets all classes Class 1 to 12
                $classes = [];
                $classesList = ['Class 1', 'Class 2', 'Class 3', 'Class 4', 'Class 5', 'Class 6', 'Class 7', 'Class 8', 'Class 9', 'Class 10', 'Class 11', 'Class 12'];
                foreach ($classesList as $c) {
                    foreach (['A', 'B'] as $sec) {
                        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE class = :c AND section = :s");
                        $cntStmt->execute([':c' => $c, ':s' => $sec]);
                        $cnt = (int)$cntStmt->fetchColumn();
                        $classes[] = [
                            'class'         => $c,
                            'section'       => $sec,
                            'student_count' => $cnt
                        ];
                    }
                }
            }

            api_response(true, [
                'user'    => $authenticatedUser,
                'classes' => $classes
            ]);
            break;

        // ------------------------------------------------------------------
        // ACTION: class_students (Retrieve students with attendance status)
        // ------------------------------------------------------------------
        case 'class_students':
            $class = trim($_GET['class'] ?? ($requestData['class'] ?? ''));
            $section = trim($_GET['section'] ?? ($requestData['section'] ?? ''));
            $date = trim($_GET['date'] ?? ($requestData['date'] ?? date('Y-m-d')));

            if ($class === '' || $section === '') {
                api_response(false, null, 400, 'Class and Section are required.');
            }

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = date('Y-m-d');
            }

            // Security Authorization: Teachers can only view assigned classes
            if ($authenticatedUser['role'] === 'teacher') {
                if (!is_teacher_assigned_to_class($authenticatedUser['id'], $class, $section)) {
                    api_response(false, null, 403, 'Access Denied: You are not assigned to ' . $class . ' Section ' . $section . '.');
                }
            }

            // Fetch enrolled students
            $stStmt = $pdo->prepare("
                SELECT id, student_name, father_name, roll_number, student_photo
                FROM students
                WHERE class = :cls AND section = :sec
                ORDER BY CAST(roll_number AS UNSIGNED) ASC, student_name ASC
            ");
            $stStmt->execute([':cls' => $class, ':sec' => $section]);
            $rawStudents = $stStmt->fetchAll(PDO::FETCH_ASSOC);

            // Fetch existing attendance for this date
            $attStmt = $pdo->prepare("
                SELECT student_id, status, remarks, updated_at
                FROM attendance
                WHERE class = :cls AND section = :sec AND attendance_date = :dt
            ");
            $attStmt->execute([':cls' => $class, ':sec' => $section, ':dt' => $date]);
            $existing = $attStmt->fetchAll(PDO::FETCH_ASSOC);
            $existingMap = [];
            foreach ($existing as $e) {
                $existingMap[$e['student_id']] = $e;
            }

            $students = [];
            foreach ($rawStudents as $st) {
                $sid = (int)$st['id'];
                $att = $existingMap[$sid] ?? null;
                $photo = get_student_avatar($st['student_photo']);

                $students[] = [
                    'id'           => $sid,
                    'student_name' => $st['student_name'],
                    'father_name'  => $st['father_name'],
                    'roll_number'  => $st['roll_number'],
                    'photo_url'    => $photo,
                    'status'       => $att ? $att['status'] : 'Present',
                    'remarks'      => $att ? ($att['remarks'] ?? '') : '',
                    'is_marked'    => ($att !== null)
                ];
            }

            api_response(true, [
                'class'     => $class,
                'section'   => $section,
                'date'      => $date,
                'is_marked' => !empty($existingMap),
                'total'     => count($students),
                'students'  => $students
            ]);
            break;

        // ------------------------------------------------------------------
        // ACTION: save_attendance (Submit / Update Attendance Safely)
        // ------------------------------------------------------------------
        case 'save_attendance':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                api_response(false, null, 405, 'Method not allowed. Use POST.');
            }

            $date = trim($requestData['attendance_date'] ?? ($requestData['date'] ?? ''));
            $class = trim($requestData['class'] ?? '');
            $section = trim($requestData['section'] ?? '');
            $records = $requestData['attendance'] ?? [];
            $generalNotes = trim($requestData['general_notes'] ?? '');

            // Validations
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                api_response(false, null, 400, 'Invalid attendance date format (YYYY-MM-DD required).');
            }
            if ($date > date('Y-m-d')) {
                api_response(false, null, 400, 'Attendance cannot be marked for future dates.');
            }
            if ($class === '' || $section === '') {
                api_response(false, null, 400, 'Class and Section are required.');
            }

            // Security Authorization: Teachers can only mark their assigned classes
            if ($authenticatedUser['role'] === 'teacher') {
                if (!is_teacher_assigned_to_class($authenticatedUser['id'], $class, $section)) {
                    api_response(false, null, 403, 'Unauthorized: You are not assigned to ' . $class . ' Section ' . $section . '.');
                }
            }

            // Verify enrolled students
            $validStmt = $pdo->prepare("SELECT id FROM students WHERE class = :cls AND section = :sec");
            $validStmt->execute([':cls' => $class, ':sec' => $section]);
            $validIds = $validStmt->fetchAll(PDO::FETCH_COLUMN);

            if (empty($validIds)) {
                api_response(false, null, 400, 'No students enrolled in ' . $class . ' Section ' . $section . '.');
            }

            $pdo->beginTransaction();

            $upsert = $pdo->prepare("
                INSERT INTO attendance 
                    (student_id, attendance_date, class, section, teacher_id, status, remarks)
                VALUES 
                    (:sid, :dt, :cls, :sec, :tid, :st, :rem)
                ON DUPLICATE KEY UPDATE
                    class = VALUES(class),
                    section = VALUES(section),
                    teacher_id = VALUES(teacher_id),
                    status = VALUES(status),
                    remarks = VALUES(remarks),
                    updated_at = CURRENT_TIMESTAMP
            ");

            $counts = ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Leave' => 0];

            foreach ($validIds as $sid) {
                $status = 'Present';
                $rem = $generalNotes;

                // Support both associative mapping and array of objects
                if (isset($records[$sid])) {
                    $item = $records[$sid];
                    $status = $item['status'] ?? 'Present';
                    $rem = trim($item['remarks'] ?? $generalNotes);
                } elseif (is_array($records)) {
                    foreach ($records as $item) {
                        if (isset($item['student_id']) && (int)$item['student_id'] === (int)$sid) {
                            $status = $item['status'] ?? 'Present';
                            $rem = trim($item['remarks'] ?? $generalNotes);
                            break;
                        }
                    }
                }

                if (!in_array($status, ['Present', 'Absent', 'Late', 'Leave'], true)) {
                    $status = 'Present';
                }

                $upsert->execute([
                    ':sid' => $sid,
                    ':dt'  => $date,
                    ':cls' => $class,
                    ':sec' => $section,
                    ':tid' => ($authenticatedUser['role'] === 'teacher' ? $authenticatedUser['id'] : null),
                    ':st'  => $status,
                    ':rem' => ($rem !== '' ? $rem : null)
                ]);

                $counts[$status]++;
            }

            $pdo->commit();

            api_response(true, [
                'message' => 'Attendance successfully saved.',
                'date'    => $date,
                'class'   => $class,
                'section' => $section,
                'counts'  => $counts,
                'total'   => array_sum($counts)
            ]);
            break;

        // ------------------------------------------------------------------
        // ACTION: summary (Get overview metrics)
        // ------------------------------------------------------------------
        case 'summary':
            $date = trim($_GET['date'] ?? ($requestData['date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = date('Y-m-d');
            }

            if ($authenticatedUser['role'] === 'teacher') {
                // Summary only for classes assigned to this teacher
                $sumStmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) AS total_marked,
                        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                        SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
                        SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) AS late_count,
                        SUM(CASE WHEN a.status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
                    FROM attendance a
                    INNER JOIN teacher_classes tc ON tc.class = a.class AND tc.section = a.section
                    WHERE a.attendance_date = :dt AND tc.teacher_id = :tid
                ");
                $sumStmt->execute([':dt' => $date, ':tid' => $authenticatedUser['id']]);
            } else {
                // School-wide summary for admin
                $sumStmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) AS total_marked,
                        SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                        SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
                        SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count,
                        SUM(CASE WHEN status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
                    FROM attendance
                    WHERE attendance_date = :dt
                ");
                $sumStmt->execute([':dt' => $date]);
            }
            $stats = $sumStmt->fetch(PDO::FETCH_ASSOC);

            api_response(true, [
                'date'  => $date,
                'stats' => [
                    'total'   => (int)($stats['total_marked'] ?? 0),
                    'present' => (int)($stats['present_count'] ?? 0),
                    'absent'  => (int)($stats['absent_count'] ?? 0),
                    'late'    => (int)($stats['late_count'] ?? 0),
                    'leave'   => (int)($stats['leave_count'] ?? 0)
                ]
            ]);
            break;

        default:
            api_response(false, null, 400, 'Invalid action. Supported actions: login, logout, me, my_classes, class_students, save_attendance, summary.');
            break;
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_response(false, null, 500, 'Server Error: ' . $e->getMessage());
}
