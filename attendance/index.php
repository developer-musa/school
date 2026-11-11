<?php
/**
 * Teacher Attendance System - Overview Dashboard
 * Displays daily attendance status for Admin or assigned classes for Teachers
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Allow either Admin or Teacher
require_auth();

$pageTitle = 'Attendance Overview';
$activePage = 'attendance_dashboard';

$selectedDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

$currentUser = get_logged_in_user();
$isTeacher = is_teacher();
$isAdmin = is_admin();
$teacherId = $isTeacher ? (int)($_SESSION['teacher_id'] ?? 0) : 0;

$dateFormatted = date('l, F j, Y', strtotime($selectedDate));
$isToday = ($selectedDate === date('Y-m-d'));

try {
    if ($isTeacher) {
        // Fetch only classes and sections assigned to this teacher
        $classesStmt = $pdo->prepare("
            SELECT tc.class, tc.section, 
                   COUNT(DISTINCT s.id) AS student_count
            FROM teacher_classes tc
            LEFT JOIN students s ON s.class = tc.class AND s.section = tc.section
            WHERE tc.teacher_id = :tid
            GROUP BY tc.class, tc.section
            ORDER BY tc.class ASC, tc.section ASC
        ");
        $classesStmt->execute([':tid' => $teacherId]);
        $assignedClasses = $classesStmt->fetchAll(PDO::FETCH_ASSOC);

        // For each assigned class, check attendance for selected date
        $classStatuses = [];
        $totalAssignedStudents = 0;
        $totalPresentToday = 0;
        $totalAbsentToday = 0;
        $totalLateToday = 0;
        $totalLeaveToday = 0;

        foreach ($assignedClasses as $ac) {
            $cls = $ac['class'];
            $sec = $ac['section'];
            $totalAssignedStudents += (int)$ac['student_count'];

            $attStmt = $pdo->prepare("
                SELECT status, COUNT(*) AS count
                FROM attendance
                WHERE class = :cls AND section = :sec AND attendance_date = :dt
                GROUP BY status
            ");
            $attStmt->execute([
                ':cls' => $cls,
                ':sec' => $sec,
                ':dt'  => $selectedDate
            ]);
            $rawCounts = $attStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            $pCount = (int)($rawCounts['Present'] ?? 0);
            $aCount = (int)($rawCounts['Absent'] ?? 0);
            $lCount = (int)($rawCounts['Late'] ?? 0);
            $lvCount = (int)($rawCounts['Leave'] ?? 0);
            $totalMarked = $pCount + $aCount + $lCount + $lvCount;

            $totalPresentToday += $pCount;
            $totalAbsentToday += $aCount;
            $totalLateToday += $lCount;
            $totalLeaveToday += $lvCount;

            $classStatuses[] = [
                'class' => $cls,
                'section' => $sec,
                'enrolled' => (int)$ac['student_count'],
                'is_marked' => ($totalMarked > 0),
                'present' => $pCount,
                'absent' => $aCount,
                'late' => $lCount,
                'leave' => $lvCount,
                'total_marked' => $totalMarked
            ];
        }

        // Recent 5 attendance logs submitted by this teacher
        $recentStmt = $pdo->prepare("
            SELECT a.attendance_date, a.class, a.section, COUNT(*) AS total_students,
                   SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                   SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
                   MAX(a.updated_at) AS last_updated
            FROM attendance a
            WHERE a.teacher_id = :tid
            GROUP BY a.attendance_date, a.class, a.section
            ORDER BY a.attendance_date DESC, last_updated DESC
            LIMIT 5
        ");
        $recentStmt->execute([':tid' => $teacherId]);
        $recentLogs = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

    } else {
        // Admin: View all classes & school-wide metrics
        $standardClasses = [
            'Class 1', 'Class 2', 'Class 3', 'Class 4',
            'Class 5', 'Class 6', 'Class 7', 'Class 8',
            'Class 9', 'Class 10', 'Class 11', 'Class 12'
        ];
        $sections = ['A', 'B'];

        // Overall stats for selected date
        $overallStmt = $pdo->prepare("
            SELECT 
                COUNT(*) AS total_marked,
                SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
                SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count,
                SUM(CASE WHEN status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
            FROM attendance
            WHERE attendance_date = :dt
        ");
        $overallStmt->execute([':dt' => $selectedDate]);
        $overallStats = $overallStmt->fetch(PDO::FETCH_ASSOC);

        $totalEnrolled = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
        $totalPresent = (int)($overallStats['present_count'] ?? 0);
        $totalAbsent = (int)($overallStats['absent_count'] ?? 0);
        $totalLate = (int)($overallStats['late_count'] ?? 0);
        $totalLeave = (int)($overallStats['leave_count'] ?? 0);
        $totalMarked = (int)($overallStats['total_marked'] ?? 0);

        // Fetch student counts grouped by class and section
        $studentCountsStmt = $pdo->query("SELECT class, section, COUNT(*) as count FROM students GROUP BY class, section");
        $rawStudentCounts = [];
        foreach ($studentCountsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rawStudentCounts[$row['class'] . '_' . $row['section']] = (int)$row['count'];
        }

        // Fetch attendance grouped by class and section for selected date
        $attClassStmt = $pdo->prepare("
            SELECT class, section, status, COUNT(*) as count
            FROM attendance
            WHERE attendance_date = :dt
            GROUP BY class, section, status
        ");
        $attClassStmt->execute([':dt' => $selectedDate]);
        $rawAtt = [];
        foreach ($attClassStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rawAtt[$row['class'] . '_' . $row['section']][$row['status']] = (int)$row['count'];
        }

        // Fetch assigned teacher names for each class & section
        $teacherAssignmentsStmt = $pdo->query("
            SELECT tc.class, tc.section, t.teacher_name 
            FROM teacher_classes tc
            JOIN teachers t ON tc.teacher_id = t.id
        ");
        $teacherMap = [];
        foreach ($teacherAssignmentsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $teacherMap[$row['class'] . '_' . $row['section']][] = $row['teacher_name'];
        }
    }
} catch (PDOException $e) {
    set_flash('danger', 'Database query error: ' . $e->getMessage());
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Render Flash Messages -->
<?= render_flash(); ?>

<!-- Top Welcome & Date Selector Bar -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-calendar-check" style="color: var(--primary);"></i>
                <span><?= $isTeacher ? 'Teacher Attendance Portal' : 'School Attendance Dashboard'; ?></span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                <?= $isTeacher 
                    ? 'Welcome, <strong>' . e($currentUser['name']) . '</strong> (' . e($_SESSION['teacher_subject'] ?? 'Teacher') . '). Manage daily attendance for your assigned classes.' 
                    : 'Real-time daily attendance tracking across all 12 academic grades and sections.'; ?>
            </p>
        </div>

        <!-- Date Filter & Quick Actions -->
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <form method="GET" action="<?= BASE_URL; ?>/attendance/index.php" style="display: flex; align-items: center; gap: 8px;">
                <input type="date" name="date" class="form-control" value="<?= e($selectedDate); ?>" max="<?= date('Y-m-d'); ?>" style="height: 38px; font-weight: 600;" onchange="this.form.submit()">
                <button type="submit" class="btn btn-secondary btn-sm" style="height: 38px;">
                    <i class="fa-solid fa-filter"></i> Go
                </button>
            </form>

            <a href="<?= BASE_URL; ?>/attendance/take.php" class="btn btn-primary btn-sm" style="height: 38px;">
                <i class="fa-solid fa-clipboard-user"></i> Mark Attendance
            </a>

            <a href="<?= BASE_URL; ?>/attendance/reports.php" class="btn btn-secondary btn-sm" style="height: 38px;">
                <i class="fa-solid fa-chart-column"></i> Reports
            </a>

            <a href="<?= BASE_URL; ?>/attendance/register.php" class="btn btn-secondary btn-sm" style="height: 38px;">
                <i class="fa-solid fa-table"></i> Monthly Register
            </a>

            <?php if ($isAdmin): ?>
                <a href="<?= BASE_URL; ?>/attendance/manage_assignments.php" class="btn btn-secondary btn-sm" style="height: 38px; border-color: #0284c7; color: #0284c7;">
                    <i class="fa-solid fa-user-gear"></i> Assign Teachers
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ========================================================================
     KPI STATS CARDS
     ======================================================================== -->
<?php
$presentRate = 0;
if ($isTeacher) {
    $totalMarkedToday = $totalPresentToday + $totalAbsentToday + $totalLateToday + $totalLeaveToday;
    if ($totalMarkedToday > 0) {
        $presentRate = round((($totalPresentToday + $totalLateToday) / $totalMarkedToday) * 100, 1);
    }
} else {
    if ($totalMarked > 0) {
        $presentRate = round((($totalPresent + $totalLate) / $totalMarked) * 100, 1);
    }
}
?>

<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); margin-bottom: 24px;">
    <!-- Present -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Present</div>
            <div class="stat-value" style="color: var(--success);"><?= $isTeacher ? $totalPresentToday : $totalPresent; ?></div>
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
            <div class="stat-value" style="color: var(--danger);"><?= $isTeacher ? $totalAbsentToday : $totalAbsent; ?></div>
            <div class="stat-sub">Needs Attention</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-user-xmark"></i>
        </div>
    </div>

    <!-- Late -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Late</div>
            <div class="stat-value" style="color: var(--warning);"><?= $isTeacher ? $totalLateToday : $totalLate; ?></div>
            <div class="stat-sub">Arrived After Bell</div>
        </div>
        <div class="stat-icon-wrapper" style="background: #fffbeb; color: var(--warning);">
            <i class="fa-solid fa-clock"></i>
        </div>
    </div>

    <!-- Leave -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">On Leave</div>
            <div class="stat-value" style="color: #6366f1;"><?= $isTeacher ? $totalLeaveToday : $totalLeave; ?></div>
            <div class="stat-sub">Excused Absence</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-envelope-open-text"></i>
        </div>
    </div>

    <!-- Attendance Rate -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Attendance Rate</div>
            <div class="stat-value" style="color: var(--primary);"><?= $presentRate; ?>%</div>
            <div class="stat-sub"><?= ($isTeacher ? $totalMarkedToday : $totalMarked); ?> Students Recorded</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-percent"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     TEACHER VIEW: ASSIGNED CLASSES LIST
     ======================================================================== -->
<?php if ($isTeacher): ?>
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-chalkboard"></i>
                <span>My Assigned Classes &mdash; Attendance for <?= $dateFormatted; ?></span>
            </div>
            <span class="badge badge-info" style="font-size: 0.8rem;">
                <?= count($assignedClasses); ?> Assigned Class<?= count($assignedClasses) > 1 ? 'es' : ''; ?>
            </span>
        </div>

        <?php if (empty($assignedClasses)): ?>
            <div style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                <i class="fa-solid fa-user-slash" style="font-size: 2.5rem; color: #cbd5e1; margin-bottom: 12px; display: block;"></i>
                <h4 style="font-size: 1.1rem; color: var(--dark); margin-bottom: 6px;">No Classes Assigned Yet</h4>
                <p style="font-size: 0.9rem; max-width: 480px; margin: 0 auto;">
                    You are not assigned to any class or section yet. Please ask the school administrator to assign your classes in the system.
                </p>
            </div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px;">
                <?php foreach ($classStatuses as $cs): ?>
                    <div style="background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px; box-shadow: var(--shadow-sm); display: flex; flex-direction: column; justify-content: space-between;">
                        <div>
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span style="width: 38px; height: 38px; border-radius: 50%; background: #e0e7ff; color: var(--primary); display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1rem;">
                                        <?= preg_replace('/\D/', '', $cs['class']) ?: 'C'; ?>
                                    </span>
                                    <div>
                                        <h4 style="font-size: 1.05rem; font-weight: 800; color: var(--dark); margin: 0;">
                                            <?= e($cs['class']); ?> &mdash; Sec <?= e($cs['section']); ?>
                                        </h4>
                                        <span style="font-size: 0.8rem; color: var(--text-muted);">
                                            <?= $cs['enrolled']; ?> Enrolled Students
                                        </span>
                                    </div>
                                </div>

                                <?php if ($cs['enrolled'] === 0): ?>
                                    <span class="badge badge-secondary" style="font-size: 0.78rem; padding: 5px 10px; background: #e2e8f0; color: #64748b;">
                                        <i class="fa-solid fa-ban"></i> No Students
                                    </span>
                                <?php elseif ($cs['is_marked']): ?>
                                    <span class="badge badge-success" style="font-size: 0.78rem; padding: 5px 10px;">
                                        <i class="fa-solid fa-circle-check"></i> Completed
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-warning" style="font-size: 0.78rem; padding: 5px 10px;">
                                        <i class="fa-solid fa-clock"></i> Pending
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Breakdown Pills if marked -->
                            <?php if ($cs['enrolled'] === 0): ?>
                                <p style="font-size: 0.84rem; color: var(--text-muted); margin: 14px 0 18px; font-style: italic;">
                                    No students are enrolled in this assigned section yet.
                                </p>
                            <?php elseif ($cs['is_marked']): ?>
                                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin: 12px 0 16px; text-align: center; font-size: 0.78rem;">
                                    <div style="background: #ecfdf5; color: #065f46; padding: 6px 4px; border-radius: 6px; border: 1px solid #a7f3d0;">
                                        <div style="font-weight: 800; font-size: 1rem;"><?= $cs['present']; ?></div>
                                        <div>Present</div>
                                    </div>
                                    <div style="background: #fef2f2; color: #991b1b; padding: 6px 4px; border-radius: 6px; border: 1px solid #fecaca;">
                                        <div style="font-weight: 800; font-size: 1rem;"><?= $cs['absent']; ?></div>
                                        <div>Absent</div>
                                    </div>
                                    <div style="background: #fffbeb; color: #92400e; padding: 6px 4px; border-radius: 6px; border: 1px solid #fde68a;">
                                        <div style="font-weight: 800; font-size: 1rem;"><?= $cs['late']; ?></div>
                                        <div>Late</div>
                                    </div>
                                    <div style="background: #eef2ff; color: #3730a3; padding: 6px 4px; border-radius: 6px; border: 1px solid #c7d2fe;">
                                        <div style="font-weight: 800; font-size: 1rem;"><?= $cs['leave']; ?></div>
                                        <div>Leave</div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <p style="font-size: 0.84rem; color: var(--text-muted); margin: 14px 0 18px;">
                                    Attendance has not yet been submitted for this date. Click below to take attendance.
                                </p>
                            <?php endif; ?>
                        </div>

                        <div>
                            <?php if ($cs['enrolled'] === 0): ?>
                                <button type="button" class="btn btn-secondary" disabled 
                                        style="width: 100%; justify-content: center; font-weight: 600; opacity: 0.6; cursor: not-allowed;">
                                    <i class="fa-solid fa-ban"></i> No Students to Mark
                                </button>
                            <?php else: ?>
                                <a href="<?= BASE_URL; ?>/attendance/take.php?class=<?= urlencode($cs['class']); ?>&section=<?= urlencode($cs['section']); ?>&date=<?= urlencode($selectedDate); ?>" 
                                   class="btn <?= $cs['is_marked'] ? 'btn-secondary' : 'btn-primary'; ?>" 
                                   style="width: 100%; justify-content: center; font-weight: 700;">
                                    <i class="fa-solid <?= $cs['is_marked'] ? 'fa-pen-to-square' : 'fa-clipboard-check'; ?>"></i>
                                    <?= $cs['is_marked'] ? 'Review / Edit Attendance' : 'Mark Attendance Now'; ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Recent Submissions Log for this teacher -->
    <?php if (!empty($recentLogs)): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>My Recent Attendance Submissions</span>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Class & Section</th>
                            <th>Total Students</th>
                            <th>Present</th>
                            <th>Absent</th>
                            <th>Last Updated</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentLogs as $rl): ?>
                            <tr>
                                <td style="font-weight: 700; color: var(--dark);">
                                    <?= date('M d, Y', strtotime($rl['attendance_date'])); ?>
                                </td>
                                <td>
                                    <span class="badge badge-primary"><?= e($rl['class']); ?></span>
                                    <span class="ssp-section-circle" style="width: 24px; height: 24px; font-size: 0.75rem;"><?= e($rl['section']); ?></span>
                                </td>
                                <td><?= $rl['total_students']; ?> Students</td>
                                <td><span class="badge badge-status-present"><?= $rl['present_count']; ?> Present</span></td>
                                <td><span class="badge badge-status-absent"><?= $rl['absent_count']; ?> Absent</span></td>
                                <td style="font-size: 0.82rem; color: var(--text-muted);">
                                    <?= date('M d, h:i A', strtotime($rl['last_updated'])); ?>
                                </td>
                                <td style="text-align: right;">
                                    <a href="<?= BASE_URL; ?>/attendance/take.php?class=<?= urlencode($rl['class']); ?>&section=<?= urlencode($rl['section']); ?>&date=<?= urlencode($rl['attendance_date']); ?>" 
                                       class="btn btn-sm btn-secondary" title="View / Edit">
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

<!-- ========================================================================
     ADMIN VIEW: ALL 12 CLASSES DIRECTORY (Class 1 to 12 & Sections A/B)
     ======================================================================== -->
<?php else: ?>
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
            <div class="card-title">
                <i class="fa-solid fa-layer-group"></i>
                <span>Academic Classes & Sections Attendance &mdash; <?= $dateFormatted; ?></span>
            </div>
            
            <!-- Section Filter Tabs & Action -->
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <div class="section-filter-pills" style="display: inline-flex; background: #f1f5f9; padding: 3px; border-radius: var(--radius-md); border: 1px solid #e2e8f0;">
                    <button type="button" class="btn btn-sm sec-filter-btn active" data-filter="all" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; background: var(--primary); color: #fff;">
                        All Sections (24)
                    </button>
                    <button type="button" class="btn btn-sm sec-filter-btn" data-filter="A" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; background: transparent; color: #475569;">
                        Section A (12)
                    </button>
                    <button type="button" class="btn btn-sm sec-filter-btn" data-filter="B" style="font-size: 0.78rem; font-weight: 700; padding: 4px 10px; border-radius: 6px; border: none; background: transparent; color: #475569;">
                        Section B (12)
                    </button>
                </div>

                <a href="<?= BASE_URL; ?>/attendance/take.php?date=<?= urlencode($selectedDate); ?>" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-plus"></i> Mark Any Class
                </a>
            </div>
        </div>

        <div class="classes-grid attendance-cards-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px;">
            <?php foreach ($standardClasses as $clsIndex => $cls): ?>
                <?php 
                preg_match('/\d+/', $cls, $cMatch);
                $cNum = $cMatch[0] ?? ($clsIndex + 1);
                ?>
                <?php foreach ($sections as $sec): ?>
                    <?php
                    $key = $cls . '_' . $sec;
                    $enrolled = $rawStudentCounts[$key] ?? 0;
                    $attMap = $rawAtt[$key] ?? [];
                    $p = $attMap['Present'] ?? 0;
                    $a = $attMap['Absent'] ?? 0;
                    $l = $attMap['Late'] ?? 0;
                    $lv = $attMap['Leave'] ?? 0;
                    $markedCount = $p + $a + $l + $lv;
                    $isMarked = ($markedCount > 0);
                    $assignedTeachers = $teacherMap[$key] ?? [];
                    ?>
                    <div class="class-card attendance-class-card" data-section="<?= e($sec); ?>" 
                         style="background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 18px 16px; display: flex; flex-direction: column; justify-content: space-between; text-align: left; align-items: stretch; box-shadow: var(--shadow-sm); transition: all 0.2s ease-in-out;">
                        <div>
                            <!-- Card Header: Number Icon + Class & Section + Status Badge -->
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div class="class-icon-circle" style="width: 44px; height: 44px; font-size: 1.1rem; flex-shrink: 0;">
                                        <span><?= $cNum; ?></span>
                                    </div>
                                    <div>
                                        <h4 class="class-card-title" style="font-size: 1.05rem; font-weight: 800; color: var(--dark); margin: 0; line-height: 1.2;">
                                            <?= e($cls); ?>
                                        </h4>
                                        <div style="display: flex; align-items: center; gap: 6px; margin-top: 3px;">
                                            <span class="ssp-section-circle" style="width: 22px; height: 22px; font-size: 0.75rem; font-weight: 800;">
                                                <?= e($sec); ?>
                                            </span>
                                            <span style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted);">
                                                Section <?= e($sec); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <?php if ($enrolled === 0): ?>
                                        <span class="badge badge-secondary" style="font-size: 0.72rem; padding: 4px 8px; background: #e2e8f0; color: #64748b;">
                                            <i class="fa-solid fa-ban"></i> No Students
                                        </span>
                                    <?php elseif ($isMarked): ?>
                                        <span class="badge badge-success" style="font-size: 0.72rem; padding: 4px 8px;">
                                            <i class="fa-solid fa-circle-check"></i> Completed
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-warning" style="font-size: 0.72rem; padding: 4px 8px;">
                                            <i class="fa-solid fa-clock"></i> Pending
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Enrollment & Teacher details -->
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-bottom: 12px; padding: 6px 10px; background: #f8fafc; border-radius: 6px; border: 1px solid #f1f5f9;">
                                <div style="display: flex; justify-content: space-between;">
                                    <span><i class="fa-solid fa-users" style="color: var(--primary);"></i> Enrolled:</span>
                                    <strong><?= $enrolled; ?> Students</strong>
                                </div>
                                <?php if (!empty($assignedTeachers)): ?>
                                    <div style="display: flex; justify-content: space-between; margin-top: 3px; color: var(--text-main);" title="Class Teacher">
                                        <span><i class="fa-solid fa-chalkboard-user" style="color: #0284c7;"></i> Teacher:</span>
                                        <strong><?= e($assignedTeachers[0]); ?></strong>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Attendance Breakdown or Pending Placeholder -->
                            <?php if ($enrolled === 0): ?>
                                <div style="height: 40px; margin-bottom: 14px; font-size: 0.8rem; color: #94a3b8; display: flex; align-items: center; justify-content: center; background: #f8fafc; border: 1px dashed #e2e8f0; border-radius: 6px;">
                                    <i class="fa-solid fa-user-xmark" style="margin-right: 6px;"></i> No students registered
                                </div>
                            <?php elseif ($isMarked): ?>
                                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px; margin-bottom: 14px; font-size: 0.74rem; text-align: center;">
                                    <div style="background: #ecfdf5; color: #065f46; padding: 5px 2px; border-radius: 5px; border: 1px solid #a7f3d0;">
                                        <strong style="display: block; font-size: 0.95rem;"><?= $p; ?></strong>
                                        <span>Present</span>
                                    </div>
                                    <div style="background: #fef2f2; color: #991b1b; padding: 5px 2px; border-radius: 5px; border: 1px solid #fecaca;">
                                        <strong style="display: block; font-size: 0.95rem;"><?= $a; ?></strong>
                                        <span>Absent</span>
                                    </div>
                                    <div style="background: #fffbeb; color: #92400e; padding: 5px 2px; border-radius: 5px; border: 1px solid #fde68a;">
                                        <strong style="display: block; font-size: 0.95rem;"><?= $l; ?></strong>
                                        <span>Late</span>
                                    </div>
                                    <div style="background: #eef2ff; color: #3730a3; padding: 5px 2px; border-radius: 5px; border: 1px solid #c7d2fe;">
                                        <strong style="display: block; font-size: 0.95rem;"><?= $lv; ?></strong>
                                        <span>Leave</span>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div style="height: 40px; margin-bottom: 14px; font-size: 0.8rem; color: #94a3b8; display: flex; align-items: center; justify-content: center; background: #fafafa; border: 1px dashed #e2e8f0; border-radius: 6px;">
                                    <i class="fa-solid fa-clipboard" style="margin-right: 6px;"></i> Not marked yet for this date
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Card Action Button -->
                        <div class="class-card-footer" style="margin-top: auto;">
                            <?php if ($enrolled === 0): ?>
                                <a href="<?= BASE_URL; ?>/students/add.php?class=<?= urlencode($cls); ?>&section=<?= urlencode($sec); ?>" 
                                   class="btn btn-sm btn-secondary class-card-btn" 
                                   style="font-size: 0.84rem; font-weight: 600; opacity: 0.75;">
                                    <i class="fa-solid fa-user-plus"></i> Add Students
                                </a>
                            <?php else: ?>
                                <a href="<?= BASE_URL; ?>/attendance/take.php?class=<?= urlencode($cls); ?>&section=<?= urlencode($sec); ?>&date=<?= urlencode($selectedDate); ?>" 
                                   class="btn btn-sm <?= $isMarked ? 'btn-secondary' : 'btn-primary'; ?> class-card-btn" 
                                   style="font-size: 0.84rem; font-weight: 700;">
                                    <i class="fa-solid <?= $isMarked ? 'fa-pen-to-square' : 'fa-clipboard-check'; ?>"></i>
                                    <?= $isMarked ? 'Review / Edit Attendance' : 'Mark Attendance'; ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Client-side Fast Section Filter Tabs Script -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const filterBtns = document.querySelectorAll('.sec-filter-btn');
        const cards = document.querySelectorAll('.attendance-class-card');

        filterBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                // Update active state
                filterBtns.forEach(b => {
                    b.classList.remove('active');
                    b.style.background = 'transparent';
                    b.style.color = '#475569';
                });
                this.classList.add('active');
                this.style.background = 'var(--primary)';
                this.style.color = '#ffffff';

                const targetSec = this.getAttribute('data-filter');

                cards.forEach(card => {
                    if (targetSec === 'all' || card.getAttribute('data-section') === targetSec) {
                        card.style.display = 'flex';
                    } else {
                        card.style.display = 'none';
                    }
                });
            });
        });
    });
    </script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
