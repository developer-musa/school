<?php
/**
 * Student Attendance System - Monthly Attendance Register
 * Displays a complete monthly attendance register in grid layout matching the school reference design:
 * Student Name in first column, calendar dates 1..N horizontally, attendance statuses (P, A, L, LV, -),
 * per-student monthly summary totals, daily bottom totals, and landscape print export.
 * Supports viewing Previous 15 Months Records (current month + previous 14 months) dynamically.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Allow either Admin or Teacher
require_auth();

$pageTitle = 'Monthly Attendance Register';
$activePage = 'attendance_register';

$currentUser = get_logged_in_user();
$isTeacher = is_teacher();
$isAdmin = is_admin();
$teacherId = $isTeacher ? (int)($_SESSION['teacher_id'] ?? 0) : 0;

// 1. Available Classes and Sections
$standardClasses = [
    'Class 1', 'Class 2', 'Class 3', 'Class 4',
    'Class 5', 'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'Class 11', 'Class 12'
];
$standardSections = ['A', 'B'];

// Fetch any additional classes and sections present in students table
try {
    $dbClasses = $pdo->query("SELECT DISTINCT class FROM students WHERE class IS NOT NULL AND class != '' ORDER BY class")->fetchAll(PDO::FETCH_COLUMN);
    $allClasses = !empty($dbClasses) ? array_values(array_unique(array_merge($standardClasses, $dbClasses))) : $standardClasses;

    $dbSections = $pdo->query("SELECT DISTINCT section FROM students WHERE section IS NOT NULL AND section != '' ORDER BY section")->fetchAll(PDO::FETCH_COLUMN);
    $allSections = !empty($dbSections) ? array_values(array_unique(array_merge($standardSections, $dbSections))) : $standardSections;
} catch (PDOException $e) {
    $allClasses = $standardClasses;
    $allSections = $standardSections;
}

if ($isTeacher) {
    $assignedList = get_teacher_assigned_classes($teacherId);
    $allowedClasses = array_values(array_unique(array_column($assignedList, 'class')));
    if (empty($allowedClasses)) {
        set_flash('warning', 'You have no assigned classes to view the register for.');
        header('Location: ' . BASE_URL . '/attendance/index.php');
        exit;
    }
} else {
    $allowedClasses = $allClasses;
    $assignedList = [];
}

// 2. Generate Previous 15 Months Records (Current Month + Previous 14 Months, descending order)
$previous15Months = [];
$baseDate = new DateTime('first day of this month');
for ($i = 0; $i < 15; $i++) {
    $dt = (clone $baseDate)->modify("-{$i} month");
    $val = $dt->format('Y-m');
    $isCurrent = ($i === 0);
    $previous15Months[] = [
        'value'       => $val,
        'year'        => (int)$dt->format('Y'),
        'month'       => (int)$dt->format('m'),
        'label'       => $dt->format('F Y') . ($isCurrent ? ' (Current Month)' : ''),
        'short_label' => $dt->format('M Y'),
        'is_current'  => $isCurrent
    ];
}

// 3. Filter Inputs: Month & Year (via month_year or separate month & year parameters)
if (isset($_GET['month_year']) && preg_match('/^(\d{4})-(\d{2})$/', trim($_GET['month_year']), $matches)) {
    $selectedYear = (int)$matches[1];
    $selectedMonth = (int)$matches[2];
} elseif (isset($_GET['year']) && isset($_GET['month'])) {
    $selectedYear = (int)$_GET['year'];
    $selectedMonth = (int)$_GET['month'];
} else {
    $selectedYear = (int)$previous15Months[0]['year'];
    $selectedMonth = (int)$previous15Months[0]['month'];
}

if ($selectedYear < 2000 || $selectedYear > 2099) {
    $selectedYear = (int)$previous15Months[0]['year'];
}
if ($selectedMonth < 1 || $selectedMonth > 12) {
    $selectedMonth = (int)$previous15Months[0]['month'];
}

$monthYearFormatted = sprintf('%04d-%02d', $selectedYear, $selectedMonth);
$monthName = date('F', mktime(0, 0, 0, $selectedMonth, 1, $selectedYear));
$monthYearHeading = "{$monthName} {$selectedYear}";

// Default Class & Section
$defaultClass = $isTeacher ? ($assignedList[0]['class'] ?? 'Class 1') : 'Class 1';
$defaultSection = $isTeacher ? ($assignedList[0]['section'] ?? 'A') : 'A';

$selectedClass = trim($_GET['class'] ?? $defaultClass);
$selectedSection = trim($_GET['section'] ?? $defaultSection);

// Permission validation for Teachers
if ($isTeacher) {
    if (!is_teacher_assigned_to_class($teacherId, $selectedClass, $selectedSection)) {
        $selectedClass = $assignedList[0]['class'] ?? 'Class 1';
        $selectedSection = $assignedList[0]['section'] ?? 'A';
    }
}

// 4. Generate correct days in selected month (28/29 for Feb, 30 for Apr/Jun/Sep/Nov, 31 for others)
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

// 5. Fetch Students Belonging to Selected Class & Section
$students = [];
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
    'total_students' => 0,
    'total_records' => 0,
    'total_present' => 0,
    'total_absent' => 0,
    'total_late' => 0,
    'total_leave' => 0,
    'avg_attendance' => 0
];

try {
    $studentsStmt = $pdo->prepare("
        SELECT id, student_name, father_name, roll_number, student_photo
        FROM students
        WHERE class = :cls AND section = :sec
        ORDER BY 
            CASE WHEN roll_number IS NULL OR roll_number = '' THEN 1 ELSE 0 END,
            CAST(roll_number AS UNSIGNED) ASC,
            roll_number ASC,
            student_name ASC
    ");
    $studentsStmt->execute([
        ':cls' => $selectedClass,
        ':sec' => $selectedSection
    ]);
    $students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);
    $registerStats['total_students'] = count($students);

    // 6. Fetch Actual Attendance Records for this Class, Section, and Month
    $attStmt = $pdo->prepare("
        SELECT student_id, attendance_date, status, DAY(attendance_date) AS att_day
        FROM attendance
        WHERE class = :cls 
          AND section = :sec 
          AND attendance_date >= :sdate 
          AND attendance_date <= :edate
    ");
    $attStmt->execute([
        ':cls' => $selectedClass,
        ':sec' => $selectedSection,
        ':sdate' => $startDate,
        ':edate' => $endDate
    ]);
    $attRows = $attStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($attRows as $row) {
        $sid = (int)$row['student_id'];
        $day = (int)$row['att_day'];
        $status = $row['status']; // 'Present', 'Absent', 'Late', 'Leave'

        $attendanceMap[$sid][$day] = $status;

        $dailyStats[$day]['marked']++;
        $registerStats['total_records']++;

        if ($status === 'Present') {
            $dailyStats[$day]['present']++;
            $registerStats['total_present']++;
        } elseif ($status === 'Absent') {
            $dailyStats[$day]['absent']++;
            $registerStats['total_absent']++;
        } elseif ($status === 'Late') {
            $dailyStats[$day]['late']++;
            $registerStats['total_late']++;
        } elseif ($status === 'Leave') {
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
    set_flash('danger', 'Error loading monthly attendance register: ' . $e->getMessage());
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
        <h3 style="margin: 4px 0 0; font-size: 1.15rem; font-weight: 700; color: #1e293b; text-transform: uppercase;">Monthly Student Attendance Register</h3>
    </div>
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; font-size: 0.88rem; font-weight: 600; color: #334155;">
        <div><span>Month &amp; Year:</span> <strong style="color: #0f172a;"><?= e($monthYearHeading); ?></strong></div>
        <div><span>Class:</span> <strong style="color: #0f172a;"><?= e($selectedClass); ?></strong></div>
        <div><span>Section:</span> <strong style="color: #0f172a;"><?= e($selectedSection); ?></strong></div>
        <div><span>Total Students:</span> <strong style="color: #0f172a;"><?= count($students); ?></strong></div>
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
                    <span>Monthly Attendance Register</span>
                </h1>
                <p style="margin: 0; font-size: 0.85rem; color: #64748b;">
                    Official register sheet &bull; Viewing <strong><?= e($monthYearHeading); ?></strong> &bull; Class <strong><?= e($selectedClass); ?> (Section <?= e($selectedSection); ?>)</strong>
                </p>
            </div>

            <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                <button type="button" class="btn btn-primary btn-sm" onclick="window.print();" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-print"></i>
                    <span>Print Monthly Register</span>
                </button>
                <a href="<?= BASE_URL; ?>/attendance/take.php?class=<?= urlencode($selectedClass); ?>&section=<?= urlencode($selectedSection); ?>" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-clipboard-user"></i>
                    <span>Mark Attendance</span>
                </a>
                <a href="<?= BASE_URL; ?>/attendance/reports.php?class=<?= urlencode($selectedClass); ?>&section=<?= urlencode($selectedSection); ?>" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-chart-column"></i>
                    <span>Reports</span>
                </a>
                <a href="<?= BASE_URL; ?>/attendance/index.php" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-house-user"></i>
                    <span>Overview</span>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================
     15 MONTHS HISTORY QUICK SELECTOR STRIP (Screen Only)
     ======================================================================== -->
<div class="card no-print" style="margin-bottom: 20px; border: 1px solid #e2e8f0;">
    <div class="card-body" style="padding: 12px 18px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
            <div style="font-size: 0.82rem; font-weight: 700; color: #1e293b; display: flex; align-items: center; gap: 7px;">
                <i class="fa-solid fa-clock-rotate-left" style="color: var(--primary);"></i>
                <span>Previous 15 Months Records (<?= e($previous15Months[14]['short_label']); ?> &mdash; <?= e($previous15Months[0]['short_label']); ?>)</span>
            </div>
            <div style="font-size: 0.78rem; color: #64748b;">
                Click any month to switch instantly &bull; Retains Class: <strong><?= e($selectedClass); ?></strong> &bull; Section: <strong><?= e($selectedSection); ?></strong>
            </div>
        </div>
        <div class="history-pills-bar" style="display: flex; gap: 6px; overflow-x: auto; padding-bottom: 4px;">
            <?php foreach ($previous15Months as $pm): ?>
                <?php
                $isPillActive = ($monthYearFormatted === $pm['value']);
                $pillHref = BASE_URL . '/attendance/register.php?month_year=' . urlencode($pm['value']) . '&class=' . urlencode($selectedClass) . '&section=' . urlencode($selectedSection) . (isset($_GET['history']) ? '&history=1' : '');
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
        <form method="GET" action="<?= BASE_URL; ?>/attendance/register.php" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;">
            <?php if (isset($_GET['history'])): ?>
                <input type="hidden" name="history" value="1">
            <?php endif; ?>

            <!-- Previous 15 Months Records Dropdown -->
            <div style="flex: 2 1 260px; min-width: 240px;">
                <label for="monthYearSelect" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px;">
                    <i class="fa-solid fa-clock-rotate-left" style="color: var(--primary);"></i> Previous 15 Months Records
                </label>
                <select name="month_year" id="monthYearSelect" class="form-control" style="height: 38px; font-size: 0.88rem; font-weight: 600;">
                    <?php 
                    $in15List = false;
                    foreach ($previous15Months as $pm): 
                        if ($monthYearFormatted === $pm['value']) $in15List = true;
                    ?>
                        <option value="<?= $pm['value']; ?>" <?= ($monthYearFormatted === $pm['value']) ? 'selected' : ''; ?>>
                            <?= e($pm['label']); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if (!$in15List): ?>
                        <option value="<?= $monthYearFormatted; ?>" selected>
                            <?= e($monthYearHeading); ?> (Custom / Older History)
                        </option>
                    <?php endif; ?>
                </select>
            </div>

            <!-- Class Selector -->
            <div style="flex: 1 1 150px; min-width: 150px;">
                <label for="classSelect" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px;">
                    <i class="fa-solid fa-chalkboard" style="color: var(--primary);"></i> Class
                </label>
                <select name="class" id="classSelect" class="form-control" style="height: 38px; font-size: 0.88rem; font-weight: 500;">
                    <?php foreach ($allowedClasses as $cls): ?>
                        <option value="<?= e($cls); ?>" <?= ($selectedClass === $cls) ? 'selected' : ''; ?>>
                            <?= e($cls); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Section Selector -->
            <div style="flex: 1 1 110px; min-width: 110px;">
                <label for="sectionSelect" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px;">
                    <i class="fa-solid fa-layer-group" style="color: var(--primary);"></i> Section
                </label>
                <select name="section" id="sectionSelect" class="form-control" style="height: 38px; font-size: 0.88rem; font-weight: 500;">
                    <?php foreach ($allSections as $sec): ?>
                        <option value="<?= e($sec); ?>" <?= ($selectedSection === $sec) ? 'selected' : ''; ?>>
                            Section <?= e($sec); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Action Buttons -->
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary" style="height: 38px; padding: 0 18px; font-size: 0.88rem; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <span>View Register</span>
                </button>
                <a href="<?= BASE_URL; ?>/attendance/register.php" class="btn btn-secondary" title="Reset to Current Month" style="height: 38px; padding: 0 14px; font-size: 0.88rem; display: inline-flex; align-items: center;">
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
            <i class="fa-solid fa-users" style="color: var(--primary); margin-right: 4px;"></i> Students on Roll: <?= count($students); ?>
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
     MONTHLY ATTENDANCE REGISTER TABLE
     ======================================================================== -->
<div class="card register-card" style="margin-bottom: 30px;">
    <div class="card-header register-card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 12px 18px; display: flex; justify-content: space-between; align-items: center;">
        <div style="font-weight: 700; font-size: 0.95rem; color: #0f172a; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-calendar-days" style="color: var(--primary);"></i>
            <span>Register Sheet &mdash; <?= e($monthYearHeading); ?></span>
        </div>
        <div class="no-print" style="font-size: 0.8rem; color: #64748b;">
            <i class="fa-solid fa-arrows-left-right"></i> Scroll horizontally to view all <?= $daysInMonth; ?> dates
        </div>
    </div>

    <div class="card-body" style="padding: 0;">
        <?php if (empty($students)): ?>
            <div style="text-align: center; padding: 48px 20px;">
                <div style="width: 56px; height: 56px; border-radius: 50%; background: #fef2f2; color: #ef4444; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin: 0 auto 14px;">
                    <i class="fa-solid fa-user-slash"></i>
                </div>
                <h3 style="font-size: 1.1rem; color: #1e293b; margin: 0 0 6px;">No Students Found</h3>
                <p style="color: #64748b; font-size: 0.88rem; margin: 0 0 16px;">
                    No enrolled students were found in <strong><?= e($selectedClass); ?> (Section <?= e($selectedSection); ?>)</strong>.
                </p>
                <a href="<?= BASE_URL; ?>/students/add.php?class=<?= urlencode($selectedClass); ?>" class="btn btn-primary btn-sm no-print">
                    <i class="fa-solid fa-user-plus"></i> Add Students
                </a>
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

                            <!-- Column 2: Student Name -->
                            <th class="col-sticky col-sticky-name" style="min-width: 170px; text-align: left;">
                                Student Name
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
                        <?php foreach ($students as $stu): ?>
                            <?php
                            $sid = (int)$stu['id'];
                            $pCount = 0;
                            $aCount = 0;
                            $lCount = 0;
                            $lvCount = 0;
                            ?>
                            <tr class="student-row">
                                <!-- Sr No -->
                                <td class="col-sticky col-sticky-sr text-center font-mono">
                                    <?= $srNo++; ?>
                                </td>

                                <!-- Student Name with Roll Number -->
                                <td class="col-sticky col-sticky-name">
                                    <div class="student-name-box">
                                        <span class="student-name-text" title="<?= e($stu['student_name']); ?>">
                                            <?= e($stu['student_name']); ?>
                                        </span>
                                        <?php if (!empty($stu['roll_number'])): ?>
                                            <span class="student-roll-badge" title="Roll Number">
                                                #<?= e($stu['roll_number']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <!-- Date Cells: 1 to N -->
                                <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                                    <?php
                                    $dayInfo = $monthDays[$d];
                                    $status = $attendanceMap[$sid][$d] ?? null;

                                    $tdClass = 'col-date-cell';
                                    if ($dayInfo['is_sunday']) {
                                        $tdClass .= ' is-sunday-cell';
                                    }

                                    $badgeClass = 'reg-badge-dash';
                                    $statusText = '-';

                                    if ($status === 'Present') {
                                        $pCount++;
                                        $badgeClass = 'reg-badge-p';
                                        $statusText = 'P';
                                    } elseif ($status === 'Absent') {
                                        $aCount++;
                                        $badgeClass = 'reg-badge-a';
                                        $statusText = 'A';
                                    } elseif ($status === 'Late') {
                                        $lCount++;
                                        $badgeClass = 'reg-badge-l';
                                        $statusText = 'L';
                                    } elseif ($status === 'Leave') {
                                        $lvCount++;
                                        $badgeClass = 'reg-badge-lv';
                                        $statusText = 'LV';
                                    }
                                    ?>
                                    <td class="<?= $tdClass; ?>" title="<?= e($stu['student_name']); ?> &bull; <?= $dayInfo['date']; ?>: <?= $status ?: 'No Attendance'; ?>">
                                        <span class="reg-badge <?= $badgeClass; ?>"><?= $statusText; ?></span>
                                    </td>
                                <?php endfor; ?>

                                <!-- Summary Totals for this Student -->
                                <?php 
                                $studentMarkedDays = $pCount + $aCount + $lCount + $lvCount;
                                $studentPct = ($studentMarkedDays > 0) 
                                    ? round((($pCount + $lCount) / $studentMarkedDays) * 100, 1) 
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
                                    <?= $studentMarkedDays; ?>
                                </td>
                                <td class="col-summary col-pct font-mono">
                                    <?php if ($studentMarkedDays > 0): ?>
                                        <span class="pct-badge <?= ($studentPct >= 80) ? 'pct-high' : (($studentPct >= 60) ? 'pct-med' : 'pct-low'); ?>">
                                            <?= $studentPct; ?>%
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
/* 15 Months History Pill Bar */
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
    min-width: 170px;
    max-width: 220px;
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

/* Student Name Cell Box */
.student-name-box {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    overflow: hidden;
}

.student-name-text {
    font-weight: 600;
    color: #0f172a;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.student-roll-badge {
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

    .student-roll-badge {
        border: none !important;
        background: transparent !important;
        padding: 0 0 0 3px !important;
        font-size: 7.5px !important;
    }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
