<?php
/**
 * School Management System - Entry Point
 */
require_once __DIR__ . '/config.php';

if (is_admin()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
} elseif (is_teacher()) {
    header('Location: ' . BASE_URL . '/attendance/index.php');
} else {
    header('Location: ' . BASE_URL . '/login.php');
}
exit;
