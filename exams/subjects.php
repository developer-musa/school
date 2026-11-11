<?php
/**
 * Exam & Results Module - Subjects & Marks Configuration
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin access required
require_admin();

$pageTitle = 'Subjects & Marks Configuration';
$activePage = 'exams_subjects';

$selectedExamId = (int)($_GET['exam_id'] ?? 0);
$selectedClass = trim($_GET['class'] ?? '');
$action = $_GET['action'] ?? 'list';
$editSubjectId = (int)($_GET['edit_id'] ?? 0);

// Load all exams for dropdown
$examsList = $pdo->query("SELECT id, exam_name, academic_year, class, section, status FROM exams ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

// If no exam selected, default to the latest one
if ($selectedExamId === 0 && !empty($examsList)) {
    $selectedExamId = (int)$examsList[0]['id'];
}

// Fetch currently selected exam
$currentExam = null;
foreach ($examsList as $ex) {
    if ((int)$ex['id'] === $selectedExamId) {
        $currentExam = $ex;
        break;
    }
}

// Fetch teachers for teacher assignment dropdown
$teachersList = $pdo->query("SELECT id, teacher_name, subject FROM teachers WHERE status = 'Active' ORDER BY teacher_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch standard subject pool
$standardSubjects = get_exam_standard_subjects($pdo);
$classesList = get_exam_classes_list($pdo);

// ========================================================================
// POST ACTIONS: ADD, EDIT, DELETE, BULK ADD
// ========================================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postAction = $_POST['form_action'] ?? '';

    // 1. ADD SINGLE SUBJECT TO EXAM
    if ($postAction === 'add_subject') {
        $examId = (int)($_POST['exam_id'] ?? 0);
        $subjectName = trim($_POST['subject_name'] ?? '');
        $class = trim($_POST['class'] ?? 'All');
        $totalMarks = (float)($_POST['total_marks'] ?? 100);
        $passMarks = (float)($_POST['pass_marks'] ?? 40);
        $teacherId = !empty($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : null;

        if ($examId <= 0 || empty($subjectName)) {
            set_flash('danger', 'Please choose a valid exam and subject name.');
        } elseif ($totalMarks <= 0) {
            set_flash('danger', 'Total marks must be a positive number greater than 0.');
        } elseif ($passMarks < 0) {
            set_flash('danger', 'Pass marks cannot be negative.');
        } elseif ($passMarks > $totalMarks) {
            set_flash('danger', 'Pass marks cannot exceed total marks.');
        } else {
            try {
                // Check if already configured for this exam and class
                $checkStmt = $pdo->prepare("SELECT id FROM exam_subjects WHERE exam_id = ? AND subject_name = ? AND class = ?");
                $checkStmt->execute([$examId, $subjectName, $class]);
                if ($checkStmt->fetch()) {
                    set_flash('warning', "Subject \"{$subjectName}\" is already configured for {$class} in this exam.");
                } else {
                    $insertStmt = $pdo->prepare("
                        INSERT INTO exam_subjects (exam_id, subject_name, class, total_marks, pass_marks, teacher_id)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $insertStmt->execute([$examId, $subjectName, $class, $totalMarks, $passMarks, $teacherId]);
                    set_flash('success', "Subject \"{$subjectName}\" configured successfully for {$class} (Total: {$totalMarks}, Pass: {$passMarks}).");
                }
            } catch (PDOException $e) {
                set_flash('danger', 'Database error: ' . $e->getMessage());
            }
        }
        header("Location: " . BASE_URL . "/exams/subjects.php?exam_id={$examId}&class=" . urlencode($class));
        exit;
    }

    // 2. UPDATE SUBJECT CONFIGURATION
    if ($postAction === 'update_subject') {
        $subjectId = (int)($_POST['subject_id'] ?? 0);
        $examId = (int)($_POST['exam_id'] ?? 0);
        $subjectName = trim($_POST['subject_name'] ?? '');
        $class = trim($_POST['class'] ?? 'All');
        $totalMarks = (float)($_POST['total_marks'] ?? 100);
        $passMarks = (float)($_POST['pass_marks'] ?? 40);
        $teacherId = !empty($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : null;

        if ($subjectId <= 0 || empty($subjectName)) {
            set_flash('danger', 'Invalid subject record.');
        } elseif ($totalMarks <= 0 || $passMarks < 0 || $passMarks > $totalMarks) {
            set_flash('danger', 'Invalid marks configuration. Ensure Pass Marks does not exceed Total Marks.');
        } else {
            try {
                $upStmt = $pdo->prepare("
                    UPDATE exam_subjects
                    SET subject_name = ?, class = ?, total_marks = ?, pass_marks = ?, teacher_id = ?
                    WHERE id = ?
                ");
                $upStmt->execute([$subjectName, $class, $totalMarks, $passMarks, $teacherId, $subjectId]);
                set_flash('success', "Subject \"{$subjectName}\" updated successfully.");
            } catch (PDOException $e) {
                set_flash('danger', 'Error updating subject: ' . $e->getMessage());
            }
        }
        header("Location: " . BASE_URL . "/exams/subjects.php?exam_id={$examId}&class=" . urlencode($class));
        exit;
    }

    // 3. DELETE SUBJECT CONFIGURATION
    if ($postAction === 'delete_subject') {
        $subjectId = (int)($_POST['subject_id'] ?? 0);
        $examId = (int)($_POST['exam_id'] ?? 0);

        if ($subjectId > 0) {
            try {
                // Check if marks exist for this subject
                $marksCheck = $pdo->prepare("SELECT COUNT(*) FROM exam_marks WHERE exam_subject_id = ?");
                $marksCheck->execute([$subjectId]);
                $marksCount = (int)$marksCheck->fetchColumn();

                if ($marksCount > 0 && empty($_POST['force_delete'])) {
                    set_flash('danger', "Cannot delete subject: {$marksCount} student marks are already recorded for this subject.");
                } else {
                    $delStmt = $pdo->prepare("DELETE FROM exam_subjects WHERE id = ?");
                    $delStmt->execute([$subjectId]);
                    set_flash('success', "Subject configuration deleted.");
                }
            } catch (PDOException $e) {
                set_flash('danger', 'Error deleting subject: ' . $e->getMessage());
            }
        }
        header("Location: " . BASE_URL . "/exams/subjects.php?exam_id={$examId}");
        exit;
    }

    // 4. BULK POPULATE COMMON SUBJECTS
    if ($postAction === 'bulk_add_subjects') {
        $examId = (int)($_POST['exam_id'] ?? 0);
        $targetClass = trim($_POST['bulk_class'] ?? 'Class 1');
        $defaultTotal = (float)($_POST['bulk_total_marks'] ?? 100);
        $defaultPass = (float)($_POST['bulk_pass_marks'] ?? 40);

        if ($examId > 0) {
            $commonList = ['English', 'Mathematics', 'Science', 'Urdu', 'Islamiat', 'Social Studies'];
            $addedCount = 0;

            try {
                $checkStmt = $pdo->prepare("SELECT id FROM exam_subjects WHERE exam_id = ? AND subject_name = ? AND class = ?");
                $insStmt = $pdo->prepare("INSERT INTO exam_subjects (exam_id, subject_name, class, total_marks, pass_marks) VALUES (?, ?, ?, ?, ?)");

                foreach ($commonList as $subj) {
                    $checkStmt->execute([$examId, $subj, $targetClass]);
                    if (!$checkStmt->fetch()) {
                        $insStmt->execute([$examId, $subj, $targetClass, $defaultTotal, $defaultPass]);
                        $addedCount++;
                    }
                }
                set_flash('success', "Quick Setup: {$addedCount} standard subjects configured for {$targetClass}.");
            } catch (PDOException $e) {
                set_flash('danger', 'Error in bulk setup: ' . $e->getMessage());
            }
        }
        header("Location: " . BASE_URL . "/exams/subjects.php?exam_id={$examId}&class=" . urlencode($targetClass));
        exit;
    }
}

// ========================================================================
// FETCH SUBJECT FOR EDITING
// ========================================================================
$subjectToEdit = null;
if ($action === 'edit' && $editSubjectId > 0) {
    $eSubStmt = $pdo->prepare("SELECT * FROM exam_subjects WHERE id = ?");
    $eSubStmt->execute([$editSubjectId]);
    $subjectToEdit = $eSubStmt->fetch(PDO::FETCH_ASSOC);
}

// ========================================================================
// FETCH CONFIGURED SUBJECTS FOR THE SELECTED EXAM
// ========================================================================
$configuredSubjects = [];
if ($selectedExamId > 0) {
    $where = ["es.exam_id = ?"];
    $cParams = [$selectedExamId];

    if ($selectedClass !== '') {
        $where[] = "(es.class = ? OR es.class = 'All')";
        $cParams[] = $selectedClass;
    }

    $whereSql = implode(" AND ", $where);
    $subListStmt = $pdo->prepare("
        SELECT es.*, t.teacher_name, t.phone as teacher_phone,
               (SELECT COUNT(*) FROM exam_marks em WHERE em.exam_subject_id = es.id) as marks_count
        FROM exam_subjects es
        LEFT JOIN teachers t ON t.id = es.teacher_id
        WHERE {$whereSql}
        ORDER BY es.class ASC, es.subject_name ASC
    ");
    $subListStmt->execute($cParams);
    $configuredSubjects = $subListStmt->fetchAll(PDO::FETCH_ASSOC);
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-book-bookmark" style="color: var(--primary);"></i>
                <span>Subjects & Marks Configuration</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Configure curriculum subjects, customizable total marks, pass thresholds, and assign subject faculty.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/exams/enter_marks.php?exam_id=<?= (int)$selectedExamId; ?>" class="btn btn-success">
                <i class="fa-solid fa-pen-to-square"></i> Enter Marks
            </a>
            <a href="<?= BASE_URL; ?>/exams/manage.php" class="btn btn-secondary">
                <i class="fa-solid fa-calendar-days"></i> Manage Exams
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     EXAM & CLASS SELECTION TOOLBAR
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/exams/subjects.php">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; align-items: flex-end;">
            <!-- Exam Selector -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Select Examination <span style="color: var(--danger);">*</span>
                </label>
                <select name="exam_id" class="form-control" onchange="this.form.submit()">
                    <?php if (empty($examsList)): ?>
                        <option value="">No exams found</option>
                    <?php else: ?>
                        <?php foreach ($examsList as $ex): ?>
                            <option value="<?= (int)$ex['id']; ?>" <?= ($selectedExamId === (int)$ex['id']) ? 'selected' : ''; ?>>
                                <?= e($ex['exam_name']); ?> (<?= e($ex['academic_year']); ?> &bull; <?= e($ex['status']); ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <!-- Class Filter -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Filter by Class (Optional)
                </label>
                <select name="class" class="form-control" onchange="this.form.submit()">
                    <option value="">All Configured Classes</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($selectedClass === $c) ? 'selected' : ''; ?>><?= e($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Action Buttons -->
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary" style="white-space: nowrap;">
                    <i class="fa-solid fa-filter"></i> Apply Filter
                </button>
                <?php if ($selectedClass !== ''): ?>
                    <a href="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$selectedExamId; ?>" class="btn btn-outline-danger" title="Clear Filter">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<!-- ========================================================================
     ADD OR EDIT SUBJECT FORM CARD
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px; border-top: 3px solid var(--primary);">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid <?= $subjectToEdit ? 'fa-pen-to-square' : 'fa-plus-circle'; ?>" style="color: var(--primary);"></i>
            <span><?= $subjectToEdit ? 'Edit Configured Subject: ' . e($subjectToEdit['subject_name']) : 'Add Subject to ' . ($currentExam ? e($currentExam['exam_name']) : 'Exam'); ?></span>
        </div>
        <?php if ($subjectToEdit): ?>
            <a href="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$selectedExamId; ?>" class="btn btn-sm btn-outline-danger">
                <i class="fa-solid fa-xmark"></i> Cancel Edit
            </a>
        <?php endif; ?>
    </div>

    <form method="POST" action="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$selectedExamId; ?>" style="padding: 16px 20px;">
        <input type="hidden" name="form_action" value="<?= $subjectToEdit ? 'update_subject' : 'add_subject'; ?>">
        <input type="hidden" name="exam_id" value="<?= (int)$selectedExamId; ?>">
        <?php if ($subjectToEdit): ?>
            <input type="hidden" name="subject_id" value="<?= (int)$subjectToEdit['id']; ?>">
        <?php endif; ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 16px;">
            <!-- Subject Name (Dropdown / Datalist) -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Subject Name <span style="color: var(--danger);">*</span>
                </label>
                <input type="text" name="subject_name" class="form-control" required list="subjectDatalist"
                       placeholder="e.g. English, Mathematics, Science"
                       value="<?= e($subjectToEdit['subject_name'] ?? ''); ?>">
                <datalist id="subjectDatalist">
                    <?php foreach ($standardSubjects as $stdSub): ?>
                        <option value="<?= e($stdSub); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>

            <!-- Applicable Class -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Applicable Class <span style="color: var(--danger);">*</span>
                </label>
                <select name="class" class="form-control" required>
                    <option value="All" <?= (($subjectToEdit['class'] ?? '') === 'All') ? 'selected' : ''; ?>>All Classes</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= (($subjectToEdit['class'] ?? ($selectedClass ?: 'Class 1')) === $c) ? 'selected' : ''; ?>>
                            <?= e($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Total Marks -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Total Marks <span style="color: var(--danger);">*</span>
                </label>
                <input type="number" step="0.5" min="1" max="1000" name="total_marks" id="inputTotalMarks" class="form-control" required
                       placeholder="e.g. 100, 50, 75"
                       value="<?= (float)($subjectToEdit['total_marks'] ?? 100); ?>">
            </div>

            <!-- Pass Marks -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Pass Marks <span style="color: var(--danger);">*</span>
                </label>
                <input type="number" step="0.5" min="0" max="1000" name="pass_marks" id="inputPassMarks" class="form-control" required
                       placeholder="e.g. 40, 20"
                       value="<?= (float)($subjectToEdit['pass_marks'] ?? 40); ?>">
            </div>

            <!-- Assigned Subject Teacher -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Subject Teacher (Optional)
                </label>
                <select name="teacher_id" class="form-control">
                    <option value="">-- No Teacher Assigned --</option>
                    <?php foreach ($teachersList as $t): ?>
                        <option value="<?= (int)$t['id']; ?>" <?= (($subjectToEdit['teacher_id'] ?? 0) == $t['id']) ? 'selected' : ''; ?>>
                            <?= e($t['teacher_name']); ?> (<?= e($t['subject']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div style="font-size: 0.78rem; color: var(--text-muted);">
                <i class="fa-solid fa-circle-info" style="color: var(--primary);"></i>
                Total Marks &amp; Pass Marks are fully configurable. Pass marks cannot exceed total marks.
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk"></i> <?= $subjectToEdit ? 'Update Subject' : 'Add Subject to Exam'; ?>
            </button>
        </div>
    </form>
</div>

<!-- ========================================================================
     CONFIGURED SUBJECTS TABLE & QUICK ACTIONS
     ======================================================================== -->
<div class="card">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-list-check"></i>
            <span>Configured Subjects for <?= $currentExam ? e($currentExam['exam_name']) : 'Exam'; ?></span>
        </div>
        <div style="display: flex; gap: 8px; align-items: center;">
            <span class="badge badge-primary">
                <?= count($configuredSubjects); ?> <?= count($configuredSubjects) === 1 ? 'Subject' : 'Subjects'; ?> Configured
            </span>
            <!-- Quick Populate Button -->
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleBulkSetupCard()">
                <i class="fa-solid fa-wand-magic-sparkles"></i> Quick Add Standard Subjects
            </button>
        </div>
    </div>

    <!-- Collapsible Bulk Quick Setup Panel -->
    <div id="bulkSetupCard" style="display: none; background: #f8fafc; border-bottom: 1px solid var(--border-color); padding: 16px 20px;">
        <h4 style="font-size: 0.95rem; font-weight: 700; color: var(--dark); margin: 0 0 10px 0;">
            <i class="fa-solid fa-bolt" style="color: var(--warning);"></i> 1-Click Standard Subjects Setup
        </h4>
        <p style="font-size: 0.8rem; color: var(--text-muted); margin: 0 0 12px 0;">
            Quickly add 6 common curriculum subjects (English, Math, Science, Urdu, Islamiat, Social Studies) to this exam for a specific class.
        </p>
        <form method="POST" action="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$selectedExamId; ?>" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <input type="hidden" name="form_action" value="bulk_add_subjects">
            <input type="hidden" name="exam_id" value="<?= (int)$selectedExamId; ?>">

            <div>
                <label style="font-size: 0.78rem; font-weight: 700; display: block; margin-bottom: 4px;">For Class</label>
                <select name="bulk_class" class="form-control" style="height: 34px; font-size: 0.82rem;">
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($selectedClass === $c) ? 'selected' : ''; ?>><?= e($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label style="font-size: 0.78rem; font-weight: 700; display: block; margin-bottom: 4px;">Default Total Marks</label>
                <input type="number" name="bulk_total_marks" value="100" class="form-control" style="height: 34px; font-size: 0.82rem; width: 120px;">
            </div>

            <div>
                <label style="font-size: 0.78rem; font-weight: 700; display: block; margin-bottom: 4px;">Default Pass Marks</label>
                <input type="number" name="bulk_pass_marks" value="40" class="form-control" style="height: 34px; font-size: 0.82rem; width: 120px;">
            </div>

            <button type="submit" class="btn btn-sm btn-primary" style="height: 34px;">
                <i class="fa-solid fa-check"></i> Populate 6 Subjects Now
            </button>
            <button type="button" class="btn btn-sm btn-secondary" onclick="toggleBulkSetupCard()" style="height: 34px;">
                Close
            </button>
        </form>
    </div>

    <?php if (empty($configuredSubjects)): ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-book-open"></i>
            </div>
            <h4 class="empty-state-title">No Subjects Configured Yet</h4>
            <p class="empty-state-text">
                Use the form above to add subjects or click the "Quick Add Standard Subjects" button to configure standard curriculum subjects in one click.
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 45px; text-align: center;">#</th>
                        <th>Subject Name</th>
                        <th>Class</th>
                        <th>Total Marks</th>
                        <th>Pass Marks</th>
                        <th>Passing %</th>
                        <th>Assigned Faculty</th>
                        <th>Evaluated</th>
                        <th style="text-align: right; min-width: 170px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($configuredSubjects as $idx => $sub): ?>
                        <?php
                        $passPct = ($sub['total_marks'] > 0) ? round(($sub['pass_marks'] / $sub['total_marks']) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td style="text-align: center;"><?= $idx + 1; ?></td>
                            <td>
                                <div style="font-weight: 700; color: var(--dark); font-size: 0.92rem;">
                                    <i class="fa-solid fa-book" style="color: var(--primary); margin-right: 6px;"></i>
                                    <?= e($sub['subject_name']); ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge badge-info" style="font-size: 0.74rem;">
                                    <?= e($sub['class']); ?>
                                </span>
                            </td>
                            <td>
                                <strong style="font-size: 0.92rem; color: var(--dark);"><?= (float)$sub['total_marks']; ?></strong>
                            </td>
                            <td>
                                <strong style="color: var(--success); font-size: 0.92rem;"><?= (float)$sub['pass_marks']; ?></strong>
                            </td>
                            <td>
                                <span class="badge badge-gender-male" style="font-size: 0.74rem;">
                                    <?= $passPct; ?>%
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($sub['teacher_name'])): ?>
                                    <div style="font-weight: 600; font-size: 0.82rem; color: var(--dark);">
                                        <i class="fa-solid fa-chalkboard-user" style="color: var(--primary); margin-right: 4px;"></i>
                                        <?= e($sub['teacher_name']); ?>
                                    </div>
                                    <?php if (!empty($sub['teacher_phone'])): ?>
                                        <div style="font-size: 0.72rem; color: var(--text-muted);"><?= e($sub['teacher_phone']); ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 0.78rem;"><em>Not Assigned</em></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $sub['marks_count'] > 0 ? 'badge-success' : 'badge-warning'; ?>" style="font-size: 0.74rem;">
                                    <?= (int)$sub['marks_count']; ?> Marks Saved
                                </span>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <div class="action-buttons" style="justify-content: flex-end;">
                                    <a href="<?= BASE_URL; ?>/exams/enter_marks.php?exam_id=<?= (int)$sub['exam_id']; ?>&class=<?= urlencode($sub['class']); ?>&subject_id=<?= (int)$sub['id']; ?>" class="btn btn-sm btn-success" title="Enter Marks">
                                        <i class="fa-solid fa-pen-to-square"></i> Marks
                                    </a>
                                    <a href="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$selectedExamId; ?>&action=edit&edit_id=<?= (int)$sub['id']; ?>" class="btn btn-sm btn-warning" title="Edit Configuration">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <form method="POST" action="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$selectedExamId; ?>" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete subject \'<?= e(addslashes($sub['subject_name'])); ?>\'?');">
                                        <input type="hidden" name="form_action" value="delete_subject">
                                        <input type="hidden" name="subject_id" value="<?= (int)$sub['id']; ?>">
                                        <input type="hidden" name="exam_id" value="<?= (int)$selectedExamId; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Subject">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
function toggleBulkSetupCard() {
    const card = document.getElementById('bulkSetupCard');
    card.style.display = (card.style.display === 'none' || card.style.display === '') ? 'block' : 'none';
}

// Client-side quick validation on submit
document.getElementById('inputPassMarks')?.addEventListener('input', function() {
    const total = parseFloat(document.getElementById('inputTotalMarks').value) || 0;
    const pass = parseFloat(this.value) || 0;
    if (pass > total) {
        this.setCustomValidity('Pass marks cannot exceed total marks (' + total + ').');
    } else {
        this.setCustomValidity('');
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
