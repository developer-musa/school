<?php
/**
 * School Management System - Configuration File
 * Database connection, global constants, and helper functions
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Credentials (Default for XAMPP)
define('DB_HOST', 'localhost');
define('DB_NAME', 'school');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_PORT', '3306');
define('DB_CHARSET', 'utf8mb4');

// Project Directory Paths & URLs
define('BASE_PATH', __DIR__);
define('UPLOAD_DIR', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'students' . DIRECTORY_SEPARATOR);
define('TEACHER_UPLOAD_DIR', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'teachers' . DIRECTORY_SEPARATOR);
define('LOGO_UPLOAD_DIR', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'logo' . DIRECTORY_SEPARATOR);

// Dynamically determine BASE_URL accurately regardless of folder depth
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim(realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT'], '/')) : '';
$basePath = str_replace('\\', '/', rtrim(realpath(BASE_PATH) ?: BASE_PATH, '/'));

if (!empty($docRoot) && strpos(strtolower($basePath), strtolower($docRoot)) === 0) {
    $subDir = substr($basePath, strlen($docRoot));
    $baseUrl = $protocol . $host . '/' . ltrim($subDir, '/');
} else {
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $subDir = preg_replace('/(\/(students|teachers|fees|attendance|teacher_attendance|exams|payroll|settings|accounts|api|includes|uploads|timetable)).*$/', '', $scriptDir);
    $baseUrl = $protocol . $host . rtrim($subDir, '/');
}
define('BASE_URL', rtrim($baseUrl, '/'));
define('UPLOAD_URL', BASE_URL . '/uploads/students/');
define('TEACHER_UPLOAD_URL', BASE_URL . '/uploads/teachers/');
define('LOGO_UPLOAD_URL', BASE_URL . '/uploads/logo/');

// Establish Database Connection with PDO
try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    
    // Auto-create admins table if not exists
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `admins` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `username` VARCHAR(50) NOT NULL UNIQUE,
          `password_hash` VARCHAR(255) NOT NULL,
          `full_name` VARCHAR(100) NOT NULL DEFAULT 'Administrator',
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Ensure default admin (username: madina, password: saww) exists
    $adminCheckStmt = $pdo->prepare("SELECT id FROM admins WHERE username = 'madina' LIMIT 1");
    $adminCheckStmt->execute();
    if (!$adminCheckStmt->fetch()) {
        $hashedPass = password_hash('saww', PASSWORD_DEFAULT);
        $insertAdminStmt = $pdo->prepare("
            INSERT INTO admins (username, password_hash, full_name) 
            VALUES ('madina', :password_hash, 'School Administrator')
        ");
        $insertAdminStmt->execute([':password_hash' => $hashedPass]);
    }
    
    // Auto-create fee_payments history table if not exists
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `fee_payments` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `fee_id` INT(11) NOT NULL,
          `student_id` INT(11) NOT NULL,
          `payment_type` VARCHAR(50) NOT NULL DEFAULT 'Due Payment',
          `original_fee` DECIMAL(10,2) NOT NULL,
          `previous_paid` DECIMAL(10,2) NOT NULL,
          `previous_due` DECIMAL(10,2) NOT NULL,
          `amount_paid` DECIMAL(10,2) NOT NULL,
          `remaining_due` DECIMAL(10,2) NOT NULL,
          `payment_date` DATE NOT NULL,
          `remarks` TEXT DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `fk_payment_fee` (`fee_id`),
          KEY `fk_payment_student` (`student_id`),
          CONSTRAINT `fk_feepay_fee` FOREIGN KEY (`fee_id`) REFERENCES `fees` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_feepay_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Auto-create teacher payroll tables if not exists
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `teacher_salary_setup` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `teacher_id` INT(11) NOT NULL,
          `basic_salary` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `allowances` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `bonuses` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `deductions` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `advances` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `net_salary` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `allowance_notes` TEXT DEFAULT NULL,
          `deduction_notes` TEXT DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `unique_teacher_setup` (`teacher_id`),
          KEY `fk_setup_teacher` (`teacher_id`),
          CONSTRAINT `fk_setup_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `teacher_salaries` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `teacher_id` INT(11) NOT NULL,
          `salary_month` VARCHAR(7) NOT NULL,
          `basic_salary` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `allowances` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `bonuses` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `deductions` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `advances` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `net_salary` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `remaining_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `payment_status` ENUM('Unpaid','Partial','Paid') NOT NULL DEFAULT 'Unpaid',
          `payment_method` VARCHAR(50) DEFAULT NULL,
          `payment_date` DATE DEFAULT NULL,
          `reference_no` VARCHAR(100) DEFAULT NULL,
          `remarks` TEXT DEFAULT NULL,
          `generated_by` VARCHAR(100) NOT NULL DEFAULT 'Admin',
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `unique_teacher_month` (`teacher_id`, `salary_month`),
          KEY `idx_salary_month` (`salary_month`),
          KEY `idx_salary_status` (`payment_status`),
          KEY `fk_sal_teacher` (`teacher_id`),
          CONSTRAINT `fk_sal_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `teacher_salary_payments` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `salary_id` INT(11) NOT NULL,
          `teacher_id` INT(11) NOT NULL,
          `amount_paid` DECIMAL(10,2) NOT NULL,
          `previous_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `previous_due` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          `payment_date` DATE NOT NULL,
          `payment_method` VARCHAR(50) NOT NULL DEFAULT 'Cash',
          `reference_no` VARCHAR(100) DEFAULT NULL,
          `remarks` TEXT DEFAULT NULL,
          `paid_by` VARCHAR(100) NOT NULL DEFAULT 'Admin',
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `fk_spay_salary` (`salary_id`),
          KEY `fk_spay_teacher` (`teacher_id`),
          CONSTRAINT `fk_spay_salary` FOREIGN KEY (`salary_id`) REFERENCES `teacher_salaries` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_spay_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `school_settings` (
          `setting_key` VARCHAR(100) NOT NULL,
          `setting_value` TEXT NULL,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `classes` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `class_name` VARCHAR(50) NOT NULL UNIQUE,
          `numeric_order` INT(11) NOT NULL DEFAULT 0,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `sections` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `section_name` VARCHAR(50) NOT NULL UNIQUE,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `school_account_categories` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `type` ENUM('Income','Expense') NOT NULL,
          `name` VARCHAR(100) NOT NULL,
          `description` VARCHAR(255) DEFAULT NULL,
          `is_system` TINYINT(1) NOT NULL DEFAULT 0,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `unique_type_name` (`type`, `name`),
          KEY `idx_cat_type` (`type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `school_income` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `title` VARCHAR(255) NOT NULL,
          `category_id` INT(11) DEFAULT NULL,
          `category` VARCHAR(100) NOT NULL,
          `amount` DECIMAL(12,2) NOT NULL,
          `transaction_date` DATE NOT NULL,
          `payment_method` ENUM('Cash','Bank Transfer','Other') NOT NULL DEFAULT 'Cash',
          `received_from` VARCHAR(255) NOT NULL,
          `reference_no` VARCHAR(100) DEFAULT NULL,
          `description` TEXT DEFAULT NULL,
          `source_module` VARCHAR(50) NOT NULL DEFAULT 'manual',
          `source_id` INT(11) DEFAULT NULL,
          `created_by` VARCHAR(100) NOT NULL DEFAULT 'Admin',
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_inc_date` (`transaction_date`),
          KEY `idx_inc_cat` (`category`),
          KEY `idx_inc_method` (`payment_method`),
          KEY `idx_inc_source` (`source_module`, `source_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `school_expenses` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `title` VARCHAR(255) NOT NULL,
          `category_id` INT(11) DEFAULT NULL,
          `category` VARCHAR(100) NOT NULL,
          `amount` DECIMAL(12,2) NOT NULL,
          `expense_date` DATE NOT NULL,
          `payment_method` ENUM('Cash','Bank Transfer','Other') NOT NULL DEFAULT 'Cash',
          `paid_to` VARCHAR(255) NOT NULL,
          `reference_no` VARCHAR(100) DEFAULT NULL,
          `description` TEXT DEFAULT NULL,
          `source_module` VARCHAR(50) NOT NULL DEFAULT 'manual',
          `source_id` INT(11) DEFAULT NULL,
          `created_by` VARCHAR(100) NOT NULL DEFAULT 'Admin',
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_exp_date` (`expense_date`),
          KEY `idx_exp_cat` (`category`),
          KEY `idx_exp_method` (`payment_method`),
          KEY `idx_exp_source` (`source_module`, `source_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Seed default account categories if table is empty
    $catCountStmt = $pdo->query("SELECT COUNT(*) FROM `school_account_categories`");
    if ((int)$catCountStmt->fetchColumn() === 0) {
        $defaultCategories = [
            // Income categories
            ['Income', 'Donations', 'Voluntary contributions and philanthropic gifts', 1],
            ['Income', 'Government Grants', 'Funding and grants received from government bodies', 1],
            ['Income', 'Admission Income', 'Student registration, prospectus and admission fees', 1],
            ['Income', 'Other Income', 'Miscellaneous, canteen, uniforms or auxiliary income', 1],
            // Expense categories
            ['Expense', 'Teacher Salary', 'Staff and instructor compensation disbursements', 1],
            ['Expense', 'Electricity Bill', 'Monthly commercial power and electricity utility bills', 1],
            ['Expense', 'Water Bill', 'Municipal or utility water supply charges', 1],
            ['Expense', 'School Rent', 'Campus and building lease/rental payments', 1],
            ['Expense', 'Stationery', 'Office supplies, exam papers, chalk, registers, printing', 1],
            ['Expense', 'Furniture', 'Desks, benches, chairs, whiteboards and classroom furniture', 1],
            ['Expense', 'Maintenance', 'Building, electrical, plumbing and facility repairs', 1],
            ['Expense', 'Cleaning', 'Sanitation, janitorial supplies and campus cleaning', 1],
            ['Expense', 'Transport', 'School buses, van fuel, vehicle maintenance and transport costs', 1],
            ['Expense', 'Internet', 'Broadband internet, networking and communication services', 1],
            ['Expense', 'Other Expenses', 'Miscellaneous institutional operational expenditures', 1],
        ];

        $catInsert = $pdo->prepare("
            INSERT IGNORE INTO `school_account_categories` (`type`, `name`, `description`, `is_system`)
            VALUES (?, ?, ?, ?)
        ");
        foreach ($defaultCategories as $cat) {
            $catInsert->execute($cat);
        }
    }
} catch (PDOException $e) {
    die("
    <div style='font-family: sans-serif; max-width: 600px; margin: 50px auto; padding: 25px; border: 1px solid #f5c6cb; background-color: #f8d7da; color: #721c24; border-radius: 8px;'>
        <h3 style='margin-top:0;'>Database Connection Error</h3>
        <p>Could not connect to MySQL database <strong>" . htmlspecialchars(DB_NAME) . "</strong>.</p>
        <p><strong>Error details:</strong> " . htmlspecialchars($e->getMessage()) . "</p>
        <hr style='border: 0; border-top: 1px solid #f5c6cb; margin: 15px 0;'>
        <p style='margin-bottom:0;'>Please make sure:</p>
        <ul style='margin-top: 5px;'>
            <li>MySQL is running in XAMPP Control Panel.</li>
            <li>Database <code>" . htmlspecialchars(DB_NAME) . "</code> is created in phpMyAdmin.</li>
        </ul>
    </div>
    ");
}

/**
 * Check if User (Admin or Teacher) is currently authenticated
 */
