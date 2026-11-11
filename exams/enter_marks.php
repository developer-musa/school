<?php
/**
 * Exam & Results Module - Enter Marks
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin or Teacher can enter marks
require_auth();

$pageTitle = 'Enter Marks';
$activePage = 'exams_enter_marks';

// 1. Load active exams list
$examsList = $pdo->query("SELECT id, exam_name, academic_year, class, section, status FROM exams ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

// URL Filter parameters
$examId = (int)($_GET['exam_id'] ?? 0);
$selectedClass = trim($_GET['class'] ?? '');
$selectedSection = trim($_GET['section'] ?? '');
$subjectId = (int)($_GET['subject_id'] ?? 0);

// Default to first exam if none selected
if ($examId === 0 && !empty($examsList)) {
    $examId = (int)$examsList[0]['id'];
}

// Fetch currently selected exam
$currentExam = null;
foreach ($examsList as $ex) {
    if ((int)$ex['id'] === $examId) {
        $currentExam = $ex;
        break;
    }
}

// If class is not explicitly selected, use exam's class or default to first available
$classesList = get_exam_classes_list($pdo);
$sectionsList = get_exam_sections_list($pdo);

if ($selectedClass === '' && $currentExam && $currentExam['class'] !== 'All') {
    $selectedClass = $currentExam['class'];
}
if ($selectedClass === '' && !empty($classesList)) {
    // Check which classes have students
    $firstClassWithStudents = $pdo->query("SELECT class FROM students WHERE class IS NOT NULL AND class != '' ORDER BY class ASC LIMIT 1")->fetchColumn();
    $selectedClass = $firstClassWithStudents ?: $classesList[0];
}

if ($selectedSection === '' && $currentExam && $currentExam['section'] !== 'All') {
    $selectedSection = $currentExam['section'];
}

// 2. Fetch configured subjects for this exam and class
$availableSubjects = [];
if ($examId > 0) {
    $subStmt = $pdo->prepare("
        SELECT es.*, t.teacher_name 
        FROM exam_subjects es
        LEFT JOIN teachers t ON t.id = es.teacher_id
        WHERE es.exam_id = ? AND (es.class = ? OR es.class = 'All')
        ORDER BY es.subject_name ASC
    ");
    $subStmt->execute([$examId, $selectedClass]);
    $availableSubjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);
}

// Default to first subject if none selected
if ($subjectId === 0 && !empty($availableSubjects)) {
    $subjectId = (int)$availableSubjects[0]['id'];
}

// Find selected subject details
$currentSubject = null;
foreach ($availableSubjects as $sb) {
    if ((int)$sb['id'] === $subjectId) {
        $currentSubject = $sb;
        break;
    }
}

// ========================================================================
// POST HANDLER: SAVE ALL MARKS
// ========================================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_marks'])) {
    $postExamId = (int)($_POST['exam_id'] ?? 0);
    $postSubjectId = (int)($_POST['subject_id'] ?? 0);
    $marksData = $_POST['marks'] ?? []; // student_id => ['obtained' => ..., 'is_absent' => ..., 'remarks' => ...]

    if ($postExamId <= 0 || $postSubjectId <= 0 || empty($marksData)) {
        set_flash('danger', 'Invalid submission or no student marks were submitted.');
    } else {
        try {
            // Verify subject total and pass marks
            $subjVerStmt = $pdo->prepare("SELECT total_marks, pass_marks FROM exam_subjects WHERE id = ?");
            $subjVerStmt->execute([$postSubjectId]);
            $subjMeta = $subjVerStmt->fetch(PDO::FETCH_ASSOC);

            if (!$subjMeta) {
                set_flash('danger', 'Configured subject record could not be found.');
            } else {
                $totalMarks = (float)$subjMeta['total_marks'];
                $passMarks = (float)$subjMeta['pass_marks'];

                $pdo->beginTransaction();

                $upsertStmt = $pdo->prepare("
                    INSERT INTO exam_marks (exam_id, student_id, exam_subject_id, obtained_marks, is_absent, status, remarks)
                    VALUES (:exam_id, :student_id, :subj_id, :obtained, :is_absent, :status, :remarks)
                    ON DUPLICATE KEY UPDATE
                        obtained_marks = VALUES(obtained_marks),
                        is_absent = VALUES(is_absent),
                        status = VALUES(status),
                        remarks = VALUES(remarks),
                        updated_at = CURRENT_TIMESTAMP
                ");

                $savedCount = 0;
                foreach ($marksData as $studentId => $row) {
                    $studentId = (int)$studentId;
                    $isAbsent = !empty($row['is_absent']) ? 1 : 0;
                    $rawObtained = trim($row['obtained'] ?? '');
                    $remarks = trim($row['remarks'] ?? '');

                    if ($isAbsent) {
                        $obtained = 0;
                        $status = 'Absent';
                    } elseif ($rawObtained === '') {
                        $obtained = null;
                        $status = 'Pending';
                    } else {
                        $obtained = min($totalMarks, max(0, (float)$rawObtained));
                        $status = ($obtained >= $passMarks) ? 'Pass' : 'Fail';
                    }

                    $upsertStmt->execute([
                        ':exam_id' => $postExamId,
                        ':student_id' => $studentId,
                        ':subj_id' => $postSubjectId,
                        ':obtained' => $obtained,
                        ':is_absent' => $isAbsent,
                        ':status' => $status,
                        ':remarks' => $remarks
                    ]);
                    $savedCount++;
                }

                $pdo->commit();
                set_flash('success', "Marks saved successfully! {$savedCount} student records updated.");
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Error saving marks: ' . $e->getMessage());
        }
    }

    // Redirect to preserve state
    header("Location: " . BASE_URL . "/exams/enter_marks.php?exam_id={$postExamId}&class=" . urlencode($selectedClass) . "&section=" . urlencode($selectedSection) . "&subject_id={$postSubjectId}");
    exit;
}

// ========================================================================
// FETCH STUDENTS & EXISTING MARKS FOR THIS CONFIGURATION
// ========================================================================
$studentsRoster = [];
if ($selectedClass !== '' && $currentSubject) {
    $stWhere = ["s.class = ?"];
    $stParams = [$selectedClass];

    if ($selectedSection !== '' && $selectedSection !== 'All') {
        $stWhere[] = "s.section = ?";
        $stParams[] = $selectedSection;
    }

    $stWhereSql = implode(" AND ", $stWhere);
    $stStmt = $pdo->prepare("
        SELECT s.id, s.student_name, s.father_name, s.roll_number, s.class, s.section, s.gender, s.student_photo,
               em.obtained_marks, em.is_absent, em.status, em.remarks
        FROM students s
        LEFT JOIN exam_marks em ON em.student_id = s.id AND em.exam_id = ? AND em.exam_subject_id = ?
        WHERE {$stWhereSql}
        ORDER BY s.section ASC, CAST(s.roll_number AS UNSIGNED) ASC, s.student_name ASC
    ");
    $allParams = array_merge([$examId, $subjectId], $stParams);
    $stStmt->execute($allParams);
    $studentsRoster = $stStmt->fetchAll(PDO::FETCH_ASSOC);
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-pen-to-square" style="color: var(--success);"></i>
                <span>Enter Student Marks</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Select examination, class, and subject to record marks or absences with real-time pass/fail evaluation.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/exams/results.php?exam_id=<?= (int)$examId; ?>&class=<?= urlencode($selectedClass); ?>" class="btn btn-info">
                <i class="fa-solid fa-square-poll-vertical"></i> View Class Results
            </a>
            <?php if (is_admin()): ?>
                <a href="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$examId; ?>" class="btn btn-secondary">
                    <i class="fa-solid fa-book-bookmark"></i> Configure Subjects
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ========================================================================
     WORKFLOW SELECTOR BAR (EXAM -> CLASS -> SECTION -> SUBJECT)
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/exams/enter_marks.php" id="filterForm">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; align-items: flex-end;">
            
            <!-- 1. Select Exam -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    1. Examination <span style="color: var(--danger);">*</span>
                </label>
                <select name="exam_id" class="form-control" onchange="document.getElementById('filterForm').submit()">
                    <?php foreach ($examsList as $ex): ?>
                        <option value="<?= (int)$ex['id']; ?>" <?= ($examId === (int)$ex['id']) ? 'selected' : ''; ?>>
                            <?= e($ex['exam_name']); ?> (<?= e($ex['academic_year']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 2. Select Class -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    2. Class <span style="color: var(--danger);">*</span>
                </label>
                <select name="class" class="form-control" onchange="document.getElementById('filterForm').submit()">
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($selectedClass === $c) ? 'selected' : ''; ?>>
                            <?= e($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 3. Select Section -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    3. Section
                </label>
                <select name="section" class="form-control" onchange="document.getElementById('filterForm').submit()">
                    <option value="All" <?= ($selectedSection === 'All' || $selectedSection === '') ? 'selected' : ''; ?>>All Sections</option>
                    <?php foreach ($sectionsList as $s): ?>
                        <option value="<?= e($s); ?>" <?= ($selectedSection === $s) ? 'selected' : ''; ?>>
                            Section <?= e($s); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 4. Select Subject -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    4. Subject <span style="color: var(--danger);">*</span>
                </label>
                <?php if (empty($availableSubjects)): ?>
                    <select name="subject_id" class="form-control" disabled>
                        <option value="">No subjects configured for this class</option>
                    </select>
                <?php else: ?>
                    <select name="subject_id" class="form-control" onchange="document.getElementById('filterForm').submit()">
                        <?php foreach ($availableSubjects as $sb): ?>
                            <option value="<?= (int)$sb['id']; ?>" <?= ($subjectId === (int)$sb['id']) ? 'selected' : ''; ?>>
                                <?= e($sb['subject_name']); ?> (Total: <?= (float)$sb['total_marks']; ?>, Pass: <?= (float)$sb['pass_marks']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <!-- Submit Filter -->
            <div>
                <button type="submit" class="btn btn-primary" style="width: 100%; height: 38px;">
                    <i class="fa-solid fa-users"></i> Load Students
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ========================================================================
     CURRENT MARKSHEET HEADER CARD
     ======================================================================== -->
<?php if ($currentExam && $currentSubject): ?>
    <div class="card" style="margin-bottom: 24px; background: #f8fafc; border: 1px solid #cbd5e1;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; padding: 6px 0;">
            <div>
                <span class="badge badge-primary" style="font-size: 0.82rem; margin-bottom: 4px;">
                    <?= e($currentExam['exam_name']); ?> &bull; <?= e($currentExam['academic_year']); ?>
                </span>
                <h3 style="font-size: 1.25rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-book-open" style="color: var(--primary);"></i>
                    <span><?= e($currentSubject['subject_name']); ?></span>
                    <span style="font-size: 0.95rem; font-weight: 600; color: var(--text-muted);">
                        (<?= e($selectedClass); ?><?= ($selectedSection !== 'All' && $selectedSection !== '') ? ' - Section ' . e($selectedSection) : ''; ?>)
                    </span>
                </h3>
            </div>
            <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                <div style="background: #ffffff; border: 1px solid var(--border-color); padding: 8px 14px; border-radius: var(--radius-sm); text-align: center;">
                    <span style="font-size: 0.72rem; color: var(--text-muted); display: block; font-weight: 700;">TOTAL MARKS</span>
                    <strong style="font-size: 1.15rem; color: var(--dark);" id="displayTotalMarks"><?= (float)$currentSubject['total_marks']; ?></strong>
                </div>
                <div style="background: #ffffff; border: 1px solid var(--border-color); padding: 8px 14px; border-radius: var(--radius-sm); text-align: center;">
                    <span style="font-size: 0.72rem; color: var(--text-muted); display: block; font-weight: 700;">PASSING MARKS</span>
                    <strong style="font-size: 1.15rem; color: var(--success);" id="displayPassMarks"><?= (float)$currentSubject['pass_marks']; ?></strong>
                </div>
                <?php if (!empty($currentSubject['teacher_name'])): ?>
                    <div style="background: #ffffff; border: 1px solid var(--border-color); padding: 8px 14px; border-radius: var(--radius-sm);">
                        <span style="font-size: 0.72rem; color: var(--text-muted); display: block; font-weight: 700;">FACULTY IN-CHARGE</span>
                        <strong style="font-size: 0.88rem; color: var(--dark);"><?= e($currentSubject['teacher_name']); ?></strong>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ========================================================================
     STUDENT MARKS ENTRY FORM
     ======================================================================== -->
<?php if (empty($availableSubjects)): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-book-skull"></i>
            </div>
            <h4 class="empty-state-title">No Subjects Configured for <?= e($selectedClass); ?></h4>
            <p class="empty-state-text">
                Please configure subjects and maximum marks for <?= e($selectedClass); ?> before entering marks.
            </p>
            <?php if (is_admin()): ?>
                <a href="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$examId; ?>&class=<?= urlencode($selectedClass); ?>" class="btn btn-primary">
                    <i class="fa-solid fa-plus-circle"></i> Configure Subjects for <?= e($selectedClass); ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php elseif (empty($studentsRoster)): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-user-slash"></i>
            </div>
            <h4 class="empty-state-title">No Enrolled Students Found</h4>
            <p class="empty-state-text">
                No students are currently registered in <?= e($selectedClass); ?><?= ($selectedSection !== 'All' && $selectedSection !== '') ? ' Section ' . e($selectedSection) : ''; ?>.
            </p>
            <a href="<?= BASE_URL; ?>/students/add.php" class="btn btn-primary">
                <i class="fa-solid fa-user-plus"></i> Add Students
            </a>
        </div>
    </div>
<?php else: ?>
    <form method="POST" action="<?= BASE_URL; ?>/exams/enter_marks.php" id="marksEntryForm">
        <input type="hidden" name="save_marks" value="1">
        <input type="hidden" name="exam_id" value="<?= (int)$examId; ?>">
        <input type="hidden" name="subject_id" value="<?= (int)$subjectId; ?>">
        <input type="hidden" name="class" value="<?= e($selectedClass); ?>">
        <input type="hidden" name="section" value="<?= e($selectedSection); ?>">

        <div class="card">
            <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
                <div class="card-title">
                    <i class="fa-solid fa-table-list"></i>
                    <span>Student Roster (<?= count($studentsRoster); ?> Students)</span>
                </div>
                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="markAllPresent()">
                        <i class="fa-solid fa-user-check"></i> Mark All Present
                    </button>
                    <button type="submit" class="btn btn-sm btn-success">
                        <i class="fa-solid fa-floppy-disk"></i> Save All Marks
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table" id="marksTable">
                    <thead>
                        <tr>
                            <th style="width: 45px; text-align: center;">#</th>
                            <th style="width: 70px; text-align: center;">Roll No</th>
                            <th>Student Name</th>
                            <th>Class & Section</th>
                            <th style="text-align: center; width: 100px;">Absent?</th>
                            <th style="width: 140px;">Obtained Marks</th>
                            <th style="text-align: center; width: 110px;">Max Marks</th>
                            <th style="text-align: center; width: 100px;">Pass Marks</th>
                            <th style="text-align: center; width: 110px;">Result Status</th>
                            <th style="min-width: 180px;">Teacher Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($studentsRoster as $idx => $st): ?>
                            <?php
                            $isAbsent = (bool)($st['is_absent'] ?? 0);
                            $obtained = ($st['obtained_marks'] !== null) ? (float)$st['obtained_marks'] : '';
                            $total = (float)$currentSubject['total_marks'];
                            $pass = (float)$currentSubject['pass_marks'];

                            if ($isAbsent) {
                                $statusBadge = '<span class="badge badge-danger">Absent</span>';
                            } elseif ($obtained !== '') {
                                $statusBadge = ($obtained >= $pass) 
                                    ? '<span class="badge badge-success"><i class="fa-solid fa-check"></i> Pass</span>' 
                                    : '<span class="badge badge-danger"><i class="fa-solid fa-xmark"></i> Fail</span>';
                            } else {
                                $statusBadge = '<span class="badge badge-warning">Pending</span>';
                            }
                            ?>
                            <tr id="row-<?= (int)$st['id']; ?>" class="<?= $isAbsent ? 'row-absent' : ''; ?>">
                                <td style="text-align: center;"><?= $idx + 1; ?></td>
                                <td style="text-align: center; font-weight: 700; color: var(--dark);">
                                    <?= e($st['roll_number']); ?>
                                </td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <?php if (!empty($st['student_photo'])): ?>
                                            <img src="<?= UPLOAD_URL . e($st['student_photo']); ?>" alt="Student Photo" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover;">
                                        <?php else: ?>
                                            <div class="avatar-placeholder" style="width: 32px; height: 32px; font-size: 0.75rem;">
                                                <?= strtoupper(substr($st['student_name'], 0, 1)); ?>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <div style="font-weight: 700; color: var(--dark); font-size: 0.88rem;">
                                                <?= e($st['student_name']); ?>
                                            </div>
                                            <div style="font-size: 0.72rem; color: var(--text-muted);">
                                                Father: <?= e($st['father_name']); ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-gender-male" style="font-size: 0.72rem;">
                                        <?= e($st['class']); ?> &bull; Sec: <?= e($st['section']); ?>
                                    </span>
                                </td>
                                
                                <!-- Absent Checkbox -->
                                <td style="text-align: center;">
                                    <label style="cursor: pointer; display: inline-flex; align-items: center; justify-content: center;">
                                        <input type="checkbox" name="marks[<?= (int)$st['id']; ?>][is_absent]" value="1"
                                               class="absent-checkbox" data-student-id="<?= (int)$st['id']; ?>"
                                               <?= $isAbsent ? 'checked' : ''; ?>
                                               onchange="handleAbsentToggle(this)">
                                    </label>
                                </td>

                                <!-- Obtained Marks Input -->
                                <td>
                                    <input type="number" step="0.5" min="0" max="<?= $total; ?>"
                                           name="marks[<?= (int)$st['id']; ?>][obtained]"
                                           id="input-score-<?= (int)$st['id']; ?>"
                                           class="form-control score-input"
                                           placeholder="0 - <?= $total; ?>"
                                           value="<?= $obtained; ?>"
                                           <?= $isAbsent ? 'disabled' : ''; ?>
                                           data-student-id="<?= (int)$st['id']; ?>"
                                           data-total="<?= $total; ?>"
                                           data-pass="<?= $pass; ?>"
                                           oninput="handleScoreChange(this)"
                                           style="height: 36px; font-weight: 700; font-size: 0.95rem; text-align: center;">
                                </td>

                                <!-- Max Marks -->
                                <td style="text-align: center; font-weight: 700; color: var(--text-muted);">
                                    <?= $total; ?>
                                </td>

                                <!-- Pass Marks -->
                                <td style="text-align: center; font-weight: 700; color: var(--success);">
                                    <?= $pass; ?>
                                </td>

                                <!-- Live Result Status Badge -->
                                <td style="text-align: center;" id="status-cell-<?= (int)$st['id']; ?>">
                                    <?= $statusBadge; ?>
                                </td>

                                <!-- Remarks -->
                                <td>
                                    <input type="text" name="marks[<?= (int)$st['id']; ?>][remarks]"
                                           class="form-control" placeholder="Optional notes / comments"
                                           value="<?= e($st['remarks'] ?? ''); ?>" style="height: 36px; font-size: 0.8rem;">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Footer Toolbar with Save Action -->
            <div style="padding: 16px 20px; background: #f8fafc; border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div style="font-size: 0.8rem; color: var(--text-muted);">
                    <i class="fa-solid fa-keyboard" style="color: var(--primary);"></i> Use <kbd>Tab</kbd> to quickly navigate and enter scores row by row.
                </div>
                <div style="display: flex; gap: 10px;">
                    <a href="<?= BASE_URL; ?>/exams/results.php?exam_id=<?= (int)$examId; ?>&class=<?= urlencode($selectedClass); ?>" class="btn btn-secondary">
                        Discard &amp; View Results
                    </a>
                    <button type="submit" class="btn btn-success" style="padding: 8px 24px; font-weight: 700;">
                        <i class="fa-solid fa-floppy-disk"></i> Save All Marks Securely
                    </button>
                </div>
            </div>
        </div>
    </form>
<?php endif; ?>

<style>
.row-absent {
    background-color: #fff5f5 !important;
}
.row-absent td {
    color: #a0aec0 !important;
}
</style>

<script>
function handleScoreChange(input) {
    const studentId = input.dataset.studentId;
    const total = parseFloat(input.dataset.total);
    const pass = parseFloat(input.dataset.pass);
    const statusCell = document.getElementById('status-cell-' + studentId);
    let val = input.value.trim();

    if (val === '') {
        statusCell.innerHTML = '<span class="badge badge-warning">Pending</span>';
        return;
    }

    let num = parseFloat(val);
    if (isNaN(num)) {
        statusCell.innerHTML = '<span class="badge badge-warning">Invalid</span>';
        return;
    }

    if (num > total) {
        input.value = total;
        num = total;
    } else if (num < 0) {
        input.value = 0;
        num = 0;
    }

    if (num >= pass) {
        statusCell.innerHTML = '<span class="badge badge-success"><i class="fa-solid fa-check"></i> Pass</span>';
    } else {
        statusCell.innerHTML = '<span class="badge badge-danger"><i class="fa-solid fa-xmark"></i> Fail</span>';
    }
}

function handleAbsentToggle(checkbox) {
    const studentId = checkbox.dataset.studentId;
    const scoreInput = document.getElementById('input-score-' + studentId);
    const statusCell = document.getElementById('status-cell-' + studentId);
    const row = document.getElementById('row-' + studentId);

    if (checkbox.checked) {
        scoreInput.disabled = true;
        scoreInput.dataset.previousValue = scoreInput.value;
        scoreInput.value = '';
        row.classList.add('row-absent');
        statusCell.innerHTML = '<span class="badge badge-danger">Absent</span>';
    } else {
        scoreInput.disabled = false;
        if (scoreInput.dataset.previousValue) {
            scoreInput.value = scoreInput.dataset.previousValue;
        }
        row.classList.remove('row-absent');
        handleScoreChange(scoreInput);
    }
}

function markAllPresent() {
    document.querySelectorAll('.absent-checkbox').forEach(cb => {
        if (cb.checked) {
            cb.checked = false;
            handleAbsentToggle(cb);
        }
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
