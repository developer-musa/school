<?php
/**
 * School Management System - Settings Module: Backup & Restore
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_admin();

$pageTitle = 'Backup & Restore';
$activePage = 'settings_backup';

$backupDir = BASE_PATH . DIRECTORY_SEPARATOR . 'backups';

// Ensure backups directory exists and is protected from direct web access
if (!is_dir($backupDir)) {
    @mkdir($backupDir, 0755, true);
}
$htaccessFile = $backupDir . DIRECTORY_SEPARATOR . '.htaccess';
if (!file_exists($htaccessFile)) {
    @file_put_contents($htaccessFile, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
}
$indexFile = $backupDir . DIRECTORY_SEPARATOR . 'index.php';
if (!file_exists($indexFile)) {
    @file_put_contents($indexFile, "<?php http_response_code(403); exit('Access denied');\n");
}

/**
 * Export full database structure and records to a stream or file path
 */
if (!function_exists('export_database_sql')) {
function export_database_sql($pdo, $targetStreamOrPath) {
    $isPath = is_string($targetStreamOrPath);
    $out = $isPath ? fopen($targetStreamOrPath, 'w') : $targetStreamOrPath;
    if (!$out) return false;

    fwrite($out, "-- ============================================================\n");
    fwrite($out, "-- School Management System - Full Database Backup\n");
    fwrite($out, "-- Generated On: " . date('Y-m-d H:i:s') . "\n");
    fwrite($out, "-- School: " . get_setting('school_name', 'School Management System') . "\n");
    fwrite($out, "-- Database: " . DB_NAME . "\n");
    fwrite($out, "-- ============================================================\n\n");
    fwrite($out, "SET FOREIGN_KEY_CHECKS = 0;\n");
    fwrite($out, "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n");
    fwrite($out, "SET time_zone = \"+00:00\";\n\n");

    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $table) {
        fwrite($out, "\n-- ------------------------------------------------------------\n");
        fwrite($out, "-- Table structure for table `{$table}`\n");
        fwrite($out, "-- ------------------------------------------------------------\n");
        fwrite($out, "DROP TABLE IF EXISTS `{$table}`;\n");

        $createStmt = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
        $createSql = $createStmt['Create Table'] ?? '';
        fwrite($out, $createSql . ";\n\n");

        $rowsStmt = $pdo->query("SELECT * FROM `{$table}`");
        $rowCount = 0;

        while ($row = $rowsStmt->fetch(PDO::FETCH_ASSOC)) {
            if ($rowCount === 0) {
                fwrite($out, "-- Dumping data for table `{$table}`\n");
            }
            $cols = array_map(function($c) { return "`" . str_replace("`", "``", $c) . "`"; }, array_keys($row));
            $vals = array_map(function($v) use ($pdo) {
                if ($v === null) return "NULL";
                return $pdo->quote($v);
            }, array_values($row));

            fwrite($out, "INSERT INTO `{$table}` (" . implode(", ", $cols) . ") VALUES (" . implode(", ", $vals) . ");\n");
            $rowCount++;
        }

        if ($rowCount > 0) {
            fwrite($out, "\n");
        }
    }

    fwrite($out, "SET FOREIGN_KEY_CHECKS = 1;\n");
    fwrite($out, "-- ============================================================\n");
    fwrite($out, "-- Backup completed: " . count($tables) . " tables dumped.\n");
    fwrite($out, "-- ============================================================\n");

    if ($isPath) {
        fclose($out);
    }
    return true;
}
}

/**
 * Create a safety backup of the current database before restoration
 */
if (!function_exists('create_pre_restore_backup')) {
function create_pre_restore_backup($pdo, $backupDir, &$safetyFileName) {
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    $safetyFileName = 'pre_restore_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(3)) . '.sql';
    $targetPath = $backupDir . DIRECTORY_SEPARATOR . $safetyFileName;

    if (!export_database_sql($pdo, $targetPath)) {
        return false;
    }

    // Retain only latest 5 pre_restore backups to save disk space
    $existing = glob($backupDir . DIRECTORY_SEPARATOR . 'pre_restore_*.sql');
    if ($existing && count($existing) > 5) {
        usort($existing, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });
        for ($i = 5; $i < count($existing); $i++) {
            @unlink($existing[$i]);
        }
    }

    return true;
}
}

