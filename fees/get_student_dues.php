<?php
/**
 * AJAX Endpoint: Get student profile and all outstanding due fees for Pay Due Amount
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$feeId = isset($_GET['fee_id']) ? (int)$_GET['fee_id'] : 0;

if ($studentId <= 0 && $feeId <= 0) {
    echo json_encode(['success' => false, 'message' => 'No student or fee ID provided.']);
    exit;
}

try {
    // If fee_id is provided but not student_id, find student_id
    if ($feeId > 0 && $studentId <= 0) {
        $stmtFeeLookup = $pdo->prepare("SELECT student_id FROM fees WHERE id = :fee_id LIMIT 1");
        $stmtFeeLookup->execute([':fee_id' => $feeId]);
        $feeLookup = $stmtFeeLookup->fetch();
        if ($feeLookup) {
            $studentId = (int)$feeLookup['student_id'];
        }
    }

    // Fetch Student Details
    $studentStmt = $pdo->prepare("
        SELECT id, student_name, father_name, class, section, roll_number, phone, student_photo 
        FROM students 
        WHERE id = :id 
        LIMIT 1
    ");
    $studentStmt->execute([':id' => $studentId]);
    $student = $studentStmt->fetch();

    if (!$student) {
        echo json_encode(['success' => false, 'message' => 'Student record not found.']);
        exit;
    }

    // Fetch Outstanding Due Fee Records
    $whereSql = "student_id = :student_id AND due_amount > 0";
    $params = [':student_id' => $studentId];

    if ($feeId > 0) {
        $whereSql .= " AND id = :fee_id";
        $params[':fee_id'] = $feeId;
    }

    $feeStmt = $pdo->prepare("
        SELECT 
            id, 
            student_id, 
            fee_month, 
            fee_amount, 
            paid_amount, 
            due_amount, 
            payment_status, 
            payment_date, 
            remarks, 
            created_at 
        FROM fees 
        WHERE {$whereSql}
        ORDER BY fee_month ASC, id ASC
    ");
    $feeStmt->execute($params);
    $dues = $feeStmt->fetchAll();

    // Format months for display
    foreach ($dues as &$due) {
        $monthDate = DateTime::createFromFormat('Y-m', $due['fee_month']);
        $due['formatted_month'] = $monthDate ? $monthDate->format('F Y') : $due['fee_month'];
        $due['fee_amount_formatted'] = number_format((float)$due['fee_amount'], 2);
        $due['paid_amount_formatted'] = number_format((float)$due['paid_amount'], 2);
        $due['due_amount_formatted'] = number_format((float)$due['due_amount'], 2);
    }
    unset($due);

    // Also calculate total outstanding dues for this student
    $totalDueStmt = $pdo->prepare("SELECT COALESCE(SUM(due_amount), 0) as total_due FROM fees WHERE student_id = :student_id AND due_amount > 0");
    $totalDueStmt->execute([':student_id' => $studentId]);
    $totalDue = (float)$totalDueStmt->fetch()['total_due'];

    echo json_encode([
        'success' => true,
        'student' => $student,
        'dues' => $dues,
        'total_due' => $totalDue,
        'total_due_formatted' => number_format($totalDue, 2)
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
