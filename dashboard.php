<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

$pageTitle = 'Dashboard';
$activePage = 'dashboard';

// Standard 12 Classes
$classesList = [
    'Class 1', 'Class 2', 'Class 3', 'Class 4',
    'Class 5', 'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'Class 11', 'Class 12'
];

// Fetch Statistics dynamically from MySQL database
try {
    // 1. Total Students
    $stmtTotal = $pdo->query("SELECT COUNT(*) AS total FROM students");
    $totalStudents = (int)$stmtTotal->fetch()['total'];

    // 2. Male Students
    $stmtMale = $pdo->query("SELECT COUNT(*) AS total FROM students WHERE gender = 'Male'");
    $totalMale = (int)$stmtMale->fetch()['total'];

    // 3. Female Students
    $stmtFemale = $pdo->query("SELECT COUNT(*) AS total FROM students WHERE gender = 'Female'");
    $totalFemale = (int)$stmtFemale->fetch()['total'];

    // 4. Students Added Today (checks admission_date or creation timestamp)
    $stmtTodayCount = $pdo->query("SELECT COUNT(*) AS total FROM students WHERE DATE(created_at) = CURDATE() OR admission_date = CURDATE()");
    $studentsAddedToday = (int)$stmtTodayCount->fetch()['total'];

    // 5. Total Classes (12 standard classes)
    $totalClasses = count($classesList);

    // 6. Dynamic Counts for Each Class
    $classCountStmt = $pdo->query("SELECT class, COUNT(*) as count FROM students GROUP BY class");
    $rawClassCounts = $classCountStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $classCounts = [];
    foreach ($classesList as $c) {
        preg_match('/\d+/', $c, $matches);
        $num = $matches[0] ?? '';

        $cnt = 0;
        if (isset($rawClassCounts[$c])) {
            $cnt += (int)$rawClassCounts[$c];
        }
        if ($num !== '' && isset($rawClassCounts[$num])) {
            $cnt += (int)$rawClassCounts[$num];
        }
        if ($num !== '' && isset($rawClassCounts["Grade " . $num])) {
            $cnt += (int)$rawClassCounts["Grade " . $num];
        }

        $classCounts[$c] = $cnt;
    }

    // 7. Recent 5 Students
    $stmtRecent = $pdo->query("SELECT * FROM students ORDER BY id DESC LIMIT 5");
    $recentStudents = $stmtRecent->fetchAll();

    // 8. Today's Admissions
    $stmtTodayList = $pdo->query("SELECT * FROM students WHERE DATE(created_at) = CURDATE() OR admission_date = CURDATE() ORDER BY id DESC LIMIT 10");
    $todayAdmissions = $stmtTodayList->fetchAll();

    // 9. Dynamic Teacher Statistics
    $stmtTotalTeachers = $pdo->query("SELECT COUNT(*) AS total FROM teachers");
    $totalTeachers = (int)$stmtTotalTeachers->fetch()['total'];

    $stmtActiveTeachers = $pdo->query("SELECT COUNT(*) AS total FROM teachers WHERE status = 'Active'");
    $activeTeachers = (int)$stmtActiveTeachers->fetch()['total'];

    $stmtInactiveTeachers = $pdo->query("SELECT COUNT(*) AS total FROM teachers WHERE status = 'Inactive'");
    $inactiveTeachers = (int)$stmtInactiveTeachers->fetch()['total'];

    // 10. Today's Attendance Overview
    $todayAttStmt = $pdo->prepare("
        SELECT 
            COUNT(*) AS total_marked,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count,
            SUM(CASE WHEN status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
        FROM attendance 
        WHERE attendance_date = CURDATE()
    ");
    $todayAttStmt->execute();
    $todayAtt = $todayAttStmt->fetch(PDO::FETCH_ASSOC);

    $attPresentToday = (int)($todayAtt['present_count'] ?? 0);
    $attAbsentToday = (int)($todayAtt['absent_count'] ?? 0);
    $attLateToday = (int)($todayAtt['late_count'] ?? 0);
    $attLeaveToday = (int)($todayAtt['leave_count'] ?? 0);
    $attTotalMarkedToday = (int)($todayAtt['total_marked'] ?? 0);
    $attRateToday = ($attTotalMarkedToday > 0) ? round((($attPresentToday + $attLateToday) / $attTotalMarkedToday) * 100, 1) : 0;

} catch (PDOException $e) {
    set_flash('danger', 'Database query error: ' . $e->getMessage());
    $totalStudents = 0;
    $totalMale = 0;
    $totalFemale = 0;
    $studentsAddedToday = 0;
    $totalClasses = 12;
    $classCounts = array_fill_keys($classesList, 0);
    $recentStudents = [];
    $todayAdmissions = [];
    $totalTeachers = 0;
    $activeTeachers = 0;
    $inactiveTeachers = 0;
    $attPresentToday = 0;
    $attAbsentToday = 0;
    $attLateToday = 0;
    $attLeaveToday = 0;
    $attTotalMarkedToday = 0;
    $attRateToday = 0;
}

include __DIR__ . '/includes/header.php';
?>

<!-- Quick Actions & Welcome Bar -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-gauge-high" style="color: var(--primary); margin-right: 8px;"></i>
                School Management Dashboard
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Real-time enrollment metrics, teacher staffing insights, and class distributions.
            </p>
        </div>

        <!-- Quick Action Buttons -->
        <div class="quick-actions-bar">
            <a href="<?= BASE_URL; ?>/attendance/take.php" class="btn btn-secondary" style="border-color: #10b981; color: #047857;">
                <i class="fa-solid fa-clipboard-user"></i> Mark Attendance
            </a>
            <a href="<?= BASE_URL; ?>/students/add.php" class="btn btn-primary">
                <i class="fa-solid fa-user-plus"></i> Add Student
            </a>
            <a href="<?= BASE_URL; ?>/teachers/add.php" class="btn btn-secondary" style="border-color: var(--primary); color: var(--primary);">
                <i class="fa-solid fa-user-tie"></i> Add Teacher
            </a>
            <a href="<?= BASE_URL; ?>/students/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-users"></i> View Students
            </a>
            <a href="<?= BASE_URL; ?>/teachers/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-chalkboard-user"></i> View Teachers
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     1. DYNAMIC STUDENT STATISTICS (5 CARDS)
     ======================================================================== -->
<div style="margin-bottom: 8px;">
    <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
        <i class="fa-solid fa-graduation-cap" style="color: var(--primary);"></i>
        <span>Student Statistics</span>
    </h3>
</div>

<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
    <!-- Total Students -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Students</div>
            <div class="stat-value"><?= number_format($totalStudents); ?></div>
            <div class="stat-sub">Active Enrollments</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-users"></i>
        </div>
    </div>

    <!-- Male Students -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Male Students</div>
            <div class="stat-value"><?= number_format($totalMale); ?></div>
            <div class="stat-sub"><?= $totalStudents > 0 ? round(($totalMale / $totalStudents) * 100) : 0; ?>% of total</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-person"></i>
        </div>
    </div>

    <!-- Female Students -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Female Students</div>
            <div class="stat-value"><?= number_format($totalFemale); ?></div>
            <div class="stat-sub"><?= $totalStudents > 0 ? round(($totalFemale / $totalStudents) * 100) : 0; ?>% of total</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-person-dress"></i>
        </div>
    </div>

    <!-- Total Classes -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Classes</div>
            <div class="stat-value"><?= $totalClasses; ?></div>
            <div class="stat-sub">Class 1 to Class 12</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-school"></i>
        </div>
    </div>

    
</div>

<!-- ========================================================================
     2. DYNAMIC TEACHER STATISTICS (3 CARDS)
     ======================================================================== -->
<div style="margin: 28px 0 8px;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
        <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-chalkboard-user" style="color: var(--primary);"></i>
            <span>Teacher Overview</span>
        </h3>
        <a href="<?= BASE_URL; ?>/teachers/index.php" class="btn btn-sm btn-secondary">
            <i class="fa-solid fa-arrow-right"></i> Manage Teachers
        </a>
    </div>
</div>

<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));">
    <!-- Total Teachers -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Teachers</div>
            <div class="stat-value"><?= number_format($totalTeachers); ?></div>
            <div class="stat-sub">Faculty Members</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-chalkboard-user"></i>
        </div>
    </div>

    <!-- Active Teachers -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Active Teachers</div>
            <div class="stat-value" style="color: var(--success);"><?= number_format($activeTeachers); ?></div>
            <div class="stat-sub">Currently Active</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-user-check"></i>
        </div>
    </div>

    <!-- Inactive Teachers -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Inactive Teachers</div>
            <div class="stat-value" style="color: var(--warning);"><?= number_format($inactiveTeachers); ?></div>
            <div class="stat-sub">On Leave / Inactive</div>
        </div>
        <div class="stat-icon-wrapper icon-pink" style="background-color: var(--warning-light); color: var(--warning);">
            <i class="fa-solid fa-user-clock"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     3. TODAY'S ATTENDANCE SNAPSHOT
     ======================================================================== -->
