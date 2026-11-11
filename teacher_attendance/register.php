<?php
/**
 * Teacher Attendance System - Monthly Teacher Attendance Register
 * Displays a complete monthly attendance register in grid layout matching the official reference design:
 * Teacher Name in first column, calendar dates 1..N horizontally, attendance statuses (P, A, L, LV, -),
 * per-teacher monthly summary totals, daily bottom totals, and landscape print export.
 * Supports viewing Previous 12 Months Records (current month + previous 11 months) dynamically.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Allow either Admin or Teacher
require_auth();

$pageTitle = 'Monthly Teacher Attendance Register';
$activePage = 'teacher_attendance_register';

$currentUser = get_logged_in_user();
$isTeacher = is_teacher();
$isAdmin = is_admin();
$teacherId = $isTeacher ? (int)($_SESSION['teacher_id'] ?? 0) : 0;

// 1. Generate Previous 12 Months Records (Current Month + Previous 11 Months, descending order)
$previous12Months = [];
$baseDate = new DateTime('first day of this month');
for ($i = 0; $i < 12; $i++) {
    $dt = (clone $baseDate)->modify("-{$i} month");
    $val = $dt->format('Y-m');
    $isCurrent = ($i === 0);
    $previous12Months[] = [
        'value'       => $val,
        'year'        => (int)$dt->format('Y'),
        'month'       => (int)$dt->format('m'),
        'label'       => $dt->format('F Y') . ($isCurrent ? ' (Current Month)' : ''),
        'short_label' => $dt->format('M Y'),
        'is_current'  => $isCurrent
    ];
}

// 2. Filter Inputs: Month & Year (via month_year or separate month & year parameters)
if (isset($_GET['month_year']) && preg_match('/^(\d{4})-(\d{2})$/', trim($_GET['month_year']), $matches)) {
    $selectedYear = (int)$matches[1];
    $selectedMonth = (int)$matches[2];
} elseif (isset($_GET['year']) && isset($_GET['month'])) {
    $selectedYear = (int)$_GET['year'];
    $selectedMonth = (int)$_GET['month'];
} else {
    $selectedYear = (int)$previous12Months[0]['year'];
    $selectedMonth = (int)$previous12Months[0]['month'];
}

if ($selectedYear < 2000 || $selectedYear > 2099) {
    $selectedYear = (int)$previous12Months[0]['year'];
}
if ($selectedMonth < 1 || $selectedMonth > 12) {
    $selectedMonth = (int)$previous12Months[0]['month'];
}

$monthYearFormatted = sprintf('%04d-%02d', $selectedYear, $selectedMonth);
$monthName = date('F', mktime(0, 0, 0, $selectedMonth, 1, $selectedYear));
$monthYearHeading = "{$monthName} {$selectedYear}";

// Teacher Filters & Search
if ($isTeacher) {
    // Teachers are strictly restricted to their own record
    $filterTeacherId = $teacherId;
    $filterStatus = '';
    $search = '';
} else {
    // Admin can view all or filter by teacher
    $filterTeacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
    $filterStatus = trim($_GET['status'] ?? '');
    $search = trim($_GET['search'] ?? '');
}

// 3. Generate correct days in selected month (28/29 for Feb, 30 for Apr/Jun/Sep/Nov, 31 for others)
$daysInMonth = (int)date('t', strtotime("{$selectedYear}-{$selectedMonth}-01"));
$startDate = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
$endDate = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $daysInMonth);

// Build Day Metadata (Day Number, Day Letter, Weekend status)
$monthDays = [];
for ($d = 1; $d <= $daysInMonth; $d++) {
    $ts = mktime(0, 0, 0, $selectedMonth, $d, $selectedYear);
    $w = (int)date('w', $ts); // 0 = Sunday, 5 = Friday, 6 = Saturday
    $monthDays[$d] = [
        'day' => $d,
        'date' => sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $d),
        'dow_short' => date('D', $ts),
        'dow_letter' => substr(date('D', $ts), 0, 1),
        'is_sunday' => ($w === 0),
        'is_weekend' => ($w === 0 || $w === 6)
    ];
}

// 4. Fetch Teachers List and Records
$teachers = [];
$allTeachersList = [];
$attendanceMap = [];
$dailyStats = [];
for ($d = 1; $d <= $daysInMonth; $d++) {
    $dailyStats[$d] = [
        'present' => 0,
        'absent' => 0,
        'late' => 0,
        'leave' => 0,
        'marked' => 0
    ];
}

$registerStats = [
    'total_teachers' => 0,
    'total_records'  => 0,
    'total_present'  => 0,
    'total_absent'   => 0,
    'total_late'     => 0,
    'total_leave'    => 0,
    'avg_attendance' => 0
];

try {
    // Fetch all active teachers for filter dropdown (if Admin)
    if ($isAdmin) {
        $allTeachersList = $pdo->query("
            SELECT id, teacher_name, subject 
            FROM teachers 
            WHERE status = 'Active' 
            ORDER BY teacher_name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Query teachers to be displayed
    $tWhere = ["status = 'Active'"];
    $tParams = [];

    if ($filterTeacherId > 0) {
        $tWhere[] = "id = :tid";
        $tParams[':tid'] = $filterTeacherId;
    }

    if ($search !== '' && $isAdmin) {
        $tWhere[] = "(teacher_name LIKE :kw OR subject LIKE :kw OR phone LIKE :kw)";
        $tParams[':kw'] = "%{$search}%";
    }

    $tSql = "SELECT id, teacher_name, subject, phone, email, qualification, teacher_photo 
             FROM teachers 
             WHERE " . implode(' AND ', $tWhere) . " 
             ORDER BY teacher_name ASC";
    $tStmt = $pdo->prepare($tSql);
    $tStmt->execute($tParams);
    $teachers = $tStmt->fetchAll(PDO::FETCH_ASSOC);
    $registerStats['total_teachers'] = count($teachers);

    // 5. Fetch Actual Attendance Records for Selected Teachers and Month
    $attWhere = [
        "attendance_date >= :sdate",
        "attendance_date <= :edate"
    ];
    $attParams = [
        ':sdate' => $startDate,
        ':edate' => $endDate
    ];

    if ($filterTeacherId > 0) {
        $attWhere[] = "teacher_id = :tid";
        $attParams[':tid'] = $filterTeacherId;
    }

    if ($filterStatus !== '') {
        $attWhere[] = "status = :st";
        $attParams[':st'] = $filterStatus;
    }

    $attSql = "SELECT teacher_id, attendance_date, status, check_in_time, notes, DAY(attendance_date) AS att_day
               FROM teacher_attendance
               WHERE " . implode(' AND ', $attWhere);
    $attStmt = $pdo->prepare($attSql);
    $attStmt->execute($attParams);
    $attRows = $attStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($attRows as $row) {
        $tid = (int)$row['teacher_id'];
        $day = (int)$row['att_day'];
        $st = $row['status']; // 'Present', 'Absent', 'Late', 'Leave'

        $attendanceMap[$tid][$day] = [
            'status' => $st,
            'time'   => $row['check_in_time'],
            'notes'  => $row['notes']
        ];

        $dailyStats[$day]['marked']++;
        $registerStats['total_records']++;

        if ($st === 'Present') {
            $dailyStats[$day]['present']++;
            $registerStats['total_present']++;
        } elseif ($st === 'Absent') {
            $dailyStats[$day]['absent']++;
            $registerStats['total_absent']++;
        } elseif ($st === 'Late') {
            $dailyStats[$day]['late']++;
            $registerStats['total_late']++;
        } elseif ($st === 'Leave') {
            $dailyStats[$day]['leave']++;
            $registerStats['total_leave']++;
        }
    }

    if ($registerStats['total_records'] > 0) {
        $registerStats['avg_attendance'] = round(
            (($registerStats['total_present'] + $registerStats['total_late']) / $registerStats['total_records']) * 100,
            1
        );
    }
} catch (PDOException $e) {
    set_flash('danger', 'Error loading monthly teacher attendance register: ' . $e->getMessage());
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Render Flash Messages -->
<?= render_flash(); ?>

<!-- ========================================================================
     PRINT-ONLY REGISTER HEADER (Visible only during window.print())
     ======================================================================== -->
<div class="print-only-register-header" style="display: none;">
    <div style="text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 12px;">
        <h2 style="margin: 0; font-size: 1.4rem; text-transform: uppercase; color: #0f172a; letter-spacing: 0.05em;">EduManage School Management System</h2>
        <h3 style="margin: 4px 0 0; font-size: 1.15rem; font-weight: 700; color: #1e293b; text-transform: uppercase;">Monthly Faculty Attendance Register</h3>
    </div>
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; font-size: 0.88rem; font-weight: 600; color: #334155;">
        <div><span>Month &amp; Year:</span> <strong style="color: #0f172a;"><?= e($monthYearHeading); ?></strong></div>
        <div><span>Faculty Scope:</span> <strong style="color: #0f172a;"><?= ($filterTeacherId > 0 && !empty($teachers)) ? e($teachers[0]['teacher_name']) : 'All Faculty Members'; ?></strong></div>
        <div><span>Faculty on Roll:</span> <strong style="color: #0f172a;"><?= count($teachers); ?></strong></div>
        <div><span>Printed On:</span> <strong style="color: #0f172a;"><?= date('d M Y'); ?></strong></div>
    </div>
</div>

<!-- ========================================================================
     TOP CONTROL BAR (Screen Only)
     ======================================================================== -->
<div class="card no-print" style="margin-bottom: 20px;">
    <div class="card-body" style="padding: 16px 20px;">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px;">
            <div>
                <h1 style="font-size: 1.35rem; font-weight: 700; color: var(--text-color); margin: 0 0 4px; display: flex; align-items: center; gap: 10px;">
                    <i class="fa-solid fa-table-list" style="color: var(--primary);"></i>
                    <span>Monthly Teacher Attendance Register</span>
                </h1>
                <p style="margin: 0; font-size: 0.85rem; color: #64748b;">
                    Official faculty register sheet &bull; Viewing <strong><?= e($monthYearHeading); ?></strong> &bull; <?= ($filterTeacherId > 0 && !empty($teachers)) ? 'Faculty: <strong>' . e($teachers[0]['teacher_name']) . '</strong>' : '<strong>All Faculty Members</strong>'; ?>
                </p>
            </div>

            <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                <button type="button" class="btn btn-primary btn-sm" onclick="window.print();" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-print"></i>
                    <span>Print Monthly Register</span>
                </button>
                <?php if ($isAdmin): ?>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/mark.php" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-calendar-plus"></i>
                        <span>Mark Attendance</span>
                    </a>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/reports.php" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-file-waveform"></i>
                        <span>Reports</span>
                    </a>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/index.php" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-house-user"></i>
                        <span>Overview</span>
                    </a>
                <?php else: ?>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/my_attendance.php" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-id-badge"></i>
                        <span>My Attendance</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================
     PREVIOUS 12 MONTHS HISTORY QUICK SELECTOR STRIP (Screen Only)
     ======================================================================== -->
<div class="card no-print" style="margin-bottom: 20px; border: 1px solid #e2e8f0;">
    <div class="card-body" style="padding: 12px 18px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
            <div style="font-size: 0.82rem; font-weight: 700; color: #1e293b; display: flex; align-items: center; gap: 7px;">
                <i class="fa-solid fa-clock-rotate-left" style="color: var(--primary);"></i>
                <span>Previous 12 Months Records (<?= e($previous12Months[11]['short_label']); ?> &mdash; <?= e($previous12Months[0]['short_label']); ?>)</span>
            </div>
            <div style="font-size: 0.78rem; color: #64748b;">
                Click any month to switch instantly &bull; <?= $isAdmin ? 'Scope: <strong>' . ($filterTeacherId > 0 && !empty($teachers) ? e($teachers[0]['teacher_name']) : 'All Teachers') . '</strong>' : 'Locked to your profile'; ?>
            </div>
        </div>
        <div class="history-pills-bar" style="display: flex; gap: 6px; overflow-x: auto; padding-bottom: 4px;">
            <?php foreach ($previous12Months as $pm): ?>
                <?php
                $isPillActive = ($monthYearFormatted === $pm['value']);
                $pillParams = ['month_year' => $pm['value']];
                if ($isAdmin && $filterTeacherId > 0) $pillParams['teacher_id'] = $filterTeacherId;
                if ($filterStatus !== '') $pillParams['status'] = $filterStatus;
                $pillHref = BASE_URL . '/teacher_attendance/register.php?' . http_build_query($pillParams);
                ?>
                <a href="<?= $pillHref; ?>" 
                   class="history-month-pill <?= $isPillActive ? 'active-pill' : ''; ?>"
                   title="View <?= e($pm['label']); ?>">
                    <span><?= e($pm['short_label']); ?></span>
                    <?php if ($pm['is_current']): ?>
                        <span class="pill-dot" title="Current Month"></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ========================================================================
     FILTERS CARD (Screen Only)
     ======================================================================== -->
<div class="card no-print" style="margin-bottom: 24px;">
    <div class="card-body" style="padding: 18px 20px;">
        <form method="GET" action="<?= BASE_URL; ?>/teacher_attendance/register.php" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;">
            
            <!-- Previous 12 Months Records Dropdown -->
            <div style="flex: 2 1 260px; min-width: 240px;">
                <label for="monthYearSelect" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px;">
                    <i class="fa-solid fa-clock-rotate-left" style="color: var(--primary);"></i> Previous 12 Months Records
                </label>
                <select name="month_year" id="monthYearSelect" class="form-control" style="height: 38px; font-size: 0.88rem; font-weight: 600;">
                    <?php 
                    $in12List = false;
                    foreach ($previous12Months as $pm): 
                        if ($monthYearFormatted === $pm['value']) $in12List = true;
                    ?>
                        <option value="<?= $pm['value']; ?>" <?= ($monthYearFormatted === $pm['value']) ? 'selected' : ''; ?>>
                            <?= e($pm['label']); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if (!$in12List): ?>
                        <option value="<?= $monthYearFormatted; ?>" selected>
                            <?= e($monthYearHeading); ?> (Custom / Older History)
                        </option>
                    <?php endif; ?>
                </select>
            </div>

            <!-- Teacher Selector (Admin can view all or specific; Teacher locked) -->
            <?php if ($isAdmin): ?>
                <div style="flex: 2 1 220px; min-width: 200px;">
                    <label for="teacherSelect" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px;">
                        <i class="fa-solid fa-chalkboard-user" style="color: var(--primary);"></i> Teacher
                    </label>
                    <select name="teacher_id" id="teacherSelect" class="form-control" style="height: 38px; font-size: 0.88rem; font-weight: 500;">
                        <option value="0">All Faculty Members</option>
                        <?php foreach ($allTeachersList as $t): ?>
                            <option value="<?= $t['id']; ?>" <?= ($filterTeacherId === (int)$t['id']) ? 'selected' : ''; ?>>
                                <?= e($t['teacher_name']); ?> (<?= e($t['subject'] ?: 'Faculty'); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Status Filter -->
                <div style="flex: 1 1 140px; min-width: 130px;">
                    <label for="statusSelect" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px;">
                        <i class="fa-solid fa-filter" style="color: var(--primary);"></i> Status
                    </label>
                    <select name="status" id="statusSelect" class="form-control" style="height: 38px; font-size: 0.88rem; font-weight: 500;">
                        <option value="">All Statuses</option>
                        <option value="Present" <?= ($filterStatus === 'Present') ? 'selected' : ''; ?>>Present</option>
                        <option value="Absent" <?= ($filterStatus === 'Absent') ? 'selected' : ''; ?>>Absent</option>
                        <option value="Late" <?= ($filterStatus === 'Late') ? 'selected' : ''; ?>>Late</option>
                        <option value="Leave" <?= ($filterStatus === 'Leave') ? 'selected' : ''; ?>>Leave</option>
                    </select>
                </div>

                <!-- Search Teacher Keyword -->
                <div style="flex: 1 1 160px; min-width: 140px;">
                    <label for="searchInput" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px;">
                        <i class="fa-solid fa-magnifying-glass" style="color: var(--primary);"></i> Search
                    </label>
                    <input type="text" name="search" id="searchInput" class="form-control" value="<?= e($search); ?>" placeholder="Name or subject..." style="height: 38px; font-size: 0.88rem;">
                </div>
            <?php else: ?>
                <!-- Locked Teacher View -->
                <div style="flex: 2 1 220px; min-width: 200px;">
                    <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px;">
                        <i class="fa-solid fa-chalkboard-user" style="color: var(--primary);"></i> Teacher
                    </label>
                    <input type="text" class="form-control" value="<?= e($currentUser['name'] ?? 'My Profile'); ?> (Your Record)" readonly style="height: 38px; font-size: 0.88rem; background: #f8fafc; font-weight: 600;">
                </div>
            <?php endif; ?>

            <!-- Action Buttons -->
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary" style="height: 38px; padding: 0 18px; font-size: 0.88rem; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <span>View Register</span>
                </button>
                <a href="<?= BASE_URL; ?>/teacher_attendance/register.php" class="btn btn-secondary" title="Reset to Current Month" style="height: 38px; padding: 0 14px; font-size: 0.88rem; display: inline-flex; align-items: center;">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            </div>

        </form>
    </div>
</div>

<!-- ========================================================================
     REGISTER SUMMARY KPI BAR & LEGEND (Screen Only)
     ======================================================================== -->
<div class="no-print" style="margin-bottom: 20px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px;">
    <!-- Register Meta Badges -->
    <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
        <span class="badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; font-size: 0.82rem; padding: 6px 12px; font-weight: 600;">
            <i class="fa-solid fa-chalkboard-user" style="color: var(--primary); margin-right: 4px;"></i> Faculty on Roll: <?= count($teachers); ?>
        </span>
        <span class="badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; font-size: 0.82rem; padding: 6px 12px; font-weight: 600;">
            <i class="fa-solid fa-calendar-check" style="color: #0284c7; margin-right: 4px;"></i> Days in Month: <?= $daysInMonth; ?>
        </span>
        <span class="badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; font-size: 0.82rem; padding: 6px 12px; font-weight: 600;">
            <i class="fa-solid fa-chart-line" style="color: #10b981; margin-right: 4px;"></i> Avg Attendance: <?= $registerStats['avg_attendance']; ?>%
        </span>
    </div>

    <!-- Attendance Status Legend -->
    <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 0.8rem; background: #ffffff; padding: 6px 12px; border-radius: var(--radius-md); border: 1px solid #e2e8f0; box-shadow: var(--shadow-sm);">
        <span style="font-weight: 700; color: #475569; margin-right: 4px;">Key:</span>
        <span style="display: inline-flex; align-items: center; gap: 4px;">
            <span class="reg-badge reg-badge-p">P</span> Present
        </span>
        <span style="display: inline-flex; align-items: center; gap: 4px;">
            <span class="reg-badge reg-badge-a">A</span> Absent
        </span>
        <span style="display: inline-flex; align-items: center; gap: 4px;">
            <span class="reg-badge reg-badge-l">L</span> Late
        </span>
        <span style="display: inline-flex; align-items: center; gap: 4px;">
            <span class="reg-badge reg-badge-lv">LV</span> Leave
        </span>
        <span style="display: inline-flex; align-items: center; gap: 4px; color: #64748b;">
            <span class="reg-badge reg-badge-dash">-</span> No Record
        </span>
    </div>
</div>

<!-- ========================================================================
     MONTHLY TEACHER ATTENDANCE REGISTER TABLE
     ======================================================================== -->
<div class="card register-card" style="margin-bottom: 30px;">
    <div class="card-header register-card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 12px 18px; display: flex; justify-content: space-between; align-items: center;">
        <div style="font-weight: 700; font-size: 0.95rem; color: #0f172a; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-calendar-days" style="color: var(--primary);"></i>
            <span>Faculty Register Sheet &mdash; <?= e($monthYearHeading); ?></span>
        </div>
        <div class="no-print" style="font-size: 0.8rem; color: #64748b;">
            <i class="fa-solid fa-arrows-left-right"></i> Scroll horizontally to view all <?= $daysInMonth; ?> dates
        </div>
    </div>

    <div class="card-body" style="padding: 0;">
        <?php if (empty($teachers)): ?>
            <div style="text-align: center; padding: 48px 20px;">
                <div style="width: 56px; height: 56px; border-radius: 50%; background: #fef2f2; color: #ef4444; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin: 0 auto 14px;">
                    <i class="fa-solid fa-user-slash"></i>
                </div>
                <h3 style="font-size: 1.1rem; color: #1e293b; margin: 0 0 6px;">No Teachers Found</h3>
                <p style="color: #64748b; font-size: 0.88rem; margin: 0 0 16px;">
                    No active faculty members were found matching your current filter criteria.
                </p>
                <?php if ($isAdmin): ?>
                    <a href="<?= BASE_URL; ?>/teachers/add.php" class="btn btn-primary btn-sm no-print">
                        <i class="fa-solid fa-user-plus"></i> Add Teacher
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="register-table-wrapper" style="overflow-x: auto; width: 100%;">
                <table class="register-table">
                    <thead>
                        <tr>
                            <!-- Column 1: Serial No -->
                            <th class="col-sticky col-sticky-sr" style="width: 44px; min-width: 44px; max-width: 44px;">
                                Sr#
                            </th>

                            <!-- Column 2: Teacher Name -->
                            <th class="col-sticky col-sticky-name" style="min-width: 190px; text-align: left;">
                                Teacher Name
                            </th>

                            <!-- Date Columns: 1 to N -->
                            <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                                <?php 
                                $dayInfo = $monthDays[$d];
                                $thClass = 'col-date';
                                if ($dayInfo['is_sunday']) {
                                    $thClass .= ' is-sunday';
                                } elseif ($dayInfo['is_weekend']) {
                                    $thClass .= ' is-weekend';
                                }
                                ?>
                                <th class="<?= $thClass; ?>" title="<?= $dayInfo['date']; ?> (<?= $dayInfo['dow_short']; ?>)">
                                    <span class="day-letter"><?= $dayInfo['dow_letter']; ?></span>
                                    <span class="day-number"><?= $d; ?></span>
                                </th>
                            <?php endfor; ?>

                            <!-- Summary Columns -->
                            <th class="col-summary col-p" title="Total Present">P</th>
                            <th class="col-summary col-a" title="Total Absent">A</th>
                            <th class="col-summary col-l" title="Total Late">L</th>
                            <th class="col-summary col-lv" title="Total Leave">LV</th>
                            <th class="col-summary col-tot" title="Total Recorded Days">Tot</th>
                            <th class="col-summary col-pct" title="Attendance Rate">%</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $srNo = 1; ?>
                        <?php foreach ($teachers as $tch): ?>
                            <?php
                            $tid = (int)$tch['id'];
                            $pCount = 0;
                            $aCount = 0;
                            $lCount = 0;
                            $lvCount = 0;
                            ?>
                            <tr class="teacher-row">
                                <!-- Sr No -->
                                <td class="col-sticky col-sticky-sr text-center font-mono">
                                    <?= $srNo++; ?>
                                </td>

                                <!-- Teacher Name with Subject / Dept Badge -->
                                <td class="col-sticky col-sticky-name">
                                    <div class="teacher-name-box">
                                        <div style="overflow: hidden;">
                                            <span class="teacher-name-text" title="<?= e($tch['teacher_name']); ?>">
                                                <?= e($tch['teacher_name']); ?>
                                            </span>
                                            <?php if (!empty($tch['subject'])): ?>
                                                <div style="font-size: 0.72rem; color: #64748b; font-weight: 500;">
                                                    <?= e($tch['subject']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="teacher-id-badge" title="Teacher ID">
                                            #T<?= str_pad($tch['id'], 3, '0', STR_PAD_LEFT); ?>
                                        </span>
                                    </div>
                                </td>

                                <!-- Date Cells: 1 to N -->
                                <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                                    <?php
                                    $dayInfo = $monthDays[$d];
                                    $att = $attendanceMap[$tid][$d] ?? null;
                                    $status = $att['status'] ?? null;
                                    $checkIn = $att['time'] ?? null;

                                    $tdClass = 'col-date-cell';
                                    if ($dayInfo['is_sunday']) {
                                        $tdClass .= ' is-sunday-cell';
                                    }

                                    $badgeClass = 'reg-badge-dash';
                                    $statusText = '-';
                                    $cellTitle = e($tch['teacher_name']) . " &bull; " . $dayInfo['date'] . ": " . ($status ?: 'No Attendance');

                                    if ($status === 'Present') {
                                        $pCount++;
                                        $badgeClass = 'reg-badge-p';
                                        $statusText = 'P';
                                        if ($checkIn) {
                                            $cellTitle .= " (In: " . date('g:i A', strtotime($checkIn)) . ")";
                                        }
                                    } elseif ($status === 'Absent') {
                                        $aCount++;
                                        $badgeClass = 'reg-badge-a';
                                        $statusText = 'A';
                                    } elseif ($status === 'Late') {
                                        $lCount++;
                                        $badgeClass = 'reg-badge-l';
                                        $statusText = 'L';
                                        if ($checkIn) {
                                            $cellTitle .= " (Late: " . date('g:i A', strtotime($checkIn)) . ")";
                                        }
                                    } elseif ($status === 'Leave') {
                                        $lvCount++;
                                        $badgeClass = 'reg-badge-lv';
                                        $statusText = 'LV';
                                    }
                                    ?>
                                    <td class="<?= $tdClass; ?>" title="<?= $cellTitle; ?>">
                                        <span class="reg-badge <?= $badgeClass; ?>"><?= $statusText; ?></span>
                                    </td>
                                <?php endfor; ?>

                                <!-- Summary Totals for this Teacher -->
                                <?php 
                                $teacherMarkedDays = $pCount + $aCount + $lCount + $lvCount;
                                $teacherPct = ($teacherMarkedDays > 0) 
                                    ? round((($pCount + $lCount) / $teacherMarkedDays) * 100, 1) 
                                    : 0;
                                ?>
                                <td class="col-summary col-p font-mono">
                                    <strong><?= $pCount; ?></strong>
                                </td>
                                <td class="col-summary col-a font-mono <?= ($aCount > 0) ? 'has-absent' : ''; ?>">
                                    <strong><?= $aCount; ?></strong>
                                </td>
                                <td class="col-summary col-l font-mono">
                                    <?= $lCount; ?>
                                </td>
                                <td class="col-summary col-lv font-mono">
                                    <?= $lvCount; ?>
                                </td>
                                <td class="col-summary col-tot font-mono text-muted">
                                    <?= $teacherMarkedDays; ?>
                                </td>
                                <td class="col-summary col-pct font-mono">
                                    <?php if ($teacherMarkedDays > 0): ?>
                                        <span class="pct-badge <?= ($teacherPct >= 80) ? 'pct-high' : (($teacherPct >= 60) ? 'pct-med' : 'pct-low'); ?>">
                                            <?= $teacherPct; ?>%
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                    <!-- Bottom Daily Summary Totals (Register Style) -->
                    <tfoot>
                        <!-- Row 1: Total Present -->
                        <tr class="tfoot-row tfoot-present">
                            <td class="col-sticky col-sticky-sr text-center font-mono">#</td>
                            <td class="col-sticky col-sticky-name">
                                <strong>Total Present</strong>
                            </td>
                            <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                                <td class="col-date-cell font-mono <?= ($monthDays[$d]['is_sunday']) ? 'is-sunday-cell' : ''; ?>">
                                    <strong style="color: #15803d;"><?= ($dailyStats[$d]['present'] > 0) ? $dailyStats[$d]['present'] : '-'; ?></strong>
                                </td>
                            <?php endfor; ?>
                            <td class="col-summary col-p font-mono">
                                <strong><?= $registerStats['total_present']; ?></strong>
                            </td>
                            <td colspan="5" class="text-muted font-mono" style="font-size: 0.75rem; text-align: left; padding-left: 6px;">
                                Monthly Present Total
                            </td>
                        </tr>

                        <!-- Row 2: Total Absent -->
                        <tr class="tfoot-row tfoot-absent">
                            <td class="col-sticky col-sticky-sr text-center font-mono">#</td>
                            <td class="col-sticky col-sticky-name">
                                <strong>Total Absent</strong>
                            </td>
                            <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                                <td class="col-date-cell font-mono <?= ($monthDays[$d]['is_sunday']) ? 'is-sunday-cell' : ''; ?>">
                                    <strong style="color: #b91c1c;"><?= ($dailyStats[$d]['absent'] > 0) ? $dailyStats[$d]['absent'] : '-'; ?></strong>
                                </td>
                            <?php endfor; ?>
                            <td class="col-summary col-a font-mono">
                                <strong><?= $registerStats['total_absent']; ?></strong>
                            </td>
                            <td colspan="5" class="text-muted font-mono" style="font-size: 0.75rem; text-align: left; padding-left: 6px;">
                                Monthly Absent Total
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================================================
     INLINE STYLES FOR REGISTER GRID, HISTORY PILLS & LANDSCAPE PRINT
     ======================================================================== -->
<style>
/* 12 Months History Pill Bar */
.history-pills-bar::-webkit-scrollbar {
    height: 5px;
}
.history-pills-bar::-webkit-scrollbar-track {
    background: #f1f5f9;
    border-radius: 4px;
}
.history-pills-bar::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 4px;
}
.history-pills-bar::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}

