<?php
/**
 * School Management System - Settings Module: System Preferences
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_admin();

$pageTitle = 'System Preferences';
$activePage = 'settings_preferences';

$errors = [];
$currentSettings = get_all_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currencySymbol    = trim($_POST['currency_symbol'] ?? 'Rs.');
    $currencyPosition  = trim($_POST['currency_position'] ?? 'before');
    $dateFormat        = trim($_POST['date_format'] ?? 'd M Y');
    $showLogoHeader    = isset($_POST['show_logo_header']) && $_POST['show_logo_header'] === '1' ? '1' : '0';
    $showLogoSlip      = isset($_POST['show_logo_slip']) && $_POST['show_logo_slip'] === '1' ? '1' : '0';
    $defaultPageRows   = (int)($_POST['default_page_rows'] ?? 10);
    $themeColor        = trim($_POST['theme_color'] ?? '#1E3A5F');

    if ($currencySymbol === '') {
        $errors[] = 'Currency Symbol is required.';
    }
    if ($dateFormat === '') {
        $errors[] = 'Date Format is required.';
    }

    if (empty($errors)) {
        set_setting('currency_symbol', $currencySymbol);
        set_setting('currency_position', $currencyPosition);
        set_setting('date_format', $dateFormat);
        set_setting('show_logo_header', $showLogoHeader);
        set_setting('show_logo_slip', $showLogoSlip);
        set_setting('default_page_rows', (string)$defaultPageRows);
        set_setting('theme_color', $themeColor);

        $GLOBALS['_school_settings_cache'] = null;
        $currentSettings = get_all_settings();

        set_flash('success', 'System Preferences have been updated successfully.');
        header('Location: ' . BASE_URL . '/settings/preferences.php');
        exit;
    }
}

$curSymbol      = $currentSettings['currency_symbol'] ?? 'Rs.';
$curPos         = $currentSettings['currency_position'] ?? 'before';
$curDateFormat  = $currentSettings['date_format'] ?? 'd M Y';
$showLogoHeader = ($currentSettings['show_logo_header'] ?? '1') === '1';
$showLogoSlip   = ($currentSettings['show_logo_slip'] ?? '1') === '1';
$pageRows       = (int)($currentSettings['default_page_rows'] ?? 10);
$curTheme       = $currentSettings['theme_color'] ?? '#1E3A5F';

include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div class="card-title">
            <i class="fa-solid fa-sliders"></i> System Preferences
        </div>
        <span class="badge badge-primary"><i class="fa-solid fa-shield-halved"></i> Administrator Only</span>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert" style="margin: 20px 24px 0;">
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

    <form method="POST" action="<?= BASE_URL; ?>/settings/preferences.php" style="padding: 24px;">
        <!-- 1. CURRENCY & FINANCIAL DISPLAY -->
        <h4 style="font-size: 1rem; font-weight: 700; color: var(--primary); margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-money-bill-wave"></i> Currency &amp; Financial Settings
        </h4>

        <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 28px;">
            <div class="form-group">
                <label class="form-label" for="currency_symbol">Currency Symbol <span class="required">*</span></label>
                <input type="text" name="currency_symbol" id="currency_symbol" class="form-control" 
                       value="<?= e($curSymbol); ?>" placeholder="e.g. Rs., PKR, $, £" required>
                <p class="form-hint">Displayed across Fees, Dues, Salaries, and Expense slips.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="currency_position">Currency Display Position</label>
                <select name="currency_position" id="currency_position" class="form-control">
                    <option value="before" <?= ($curPos === 'before') ? 'selected' : ''; ?>>Before Amount (e.g. <?= e($curSymbol); ?> 5,000)</option>
                    <option value="after" <?= ($curPos === 'after') ? 'selected' : ''; ?>>After Amount (e.g. 5,000 <?= e($curSymbol); ?>)</option>
                </select>
                <p class="form-hint">Format used when rendering currency numbers in vouchers.</p>
            </div>
        </div>

        <!-- 2. DATE & TIME FORMATS -->
        <h4 style="font-size: 1rem; font-weight: 700; color: var(--primary); margin-bottom: 16px; display: flex; align-items: center; gap: 8px; border-top: 1px solid var(--border-color); padding-top: 24px;">
            <i class="fa-solid fa-calendar-days"></i> Date &amp; Regional Formatting
        </h4>

        <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 28px;">
            <div class="form-group">
                <label class="form-label" for="date_format">System Date Format <span class="required">*</span></label>
                <select name="date_format" id="date_format" class="form-control">
                    <option value="d M Y" <?= ($curDateFormat === 'd M Y') ? 'selected' : ''; ?>>29 Oct 2026 (d M Y)</option>
                    <option value="d/m/Y" <?= ($curDateFormat === 'd/m/Y') ? 'selected' : ''; ?>>29/10/2026 (d/m/Y)</option>
                    <option value="Y-m-d" <?= ($curDateFormat === 'Y-m-d') ? 'selected' : ''; ?>>2026-10-29 (Y-m-d)</option>
                    <option value="F j, Y" <?= ($curDateFormat === 'F j, Y') ? 'selected' : ''; ?>>October 29, 2026 (F j, Y)</option>
                    <option value="m/d/Y" <?= ($curDateFormat === 'm/d/Y') ? 'selected' : ''; ?>>10/29/2026 (m/d/Y)</option>
                </select>
                <p class="form-hint">Standard date format applied to lists, tables, and receipts.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="default_page_rows">Default Records Per Page</label>
                <select name="default_page_rows" id="default_page_rows" class="form-control">
                    <option value="10" <?= ($pageRows === 10) ? 'selected' : ''; ?>>10 Records per page</option>
                    <option value="25" <?= ($pageRows === 25) ? 'selected' : ''; ?>>25 Records per page</option>
                    <option value="50" <?= ($pageRows === 50) ? 'selected' : ''; ?>>50 Records per page</option>
                    <option value="100" <?= ($pageRows === 100) ? 'selected' : ''; ?>>100 Records per page</option>
                </select>
                <p class="form-hint">Pagination limit for student, teacher, and payroll tables.</p>
            </div>
        </div>

        <!-- 3. BRANDING & DISPLAY PREFERENCES -->
        <h4 style="font-size: 1rem; font-weight: 700; color: var(--primary); margin-bottom: 16px; display: flex; align-items: center; gap: 8px; border-top: 1px solid var(--border-color); padding-top: 24px;">
            <i class="fa-solid fa-desktop"></i> Branding &amp; Appearance Display
        </h4>

        <div style="display: flex; flex-direction: column; gap: 14px; margin-bottom: 28px;">
            <label style="display: flex; align-items: center; gap: 12px; cursor: pointer; font-size: 0.9rem; color: #1e293b;">
                <input type="checkbox" name="show_logo_header" value="1" <?= $showLogoHeader ? 'checked' : ''; ?> style="width: 18px; height: 18px; accent-color: var(--primary);">
                <span>
                    <strong>Display school logo in Portal Brand &amp; Topbar:</strong> Render institutional logo if uploaded instead of default graduation icon.
                </span>
            </label>

            <label style="display: flex; align-items: center; gap: 12px; cursor: pointer; font-size: 0.9rem; color: #1e293b;">
                <input type="checkbox" name="show_logo_slip" value="1" <?= $showLogoSlip ? 'checked' : ''; ?> style="width: 18px; height: 18px; accent-color: var(--primary);">
                <span>
                    <strong>Display school logo on printable documents:</strong> Show school emblem in fee challans, salary slips, and report cards.
                </span>
            </label>
        </div>

        <!-- 4. COLOR THEME COMPATIBILITY -->
        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; margin-bottom: 24px;">
            <div style="font-weight: 700; font-size: 0.92rem; color: var(--primary); margin-bottom: 6px;">
                <i class="fa-solid fa-palette"></i> Design System Compatibility
            </div>
            <p style="font-size: 0.82rem; color: var(--text-muted); margin: 0 0 12px;">
                System follows standard Light Blue header and dark navy navigation theme designed for maximum contrast and readability across school devices.
            </p>
            <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                <div style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.8rem; background: #D9EEFF; color: #1E3A5F; padding: 4px 10px; border-radius: 6px; font-weight: 700;">
                    <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #1E3A5F;"></span>
                    Module Header: Light Blue (#D9EEFF)
                </div>
                <div style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.8rem; background: #0F2A4A; color: #ffffff; padding: 4px 10px; border-radius: 6px; font-weight: 700;">
                    <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #C5E4FF;"></span>
                    Sidebar: Deep Navy (#0F2A4A)
                </div>
                <div style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.8rem; background: #4f46e5; color: #ffffff; padding: 4px 10px; border-radius: 6px; font-weight: 700;">
                    <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #ffffff;"></span>
                    Submenu Active: Indigo Accent (#4f46e5)
                </div>
            </div>
        </div>

        <div class="form-actions" style="padding-top: 16px; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end; gap: 12px;">
            <a href="<?= BASE_URL; ?>/dashboard.php" class="btn btn-secondary">
                <i class="fa-solid fa-xmark"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk"></i> Save System Preferences
            </button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
