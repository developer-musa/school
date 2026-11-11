<?php
/**
 * School Management System - Settings Module: School Information
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_admin();

$pageTitle = 'School Information';
$activePage = 'settings_school_info';

$errors = [];
$success = '';

// Load current settings
$currentSettings = get_all_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $schoolName      = trim($_POST['school_name'] ?? '');
    $schoolTagline   = trim($_POST['school_tagline'] ?? '');
    $schoolAddress   = trim($_POST['school_address'] ?? '');
    $schoolPhone     = trim($_POST['school_phone'] ?? '');
    $schoolEmail     = trim($_POST['school_email'] ?? '');
    $principalName   = trim($_POST['principal_name'] ?? '');
    $academicSession = trim($_POST['academic_session'] ?? '');
    $removeLogo      = isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1';

    // Validation
    if ($schoolName === '') {
        $errors[] = 'School Name is required.';
    }
    if ($schoolEmail !== '' && !filter_var($schoolEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please provide a valid email address.';
    }

    // Logo upload handling
    $currentLogo = $currentSettings['school_logo'] ?? '';
    $newLogoName = $currentLogo;

    if ($removeLogo && !empty($currentLogo)) {
        if (file_exists(LOGO_UPLOAD_DIR . $currentLogo)) {
            @unlink(LOGO_UPLOAD_DIR . $currentLogo);
        }
        $newLogoName = '';
    }

    if (isset($_FILES['school_logo']) && $_FILES['school_logo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['school_logo'];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'svg'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExtensions)) {
            $errors[] = 'Invalid logo format. Only JPG, PNG, WEBP, and SVG are allowed.';
        } elseif ($file['size'] > 3 * 1024 * 1024) {
            $errors[] = 'School logo image must not exceed 3MB.';
        } else {
            if (!is_dir(LOGO_UPLOAD_DIR)) {
                mkdir(LOGO_UPLOAD_DIR, 0755, true);
            }
            // Remove old logo if replacing
            if (!empty($currentLogo) && file_exists(LOGO_UPLOAD_DIR . $currentLogo)) {
                @unlink(LOGO_UPLOAD_DIR . $currentLogo);
            }
            $newLogoName = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], LOGO_UPLOAD_DIR . $newLogoName)) {
                $errors[] = 'Failed to save uploaded logo image.';
            }
        }
    }

    if (empty($errors)) {
        set_setting('school_name', $schoolName);
        set_setting('school_tagline', $schoolTagline);
        set_setting('school_address', $schoolAddress);
        set_setting('school_phone', $schoolPhone);
        set_setting('school_email', $schoolEmail);
        set_setting('principal_name', $principalName);
        set_setting('academic_session', $academicSession);
        set_setting('school_logo', $newLogoName);

        // Refresh settings
        $GLOBALS['_school_settings_cache'] = null;
        $currentSettings = get_all_settings();

        set_flash('success', 'School Information settings have been updated successfully.');
        header('Location: ' . BASE_URL . '/settings/school_info.php');
        exit;
    }
}

$logoUrl = get_school_logo_url();

include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div class="card-title">
            <i class="fa-solid fa-school"></i> School Information Settings
        </div>
        <div>
            <span class="badge badge-primary"><i class="fa-solid fa-shield-halved"></i> Administrator Only</span>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert" style="margin: 20px 24px 0;">
            <i class="fa-solid fa-circle-exclamation alert-icon"></i>
            <div class="alert-text">
                <ul style="margin:0; padding-left: 18px;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= BASE_URL; ?>/settings/school_info.php" enctype="multipart/form-data" style="padding: 24px;">
        <!-- School Branding Header Section -->
        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 20px; margin-bottom: 24px;">
            <h4 style="font-size: 1rem; font-weight: 700; color: var(--primary); margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-image"></i> Official School Logo &amp; Identity
            </h4>

            <div style="display: flex; align-items: center; gap: 24px; flex-wrap: wrap;">
                <div style="text-align: center;">
                    <div id="logoPreviewContainer" style="width: 110px; height: 110px; border-radius: 12px; border: 2px dashed #cbd5e1; display: flex; align-items: center; justify-content: center; background: #ffffff; overflow: hidden; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 8px;">
                        <?php if ($logoUrl): ?>
                            <img id="logoPreview" src="<?= e($logoUrl); ?>" alt="School Logo" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                        <?php else: ?>
                            <div id="logoPlaceholder" style="font-size: 2.5rem; color: var(--primary);">
                                <i class="fa-solid fa-graduation-cap"></i>
                            </div>
                            <img id="logoPreview" src="" alt="School Logo" style="max-width: 100%; max-height: 100%; object-fit: contain; display: none;">
                        <?php endif; ?>
                    </div>
                    <span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">Current Logo</span>
                </div>

                <div style="flex: 1; min-width: 250px;">
                    <label class="form-label" for="school_logo">Upload New Logo</label>
                    <input type="file" name="school_logo" id="school_logo" class="form-control" accept=".jpg,.jpeg,.png,.webp,.svg,image/*">
                    <p class="form-hint" style="margin-top: 6px;">
                        Recommended square format (PNG or SVG with transparent background). Maximum file size: 3MB.
                    </p>

                    <?php if ($logoUrl): ?>
                        <div style="margin-top: 10px;">
                            <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 0.85rem; color: var(--danger); cursor: pointer;">
                                <input type="checkbox" name="remove_logo" value="1">
                                <span><i class="fa-solid fa-trash-can"></i> Remove current logo and revert to default icon</span>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- School General Details -->
        <h4 style="font-size: 1rem; font-weight: 700; color: var(--primary); margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-circle-info"></i> Institutional Information
        </h4>

        <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px;">
            <div class="form-group">
                <label class="form-label" for="school_name">School Name <span class="required">*</span></label>
                <input type="text" name="school_name" id="school_name" class="form-control" 
                       value="<?= e($currentSettings['school_name'] ?? 'Madina Public School'); ?>" 
                       placeholder="e.g. Madina Public School" required>
                <p class="form-hint">Appears on report cards, fee challans, salary slips, and headers.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="school_tagline">Motto / Tagline</label>
                <input type="text" name="school_tagline" id="school_tagline" class="form-control" 
                       value="<?= e($currentSettings['school_tagline'] ?? 'Excellence in Education'); ?>" 
                       placeholder="e.g. Excellence in Education">
                <p class="form-hint">Official tagline displayed under the school name on printable forms.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="principal_name">Principal / Head of Institution</label>
                <input type="text" name="principal_name" id="principal_name" class="form-control" 
                       value="<?= e($currentSettings['principal_name'] ?? 'Dr. Muhammad Tariq'); ?>" 
                       placeholder="e.g. Dr. Muhammad Tariq">
                <p class="form-hint">Appears in the signature zone of official documents &amp; report cards.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="academic_session">School Session / Academic Year</label>
                <input type="text" name="academic_session" id="academic_session" class="form-control" 
                       value="<?= e($currentSettings['academic_session'] ?? '2024-2025'); ?>" 
                       placeholder="e.g. 2024-2025">
                <p class="form-hint">The active session used across admissions, fees, and exams.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="school_phone">Contact Phone / Helpline</label>
                <input type="text" name="school_phone" id="school_phone" class="form-control" 
                       value="<?= e($currentSettings['school_phone'] ?? '+92 (51) 111-222-333'); ?>" 
                       placeholder="e.g. +92 (51) 111-222-333">
                <p class="form-hint">Official contact telephone for parent queries and printouts.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="school_email">Official Email Address</label>
                <input type="email" name="school_email" id="school_email" class="form-control" 
                       value="<?= e($currentSettings['school_email'] ?? 'info@edumanage.edu'); ?>" 
                       placeholder="e.g. info@edumanage.edu">
                <p class="form-hint">Official email displayed in invoice headers and document footers.</p>
            </div>
        </div>

        <div class="form-group" style="margin-top: 16px;">
            <label class="form-label" for="school_address">Campus Address</label>
            <textarea name="school_address" id="school_address" class="form-control" rows="2" 
                      placeholder="e.g. Main Campus, Education City, Islamabad"><?= e($currentSettings['school_address'] ?? 'Main Campus, Education City'); ?></textarea>
            <p class="form-hint">Full mailing address for official school correspondence and challan vouchers.</p>
        </div>

        <div class="form-actions" style="margin-top: 28px; padding-top: 16px; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end; gap: 12px;">
            <a href="<?= BASE_URL; ?>/dashboard.php" class="btn btn-secondary">
                <i class="fa-solid fa-xmark"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk"></i> Save School Information
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const logoInput = document.getElementById('school_logo');
    const logoPreview = document.getElementById('logoPreview');
    const logoPlaceholder = document.getElementById('logoPlaceholder');

    if (logoInput && logoPreview) {
        logoInput.addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    logoPreview.src = e.target.result;
                    logoPreview.style.display = 'block';
                    if (logoPlaceholder) {
                        logoPlaceholder.style.display = 'none';
                    }
                };
                reader.readAsDataURL(file);
            }
        });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
