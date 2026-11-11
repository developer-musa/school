<?php
/**
 * Timetable Management Module - Class Timetable (Weekly View)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin or Teacher
if (!is_logged_in()) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

$pageTitle = 'Class Timetable';
$activePage = 'timetable_class';

$classesList    = get_classes_list();
$sectionsList   = get_sections_list();
$schoolDays     = get_school_week_days($pdo);
$sessionsList   = get_timetable_academic_sessions($pdo);
$currentSession = get_setting('academic_session', '2024-2025');

// Selected Filters
$selectedSession = trim($_GET['session'] ?? $currentSession);
$selectedClass   = trim($_GET['class'] ?? ($classesList[0] ?? 'Class 1'));
$selectedSection = trim($_GET['section'] ?? ($sectionsList[0] ?? 'A'));

// Fetch all periods for the selected class and section
$periods = [];
$totalPeriodsCount = 0;
$distinctSubjectsCount = 0;

try {
    $stmt = $pdo->prepare("
        SELECT t.*, tc.teacher_name, tc.phone AS teacher_phone 
        FROM timetable t 
        LEFT JOIN teachers tc ON t.teacher_id = tc.id 
        WHERE t.academic_session = :session 
          AND t.class = :class 
          AND t.section = :section 
        ORDER BY 
            t.start_time ASC, 
            t.period_number ASC,
            FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')
    ");
    $stmt->execute([
        ':session' => $selectedSession,
        ':class'   => $selectedClass,
        ':section' => $selectedSection
    ]);
    $periods = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $totalPeriodsCount = count($periods);

    // Structure periods by [day][period_number] or by unique period slots
    $grid = [];
    $timeSlots = []; // key => ['start_time', 'end_time', 'period_number', 'period_name', 'is_break']
    $subjectsSet = [];

    foreach ($periods as $p) {
        $day = $p['day_of_week'];
        $pNum = (int)$p['period_number'];
        $slotKey = $p['start_time'] . '_' . $p['end_time'];

        if (!isset($timeSlots[$slotKey])) {
            $timeSlots[$slotKey] = [
                'start_time'    => $p['start_time'],
                'end_time'      => $p['end_time'],
                'period_number' => $pNum,
                'period_name'   => $p['period_name'] ?: ('Period ' . $pNum),
                'is_break'      => (bool)$p['is_break']
            ];
        }

        $grid[$slotKey][$day] = $p;
        if (!$p['is_break']) {
            $subjectsSet[$p['subject']] = true;
        }
    }

    // Sort time slots chronologically by start_time
    uasort($timeSlots, function($a, $b) {
        return strcmp($a['start_time'], $b['start_time']);
    });

    $distinctSubjectsCount = count($subjectsSet);

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Print-Only School Header -->
<div class="print-only" style="display: none; margin-bottom: 20px; border-bottom: 2px solid #333; padding-bottom: 12px; text-align: center;">
    <h1 style="font-size: 1.5rem; font-weight: 800; margin: 0; color: #111; text-transform: uppercase;">
        <?= e(get_setting('school_name', 'EduManage School')); ?>
    </h1>
    <p style="margin: 2px 0; font-size: 0.9rem; color: #555;">
        <?= e(get_setting('school_address', 'School Campus')); ?> | Phone: <?= e(get_setting('school_phone', '-')); ?>
    </p>
    <div style="margin-top: 8px; font-size: 1.1rem; font-weight: 700; color: #000;">
        WEEKLY CLASS TIMETABLE — <?= e($selectedClass); ?> (Section <?= e($selectedSection); ?>)
    </div>
    <div style="font-size: 0.85rem; color: #444; margin-top: 2px;">
        Academic Session: <strong><?= e($selectedSession); ?></strong> | Generated on: <?= date('d M Y, h:i A'); ?>
    </div>
</div>

<style>
@media print {
    /* Hide non-printable UI elements */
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

    .timetable-table {
        width: 100% !important;
        border-collapse: collapse !important;
    }

    .timetable-table th, 
    .timetable-table td {
        border: 1px solid #333 !important;
        padding: 6px 8px !important;
        font-size: 9pt !important;
    }

    .timetable-table th {
        background: #f1f5f9 !important;
        color: #000 !important;
    }

    .break-row td {
        background: #fef3c7 !important;
        color: #92400e !important;
    }
}
</style>

