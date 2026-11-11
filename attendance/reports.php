<?php
/**
 * Teacher Attendance System - Reports & Analytics
 * Comprehensive attendance reports: Daily Sheets, Monthly Summaries, Student History, and Print Exports
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Allow either Admin or Teacher
require_auth();

$pageTitle = 'Attendance Reports';
$activePage = 'attendance_reports';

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

if ($isTeacher) {
    $assignedList = get_teacher_assigned_classes($teacherId);
    $allowedClasses = array_values(array_unique(array_column($assignedList, 'class')));
    if (empty($allowedClasses)) {
        set_flash('warning', 'You have no assigned classes to view reports for.');
        header('Location: ' . BASE_URL . '/attendance/index.php');
        exit;
    }
} else {
    $allowedClasses = $standardClasses;
    $assignedList = [];
}

// 2. Report View Modes: 'daily', 'monthly', 'student'
$viewMode = trim($_GET['view'] ?? 'daily');
if (!in_array($viewMode, ['daily', 'monthly', 'student'], true)) {
    $viewMode = 'daily';
}

// Filter inputs
$filterDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDate)) {
    $filterDate = date('Y-m-d');
}

$filterMonth = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $filterMonth)) {
    $filterMonth = date('Y-m');
}

$defaultClass = $isTeacher ? ($assignedList[0]['class'] ?? 'Class 1') : 'Class 1';
$defaultSection = $isTeacher ? ($assignedList[0]['section'] ?? 'A') : 'A';

$filterClass = trim($_GET['class'] ?? $defaultClass);
$filterSection = trim($_GET['section'] ?? $defaultSection);
$filterStatus = trim($_GET['status'] ?? '');
$filterStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$search = trim($_GET['search'] ?? '');

// Permission check for Teachers
if ($isTeacher && !empty($filterClass) && !empty($filterSection)) {
    if (!is_teacher_assigned_to_class($teacherId, $filterClass, $filterSection)) {
        $filterClass = $assignedList[0]['class'];
        $filterSection = $assignedList[0]['section'];
    }
}

// 3. Data Retrieval Based on View Mode
$reportData = [];
$summaryStats = [
    'total' => 0,
    'present' => 0,
    'absent' => 0,
    'late' => 0,
    'leave' => 0,
    'rate' => 0
];

try {
    if ($viewMode === 'daily') {
        // Daily Log for specific class, section & date
        $where = ["a.class = :cls", "a.section = :sec", "a.attendance_date = :dt"];
        $params = [
            ':cls' => $filterClass,
            ':sec' => $filterSection,
            ':dt'  => $filterDate
        ];

        if ($filterStatus !== '') {
            $where[] = "a.status = :st";
            $params[':st'] = $filterStatus;
        }

        if ($search !== '') {
            $cleanSearch = trim(ltrim($search, '#'));
            if (is_numeric($cleanSearch)) {
                $where[] = "(s.id = :sid OR s.roll_number = :rn OR s.student_name LIKE :kw1)";
                $params[':sid'] = (int)$cleanSearch;
                $params[':rn'] = $cleanSearch;
                $params[':kw1'] = "%{$search}%";
            } else {
                $where[] = "(s.student_name LIKE :kw1 OR s.father_name LIKE :kw2)";
                $params[':kw1'] = "%{$search}%";
                $params[':kw2'] = "%{$search}%";
            }
        }

        $whereSql = implode(" AND ", $where);
        $sql = "
            SELECT 
                a.*, 
                s.student_name, 
                s.father_name, 
                s.roll_number, 
                s.student_photo,
                t.teacher_name
            FROM attendance a
            JOIN students s ON a.student_id = s.id
            LEFT JOIN teachers t ON a.teacher_id = t.id
            WHERE {$whereSql}
            ORDER BY CAST(s.roll_number AS UNSIGNED) ASC, s.student_name ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $reportData = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Calculate summary
        foreach ($reportData as $row) {
            $summaryStats['total']++;
            $stLower = strtolower($row['status']);
            if (isset($summaryStats[$stLower])) {
                $summaryStats[$stLower]++;
            }
        }
        if ($summaryStats['total'] > 0) {
            $summaryStats['rate'] = round((($summaryStats['present'] + $summaryStats['late']) / $summaryStats['total']) * 100, 1);
        }

    } elseif ($viewMode === 'monthly') {
        // Monthly Summary Matrix: Student by Student breakdown for selected month
        $startDate = $filterMonth . '-01';
        $endDate = date('Y-m-t', strtotime($startDate));

        // Get all students enrolled in selected class & section
        $stSql = "
            SELECT id, student_name, father_name, roll_number, student_photo
            FROM students
            WHERE class = :cls AND section = :sec
            ORDER BY CAST(roll_number AS UNSIGNED) ASC, student_name ASC
        ";
        $stStmt = $pdo->prepare($stSql);
        $stStmt->execute([':cls' => $filterClass, ':sec' => $filterSection]);
        $enrolledStudents = $stStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch monthly attendance records for this class & section
        $attSql = "
            SELECT student_id, status, attendance_date
            FROM attendance
            WHERE class = :cls AND section = :sec AND attendance_date BETWEEN :sd AND :ed
        ";
        $attStmt = $pdo->prepare($attSql);
        $attStmt->execute([
            ':cls' => $filterClass,
            ':sec' => $filterSection,
            ':sd'  => $startDate,
            ':ed'  => $endDate
        ]);
        $rawRecords = $attStmt->fetchAll(PDO::FETCH_ASSOC);

        // Distinct school days attendance was taken this month
        $distinctDays = [];
        $studentAttMap = [];
        foreach ($rawRecords as $rr) {
            $distinctDays[$rr['attendance_date']] = true;
            $studentAttMap[$rr['student_id']][$rr['status']] = ($studentAttMap[$rr['student_id']][$rr['status']] ?? 0) + 1;
        }
        $totalWorkingDays = count($distinctDays);

        $matrix = [];
        foreach ($enrolledStudents as $st) {
            $sid = $st['id'];
            $p = $studentAttMap[$sid]['Present'] ?? 0;
            $a = $studentAttMap[$sid]['Absent'] ?? 0;
            $l = $studentAttMap[$sid]['Late'] ?? 0;
            $lv = $studentAttMap[$sid]['Leave'] ?? 0;
            $recordedDays = $p + $a + $l + $lv;
            $rate = ($recordedDays > 0) ? round((($p + $l) / $recordedDays) * 100, 1) : 0;

            $matrix[] = [
                'id' => $sid,
                'student_name' => $st['student_name'],
                'father_name' => $st['father_name'],
                'roll_number' => $st['roll_number'],
                'student_photo' => $st['student_photo'],
                'present' => $p,
                'absent' => $a,
                'late' => $l,
                'leave' => $lv,
                'recorded_days' => $recordedDays,
                'rate' => $rate
            ];

            $summaryStats['total'] += $recordedDays;
            $summaryStats['present'] += $p;
            $summaryStats['absent'] += $a;
            $summaryStats['late'] += $l;
            $summaryStats['leave'] += $lv;
        }

        if ($summaryStats['total'] > 0) {
            $summaryStats['rate'] = round((($summaryStats['present'] + $summaryStats['late']) / $summaryStats['total']) * 100, 1);
        }
        $reportData = $matrix;

    } elseif ($viewMode === 'student') {
        // Individual Student Complete Attendance History
        $targetStudent = null;
        if ($filterStudentId > 0) {
            $stFind = $pdo->prepare("SELECT id, student_name, father_name, class, section, roll_number, student_photo FROM students WHERE id = :id LIMIT 1");
            $stFind->execute([':id' => $filterStudentId]);
            $targetStudent = $stFind->fetch(PDO::FETCH_ASSOC);

            // Security authorization: Teachers can only view records for students in their assigned classes
            if ($isTeacher && $targetStudent) {
                if (!is_teacher_assigned_to_class($teacherId, $targetStudent['class'], $targetStudent['section'])) {
                    $targetStudent = null;
                    set_flash('danger', 'Access Denied: You can only view attendance records for students in your assigned classes.');
                }
            }
        }

        if ($targetStudent) {
            $histStmt = $pdo->prepare("
                SELECT a.*, t.teacher_name
                FROM attendance a
                LEFT JOIN teachers t ON a.teacher_id = t.id
                WHERE a.student_id = :sid
                ORDER BY a.attendance_date DESC
                LIMIT 100
            ");
            $histStmt->execute([':sid' => $filterStudentId]);
            $reportData = $histStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($reportData as $row) {
                $summaryStats['total']++;
                $stLower = strtolower($row['status']);
                if (isset($summaryStats[$stLower])) {
                    $summaryStats[$stLower]++;
                }
            }
            if ($summaryStats['total'] > 0) {
                $summaryStats['rate'] = round((($summaryStats['present'] + $summaryStats['late']) / $summaryStats['total']) * 100, 1);
            }
        }
    }
} catch (PDOException $e) {
    set_flash('danger', 'Report generation query error: ' . $e->getMessage());
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Render Flash Messages -->
<?= render_flash(); ?>

<!-- Print Header (Visible only when printed) -->
<div class="print-header" style="display: none;">
    <h1 style="font-size: 1.5rem; font-weight: 800; margin: 0; color: #000;">MADINA PUBLIC SCHOOL & COLLEGE</h1>
    <h3 style="font-size: 1.1rem; font-weight: 700; margin: 4px 0 0; color: #333;">Official Student Attendance Record</h3>
    <p style="margin: 4px 0 10px; font-size: 0.9rem; color: #555;">
        Class: <strong><?= e($filterClass); ?> (Section <?= e($filterSection); ?>)</strong> &bull; 
        Cycle: <strong><?= ($viewMode === 'monthly') ? date('F Y', strtotime($filterMonth . '-01')) : date('F j, Y', strtotime($filterDate)); ?></strong>
    </p>
</div>

<!-- Header Card -->
<div class="card no-print" style="margin-bottom: 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-chart-column" style="color: var(--primary);"></i>
                <span>Attendance Reports & Analytics</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Filter, analyze, and print attendance records across daily logs, monthly matrixes, and student timelines.
            </p>
        </div>

        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/attendance/register.php?class=<?= urlencode($filterClass); ?>&section=<?= urlencode($filterSection); ?>" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-table"></i> Monthly Register
            </a>
            <button type="button" onclick="window.print()" class="btn btn-primary btn-sm" style="font-weight: 700;">
                <i class="fa-solid fa-print"></i> Print Report
            </button>
            <a href="<?= BASE_URL; ?>/attendance/take.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-clipboard-user"></i> Mark Attendance
            </a>
            <a href="<?= BASE_URL; ?>/attendance/index.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-arrow-left"></i> Overview
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     VIEW MODE TABS & FILTER BAR
     ======================================================================== -->
<div class="card no-print" style="margin-bottom: 24px; padding: 18px 20px;">
    <!-- View Switcher Tabs -->
    <div style="display: flex; gap: 8px; margin-bottom: 18px; border-bottom: 1px solid var(--border-light); padding-bottom: 14px; flex-wrap: wrap;">
        <a href="<?= BASE_URL; ?>/attendance/reports.php?view=daily&class=<?= urlencode($filterClass); ?>&section=<?= urlencode($filterSection); ?>&date=<?= urlencode($filterDate); ?>" 
           class="btn btn-sm <?= ($viewMode === 'daily') ? 'btn-primary' : 'btn-secondary'; ?>" style="font-weight: 700;">
            <i class="fa-solid fa-calendar-day"></i> Daily Class Sheet
        </a>

        <a href="<?= BASE_URL; ?>/attendance/reports.php?view=monthly&class=<?= urlencode($filterClass); ?>&section=<?= urlencode($filterSection); ?>&month=<?= urlencode($filterMonth); ?>" 
           class="btn btn-sm <?= ($viewMode === 'monthly') ? 'btn-primary' : 'btn-secondary'; ?>" style="font-weight: 700;">
            <i class="fa-solid fa-calendar-week"></i> Monthly Summary Matrix
        </a>

        <a href="<?= BASE_URL; ?>/attendance/reports.php?view=student" 
           class="btn btn-sm <?= ($viewMode === 'student') ? 'btn-primary' : 'btn-secondary'; ?>" style="font-weight: 700;">
            <i class="fa-solid fa-user-clock"></i> Individual Student History
        </a>

        <a href="<?= BASE_URL; ?>/attendance/register.php?class=<?= urlencode($filterClass); ?>&section=<?= urlencode($filterSection); ?>&month_year=<?= urlencode($filterMonth); ?>" 
           class="btn btn-sm btn-secondary" style="font-weight: 700; color: #0284c7; border-color: #0284c7;">
            <i class="fa-solid fa-table"></i> Monthly Attendance Register
        </a>
    </div>

    <!-- Filter Form -->
    <form method="GET" action="<?= BASE_URL; ?>/attendance/reports.php" id="reportFilterForm">
        <input type="hidden" name="view" value="<?= e($viewMode); ?>">

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; align-items: flex-end;">
            
            <?php if ($viewMode === 'daily'): ?>
                <!-- Daily Date -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="date" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 3px;">Date</label>
                    <input type="date" name="date" id="date" class="form-control" value="<?= e($filterDate); ?>" max="<?= date('Y-m-d'); ?>" style="height: 38px;">
                </div>
            <?php elseif ($viewMode === 'monthly'): ?>
                <!-- Month Cycle -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="month" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 3px;">Month</label>
                    <input type="month" name="month" id="month" class="form-control" value="<?= e($filterMonth); ?>" max="<?= date('Y-m'); ?>" style="height: 38px;">
                </div>
            <?php endif; ?>

            <?php if ($viewMode !== 'student'): ?>
                <!-- Class Filter -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="class" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 3px;">Class</label>
                    <select name="class" id="class" class="form-control" style="height: 38px; font-weight: 600;">
                        <?php foreach ($allowedClasses as $c): ?>
                            <option value="<?= e($c); ?>" <?= ($filterClass === $c) ? 'selected' : ''; ?>>
                                <?= e($c); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Section Filter -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="section" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 3px;">Section</label>
                    <select name="section" id="section" class="form-control" style="height: 38px; font-weight: 600;">
                        <?php if ($isTeacher): ?>
                            <?php 
                            $cSecs = [];
                            foreach ($assignedList as $al) {
                                if ($al['class'] === $filterClass) {
                                    $cSecs[] = $al['section'];
                                }
                            }
                            if (empty($cSecs)) $cSecs = ['A'];
                            ?>
                            <?php foreach ($cSecs as $s): ?>
                                <option value="<?= e($s); ?>" <?= ($filterSection === $s) ? 'selected' : ''; ?>>
                                    Section <?= e($s); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php foreach ($standardSections as $s): ?>
                                <option value="<?= e($s); ?>" <?= ($filterSection === $s) ? 'selected' : ''; ?>>
                                    Section <?= e($s); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($viewMode === 'daily'): ?>
                <!-- Status Filter -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="status" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 3px;">Status</label>
                    <select name="status" id="status" class="form-control" style="height: 38px;">
                        <option value="">-- All Statuses --</option>
                        <option value="Present" <?= ($filterStatus === 'Present') ? 'selected' : ''; ?>>Present</option>
                        <option value="Absent" <?= ($filterStatus === 'Absent') ? 'selected' : ''; ?>>Absent</option>
                        <option value="Late" <?= ($filterStatus === 'Late') ? 'selected' : ''; ?>>Late</option>
                        <option value="Leave" <?= ($filterStatus === 'Leave') ? 'selected' : ''; ?>>Leave</option>
                    </select>
                </div>

                <!-- Search Input -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="search" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 3px;">Student Search</label>
                    <input type="text" name="search" id="search" class="form-control" placeholder="Search name or ID..." value="<?= e($search); ?>" style="height: 38px;">
                </div>
            <?php endif; ?>

            <?php if ($viewMode === 'student'): ?>
                <!-- Student Picker -->
                <div class="form-group" style="grid-column: span 2; margin-bottom: 0;">
                    <label class="form-label" for="student_id" style="font-weight: 700; font-size: 0.85rem; margin-bottom: 3px;">Select Student</label>
                    <select name="student_id" id="student_id" class="form-control" style="height: 38px; font-weight: 600;">
                        <option value="">-- Choose Student --</option>
                        <?php
                        $stList = $pdo->query("SELECT id, student_name, class, section, roll_number FROM students ORDER BY class, section, CAST(roll_number AS UNSIGNED) ASC")->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($stList as $sl) {
                            $sel = ($filterStudentId === (int)$sl['id']) ? 'selected' : '';
                            echo "<option value='{$sl['id']}' {$sel}>" . e($sl['student_name']) . " (ID: #{$sl['id']} &bull; {$sl['class']} Sec {$sl['section']} &bull; Roll: {$sl['roll_number']})</option>";
                        }
                        ?>
                    </select>
                </div>
            <?php endif; ?>

            <!-- Action Button -->
            <div>
                <button type="submit" class="btn btn-secondary" style="height: 38px; width: 100%; font-weight: 700;">
                    <i class="fa-solid fa-filter"></i> Apply Filter
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ========================================================================
     SUMMARY METRICS CARDS
     ======================================================================== -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); margin-bottom: 24px;">
    <!-- Present -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Present</div>
            <div class="stat-value" style="color: var(--success);"><?= $summaryStats['present']; ?></div>
            <div class="stat-sub"><?= ($summaryStats['total'] > 0) ? round(($summaryStats['present'] / $summaryStats['total']) * 100) : 0; ?>% of records</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-user-check"></i>
        </div>
    </div>

    <!-- Absent -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Absent</div>
            <div class="stat-value" style="color: var(--danger);"><?= $summaryStats['absent']; ?></div>
            <div class="stat-sub"><?= ($summaryStats['total'] > 0) ? round(($summaryStats['absent'] / $summaryStats['total']) * 100) : 0; ?>% of records</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-user-xmark"></i>
        </div>
    </div>

    <!-- Late -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Late</div>
            <div class="stat-value" style="color: var(--warning);"><?= $summaryStats['late']; ?></div>
            <div class="stat-sub">Late arrivals</div>
        </div>
        <div class="stat-icon-wrapper" style="background: #fffbeb; color: var(--warning);">
            <i class="fa-solid fa-clock"></i>
        </div>
    </div>

    <!-- Leave -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">On Leave</div>
            <div class="stat-value" style="color: #6366f1;"><?= $summaryStats['leave']; ?></div>
            <div class="stat-sub">Permitted absence</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-envelope-open-text"></i>
        </div>
    </div>

    <!-- Attendance Percentage -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Attendance Rate</div>
            <div class="stat-value" style="color: var(--primary);"><?= $summaryStats['rate']; ?>%</div>
            <div class="stat-sub"><?= $summaryStats['total']; ?> Total Logged</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-percent"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     REPORT DATA VIEWS
     ======================================================================== -->

<!-- VIEW 1: DAILY CLASS ATTENDANCE SHEET -->
<?php if ($viewMode === 'daily'): ?>
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-calendar-day"></i>
                <span>Daily Class Sheet &mdash; <?= e($filterClass); ?> (Section <?= e($filterSection); ?>) &bull; <?= date('M d, Y', strtotime($filterDate)); ?></span>
            </div>
            <span class="badge badge-info" style="font-size: 0.8rem;">
                <?= count($reportData); ?> Record<?= count($reportData) !== 1 ? 's' : ''; ?>
            </span>
        </div>

        <?php if (empty($reportData)): ?>
            <div style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                <i class="fa-solid fa-calendar-xmark" style="font-size: 2.8rem; color: #cbd5e1; margin-bottom: 10px; display: block;"></i>
                <h4 style="color: var(--dark); margin-bottom: 4px;">No Attendance Records Found</h4>
                <p style="font-size: 0.88rem; max-width: 440px; margin: 0 auto;">
                    No attendance has been logged for <?= e($filterClass); ?> (Section <?= e($filterSection); ?>) on <?= date('M d, Y', strtotime($filterDate)); ?>.
                </p>
                <div style="margin-top: 14px;" class="no-print">
                    <a href="<?= BASE_URL; ?>/attendance/take.php?class=<?= urlencode($filterClass); ?>&section=<?= urlencode($filterSection); ?>&date=<?= urlencode($filterDate); ?>" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-clipboard-user"></i> Mark Attendance Now
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="att-table table">
                    <thead>
                        <tr>
                            <th style="width: 50px; text-align: center;">#</th>
                            <th style="width: 80px;">Student ID</th>
                            <th>Student Name</th>
                            <th>Father Name</th>
                            <th style="text-align: center;">Roll #</th>
                            <th style="text-align: center;">Status</th>
                            <th>Note / Remarks</th>
                            <th>Recorded By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $idx => $r): ?>
                            <?php
                            $stClass = 'badge-status-' . strtolower($r['status']);
                            ?>
                            <tr>
                                <td style="text-align: center; font-weight: 700; color: var(--text-muted);"><?= $idx + 1; ?></td>
                                <td><span class="ssp-id-badge">ID: #<?= $r['student_id']; ?></span></td>
                                <td><strong style="color: var(--dark);"><?= e($r['student_name']); ?></strong></td>
                                <td style="color: var(--text-muted);"><?= e($r['father_name'] ?: '-'); ?></td>
                                <td style="text-align: center; font-weight: 700;"><?= e($r['roll_number'] ?: '-'); ?></td>
                                <td style="text-align: center;">
                                    <span class="badge <?= $stClass; ?>" style="padding: 6px 12px; font-size: 0.82rem;">
                                        <?= e($r['status']); ?>
                                    </span>
                                </td>
                                <td style="font-size: 0.84rem; color: var(--text-muted);"><?= !empty($r['remarks']) ? e($r['remarks']) : '&mdash;'; ?></td>
                                <td style="font-size: 0.84rem; color: var(--text-muted);"><?= !empty($r['teacher_name']) ? e($r['teacher_name']) : 'Admin'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<!-- VIEW 2: MONTHLY SUMMARY MATRIX -->
<?php elseif ($viewMode === 'monthly'): ?>
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-calendar-week"></i>
                <span>Monthly Summary Matrix &mdash; <?= e($filterClass); ?> (Section <?= e($filterSection); ?>) &bull; <?= date('F Y', strtotime($filterMonth . '-01')); ?></span>
            </div>
            <span class="badge badge-info" style="font-size: 0.8rem;">
                <?= count($reportData); ?> Student<?= count($reportData) !== 1 ? 's' : ''; ?>
            </span>
        </div>

        <?php if (empty($reportData)): ?>
            <div style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                <i class="fa-solid fa-user-slash" style="font-size: 2.8rem; color: #cbd5e1; margin-bottom: 10px; display: block;"></i>
                <h4 style="color: var(--dark); margin-bottom: 4px;">No Students Found in This Class</h4>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="att-table table">
                    <thead>
                        <tr>
                            <th style="width: 50px; text-align: center;">#</th>
                            <th>Student Details</th>
                            <th style="text-align: center;">Days Recorded</th>
                            <th style="text-align: center; color: #065f46;">Present</th>
                            <th style="text-align: center; color: #991b1b;">Absent</th>
                            <th style="text-align: center; color: #92400e;">Late</th>
                            <th style="text-align: center; color: #3730a3;">Leave</th>
                            <th style="text-align: center;">Attendance %</th>
                            <th class="no-print" style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $idx => $st): ?>
                            <tr>
                                <td style="text-align: center; font-weight: 700; color: var(--text-muted);"><?= $idx + 1; ?></td>
                                <td>
                                    <strong style="color: var(--dark);"><?= e($st['student_name']); ?></strong>
                                    <div style="font-size: 0.78rem; color: var(--text-muted);">
                                        Roll: <?= e($st['roll_number'] ?: '-'); ?> &bull; ID: #<?= $st['id']; ?>
                                    </div>
                                </td>
                                <td style="text-align: center; font-weight: 700;"><?= $st['recorded_days']; ?></td>
                                <td style="text-align: center; font-weight: 700; color: #059669;"><?= $st['present']; ?></td>
                                <td style="text-align: center; font-weight: 700; color: #dc2626;"><?= $st['absent']; ?></td>
                                <td style="text-align: center; font-weight: 700; color: #d97706;"><?= $st['late']; ?></td>
                                <td style="text-align: center; font-weight: 700; color: #4f46e5;"><?= $st['leave']; ?></td>
                                <td style="text-align: center;">
                                    <?php
                                    $rate = $st['rate'];
                                    $pillColor = ($rate >= 80) ? 'badge-success' : (($rate >= 60) ? 'badge-warning' : 'badge-danger');
                                    ?>
                                    <span class="badge <?= $pillColor; ?>" style="padding: 5px 10px; font-size: 0.82rem; font-weight: 800;">
                                        <?= $rate; ?>%
                                    </span>
                                </td>
                                <td class="no-print" style="text-align: right;">
                                    <a href="<?= BASE_URL; ?>/attendance/reports.php?view=student&student_id=<?= $st['id']; ?>" class="btn btn-sm btn-secondary" title="View Individual History">
                                        <i class="fa-solid fa-clock-rotate-left"></i> History
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<!-- VIEW 3: INDIVIDUAL STUDENT ATTENDANCE HISTORY -->
<?php elseif ($viewMode === 'student'): ?>
    <?php if ($targetStudent): ?>
        <div class="card" style="margin-bottom: 24px; padding: 20px;">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
                <div style="display: flex; align-items: center; gap: 14px;">
                    <div style="width: 52px; height: 52px; border-radius: 50%; overflow: hidden; background: #e0e7ff; color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 1.4rem; font-weight: 800; border: 2px solid #c7d2fe;">
                        <?php $av = get_student_avatar($targetStudent['student_photo']); ?>
                        <?php if ($av): ?>
                            <img src="<?= $av; ?>" alt="<?= e($targetStudent['student_name']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                        <?php else: ?>
                            <span><?= strtoupper($targetStudent['student_name'][0] ?? 'S'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h3 style="font-size: 1.25rem; font-weight: 800; color: var(--dark); margin: 0;">
                            <?= e($targetStudent['student_name']); ?>
                        </h3>
                        <p style="margin: 2px 0 0; color: var(--text-muted); font-size: 0.85rem;">
                            Class: <strong><?= e($targetStudent['class']); ?> &mdash; Sec <?= e($targetStudent['section']); ?></strong> &bull; 
                            Roll: <strong><?= e($targetStudent['roll_number'] ?: '-'); ?></strong> &bull; 
                            ID: <strong>#<?= $targetStudent['id']; ?></strong>
                        </p>
                    </div>
                </div>

                <div>
                    <span class="badge <?= ($summaryStats['rate'] >= 80) ? 'badge-success' : 'badge-warning'; ?>" style="font-size: 1rem; padding: 8px 16px;">
                        Lifetime Attendance: <?= $summaryStats['rate']; ?>%
                    </span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fa-solid fa-timeline"></i>
                    <span>Attendance Timeline Log</span>
                </div>
                <span class="badge badge-info" style="font-size: 0.8rem;">
                    <?= count($reportData); ?> Record<?= count($reportData) !== 1 ? 's' : ''; ?>
                </span>
            </div>

            <?php if (empty($reportData)): ?>
                <div style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                    <i class="fa-solid fa-calendar-xmark" style="font-size: 2.8rem; color: #cbd5e1; margin-bottom: 10px; display: block;"></i>
                    <h4 style="color: var(--dark); margin-bottom: 4px;">No Attendance Records Logged Yet</h4>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="att-table table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Day</th>
                                <th style="text-align: center;">Status</th>
                                <th>Remarks / Notes</th>
                                <th>Recorded By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportData as $row): ?>
                                <?php $ts = strtotime($row['attendance_date']); ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--dark);"><?= date('M d, Y', $ts); ?></td>
                                    <td style="color: var(--text-muted);"><?= date('l', $ts); ?></td>
                                    <td style="text-align: center;">
                                        <span class="badge badge-status-<?= strtolower($row['status']); ?>" style="padding: 5px 12px; font-size: 0.82rem;">
                                            <?= e($row['status']); ?>
                                        </span>
                                    </td>
                                    <td style="font-size: 0.85rem; color: var(--text-muted);"><?= !empty($row['remarks']) ? e($row['remarks']) : '&mdash;'; ?></td>
                                    <td style="font-size: 0.85rem; color: var(--text-muted);"><?= !empty($row['teacher_name']) ? e($row['teacher_name']) : 'Admin'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="card" style="text-align: center; padding: 48px 20px; color: var(--text-muted);">
            <i class="fa-solid fa-user-magnifying-glass" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 12px; display: block;"></i>
            <h4 style="color: var(--dark); margin-bottom: 4px;">Please Select a Student Above</h4>
            <p style="font-size: 0.88rem; max-width: 440px; margin: 0 auto;">
                Use the student dropdown filter above to inspect individual attendance rate, history logs, and attendance consistency.
            </p>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Print Signature Block (Visible only when printed) -->
<div class="print-header" style="display: none; margin-top: 50px;">
    <div style="display: flex; justify-content: space-between; padding: 0 40px;">
        <div style="text-align: center; width: 200px; border-top: 1px solid #000; padding-top: 6px;">
            <strong>Class Teacher Signature</strong>
        </div>
        <div style="text-align: center; width: 200px; border-top: 1px solid #000; padding-top: 6px;">
            <strong>Principal / Admin Signature</strong>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
