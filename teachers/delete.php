<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Only allow POST request for secure deletion
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Invalid deletion request method. Must be submitted via POST.');
    header('Location: ' . BASE_URL . '/teachers/index.php');
    exit;
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if ($id <= 0) {
    set_flash('danger', 'Invalid teacher ID provided for deletion.');
    header('Location: ' . BASE_URL . '/teachers/index.php');
    exit;
}

try {
    // 1. Fetch teacher to get photo filename before deletion
    $stmt = $pdo->prepare("SELECT id, teacher_name, teacher_photo FROM teachers WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $teacher = $stmt->fetch();

    if (!$teacher) {
        set_flash('danger', 'Teacher record not found or already deleted.');
        header('Location: ' . BASE_URL . '/teachers/index.php');
        exit;
    }

    $teacherName = $teacher['teacher_name'];
    $photoFileName = $teacher['teacher_photo'];

    // 2. Delete record from database
    $delStmt = $pdo->prepare("DELETE FROM teachers WHERE id = :id");
    $delStmt->execute([':id' => $id]);

    // 3. Remove teacher photo from uploads directory if exists
    if (!empty($photoFileName)) {
        $filePath = TEACHER_UPLOAD_DIR . $photoFileName;
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }

    set_flash('success', "Teacher record for <strong>" . e($teacherName) . "</strong> was successfully deleted.");
} catch (PDOException $e) {
    set_flash('danger', 'Failed to delete teacher: ' . $e->getMessage());
}

header('Location: ' . BASE_URL . '/teachers/index.php');
exit;