.history-month-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 13px;
    border-radius: var(--radius-md);
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    color: #334155;
    font-size: 0.8rem;
    font-weight: 600;
    white-space: nowrap;
    text-decoration: none;
    transition: var(--transition);
    flex-shrink: 0;
}

.history-month-pill:hover {
    background: #e2e8f0;
    color: #0f172a;
    border-color: #94a3b8;
}

.history-month-pill.active-pill {
    background: var(--primary);
    color: #ffffff;
    border-color: var(--primary);
    box-shadow: 0 2px 6px rgba(79, 70, 229, 0.3);
}

.pill-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #10b981;
    display: inline-block;
}

.history-month-pill.active-pill .pill-dot {
    background: #86efac;
}

/* Register Grid Layout */
.register-table-wrapper {
    position: relative;
    background: #ffffff;
    border-radius: 0 0 var(--radius-lg) var(--radius-lg);
}

.register-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.82rem;
    color: #1e293b;
}

.register-table th,
.register-table td {
    padding: 6px 4px;
    border-right: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    text-align: center;
    vertical-align: middle;
    white-space: nowrap;
}

.register-table thead th {
    background: #f8fafc;
    color: #475569;
    font-size: 0.75rem;
    font-weight: 700;
    border-top: 1px solid #e2e8f0;
    padding: 6px 2px;
}

