<?php
/**
 * School Management System - Delete Expense Record
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Strictly require POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Invalid request method.');
    header('Location: ' . BASE_URL . '/accounts/expense_records.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);
$token = $_POST['csrf_token'] ?? '';

if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    set_flash('danger', 'Invalid or expired security token. Please try again.');
    header('Location: ' . BASE_URL . '/accounts/expense_records.php');
    exit;
}

if ($id <= 0) {
    set_flash('danger', 'Invalid expense record ID.');
    header('Location: ' . BASE_URL . '/accounts/expense_records.php');
    exit;
}

try {
    // Check if record exists
    $checkStmt = $pdo->prepare("SELECT id, title, amount, source_module, source_id FROM school_expenses WHERE id = ?");
    $checkStmt->execute([$id]);
    $expense = $checkStmt->fetch();

    if (!$expense) {
        set_flash('danger', 'Expense record not found or already deleted.');
        header('Location: ' . BASE_URL . '/accounts/expense_records.php');
        exit;
    }

    // Delete record from school_expenses
    // Note: If linked to payroll_payment, this deletes the ledger accounting entry ONLY,
    // leaving the teacher salary record completely intact as required.
    $delStmt = $pdo->prepare("DELETE FROM school_expenses WHERE id = ?");
    $delStmt->execute([$id]);

    $amtStr = format_currency_pkr($expense['amount']);
    set_flash('success', "Expense transaction #{$id} ({$expense['title']} - {$amtStr}) was successfully deleted.");

} catch (PDOException $e) {
    set_flash('danger', 'Database error deleting expense record: ' . $e->getMessage());
}

header('Location: ' . BASE_URL . '/accounts/expense_records.php');
exit;
