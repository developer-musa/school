<?php
/**
 * Exam & Results Module - Exam Overview Dashboard
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin or Teacher
require_auth();

$pageTitle = 'Exam Overview';
$activePage = 'exams_overview';

try {
    // 1. Total Exams
    $totalExams = (int)$pdo->query("SELECT COUNT(*) FROM exams")->fetchColumn();

    // 2. Total Students with Results
    $totalStudentsWithResults = (int)$pdo->query("SELECT COUNT(DISTINCT student_id) FROM exam_marks")->fetchColumn();

    // 3. Total Subjects Configured across exams
    $totalSubjects = (int)$pdo->query("SELECT COUNT(DISTINCT subject_name) FROM exam_subjects")->fetchColumn();

    // 4. Overall Passed and Failed Students count across all completed exam entries
    $passFailStmt = $pdo->query("
        SELECT 
            COALESCE(SUM(CASE WHEN fail_cnt = 0 THEN 1 ELSE 0 END), 0) AS passed_count,
            COALESCE(SUM(CASE WHEN fail_cnt > 0 THEN 1 ELSE 0 END), 0) AS failed_count
        FROM (
            SELECT student_id, exam_id, 
                   SUM(CASE WHEN status IN ('Fail', 'Absent') THEN 1 ELSE 0 END) AS fail_cnt
            FROM exam_marks
            GROUP BY exam_id, student_id
        ) AS student_exam_summary
    ");
    $passFail = $passFailStmt->fetch(PDO::FETCH_ASSOC);
    $totalPassed = (int)($passFail['passed_count'] ?? 0);
    $totalFailed = (int)($passFail['failed_count'] ?? 0);
    $totalEvaluated = $totalPassed + $totalFailed;
    $overallPassRate = ($totalEvaluated > 0) ? round(($totalPassed / $totalEvaluated) * 100, 1) : 0;

    // 5. Recent Exams (up to 5)
    $recentExamsStmt = $pdo->query("
        SELECT e.*, 
               (SELECT COUNT(*) FROM exam_subjects es WHERE es.exam_id = e.id) AS subjects_count,
               (SELECT COUNT(DISTINCT student_id) FROM exam_marks em WHERE em.exam_id = e.id) AS students_count
        FROM exams e
        ORDER BY e.id DESC
        LIMIT 5
    ");
    $recentExams = $recentExamsStmt->fetchAll(PDO::FETCH_ASSOC);

    // 6. Recent Results (up to 8 latest mark entries with student and subject names)
    $recentMarksStmt = $pdo->query("
        SELECT em.*, s.student_name, s.roll_number, s.class, s.section,
               es.subject_name, es.total_marks, es.pass_marks,
               e.exam_name
        FROM exam_marks em
        JOIN students s ON s.id = em.student_id
        JOIN exam_subjects es ON es.id = em.exam_subject_id
        JOIN exams e ON e.id = em.exam_id
        ORDER BY em.updated_at DESC, em.id DESC
        LIMIT 8
    ");
    $recentResults = $recentMarksStmt->fetchAll(PDO::FETCH_ASSOC);

    // 7. Exam Status Breakdown
    $statusCountsStmt = $pdo->query("
        SELECT status, COUNT(*) as count 
        FROM exams 
        GROUP BY status
    ");
    $statusCounts = $statusCountsStmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $completedExams = (int)($statusCounts['Completed'] ?? 0);
    $inProgressExams = (int)($statusCounts['In Progress'] ?? 0);
    $draftExams = (int)($statusCounts['Draft'] ?? 0);

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $totalExams = 0;
    $totalStudentsWithResults = 0;
    $totalSubjects = 0;
    $totalPassed = 0;
    $totalFailed = 0;
    $overallPassRate = 0;
    $recentExams = [];
    $recentResults = [];
    $completedExams = 0;
    $inProgressExams = 0;
    $draftExams = 0;
}

include __DIR__ . '/../includes/header.php';
?>

<!-- ========================================================================
     1. BANNER & QUICK ACTIONS
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-square-poll-vertical" style="color: var(--primary);"></i>
                <span>Exam & Results Overview</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Comprehensive analytics, exam schedules, marks administration, and student academic performance.
            </p>
        </div>
        <div class="action-buttons" style="flex-wrap: wrap;">
            <?php if (is_admin()): ?>
                <a href="<?= BASE_URL; ?>/exams/manage.php?action=create" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i> Create Exam
                </a>
                <a href="<?= BASE_URL; ?>/exams/subjects.php" class="btn btn-secondary">
                    <i class="fa-solid fa-book-bookmark"></i> Configure Subjects
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL; ?>/exams/enter_marks.php" class="btn btn-success">
                <i class="fa-solid fa-pen-to-square"></i> Enter Marks
            </a>
            <a href="<?= BASE_URL; ?>/exams/results.php" class="btn btn-info">
                <i class="fa-solid fa-square-poll-vertical"></i> View Results
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     2. KEY PERFORMANCE STATS CARDS
     ======================================================================== -->
<div class="stats-grid" style="margin-bottom: 24px;">
    <!-- Total Exams -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Exams</div>
            <div class="stat-value"><?= number_format($totalExams); ?></div>
            <div class="stat-sub"><?= $completedExams; ?> Completed &bull; <?= $inProgressExams; ?> In Progress</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-calendar-days"></i>
        </div>
    </div>

    <!-- Students with Results -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Evaluated Students</div>
            <div class="stat-value"><?= number_format($totalStudentsWithResults); ?></div>
            <div class="stat-sub">Across All Exam Series</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-user-graduate"></i>
        </div>
    </div>

    <!-- Passed Students -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Passed Students</div>
            <div class="stat-value" style="color: var(--success);"><?= number_format($totalPassed); ?></div>
            <div class="stat-sub"><?= $overallPassRate; ?>% Overall Pass Rate</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-circle-check"></i>
        </div>
    </div>

    <!-- Failed / Absent Students -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Failed / Need Attention</div>
            <div class="stat-value" style="color: var(--danger);"><?= number_format($totalFailed); ?></div>
            <div class="stat-sub">Failed in &ge;1 subject</div>
        </div>
        <div class="stat-icon-wrapper icon-pink" style="background: var(--danger-light); color: var(--danger);">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     3. RECENT EXAMS & RECENT RESULTS (TWO-COLUMN DASHBOARD)
     ======================================================================== -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 24px; margin-bottom: 24px;">

    <!-- Left Column: Recent Exams -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-clock-rotate-left" style="color: var(--primary);"></i>
                <span>Recent Exam Schedules</span>
            </div>
            <a href="<?= BASE_URL; ?>/exams/manage.php" class="btn btn-sm btn-secondary">
                View All <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>

        <?php if (empty($recentExams)): ?>
            <div class="empty-state" style="padding: 30px 20px;">
                <div class="empty-state-icon" style="font-size: 2.2rem; margin-bottom: 10px;">
                    <i class="fa-solid fa-calendar-xmark"></i>
                </div>
                <h4 class="empty-state-title" style="font-size: 1.05rem;">No Exams Found</h4>
                <p class="empty-state-text" style="font-size: 0.85rem;">Create your first academic exam schedule to get started.</p>
                <?php if (is_admin()): ?>
                    <a href="<?= BASE_URL; ?>/exams/manage.php?action=create" class="btn btn-primary btn-sm" style="margin-top: 10px;">
                        <i class="fa-solid fa-plus"></i> Create Exam
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Exam Name</th>
                            <th>Class</th>
                            <th>Period</th>
                            <th>Status</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentExams as $ex): ?>
                            <tr>
                                <td>
                                    <div style="font-weight: 700; color: var(--dark);">
                                        <?= e($ex['exam_name']); ?>
                                    </div>
                                    <div style="font-size: 0.74rem; color: var(--text-muted);">
                                        <?= e($ex['academic_year']); ?> &bull; <?= e($ex['exam_type']); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-info" style="font-size: 0.74rem;">
                                        <?= e($ex['class']); ?><?= ($ex['section'] !== 'All' ? ' - ' . e($ex['section']) : ''); ?>
                                    </span>
                                </td>
                                <td style="font-size: 0.78rem; white-space: nowrap; color: var(--text-muted);">
                                    <?= date('M d', strtotime($ex['start_date'])); ?> - <?= date('M d, Y', strtotime($ex['end_date'])); ?>
                                </td>
                                <td>
                                    <?= format_exam_status_badge($ex['status']); ?>
                                </td>
                                <td style="text-align: right;">
                                    <div class="action-buttons" style="justify-content: flex-end;">
                                        <a href="<?= BASE_URL; ?>/exams/enter_marks.php?exam_id=<?= (int)$ex['id']; ?>" class="btn btn-sm btn-primary" title="Enter Marks">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </a>
                                        <a href="<?= BASE_URL; ?>/exams/results.php?exam_id=<?= (int)$ex['id']; ?>" class="btn btn-sm btn-info" title="View Results">
                                            <i class="fa-solid fa-chart-column"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right Column: Recent Marks & Results -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-check-double" style="color: var(--success);"></i>
                <span>Recently Recorded Results</span>
            </div>
            <a href="<?= BASE_URL; ?>/exams/results.php" class="btn btn-sm btn-secondary">
                View All Results <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>

        <?php if (empty($recentResults)): ?>
            <div class="empty-state" style="padding: 30px 20px;">
                <div class="empty-state-icon" style="font-size: 2.2rem; margin-bottom: 10px;">
                    <i class="fa-solid fa-clipboard-question"></i>
                </div>
                <h4 class="empty-state-title" style="font-size: 1.05rem;">No Results Recorded Yet</h4>
                <p class="empty-state-text" style="font-size: 0.85rem;">Marks entered for students will appear here in real-time.</p>
                <a href="<?= BASE_URL; ?>/exams/enter_marks.php" class="btn btn-success btn-sm" style="margin-top: 10px;">
                    <i class="fa-solid fa-pen-to-square"></i> Enter Marks Now
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Class</th>
                            <th>Subject</th>
                            <th>Score</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentResults as $res): ?>
                            <?php
                            $pct = ($res['total_marks'] > 0 && !$res['is_absent']) ? round(($res['obtained_marks'] / $res['total_marks']) * 100, 1) : 0;
                            $gInfo = calculate_grade($pct);
                            ?>
                            <tr>
                                <td>
                                    <div style="font-weight: 700; color: var(--dark);">
                                        <?= e($res['student_name']); ?>
                                    </div>
                                    <div style="font-size: 0.74rem; color: var(--text-muted);">
                                        Roll #<?= e($res['roll_number']); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-gender-male" style="font-size: 0.72rem;">
                                        <?= e($res['class']); ?><?= !empty($res['section']) ? ' (' . e($res['section']) . ')' : ''; ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="font-weight: 600; font-size: 0.82rem;">
                                        <?= e($res['subject_name']); ?>
                                    </div>
                                    <div style="font-size: 0.72rem; color: var(--text-muted);">
                                        <?= e($res['exam_name']); ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($res['is_absent']): ?>
                                        <span class="badge badge-danger">Absent</span>
                                    <?php else: ?>
                                        <div style="font-weight: 800; color: var(--dark); font-size: 0.88rem;">
                                            <?= (float)$res['obtained_marks']; ?> <span style="font-size: 0.72rem; color: var(--text-muted); font-weight: 400;">/ <?= (float)$res['total_marks']; ?></span>
                                        </div>
                                        <div style="font-size: 0.72rem; color: var(--text-muted);">
                                            <?= $pct; ?>% &bull; Grade <?= $gInfo['grade']; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($res['is_absent']): ?>
                                        <span class="badge badge-danger">Absent</span>
                                    <?php elseif ($res['status'] === 'Pass'): ?>
                                        <span class="badge badge-success"><i class="fa-solid fa-check"></i> Pass</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger"><i class="fa-solid fa-xmark"></i> Fail</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- ========================================================================
     4. MODULE WORKFLOW GUIDE CARD
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px; background: #fdfdfe; border-left: 4px solid var(--primary);">
    <div class="card-header" style="border-bottom: none; margin-bottom: 0;">
        <div class="card-title" style="font-size: 0.98rem;">
            <i class="fa-solid fa-circle-info" style="color: var(--primary);"></i>
            <span>How Examination & Results Management Works</span>
        </div>
    </div>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 10px;">
        <div style="padding: 12px; background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
            <div style="font-weight: 700; color: var(--primary); font-size: 0.85rem; margin-bottom: 4px;">
                <i class="fa-solid fa-1"></i>. Manage Exams
            </div>
            <p style="margin: 0; font-size: 0.78rem; color: var(--text-muted);">
                Define academic exams, term dates, applicable grades, and manage exam lifecycle status.
            </p>
        </div>
        <div style="padding: 12px; background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
            <div style="font-weight: 700; color: var(--primary); font-size: 0.85rem; margin-bottom: 4px;">
                <i class="fa-solid fa-2"></i>. Subjects & Marks
            </div>
            <p style="margin: 0; font-size: 0.78rem; color: var(--text-muted);">
                Configure custom subject total and passing marks for each grade level with optional subject teachers.
            </p>
        </div>
        <div style="padding: 12px; background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
            <div style="font-weight: 700; color: var(--primary); font-size: 0.85rem; margin-bottom: 4px;">
                <i class="fa-solid fa-3"></i>. Enter Marks
            </div>
            <p style="margin: 0; font-size: 0.78rem; color: var(--text-muted);">
                Select exam, class, and subject to easily enter student scores or record excused absences.
            </p>
        </div>
        <div style="padding: 12px; background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
            <div style="font-weight: 700; color: var(--primary); font-size: 0.85rem; margin-bottom: 4px;">
                <i class="fa-solid fa-4"></i>. Report Cards & Reports
            </div>
            <p style="margin: 0; font-size: 0.78rem; color: var(--text-muted);">
                Generate printable student marksheets, class rankings, grade distribution, and performance analysis.
            </p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
