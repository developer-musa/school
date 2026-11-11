<?php
/**
 * Timetable Management Module - Create & Edit Timetable Period
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

require_admin();

$pageTitle = 'Create Timetable Period';
$activePage = 'timetable_create';

// Check if Edit Mode
$editId = (int)($_GET['edit_id'] ?? 0);
$isEdit = false;
$existingPeriod = null;

if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM timetable WHERE id = ?");
    $stmt->execute([$editId]);
    $existingPeriod = $stmt->fetch();
    if ($existingPeriod) {
        $isEdit = true;
        $pageTitle = 'Edit Timetable Period';
    } else {
        set_flash('danger', 'Requested timetable period not found.');
        header('Location: ' . BASE_URL . '/timetable/manage.php');
        exit;
    }
}

// Fetch master data from existing tables
$classesList    = get_classes_list();
$sectionsList   = get_sections_list();
$schoolDays     = get_school_week_days($pdo);
$subjectsPool   = get_timetable_subjects($pdo);
$sessionsList   = get_timetable_academic_sessions($pdo);
$teachersList   = $pdo->query("SELECT id, teacher_name, subject FROM teachers WHERE status = 'Active' ORDER BY teacher_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$currentSessionDefault = get_setting('academic_session', '2024-2025');

// Initial Form Data
$formData = [
    'academic_session' => $isEdit ? $existingPeriod['academic_session'] : ($_GET['session'] ?? $currentSessionDefault),
    'class'            => $isEdit ? $existingPeriod['class'] : ($_GET['class'] ?? ($classesList[0] ?? 'Class 1')),
    'section'          => $isEdit ? $existingPeriod['section'] : ($_GET['section'] ?? ($sectionsList[0] ?? 'A')),
    'day_of_week'      => $isEdit ? $existingPeriod['day_of_week'] : ($_GET['day'] ?? ($schoolDays[0] ?? 'Monday')),
    'period_number'    => $isEdit ? (int)$existingPeriod['period_number'] : (int)($_GET['period'] ?? 1),
    'period_name'      => $isEdit ? $existingPeriod['period_name'] : 'Period 1',
    'is_break'         => $isEdit ? (int)$existingPeriod['is_break'] : 0,
    'start_time'       => $isEdit ? substr($existingPeriod['start_time'], 0, 5) : '08:00',
    'end_time'         => $isEdit ? substr($existingPeriod['end_time'], 0, 5) : '08:45',
    'subject'          => $isEdit ? $existingPeriod['subject'] : '',
    'teacher_id'       => $isEdit ? $existingPeriod['teacher_id'] : '',
    'room_number'      => $isEdit ? $existingPeriod['room_number'] : '',
];

$errors = [];

// Handle AJAX Conflict Check for Whole Week
$action = trim($_POST['timetable_action'] ?? $_POST['action'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'check_whole_week') {
    // Clear any output buffer so notices/warnings never corrupt JSON
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');

    try {
        $rawClass = trim($_POST['class'] ?? $_POST['class_id'] ?? '');
        if (is_numeric($rawClass) && (int)$rawClass > 0) {
            $cStmt = $pdo->prepare("SELECT class_name FROM classes WHERE id = ?");
            $cStmt->execute([(int)$rawClass]);
            $resClass = $cStmt->fetchColumn();
            if ($resClass) $rawClass = $resClass;
        }

        $rawSection = trim($_POST['section'] ?? $_POST['section_id'] ?? '');
        if (is_numeric($rawSection) && (int)$rawSection > 0) {
            $sStmt = $pdo->prepare("SELECT section_name FROM sections WHERE id = ?");
            $sStmt->execute([(int)$rawSection]);
            $resSec = $sStmt->fetchColumn();
            if ($resSec) $rawSection = $resSec;
        }

        $rawSubject = trim($_POST['subject'] ?? $_POST['subject_id'] ?? '');
        $rawRoom = trim($_POST['room_number'] ?? $_POST['room_id'] ?? '');

        $checkData = [
            'academic_session' => trim($_POST['academic_session'] ?? ''),
            'class'            => $rawClass,
            'section'          => $rawSection,
            'period_number'    => (int)($_POST['period_number'] ?? 1),
            'period_name'      => trim($_POST['period_name'] ?? ''),
            'is_break'         => !empty($_POST['is_break']) ? 1 : 0,
            'start_time'       => trim($_POST['start_time'] ?? ''),
            'end_time'         => trim($_POST['end_time'] ?? ''),
            'subject'          => $rawSubject,
            'teacher_id'       => !empty($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : null,
            'room_number'      => $rawRoom,
        ];

        if (empty($checkData['period_name'])) {
            $checkData['period_name'] = $checkData['is_break'] ? 'Break / Recess' : 'Period ' . $checkData['period_number'];
        }
        if ($checkData['is_break'] && empty($checkData['subject'])) {
            $checkData['subject'] = 'Break / Recess';
        }

        $valErrors = [];
        if (empty($checkData['academic_session'])) $valErrors[] = 'Academic Session is required.';
        if (empty($checkData['class'])) $valErrors[] = 'Class selection is required.';
        if (empty($checkData['section'])) $valErrors[] = 'Section selection is required.';
        if ($checkData['period_number'] <= 0) $valErrors[] = 'Period number must be a positive integer.';
        if (empty($checkData['subject'])) $valErrors[] = 'Subject name is required.';
        if (empty($checkData['start_time']) || empty($checkData['end_time'])) {
            $valErrors[] = 'Both Start Time and End Time are required.';
        } elseif (strtotime("1970-01-01 " . $checkData['end_time']) <= strtotime("1970-01-01 " . $checkData['start_time'])) {
            $valErrors[] = 'End Time must be strictly after Start Time.';
        }

        if (!empty($valErrors)) {
            echo json_encode(['success' => false, 'errors' => $valErrors]);
            exit;
        }

        $teacherName = 'Unassigned';
        if (!empty($checkData['teacher_id'])) {
            $tStmt = $pdo->prepare("SELECT teacher_name FROM teachers WHERE id = ?");
            $tStmt->execute([$checkData['teacher_id']]);
            $tName = $tStmt->fetchColumn();
            if ($tName) $teacherName = $tName;
        } elseif ($checkData['is_break']) {
            $teacherName = 'None (Break)';
        }

        $weekResult = check_whole_week_conflicts($pdo, $checkData);
        echo json_encode([
            'success'        => true,
            'formData'       => $checkData,
            'teacher_name'   => $teacherName,
            'working_days'   => $weekResult['working_days'],
            'available_days' => $weekResult['available_days'],
            'conflicts'      => $weekResult['conflicts'],
            'has_conflicts'  => $weekResult['has_conflicts'],
            'all_conflicted' => $weekResult['all_conflicted'],
            'all_clear'      => $weekResult['all_clear'],
        ]);
        exit;
    } catch (Throwable $e) {
        error_log("Timetable weekly conflict error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error'   => 'Server-side conflict check failure: ' . $e->getMessage()
        ]);
        exit;
    }
}

// Handle Whole Week Assignment Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'assign_whole_week')) {
    $rawClass = trim($_POST['class'] ?? $_POST['class_id'] ?? '');
    if (is_numeric($rawClass) && (int)$rawClass > 0) {
        $cStmt = $pdo->prepare("SELECT class_name FROM classes WHERE id = ?");
        $cStmt->execute([(int)$rawClass]);
        $resClass = $cStmt->fetchColumn();
        if ($resClass) $rawClass = $resClass;
    }

    $rawSection = trim($_POST['section'] ?? $_POST['section_id'] ?? '');
    if (is_numeric($rawSection) && (int)$rawSection > 0) {
        $sStmt = $pdo->prepare("SELECT section_name FROM sections WHERE id = ?");
        $sStmt->execute([(int)$rawSection]);
        $resSec = $sStmt->fetchColumn();
        if ($resSec) $rawSection = $resSec;
    }

    $rawSubject = trim($_POST['subject'] ?? $_POST['subject_id'] ?? '');
    $rawRoom = trim($_POST['room_number'] ?? $_POST['room_id'] ?? '');

    $formData = [
        'academic_session' => trim($_POST['academic_session'] ?? ''),
        'class'            => $rawClass,
        'section'          => $rawSection,
        'day_of_week'      => trim($_POST['day_of_week'] ?? ''),
        'period_number'    => (int)($_POST['period_number'] ?? 1),
        'period_name'      => trim($_POST['period_name'] ?? ''),
        'is_break'         => !empty($_POST['is_break']) ? 1 : 0,
        'start_time'       => trim($_POST['start_time'] ?? ''),
        'end_time'         => trim($_POST['end_time'] ?? ''),
        'subject'          => $rawSubject,
        'teacher_id'       => !empty($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : null,
        'room_number'      => $rawRoom,
    ];

    if (empty($formData['period_name'])) {
        $formData['period_name'] = $formData['is_break'] ? 'Break / Recess' : 'Period ' . $formData['period_number'];
    }
    if ($formData['is_break'] && empty($formData['subject'])) {
        $formData['subject'] = 'Break / Recess';
    }

    $validSchoolDays = get_school_week_days($pdo);
    $targetDays = [];
    if (!empty($_POST['selected_days'])) {
        if (is_array($_POST['selected_days'])) {
            $targetDays = $_POST['selected_days'];
        } else {
            $decoded = json_decode($_POST['selected_days'], true);
            if (is_array($decoded)) {
                $targetDays = $decoded;
            }
        }
    } else {
        $targetDays = $validSchoolDays;
    }

    $targetDays = array_values(array_intersect($targetDays, $validSchoolDays));

    if (empty($targetDays)) {
        $errors[] = 'No valid working days selected to assign.';
    } else {
        $saveResult = save_whole_week_timetable($pdo, $formData, $targetDays);
        if ($saveResult['success']) {
            $assignedCount = $saveResult['assigned_count'];
            $totalWorkingDays = count($validSchoolDays);
            if ($assignedCount === $totalWorkingDays) {
                set_flash('success', "Subject '{$formData['subject']}' successfully assigned to the whole week (" . count($saveResult['assigned_days']) . " days: " . implode(', ', $saveResult['assigned_days']) . ").");
            } else {
                set_flash('success', "Subject '{$formData['subject']}' successfully assigned to {$assignedCount} available days (" . implode(', ', $saveResult['assigned_days']) . ").");
            }

            header('Location: ' . BASE_URL . '/timetable/class_timetable.php?class=' . urlencode($formData['class']) . '&section=' . urlencode($formData['section']) . '&session=' . urlencode($formData['academic_session']));
            exit;
        } else {
            $errors = array_merge($errors, $saveResult['errors']);
        }
    }
}

// Handle Standard Single-Day Form Submission (Add or Update)
else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'academic_session' => trim($_POST['academic_session'] ?? ''),
        'class'            => trim($_POST['class'] ?? ''),
        'section'          => trim($_POST['section'] ?? ''),
        'day_of_week'      => trim($_POST['day_of_week'] ?? ''),
        'period_number'    => (int)($_POST['period_number'] ?? 1),
        'period_name'      => trim($_POST['period_name'] ?? ''),
        'is_break'         => !empty($_POST['is_break']) ? 1 : 0,
        'start_time'       => trim($_POST['start_time'] ?? ''),
        'end_time'         => trim($_POST['end_time'] ?? ''),
        'subject'          => trim($_POST['subject'] ?? ''),
        'teacher_id'       => !empty($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : null,
        'room_number'      => trim($_POST['room_number'] ?? ''),
    ];

    // Auto default period name if empty
    if (empty($formData['period_name'])) {
        $formData['period_name'] = $formData['is_break'] ? 'Break / Recess' : 'Period ' . $formData['period_number'];
    }

    // Auto default subject if break
    if ($formData['is_break'] && empty($formData['subject'])) {
        $formData['subject'] = 'Break / Recess';
    }

    // Basic required validations
    if (empty($formData['academic_session'])) {
        $errors[] = 'Academic Session is required.';
    }
    if (empty($formData['class'])) {
        $errors[] = 'Class selection is required.';
    }
    if (empty($formData['section'])) {
        $errors[] = 'Section selection is required.';
    }
    if (empty($formData['day_of_week'])) {
        $errors[] = 'Day of the week is required.';
    }
    if ($formData['period_number'] <= 0) {
        $errors[] = 'Period number must be a positive integer (e.g. 1, 2, 3...).';
    }
    if (empty($formData['subject'])) {
        $errors[] = 'Subject name is required.';
    }

    // If not break, teacher assignment is recommended
    if (!$formData['is_break'] && empty($formData['teacher_id'])) {
        // Teacher can be optional in some schools, but let's encourage it or keep it optional without breaking.
    }

    // Execute Strict Conflict Prevention Engine (Server-Side)
    if (empty($errors)) {
        $conflictErrors = check_timetable_conflicts($pdo, $formData, $isEdit ? $editId : null);
        if (!empty($conflictErrors)) {
            $errors = array_merge($errors, $conflictErrors);
        }
    }

    // If no errors, persist to database
    if (empty($errors)) {
        try {
            $startTimeFormatted = date('H:i:s', strtotime($formData['start_time']));
            $endTimeFormatted   = date('H:i:s', strtotime($formData['end_time']));

            if ($isEdit) {
                $upStmt = $pdo->prepare("
                    UPDATE timetable 
                    SET academic_session = :academic_session,
                        class = :class,
                        section = :section,
                        day_of_week = :day_of_week,
                        period_number = :period_number,
                        period_name = :period_name,
                        is_break = :is_break,
                        start_time = :start_time,
                        end_time = :end_time,
                        subject = :subject,
                        teacher_id = :teacher_id,
                        room_number = :room_number
                    WHERE id = :id
                ");
                $upStmt->execute([
                    ':academic_session' => $formData['academic_session'],
                    ':class'            => $formData['class'],
                    ':section'          => $formData['section'],
                    ':day_of_week'      => $formData['day_of_week'],
                    ':period_number'    => $formData['period_number'],
                    ':period_name'      => $formData['period_name'],
                    ':is_break'         => $formData['is_break'],
                    ':start_time'       => $startTimeFormatted,
                    ':end_time'         => $endTimeFormatted,
                    ':subject'          => $formData['subject'],
                    ':teacher_id'       => $formData['teacher_id'],
                    ':room_number'      => !empty($formData['room_number']) ? $formData['room_number'] : null,
                    ':id'               => $editId
                ]);

                set_flash('success', "Timetable period #{$formData['period_number']} ({$formData['subject']}) for {$formData['class']} ({$formData['section']}) updated successfully.");
                header('Location: ' . BASE_URL . '/timetable/manage.php?class=' . urlencode($formData['class']) . '&section=' . urlencode($formData['section']) . '&day=' . urlencode($formData['day_of_week']));
                exit;

            } else {
                $insStmt = $pdo->prepare("
                    INSERT INTO timetable (
                        academic_session, class, section, day_of_week, 
                        period_number, period_name, is_break, start_time, 
                        end_time, subject, teacher_id, room_number
                    ) VALUES (
                        :academic_session, :class, :section, :day_of_week, 
                        :period_number, :period_name, :is_break, :start_time, 
                        :end_time, :subject, :teacher_id, :room_number
                    )
                ");
                $insStmt->execute([
                    ':academic_session' => $formData['academic_session'],
                    ':class'            => $formData['class'],
                    ':section'          => $formData['section'],
                    ':day_of_week'      => $formData['day_of_week'],
                    ':period_number'    => $formData['period_number'],
                    ':period_name'      => $formData['period_name'],
                    ':is_break'         => $formData['is_break'],
                    ':start_time'       => $startTimeFormatted,
                    ':end_time'         => $endTimeFormatted,
                    ':subject'          => $formData['subject'],
                    ':teacher_id'       => $formData['teacher_id'],
                    ':room_number'      => !empty($formData['room_number']) ? $formData['room_number'] : null,
                ]);

                set_flash('success', "Period #{$formData['period_number']} ({$formData['subject']}) scheduled successfully for {$formData['class']} ({$formData['section']}) on {$formData['day_of_week']}.");
                
                // Allow chaining next period or redirect
                if (isset($_POST['save_and_add_next'])) {
                    $nextPeriodNum = $formData['period_number'] + 1;
                    $nextStartTime = $formData['end_time'];
                    // Default next end time +45 mins
                    $nextEndTimestamp = strtotime($formData['end_time']) + (45 * 60);
                    $nextEndTime = date('H:i', $nextEndTimestamp);

                    header('Location: ' . BASE_URL . '/timetable/create.php?' . http_build_query([
                        'session' => $formData['academic_session'],
                        'class'   => $formData['class'],
                        'section' => $formData['section'],
                        'day'     => $formData['day_of_week'],
                        'period'  => $nextPeriodNum
                    ]));
                    exit;
                }

                header('Location: ' . BASE_URL . '/timetable/manage.php?class=' . urlencode($formData['class']) . '&section=' . urlencode($formData['section']) . '&day=' . urlencode($formData['day_of_week']));
                exit;
            }
        } catch (PDOException $e) {
            $errors[] = 'Database save error: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Form Header Card -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid <?= $isEdit ? 'fa-pen-to-square' : 'fa-calendar-plus'; ?>" style="color: var(--primary);"></i>
                <span><?= $isEdit ? 'Edit Timetable Period' : 'Create Timetable Period'; ?></span>
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.88rem;">
                <?= $isEdit ? 'Modify scheduled period details with automated clash prevention.' : 'Add a new subject, teacher, and room allocation to the weekly academic routine.'; ?>
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/timetable/manage.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Manage Timetables
            </a>
            <a href="<?= BASE_URL; ?>/timetable/class_timetable.php" class="btn btn-info">
                <i class="fa-solid fa-table"></i> Class View
            </a>
        </div>
    </div>
</div>

<!-- Conflict / Validation Alert Box -->
<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert" style="margin-bottom: 24px;">
        <i class="fa-solid fa-triangle-exclamation alert-icon" style="font-size: 1.25rem;"></i>
        <div class="alert-text">
            <strong>Conflict Prevention &amp; Validation Errors:</strong>
            <ul style="margin: 6px 0 0; padding-left: 20px;">
                <?php foreach ($errors as $err): ?>
                    <li style="margin-bottom: 4px;"><?= $err; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<!-- Main Form Card -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-clock-rotate-left"></i> Period Details &amp; Assignments
        </div>
        <span class="badge badge-primary"><i class="fa-solid fa-shield-halved"></i> Live Conflict Detection</span>
    </div>

    <form method="POST" action="<?= $isEdit ? BASE_URL . '/timetable/create.php?edit_id=' . $editId : BASE_URL . '/timetable/create.php'; ?>" id="timetableForm" style="padding: 24px;">
        <input type="hidden" name="timetable_action" id="formActionInput" value="">
        <input type="hidden" name="selected_days" id="formSelectedDaysInput" value="">
        
        <!-- Period Type & Break Option -->
        <div style="background: #f8fafc; border: 1px solid var(--border-light); border-radius: 8px; padding: 14px 18px; margin-bottom: 24px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <input type="checkbox" name="is_break" id="is_break" value="1" <?= $formData['is_break'] ? 'checked' : ''; ?> style="width: 18px; height: 18px; accent-color: var(--primary); cursor: pointer;">
                <label for="is_break" style="font-weight: 700; color: var(--dark); cursor: pointer; margin: 0; font-size: 0.95rem;">
                    Mark this period as a Break / Recess / Lunch Period
                </label>
            </div>
            <span style="font-size: 0.82rem; color: var(--text-muted);">
                <i class="fa-solid fa-info-circle"></i> Break periods bypass teacher conflict rules.
            </span>
        </div>

        <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 24px;">
            
            <!-- 1. Academic Session -->
            <div class="form-group">
                <label class="form-label" for="academic_session">Academic Session <span class="required">*</span></label>
                <select name="academic_session" id="academic_session" class="form-control" required>
                    <?php foreach ($sessionsList as $sess): ?>
                        <option value="<?= e($sess); ?>" <?= ($formData['academic_session'] === $sess) ? 'selected' : ''; ?>>
                            <?= e($sess); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="form-hint">Selected academic school year.</p>
            </div>

            <!-- 2. Class -->
            <div class="form-group">
                <label class="form-label" for="class">Class <span class="required">*</span></label>
                <select name="class" id="class" class="form-control" required>
                    <option value="">-- Select Class --</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($formData['class'] === $c) ? 'selected' : ''; ?>>
                            <?= e($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="form-hint">Loaded from existing classes.</p>
            </div>

            <!-- 3. Section -->
            <div class="form-group">
                <label class="form-label" for="section">Section <span class="required">*</span></label>
                <select name="section" id="section" class="form-control" required>
                    <option value="">-- Select Section --</option>
                    <?php foreach ($sectionsList as $s): ?>
                        <option value="<?= e($s); ?>" <?= ($formData['section'] === $s) ? 'selected' : ''; ?>>
                            Section <?= e($s); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="form-hint">Loaded from existing sections.</p>
            </div>

            <!-- 4. Day of the Week -->
            <div class="form-group">
                <label class="form-label" for="day_of_week">Day of the Week <span class="required">*</span></label>
                <select name="day_of_week" id="day_of_week" class="form-control" required>
                    <?php foreach ($schoolDays as $day): ?>
                        <option value="<?= e($day); ?>" <?= ($formData['day_of_week'] === $day) ? 'selected' : ''; ?>>
                            <?= e($day); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="form-hint">Configurable school days.</p>
            </div>

            <!-- 5. Period Number -->
            <div class="form-group">
                <label class="form-label" for="period_number">Period Number <span class="required">*</span></label>
                <input type="number" name="period_number" id="period_number" class="form-control" 
                       value="<?= (int)$formData['period_number']; ?>" min="1" max="20" required>
                <p class="form-hint">Sequential slot number (e.g. 1, 2, 3...).</p>
            </div>

            <!-- 6. Period Label / Name (Optional custom name) -->
            <div class="form-group">
                <label class="form-label" for="period_name">Period Label</label>
                <input type="text" name="period_name" id="period_name" class="form-control" 
                       value="<?= e($formData['period_name']); ?>" placeholder="e.g. Period 1, Assembly, Recess">
                <p class="form-hint">Display name on routine chart.</p>
            </div>

            <!-- 7. Start Time -->
            <div class="form-group">
                <label class="form-label" for="start_time">Start Time <span class="required">*</span></label>
                <input type="time" name="start_time" id="start_time" class="form-control" 
                       value="<?= e($formData['start_time']); ?>" required>
                <p class="form-hint">Slot commencement time.</p>
            </div>

            <!-- 8. End Time -->
            <div class="form-group">
                <label class="form-label" for="end_time">End Time <span class="required">*</span></label>
                <input type="time" name="end_time" id="end_time" class="form-control" 
                       value="<?= e($formData['end_time']); ?>" required>
                <p class="form-hint">Must be after Start Time.</p>
            </div>

            <!-- 9. Subject -->
            <div class="form-group">
                <label class="form-label" for="subject">Subject <span class="required">*</span></label>
                <input type="text" name="subject" id="subject" class="form-control" list="subjectsDatalist" 
                       value="<?= e($formData['subject']); ?>" placeholder="Select or type subject" required>
                <datalist id="subjectsDatalist">
                    <?php foreach ($subjectsPool as $subj): ?>
                        <option value="<?= e($subj); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <p class="form-hint">Curriculum subject name.</p>
            </div>

            <!-- 10. Teacher -->
            <div class="form-group" id="teacherGroup">
                <label class="form-label" for="teacher_id">Assigned Teacher</label>
                <select name="teacher_id" id="teacher_id" class="form-control">
                    <option value="">-- No Teacher / Unassigned --</option>
                    <?php foreach ($teachersList as $t): ?>
                        <option value="<?= (int)$t['id']; ?>" <?= ((int)$formData['teacher_id'] === (int)$t['id']) ? 'selected' : ''; ?>>
                            <?= e($t['teacher_name']); ?> (<?= e($t['subject'] ?: 'Faculty'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="form-hint">Checked against schedule clashes.</p>
            </div>

            <!-- 11. Room Number -->
            <div class="form-group">
                <label class="form-label" for="room_number">Room / Hall / Lab Number</label>
                <input type="text" name="room_number" id="room_number" class="form-control" 
                       value="<?= e($formData['room_number']); ?>" placeholder="e.g. Room 101, Science Lab, Hall B">
                <p class="form-hint">Optional. Checked against room clashes.</p>
            </div>

        </div>

        <!-- Form Actions -->
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; padding-top: 20px; border-top: 1px solid var(--border-light);">
            <a href="<?= BASE_URL; ?>/timetable/manage.php" class="btn btn-secondary">
                <i class="fa-solid fa-xmark"></i> Cancel
            </a>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <?php if (!$isEdit): ?>
                    <button type="submit" name="save_and_add_next" value="1" class="btn btn-info">
                        <i class="fa-solid fa-forward-step"></i> Save &amp; Add Next Period
                    </button>
                    <button type="button" id="btnAssignWholeWeek" class="btn btn-success" style="font-weight: 700;">
                        <i class="fa-solid fa-calendar-week"></i> Assign to Whole Week
                    </button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid <?= $isEdit ? 'fa-floppy-disk' : 'fa-check'; ?>"></i> <?= $isEdit ? 'Update Period' : 'Save Timetable Period'; ?>
                </button>
            </div>
        </div>

    </form>
</div>

<!-- Assign to Whole Week Confirmation & Conflict Modal -->
<div class="modal-overlay" id="wholeWeekModal" role="dialog" aria-modal="true" style="display: none; z-index: 1050;">
    <div class="modal-box" style="max-width: 620px; width: 90%; text-align: left; max-height: 90vh; display: flex; flex-direction: column;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-light); padding-bottom: 12px;">
            <h3 class="modal-title" id="wholeWeekModalTitle" style="margin: 0; font-size: 1.15rem; color: var(--dark); display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-calendar-week" style="color: var(--primary);"></i>
                <span>Assign to Whole Week</span>
            </h3>
            <button type="button" class="btn btn-sm btn-secondary" onclick="closeWholeWeekModal()" style="padding: 3px 8px;">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div id="wholeWeekModalBody" style="overflow-y: auto; padding-right: 4px; font-size: 0.9rem;">
            <!-- Injected via JavaScript -->
        </div>

        <div class="modal-actions" id="wholeWeekModalActions" style="margin-top: 18px; border-top: 1px solid var(--border-light); padding-top: 14px; display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
            <!-- Injected via JavaScript -->
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const isBreakCheckbox = document.getElementById('is_break');
    const teacherGroup = document.getElementById('teacherGroup');
    const teacherSelect = document.getElementById('teacher_id');
    const subjectInput = document.getElementById('subject');
    const periodNameInput = document.getElementById('period_name');
    const periodNumInput = document.getElementById('period_number');
    const startTimeInput = document.getElementById('start_time');
    const endTimeInput = document.getElementById('end_time');
    const form = document.getElementById('timetableForm');
    const btnWholeWeek = document.getElementById('btnAssignWholeWeek');

    function syncBreakState() {
        if (isBreakCheckbox.checked) {
            if (teacherSelect) {
                teacherSelect.value = '';
                teacherSelect.disabled = true;
            }
            if (!subjectInput.value.trim() || subjectInput.value === 'Period ' + periodNumInput.value) {
                subjectInput.value = 'Break / Recess';
            }
            if (!periodNameInput.value.trim() || periodNameInput.value === 'Period ' + periodNumInput.value) {
                periodNameInput.value = 'Break / Recess';
            }
        } else {
            if (teacherSelect) {
                teacherSelect.disabled = false;
            }
            if (subjectInput.value === 'Break / Recess') {
                subjectInput.value = '';
            }
            if (periodNameInput.value === 'Break / Recess') {
                periodNameInput.value = 'Period ' + periodNumInput.value;
            }
        }
    }

    if (isBreakCheckbox) {
        isBreakCheckbox.addEventListener('change', syncBreakState);
        syncBreakState();
    }

    if (periodNumInput && periodNameInput) {
        periodNumInput.addEventListener('input', () => {
            if (!isBreakCheckbox.checked && (!periodNameInput.value.trim() || periodNameInput.value.startsWith('Period '))) {
                periodNameInput.value = 'Period ' + periodNumInput.value;
            }
        });
    }

    // Client-side instant time check
    form.addEventListener('submit', (e) => {
        const start = startTimeInput.value;
        const end = endTimeInput.value;
        if (start && end && start >= end) {
            e.preventDefault();
            alert('Invalid Time: End Time (' + end + ') must be strictly after Start Time (' + start + ').');
            endTimeInput.focus();
        }
    });

    // Whole Week Assignment Logic
    let currentWeekData = null;

    function format12HrTime(timeStr) {
        if (!timeStr) return '-';
        const parts = timeStr.split(':');
        let h = parseInt(parts[0], 10);
        const m = parts[1] || '00';
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        return (h < 10 ? '0' + h : h) + ':' + m + ' ' + ampm;
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    window.closeWholeWeekModal = function() {
        const modal = document.getElementById('wholeWeekModal');
        if (modal) modal.style.display = 'none';
    };

    window.submitWholeWeekAssignment = function(isAllDays) {
        if (!currentWeekData) return;
        const actionInput = document.getElementById('formActionInput');
        const daysInput = document.getElementById('formSelectedDaysInput');
        const confirmBtn = document.getElementById('btnModalConfirmAssign');

        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving Weekly Assignments...';
        }

        const daysToAssign = isAllDays ? currentWeekData.working_days : currentWeekData.available_days;

        actionInput.value = 'assign_whole_week';
        daysInput.value = JSON.stringify(daysToAssign);

        form.submit();
    };

    function renderWholeWeekModal(data) {
        const modal = document.getElementById('wholeWeekModal');
        const modalTitle = document.getElementById('wholeWeekModalTitle');
        const modalBody = document.getElementById('wholeWeekModalBody');
        const modalActions = document.getElementById('wholeWeekModalActions');

        const f = data.formData;
        const timeFormatted = format12HrTime(f.start_time) + ' - ' + format12HrTime(f.end_time);

        const summaryCardHtml = `
            <div style="background: #f8fafc; border: 1px solid var(--border-light); border-radius: 8px; padding: 12px 16px; margin-bottom: 16px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; font-size: 0.88rem;">
                    <div>
                        <span style="color: var(--text-muted); font-size: 0.78rem; display: block;">Subject</span>
                        <strong style="color: var(--primary); font-size: 0.95rem;">${escapeHtml(f.subject)}</strong>
                    </div>
                    <div>
                        <span style="color: var(--text-muted); font-size: 0.78rem; display: block;">Class & Section</span>
                        <strong style="color: var(--dark);">${escapeHtml(f.class)} (${escapeHtml(f.section)})</strong>
                    </div>
                    <div>
                        <span style="color: var(--text-muted); font-size: 0.78rem; display: block;">Period & Time</span>
                        <strong style="color: var(--dark);">${escapeHtml(f.period_name)} (${timeFormatted})</strong>
                    </div>
                    <div>
                        <span style="color: var(--text-muted); font-size: 0.78rem; display: block;">Teacher</span>
                        <strong style="color: var(--dark);">${escapeHtml(data.teacher_name)}</strong>
                    </div>
                    ${f.room_number ? `
                    <div>
                        <span style="color: var(--text-muted); font-size: 0.78rem; display: block;">Room</span>
                        <strong style="color: var(--dark);">${escapeHtml(f.room_number)}</strong>
                    </div>` : ''}
                </div>
            </div>
        `;

        if (data.all_clear) {
            modalTitle.innerHTML = `<i class="fa-solid fa-circle-check" style="color: var(--success, #16a34a);"></i> <span>Confirm Whole Week Assignment</span>`;
            
            const dayBadges = data.working_days.map(d => `<span class="badge" style="background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; padding: 6px 12px; font-size: 0.82rem; font-weight: 700; margin: 2px;"><i class="fa-solid fa-check"></i> ${escapeHtml(d)}</span>`).join(' ');

            modalBody.innerHTML = `
                ${summaryCardHtml}
                <div class="alert alert-success" style="margin-bottom: 14px; background: #f0fdf4; border-color: #bbf7d0; color: #166534; padding: 12px 16px; border-radius: 6px;">
                    <div style="font-weight: 700; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-calendar-check" style="font-size: 1.1rem;"></i> All Working Days Available
                    </div>
                    <div style="font-size: 0.85rem;">
                        No schedule clashes found across all <strong>${data.working_days.length} school days</strong>. The selected subject and timetable period will be assigned to:
                    </div>
                </div>
                <div style="margin-bottom: 16px; display: flex; flex-wrap: wrap; gap: 6px;">
                    ${dayBadges}
                </div>
                <p style="margin: 0; color: var(--text-muted); font-size: 0.85rem;">
                    Click <strong>Confirm &amp; Assign to Whole Week</strong> to save all daily assignments to the database.
                </p>
            `;

            modalActions.innerHTML = `
                <button type="button" class="btn btn-secondary" onclick="closeWholeWeekModal()">
                    <i class="fa-solid fa-xmark"></i> Cancel
                </button>
                <button type="button" class="btn btn-success" id="btnModalConfirmAssign" onclick="submitWholeWeekAssignment(true)" style="font-weight: 700;">
                    <i class="fa-solid fa-calendar-check"></i> Confirm &amp; Assign to Whole Week
                </button>
            `;
        } else if (!data.all_conflicted && data.has_conflicts) {
            modalTitle.innerHTML = `<i class="fa-solid fa-triangle-exclamation" style="color: #d97706;"></i> <span>Schedule Conflicts on Some Days</span>`;

            const availBadges = data.available_days.map(d => `<span class="badge" style="background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; padding: 5px 10px; font-size: 0.82rem; font-weight: 700; margin: 2px;"><i class="fa-solid fa-check"></i> ${escapeHtml(d)}</span>`).join(' ');

            let conflictListHtml = '';
            for (const [day, reasons] of Object.entries(data.conflicts)) {
                conflictListHtml += `
                    <div style="background: #fff; border: 1px solid #fecaca; border-radius: 6px; padding: 10px 12px; margin-bottom: 8px;">
                        <strong style="color: #b91c1c; font-size: 0.88rem; display: flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-circle-xmark"></i> ${escapeHtml(day)}
                        </strong>
                        <ul style="margin: 6px 0 0; padding-left: 18px; font-size: 0.82rem; color: #7f1d1d;">
                            ${reasons.map(r => `<li style="margin-bottom: 2px;">${r}</li>`).join('')}
                        </ul>
                    </div>
                `;
            }

            modalBody.innerHTML = `
                ${summaryCardHtml}
                <div class="alert alert-warning" style="margin-bottom: 14px; background: #fffbeb; border-color: #fde68a; color: #92400e; padding: 12px 16px; border-radius: 6px;">
                    <div style="font-weight: 700; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-triangle-exclamation"></i> Schedule Clashes Detected
                    </div>
                    <div style="font-size: 0.85rem;">
                        <strong>${data.available_days.length}</strong> of <strong>${data.working_days.length}</strong> working days are free. <strong>${Object.keys(data.conflicts).length}</strong> days have conflicting assignments.
                    </div>
                </div>

                <!-- Available Days Section -->
                <div style="margin-bottom: 16px;">
                    <label style="font-weight: 700; color: #15803d; font-size: 0.85rem; display: block; margin-bottom: 6px;">
                        <i class="fa-solid fa-circle-check"></i> Available Days (Can Be Assigned):
                    </label>
                    <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                        ${availBadges}
                    </div>
                </div>

                <!-- Conflicting Days Section -->
                <div style="margin-bottom: 16px;">
                    <label style="font-weight: 700; color: #b91c1c; font-size: 0.85rem; display: block; margin-bottom: 6px;">
                        <i class="fa-solid fa-ban"></i> Conflicting Days &amp; Reasons:
                    </label>
                    <div style="max-height: 200px; overflow-y: auto;">
                        ${conflictListHtml}
                    </div>
                </div>

                <p style="margin: 0; color: var(--text-muted); font-size: 0.85rem;">
                    You can assign <strong>only the ${data.available_days.length} available days</strong>, or cancel this operation to revise the period.
                </p>
            `;

            modalActions.innerHTML = `
                <button type="button" class="btn btn-secondary" onclick="closeWholeWeekModal()">
                    <i class="fa-solid fa-xmark"></i> Cancel
                </button>
                <button type="button" class="btn btn-warning" id="btnModalConfirmAssign" onclick="submitWholeWeekAssignment(false)" style="font-weight: 700; color: #000;">
                    <i class="fa-solid fa-calendar-check"></i> Assign Available Days Only (${data.available_days.length} Days)
                </button>
            `;
        } else {
            modalTitle.innerHTML = `<i class="fa-solid fa-circle-xmark" style="color: #dc2626;"></i> <span>Cannot Assign to Whole Week</span>`;

            let conflictListHtml = '';
            for (const [day, reasons] of Object.entries(data.conflicts)) {
                conflictListHtml += `
                    <div style="background: #fff; border: 1px solid #fecaca; border-radius: 6px; padding: 10px 12px; margin-bottom: 8px;">
                        <strong style="color: #b91c1c; font-size: 0.88rem; display: flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-circle-xmark"></i> ${escapeHtml(day)}
                        </strong>
                        <ul style="margin: 6px 0 0; padding-left: 18px; font-size: 0.82rem; color: #7f1d1d;">
                            ${reasons.map(r => `<li style="margin-bottom: 2px;">${r}</li>`).join('')}
                        </ul>
                    </div>
                `;
            }

            modalBody.innerHTML = `
                ${summaryCardHtml}
                <div class="alert alert-danger" style="margin-bottom: 14px; background: #fef2f2; border-color: #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 6px;">
                    <div style="font-weight: 700; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-ban"></i> All Working Days Have Conflicts
                    </div>
                    <div style="font-size: 0.85rem;">
                        Every working day in this week already has an overlapping class, teacher, or room conflict. None of the days can be assigned.
                    </div>
                </div>
                <div style="max-height: 240px; overflow-y: auto;">
                    ${conflictListHtml}
                </div>
            `;

            modalActions.innerHTML = `
                <button type="button" class="btn btn-secondary" onclick="closeWholeWeekModal()">
                    Close
                </button>
            `;
        }

        modal.style.display = 'flex';
    }

    if (btnWholeWeek) {
        btnWholeWeek.addEventListener('click', () => {
            const start = startTimeInput.value;
            const end = endTimeInput.value;

            // HTML5 Form Validation
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            if (start && end && start >= end) {
                alert('Invalid Time: End Time (' + end + ') must be strictly after Start Time (' + start + ').');
                endTimeInput.focus();
                return;
            }

            const targetUrl = (typeof form.getAttribute === 'function' ? form.getAttribute('action') : null) || window.location.pathname;

            const formData = new FormData(form);
            formData.set('timetable_action', 'check_whole_week');
            formData.set('action', 'check_whole_week');

            const origHtml = btnWholeWeek.innerHTML;
            btnWholeWeek.disabled = true;
            btnWholeWeek.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Checking Conflicts...';

            fetch(targetUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: formData
            })
            .then(async (res) => {
                const text = await res.text();
                let data = null;
                try {
                    data = JSON.parse(text);
                } catch (parseErr) {
                    throw new Error(`Server returned unexpected response (HTTP ${res.status}): ${text.substring(0, 180)}`);
                }
                if (!res.ok) {
                    const errMsg = (data && (data.error || (data.errors && data.errors.join('\n')))) || `HTTP ${res.status} Error`;
                    throw new Error(errMsg);
                }
                return data;
            })
            .then(data => {
                btnWholeWeek.disabled = false;
                btnWholeWeek.innerHTML = origHtml;

                if (!data.success) {
                    const msg = (data.errors && data.errors.length) ? data.errors.join('\n') : (data.error || 'Conflict check failed.');
                    alert('Conflict Check Notice:\n' + msg);
                    return;
                }

                currentWeekData = data;
                renderWholeWeekModal(data);
            })
            .catch(err => {
                btnWholeWeek.disabled = false;
                btnWholeWeek.innerHTML = origHtml;
                console.error('Whole week check error:', err);
                alert('Conflict Check Failed:\n' + err.message);
            });
        });
    }

    window.addEventListener('click', (e) => {
        const modal = document.getElementById('wholeWeekModal');
        if (e.target === modal) closeWholeWeekModal();
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
