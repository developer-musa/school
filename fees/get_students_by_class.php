<?php
/**
 * AJAX Endpoint: Get and search students by class, section, or query for Fee forms
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
global $pdo;

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

$class = trim($_GET['class'] ?? '');
$section = trim($_GET['section'] ?? '');
$search = trim($_GET['search'] ?? ($_GET['q'] ?? ''));
$duesOnly = isset($_GET['dues_only']) && ($_GET['dues_only'] == '1' || $_GET['dues_only'] === 'true');
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

try {
    $where = [];
    $params = [];

    // Filter by single Student ID if requested
    if ($studentId > 0) {
        $where[] = "s.id = :student_id";
        $params[':student_id'] = $studentId;
    }

    // Filter by Class if provided
    if ($class !== '') {
        $className = is_numeric($class) ? "Class " . $class : $class;
        preg_match('/\d+/', $className, $matches);
        $classNumber = $matches[0] ?? $class;
        $altName = "Grade " . $classNumber;

        $where[] = "(s.class = :c1 OR s.class = :c2 OR s.class = :c3)";
        $params[':c1'] = $className;
        $params[':c2'] = $class;
        $params[':c3'] = $altName;
    }

    // Filter by Section if provided
    if ($section !== '') {
        $where[] = "s.section = :sec";
        $params[':sec'] = $section;
    }

    // Filter by Search Query (Name, ID, Roll Number, Father Name)
    if ($search !== '') {
        // Strip leading '#' if user searched e.g. '#1' and trim extra spaces
        $cleanSearch = trim(ltrim($search, '#'));
        $kw = '%' . $cleanSearch . '%';
        if (is_numeric($cleanSearch)) {
            $where[] = "(s.id = :id_search OR s.roll_number = :roll_search OR s.student_name LIKE :kw1 OR s.father_name LIKE :kw2)";
            $params[':id_search'] = (int)$cleanSearch;
            $params[':roll_search'] = $cleanSearch;
            $params[':kw1'] = $kw;
            $params[':kw2'] = $kw;
        } else {
            $where[] = "(s.student_name LIKE :kw1 OR s.father_name LIKE :kw2 OR s.roll_number LIKE :kw3 OR s.phone LIKE :kw4)";
            $params[':kw1'] = $kw;
            $params[':kw2'] = $kw;
            $params[':kw3'] = $kw;
            $params[':kw4'] = $kw;
        }
    }

    // Filter for Dues Only
    if ($duesOnly) {
        $where[] = "EXISTS (SELECT 1 FROM fees f_due WHERE f_due.student_id = s.id AND f_due.due_amount > 0)";
    }

    // If no filter at all and class is empty and search is empty and studentId is empty, limit results
    $whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

    $sql = "
        SELECT 
            s.id, 
            s.student_name, 
            s.father_name, 
            s.gender, 
            s.class, 
            s.section, 
            s.roll_number, 
            s.phone, 
            s.student_photo,
            s.admission_date,
            s.created_at,
            COALESCE((SELECT SUM(due_amount) FROM fees WHERE student_id = s.id AND due_amount > 0), 0) AS total_due_amount,
            COALESCE((SELECT COUNT(id) FROM fees WHERE student_id = s.id AND due_amount > 0), 0) AS due_records_count
        FROM students s
        {$whereSql}
        ORDER BY 
            s.class ASC, 
            s.section ASC, 
            CAST(s.roll_number AS UNSIGNED) ASC, 
            s.student_name ASC
        LIMIT 100
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format fields for frontend consumption
    $formatted = array_map(function ($st) {
        $photo = !empty($st['student_photo']) && file_exists(UPLOAD_DIR . $st['student_photo'])
            ? UPLOAD_URL . $st['student_photo']
            : null;
        $admDateRaw = !empty($st['admission_date']) ? $st['admission_date'] : ($st['created_at'] ?? '');
        $admDateFormatted = 'N/A';
        if (!empty($admDateRaw)) {
            $ts = strtotime($admDateRaw);
            if ($ts !== false) {
                $admDateFormatted = date('M d, Y', $ts);
            }
        }
        return [
            'id' => (int)$st['id'],
            'student_name' => $st['student_name'],
            'father_name' => $st['father_name'] ?: '',
            'gender' => $st['gender'] ?: '',
            'class' => $st['class'],
            'section' => $st['section'] ?: 'A',
            'roll_number' => $st['roll_number'] ?: '',
            'phone' => $st['phone'] ?: '',
            'photo_url' => $photo,
            'admission_date' => $st['admission_date'] ?: '',
            'admission_date_formatted' => $admDateFormatted,
            'total_due_amount' => (float)$st['total_due_amount'],
            'due_records_count' => (int)$st['due_records_count'],
            'display_label' => $st['student_name'] . ' (ID #' . $st['id'] . ' — ' . $st['class'] . ' Sec ' . ($st['section'] ?: 'A') . ' — Roll: ' . ($st['roll_number'] ?: '-') . ')'
        ];
    }, $students);

    echo json_encode($formatted);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
