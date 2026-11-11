<?php
/**
 * Timetable Management Module - Delete Period Handler
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $returnUrl = trim($_POST['return_url'] ?? (BASE_URL . '/timetable/manage.php'));

    // Validate return URL to avoid open redirects
    if (strpos($returnUrl, BASE_URL) !== 0 && !str_starts_with($returnUrl, '/school/')) {
        $returnUrl = BASE_URL . '/timetable/manage.php';
    }

    if ($id <= 0) {
        set_flash('danger', 'Invalid timetable period ID.');
        header('Location: ' . $returnUrl);
        exit;
    }

    try {
        // Fetch details before deleting for friendly flash message
        $stmt = $pdo->prepare("SELECT class, section, day_of_week, period_number, subject FROM timetable WHERE id = ?");
        $stmt->execute([$id]);
        $period = $stmt->fetch();

        if (!$period) {
            set_flash('warning', 'Timetable period record not found or already deleted.');
        } else {
            $delStmt = $pdo->prepare("DELETE FROM timetable WHERE id = ?");
            $delStmt->execute([$id]);
            set_flash('success', "Period #{$period['period_number']} ({$period['subject']}) for {$period['class']} - {$period['section']} on {$period['day_of_week']} deleted successfully.");
        }
    } catch (PDOException $e) {
        set_flash('danger', 'Error deleting timetable period: ' . $e->getMessage());
    }

    header('Location: ' . $returnUrl);
    exit;
}

// Direct GET access redirect
header('Location: ' . BASE_URL . '/timetable/manage.php');
exit;