/* Sticky First Columns for Horizontal Scrolling */
.col-sticky-sr {
    position: sticky;
    left: 0;
    background: #ffffff;
    z-index: 2;
    width: 44px;
    min-width: 44px;
    max-width: 44px;
    font-size: 0.78rem;
    color: #64748b;
    border-right: 1px solid #cbd5e1 !important;
}

.col-sticky-name {
    position: sticky;
    left: 44px;
    background: #ffffff;
    z-index: 2;
    min-width: 190px;
    max-width: 240px;
    text-align: left !important;
    padding-left: 10px !important;
    padding-right: 10px !important;
    border-right: 2px solid #cbd5e1 !important;
}

thead th.col-sticky-sr,
thead th.col-sticky-name {
    background: #f1f5f9 !important;
    z-index: 4;
}

tfoot td.col-sticky-sr,
tfoot td.col-sticky-name {
    background: #f8fafc !important;
    z-index: 3;
}

/* Teacher Name Cell Box */
.teacher-name-box {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    overflow: hidden;
}

.teacher-name-text {
    font-weight: 700;
    color: #0f172a;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    display: block;
}

.teacher-id-badge {
    background: #f1f5f9;
    color: #475569;
    border: 1px solid #e2e8f0;
    padding: 1px 6px;
    border-radius: 4px;
    font-size: 0.7rem;
    font-family: monospace;
    font-weight: 600;
    flex-shrink: 0;
}

