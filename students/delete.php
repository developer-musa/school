<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Only allow POST request for secure deletion
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Invalid deletion request method. Must be submitted via POST.');
    header('Location: ' . BASE_URL . '/students/index.php');
    exit;
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if ($id <= 0) {
    set_flash('danger', 'Invalid student ID provided for deletion.');
    header('Location: ' . BASE_URL . '/students/index.php');
    exit;
}

try {
    // 1. Fetch student to get photo filename before deletion
    $stmt = $pdo->prepare("SELECT id, student_name, student_photo FROM students WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $student = $stmt->fetch();

    if (!$student) {
        set_flash('danger', 'Student record not found or already deleted.');
        header('Location: ' . BASE_URL . '/students/index.php');
        exit;
    }

    $studentName = $student['student_name'];
    $photoFileName = $student['student_photo'];

    // 2. Delete record from database
    $delStmt = $pdo->prepare("DELETE FROM students WHERE id = :id");
    $delStmt->execute([':id' => $id]);

    // 3. Remove student photo from uploads directory if exists
    if (!empty($photoFileName)) {
        $filePath = UPLOAD_DIR . $photoFileName;
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }

    set_flash('success', "Student record for <strong>" . e($studentName) . "</strong> was successfully deleted.");
} catch (PDOException $e) {
    set_flash('danger', 'Failed to delete student: ' . $e->getMessage());
}

header('Location: ' . BASE_URL . '/students/index.php');
exit;