function is_logged_in() {
    return (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) ||
           (isset($_SESSION['teacher_logged_in']) && $_SESSION['teacher_logged_in'] === true);
}

/**
 * Check if Admin is currently authenticated
 */
function is_admin() {
    return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

/**
 * Check if Teacher is currently authenticated
 */
function is_teacher() {
    return isset($_SESSION['teacher_logged_in']) && $_SESSION['teacher_logged_in'] === true;
}

/**
 * Get logged in Admin info
 */
function get_logged_in_admin() {
    if (is_admin()) {
        return [
            'id' => $_SESSION['admin_id'] ?? 0,
            'username' => $_SESSION['admin_username'] ?? 'madina',
            'name' => $_SESSION['admin_name'] ?? 'School Administrator'
        ];
    }
    return null;
}

/**
 * Get logged in Teacher info
 */
function get_logged_in_teacher() {
    if (is_teacher()) {
        return [
            'id' => (int)($_SESSION['teacher_id'] ?? 0),
            'name' => $_SESSION['teacher_name'] ?? 'Teacher',
            'username' => $_SESSION['teacher_username'] ?? '',
            'email' => $_SESSION['teacher_email'] ?? '',
            'subject' => $_SESSION['teacher_subject'] ?? ''
        ];
    }
    return null;
}

/**
 * Get unified logged in user info (Admin or Teacher)
 */
function get_logged_in_user() {
    if (is_admin()) {
        $adm = get_logged_in_admin();
        return [
            'role' => 'admin',
            'id' => $adm['id'],
            'name' => $adm['name'],
            'username' => $adm['username'],
            'email' => '',
            'icon' => 'fa-user-shield',
            'badge' => 'Administrator'
        ];
    }
    if (is_teacher()) {
        $tch = get_logged_in_teacher();
        return [
            'role' => 'teacher',
            'id' => $tch['id'],
            'name' => $tch['name'],
            'username' => $tch['username'],
            'email' => $tch['email'],
            'icon' => 'fa-chalkboard-user',
            'badge' => 'Teacher'
        ];
    }
    return null;
}

/**
 * Get assigned classes and sections for a teacher
 */
function get_teacher_assigned_classes($teacherId) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT class, section 
            FROM teacher_classes 
            WHERE teacher_id = :tid 
            ORDER BY class ASC, section ASC
        ");
        $stmt->execute([':tid' => (int)$teacherId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Check if a teacher is assigned to a specific class and section
 */
function is_teacher_assigned_to_class($teacherId, $class, $section) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT id 
            FROM teacher_classes 
            WHERE teacher_id = :tid AND class = :cls AND section = :sec 
            LIMIT 1
        ");
        $stmt->execute([
            ':tid' => (int)$teacherId,
            ':cls' => trim($class),
            ':sec' => trim($section)
        ]);
        return (bool)$stmt->fetch();
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Escape HTML output securely
 */
function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Set Flash Message in Session
 */
function set_flash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type, // 'success', 'danger', 'warning', 'info'
        'message' => $message
    ];
}

/**
 * Get and Clear Flash Message from Session
 */
function get_flash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Render Flash Alert HTML
 */
function render_flash() {
    $flash = get_flash();
    if ($flash) {
        $type = e($flash['type']);
        $message = e($flash['message']);
        $icon = $type === 'success' ? 'fa-circle-check' : ($type === 'danger' ? 'fa-circle-exclamation' : 'fa-circle-info');
        return "
        <div class='alert alert-{$type} alert-dismissible' role='alert'>
            <i class='fa-solid {$icon} alert-icon'></i>
            <div class='alert-text'>{$message}</div>
            <button type='button' class='alert-close' onclick='this.parentElement.remove();'>&times;</button>
        </div>";
    }
    return '';
}

/**
 * Helper to get student photo URL or default placeholder
 */
function get_student_avatar($photoName) {
    if (!empty($photoName) && file_exists(UPLOAD_DIR . $photoName)) {
        return UPLOAD_URL . rawurlencode($photoName);
    }
    return null;
}

/**
 * Helper to get teacher photo URL or default placeholder
 */
function get_teacher_avatar($photoName) {
    if (!empty($photoName) && file_exists(TEACHER_UPLOAD_DIR . $photoName)) {
        return TEACHER_UPLOAD_URL . rawurlencode($photoName);
    }
    return null;
}

/**
 * Cached school settings array
 */
$GLOBALS['_school_settings_cache'] = null;

function get_all_settings() {
    global $pdo;
    if ($GLOBALS['_school_settings_cache'] === null) {
        try {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM school_settings");
            $GLOBALS['_school_settings_cache'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        } catch (PDOException $e) {
            $GLOBALS['_school_settings_cache'] = [];
        }
    }
    return $GLOBALS['_school_settings_cache'];
}

function get_setting($key, $default = '') {
    $settings = get_all_settings();
    return isset($settings[$key]) && $settings[$key] !== '' ? $settings[$key] : $default;
}

function set_setting($key, $value) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO school_settings (setting_key, setting_value) 
            VALUES (:k, :v) 
            ON DUPLICATE KEY UPDATE setting_value = :v2
        ");
        $stmt->execute([':k' => $key, ':v' => $value, ':v2' => $value]);
        if ($GLOBALS['_school_settings_cache'] !== null) {
            $GLOBALS['_school_settings_cache'][$key] = $value;
        }
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

function get_school_logo_url() {
    $logo = get_setting('school_logo', '');
    if (!empty($logo) && defined('LOGO_UPLOAD_DIR') && file_exists(LOGO_UPLOAD_DIR . $logo)) {
        return LOGO_UPLOAD_URL . rawurlencode($logo);
    }
    return null;
}

function format_school_date($date, $customFormat = null) {
    if (empty($date) || $date === '0000-00-00') return '-';
    $format = $customFormat ?: get_setting('date_format', 'd M Y');
    $time = strtotime($date);
    return $time ? date($format, $time) : $date;
}

function format_currency($amount, $decimals = 2) {
    $symbol = get_setting('currency_symbol', 'Rs.');
    return $symbol . ' ' . number_format((float)$amount, $decimals);
}

/**
 * Format currency strictly in Pakistani Rupee format (e.g. Rs. 15,000)
 */
function format_currency_pkr($amount) {
    $val = (float)$amount;
    $symbol = get_setting('currency_symbol', 'Rs.');
    if ($val < 0) {
        return '-' . $symbol . ' ' . number_format(abs($val), 0);
    }
    return $symbol . ' ' . number_format($val, 0);
}

/**
 * Fetch active account categories (Income or Expense)
 */
function get_account_categories($type = null) {
    global $pdo;
    try {
        if ($type) {
            $stmt = $pdo->prepare("SELECT id, name, description, is_system FROM `school_account_categories` WHERE `type` = ? ORDER BY `name` ASC");
            $stmt->execute([$type]);
        } else {
            $stmt = $pdo->query("SELECT id, type, name, description, is_system FROM `school_account_categories` ORDER BY `type` ASC, `name` ASC");
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

function get_classes_list() {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT class_name FROM classes ORDER BY numeric_order ASC, class_name ASC");
        $list = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($list)) {
            return $list;
        }
    } catch (PDOException $e) {}

    // Fallback default classes
    return [
        'Class 1', 'Class 2', 'Class 3', 'Class 4',
        'Class 5', 'Class 6', 'Class 7', 'Class 8',
        'Class 9', 'Class 10', 'Class 11', 'Class 12'
    ];
}

function get_sections_list() {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT section_name FROM sections ORDER BY section_name ASC");
        $list = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($list)) {
            return $list;
        }
    } catch (PDOException $e) {}

    // Fallback default sections
    return ['A', 'B', 'C', 'D', 'Rose', 'Tulip'];
}



