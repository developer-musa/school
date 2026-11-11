<?php
/**
 * Timetable Management Module - Dashboard
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin access required for full timetable management
require_admin();

$pageTitle = 'Timetable Dashboard';
$activePage = 'timetable_dashboard';

// Handle School Week Type Switch if requested
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_week_settings'])) {
    $weekType = trim($_POST['timetable_week_type'] ?? 'mon_sat');
    if (in_array($weekType, ['mon_fri', 'mon_sat', 'all_7'], true)) {
        set_setting('timetable_week_type', $weekType);
        set_flash('success', 'School week configuration updated successfully.');
    }
    header('Location: ' . BASE_URL . '/timetable/index.php');
    exit;
}

try {
    // 1. Total Classes
    $classesCount = (int)$pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn();
    if ($classesCount === 0) {
        $classesCount = count(get_classes_list());
    }

    // 2. Total Teachers
    $teachersCount = (int)$pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'Active'")->fetchColumn();

    // 3. Total Subjects
    $allSubjects = get_timetable_subjects($pdo);
    $subjectsCount = count($allSubjects);

    // 4. Total Scheduled Periods
    $totalPeriods = (int)$pdo->query("SELECT COUNT(*) FROM timetable")->fetchColumn();

    // Current Session
    $currentSession = get_setting('academic_session', '2024-2025');

    // Selected Day for summary (defaults to today's day of week)
    $todayName = date('l'); // e.g. Monday, Tuesday...
    $selectedDay = trim($_GET['day'] ?? $todayName);
    $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    if (!in_array($selectedDay, $validDays, true)) {
        $selectedDay = $todayName;
    }

    // Periods for the selected day
    $dayStmt = $pdo->prepare("
        SELECT t.*, tc.teacher_name, tc.phone AS teacher_phone 
        FROM timetable t 
        LEFT JOIN teachers tc ON t.teacher_id = tc.id 
        WHERE t.day_of_week = :day 
        ORDER BY t.start_time ASC, t.period_number ASC
    ");
    $dayStmt->execute([':day' => $selectedDay]);
    $dayPeriods = $dayStmt->fetchAll();

    // Current time for "Upcoming Periods" indicator
    $currentTime = date('H:i:s');

    // Stats for selected day
    $dayTotalPeriods = count($dayPeriods);
    $dayUpcomingCount = 0;
    $dayActiveCount = 0;
    $dayCompletedCount = 0;

    foreach ($dayPeriods as $dp) {
        if ($selectedDay === $todayName) {
            if ($currentTime < $dp['start_time']) {
                $dayUpcomingCount++;
            } elseif ($currentTime >= $dp['start_time'] && $currentTime <= $dp['end_time']) {
                $dayActiveCount++;
            } else {
                $dayCompletedCount++;
            }
        }
    }

    // Classes with timetables
    $classesWithTimetable = (int)$pdo->query("SELECT COUNT(DISTINCT CONCAT(class, '-', section)) FROM timetable")->fetchColumn();

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $classesCount = $teachersCount = $subjectsCount = $totalPeriods = 0;
    $dayPeriods = [];
}

$schoolWeekType = get_setting('timetable_week_type', 'mon_sat');
$schoolWeekDays = get_school_week_days($pdo);

include __DIR__ . '/../includes/header.php';
?>

<!-- Dashboard Header -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-calendar-days" style="color: var(--primary);"></i>
                <span>Class Timetable Dashboard</span>
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Manage weekly academic schedules, prevent conflicts, and view class and teacher routines. Session: <strong><?= e($currentSession); ?></strong>
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/timetable/create.php" class="btn btn-primary">
                <i class="fa-solid fa-plus"></i> Create Timetable Period
            </a>
            <a href="<?= BASE_URL; ?>/timetable/class_timetable.php" class="btn btn-info">
                <i class="fa-solid fa-table"></i> Class Timetable
            </a>
            <a href="<?= BASE_URL; ?>/timetable/teacher_timetable.php" class="btn btn-success">
                <i class="fa-solid fa-chalkboard-user"></i> Teacher Timetable
            </a>
            <a href="<?= BASE_URL; ?>/timetable/manage.php" class="btn btn-secondary">
                <i class="fa-solid fa-sliders"></i> Manage All
            </a>
        </div>
    </div>
</div>

<!-- 4 Requirement Summary Stat Cards -->
<div class="stats-grid directory-stats-grid" style="margin-bottom: 28px;">
    <!-- 1. Total Classes -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Classes</div>
            <div class="stat-value"><?= number_format($classesCount); ?></div>
            <div class="stat-sub"><?= $classesWithTimetable; ?> classes scheduled</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-school"></i>
        </div>
    </div>

    <!-- 2. Total Teachers -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Teachers</div>
            <div class="stat-value"><?= number_format($teachersCount); ?></div>
            <div class="stat-sub">Active faculty members</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-chalkboard-user"></i>
        </div>
    </div>

    <!-- 3. Total Subjects -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Subjects</div>
            <div class="stat-value"><?= number_format($subjectsCount); ?></div>
            <div class="stat-sub">Active curriculum subjects</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-book-open"></i>
        </div>
    </div>

    <!-- 4. Total Scheduled Periods -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Scheduled Periods</div>
            <div class="stat-value"><?= number_format($totalPeriods); ?></div>
            <div class="stat-sub">Weekly timetable slots</div>
        </div>
        <div class="stat-icon-wrapper icon-amber">
            <i class="fa-solid fa-clock"></i>
        </div>
    </div>
</div>

<!-- School Week Settings & Configuration Strip -->
<div class="card" style="margin-bottom: 24px; padding: 16px 20px;">
    <form method="POST" action="<?= BASE_URL; ?>/timetable/index.php" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <i class="fa-solid fa-calendar-week" style="color: var(--primary); font-size: 1.15rem;"></i>
            <div>
                <strong style="font-size: 0.92rem; color: var(--dark);">School Week Configuration:</strong>
                <span style="font-size: 0.85rem; color: var(--text-muted); margin-left: 6px;">
                    Currently active: <strong><?= $schoolWeekType === 'mon_fri' ? 'Monday - Friday (5 Days)' : ($schoolWeekType === 'all_7' ? '7 Days a Week' : 'Monday - Saturday (6 Days)'); ?></strong>
                </span>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 10px;">
            <select name="timetable_week_type" class="form-control" style="width: auto; padding: 6px 12px; font-size: 0.85rem;">
                <option value="mon_fri" <?= $schoolWeekType === 'mon_fri' ? 'selected' : ''; ?>>Monday - Friday (5 Days)</option>
                <option value="mon_sat" <?= $schoolWeekType === 'mon_sat' ? 'selected' : ''; ?>>Monday - Saturday (6 Days)</option>
                <option value="all_7" <?= $schoolWeekType === 'all_7' ? 'selected' : ''; ?>>All 7 Days</option>
            </select>
            <button type="submit" name="save_week_settings" class="btn btn-secondary" style="padding: 6px 14px; font-size: 0.85rem;">
                <i class="fa-solid fa-floppy-disk"></i> Update Week
            </button>
        </div>
    </form>
</div>

<!-- Today's & Day-by-Day Timetable Schedule Section -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-calendar-day" style="color: var(--primary);"></i>
            <span>Schedule for <?= e($selectedDay); ?></span>
            <?php if ($selectedDay === $todayName): ?>
                <span class="badge badge-primary" style="margin-left: 8px;">Today</span>
            <?php endif; ?>
        </div>
        
        <!-- Day Selector Tabs -->
        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
            <?php foreach ($schoolWeekDays as $d): ?>
                <a href="<?= BASE_URL; ?>/timetable/index.php?day=<?= urlencode($d); ?>" 
                   class="btn <?= ($selectedDay === $d) ? 'btn-primary' : 'btn-secondary'; ?>" 
                   style="padding: 5px 12px; font-size: 0.82rem; border-radius: 20px;">
                    <?= substr($d, 0, 3); ?>
                    <?php if ($d === $todayName): ?>
                        <span style="font-size: 0.65rem; background: rgba(255,255,255,0.3); border-radius: 4px; padding: 1px 4px; margin-left: 3px;">Today</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Quick Day Stats Bar (if today) -->
    <?php if ($selectedDay === $todayName && $dayTotalPeriods > 0): ?>
        <div style="display: flex; gap: 20px; padding: 12px 24px; background: #f8fafc; border-bottom: 1px solid var(--border-light); font-size: 0.85rem; flex-wrap: wrap;">
            <div><i class="fa-solid fa-clock" style="color: var(--text-muted); margin-right: 5px;"></i> Server Time: <strong><?= date('h:i A'); ?></strong></div>
            <div><i class="fa-solid fa-list-check" style="color: var(--primary); margin-right: 5px;"></i> Total Periods Today: <strong><?= $dayTotalPeriods; ?></strong></div>
            <div><i class="fa-solid fa-hourglass-half" style="color: #d97706; margin-right: 5px;"></i> Upcoming: <strong><?= $dayUpcomingCount; ?></strong></div>
            <?php if ($dayActiveCount > 0): ?>
                <div><i class="fa-solid fa-circle-play" style="color: #16a34a; margin-right: 5px;"></i> Ongoing Now: <strong><?= $dayActiveCount; ?></strong></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div style="padding: 20px 24px;">
        <?php if (empty($dayPeriods)): ?>
            <div style="text-align: center; padding: 48px 16px;">
                <div style="font-size: 2.8rem; color: var(--text-muted); margin-bottom: 14px;">
                    <i class="fa-regular fa-calendar-xmark"></i>
                </div>
                <h3 style="font-size: 1.15rem; color: var(--dark); font-weight: 700; margin-bottom: 8px;">No Periods Scheduled for <?= e($selectedDay); ?></h3>
                <p style="color: var(--text-muted); max-width: 450px; margin: 0 auto 20px; font-size: 0.88rem;">
                    There are currently no class or teacher routines configured for <?= e($selectedDay); ?>.
                </p>
                <a href="<?= BASE_URL; ?>/timetable/create.php?day=<?= urlencode($selectedDay); ?>" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i> Add Period for <?= e($selectedDay); ?>
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table" style="width: 100%;">
                    <thead>
                        <tr>
                            <th style="width: 80px;">Period #</th>
                            <th style="width: 140px;">Time Slot</th>
                            <th>Class &amp; Section</th>
                            <th>Subject</th>
                            <th>Teacher</th>
                            <th>Room</th>
                            <th style="width: 120px;">Status</th>
                            <th style="width: 110px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dayPeriods as $p): ?>
                            <?php 
                            $isBreak = (bool)$p['is_break'];
                            $isCurrent = ($selectedDay === $todayName && $currentTime >= $p['start_time'] && $currentTime <= $p['end_time']);
                            $isUpcoming = ($selectedDay === $todayName && $currentTime < $p['start_time']);
                            $isPast = ($selectedDay === $todayName && $currentTime > $p['end_time']);
                            ?>
                            <tr style="<?= $isBreak ? 'background-color: #fffbeb;' : ($isCurrent ? 'background-color: #eff6ff; font-weight: 600;' : ''); ?>">
                                <td>
                                    <?php if ($isBreak): ?>
                                        <span class="badge" style="background: #f59e0b; color: #fff;">Break</span>
                                    <?php else: ?>
                                        <span class="badge badge-primary">Period <?= (int)$p['period_number']; ?></span>
                                    <?php endif; ?>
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
                                    <?php if ($isBreak): ?>
                                        <span style="color: #b45309; font-weight: 700;">
                                            <i class="fa-solid fa-mug-hot" style="margin-right: 4px;"></i> <?= e($p['subject']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="font-weight: 600; color: var(--primary);">
                                            <?= e($p['subject']); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($p['teacher_name'])): ?>
                                        <span style="display: flex; align-items: center; gap: 6px;">
                                            <i class="fa-solid fa-user-tie" style="color: var(--text-muted); font-size: 0.8rem;"></i>
                                            <span><?= e($p['teacher_name']); ?></span>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted); font-style: italic;">
                                            <?= $isBreak ? 'No Teacher (Break)' : 'Unassigned'; ?>
                                        </span>
                                    <?php endif; ?>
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
                                <td>
                                    <?php if ($selectedDay === $todayName): ?>
                                        <?php if ($isCurrent): ?>
                                            <span class="badge badge-success"><i class="fa-solid fa-spinner fa-spin"></i> In Progress</span>
                                        <?php elseif ($isUpcoming): ?>
                                            <span class="badge badge-info"><i class="fa-solid fa-clock"></i> Upcoming</span>
                                        <?php else: ?>
                                            <span class="badge" style="background: #e2e8f0; color: #64748b;"><i class="fa-solid fa-check"></i> Finished</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge" style="background: #f1f5f9; color: #64748b;">Scheduled</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <a href="<?= BASE_URL; ?>/timetable/create.php?edit_id=<?= (int)$p['id']; ?>" 
                                       class="btn btn-sm btn-secondary" title="Edit Period" style="padding: 4px 8px;">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-danger" title="Delete Period" 
                                            onclick="confirmDeletePeriod(<?= (int)$p['id']; ?>, '<?= e($p['class'] . ' - ' . $p['subject'] . ' (Period ' . $p['period_number'] . ')'); ?>')" 
                                            style="padding: 4px 8px;">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Timetable Period Delete Modal -->
<div class="modal-overlay" id="deletePeriodModal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-box">
        <div class="modal-icon-danger">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h3 class="modal-title">Delete Timetable Period</h3>
        <p class="modal-desc">
            Are you sure you want to delete this period: <strong id="deletePeriodName"></strong>?
            This schedule slot will be permanently removed.
        </p>
        <form method="POST" action="<?= BASE_URL; ?>/timetable/delete.php" id="deletePeriodForm">
            <input type="hidden" name="id" id="deletePeriodIdInput" value="">
            <input type="hidden" name="return_url" value="<?= e($_SERVER['REQUEST_URI']); ?>">
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeDeletePeriodModal()">Cancel</button>
                <button type="submit" class="btn btn-danger">
                    <i class="fa-solid fa-trash"></i> Yes, Delete
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function confirmDeletePeriod(id, label) {
    const modal = document.getElementById('deletePeriodModal');
    const labelSpan = document.getElementById('deletePeriodName');
    const input = document.getElementById('deletePeriodIdInput');
    if (labelSpan) labelSpan.textContent = label;
    if (input) input.value = id;
    if (modal) modal.style.display = 'flex';
}

function closeDeletePeriodModal() {
    const modal = document.getElementById('deletePeriodModal');
    if (modal) modal.style.display = 'none';
}

window.addEventListener('click', (e) => {
    const modal = document.getElementById('deletePeriodModal');
    if (e.target === modal) {
        closeDeletePeriodModal();
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
