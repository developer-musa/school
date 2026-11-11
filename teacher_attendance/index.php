<?php
/**
 * Teacher Attendance System - Overview Dashboard
 * Displays daily attendance status for all teachers (Admin / Principal view)
 * Redirects teachers to their personal attendance records
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Allow Admin or Teacher
require_auth();

// If logged-in user is a Teacher, direct them to their personal attendance page
if (is_teacher()) {
    header('Location: ' . BASE_URL . '/teacher_attendance/my_attendance.php');
    exit;
}

$pageTitle = 'Teacher Attendance Overview';
$activePage = 'teacher_attendance_dashboard';

$selectedDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

$dateFormatted = date('l, F j, Y', strtotime($selectedDate));
$isToday = ($selectedDate === date('Y-m-d'));
$prevDate = date('Y-m-d', strtotime($selectedDate . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($selectedDate . ' +1 day'));
$isFutureDate = ($selectedDate > date('Y-m-d'));

$filterStatus = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');

try {
    // 1. Fetch overall counts for all active teachers
    $totalTeachersStmt = $pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'Active'");
    $totalActiveTeachers = (int)$totalTeachersStmt->fetchColumn();

    // 2. Fetch daily attendance statistics for the selected date
    $statsStmt = $pdo->prepare("
        SELECT 
            COUNT(*) AS total_recorded,
            SUM(CASE WHEN ta.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
            SUM(CASE WHEN ta.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
            SUM(CASE WHEN ta.status = 'Late' THEN 1 ELSE 0 END) AS late_count,
            SUM(CASE WHEN ta.status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
        FROM teacher_attendance ta
        INNER JOIN teachers t ON ta.teacher_id = t.id
        WHERE ta.attendance_date = :dt AND t.status = 'Active'
    ");
    $statsStmt->execute([':dt' => $selectedDate]);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    $presentCount = (int)($stats['present_count'] ?? 0);
    $absentCount = (int)($stats['absent_count'] ?? 0);
    $lateCount = (int)($stats['late_count'] ?? 0);
    $leaveCount = (int)($stats['leave_count'] ?? 0);
    $totalRecorded = (int)($stats['total_recorded'] ?? 0);
    $unmarkedCount = max(0, $totalActiveTeachers - $totalRecorded);

    $attendanceRate = 0;
    if ($totalRecorded > 0) {
        $attendanceRate = round((($presentCount + $lateCount) / $totalRecorded) * 100, 1);
    }

    // 3. Build query for teacher attendance list
    $where = ["t.status = 'Active'"];
    $params = [':dt' => $selectedDate];

    if ($filterStatus !== '') {
        if ($filterStatus === 'Unmarked') {
            $where[] = "ta.id IS NULL";
        } elseif (in_array($filterStatus, ['Present', 'Absent', 'Late', 'Leave'], true)) {
            $where[] = "ta.status = :st";
            $params[':st'] = $filterStatus;
        }
    }

    if ($search !== '') {
        $where[] = "(t.teacher_name LIKE :kw OR t.email LIKE :kw OR t.subject LIKE :kw OR t.phone LIKE :kw)";
        $params[':kw'] = "%{$search}%";
    }

    $whereSql = implode(' AND ', $where);

    $teachersStmt = $pdo->prepare("
        SELECT 
            t.id, t.teacher_name, t.gender, t.phone, t.email, t.subject, t.qualification, t.teacher_photo,
            ta.id AS attendance_id,
            ta.status AS attendance_status,
            ta.check_in_time,
            ta.notes,
            ta.recorded_by,
            ta.updated_at
        FROM teachers t
        LEFT JOIN teacher_attendance ta ON ta.teacher_id = t.id AND ta.attendance_date = :dt
        WHERE {$whereSql}
        ORDER BY t.teacher_name ASC
    ");
    $teachersStmt->execute($params);
    $teacherRoster = $teachersStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    set_flash('danger', 'Database query error: ' . $e->getMessage());
    $teacherRoster = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Render Flash Messages -->
<?= render_flash(); ?>

<!-- Page Header & Action Bar -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-user-clock" style="color: var(--primary);"></i>
                <span>Teacher Attendance Dashboard</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Daily faculty attendance tracking, check-in timestamps, and absence management.
            </p>
        </div>

        <!-- Date Controls & Action Buttons -->
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 4px; background: #f8fafc; padding: 4px; border-radius: var(--radius-md); border: 1px solid #e2e8f0;">
                <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($prevDate); ?><?= $filterStatus ? '&status=' . urlencode($filterStatus) : ''; ?>" 
                   class="btn btn-sm btn-secondary" title="Previous Day" style="padding: 6px 10px; height: 36px;">
                    <i class="fa-solid fa-chevron-left"></i>
                </a>

                <form method="GET" action="<?= BASE_URL; ?>/teacher_attendance/index.php" style="display: inline-block;">
                    <?php if ($filterStatus): ?>
                        <input type="hidden" name="status" value="<?= e($filterStatus); ?>">
                    <?php endif; ?>
                    <input type="date" name="date" class="form-control" value="<?= e($selectedDate); ?>" 
                           max="<?= date('Y-m-d'); ?>" style="height: 36px; font-weight: 700; border: none; background: transparent; padding: 0 8px;"
                           onchange="this.form.submit()">
                </form>

                <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($nextDate); ?><?= $filterStatus ? '&status=' . urlencode($filterStatus) : ''; ?>" 
                   class="btn btn-sm btn-secondary <?= $isFutureDate || $isToday ? 'disabled' : ''; ?>" 
                   title="Next Day" style="padding: 6px 10px; height: 36px;" <?= $isFutureDate || $isToday ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>
                    <i class="fa-solid fa-chevron-right"></i>
                </a>

                <?php if (!$isToday): ?>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/index.php" class="btn btn-sm btn-outline-primary" style="height: 36px; padding: 6px 10px; font-weight: 700;">
                        Today
                    </a>
                <?php endif; ?>
            </div>

            <a href="<?= BASE_URL; ?>/teacher_attendance/mark.php?date=<?= urlencode($selectedDate); ?>" class="btn btn-primary btn-sm" style="height: 38px;">
                <i class="fa-solid fa-calendar-plus"></i> Mark Attendance
            </a>

            <a href="<?= BASE_URL; ?>/teacher_attendance/reports.php?date=<?= urlencode($selectedDate); ?>" class="btn btn-secondary btn-sm" style="height: 38px;">
                <i class="fa-solid fa-file-waveform"></i> Reports
            </a>

            <a href="<?= BASE_URL; ?>/teacher_attendance/register.php" class="btn btn-secondary btn-sm" style="height: 38px;">
                <i class="fa-solid fa-table-list"></i> Monthly Register
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     KPI STATS CARDS
     ======================================================================== -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); margin-bottom: 24px;">
    <!-- Total Active -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Faculty Roster</div>
            <div class="stat-value" style="color: var(--dark);"><?= $totalActiveTeachers; ?></div>
            <div class="stat-sub">Active Teachers</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-chalkboard-user"></i>
        </div>
    </div>

    <!-- Present -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Present</div>
            <div class="stat-value" style="color: var(--success);"><?= $presentCount; ?></div>
            <div class="stat-sub"><?= $dateFormatted; ?></div>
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
            <div class="stat-sub">Unexcused Absence</div>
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
            <div class="stat-sub">Arrived After 08:00 AM</div>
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
            <div class="stat-sub">Official Leave</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-calendar-day"></i>
        </div>
    </div>

    <!-- Attendance Rate -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Turnout Rate</div>
            <div class="stat-value" style="color: var(--primary);"><?= $attendanceRate; ?>%</div>
            <div class="stat-sub"><?= $totalRecorded; ?> / <?= $totalActiveTeachers; ?> Recorded</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-percent"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     TEACHER ATTENDANCE ROSTER TABLE
     ======================================================================== -->
<div class="card">
    <div class="card-header" style="flex-wrap: wrap; gap: 14px;">
        <div class="card-title">
            <i class="fa-solid fa-users-gear"></i>
            <span>Daily Faculty Roster &mdash; <?= $dateFormatted; ?></span>
        </div>

        <!-- Filter Pills & Search -->
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <!-- Status Filter Tabs -->
            <div style="display: inline-flex; background: #f1f5f9; padding: 3px; border-radius: var(--radius-md); border: 1px solid #e2e8f0;">
                <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?>" 
                   class="btn btn-sm" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; <?= ($filterStatus === '') ? 'background: var(--primary); color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                    All (<?= $totalActiveTeachers; ?>)
                </a>
                <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?>&status=Present" 
                   class="btn btn-sm" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; <?= ($filterStatus === 'Present') ? 'background: var(--success); color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                    Present (<?= $presentCount; ?>)
                </a>
                <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?>&status=Absent" 
                   class="btn btn-sm" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; <?= ($filterStatus === 'Absent') ? 'background: var(--danger); color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                    Absent (<?= $absentCount; ?>)
                </a>
                <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?>&status=Late" 
                   class="btn btn-sm" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; <?= ($filterStatus === 'Late') ? 'background: var(--warning); color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                    Late (<?= $lateCount; ?>)
                </a>
                <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?>&status=Leave" 
                   class="btn btn-sm" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; <?= ($filterStatus === 'Leave') ? 'background: #6366f1; color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                    Leave (<?= $leaveCount; ?>)
                </a>
                <?php if ($unmarkedCount > 0): ?>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?>&status=Unmarked" 
                       class="btn btn-sm" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; <?= ($filterStatus === 'Unmarked') ? 'background: #64748b; color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                        Unmarked (<?= $unmarkedCount; ?>)
                    </a>
                <?php endif; ?>
            </div>

            <!-- Search Field -->
            <form method="GET" action="<?= BASE_URL; ?>/teacher_attendance/index.php" style="display: flex; gap: 6px;">
                <input type="hidden" name="date" value="<?= e($selectedDate); ?>">
                <?php if ($filterStatus): ?>
                    <input type="hidden" name="status" value="<?= e($filterStatus); ?>">
                <?php endif; ?>
                <input type="text" name="search" class="form-control" placeholder="Search teacher..." 
                       value="<?= e($search); ?>" style="height: 34px; font-size: 0.85rem; width: 180px;">
                <button type="submit" class="btn btn-secondary btn-sm" style="height: 34px;">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>
                <?php if ($search !== ''): ?>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/index.php?date=<?= urlencode($selectedDate); ?><?= $filterStatus ? '&status=' . urlencode($filterStatus) : ''; ?>" 
                       class="btn btn-secondary btn-sm" title="Clear search" style="height: 34px;">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Table Roster -->
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th style="width: 50px; text-align: center;">#</th>
                    <th style="min-width: 260px;">Faculty Member</th>
                    <th style="min-width: 140px;">Subject / Dept</th>
                    <th style="min-width: 130px; text-align: center;">Status</th>
                    <th style="min-width: 120px;">Check-In Time</th>
                    <th style="min-width: 220px;">Notes / Remarks</th>
                    <th style="min-width: 130px; text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($teacherRoster)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                            <i class="fa-solid fa-user-slash" style="font-size: 2rem; color: #cbd5e1; margin-bottom: 10px; display: block;"></i>
                            No teacher records found matching your filter criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($teacherRoster as $idx => $t): ?>
                        <?php
                        $st = $t['attendance_status'];
                        $avatarUrl = get_teacher_avatar($t['teacher_photo']);
                        $initial = !empty($t['teacher_name']) ? strtoupper($t['teacher_name'][0]) : 'T';
                        $checkInFormatted = !empty($t['check_in_time']) ? date('h:i A', strtotime($t['check_in_time'])) : '&mdash;';
                        ?>
                        <tr>
                            <td style="text-align: center; font-weight: 700; color: var(--text-muted);">
                                <?= $idx + 1; ?>
                            </td>

                            <!-- Teacher Info -->
                            <td>
                                <div style="display: flex; align-items: center; gap: 12px;">
                                    <div style="width: 42px; height: 42px; border-radius: 50%; overflow: hidden; background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%); display: flex; align-items: center; justify-content: center; flex-shrink: 0; border: 1.5px solid #c7d2fe;">
                                        <?php if ($avatarUrl): ?>
                                            <img src="<?= $avatarUrl; ?>" alt="<?= e($t['teacher_name']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                        <?php else: ?>
                                            <span style="font-weight: 800; font-size: 1rem; color: var(--primary);"><?= $initial; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <a href="<?= BASE_URL; ?>/teachers/view.php?id=<?= $t['id']; ?>" style="font-weight: 800; color: var(--dark); text-decoration: none; font-size: 0.95rem;">
                                            <?= e($t['teacher_name']); ?>
                                        </a>
                                        <div style="font-size: 0.78rem; color: var(--text-muted); display: flex; align-items: center; gap: 8px; margin-top: 2px;">
                                            <span>ID: #<?= $t['id']; ?></span>
                                            <span>&bull;</span>
                                            <span><?= e($t['phone'] ?: 'No Phone'); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- Subject / Dept -->
                            <td>
                                <span class="badge badge-primary"><?= e($t['subject']); ?></span>
                                <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 3px;">
                                    <?= e($t['qualification']); ?>
                                </div>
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
                                <?php else: ?>
                                    <span class="badge badge-secondary" style="font-size: 0.8rem; padding: 5px 12px; background: #e2e8f0; color: #64748b;">
                                        <i class="fa-regular fa-circle-question"></i> Unmarked
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Check-in Time -->
                            <td>
                                <span style="font-weight: 700; color: var(--dark); font-size: 0.9rem;">
                                    <?= $checkInFormatted; ?>
                                </span>
                            </td>

                            <!-- Notes / Remarks -->
                            <td>
                                <?php if (!empty($t['notes'])): ?>
                                    <span style="font-size: 0.84rem; color: var(--text-main);">
                                        <?= e($t['notes']); ?>
                                    </span>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 0.82rem; font-style: italic;">
                                        &mdash;
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Action Buttons -->
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 6px; justify-content: flex-end;">
                                    <a href="<?= BASE_URL; ?>/teacher_attendance/mark.php?date=<?= urlencode($selectedDate); ?>&teacher_id=<?= $t['id']; ?>" 
                                       class="btn btn-sm <?= $st ? 'btn-secondary' : 'btn-primary'; ?>" title="<?= $st ? 'Edit Attendance' : 'Mark Attendance'; ?>" style="padding: 5px 10px;">
                                        <i class="fa-solid <?= $st ? 'fa-pen-to-square' : 'fa-clipboard-check'; ?>"></i>
                                    </a>

                                    <a href="<?= BASE_URL; ?>/teacher_attendance/reports.php?view=teacher&teacher_id=<?= $t['id']; ?>" 
                                       class="btn btn-sm btn-secondary" title="View History" style="padding: 5px 10px;">
                                        <i class="fa-solid fa-chart-line"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