/**
 * Execute robust SQL restoration using a proper statement parser
 */
if (!function_exists('execute_sql_restore')) {
function execute_sql_restore($pdo, $filePath, &$executedCount = 0, &$errorMessage = '', &$failedSnippet = '') {
    if (!file_exists($filePath) || !is_readable($filePath)) {
        $errorMessage = "Backup file not found or is unreadable.";
        return false;
    }

    $handle = fopen($filePath, 'r');
    if (!$handle) {
        $errorMessage = "Could not open backup file for reading.";
        return false;
    }

    // Inspect first 4 bytes for UTF-16 / UTF-8 BOM
    $firstBytes = fread($handle, 4);
    $isUtf16LE = (substr($firstBytes, 0, 2) === "\xFF\xFE");
    $isUtf16BE = (substr($firstBytes, 0, 2) === "\xFE\xFF");
    $isUtf8Bom = (substr($firstBytes, 0, 3) === "\xEF\xBB\xBF");
    fclose($handle);

    $workingPath = $filePath;
    $tempConvertedPath = null;

    // Convert UTF-16 files to clean UTF-8 temporary file to prevent null-byte corruption
    if ($isUtf16LE || $isUtf16BE) {
        $fromEnc = $isUtf16LE ? 'UTF-16LE' : 'UTF-16BE';
        $tempConvertedPath = tempnam(sys_get_temp_dir(), 'sql_utf8_');
        $in = fopen($filePath, 'rb');
        fseek($in, 2); // skip BOM
        $out = fopen($tempConvertedPath, 'wb');
        while (!feof($in)) {
            $chunk = fread($in, 65536);
            if ($chunk !== false && $chunk !== '') {
                $converted = mb_convert_encoding($chunk, 'UTF-8', $fromEnc);
                fwrite($out, $converted);
            }
        }
        fclose($in);
        fclose($out);
        $workingPath = $tempConvertedPath;
    }

    $inStream = fopen($workingPath, 'r');
    if (!$inStream) {
        if ($tempConvertedPath && file_exists($tempConvertedPath)) @unlink($tempConvertedPath);
        $errorMessage = "Unable to read prepared SQL stream.";
        return false;
    }

    if ($isUtf8Bom && !$tempConvertedPath) {
        fseek($inStream, 3); // Skip UTF-8 BOM
    }

    try {
        $pdo->exec("USE `" . DB_NAME . "`");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $pdo->exec("SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'");
    } catch (PDOException $e) {
        fclose($inStream);
        if ($tempConvertedPath && file_exists($tempConvertedPath)) @unlink($tempConvertedPath);
        $errorMessage = "Initialization error: " . $e->getMessage();
        return false;
    }

    $current = '';
    $inSingleQuote = false;
    $inDoubleQuote = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;
    $statementIndex = 0;
    $executedCount = 0;

    while (!feof($inStream)) {
        $chunk = fread($inStream, 65536);
        if ($chunk === false || $chunk === '') break;

        $len = strlen($chunk);
        for ($i = 0; $i < $len; $i++) {
            $char = $chunk[$i];
            $next = ($i + 1 < $len) ? $chunk[$i + 1] : '';

            // Inside line comment: ends at newline
            if ($inLineComment) {
                if ($char === "\n" || $char === "\r") {
                    $inLineComment = false;
                }
                continue;
            }

            // Inside block comment: ends at */
            if ($inBlockComment) {
                if ($char === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            // Inside single-quoted string
            if ($inSingleQuote) {
                $current .= $char;
                if ($char === '\\') {
                    if ($i + 1 < $len) {
                        $i++;
                        $current .= $chunk[$i];
                    }
                } elseif ($char === "'") {
                    if ($next === "'") {
                        $i++;
                        $current .= $chunk[$i];
                    } else {
                        $inSingleQuote = false;
                    }
                }
                continue;
            }

            // Inside double-quoted string
            if ($inDoubleQuote) {
                $current .= $char;
                if ($char === '\\') {
                    if ($i + 1 < $len) {
                        $i++;
                        $current .= $chunk[$i];
                    }
                } elseif ($char === '"') {
                    if ($next === '"') {
                        $i++;
                        $current .= $chunk[$i];
                    } else {
                        $inDoubleQuote = false;
                    }
                }
                continue;
            }

            // Inside backtick identifier
            if ($inBacktick) {
                $current .= $char;
                if ($char === '`') {
                    if ($next === '`') {
                        $i++;
                        $current .= $chunk[$i];
                    } else {
                        $inBacktick = false;
                    }
                }
                continue;
            }

            // Outside quotes/comments:
            // Check for line comments: -- or #
            if ($char === '#' || ($char === '-' && $next === '-')) {
                $inLineComment = true;
                if ($char === '-') $i++;
                continue;
            }

            // Check for block comment
            if ($char === '/' && $next === '*') {
                $third = ($i + 2 < $len) ? $chunk[$i + 2] : '';
                if ($third === '!') {
                    // MySQL conditional comment - keep as executable SQL
                    $current .= '/*';
                    $i++;
                    continue;
                } else {
                    $inBlockComment = true;
                    $i++;
                    continue;
                }
            }

            // Check for quotes start
            if ($char === "'") {
                $inSingleQuote = true;
                $current .= $char;
                continue;
            }
            if ($char === '"') {
                $inDoubleQuote = true;
                $current .= $char;
                continue;
            }
            if ($char === '`') {
                $inBacktick = true;
                $current .= $char;
                continue;
            }

            // Statement delimiter
            if ($char === ';') {
                $trimmed = trim($current);
                if ($trimmed !== '') {
                    $statementIndex++;
                    // Prevent switching databases or altering other databases
                    if (preg_match('/^\s*(CREATE\s+DATABASE|USE\s+)/i', $trimmed)) {
                        // Skip external database switching
                    } else {
                        try {
                            $pdo->exec($trimmed);
                            $executedCount++;
                        } catch (PDOException $e) {
                            fclose($inStream);
                            if ($tempConvertedPath && file_exists($tempConvertedPath)) @unlink($tempConvertedPath);
                            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                            
                            $sanitizedErr = $e->getMessage();
                            if (defined('DB_PASS') && DB_PASS !== '') {
                                $sanitizedErr = str_replace(DB_PASS, '******', $sanitizedErr);
                            }
                            $errorMessage = "Error in SQL statement #{$statementIndex}: " . $sanitizedErr;
                            $failedSnippet = substr($trimmed, 0, 200);
                            return false;
                        }
                    }
                }
                $current = '';
                continue;
            }

            $current .= $char;
        }
    }

    $trimmed = trim($current);
    if ($trimmed !== '') {
        $statementIndex++;
        if (!preg_match('/^\s*(CREATE\s+DATABASE|USE\s+)/i', $trimmed)) {
            try {
                $pdo->exec($trimmed);
                $executedCount++;
            } catch (PDOException $e) {
                fclose($inStream);
                if ($tempConvertedPath && file_exists($tempConvertedPath)) @unlink($tempConvertedPath);
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

                $sanitizedErr = $e->getMessage();
                if (defined('DB_PASS') && DB_PASS !== '') {
                    $sanitizedErr = str_replace(DB_PASS, '******', $sanitizedErr);
                }
                $errorMessage = "Error in SQL statement #{$statementIndex}: " . $sanitizedErr;
                $failedSnippet = substr($trimmed, 0, 200);
                return false;
            }
        }
    }

    fclose($inStream);
    if ($tempConvertedPath && file_exists($tempConvertedPath)) @unlink($tempConvertedPath);

    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    return true;
}
}

// ---------------------------------------------------------
// 1. GENERATE & DOWNLOAD SQL BACKUP
// ---------------------------------------------------------
if (isset($_GET['download']) && $_GET['download'] === 'sql') {
    $filename = 'school_backup_' . date('Y-m-d_His') . '.sql';

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    if (ob_get_level()) {
        ob_end_clean();
    }

    $out = fopen('php://output', 'w');
    export_database_sql($pdo, $out);
    fclose($out);
    exit;
}

// ---------------------------------------------------------
// 2. DOWNLOAD SAFETY BACKUP
// ---------------------------------------------------------
if (isset($_GET['download_safety'])) {
    $fname = basename($_GET['download_safety']);
    $fpath = $backupDir . DIRECTORY_SEPARATOR . $fname;

    if (preg_match('/^pre_restore_[a-zA-Z0-9_\-]+\.sql$/', $fname) && file_exists($fpath)) {
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('Content-Length: ' . filesize($fpath));
        header('Pragma: no-cache');
        header('Expires: 0');

        if (ob_get_level()) {
            ob_end_clean();
        }
        readfile($fpath);
        exit;
    } else {
        set_flash('danger', 'Requested safety backup file could not be found.');
        header('Location: ' . BASE_URL . '/settings/backup.php');
        exit;
    }
}

// ---------------------------------------------------------
// 3. RESTORE SQL BACKUP
// ---------------------------------------------------------
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'restore_database') {
    // Checkbox validation
    $confirmed = isset($_POST['confirm_restore']) && $_POST['confirm_restore'] === '1';

    if (!$confirmed) {
        $errors[] = 'Please check the confirmation box: "I confirm that I want to restore this backup."';
    } elseif (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please select a valid .sql backup file to upload.';
    } else {
        $file = $_FILES['backup_file'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($ext !== 'sql') {
            $errors[] = 'Invalid file format. Only .sql files are accepted for database restoration.';
        } elseif ($file['size'] > 50 * 1024 * 1024) {
            $errors[] = 'File is too large. Maximum allowable backup file size is 50MB.';
        } else {
            $tmpPath = $file['tmp_name'];
            $handle = fopen($tmpPath, 'rb');

            if (!$handle) {
                $errors[] = 'Could not read the uploaded backup file.';
            } else {
                // Read header chunk (checking for UTF-16 or UTF-8)
                $rawHeader = fread($handle, 4096);
                fclose($handle);

                // Convert header if UTF-16
                $checkHeader = $rawHeader;
                if (substr($rawHeader, 0, 2) === "\xFF\xFE") {
                    $checkHeader = mb_convert_encoding(substr($rawHeader, 2), 'UTF-8', 'UTF-16LE');
                } elseif (substr($rawHeader, 0, 2) === "\xFE\xFF") {
                    $checkHeader = mb_convert_encoding(substr($rawHeader, 2), 'UTF-8', 'UTF-16BE');
                } elseif (substr($rawHeader, 0, 3) === "\xEF\xBB\xBF") {
                    $checkHeader = substr($rawHeader, 3);
                }

                $hasSqlMarker = (
                    stripos($checkHeader, 'CREATE TABLE') !== false ||
                    stripos($checkHeader, 'INSERT INTO') !== false ||
                    stripos($checkHeader, 'DROP TABLE') !== false ||
                    stripos($checkHeader, 'FOREIGN_KEY_CHECKS') !== false ||
                    stripos($checkHeader, 'SET ') !== false ||
                    stripos($checkHeader, 'MariaDB dump') !== false ||
                    stripos($checkHeader, 'MySQL dump') !== false
                );

                if (!$hasSqlMarker) {
                    $errors[] = 'The uploaded file does not appear to contain valid SQL backup statements.';
                } else {
                    // Create safety backup of current database first
                    $safetyFileName = '';
                    $safetyCreated = create_pre_restore_backup($pdo, $backupDir, $safetyFileName);

                    // Execute database restoration
                    $executedCount = 0;
                    $errorMessage = '';
                    $failedSnippet = '';

                    $restored = execute_sql_restore($pdo, $tmpPath, $executedCount, $errorMessage, $failedSnippet);

                    if ($restored) {
                        // Reset settings cache
                        $GLOBALS['_school_settings_cache'] = null;

                        $successMsg = "Database restored successfully! Processed {$executedCount} SQL statements from '" . e($file['name']) . "'.";
                        if ($safetyCreated && !empty($safetyFileName)) {
                            $successMsg .= " (Safety backup of previous data was saved as '" . e($safetyFileName) . "')";
                        }
                        set_flash('success', $successMsg);
                        header('Location: ' . BASE_URL . '/settings/backup.php');
                        exit;
                    } else {
                        $errors[] = $errorMessage;
                        if (!empty($failedSnippet)) {
                            $errors[] = "Statement preview: " . $failedSnippet;
                        }
                        if ($safetyCreated && !empty($safetyFileName)) {
                            $errors[] = "A safety backup of your database prior to this attempt is saved as '{$safetyFileName}'. You can restore from it if needed.";
                        }
                    }
                }
            }
        }
    }
}

// Get database size and tables summary
$dbStats = [];
$totalSizeMB = 0;
try {
    $sizeStmt = $pdo->prepare("
        SELECT table_name, table_rows, 
               round(((data_length + index_length) / 1024 / 1024), 2) AS size_mb 
        FROM information_schema.tables 
        WHERE table_schema = :db 
        ORDER BY table_name ASC
    ");
    $sizeStmt->execute([':db' => DB_NAME]);
    $dbStats = $sizeStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($dbStats as $s) {
        $totalSizeMB += (float)$s['size_mb'];
    }
} catch (PDOException $e) {}

// Retrieve any safety backups in backups/
$safetyBackups = [];
if (is_dir($backupDir)) {
    $foundFiles = glob($backupDir . DIRECTORY_SEPARATOR . 'pre_restore_*.sql');
    if ($foundFiles) {
        foreach ($foundFiles as $f) {
            $safetyBackups[] = [
                'filename' => basename($f),
                'size' => filesize($f),
                'mtime' => filemtime($f)
            ];
        }
        usort($safetyBackups, function($a, $b) {
            return $b['mtime'] - $a['mtime'];
        });
    }
}

include __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-exclamation alert-icon"></i>
        <div class="alert-text">
            <ul style="margin: 0; padding-left: 18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px; margin-bottom: 24px;">
    <!-- ========================================================= -->
    <!-- 1. DOWNLOAD BACKUP PANEL -->
    <!-- ========================================================= -->
    <div>
        <div class="card" style="height: 100%; display: flex; flex-direction: column;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div class="card-title">
                    <i class="fa-solid fa-download"></i> Create &amp; Download Backup
                </div>
                <span class="badge badge-success"><i class="fa-solid fa-shield"></i> Safe</span>
            </div>

            <div style="padding: 24px; display: flex; flex-direction: column; flex: 1;">
                <div style="text-align: center; padding: 16px 10px; margin-bottom: 16px;">
                    <div style="width: 72px; height: 72px; border-radius: 50%; background: #e0f2fe; color: #0284c7; display: inline-flex; align-items: center; justify-content: center; font-size: 2rem; margin-bottom: 12px;">
                        <i class="fa-solid fa-database"></i>
                    </div>
                    <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--dark); margin-bottom: 6px;">
                        Complete Database Snapshot
                    </h3>
                    <p style="font-size: 0.85rem; color: var(--text-muted); max-width: 420px; margin: 0 auto;">
                        Exports all current student records, fee logs, attendance history, teacher salaries, examination marks, and configuration settings in standard SQL format.
                    </p>
                </div>

                <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 16px; margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; font-size: 0.85rem; padding: 6px 0; border-bottom: 1px dashed var(--border-color);">
                        <span style="color: var(--text-muted);">Database Name:</span>
                        <strong><?= e(DB_NAME); ?></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 0.85rem; padding: 6px 0; border-bottom: 1px dashed var(--border-color);">
                        <span style="color: var(--text-muted);">Total Tables:</span>
                        <strong><?= count($dbStats); ?> Tables</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 0.85rem; padding: 6px 0;">
                        <span style="color: var(--text-muted);">Estimated Size:</span>
                        <strong><?= number_format($totalSizeMB, 2); ?> MB</strong>
                    </div>
                </div>

                <div style="margin-top: auto;">
                    <a href="<?= BASE_URL; ?>/settings/backup.php?download=sql" class="btn btn-primary" style="width: 100%; justify-content: center; padding: 12px;">
                        <i class="fa-solid fa-file-arrow-down" style="font-size: 1.1rem;"></i> Download SQL Database Backup
                    </a>
                    <p class="form-hint" style="text-align: center; margin-top: 10px;">
                        Downloads a secure <code>.sql</code> file directly to your computer.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- 2. RESTORE BACKUP PANEL -->
    <!-- ========================================================= -->
    <div>
        <div class="card" style="height: 100%; display: flex; flex-direction: column;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div class="card-title">
                    <i class="fa-solid fa-rotate-left"></i> Restore Database
                </div>
                <span class="badge badge-danger"><i class="fa-solid fa-triangle-exclamation"></i> Overwrites Data</span>
            </div>

            <div style="padding: 24px; display: flex; flex-direction: column; flex: 1;">
                <!-- Caution Alert -->
                <div class="alert alert-warning" style="margin-bottom: 20px;">
                    <i class="fa-solid fa-triangle-exclamation alert-icon"></i>
                    <div class="alert-text">
                        <strong>Important Caution:</strong> Restoring a backup will replace existing database records with the contents of the uploaded SQL file. An automatic safety backup will be created before restoring.
                    </div>
                </div>

                <!-- Client-side on-page error container (No confusing alert popups) -->
                <div id="restoreClientError" class="alert alert-danger" style="display: none; margin-bottom: 20px;" role="alert">
                    <i class="fa-solid fa-circle-exclamation alert-icon"></i>
                    <div class="alert-text" id="restoreClientErrorText"></div>
                </div>

                <form method="POST" action="<?= BASE_URL; ?>/settings/backup.php" enctype="multipart/form-data" id="restoreForm">
                    <input type="hidden" name="action" value="restore_database">

                    <div class="form-group" style="margin-bottom: 20px;">
                        <label class="form-label" for="backup_file">Select SQL Backup File <span class="required">*</span></label>
                        <input type="file" name="backup_file" id="backup_file" class="form-control" accept=".sql" required>
                        <p class="form-hint">Accepted format: <code>.sql</code> backup files (Max: 50MB).</p>
                    </div>

                    <div class="form-group" style="margin-bottom: 24px;">
                        <label for="confirm_restore" style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 0.9rem; color: #1e293b; background: #fff1f2; border: 1px solid #fecdd3; border-radius: var(--radius-md); padding: 14px 16px;">
                            <input type="checkbox" name="confirm_restore" id="confirm_restore" value="1" style="width: 18px; height: 18px; cursor: pointer; accent-color: #dc2626;">
                            <span style="font-weight: 600;">I confirm that I want to restore this backup.</span>
                        </label>
                    </div>

                    <div style="margin-top: auto;">
                        <button type="button" id="restoreSubmitBtn" class="btn btn-danger" style="width: 100%; justify-content: center; padding: 12px; font-weight: 600;" onclick="handleRestoreClick()">
                            <i class="fa-solid fa-rotate-left"></i> Restore Database
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($safetyBackups)): ?>
<!-- ========================================================= -->
<!-- 3. SAFETY BACKUPS LIST -->
<!-- ========================================================= -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div class="card-title">
            <i class="fa-solid fa-shield-halved"></i> Pre-Restore Safety Snapshots
        </div>
        <span class="badge badge-info">Auto-generated</span>
    </div>
    <div style="padding: 20px;">
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 16px;">
            These automatic safety backups were taken immediately prior to database restorations. You can download any snapshot to recover prior data if needed.
        </p>
        <div class="table-responsive">
            <table class="table" style="width: 100%; margin-bottom: 0;">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>Backup Filename</th>
                        <th>Size</th>
                        <th style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($safetyBackups as $sb): ?>
                        <tr>
                            <td>
                                <i class="fa-regular fa-clock" style="color: var(--text-muted); margin-right: 6px;"></i>
                                <?= date('d M Y, h:i A', $sb['mtime']); ?>
                            </td>
                            <td><code><?= e($sb['filename']); ?></code></td>
                            <td><?= number_format($sb['size'] / 1024, 1); ?> KB</td>
                            <td style="text-align: right;">
                                <a href="<?= BASE_URL; ?>/settings/backup.php?download_safety=<?= urlencode($sb['filename']); ?>" class="btn btn-sm btn-secondary" title="Download Snapshot">
                                    <i class="fa-solid fa-download"></i> Download
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ========================================================= -->
<!-- RESTORE CONFIRMATION MODAL -->
<!-- ========================================================= -->
<div class="modal-overlay" id="restoreModal" style="display: none;">
    <div class="modal-box" style="text-align: center; max-width: 480px;">
        <div class="modal-icon-danger" style="margin: 0 auto 16px;">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h3 class="modal-title" style="margin-bottom: 8px;">Confirm Database Restoration</h3>
        <p class="modal-desc" style="margin-bottom: 16px; color: var(--text-muted); font-size: 0.9rem; line-height: 1.5;">
            Are you sure you want to restore the database? This action will replace current records with the contents of the uploaded backup.
        </p>
        <div style="background: #e0f2fe; border: 1px solid #bae6fd; border-radius: 6px; padding: 10px 14px; margin-bottom: 20px; text-align: left; font-size: 0.82rem; color: #0369a1;">
            <i class="fa-solid fa-shield-halved" style="margin-right: 6px;"></i>
            <strong>Safety Guard:</strong> A fresh backup of your current database will be saved automatically before restoration starts.
        </div>
        <div class="modal-actions" style="justify-content: center; gap: 12px;">
            <button type="button" class="btn btn-secondary" onclick="closeRestoreModal()">Cancel</button>
            <button type="button" class="btn btn-danger" id="modalConfirmBtn" onclick="submitRestoreForm()">
                <i class="fa-solid fa-rotate-left"></i> Yes, Restore Database
            </button>
        </div>
    </div>
</div>

<script>
function clearRestoreError() {
    const errorBox = document.getElementById('restoreClientError');
    const errorText = document.getElementById('restoreClientErrorText');
    if (errorBox) {
        errorBox.style.display = 'none';
    }
    if (errorText) {
        errorText.innerText = '';
    }
}

function showRestoreError(message) {
    const errorBox = document.getElementById('restoreClientError');
    const errorText = document.getElementById('restoreClientErrorText');
    if (errorBox && errorText) {
        errorText.innerText = message;
        errorBox.style.display = 'flex';
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function handleRestoreClick() {
    clearRestoreError();

    const fileInput = document.getElementById('backup_file');
    const confirmBox = document.getElementById('confirm_restore');

    if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
        showRestoreError('Please select an SQL backup file to restore.');
        if (fileInput) fileInput.focus();
        return;
    }

    const filename = fileInput.files[0].name.toLowerCase();
    if (!filename.endsWith('.sql')) {
        showRestoreError('The selected file must have a .sql extension.');
        fileInput.focus();
        return;
    }

    if (!confirmBox || !confirmBox.checked) {
        showRestoreError('Please check the confirmation box: "I confirm that I want to restore this backup."');
        if (confirmBox) confirmBox.focus();
        return;
    }

    // Show modal confirmation dialog
    document.getElementById('restoreModal').style.display = 'flex';
}

function closeRestoreModal() {
    document.getElementById('restoreModal').style.display = 'none';
}

function submitRestoreForm() {
    closeRestoreModal();
    const btn = document.getElementById('restoreSubmitBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Restoring Database... Please Wait';
    }
    document.getElementById('restoreForm').submit();
}

// Auto-clear error when user interacts with inputs
document.getElementById('confirm_restore').addEventListener('change', function() {
    if (this.checked) clearRestoreError();
});
document.getElementById('backup_file').addEventListener('change', function() {
    if (this.files && this.files.length > 0) clearRestoreError();
});

// Close modal on outside click
window.addEventListener('click', function(e) {
    const modal = document.getElementById('restoreModal');
    if (e.target === modal) closeRestoreModal();
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