<div style="margin: 28px 0 8px;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
        <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-calendar-check" style="color: #10b981;"></i>
            <span>Today's Attendance Snapshot</span>
        </h3>
        <div style="display: flex; gap: 8px;">
            <a href="<?= BASE_URL; ?>/attendance/take.php" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-clipboard-user"></i> Mark Attendance
            </a>
            <a href="<?= BASE_URL; ?>/attendance/reports.php" class="btn btn-sm btn-secondary">
                <i class="fa-solid fa-chart-column"></i> Detailed Reports
            </a>
        </div>
    </div>
</div>

<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
    <!-- Present Today -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Present Today</div>
            <div class="stat-value" style="color: var(--success);"><?= number_format($attPresentToday); ?></div>
            <div class="stat-sub"><?= date('l, F j'); ?></div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-user-check"></i>
        </div>
    </div>

    <!-- Absent Today -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Absent Today</div>
            <div class="stat-value" style="color: var(--danger);"><?= number_format($attAbsentToday); ?></div>
            <div class="stat-sub">Unexcused Absences</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-user-xmark"></i>
        </div>
    </div>

    <!-- Late Today -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Late Today</div>
            <div class="stat-value" style="color: var(--warning);"><?= number_format($attLateToday); ?></div>
            <div class="stat-sub">Tardy arrivals</div>
        </div>
        <div class="stat-icon-wrapper" style="background-color: var(--warning-light); color: var(--warning);">
            <i class="fa-solid fa-clock"></i>
        </div>
    </div>

    <!-- Attendance Percentage -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Attendance Rate</div>
            <div class="stat-value" style="color: var(--primary);"><?= $attRateToday; ?>%</div>
            <div class="stat-sub"><?= $attTotalMarkedToday; ?> Marked Students</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-percent"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     4. CLASS OVERVIEW SECTION (Class 1 to Class 12 Cards)
     ======================================================================== -->
<div class="card" id="classOverviewSection" style="margin-top: 24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-layer-group"></i>
            <span>Class Overview</span>
        </div>
        <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600;">
            12 Standard Academic Tiers
        </span>
    </div>

    <div class="classes-grid" style="margin-bottom: 0;">
        <?php foreach ($classesList as $index => $cName): ?>
            <?php
            preg_match('/\d+/', $cName, $matches);
            $cNum = $matches[0] ?? ($index + 1);
            ?>
            <div class="class-card">
                <div class="class-card-header">
                    <div class="class-icon-circle">
                        <span><?= $cNum; ?></span>
                    </div>
                </div>

                <div class="class-card-body">
                    <h4 class="class-card-title"><?= e($cName); ?></h4>
                </div>

                <div class="class-card-footer">
                    <a href="<?= BASE_URL; ?>/students/class.php?class=<?= $cNum; ?>" class="btn btn-primary class-card-btn">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i> View Students
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