<!-- Page Header (Screen Only) -->
<div class="card filter-card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-table" style="color: var(--primary);"></i>
                <span>Weekly Class Timetable</span>
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.88rem;">
                View the structured weekly timetable schedule for any class and section. Formatted for easy viewing and high-resolution printing.
            </p>
        </div>
        <div class="action-buttons">
            <button type="button" onclick="window.print()" class="btn btn-secondary">
                <i class="fa-solid fa-print"></i> Print Timetable
            </button>
            <?php if (is_admin()): ?>
                <a href="<?= BASE_URL; ?>/timetable/create.php?class=<?= urlencode($selectedClass); ?>&section=<?= urlencode($selectedSection); ?>&session=<?= urlencode($selectedSession); ?>" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i> Add Period
                </a>
                <a href="<?= BASE_URL; ?>/timetable/manage.php?class=<?= urlencode($selectedClass); ?>&section=<?= urlencode($selectedSection); ?>" class="btn btn-secondary">
                    <i class="fa-solid fa-sliders"></i> Manage
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Class & Section Selector Card (Screen Only) -->
<div class="card filter-card" style="margin-bottom: 24px; padding: 18px 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/timetable/class_timetable.php" style="display: flex; align-items: flex-end; gap: 16px; flex-wrap: wrap;">
        
        <!-- Class Selector -->
        <div class="form-group" style="margin: 0; min-width: 180px;">
            <label class="form-label" for="select_class">Class</label>
            <select name="class" id="select_class" class="form-control" onchange="this.form.submit()">
                <?php foreach ($classesList as $c): ?>
                    <option value="<?= e($c); ?>" <?= ($selectedClass === $c) ? 'selected' : ''; ?>>
                        <?= e($c); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Section Selector -->
        <div class="form-group" style="margin: 0; min-width: 140px;">
            <label class="form-label" for="select_section">Section</label>
            <select name="section" id="select_section" class="form-control" onchange="this.form.submit()">
                <?php foreach ($sectionsList as $s): ?>
                    <option value="<?= e($s); ?>" <?= ($selectedSection === $s) ? 'selected' : ''; ?>>
                        Section <?= e($s); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Academic Session Selector -->
        <div class="form-group" style="margin: 0; min-width: 160px;">
            <label class="form-label" for="select_session">Session</label>
            <select name="session" id="select_session" class="form-control" onchange="this.form.submit()">
                <?php foreach ($sessionsList as $sess): ?>
                    <option value="<?= e($sess); ?>" <?= ($selectedSession === $sess) ? 'selected' : ''; ?>>
                        <?= e($sess); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-primary" style="height: 42px;">
            <i class="fa-solid fa-arrows-rotate"></i> Load Timetable
        </button>
    </form>
</div>

