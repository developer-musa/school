<?php
/**
 * Teacher Attendance System - Mark & Correct Daily Attendance
 * Server-validated, role-secured, duplicate-preventing attendance interface
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Allow either Admin or Teacher
require_auth();

$pageTitle = 'Mark Attendance';
$activePage = 'attendance_take';

$currentUser = get_logged_in_user();
$isTeacher = is_teacher();
$isAdmin = is_admin();
$teacherId = $isTeacher ? (int)($_SESSION['teacher_id'] ?? 0) : 0;

$errors = [];
$successMsg = '';

// 1. Available Classes and Sections
$standardClasses = [
    'Class 1', 'Class 2', 'Class 3', 'Class 4',
    'Class 5', 'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'Class 11', 'Class 12'
];
$standardSections = ['A', 'B'];

if ($isTeacher) {
    // Teachers can ONLY access assigned classes
    $assignedList = get_teacher_assigned_classes($teacherId);
    if (empty($assignedList)) {
        set_flash('warning', 'You currently do not have any assigned classes. Please contact the administrator.');
        header('Location: ' . BASE_URL . '/attendance/index.php');
        exit;
    }
    $allowedClasses = array_values(array_unique(array_column($assignedList, 'class')));
} else {
    $allowedClasses = $standardClasses;
    $assignedList = [];
}

// 2. Selected Parameters
$selectedDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

// Default to first assigned class for teacher, or Class 1 for admin
if ($isTeacher) {
    $defaultClass = $assignedList[0]['class'];
    $defaultSection = $assignedList[0]['section'];
} else {
    $defaultClass = 'Class 1';
    $defaultSection = 'A';
}

$selectedClass = trim($_GET['class'] ?? $defaultClass);
$selectedSection = trim($_GET['section'] ?? $defaultSection);

// Strict Security Check: Teachers CANNOT access another teacher's class
if ($isTeacher) {
    if (!is_teacher_assigned_to_class($teacherId, $selectedClass, $selectedSection)) {
        // Automatically fallback to their first assigned class and set error notice
        $selectedClass = $assignedList[0]['class'];
        $selectedSection = $assignedList[0]['section'];
        $errors[] = 'Security Alert: You do not have permission to view or mark attendance for that class/section. Redirected to your assigned class.';
    }
}

// 3. Handle Form Submission (Save / Update Attendance)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postDate = trim($_POST['attendance_date'] ?? '');
    $postClass = trim($_POST['class'] ?? '');
    $postSection = trim($_POST['section'] ?? '');
    $attendanceData = $_POST['attendance'] ?? [];
    $generalNotes = trim($_POST['general_notes'] ?? '');

    // Server-side Validations
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $postDate)) {
        $errors[] = 'Please select a valid attendance date.';
    } elseif ($postDate > date('Y-m-d')) {
        $errors[] = 'Attendance cannot be marked for future dates.';
    }

    if (empty($postClass) || empty($postSection)) {
        $errors[] = 'Please select both class and section.';
    }

    // Strict Teacher Permission Check on POST
    if ($isTeacher && !is_teacher_assigned_to_class($teacherId, $postClass, $postSection)) {
        $errors[] = 'Unauthorized: You are not assigned to ' . e($postClass) . ' Section ' . e($postSection) . '.';
        $selectedClass = $assignedList[0]['class'] ?? 'Class 1';
        $selectedSection = $assignedList[0]['section'] ?? 'A';
    }

    if (empty($errors)) {
        try {
            // Fetch registered students in this class & section to ensure valid student IDs
            $verifyStmt = $pdo->prepare("
                SELECT id, student_name 
                FROM students 
                WHERE class = :cls AND section = :sec
            ");
            $verifyStmt->execute([
                ':cls' => $postClass,
                ':sec' => $postSection
            ]);
            $validStudents = $verifyStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            if (empty($validStudents)) {
                $errors[] = 'No registered students found in ' . e($postClass) . ' Section ' . e($postSection) . '.';
            } else {
                $pdo->beginTransaction();

                $upsertStmt = $pdo->prepare("
                    INSERT INTO attendance 
                        (student_id, attendance_date, class, section, teacher_id, status, remarks)
                    VALUES 
                        (:sid, :dt, :cls, :sec, :tid, :st, :rem)
                    ON DUPLICATE KEY UPDATE
                        class = VALUES(class),
                        section = VALUES(section),
                        teacher_id = VALUES(teacher_id),
                        status = VALUES(status),
                        remarks = VALUES(remarks),
                        updated_at = CURRENT_TIMESTAMP
                ");

                $counts = [
                    'Present' => 0,
                    'Absent' => 0,
                    'Late' => 0,
                    'Leave' => 0
                ];

                foreach ($validStudents as $sid => $sName) {
                    $stData = $attendanceData[$sid] ?? [];
                    $status = trim($stData['status'] ?? 'Present');
                    if (!in_array($status, ['Present', 'Absent', 'Late', 'Leave'], true)) {
                        $status = 'Present';
                    }

                    $rem = trim($stData['remarks'] ?? '');
                    if ($rem === '' && !empty($generalNotes)) {
                        // Inherit general note if individual note is empty
                        $rem = $generalNotes;
                    }

                    $upsertStmt->execute([
                        ':sid' => $sid,
                        ':dt'  => $postDate,
                        ':cls' => $postClass,
                        ':sec' => $postSection,
                        ':tid' => ($isTeacher ? $teacherId : null),
                        ':st'  => $status,
                        ':rem' => ($rem !== '' ? $rem : null)
                    ]);

                    $counts[$status]++;
                }

                $pdo->commit();

                $dateDisplay = date('M d, Y', strtotime($postDate));
                set_flash('success', "Attendance for <strong>" . e($postClass) . " (Sec " . e($postSection) . ")</strong> on <strong>{$dateDisplay}</strong> saved successfully! " .
                    "({$counts['Present']} Present, {$counts['Absent']} Absent, {$counts['Late']} Late, {$counts['Leave']} Leave)");

                // Redirect to persist flash and avoid form re-submission on reload
                header("Location: " . BASE_URL . "/attendance/take.php?class=" . urlencode($postClass) . "&section=" . urlencode($postSection) . "&date=" . urlencode($postDate));
                exit;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Database error while saving attendance: ' . $e->getMessage();
        }
    }
}

// 4. Fetch Registered Students and Existing Attendance Records for Selected Class, Section & Date
$students = [];
$existingAttendance = [];
$isAlreadyMarked = false;
$recordedTeacherName = null;
$lastUpdated = null;

try {
    // Registered students in selected class & section
    $stStmt = $pdo->prepare("
        SELECT id, student_name, father_name, roll_number, student_photo
        FROM students
        WHERE class = :cls AND section = :sec
        ORDER BY CAST(roll_number AS UNSIGNED) ASC, student_name ASC
    ");
    $stStmt->execute([
        ':cls' => $selectedClass,
        ':sec' => $selectedSection
    ]);
    $students = $stStmt->fetchAll(PDO::FETCH_ASSOC);

    // Existing attendance records for this date
    $attStmt = $pdo->prepare("
        SELECT a.student_id, a.status, a.remarks, a.updated_at, t.teacher_name
        FROM attendance a
        LEFT JOIN teachers t ON a.teacher_id = t.id
        WHERE a.class = :cls AND a.section = :sec AND a.attendance_date = :dt
    ");
    $attStmt->execute([
        ':cls' => $selectedClass,
        ':sec' => $selectedSection,
        ':dt'  => $selectedDate
    ]);
    $records = $attStmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($records)) {
        $isAlreadyMarked = true;
        foreach ($records as $r) {
            $existingAttendance[$r['student_id']] = [
                'status'  => $r['status'],
                'remarks' => $r['remarks'] ?? ''
            ];
            if (!empty($r['teacher_name'])) {
                $recordedTeacherName = $r['teacher_name'];
            }
            if (!empty($r['updated_at'])) {
                $lastUpdated = $r['updated_at'];
            }
        }
    }
} catch (PDOException $e) {
    $errors[] = 'Failed to load student attendance data: ' . $e->getMessage();
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Render Flash Messages -->
<?= render_flash(); ?>

<!-- Main Header Card -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-clipboard-user" style="color: var(--primary);"></i>
                <span>Mark Student Attendance</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Select date, class, and section to record or modify daily attendance.
            </p>
        </div>

        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/attendance/index.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-arrow-left"></i> Overview
            </a>
            <a href="<?= BASE_URL; ?>/attendance/register.php?class=<?= urlencode($selectedClass); ?>&section=<?= urlencode($selectedSection); ?>" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-table"></i> Monthly Register
            </a>
            <a href="<?= BASE_URL; ?>/attendance/reports.php?class=<?= urlencode($selectedClass); ?>&section=<?= urlencode($selectedSection); ?>" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-chart-column"></i> View Reports
            </a>
        </div>
    </div>
</div>

<!-- Errors Display -->
<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert" style="margin-bottom: 20px;">
        <i class="fa-solid fa-circle-exclamation alert-icon"></i>
        <div class="alert-text">
            <strong>Please resolve the following:</strong>
            <ul style="margin: 6px 0 0 18px; padding: 0;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<!-- ========================================================================
     FILTER / SELECTION FORM (Date, Class, Section)
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px; padding: 18px 20px; background: #ffffff;">
    <form method="GET" action="<?= BASE_URL; ?>/attendance/take.php" id="filterForm">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; align-items: flex-end;">
            
            <!-- Date Picker -->
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label" for="filter_date" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                    <i class="fa-regular fa-calendar-days" style="color: var(--primary); margin-right: 4px;"></i> Attendance Date
                </label>
                <input type="date" name="date" id="filter_date" class="form-control" 
                       value="<?= e($selectedDate); ?>" max="<?= date('Y-m-d'); ?>" 
                       style="height: 42px; font-weight: 600;" onchange="this.form.submit()">
            </div>

            <!-- Class Selector -->
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label" for="filter_class" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                    <i class="fa-solid fa-chalkboard" style="color: var(--primary); margin-right: 4px;"></i> Class
                </label>
                <select name="class" id="filter_class" class="form-control" style="height: 42px; font-weight: 600;" onchange="this.form.submit()">
                    <?php if ($isTeacher): ?>
                        <?php foreach ($allowedClasses as $c): ?>
                            <option value="<?= e($c); ?>" <?= ($selectedClass === $c) ? 'selected' : ''; ?>>
                                <?= e($c); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($standardClasses as $c): ?>
                            <option value="<?= e($c); ?>" <?= ($selectedClass === $c) ? 'selected' : ''; ?>>
                                <?= e($c); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <!-- Section Selector -->
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label" for="filter_section" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                    <i class="fa-solid fa-layer-group" style="color: var(--primary); margin-right: 4px;"></i> Section
                </label>
                <select name="section" id="filter_section" class="form-control" style="height: 42px; font-weight: 600;" onchange="this.form.submit()">
                    <?php if ($isTeacher): ?>
                        <?php 
                        // Show sections assigned to this teacher for the currently selected class
                        $classSections = [];
                        foreach ($assignedList as $al) {
                            if ($al['class'] === $selectedClass) {
                                $classSections[] = $al['section'];
                            }
                        }
                        if (empty($classSections)) $classSections = ['A'];
                        ?>
                        <?php foreach ($classSections as $sec): ?>
                            <option value="<?= e($sec); ?>" <?= ($selectedSection === $sec) ? 'selected' : ''; ?>>
                                Section <?= e($sec); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($standardSections as $sec): ?>
                            <option value="<?= e($sec); ?>" <?= ($selectedSection === $sec) ? 'selected' : ''; ?>>
                                Section <?= e($sec); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <!-- Reload / Load Button -->
            <div>
                <button type="submit" class="btn btn-secondary" style="height: 42px; width: 100%; font-weight: 600;">
                    <i class="fa-solid fa-rotate"></i> Load Class
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Status Notice Banner -->
<?php if ($isAlreadyMarked): ?>
    <div style="background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: var(--radius-md); padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <i class="fa-solid fa-circle-check" style="font-size: 1.3rem; color: #059669;"></i>
            <div>
                <strong style="color: #065f46; font-size: 0.95rem;">Attendance Already Submitted</strong>
                <p style="margin: 0; font-size: 0.82rem; color: #047857;">
                    Records for <strong><?= e($selectedClass); ?> &mdash; Section <?= e($selectedSection); ?></strong> on <strong><?= date('M d, Y', strtotime($selectedDate)); ?></strong> exist. You can update any status below.
                </p>
            </div>
        </div>
        <div style="font-size: 0.78rem; color: #047857;">
            <?php if ($recordedTeacherName): ?>
                Recorded by: <strong><?= e($recordedTeacherName); ?></strong> &bull;
            <?php endif; ?>
            Last modified: <?= date('M d, h:i A', strtotime($lastUpdated)); ?>
        </div>
    </div>
<?php else: ?>
    <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: var(--radius-md); padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-circle-info" style="font-size: 1.3rem; color: #d97706;"></i>
        <div>
            <strong style="color: #92400e; font-size: 0.95rem;">Pending Attendance</strong>
            <p style="margin: 0; font-size: 0.82rem; color: #b45309;">
                Attendance has not been recorded yet for <strong><?= e($selectedClass); ?> &mdash; Section <?= e($selectedSection); ?></strong> on <strong><?= date('M d, Y', strtotime($selectedDate)); ?></strong>. All students are defaulted to <strong>Present</strong>.
            </p>
        </div>
    </div>
<?php endif; ?>

<!-- ========================================================================
     ATTENDANCE MARKING FORM & STUDENT LIST
     ======================================================================== -->
<?php if (empty($students)): ?>
    <div class="card" style="text-align: center; padding: 48px 20px; color: var(--text-muted);">
        <i class="fa-solid fa-user-slash" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 12px; display: block;"></i>
        <h4 style="font-size: 1.15rem; color: var(--dark); margin-bottom: 6px;">No Students Registered</h4>
        <p style="font-size: 0.9rem; max-width: 480px; margin: 0 auto;">
            There are currently no students registered in <strong><?= e($selectedClass); ?> (Section <?= e($selectedSection); ?>)</strong>.
        </p>
    </div>
<?php else: ?>

    <form method="POST" action="<?= BASE_URL; ?>/attendance/take.php" id="attendanceForm">
        <!-- Hidden Context Parameters -->
        <input type="hidden" name="attendance_date" value="<?= e($selectedDate); ?>">
        <input type="hidden" name="class" value="<?= e($selectedClass); ?>">
        <input type="hidden" name="section" value="<?= e($selectedSection); ?>">

        <!-- Quick Control Bar (Mark All Buttons & Live Counters) -->
        <div class="att-quick-bar">
            <div>
                <strong style="color: var(--dark); font-size: 0.95rem; display: block;">
                    <?= e($selectedClass); ?> &mdash; Section <?= e($selectedSection); ?> (<?= count($students); ?> Students)
                </strong>
                <span style="font-size: 0.8rem; color: var(--text-muted);">
                    Date: <strong><?= date('l, F j, Y', strtotime($selectedDate)); ?></strong>
                </span>
            </div>

            <!-- Bulk Action Buttons -->
            <div class="att-quick-actions">
                <span style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted); margin-right: 4px;">Set All:</span>
                <button type="button" class="btn btn-sm" id="btnMarkAllPresent" 
                        style="background: #10b981; color: #fff; font-weight: 700; border: none; padding: 6px 12px;">
                    <i class="fa-solid fa-check-double"></i> All Present
                </button>
                <button type="button" class="btn btn-sm" id="btnMarkAllAbsent" 
                        style="background: #ef4444; color: #fff; font-weight: 700; border: none; padding: 6px 12px;">
                    <i class="fa-solid fa-xmark"></i> All Absent
                </button>
                <button type="button" class="btn btn-sm btn-secondary" id="btnResetAttendance" 
                        style="font-weight: 600; padding: 6px 12px;" title="Reset to saved state">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </button>
            </div>
        </div>

        <!-- Student Attendance Table -->
        <div class="att-table-wrapper" style="margin-bottom: 24px;">
            <table class="att-table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">#</th>
                        <th style="width: 300px;">Student Details</th>
                        <th style="width: 320px; text-align: center;">Attendance Status</th>
                        <th>Note / Remarks (Optional)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $idx => $st): ?>
                        <?php
                        $sid = $st['id'];
                        $sn = $idx + 1;
                        
                        // Determine initial status: existing record if available, else 'Present'
                        if (isset($existingAttendance[$sid])) {
                            $currentStatus = $existingAttendance[$sid]['status'];
                            $currentRemark = $existingAttendance[$sid]['remarks'];
                        } else {
                            $currentStatus = 'Present';
                            $currentRemark = '';
                        }

                        $avatarInitial = !empty($st['student_name']) ? strtoupper($st['student_name'][0]) : 'S';
                        $avatarUrl = get_student_avatar($st['student_photo']);
                        ?>
                        <tr data-student-id="<?= $sid; ?>">
                            <!-- Serial Number -->
                            <td style="text-align: center; font-weight: 700; color: var(--text-muted);">
                                <?= $sn; ?>
                            </td>

                            <!-- Student Info -->
                            <td class="td-student-info">
                                <div style="display: flex; align-items: center; gap: 12px;">
                                    <!-- Photo / Avatar -->
                                    <div style="width: 42px; height: 42px; border-radius: 50%; overflow: hidden; background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%); display: flex; align-items: center; justify-content: center; flex-shrink: 0; border: 1.5px solid #c7d2fe;">
                                        <?php if ($avatarUrl): ?>
                                            <img src="<?= $avatarUrl; ?>" alt="<?= e($st['student_name']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                        <?php else: ?>
                                            <span style="font-weight: 800; font-size: 1rem; color: var(--primary);"><?= $avatarInitial; ?></span>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <strong style="color: var(--dark); font-size: 0.95rem; display: block;">
                                            <?= e($st['student_name']); ?>
                                        </strong>
                                        <div style="font-size: 0.78rem; color: var(--text-muted); display: flex; align-items: center; gap: 8px; margin-top: 2px;">
                                            <span>Roll: <strong><?= e($st['roll_number'] ?: '-'); ?></strong></span>
                                            <span>&bull;</span>
                                            <span>ID: #<?= $st['id']; ?></span>
                                            <?php if (!empty($st['father_name'])): ?>
                                                <span>&bull;</span>
                                                <span>S/O: <?= e($st['father_name']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- 4-State Attendance Segmented Pills -->
                            <td class="td-status" style="text-align: center;">
                                <div class="att-status-group">
                                    <!-- Present -->
                                    <label class="att-pill-label pill-present">
                                        <input type="radio" 
                                               name="attendance[<?= $sid; ?>][status]" 
                                               value="Present" 
                                               class="status-radio radio-present"
                                               <?= ($currentStatus === 'Present') ? 'checked' : ''; ?>>
                                        <span><i class="fa-solid fa-check"></i> Present</span>
                                    </label>

                                    <!-- Absent -->
                                    <label class="att-pill-label pill-absent">
                                        <input type="radio" 
                                               name="attendance[<?= $sid; ?>][status]" 
                                               value="Absent" 
                                               class="status-radio radio-absent"
                                               <?= ($currentStatus === 'Absent') ? 'checked' : ''; ?>>
                                        <span><i class="fa-solid fa-xmark"></i> Absent</span>
                                    </label>

                                    <!-- Late -->
                                    <label class="att-pill-label pill-late">
                                        <input type="radio" 
                                               name="attendance[<?= $sid; ?>][status]" 
                                               value="Late" 
                                               class="status-radio radio-late"
                                               <?= ($currentStatus === 'Late') ? 'checked' : ''; ?>>
                                        <span><i class="fa-solid fa-clock"></i> Late</span>
                                    </label>

                                    <!-- Leave -->
                                    <label class="att-pill-label pill-leave">
                                        <input type="radio" 
                                               name="attendance[<?= $sid; ?>][status]" 
                                               value="Leave" 
                                               class="status-radio radio-leave"
                                               <?= ($currentStatus === 'Leave') ? 'checked' : ''; ?>>
                                        <span><i class="fa-solid fa-envelope"></i> Leave</span>
                                    </label>
                                </div>
                            </td>

                            <!-- Note / Remarks -->
                            <td>
                                <input type="text" 
                                       name="attendance[<?= $sid; ?>][remarks]" 
                                       class="form-control" 
                                       placeholder="e.g. Fever, bus delay, permission..."
                                       value="<?= e($currentRemark); ?>"
                                       style="font-size: 0.85rem; height: 38px; max-width: 320px;">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- General / Class-wide Note & Submit Bar -->
        <div class="card" style="padding: 20px;">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
                <div style="flex: 1; min-width: 260px;">
                    <label class="form-label" for="general_notes" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                        <i class="fa-solid fa-comment-dots" style="color: var(--primary);"></i> General Class Attendance Note (Optional)
                    </label>
                    <input type="text" name="general_notes" id="general_notes" class="form-control" 
                           placeholder="e.g. Sports day, half-day schedule, weather alert..." style="height: 42px;">
                    <p class="form-hint" style="margin-top: 4px; font-size: 0.78rem; color: var(--text-muted);">
                        This note will be automatically applied to students who don't have individual remarks.
                    </p>
                </div>

                <div style="display: flex; gap: 10px; align-items: center;">
                    <a href="<?= BASE_URL; ?>/attendance/index.php" class="btn btn-secondary" style="height: 46px; font-weight: 600;">
                        Cancel
                    </a>
                    <button type="submit" class="btn btn-primary" id="btnSubmitAttendance" style="height: 46px; font-weight: 700; padding: 0 24px;">
                        <i class="fa-solid fa-floppy-disk"></i> Save Attendance Record
                    </button>
                </div>
            </div>
        </div>
    </form>

<?php endif; ?>

<!-- Client-side Bulk Helpers & Live Interactions -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnAllPresent = document.getElementById('btnMarkAllPresent');
    const btnAllAbsent = document.getElementById('btnMarkAllAbsent');
    const btnReset = document.getElementById('btnResetAttendance');
    const form = document.getElementById('attendanceForm');

    // 1. Mark All Present
    if (btnAllPresent) {
        btnAllPresent.addEventListener('click', function() {
            const presentRadios = document.querySelectorAll('.radio-present');
            presentRadios.forEach(radio => {
                radio.checked = true;
            });
        });
    }

    // 2. Mark All Absent
    if (btnAllAbsent) {
        btnAllAbsent.addEventListener('click', function() {
            const absentRadios = document.querySelectorAll('.radio-absent');
            absentRadios.forEach(radio => {
                radio.checked = true;
            });
        });
    }

    // 3. Reset to page load state
    if (btnReset && form) {
        btnReset.addEventListener('click', function() {
            form.reset();
        });
    }

    // Prevent double form submission
    if (form) {
        form.addEventListener('submit', function() {
            const submitBtn = document.getElementById('btnSubmitAttendance');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Saving...';
            }
        });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
