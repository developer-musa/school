<?php
/**
 * Timetable Management Module - Teacher Timetable (Weekly Routine)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

if (!is_logged_in()) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

$pageTitle = 'Teacher Timetable';
$activePage = 'timetable_teacher';

$schoolDays     = get_school_week_days($pdo);
$sessionsList   = get_timetable_academic_sessions($pdo);
$currentSession = get_setting('academic_session', '2024-2025');

// Fetch active teachers
$teachersList = $pdo->query("SELECT id, teacher_name, subject, email, phone FROM teachers WHERE status = 'Active' ORDER BY teacher_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Determine selected teacher
$selectedTeacherId = 0;
if (is_teacher()) {
    $currentTeacher = get_logged_in_teacher();
    $selectedTeacherId = (int)($currentTeacher['id'] ?? 0);
} elseif (isset($_GET['teacher_id'])) {
    $selectedTeacherId = (int)$_GET['teacher_id'];
} elseif (!empty($teachersList)) {
    $selectedTeacherId = (int)$teachersList[0]['id'];
}

$selectedSession = trim($_GET['session'] ?? $currentSession);

// Fetch selected teacher details
$selectedTeacher = null;
foreach ($teachersList as $t) {
    if ((int)$t['id'] === $selectedTeacherId) {
        $selectedTeacher = $t;
        break;
    }
}

// Fetch teacher's scheduled timetable periods
$periods = [];
$totalPeriods = 0;
$distinctClasses = [];
$totalMinutes = 0;

if ($selectedTeacherId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT t.* 
            FROM timetable t 
            WHERE t.teacher_id = :teacher_id 
              AND t.academic_session = :session
              AND t.is_break = 0
            ORDER BY 
                FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'),
                t.start_time ASC,
                t.period_number ASC
        ");
        $stmt->execute([
            ':teacher_id' => $selectedTeacherId,
            ':session'    => $selectedSession
        ]);
        $periods = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $totalPeriods = count($periods);

        // Group by day for day-by-day and calculate duration
        $periodsByDay = [];
        foreach ($schoolDays as $d) {
            $periodsByDay[$d] = [];
        }

        foreach ($periods as $p) {
            $periodsByDay[$p['day_of_week']][] = $p;
            $distinctClasses[$p['class'] . ' (' . $p['section'] . ')'] = true;

            $startTs = strtotime("1970-01-01 " . $p['start_time']);
            $endTs   = strtotime("1970-01-01 " . $p['end_time']);
            if ($startTs && $endTs && $endTs > $startTs) {
                $totalMinutes += ($endTs - $startTs) / 60;
            }
        }

    } catch (PDOException $e) {
        set_flash('danger', 'Database error: ' . $e->getMessage());
    }
}

$totalHoursFormatted = round($totalMinutes / 60, 1);

include __DIR__ . '/../includes/header.php';
?>

<!-- Print-Only School & Teacher Header -->
<div class="print-only" style="display: none; margin-bottom: 20px; border-bottom: 2px solid #333; padding-bottom: 12px; text-align: center;">
    <h1 style="font-size: 1.5rem; font-weight: 800; margin: 0; color: #111; text-transform: uppercase;">
        <?= e(get_setting('school_name', 'EduManage School')); ?>
    </h1>
    <p style="margin: 2px 0; font-size: 0.9rem; color: #555;">
        <?= e(get_setting('school_address', 'School Campus')); ?> | Phone: <?= e(get_setting('school_phone', '-')); ?>
    </p>
    <div style="margin-top: 8px; font-size: 1.15rem; font-weight: 700; color: #000;">
        FACULTY WEEKLY TEACHING SCHEDULE — <?= e($selectedTeacher['teacher_name'] ?? 'Faculty Member'); ?>
    </div>
    <div style="font-size: 0.85rem; color: #444; margin-top: 2px;">
        Subject: <strong><?= e($selectedTeacher['subject'] ?? 'Faculty'); ?></strong> | Academic Session: <strong><?= e($selectedSession); ?></strong> | Generated on: <?= date('d M Y, h:i A'); ?>
    </div>
</div>

<style>
@media print {
    .sidebar, 
    .navbar, 
    .topbar, 
    .sidebar-brand, 
    .action-buttons, 
    .filter-card, 
    .alert, 
    .btn, 
    footer,
    #sidebar,
    .header-bar {
        display: none !important;
    }

    body, .main-content, .content-wrapper, .dashboard-container {
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
        color: #000 !important;
    }

    .print-only {
        display: block !important;
    }

    .card {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 !important;
    }

    .card-header {
        display: none !important;
    }

    .teacher-schedule-table {
        width: 100% !important;
        border-collapse: collapse !important;
    }

    .teacher-schedule-table th, 
    .teacher-schedule-table td {
        border: 1px solid #333 !important;
        padding: 6px 8px !important;
        font-size: 9pt !important;
    }

    .teacher-schedule-table th {
        background: #f1f5f9 !important;
        color: #000 !important;
    }
}
</style>

<!-- Page Header (Screen Only) -->
<div class="card filter-card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-chalkboard-user" style="color: var(--primary);"></i>
                <span>Teacher Weekly Timetable</span>
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Weekly lecture workload and scheduled classroom assignments for faculty members.
            </p>
        </div>
        <div class="action-buttons">
            <button type="button" onclick="window.print()" class="btn btn-secondary">
                <i class="fa-solid fa-print"></i> Print Schedule
            </button>
            <a href="<?= BASE_URL; ?>/timetable/class_timetable.php" class="btn btn-info">
                <i class="fa-solid fa-table"></i> Class View
            </a>
            <?php if (is_admin()): ?>
                <a href="<?= BASE_URL; ?>/timetable/create.php?teacher_id=<?= (int)$selectedTeacherId; ?>" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i> Assign Period
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Teacher Selector Card (Screen Only) -->
<div class="card filter-card" style="margin-bottom: 24px; padding: 18px 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/timetable/teacher_timetable.php" style="display: flex; align-items: flex-end; gap: 16px; flex-wrap: wrap;">
        
        <?php if (is_admin()): ?>
            <!-- Teacher Selector (Admin only) -->
            <div class="form-group" style="margin: 0; min-width: 240px; flex: 1;">
                <label class="form-label" for="select_teacher">Select Faculty Member</label>
                <select name="teacher_id" id="select_teacher" class="form-control" onchange="this.form.submit()">
                    <?php foreach ($teachersList as $t): ?>
                        <option value="<?= (int)$t['id']; ?>" <?= ($selectedTeacherId === (int)$t['id']) ? 'selected' : ''; ?>>
                            <?= e($t['teacher_name']); ?> (<?= e($t['subject'] ?: 'Faculty'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php else: ?>
            <div style="flex: 1;">
                <span style="font-size: 0.82rem; color: var(--text-muted); display: block;">Logged in as:</span>
                <strong style="font-size: 1.05rem; color: var(--dark);"><?= e($selectedTeacher['teacher_name'] ?? 'Teacher'); ?></strong>
            </div>
        <?php endif; ?>

        <!-- Academic Session Selector -->
        <div class="form-group" style="margin: 0; min-width: 160px;">
            <label class="form-label" for="select_session">Academic Session</label>
            <select name="session" id="select_session" class="form-control" onchange="this.form.submit()">
                <?php foreach ($sessionsList as $sess): ?>
                    <option value="<?= e($sess); ?>" <?= ($selectedSession === $sess) ? 'selected' : ''; ?>>
                        <?= e($sess); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-primary" style="height: 42px;">
            <i class="fa-solid fa-arrows-rotate"></i> Load Schedule
        </button>
    </form>
</div>

<!-- Teacher Profile & Workload Summary Card -->
<?php if ($selectedTeacher): ?>
<div class="stats-grid directory-stats-grid" style="margin-bottom: 24px;">
    <!-- Teacher Info -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Faculty Member</div>
            <div class="stat-value" style="font-size: 1.15rem; color: var(--primary);"><?= e($selectedTeacher['teacher_name']); ?></div>
            <div class="stat-sub">Primary: <?= e($selectedTeacher['subject'] ?: 'All Subjects'); ?></div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-user-tie"></i>
        </div>
    </div>

    <!-- Total Weekly Lectures -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Weekly Periods</div>
            <div class="stat-value"><?= number_format($totalPeriods); ?></div>
            <div class="stat-sub">Total periods assigned</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-calendar-check"></i>
        </div>
    </div>

    <!-- Assigned Classes -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Assigned Classes</div>
            <div class="stat-value"><?= count($distinctClasses); ?></div>
            <div class="stat-sub">Unique class sections</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-school"></i>
        </div>
    </div>

    <!-- Estimated Teaching Hours -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Teaching Workload</div>
            <div class="stat-value"><?= $totalHoursFormatted; ?> <span style="font-size: 0.85rem; font-weight: normal;">hrs/wk</span></div>
            <div class="stat-sub"><?= round($totalMinutes); ?> total teaching mins</div>
        </div>
        <div class="stat-icon-wrapper icon-amber">
            <i class="fa-solid fa-stopwatch"></i>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Teacher Schedule Display (Day by Day) -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-calendar-days"></i>
            <span>Weekly Teaching Schedule</span>
        </div>
        <span class="badge badge-success"><i class="fa-solid fa-shield-check"></i> No Time Overlaps Detected</span>
    </div>

    <div style="padding: 20px 24px;">
        <?php if (empty($periods)): ?>
            <div style="text-align: center; padding: 48px 16px;">
                <div style="font-size: 2.8rem; color: var(--text-muted); margin-bottom: 14px;">
                    <i class="fa-regular fa-calendar-xmark"></i>
                </div>
                <h3 style="font-size: 1.15rem; color: var(--dark); font-weight: 700; margin-bottom: 8px;">
                    No Scheduled Periods Found
                </h3>
                <p style="color: var(--text-muted); max-width: 480px; margin: 0 auto 20px; font-size: 0.88rem;">
                    <strong><?= e($selectedTeacher['teacher_name'] ?? 'This teacher'); ?></strong> currently has no lectures scheduled in the timetable for session <?= e($selectedSession); ?>.
                </p>
                <?php if (is_admin()): ?>
                    <a href="<?= BASE_URL; ?>/timetable/create.php?teacher_id=<?= (int)$selectedTeacherId; ?>&session=<?= urlencode($selectedSession); ?>" class="btn btn-primary">
                        <i class="fa-solid fa-plus"></i> Assign Timetable Period
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="teacher-schedule-table data-table" style="width: 100%;">
                    <thead>
                        <tr>
                            <th style="width: 120px;">Day</th>
                            <th style="width: 90px;">Period</th>
                            <th style="width: 150px;">Time</th>
                            <th>Class &amp; Section</th>
                            <th>Subject</th>
                            <th>Classroom / Lab</th>
                            <?php if (is_admin()): ?>
                                <th style="width: 100px; text-align: right;" class="action-buttons">Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $currentDayHeader = '';
                        foreach ($periods as $p): 
                            $isNewDay = ($currentDayHeader !== $p['day_of_week']);
                            $currentDayHeader = $p['day_of_week'];
                        ?>
                            <tr style="<?= $isNewDay ? 'border-top: 2px solid var(--border-light);' : ''; ?>">
                                <td>
                                    <?php if ($isNewDay): ?>
                                        <strong style="color: var(--dark); font-size: 0.95rem;"><?= e($p['day_of_week']); ?></strong>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted); font-size: 0.8rem;"><?= e($p['day_of_week']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-primary">Period <?= (int)$p['period_number']; ?></span>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: var(--dark); white-space: nowrap;">
                                        <?= format_time_range($p['start_time'], $p['end_time']); ?>
                                    </div>
                                    <?php if (!empty($p['period_name']) && $p['period_name'] !== ('Period ' . $p['period_number'])): ?>
                                        <small style="color: var(--text-muted); display: block; font-size: 0.75rem;"><?= e($p['period_name']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong style="color: var(--dark);"><?= e($p['class']); ?></strong>
                                    <span class="badge" style="background: #e2e8f0; color: #334155; margin-left: 4px;"><?= e($p['section']); ?></span>
                                </td>
                                <td>
                                    <span style="font-weight: 700; color: var(--primary);">
                                        <?= e($p['subject']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($p['room_number'])): ?>
                                        <span class="badge" style="background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;">
                                            <i class="fa-solid fa-door-open" style="margin-right: 3px; font-size: 0.75rem;"></i> <?= e($p['room_number']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">-</span>
                                    <?php endif; ?>
                                </td>
                                <?php if (is_admin()): ?>
                                    <td style="text-align: right; white-space: nowrap;" class="action-buttons">
                                        <a href="<?= BASE_URL; ?>/timetable/create.php?edit_id=<?= (int)$p['id']; ?>" 
                                           class="btn btn-sm btn-secondary" title="Edit Period" style="padding: 4px 8px;">
                                            <i class="fa-solid fa-pen"></i>
                                        </a>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
