<?php
/**
 * Teacher Attendance System - Personal Teacher Attendance Portal
 * Allows logged-in teachers to view their own attendance records, check-in times, and statistics.
 * Also allows Admin to view any specific teacher's attendance record.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Requires logged in user (Admin or Teacher)
require_auth();

$pageTitle = 'My Attendance Records';
$activePage = 'teacher_my_attendance';

$currentUser = get_logged_in_user();
$isTeacher = is_teacher();
$isAdmin = is_admin();

// Determine which teacher we are inspecting
if ($isTeacher) {
    // Teachers are strictly restricted to their own ID
    $viewTeacherId = (int)($_SESSION['teacher_id'] ?? 0);
} else {
    // Admin can view any teacher via GET param, default to first active teacher
    $viewTeacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
    if ($viewTeacherId <= 0) {
        $firstTch = $pdo->query("SELECT id FROM teachers WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetchColumn();
        $viewTeacherId = (int)($firstTch ?: 0);
    }
}

// Fetch teacher details
$tStmt = $pdo->prepare("SELECT id, teacher_name, phone, email, subject, qualification, teacher_photo, joining_date FROM teachers WHERE id = :id LIMIT 1");
$tStmt->execute([':id' => $viewTeacherId]);
$teacherProfile = $tStmt->fetch(PDO::FETCH_ASSOC);

if (!$teacherProfile) {
    set_flash('danger', 'Teacher profile not found.');
    header('Location: ' . BASE_URL . '/teacher_attendance/index.php');
    exit;
}

// Filter range options
$period = trim($_GET['period'] ?? 'this_month');
$startDate = '';
$endDate = date('Y-m-d');

switch ($period) {
    case 'this_week':
        $startDate = date('Y-m-d', strtotime('monday this week'));
        $endDate = date('Y-m-d');
        break;
    case 'last_week':
        $startDate = date('Y-m-d', strtotime('monday last week'));
        $endDate = date('Y-m-d', strtotime('sunday last week'));
        break;
    case 'this_month':
        $startDate = date('Y-m-01');
        $endDate = date('Y-m-d');
        break;
    case 'last_month':
        $startDate = date('Y-m-01', strtotime('first day of last month'));
        $endDate = date('Y-m-t', strtotime('last day of last month'));
        break;
    case 'all':
        $startDate = '2020-01-01';
        $endDate = date('Y-m-d');
        break;
    case 'custom':
        $startDate = trim($_GET['start_date'] ?? date('Y-m-01'));
        $endDate = trim($_GET['end_date'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) $startDate = date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) $endDate = date('Y-m-d');
        break;
    default:
        $period = 'this_month';
        $startDate = date('Y-m-01');
        $endDate = date('Y-m-d');
        break;
}

$filterStatus = trim($_GET['status'] ?? '');

try {
    // 1. Fetch Summary Stats for this teacher across selected range
    $summaryQuery = "
        SELECT 
            COUNT(*) AS total_days,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count,
            SUM(CASE WHEN status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
        FROM teacher_attendance
        WHERE teacher_id = :tid AND attendance_date BETWEEN :sd AND :ed
    ";
    $sumStmt = $pdo->prepare($summaryQuery);
    $sumStmt->execute([
        ':tid' => $viewTeacherId,
        ':sd'  => $startDate,
        ':ed'  => $endDate
    ]);
    $stats = $sumStmt->fetch(PDO::FETCH_ASSOC);

    $totalDays = (int)($stats['total_days'] ?? 0);
    $presentCount = (int)($stats['present_count'] ?? 0);
    $absentCount = (int)($stats['absent_count'] ?? 0);
    $lateCount = (int)($stats['late_count'] ?? 0);
    $leaveCount = (int)($stats['leave_count'] ?? 0);

    $attendanceRate = 0;
    if ($totalDays > 0) {
        $attendanceRate = round((($presentCount + $lateCount) / $totalDays) * 100, 1);
    }

    // 2. Fetch Detailed Log Records
    $where = ["teacher_id = :tid", "attendance_date BETWEEN :sd AND :ed"];
    $params = [
        ':tid' => $viewTeacherId,
        ':sd'  => $startDate,
        ':ed'  => $endDate
    ];

    if ($filterStatus !== '' && in_array($filterStatus, ['Present', 'Absent', 'Late', 'Leave'], true)) {
        $where[] = "status = :st";
        $params[':st'] = $filterStatus;
    }

    $whereSql = implode(' AND ', $where);

    $logStmt = $pdo->prepare("
        SELECT id, attendance_date, status, check_in_time, notes, recorded_by, updated_at
        FROM teacher_attendance
        WHERE {$whereSql}
        ORDER BY attendance_date DESC
    ");
    $logStmt->execute($params);
    $attendanceLogs = $logStmt->fetchAll(PDO::FETCH_ASSOC);

    // If Admin, also get list of all teachers for switcher dropdown
    $allTeachers = [];
    if ($isAdmin) {
        $allTeachers = $pdo->query("SELECT id, teacher_name, subject FROM teachers WHERE status = 'Active' ORDER BY teacher_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    set_flash('danger', 'Database query error: ' . $e->getMessage());
    $attendanceLogs = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Render Flash Messages -->
<?= render_flash(); ?>

<!-- Header Profile Card -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <?php
            $avatarUrl = get_teacher_avatar($teacherProfile['teacher_photo']);
            $initial = !empty($teacherProfile['teacher_name']) ? strtoupper($teacherProfile['teacher_name'][0]) : 'T';
            ?>
            <div style="width: 56px; height: 56px; border-radius: 50%; overflow: hidden; background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%); display: flex; align-items: center; justify-content: center; flex-shrink: 0; border: 2px solid #c7d2fe;">
                <?php if ($avatarUrl): ?>
                    <img src="<?= $avatarUrl; ?>" alt="<?= e($teacherProfile['teacher_name']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                <?php else: ?>
                    <span style="font-weight: 800; font-size: 1.35rem; color: var(--primary);"><?= $initial; ?></span>
                <?php endif; ?>
            </div>

            <div>
                <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                    <?= e($teacherProfile['teacher_name']); ?>
                </h2>
                <div style="font-size: 0.85rem; color: var(--text-muted); display: flex; align-items: center; gap: 8px; margin-top: 4px; flex-wrap: wrap;">
                    <span class="badge badge-primary"><?= e($teacherProfile['subject']); ?></span>
                    <span>&bull;</span>
                    <span><?= e($teacherProfile['qualification']); ?></span>
                    <span>&bull;</span>
                    <span><?= e($teacherProfile['email']); ?></span>
                </div>
            </div>
        </div>

        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <?php if ($isAdmin): ?>
                <!-- Admin Teacher Switcher -->
                <form method="GET" action="<?= BASE_URL; ?>/teacher_attendance/my_attendance.php" style="display: inline-block;">
                    <select name="teacher_id" class="form-control" style="height: 38px; font-weight: 600;" onchange="this.form.submit()">
                        <?php foreach ($allTeachers as $t): ?>
                            <option value="<?= $t['id']; ?>" <?= ($t['id'] == $viewTeacherId) ? 'selected' : ''; ?>>
                                <?= e($t['teacher_name']); ?> (<?= e($t['subject']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <a href="<?= BASE_URL; ?>/teacher_attendance/index.php" class="btn btn-secondary btn-sm" style="height: 38px;">
                    <i class="fa-solid fa-arrow-left"></i> All Teachers
                </a>
            <?php endif; ?>

            <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()" style="height: 38px;">
                <i class="fa-solid fa-print"></i> Print Records
            </button>
        </div>
    </div>
</div>

<!-- ========================================================================
     KPI STATS CARDS
     ======================================================================== -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); margin-bottom: 24px;">
    <!-- Working Days -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Days Recorded</div>
            <div class="stat-value" style="color: var(--dark);"><?= $totalDays; ?></div>
            <div class="stat-sub">Tracked Period</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-calendar-check"></i>
        </div>
    </div>

    <!-- Present -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Present</div>
            <div class="stat-value" style="color: var(--success);"><?= $presentCount; ?></div>
            <div class="stat-sub">Full Day Present</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-user-check"></i>
        </div>
    </div>

    <!-- Absent -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Absent</div>
            <div class="stat-value" style="color: var(--danger);"><?= $absentCount; ?></div>
            <div class="stat-sub">Unexcused Days</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-user-xmark"></i>
        </div>
    </div>

    <!-- Late -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Late Arrival</div>
            <div class="stat-value" style="color: var(--warning);"><?= $lateCount; ?></div>
            <div class="stat-sub">Late Sessions</div>
        </div>
        <div class="stat-icon-wrapper" style="background: #fffbeb; color: var(--warning);">
            <i class="fa-solid fa-clock"></i>
        </div>
    </div>

    <!-- Leave -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Approved Leave</div>
            <div class="stat-value" style="color: #6366f1;"><?= $leaveCount; ?></div>
            <div class="stat-sub">Excused Leave</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-calendar-day"></i>
        </div>
    </div>

    <!-- Turnout Rate -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Attendance Rate</div>
            <div class="stat-value" style="color: var(--primary);"><?= $attendanceRate; ?>%</div>
            <div class="stat-sub">Present + Late</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-percent"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     DATE RANGE & FILTER BAR
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px; padding: 16px 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <!-- Period Tabs -->
        <div style="display: inline-flex; background: #f1f5f9; padding: 3px; border-radius: var(--radius-md); border: 1px solid #e2e8f0; flex-wrap: wrap;">
            <?php
            $periods = [
                'this_week'  => 'This Week',
                'this_month' => 'This Month',
                'last_month' => 'Last Month',
                'all'        => 'All Time'
            ];
            foreach ($periods as $pKey => $pLabel):
                $active = ($period === $pKey);
                $url = BASE_URL . '/teacher_attendance/my_attendance.php?period=' . $pKey . ($isAdmin ? '&teacher_id=' . $viewTeacherId : '');
            ?>
                <a href="<?= $url; ?>" class="btn btn-sm" 
                   style="font-size: 0.78rem; font-weight: 700; padding: 5px 12px; border-radius: 6px; border: none; <?= $active ? 'background: var(--primary); color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                    <?= $pLabel; ?>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Custom Date Range Form -->
        <form method="GET" action="<?= BASE_URL; ?>/teacher_attendance/my_attendance.php" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <?php if ($isAdmin): ?>
                <input type="hidden" name="teacher_id" value="<?= $viewTeacherId; ?>">
            <?php endif; ?>
            <input type="hidden" name="period" value="custom">

            <span style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted);">From:</span>
            <input type="date" name="start_date" class="form-control" value="<?= e($startDate); ?>" style="height: 36px; font-size: 0.82rem; width: 135px;">

            <span style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted);">To:</span>
            <input type="date" name="end_date" class="form-control" value="<?= e($endDate); ?>" style="height: 36px; font-size: 0.82rem; width: 135px;">

            <button type="submit" class="btn btn-secondary btn-sm" style="height: 36px;">
                <i class="fa-solid fa-filter"></i> Apply
            </button>
        </form>
    </div>
</div>

<!-- ========================================================================
     DETAILED ATTENDANCE LOG TABLE
     ======================================================================== -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-clock-rotate-left"></i>
            <span>Attendance Log (<?= date('M d, Y', strtotime($startDate)); ?> &mdash; <?= date('M d, Y', strtotime($endDate)); ?>)</span>
        </div>
        <span class="badge badge-info" style="font-size: 0.8rem;">
            <?= count($attendanceLogs); ?> Record<?= count($attendanceLogs) > 1 ? 's' : ''; ?>
        </span>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th style="width: 50px; text-align: center;">#</th>
                    <th style="min-width: 160px;">Date</th>
                    <th style="min-width: 120px;">Day</th>
                    <th style="min-width: 130px; text-align: center;">Status</th>
                    <th style="min-width: 130px;">Check-In Time</th>
                    <th style="min-width: 240px;">Notes / Remarks</th>
                    <th style="min-width: 140px;">Recorded By</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($attendanceLogs)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                            <i class="fa-regular fa-calendar-xmark" style="font-size: 2.2rem; color: #cbd5e1; margin-bottom: 10px; display: block;"></i>
                            No attendance records recorded for this time period.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($attendanceLogs as $idx => $log): ?>
                        <?php
                        $st = $log['status'];
                        $timeStr = !empty($log['check_in_time']) ? date('h:i A', strtotime($log['check_in_time'])) : '&mdash;';
                        $dayName = date('l', strtotime($log['attendance_date']));
                        ?>
                        <tr>
                            <td style="text-align: center; font-weight: 700; color: var(--text-muted);">
                                <?= $idx + 1; ?>
                            </td>

                            <td style="font-weight: 800; color: var(--dark);">
                                <?= date('M d, Y', strtotime($log['attendance_date'])); ?>
                            </td>

                            <td style="color: var(--text-muted); font-size: 0.85rem;">
                                <?= $dayName; ?>
                            </td>

                            <!-- Status Badge -->
                            <td style="text-align: center;">
                                <?php if ($st === 'Present'): ?>
                                    <span class="badge badge-status-present" style="font-size: 0.8rem; padding: 5px 12px;">
                                        <i class="fa-solid fa-circle-check"></i> Present
                                    </span>
                                <?php elseif ($st === 'Absent'): ?>
                                    <span class="badge badge-status-absent" style="font-size: 0.8rem; padding: 5px 12px;">
                                        <i class="fa-solid fa-circle-xmark"></i> Absent
                                    </span>
                                <?php elseif ($st === 'Late'): ?>
                                    <span class="badge badge-status-late" style="font-size: 0.8rem; padding: 5px 12px;">
                                        <i class="fa-solid fa-clock"></i> Late
                                    </span>
                                <?php elseif ($st === 'Leave'): ?>
                                    <span class="badge badge-status-leave" style="font-size: 0.8rem; padding: 5px 12px;">
                                        <i class="fa-solid fa-envelope-open-text"></i> Leave
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Check-in Time -->
                            <td>
                                <span style="font-weight: 700; color: var(--dark); font-size: 0.9rem;">
                                    <?= $timeStr; ?>
                                </span>
                            </td>

                            <!-- Notes -->
                            <td>
                                <?php if (!empty($log['notes'])): ?>
                                    <span style="font-size: 0.85rem; color: var(--text-main);">
                                        <?= e($log['notes']); ?>
                                    </span>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 0.82rem; font-style: italic;">
                                        &mdash;
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Recorded By -->
                            <td style="font-size: 0.82rem; color: var(--text-muted);">
                                <i class="fa-solid fa-user-shield" style="margin-right: 4px; color: var(--primary);"></i>
                                <?= e($log['recorded_by'] ?: 'Admin'); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
