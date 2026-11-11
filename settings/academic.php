<?php
/**
 * School Management System - Settings Module: Academic Settings
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_admin();

$pageTitle = 'Academic Settings';
$activePage = 'settings_academic';

$errors = [];
$currentSettings = get_all_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $academicSession   = trim($_POST['academic_session'] ?? '');
    $passingPercentage = trim($_POST['passing_percentage'] ?? '40');
    $gradingOption     = trim($_POST['grading_option'] ?? 'standard');
    $termSystem        = trim($_POST['term_system'] ?? '3_terms');

    // Validation
    if ($academicSession === '') {
        $errors[] = 'Academic Session / Year is required.';
    }

    $passPctFloat = (float)$passingPercentage;
    if (!is_numeric($passingPercentage) || $passPctFloat <= 0 || $passPctFloat > 100) {
        $errors[] = 'Passing Percentage must be a valid number between 1% and 100%.';
    }

    if (empty($errors)) {
        set_setting('academic_session', $academicSession);
        set_setting('passing_percentage', (string)round($passPctFloat, 1));
        set_setting('grading_option', $gradingOption);
        set_setting('term_system', $termSystem);

        $GLOBALS['_school_settings_cache'] = null;
        $currentSettings = get_all_settings();

        set_flash('success', 'Academic settings updated successfully.');
        header('Location: ' . BASE_URL . '/settings/academic.php');
        exit;
    }
}

$currentSession  = $currentSettings['academic_session'] ?? '2024-2025';
$currentPassPct  = (float)($currentSettings['passing_percentage'] ?? '40');
$currentGrading  = $currentSettings['grading_option'] ?? 'standard';
$currentTermSys  = $currentSettings['term_system'] ?? '3_terms';

include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div class="card-title">
            <i class="fa-solid fa-graduation-cap"></i> Academic &amp; Grading Settings
        </div>
        <span class="badge badge-primary"><i class="fa-solid fa-shield-halved"></i> Administrator Only</span>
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

    <form method="POST" action="<?= BASE_URL; ?>/settings/academic.php" style="padding: 24px;">
        <!-- Information Alert -->
        <div class="alert alert-info" style="margin-bottom: 24px;">
            <i class="fa-solid fa-circle-info alert-icon"></i>
            <div class="alert-text">
                <strong>Academic Configuration Policy:</strong> Adjusting the academic session or passing percentage configures institutional standards for future evaluations. <strong>Existing exam marks and student historical records are preserved and will not be altered automatically.</strong>
            </div>
        </div>

        <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-bottom: 24px;">
            <div class="form-group">
                <label class="form-label" for="academic_session">Current Academic Session / Year <span class="required">*</span></label>
                <input type="text" name="academic_session" id="academic_session" class="form-control" 
                       value="<?= e($currentSession); ?>" placeholder="e.g. 2024-2025" required>
                <p class="form-hint">Used as the active default across examinations, grade entries, and report cards.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="passing_percentage">School Minimum Passing Percentage (%) <span class="required">*</span></label>
                <div style="position: relative;">
                    <input type="number" step="0.1" min="1" max="100" name="passing_percentage" id="passing_percentage" class="form-control" 
                           value="<?= e($currentPassPct); ?>" required style="padding-right: 40px;">
                    <span style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); font-weight: 700; color: var(--text-muted);">%</span>
                </div>
                <p class="form-hint">Marks below this threshold receive a failing grade (Grade F). Standard default is 40% (or 33% / 50%).</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="grading_option">Default Grading System</label>
                <select name="grading_option" id="grading_option" class="form-control">
                    <option value="standard" <?= ($currentGrading === 'standard') ? 'selected' : ''; ?>>Standard 7-Tier Scale (A+, A, B, C, D, E, F)</option>
                    <option value="simple_letter" <?= ($currentGrading === 'simple_letter') ? 'selected' : ''; ?>>Letter Scale (A, B, C, D, F)</option>
                    <option value="gpa_only" <?= ($currentGrading === 'gpa_only') ? 'selected' : ''; ?>>4.0 GPA Standard</option>
                </select>
                <p class="form-hint">Compatible with the existing Exam &amp; Results calculation module.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="term_system">Academic Term Structure</label>
                <select name="term_system" id="term_system" class="form-control">
                    <option value="3_terms" <?= ($currentTermSys === '3_terms') ? 'selected' : ''; ?>>3 Terms (First Term, Mid-Term, Final Term)</option>
                    <option value="2_semesters" <?= ($currentTermSys === '2_semesters') ? 'selected' : ''; ?>>2 Semesters (Semester 1 &amp; Semester 2)</option>
                    <option value="4_quarters" <?= ($currentTermSys === '4_quarters') ? 'selected' : ''; ?>>4 Quarters (Q1, Q2, Q3, Q4)</option>
                    <option value="annual" <?= ($currentTermSys === 'annual') ? 'selected' : ''; ?>>Annual Examination System</option>
                </select>
                <p class="form-hint">Standard lifecycle organization for scheduling exams and term results.</p>
            </div>
        </div>

        <!-- Live Grading Scale Preview Table -->
        <h4 style="font-size: 1rem; font-weight: 700; color: var(--primary); margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-table-list"></i> Active Examination Grading Reference Table
        </h4>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 16px;">
            How student scores are classified in reports, marksheets, and report cards based on the configured passing threshold of <strong><?= e($currentPassPct); ?>%</strong>:
        </p>

        <div class="table-responsive" style="margin-bottom: 24px; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
            <table class="data-table" style="margin: 0;">
                <thead>
                    <tr>
                        <th style="width: 15%;">Grade</th>
                        <th style="width: 25%;">Percentage Range</th>
                        <th style="width: 15%;">GPA Equivalent</th>
                        <th style="width: 25%;">Remarks</th>
                        <th style="width: 20%;">Result Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="badge badge-success" style="font-size: 0.85rem; font-weight: 800;">A+</span></td>
                        <td>90.00% &ndash; 100.00%</td>
                        <td>4.0</td>
                        <td>Outstanding</td>
                        <td><span class="badge badge-success">Passed with Distinction</span></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-success" style="font-size: 0.85rem; font-weight: 800;">A</span></td>
                        <td>80.00% &ndash; 89.99%</td>
                        <td>3.7</td>
                        <td>Excellent</td>
                        <td><span class="badge badge-success">Passed</span></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-primary" style="font-size: 0.85rem; font-weight: 800;">B</span></td>
                        <td>70.00% &ndash; 79.99%</td>
                        <td>3.0</td>
                        <td>Very Good</td>
                        <td><span class="badge badge-success">Passed</span></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-info" style="font-size: 0.85rem; font-weight: 800;">C</span></td>
                        <td>60.00% &ndash; 69.99%</td>
                        <td>2.5</td>
                        <td>Good</td>
                        <td><span class="badge badge-success">Passed</span></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-warning" style="font-size: 0.85rem; font-weight: 800;">D</span></td>
                        <td>50.00% &ndash; 59.99%</td>
                        <td>2.0</td>
                        <td>Fair</td>
                        <td><span class="badge badge-success">Passed</span></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-warning" style="font-size: 0.85rem; font-weight: 800;">E</span></td>
                        <td><?= number_format($currentPassPct, 2); ?>% &ndash; 49.99%</td>
                        <td>1.0</td>
                        <td>Pass</td>
                        <td><span class="badge badge-warning">Passed (Borderline)</span></td>
                    </tr>
                    <tr style="background-color: #fff1f2;">
                        <td><span class="badge badge-danger" style="font-size: 0.85rem; font-weight: 800;">F</span></td>
                        <td>Below <?= number_format($currentPassPct, 2); ?>%</td>
                        <td>0.0</td>
                        <td>Fail</td>
                        <td><span class="badge badge-danger">Needs Improvement</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="form-actions" style="padding-top: 16px; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end; gap: 12px;">
            <a href="<?= BASE_URL; ?>/dashboard.php" class="btn btn-secondary">
                <i class="fa-solid fa-xmark"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk"></i> Save Academic Settings
            </button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
