<?php
/**
 * Exam & Results Module - Manage Exams (CRUD)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin access required for managing exams
require_admin();

$pageTitle = 'Manage Exams';
$activePage = 'exams_manage';

$action = $_GET['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? 0);

// Pre-fill lists
$classesList = get_exam_classes_list($pdo);
$sectionsList = get_exam_sections_list($pdo);
$academicYears = get_academic_years();
$examTypes = ['Monthly Test', 'Midterm', 'Final Exam', 'Quiz', 'Term 1', 'Term 2', 'Unit Test'];
$statusList = ['Draft', 'In Progress', 'Completed'];

// ========================================================================
// POST HANDLERS: CREATE, UPDATE, DELETE
// ========================================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postAction = $_POST['form_action'] ?? '';

    // 1. CREATE EXAM
    if ($postAction === 'create') {
        $examName = trim($_POST['exam_name'] ?? '');
        $academicYear = trim($_POST['academic_year'] ?? '');
        $examType = trim($_POST['exam_type'] ?? 'Monthly Test');
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate = trim($_POST['end_date'] ?? '');
        $class = trim($_POST['class'] ?? 'All');
        $section = trim($_POST['section'] ?? 'All');
        $status = trim($_POST['status'] ?? 'Draft');
        $description = trim($_POST['description'] ?? '');

        // Validation
        if (empty($examName)) {
            set_flash('danger', 'Please provide an exam name.');
        } elseif (empty($startDate) || empty($endDate)) {
            set_flash('danger', 'Both start date and end date are required.');
        } elseif ($endDate < $startDate) {
            set_flash('danger', 'End date cannot be earlier than start date.');
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO exams (exam_name, academic_year, exam_type, start_date, end_date, class, section, status, description)
                    VALUES (:name, :year, :type, :start, :end, :class, :section, :status, :desc)
                ");
                $stmt->execute([
                    ':name' => $examName,
                    ':year' => $academicYear ?: '2026-2027',
                    ':type' => $examType,
                    ':start' => $startDate,
                    ':end' => $endDate,
                    ':class' => $class ?: 'All',
                    ':section' => $section ?: 'All',
                    ':status' => in_array($status, $statusList, true) ? $status : 'Draft',
                    ':desc' => $description
                ]);
                $newId = $pdo->lastInsertId();
                set_flash('success', "Exam \"{$examName}\" created successfully! You can now configure subjects.");
                header('Location: ' . BASE_URL . '/exams/subjects.php?exam_id=' . $newId);
                exit;
            } catch (PDOException $e) {
                set_flash('danger', 'Error creating exam: ' . $e->getMessage());
            }
        }
    }

    // 2. UPDATE EXAM
    if ($postAction === 'update') {
        $examId = (int)($_POST['exam_id'] ?? 0);
        $examName = trim($_POST['exam_name'] ?? '');
        $academicYear = trim($_POST['academic_year'] ?? '');
        $examType = trim($_POST['exam_type'] ?? 'Monthly Test');
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate = trim($_POST['end_date'] ?? '');
        $class = trim($_POST['class'] ?? 'All');
        $section = trim($_POST['section'] ?? 'All');
        $status = trim($_POST['status'] ?? 'Draft');
        $description = trim($_POST['description'] ?? '');

        if ($examId <= 0 || empty($examName)) {
            set_flash('danger', 'Invalid exam record or empty exam name.');
        } elseif (empty($startDate) || empty($endDate)) {
            set_flash('danger', 'Start date and end date are required.');
        } elseif ($endDate < $startDate) {
            set_flash('danger', 'End date cannot be earlier than start date.');
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE exams 
                    SET exam_name = :name,
                        academic_year = :year,
                        exam_type = :type,
                        start_date = :start,
                        end_date = :end,
                        class = :class,
                        section = :section,
                        status = :status,
                        description = :desc
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':name' => $examName,
                    ':year' => $academicYear,
                    ':type' => $examType,
                    ':start' => $startDate,
                    ':end' => $endDate,
                    ':class' => $class,
                    ':section' => $section,
                    ':status' => $status,
                    ':desc' => $description,
                    ':id' => $examId
                ]);
                set_flash('success', "Exam \"{$examName}\" updated successfully.");
                header('Location: ' . BASE_URL . '/exams/manage.php');
                exit;
            } catch (PDOException $e) {
                set_flash('danger', 'Error updating exam: ' . $e->getMessage());
            }
        }
    }

    // 3. DELETE EXAM (Protected)
    if ($postAction === 'delete') {
        $examId = (int)($_POST['exam_id'] ?? 0);
        $forceConfirm = !empty($_POST['force_delete']);

        if ($examId > 0) {
            try {
                // Check if marks exist for this exam
                $marksCountStmt = $pdo->prepare("SELECT COUNT(*) FROM exam_marks WHERE exam_id = ?");
                $marksCountStmt->execute([$examId]);
                $marksCount = (int)$marksCountStmt->fetchColumn();

                if ($marksCount > 0 && !$forceConfirm) {
                    set_flash('danger', "Protection Alert: This exam contains {$marksCount} saved student mark records. Deletion was blocked to prevent data loss. You must check the force confirmation box to proceed.");
                } else {
                    $delStmt = $pdo->prepare("DELETE FROM exams WHERE id = ?");
                    $delStmt->execute([$examId]);
                    set_flash('success', "Exam and associated configurations deleted successfully.");
                }
            } catch (PDOException $e) {
                set_flash('danger', 'Error deleting exam: ' . $e->getMessage());
            }
        }
        header('Location: ' . BASE_URL . '/exams/manage.php');
        exit;
    }
}

// ========================================================================
// FETCH EXAM FOR EDITING IF REQUESTED
// ========================================================================
$examToEdit = null;
if ($action === 'edit' && $editId > 0) {
    $editStmt = $pdo->prepare("SELECT * FROM exams WHERE id = ?");
    $editStmt->execute([$editId]);
    $examToEdit = $editStmt->fetch(PDO::FETCH_ASSOC);
    if (!$examToEdit) {
        set_flash('warning', 'Exam record not found.');
        header('Location: ' . BASE_URL . '/exams/manage.php');
        exit;
    }
}

// ========================================================================
// LIST FILTERS & QUERY
// ========================================================================
$search = trim($_GET['search'] ?? '');
$filterYear = trim($_GET['year'] ?? '');
$filterClass = trim($_GET['class'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');

$whereClauses = ["1=1"];
$params = [];

if ($search !== '') {
    $whereClauses[] = "(exam_name LIKE :search OR description LIKE :search OR exam_type LIKE :search)";
    $params[':search'] = "%{$search}%";
}
if ($filterYear !== '') {
    $whereClauses[] = "academic_year = :year";
    $params[':year'] = $filterYear;
}
if ($filterClass !== '') {
    $whereClauses[] = "(class = :cls OR class = 'All')";
    $params[':cls'] = $filterClass;
}
if ($filterStatus !== '') {
    $whereClauses[] = "status = :status";
    $params[':status'] = $filterStatus;
}

$whereSql = implode(" AND ", $whereClauses);

$listStmt = $pdo->prepare("
    SELECT e.*,
           (SELECT COUNT(*) FROM exam_subjects es WHERE es.exam_id = e.id) as subjects_count,
           (SELECT COUNT(DISTINCT student_id) FROM exam_marks em WHERE em.exam_id = e.id) as marks_count
    FROM exams e
    WHERE {$whereSql}
    ORDER BY e.id DESC
");
$listStmt->execute($params);
$exams = $listStmt->fetchAll(PDO::FETCH_ASSOC);

$isFiltered = ($search !== '' || $filterYear !== '' || $filterClass !== '' || $filterStatus !== '');

include __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-calendar-days" style="color: var(--primary);"></i>
                <span>Manage Exams</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Create, configure, schedule, and maintain examination series across grades.
            </p>
        </div>
        <div class="action-buttons">
            <?php if ($action !== 'create'): ?>
                <a href="<?= BASE_URL; ?>/exams/manage.php?action=create" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i> Create New Exam
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL; ?>/exams/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Overview
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     CREATE OR EDIT MODAL/FORM (IF TRIGGERED)
     ======================================================================== -->
<?php if ($action === 'create' || $action === 'edit'): ?>
    <div class="card" style="margin-bottom: 24px; border: 2px solid var(--primary);">
        <div class="card-header" style="background: #f8fafc;">
            <div class="card-title">
                <i class="fa-solid <?= $action === 'edit' ? 'fa-pen-to-square' : 'fa-plus-circle'; ?>" style="color: var(--primary);"></i>
                <span><?= $action === 'edit' ? 'Edit Exam: ' . e($examToEdit['exam_name']) : 'Create New Examination Schedule'; ?></span>
            </div>
            <a href="<?= BASE_URL; ?>/exams/manage.php" class="btn btn-sm btn-outline-danger">
                <i class="fa-solid fa-xmark"></i> Cancel
            </a>
        </div>

        <form method="POST" action="<?= BASE_URL; ?>/exams/manage.php" style="padding: 20px;">
            <input type="hidden" name="form_action" value="<?= $action === 'edit' ? 'update' : 'create'; ?>">
            <?php if ($action === 'edit'): ?>
                <input type="hidden" name="exam_id" value="<?= (int)$examToEdit['id']; ?>">
            <?php endif; ?>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 16px;">
                <!-- Exam Name -->
                <div>
                    <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                        Exam Name <span style="color: var(--danger);">*</span>
                    </label>
                    <input type="text" name="exam_name" class="form-control" required
                           placeholder="e.g. Midterm Exam 2026, Monthly Test - Nov"
                           value="<?= e($examToEdit['exam_name'] ?? ''); ?>">
                </div>

                <!-- Academic Year -->
                <div>
                    <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                        Academic Year <span style="color: var(--danger);">*</span>
                    </label>
                    <input type="text" name="academic_year" class="form-control" required list="yearOptions"
                           placeholder="e.g. 2026-2027"
                           value="<?= e($examToEdit['academic_year'] ?? '2026-2027'); ?>">
                    <datalist id="yearOptions">
                        <?php foreach ($academicYears as $yr): ?>
                            <option value="<?= e($yr); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <!-- Exam Type -->
                <div>
                    <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                        Exam Type <span style="color: var(--danger);">*</span>
                    </label>
                    <select name="exam_type" class="form-control" required>
                        <?php foreach ($examTypes as $type): ?>
                            <option value="<?= e($type); ?>" <?= (($examToEdit['exam_type'] ?? '') === $type) ? 'selected' : ''; ?>>
                                <?= e($type); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Status -->
                <div>
                    <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                        Status
                    </label>
                    <select name="status" class="form-control" required>
                        <?php foreach ($statusList as $st): ?>
                            <option value="<?= e($st); ?>" <?= (($examToEdit['status'] ?? 'Draft') === $st) ? 'selected' : ''; ?>>
                                <?= e($st); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 16px;">
                <!-- Start Date -->
                <div>
                    <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                        Start Date <span style="color: var(--danger);">*</span>
                    </label>
                    <input type="date" name="start_date" class="form-control" required
                           value="<?= e($examToEdit['start_date'] ?? date('Y-m-d')); ?>">
                </div>

                <!-- End Date -->
                <div>
                    <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                        End Date <span style="color: var(--danger);">*</span>
                    </label>
                    <input type="date" name="end_date" class="form-control" required
                           value="<?= e($examToEdit['end_date'] ?? date('Y-m-d', strtotime('+10 days'))); ?>">
                </div>

                <!-- Applicable Class -->
                <div>
                    <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                        Applicable Class
                    </label>
                    <select name="class" class="form-control">
                        <option value="All" <?= (($examToEdit['class'] ?? 'All') === 'All') ? 'selected' : ''; ?>>All Classes</option>
                        <?php foreach ($classesList as $c): ?>
                            <option value="<?= e($c); ?>" <?= (($examToEdit['class'] ?? '') === $c) ? 'selected' : ''; ?>>
                                <?= e($c); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Applicable Section -->
                <div>
                    <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                        Applicable Section
                    </label>
                    <select name="section" class="form-control">
                        <option value="All" <?= (($examToEdit['section'] ?? 'All') === 'All') ? 'selected' : ''; ?>>All Sections</option>
                        <?php foreach ($sectionsList as $s): ?>
                            <option value="<?= e($s); ?>" <?= (($examToEdit['section'] ?? '') === $s) ? 'selected' : ''; ?>>
                                Section <?= e($s); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Description -->
            <div style="margin-bottom: 20px;">
                <label class="form-label" style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Description / Instructions (Optional)
                </label>
                <textarea name="description" class="form-control" rows="3" placeholder="Provide exam guidelines, syllabus references, or general announcements..."><?= e($examToEdit['description'] ?? ''); ?></textarea>
            </div>

            <div style="display: flex; gap: 10px; align-items: center;">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> <?= $action === 'edit' ? 'Save Changes' : 'Create Exam & Configure Subjects'; ?>
                </button>
                <a href="<?= BASE_URL; ?>/exams/manage.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
<?php endif; ?>

<!-- ========================================================================
     FILTER & SEARCH CARD
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-filter"></i>
            <span>Filter & Search Exams</span>
        </div>
        <span class="badge badge-primary">
            <?= count($exams); ?> <?= count($exams) === 1 ? 'Exam' : 'Exams'; ?> Found
        </span>
    </div>

    <form method="GET" action="<?= BASE_URL; ?>/exams/manage.php">
        <div class="filter-form-grid">
            <!-- Search Box -->
            <div class="search-input-group">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" name="search" class="form-control" placeholder="Search exam name, type..." value="<?= e($search); ?>">
            </div>

            <!-- Year Filter -->
            <div>
                <select name="year" class="form-control">
                    <option value="">All Academic Years</option>
                    <?php foreach ($academicYears as $yr): ?>
                        <option value="<?= e($yr); ?>" <?= ($filterYear === $yr) ? 'selected' : ''; ?>><?= e($yr); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Class Filter -->
            <div>
                <select name="class" class="form-control">
                    <option value="">All Classes</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($filterClass === $c) ? 'selected' : ''; ?>><?= e($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Status Filter -->
            <div>
                <select name="status" class="form-control">
                    <option value="">All Statuses</option>
                    <?php foreach ($statusList as $st): ?>
                        <option value="<?= e($st); ?>" <?= ($filterStatus === $st) ? 'selected' : ''; ?>><?= e($st); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Submit Filter -->
            <button type="submit" class="btn btn-primary" style="white-space: nowrap;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>

            <!-- Reset Filter -->
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/exams/manage.php" class="btn btn-outline-danger" title="Reset Filters" style="white-space: nowrap;">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ========================================================================
     EXAMS LIST TABLE
     ======================================================================== -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-list-check"></i>
            <span>All Scheduled Exams</span>
        </div>
    </div>

    <?php if (empty($exams)): ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-calendar-xmark"></i>
            </div>
            <h4 class="empty-state-title">No Exams Found</h4>
            <p class="empty-state-text">
                <?= $isFiltered ? 'No exams match your search or filter criteria.' : 'No examinations have been scheduled yet.'; ?>
            </p>
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/exams/manage.php" class="btn btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i> Reset Filters
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL; ?>/exams/manage.php?action=create" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i> Create First Exam
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 45px; text-align: center;">#</th>
                        <th>Exam Name</th>
                        <th>Academic Year</th>
                        <th>Exam Type</th>
                        <th>Duration</th>
                        <th>Class & Section</th>
                        <th>Subjects</th>
                        <th>Evaluated</th>
                        <th>Status</th>
                        <th style="text-align: right; min-width: 220px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($exams as $idx => $ex): ?>
                        <tr>
                            <td style="text-align: center;"><?= $idx + 1; ?></td>
                            <td>
                                <div style="font-weight: 700; color: var(--dark); font-size: 0.92rem;">
                                    <?= e($ex['exam_name']); ?>
                                </div>
                                <?php if (!empty($ex['description'])): ?>
                                    <div style="font-size: 0.74rem; color: var(--text-muted); max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                        <?= e($ex['description']); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-info" style="font-size: 0.74rem;">
                                    <?= e($ex['academic_year']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-primary" style="font-size: 0.74rem;">
                                    <?= e($ex['exam_type']); ?>
                                </span>
                            </td>
                            <td style="white-space: nowrap; font-size: 0.78rem;">
                                <div><i class="fa-regular fa-calendar-check" style="color: var(--primary);"></i> <?= date('M d, Y', strtotime($ex['start_date'])); ?></div>
                                <div style="color: var(--text-muted);"><i class="fa-regular fa-calendar-xmark" style="color: var(--text-muted);"></i> <?= date('M d, Y', strtotime($ex['end_date'])); ?></div>
                            </td>
                            <td>
                                <span class="badge badge-gender-male" style="font-size: 0.74rem;">
                                    <?= e($ex['class']); ?> &bull; Sec: <?= e($ex['section']); ?>
                                </span>
                            </td>
                            <td>
                                <a href="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$ex['id']; ?>" class="btn btn-sm btn-outline-primary" style="font-size: 0.75rem; padding: 3px 8px;">
                                    <i class="fa-solid fa-book-bookmark"></i> <?= (int)$ex['subjects_count']; ?> Subjects
                                </a>
                            </td>
                            <td>
                                <span class="badge <?= $ex['marks_count'] > 0 ? 'badge-success' : 'badge-warning'; ?>" style="font-size: 0.74rem;">
                                    <i class="fa-solid fa-user-check"></i> <?= (int)$ex['marks_count']; ?> Students
                                </span>
                            </td>
                            <td>
                                <?= format_exam_status_badge($ex['status']); ?>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <div class="action-buttons" style="justify-content: flex-end;">
                                    <a href="<?= BASE_URL; ?>/exams/enter_marks.php?exam_id=<?= (int)$ex['id']; ?>" class="btn btn-sm btn-success" title="Enter Marks">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <a href="<?= BASE_URL; ?>/exams/results.php?exam_id=<?= (int)$ex['id']; ?>" class="btn btn-sm btn-info" title="View Results">
                                        <i class="fa-solid fa-chart-column"></i>
                                    </a>
                                    <a href="<?= BASE_URL; ?>/exams/manage.php?action=edit&id=<?= (int)$ex['id']; ?>" class="btn btn-sm btn-warning" title="Edit Exam">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete Exam"
                                            onclick="openDeleteExamModal(<?= (int)$ex['id']; ?>, '<?= e(addslashes($ex['exam_name'])); ?>', <?= (int)$ex['marks_count']; ?>)">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ========================================================================
     SAFE DELETE CONFIRMATION MODAL
     ======================================================================== -->
<div id="deleteExamModal" class="modal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div class="modal-content" style="background: #ffffff; border-radius: var(--radius-lg); max-width: 480px; width: 90%; padding: 24px; box-shadow: var(--shadow-lg);">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--danger); margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>Confirm Exam Deletion</span>
            </h3>
            <button type="button" onclick="closeDeleteExamModal()" style="background: none; border: none; font-size: 1.2rem; cursor: pointer; color: var(--text-muted);">&times;</button>
        </div>

        <p style="font-size: 0.9rem; color: var(--dark); margin-bottom: 12px;">
            Are you sure you want to delete exam <strong id="deleteExamName"></strong>?
        </p>

        <div id="deleteWarningBox" style="display: none; padding: 12px; background: #fff5f5; border: 1px solid #fed7d7; border-radius: var(--radius-md); margin-bottom: 16px;">
            <div style="font-weight: 700; color: #c53030; font-size: 0.85rem; margin-bottom: 4px;">
                <i class="fa-solid fa-shield-halved"></i> Protected Records Alert
            </div>
            <p style="font-size: 0.8rem; color: #742a2a; margin: 0 0 8px 0;">
                This exam contains <strong id="deleteExamMarksCount">0</strong> recorded student marks. Deleting this exam will permanently erase all associated subject marksheets and report cards.
            </p>
            <label style="display: flex; align-items: center; gap: 8px; font-size: 0.82rem; font-weight: 700; color: #9b2c2c; cursor: pointer;">
                <input type="checkbox" id="forceDeleteCheckbox" name="force_delete" value="1" onchange="toggleDeleteButton()">
                <span>I understand the consequences and confirm force deletion</span>
            </label>
        </div>

        <form method="POST" action="<?= BASE_URL; ?>/exams/manage.php">
            <input type="hidden" name="form_action" value="delete">
            <input type="hidden" name="exam_id" id="deleteExamIdInput" value="">
            <input type="hidden" name="force_delete" id="deleteForceHiddenInput" value="0">

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteExamModal()">Cancel</button>
                <button type="submit" id="confirmDeleteExamBtn" class="btn btn-danger">
                    <i class="fa-solid fa-trash"></i> Delete Exam
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openDeleteExamModal(id, name, marksCount) {
    document.getElementById('deleteExamIdInput').value = id;
    document.getElementById('deleteExamName').textContent = name;
    const warningBox = document.getElementById('deleteWarningBox');
    const marksSpan = document.getElementById('deleteExamMarksCount');
    const forceBox = document.getElementById('forceDeleteCheckbox');
    const delBtn = document.getElementById('confirmDeleteExamBtn');
    const forceHidden = document.getElementById('deleteForceHiddenInput');

    if (marksCount > 0) {
        warningBox.style.display = 'block';
        marksSpan.textContent = marksCount;
        forceBox.checked = false;
        forceHidden.value = '0';
        delBtn.disabled = true;
    } else {
        warningBox.style.display = 'none';
        forceHidden.value = '1';
        delBtn.disabled = false;
    }

    const modal = document.getElementById('deleteExamModal');
    modal.style.display = 'flex';
}

function toggleDeleteButton() {
    const forceBox = document.getElementById('forceDeleteCheckbox');
    const delBtn = document.getElementById('confirmDeleteExamBtn');
    const forceHidden = document.getElementById('deleteForceHiddenInput');
    delBtn.disabled = !forceBox.checked;
    forceHidden.value = forceBox.checked ? '1' : '0';
}

function closeDeleteExamModal() {
    document.getElementById('deleteExamModal').style.display = 'none';
}

// Close when clicking outside modal
window.addEventListener('click', (e) => {
    const modal = document.getElementById('deleteExamModal');
    if (e.target === modal) {
        closeDeleteExamModal();
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
