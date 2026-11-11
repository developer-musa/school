<?php
/**
 * Teacher Attendance System - Mark & Correct Teacher Attendance
 * Admin & Principal interface to record daily faculty attendance with check-in time and remarks
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Strict Admin / Principal Guard
require_admin();

$pageTitle = 'Mark Teacher Attendance';
$activePage = 'teacher_attendance_mark';

$currentUser = get_logged_in_user();
$adminName = $currentUser['name'] ?? 'Administrator';

$errors = [];
$successMsg = '';

// Selected Date
$selectedDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

// Optional filter for single teacher
$targetTeacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postDate = trim($_POST['attendance_date'] ?? '');
    $attendanceData = $_POST['attendance'] ?? [];
    $generalNotes = trim($_POST['general_notes'] ?? '');

    // Server-side Validations
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $postDate)) {
        $errors[] = 'Please select a valid attendance date.';
    } elseif ($postDate > date('Y-m-d')) {
        $errors[] = 'Teacher attendance cannot be marked for future dates.';
    }

    if (empty($attendanceData) || !is_array($attendanceData)) {
        $errors[] = 'No teacher attendance data was submitted.';
    }

    if (empty($errors)) {
        try {
            // Verify active teachers
            $activeTeachersStmt = $pdo->query("SELECT id, teacher_name FROM teachers WHERE status = 'Active'");
            $validTeachers = $activeTeachersStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            if (empty($validTeachers)) {
                $errors[] = 'No active teachers found in the system.';
            } else {
                $pdo->beginTransaction();

                $upsertStmt = $pdo->prepare("
                    INSERT INTO teacher_attendance 
                        (teacher_id, attendance_date, status, check_in_time, notes, recorded_by)
                    VALUES 
                        (:tid, :dt, :st, :cit, :nt, :rb)
                    ON DUPLICATE KEY UPDATE
                        status = VALUES(status),
                        check_in_time = VALUES(check_in_time),
                        notes = VALUES(notes),
                        recorded_by = VALUES(recorded_by),
                        updated_at = CURRENT_TIMESTAMP
                ");

                $counts = [
                    'Present' => 0,
                    'Absent'  => 0,
                    'Late'    => 0,
                    'Leave'   => 0
                ];

                foreach ($validTeachers as $tid => $tName) {
                    // If targetTeacherId is specified, only process that teacher
                    if ($targetTeacherId > 0 && (int)$tid !== $targetTeacherId) {
                        continue;
                    }

                    $tPost = $attendanceData[$tid] ?? [];
                    $status = trim($tPost['status'] ?? 'Present');
                    if (!in_array($status, ['Present', 'Absent', 'Late', 'Leave'], true)) {
                        $status = 'Present';
                    }

                    $checkInTime = trim($tPost['check_in_time'] ?? '');
                    if ($checkInTime !== '') {
                        // Ensure HH:MM or HH:MM:SS format
                        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $checkInTime, $m)) {
                            $checkInTime = substr($checkInTime, 0, 5) . ':00';
                        } else {
                            $checkInTime = null;
                        }
                    } else {
                        // Auto-fill time if Present/Late and today
                        if ($status === 'Present' || $status === 'Late') {
                            $checkInTime = ($postDate === date('Y-m-d')) ? date('H:i:s') : '08:00:00';
                        } else {
                            $checkInTime = null;
                        }
                    }

                    $note = trim($tPost['notes'] ?? '');
                    if ($note === '' && !empty($generalNotes)) {
                        $note = $generalNotes;
                    }

                    $upsertStmt->execute([
                        ':tid' => $tid,
                        ':dt'  => $postDate,
                        ':st'  => $status,
                        ':cit' => $checkInTime,
                        ':nt'  => ($note !== '' ? $note : null),
                        ':rb'  => $adminName
                    ]);

                    $counts[$status]++;
                }

                $pdo->commit();

                $dateDisplay = date('M d, Y', strtotime($postDate));
                set_flash('success', "Teacher attendance for <strong>{$dateDisplay}</strong> saved successfully! " .
                    "({$counts['Present']} Present, {$counts['Absent']} Absent, {$counts['Late']} Late, {$counts['Leave']} Leave)");

                header('Location: ' . BASE_URL . '/teacher_attendance/index.php?date=' . urlencode($postDate));
                exit;
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

// Fetch active teachers
try {
    $where = ["t.status = 'Active'"];
    $params = [':dt' => $selectedDate];

    if ($targetTeacherId > 0) {
        $where[] = "t.id = :tid";
        $params[':tid'] = $targetTeacherId;
    }

    $whereSql = implode(' AND ', $where);

    $rosterStmt = $pdo->prepare("
        SELECT 
            t.id, t.teacher_name, t.phone, t.email, t.subject, t.qualification, t.teacher_photo,
            ta.status AS existing_status,
            ta.check_in_time AS existing_time,
            ta.notes AS existing_notes
        FROM teachers t
        LEFT JOIN teacher_attendance ta ON ta.teacher_id = t.id AND ta.attendance_date = :dt
        WHERE {$whereSql}
        ORDER BY t.teacher_name ASC
    ");
    $rosterStmt->execute($params);
    $teachers = $rosterStmt->fetchAll(PDO::FETCH_ASSOC);

    $isAlreadyRecorded = false;
    foreach ($teachers as $tc) {
        if (!empty($tc['existing_status'])) {
            $isAlreadyRecorded = true;
            break;
        }
    }

} catch (PDOException $e) {
    set_flash('danger', 'Error loading teacher roster: ' . $e->getMessage());
    $teachers = [];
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
                <i class="fa-solid fa-calendar-plus" style="color: var(--primary);"></i>
                <span>Mark Faculty Attendance</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Record or update daily attendance, arrival check-in times, and remarks for faculty members.
            </p>
        </div>

        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/teacher_attendance/register.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-table-list"></i> Monthly Register
            </a>
            <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?>" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-arrow-left"></i> Overview
            </a>
            <a href="<?= BASE_URL; ?>/teacher_attendance/reports.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-file-waveform"></i> Reports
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

<!-- Date Selector Card -->
<div class="card" style="margin-bottom: 24px; padding: 18px 20px;">
    <form method="GET" action="<?= BASE_URL; ?>/teacher_attendance/mark.php" id="dateFilterForm">
        <div style="display: flex; align-items: flex-end; gap: 14px; flex-wrap: wrap;">
            <div style="flex: 1; min-width: 220px;">
                <label class="form-label" for="filter_date" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                    <i class="fa-regular fa-calendar-days" style="color: var(--primary); margin-right: 4px;"></i> Attendance Date
                </label>
                <input type="date" name="date" id="filter_date" class="form-control" 
                       value="<?= e($selectedDate); ?>" max="<?= date('Y-m-d'); ?>" 
                       style="height: 42px; font-weight: 700;" onchange="this.form.submit()">
            </div>

            <?php if ($targetTeacherId > 0): ?>
                <div style="min-width: 200px;">
                    <span class="badge badge-info" style="font-size: 0.85rem; padding: 10px 14px; display: inline-block;">
                        <i class="fa-solid fa-user"></i> Marking Single Teacher
                    </span>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/mark.php?date=<?= urlencode($selectedDate); ?>" class="btn btn-sm btn-secondary" style="margin-left: 6px; height: 38px;">
                        Show All
                    </a>
                </div>
            <?php endif; ?>

            <div>
                <button type="submit" class="btn btn-secondary" style="height: 42px; font-weight: 600;">
                    <i class="fa-solid fa-rotate"></i> Reload Date
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Status Notice Banner -->
<?php if ($isAlreadyRecorded): ?>
    <div style="background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: var(--radius-md); padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <i class="fa-solid fa-circle-check" style="font-size: 1.3rem; color: #059669;"></i>
            <div>
                <strong style="color: #065f46; font-size: 0.95rem;">Attendance Records Exist</strong>
                <p style="margin: 0; font-size: 0.82rem; color: #047857;">
                    Teacher attendance for <strong><?= date('M d, Y', strtotime($selectedDate)); ?></strong> has already been recorded. Any updates made below will safely modify the existing records.
                </p>
            </div>
        </div>
    </div>
<?php else: ?>
    <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: var(--radius-md); padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-circle-info" style="font-size: 1.3rem; color: #d97706;"></i>
        <div>
            <strong style="color: #92400e; font-size: 0.95rem;">New Attendance Entry</strong>
            <p style="margin: 0; font-size: 0.82rem; color: #b45309;">
                No attendance recorded yet for <strong><?= date('M d, Y', strtotime($selectedDate)); ?></strong>. All teachers default to <strong>Present</strong> with standard morning check-in time.
            </p>
        </div>
    </div>
<?php endif; ?>

<!-- ========================================================================
     ATTENDANCE MARKING FORM & TEACHER LIST
     ======================================================================== -->
<?php if (empty($teachers)): ?>
    <div class="card" style="text-align: center; padding: 48px 20px; color: var(--text-muted);">
        <i class="fa-solid fa-user-slash" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 12px; display: block;"></i>
        <h4 style="font-size: 1.15rem; color: var(--dark); margin-bottom: 6px;">No Active Teachers Found</h4>
        <p style="font-size: 0.9rem; max-width: 480px; margin: 0 auto;">
            There are currently no active teachers registered in the system.
        </p>
    </div>
<?php else: ?>

    <form method="POST" action="<?= BASE_URL; ?>/teacher_attendance/mark.php<?= $targetTeacherId ? '?teacher_id=' . $targetTeacherId : ''; ?>" id="teacherAttendanceForm">
        <input type="hidden" name="attendance_date" value="<?= e($selectedDate); ?>">

        <!-- Bulk Action Bar -->
        <div class="att-quick-bar">
            <div>
                <strong style="color: var(--dark); font-size: 0.95rem; display: block;">
                    Faculty Roster &mdash; <?= count($teachers); ?> Active Teacher<?= count($teachers) > 1 ? 's' : ''; ?>
                </strong>
                <span style="font-size: 0.8rem; color: var(--text-muted);">
                    Date: <strong><?= date('l, F j, Y', strtotime($selectedDate)); ?></strong>
                </span>
            </div>

            <!-- Quick Bulk Buttons -->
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
                        style="font-weight: 600; padding: 6px 12px;" title="Reset to page load state">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </button>
            </div>
        </div>

        <!-- Teacher Roster Table -->
        <div class="att-table-wrapper" style="margin-bottom: 24px;">
            <table class="att-table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">#</th>
                        <th style="min-width: 260px;">Teacher Details</th>
                        <th style="min-width: 330px; text-align: center;">Attendance Status</th>
                        <th style="min-width: 130px;">Check-In Time</th>
                        <th style="min-width: 220px;">Notes / Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teachers as $idx => $t): ?>
                        <?php
                        $tid = (int)$t['id'];
                        $currentStatus = $t['existing_status'] ?? 'Present';
                        $currentTime = !empty($t['existing_time']) ? date('H:i', strtotime($t['existing_time'])) : ($selectedDate === date('Y-m-d') ? '08:00' : '');
                        $currentNotes = $t['existing_notes'] ?? '';

                        $avatarUrl = get_teacher_avatar($t['teacher_photo']);
                        $initial = !empty($t['teacher_name']) ? strtoupper($t['teacher_name'][0]) : 'T';
                        ?>
                        <tr data-teacher-id="<?= $tid; ?>">
                            <!-- Serial Number -->
                            <td style="text-align: center; font-weight: 700; color: var(--text-muted);">
                                <?= $idx + 1; ?>
                            </td>

                            <!-- Teacher Info -->
                            <td class="td-student-info">
                                <div style="display: flex; align-items: center; gap: 12px;">
                                    <div style="width: 44px; height: 44px; border-radius: 50%; overflow: hidden; background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%); display: flex; align-items: center; justify-content: center; flex-shrink: 0; border: 1.5px solid #c7d2fe;">
                                        <?php if ($avatarUrl): ?>
                                            <img src="<?= $avatarUrl; ?>" alt="<?= e($t['teacher_name']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                        <?php else: ?>
                                            <span style="font-weight: 800; font-size: 1.05rem; color: var(--primary);"><?= $initial; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <strong style="color: var(--dark); font-size: 0.95rem; display: block;">
                                            <?= e($t['teacher_name']); ?>
                                        </strong>
                                        <div style="font-size: 0.78rem; color: var(--text-muted); display: flex; align-items: center; gap: 8px; margin-top: 2px;">
                                            <span><strong><?= e($t['subject']); ?></strong></span>
                                            <span>&bull;</span>
                                            <span>ID: #<?= $tid; ?></span>
                                            <span>&bull;</span>
                                            <span><?= e($t['phone'] ?: 'No Phone'); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- 4-State Segmented Pills -->
                            <td class="td-status" style="text-align: center;">
                                <div class="att-status-group">
                                    <!-- Present -->
                                    <label class="att-pill-label pill-present">
                                        <input type="radio" 
                                               name="attendance[<?= $tid; ?>][status]" 
                                               value="Present" 
                                               class="status-radio radio-present"
                                               <?= ($currentStatus === 'Present') ? 'checked' : ''; ?>>
                                        <span><i class="fa-solid fa-check"></i> Present</span>
                                    </label>

                                    <!-- Absent -->
                                    <label class="att-pill-label pill-absent">
                                        <input type="radio" 
                                               name="attendance[<?= $tid; ?>][status]" 
                                               value="Absent" 
                                               class="status-radio radio-absent"
                                               <?= ($currentStatus === 'Absent') ? 'checked' : ''; ?>>
                                        <span><i class="fa-solid fa-xmark"></i> Absent</span>
                                    </label>

                                    <!-- Late -->
                                    <label class="att-pill-label pill-late">
                                        <input type="radio" 
                                               name="attendance[<?= $tid; ?>][status]" 
                                               value="Late" 
                                               class="status-radio radio-late"
                                               <?= ($currentStatus === 'Late') ? 'checked' : ''; ?>>
                                        <span><i class="fa-solid fa-clock"></i> Late</span>
                                    </label>

                                    <!-- Leave -->
                                    <label class="att-pill-label pill-leave">
                                        <input type="radio" 
                                               name="attendance[<?= $tid; ?>][status]" 
                                               value="Leave" 
                                               class="status-radio radio-leave"
                                               <?= ($currentStatus === 'Leave') ? 'checked' : ''; ?>>
                                        <span><i class="fa-solid fa-envelope"></i> Leave</span>
                                    </label>
                                </div>
                            </td>

                            <!-- Check-in Time -->
                            <td>
                                <input type="time" 
                                       name="attendance[<?= $tid; ?>][check_in_time]" 
                                       class="form-control checkin-time-input" 
                                       value="<?= e($currentTime); ?>" 
                                       style="height: 38px; font-size: 0.85rem; font-weight: 600;">
                            </td>

                            <!-- Notes / Remarks -->
                            <td>
                                <input type="text" 
                                       name="attendance[<?= $tid; ?>][notes]" 
                                       class="form-control" 
                                       placeholder="e.g. Traffic delay, sick leave..."
                                       value="<?= e($currentNotes); ?>"
                                       style="font-size: 0.85rem; height: 38px;">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- General Note & Submit Bar -->
        <div class="card" style="padding: 20px;">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
                <div style="flex: 1; min-width: 260px;">
                    <label class="form-label" for="general_notes" style="font-weight: 700; color: var(--dark); margin-bottom: 4px;">
                        <i class="fa-solid fa-comment-dots" style="color: var(--primary);"></i> General Faculty Attendance Note (Optional)
                    </label>
                    <input type="text" name="general_notes" id="general_notes" class="form-control" 
                           placeholder="e.g. Staff meeting at 08:30 AM, Rainy day schedule..." style="height: 42px;">
                    <p class="form-hint" style="margin-top: 4px; font-size: 0.78rem; color: var(--text-muted);">
                        Applied to teachers without individual remarks.
                    </p>
                </div>

                <div style="display: flex; gap: 10px; align-items: center;">
                    <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?>" class="btn btn-secondary" style="height: 46px; font-weight: 600;">
                        Cancel
                    </a>
                    <button type="submit" class="btn btn-primary" id="btnSubmitTeacherAttendance" style="height: 46px; font-weight: 700; padding: 0 24px;">
                        <i class="fa-solid fa-floppy-disk"></i> Save Teacher Attendance
                    </button>
                </div>
            </div>
        </div>
    </form>

<?php endif; ?>

<!-- Bulk Helpers Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnAllPresent = document.getElementById('btnMarkAllPresent');
    const btnAllAbsent = document.getElementById('btnMarkAllAbsent');
    const btnReset = document.getElementById('btnResetAttendance');
    const form = document.getElementById('teacherAttendanceForm');

    // 1. Mark All Present
    if (btnAllPresent) {
        btnAllPresent.addEventListener('click', function() {
            const presentRadios = document.querySelectorAll('.radio-present');
            presentRadios.forEach(radio => {
                radio.checked = true;
            });
            // Auto fill 08:00 AM check-in
            document.querySelectorAll('.checkin-time-input').forEach(input => {
                if (!input.value) input.value = '08:00';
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
            // Clear check-in time on absent
            document.querySelectorAll('.checkin-time-input').forEach(input => {
                input.value = '';
            });
        });
    }

    // 3. Reset
    if (btnReset && form) {
        btnReset.addEventListener('click', function() {
            form.reset();
        });
    }

    // Prevent double form submission
    if (form) {
        form.addEventListener('submit', function() {
            const submitBtn = document.getElementById('btnSubmitTeacherAttendance');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Saving...';
            }
        });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