<!-- Timetable Matrix Card -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div class="card-title" style="display: flex; align-items: center; gap: 10px;">
            <span style="font-size: 1.1rem; font-weight: 800; color: var(--dark);">
                <?= e($selectedClass); ?> — Section <?= e($selectedSection); ?>
            </span>
            <span class="badge badge-primary"><?= e($selectedSession); ?></span>
        </div>
        <div style="font-size: 0.85rem; color: var(--text-muted); display: flex; gap: 16px;">
            <span><i class="fa-solid fa-clock"></i> <strong><?= $totalPeriodsCount; ?></strong> Total Periods/Week</span>
            <span><i class="fa-solid fa-book"></i> <strong><?= $distinctSubjectsCount; ?></strong> Subjects</span>
        </div>
    </div>

    <div style="padding: 20px 24px;">
        <?php if (empty($periods)): ?>
            <div style="text-align: center; padding: 48px 16px;">
                <div style="font-size: 2.8rem; color: var(--text-muted); margin-bottom: 14px;">
                    <i class="fa-regular fa-calendar-xmark"></i>
                </div>
                <h3 style="font-size: 1.15rem; color: var(--dark); font-weight: 700; margin-bottom: 8px;">
                    No Timetable Configured for <?= e($selectedClass); ?> (Section <?= e($selectedSection); ?>)
                </h3>
                <p style="color: var(--text-muted); max-width: 480px; margin: 0 auto 20px; font-size: 0.88rem;">
                    There is currently no weekly schedule published for <?= e($selectedClass); ?> (<?= e($selectedSection); ?>) in session <?= e($selectedSession); ?>.
                </p>
                <?php if (is_admin()): ?>
                    <a href="<?= BASE_URL; ?>/timetable/create.php?class=<?= urlencode($selectedClass); ?>&section=<?= urlencode($selectedSection); ?>&session=<?= urlencode($selectedSession); ?>" class="btn btn-primary">
                        <i class="fa-solid fa-plus"></i> Create Timetable for <?= e($selectedClass); ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="timetable-table" style="width: 100%; border-collapse: collapse; text-align: center;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 2px solid var(--border-light);">
                            <th style="padding: 12px 14px; text-align: left; width: 150px; font-size: 0.85rem; color: var(--dark); font-weight: 800; border: 1px solid var(--border-light);">
                                Period &amp; Time
                            </th>
                            <?php foreach ($schoolDays as $day): ?>
                                <th style="padding: 12px 14px; font-size: 0.85rem; color: var(--dark); font-weight: 800; border: 1px solid var(--border-light); min-width: 135px;">
                                    <?= e($day); ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($timeSlots as $slotKey => $slot): ?>
                            <?php 
                            $isBreak = $slot['is_break'];
                            ?>
                            <tr class="<?= $isBreak ? 'break-row' : ''; ?>" style="<?= $isBreak ? 'background-color: #fffdf5;' : ''; ?>">
                                <!-- Period Slot Info Header -->
                                <td style="padding: 12px 14px; text-align: left; border: 1px solid var(--border-light); vertical-align: middle; background: #fafbfc;">
                                    <div style="font-weight: 800; color: var(--dark); font-size: 0.92rem;">
                                        <?= e($slot['period_name']); ?>
                                    </div>
                                    <div style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600; margin-top: 3px; white-space: nowrap;">
                                        <i class="fa-regular fa-clock" style="font-size: 0.72rem;"></i> <?= format_time_range($slot['start_time'], $slot['end_time']); ?>
                                    </div>
                                    <?php if ($isBreak): ?>
                                        <span class="badge" style="background: #f59e0b; color: #fff; font-size: 0.7rem; margin-top: 4px; padding: 2px 6px;">
                                            <i class="fa-solid fa-mug-hot"></i> Break
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <!-- Day Columns -->
                                <?php foreach ($schoolDays as $day): ?>
                                    <?php $entry = $grid[$slotKey][$day] ?? null; ?>
                                    <td style="padding: 10px 12px; border: 1px solid var(--border-light); vertical-align: middle;">
                                        <?php if ($entry): ?>
                                            <?php if ($entry['is_break']): ?>
                                                <div style="background: #fef3c7; border: 1px dashed #f59e0b; border-radius: 6px; padding: 8px 6px;">
                                                    <div style="font-weight: 700; color: #b45309; font-size: 0.88rem;">
                                                        <i class="fa-solid fa-mug-hot"></i> <?= e($entry['subject']); ?>
                                                    </div>
                                                    <small style="color: #92400e; font-size: 0.72rem;"><?= format_time_range($entry['start_time'], $entry['end_time']); ?></small>
                                                </div>
                                            <?php else: ?>
                                                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px; box-shadow: 0 1px 2px rgba(0,0,0,0.03); text-align: left;">
                                                    <div style="font-weight: 800; color: var(--primary); font-size: 0.92rem; margin-bottom: 4px;">
                                                        <?= e($entry['subject']); ?>
                                                    </div>
                                                    
                                                    <?php if (!empty($entry['teacher_name'])): ?>
                                                        <div style="font-size: 0.8rem; color: #334155; display: flex; align-items: center; gap: 5px; margin-bottom: 2px;">
                                                            <i class="fa-solid fa-user-tie" style="color: var(--text-muted); font-size: 0.75rem;"></i>
                                                            <span style="font-weight: 500;"><?= e($entry['teacher_name']); ?></span>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if (!empty($entry['room_number'])): ?>
                                                        <div style="font-size: 0.75rem; color: var(--text-muted); display: flex; align-items: center; gap: 4px;">
                                                            <i class="fa-solid fa-door-open" style="font-size: 0.7rem;"></i>
                                                            <span><?= e($entry['room_number']); ?></span>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if (is_admin()): ?>
                                                        <div style="margin-top: 6px; padding-top: 4px; border-top: 1px dashed #edf2f7; display: flex; justify-content: flex-end; gap: 4px;" class="action-buttons">
                                                            <a href="<?= BASE_URL; ?>/timetable/create.php?edit_id=<?= (int)$entry['id']; ?>" 
                                                               title="Edit" style="color: var(--text-muted); font-size: 0.75rem; padding: 2px;">
                                                                <i class="fa-solid fa-pen"></i>
                                                            </a>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color: #cbd5e1; font-size: 0.85rem;">—</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