/* Date Header Columns */
.col-date {
    width: 28px;
    min-width: 28px;
    max-width: 32px;
    padding: 4px 1px !important;
    line-height: 1.15;
}

.col-date .day-letter {
    display: block;
    font-size: 0.62rem;
    text-transform: uppercase;
    color: #94a3b8;
    font-weight: 600;
}

.col-date .day-number {
    display: block;
    font-size: 0.78rem;
    font-weight: 700;
    color: #1e293b;
}

.col-date.is-sunday {
    background: #fff1f2 !important;
}
.col-date.is-sunday .day-letter,
.col-date.is-sunday .day-number {
    color: #e11d48;
}

.col-date.is-weekend {
    background: #f8fafc;
}

/* Date Data Cells */
.col-date-cell {
    width: 28px;
    min-width: 28px;
    max-width: 32px;
    padding: 3px 1px !important;
}

.col-date-cell.is-sunday-cell {
    background-color: #fff1f2;
}

/* Status Badges */
.reg-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 4px;
    font-size: 0.72rem;
    font-weight: 700;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    user-select: none;
}

.reg-badge-p {
    background: #dcfce7;
    color: #15803d;
    border: 1px solid #bbf7d0;
}

.reg-badge-a {
    background: #fee2e2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}

.reg-badge-l {
    background: #ffedd5;
    color: #c2410c;
    border: 1px solid #fed7aa;
}

.reg-badge-lv {
    background: #e0e7ff;
    color: #3730a3;
    border: 1px solid #c7d2fe;
}

.reg-badge-dash {
    background: transparent;
    color: #cbd5e1;
    font-weight: 500;
}

/* Summary Columns at Right */
.col-summary {
    width: 34px;
    min-width: 34px;
    font-size: 0.78rem;
    padding: 4px 2px !important;
}

.col-p {
    background: #f0fdf4;
    color: #166534;
}

.col-a {
    background: #fef2f2;
    color: #991b1b;
}
.col-a.has-absent {
    background: #fee2e2;
    color: #b91c1c;
}

.col-l {
    background: #fff7ed;
    color: #9a3412;
}

.col-lv {
    background: #eff6ff;
    color: #1e40af;
}

.col-tot {
    background: #f8fafc;
    color: #475569;
}

.col-pct {
    background: #f8fafc;
    width: 48px;
    min-width: 48px;
}

.pct-badge {
    display: inline-block;
    padding: 2px 5px;
    border-radius: 4px;
    font-size: 0.72rem;
    font-weight: 700;
}

.pct-high {
    background: #dcfce7;
    color: #15803d;
}

.pct-med {
    background: #fef9c3;
    color: #854d0e;
}

.pct-low {
    background: #fee2e2;
    color: #991b1b;
}

/* Table Footer / Summary Rows */
tfoot tr.tfoot-row td {
    background: #f8fafc;
    font-size: 0.75rem;
    border-top: 2px solid #cbd5e1;
    padding: 5px 2px;
}

tfoot tr.tfoot-absent td {
    border-top: 1px solid #e2e8f0;
}

/* Zebra Hover */
.register-table tbody tr:hover td {
    background-color: #f1f5f9;
}
.register-table tbody tr:hover td.col-sticky-sr,
.register-table tbody tr:hover td.col-sticky-name {
    background-color: #e2e8f0;
}

/* ==========================================================================
   PRINT STYLESHEET (Landscape Register Sheet)
   ========================================================================== */
@media print {
    @page {
        size: landscape;
        margin: 6mm 6mm;
    }

    *, *:before, *:after {
        background: transparent !important;
        color: #000000 !important;
        box-shadow: none !important;
        text-shadow: none !important;
    }

    body {
        margin: 0 !important;
        padding: 0 !important;
        font-family: Arial, Helvetica, sans-serif !important;
        font-size: 9px !important;
        line-height: 1.15 !important;
        background: #ffffff !important;
    }

    .sidebar,
    .topbar,
    .header-bar,
    .no-print,
    .sidebar-brand,
    .sidebar-close-btn,
    footer,
    nav {
        display: none !important;
    }

    .main-content {
        margin: 0 !important;
        padding: 0 !important;
        max-width: 100% !important;
        width: 100% !important;
    }

    .register-card {
        border: none !important;
        box-shadow: none !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .register-card-header {
        display: none !important;
    }

    .print-only-register-header {
        display: block !important;
        margin-bottom: 8px !important;
    }

    .register-table-wrapper {
        overflow: visible !important;
        width: 100% !important;
    }

    .register-table {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 8.5px !important;
    }

    .register-table th,
    .register-table td {
        border: 1px solid #000000 !important;
        padding: 2px 1px !important;
        color: #000000 !important;
        text-align: center !important;
    }

    .col-sticky-sr,
    .col-sticky-name {
        position: static !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    .col-sticky-name {
        text-align: left !important;
        padding-left: 4px !important;
    }

    .reg-badge {
        width: auto !important;
        height: auto !important;
        border: none !important;
        background: transparent !important;
        font-size: 8.5px !important;
        font-weight: 700 !important;
    }

    .reg-badge-p {
        color: #000000 !important;
        font-weight: bold !important;
    }

    .reg-badge-a {
        color: #b91c1c !important;
        font-weight: 900 !important;
    }

    .reg-badge-l {
        color: #c2410c !important;
        font-weight: bold !important;
    }

    .reg-badge-lv {
        color: #1e3a8a !important;
        font-weight: bold !important;
    }

    .reg-badge-dash {
        color: #64748b !important;
    }

    .col-summary,
    .col-p,
    .col-a,
    .col-l,
    .col-lv,
    .col-tot,
    .col-pct {
        background: transparent !important;
    }

    .pct-badge {
        background: transparent !important;
        color: #000000 !important;
        padding: 0 !important;
        font-weight: bold !important;
    }

    .teacher-id-badge {
        border: none !important;
        background: transparent !important;
        padding: 0 0 0 3px !important;
        font-size: 7.5px !important;
    }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
