<?php
/**
 * Teacher Attendance System - Teacher Class Assignments (Admin Only)
 * Manage which classes and sections are assigned to each teacher
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Strict Admin Only Guard
require_admin();

$pageTitle = 'Teacher Class Assignments';
$activePage = 'attendance_assignments';

$errors = [];

$standardClasses = [
    'Class 1', 'Class 2', 'Class 3', 'Class 4',
    'Class 5', 'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'Class 11', 'Class 12'
];
$standardSections = ['A', 'B'];

// 1. Handle Add Assignment
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign') {
    $teacherId = (int)($_POST['teacher_id'] ?? 0);
    $class = trim($_POST['class'] ?? '');
    $section = trim($_POST['section'] ?? '');

    if ($teacherId <= 0) {
        $errors[] = 'Please select a valid teacher.';
    }
    if (empty($class) || !in_array($class, $standardClasses, true)) {
        $errors[] = 'Please select a valid class.';
    }
    if (empty($section) || !in_array($section, $standardSections, true)) {
        $errors[] = 'Please select a valid section.';
    }

    if (empty($errors)) {
        try {
            // Check if this teacher is already assigned to this class and section
            $checkStmt = $pdo->prepare("
                SELECT id FROM teacher_classes 
                WHERE teacher_id = :tid AND class = :cls AND section = :sec 
                LIMIT 1
            ");
            $checkStmt->execute([
                ':tid' => $teacherId,
                ':cls' => $class,
                ':sec' => $section
            ]);

            if ($checkStmt->fetch()) {
                $errors[] = 'This teacher is already assigned to ' . e($class) . ' (Section ' . e($section) . ').';
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO teacher_classes (teacher_id, class, section) 
                    VALUES (:tid, :cls, :sec)
                ");
                $ins->execute([
                    ':tid' => $teacherId,
                    ':cls' => $class,
                    ':sec' => $section
                ]);

                // Fetch teacher name for message
                $tName = $pdo->query("SELECT teacher_name FROM teachers WHERE id = {$teacherId}")->fetchColumn();
                set_flash('success', "Assigned <strong>" . e($tName) . "</strong> to <strong>" . e($class) . " (Section " . e($section) . ")</strong> successfully!");
                header('Location: ' . BASE_URL . '/attendance/manage_assignments.php');
                exit;
            }
        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

// 2. Handle Remove Assignment
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'unassign') {
    $assignId = (int)($_POST['assignment_id'] ?? 0);
    if ($assignId > 0) {
        try {
            $del = $pdo->prepare("DELETE FROM teacher_classes WHERE id = :id");
            $del->execute([':id' => $assignId]);
            set_flash('success', 'Class assignment removed successfully.');
            header('Location: ' . BASE_URL . '/attendance/manage_assignments.php');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Failed to remove assignment: ' . $e->getMessage();
        }
    }
}

// 3. Fetch Teachers and Existing Assignments
try {
    $teachers = $pdo->query("SELECT id, teacher_name, subject, email, username FROM teachers WHERE status = 'Active' ORDER BY teacher_name ASC")->fetchAll(PDO::FETCH_ASSOC);

    $assignments = $pdo->query("
        SELECT tc.id AS assignment_id, tc.class, tc.section, tc.created_at,
               t.id AS teacher_id, t.teacher_name, t.subject, t.email, t.username,
               (SELECT COUNT(*) FROM students s WHERE s.class = tc.class AND s.section = tc.section) AS student_count
        FROM teacher_classes tc
        JOIN teachers t ON tc.teacher_id = t.id
        ORDER BY tc.class ASC, tc.section ASC, t.teacher_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $errors[] = 'Database fetch error: ' . $e->getMessage();
    $teachers = [];
    $assignments = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Render Flash Messages -->
<?= render_flash(); ?>

<!-- Header Card -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-user-gear" style="color: var(--primary);"></i>
                <span>Teacher Class & Section Assignments</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Designate which classes and sections each teacher has permission to mark attendance for.
            </p>
        </div>

        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/attendance/take.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-clipboard-user"></i> Mark Attendance
            </a>
            <a href="<?= BASE_URL; ?>/attendance/reports.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-chart-column"></i> Attendance Reports
            </a>
            <a href="<?= BASE_URL; ?>/attendance/index.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-arrow-left"></i> Overview
            </a>
        </div>
    </div>
</div>

<!-- Errors Display -->
<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert" style="margin-bottom: 20px;">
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

<!-- ========================================================================
     ASSIGNMENT FORM (Add New Class Assignment)
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-user-plus"></i>
            <span>Assign Teacher to Class & Section</span>
        </div>
    </div>

    <form method="POST" action="<?= BASE_URL; ?>/attendance/manage_assignments.php">
        <input type="hidden" name="action" value="assign">

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; align-items: flex-end;">
            
            <!-- Select Teacher -->
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label" for="teacher_id" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                    Select Teacher <span class="required" style="color: var(--danger);">*</span>
                </label>
                <select name="teacher_id" id="teacher_id" class="form-control" required style="height: 42px; font-weight: 600;">
                    <option value="">-- Choose Faculty Member --</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= $t['id']; ?>">
                            <?= e($t['teacher_name']); ?> (<?= e($t['subject']); ?>) &bull; @<?= e($t['username']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Select Class -->
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label" for="class" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                    Academic Class <span class="required" style="color: var(--danger);">*</span>
                </label>
                <select name="class" id="class" class="form-control" required style="height: 42px; font-weight: 600;">
                    <option value="">-- Choose Class --</option>
                    <?php foreach ($standardClasses as $c): ?>
                        <option value="<?= e($c); ?>"><?= e($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Select Section -->
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label" for="section" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                    Section <span class="required" style="color: var(--danger);">*</span>
                </label>
                <select name="section" id="section" class="form-control" required style="height: 42px; font-weight: 600;">
                    <option value="A">Section A</option>
                    <option value="B">Section B</option>
                </select>
            </div>

            <!-- Submit Button -->
            <div>
                <button type="submit" class="btn btn-primary" style="height: 42px; width: 100%; font-weight: 700;">
                    <i class="fa-solid fa-link"></i> Assign Teacher
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ========================================================================
     CURRENT ASSIGNMENTS TABLE
     ======================================================================== -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-list-check"></i>
            <span>Active Teacher Class Allocations</span>
        </div>
        <span class="badge badge-info" style="font-size: 0.8rem;">
            <?= count($assignments); ?> Active Assignment<?= count($assignments) !== 1 ? 's' : ''; ?>
        </span>
    </div>

    <?php if (empty($assignments)): ?>
        <div style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
            <i class="fa-solid fa-chalkboard-user" style="font-size: 2.8rem; color: #cbd5e1; margin-bottom: 10px; display: block;"></i>
            <h4 style="color: var(--dark); margin-bottom: 4px;">No Class Assignments Found</h4>
            <p style="font-size: 0.88rem; max-width: 440px; margin: 0 auto;">
                Assign teachers to classes and sections using the form above.
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">#</th>
                        <th>Class & Section</th>
                        <th>Enrolled Students</th>
                        <th>Assigned Teacher</th>
                        <th>Subject</th>
                        <th>Teacher Portal Username</th>
                        <th style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignments as $idx => $a): ?>
                        <tr>
                            <td style="text-align: center; font-weight: 700; color: var(--text-muted);">
                                <?= $idx + 1; ?>
                            </td>
                            <td>
                                <strong style="color: var(--dark); font-size: 0.95rem;"><?= e($a['class']); ?></strong>
                                <span class="ssp-section-circle" style="width: 24px; height: 24px; font-size: 0.76rem; margin-left: 6px;">
                                    <?= e($a['section']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-info"><?= $a['student_count']; ?> Students</span>
                            </td>
                            <td>
                                <strong style="color: var(--primary);"><?= e($a['teacher_name']); ?></strong>
                            </td>
                            <td><?= e($a['subject']); ?></td>
                            <td>
                                <code style="background: #f1f5f9; padding: 3px 8px; border-radius: 4px; font-size: 0.82rem; color: #0f172a;">
                                    <?= e($a['username']); ?>
                                </code>
                            </td>
                            <td style="text-align: right;">
                                <form method="POST" action="<?= BASE_URL; ?>/attendance/manage_assignments.php" style="display: inline;" 
                                      onsubmit="return confirm('Are you sure you want to remove <?= e(addslashes($a['teacher_name'])); ?> from <?= e(addslashes($a['class'])); ?> Section <?= e(addslashes($a['section'])); ?>?');">
                                    <input type="hidden" name="action" value="unassign">
                                    <input type="hidden" name="assignment_id" value="<?= $a['assignment_id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Unassign Teacher">
                                        <i class="fa-solid fa-trash"></i> Unassign
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
