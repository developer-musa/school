<?php
/**
 * Exam & Results Module - Results Reports & Academic Analytics
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin or Teacher
require_auth();

$pageTitle = 'Results Reports & Analytics';
$activePage = 'exams_reports';

// 1. Fetch available exams
$examsList = $pdo->query("SELECT id, exam_name, academic_year, class, section, status FROM exams ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

$examId = (int)($_GET['exam_id'] ?? 0);
if ($examId === 0 && !empty($examsList)) {
    $examId = (int)$examsList[0]['id'];
}

$currentExam = null;
foreach ($examsList as $ex) {
    if ((int)$ex['id'] === $examId) {
        $currentExam = $ex;
        break;
    }
}

// ========================================================================
// CSV EXPORT HANDLER
// ========================================================================
if (isset($_GET['export']) && $_GET['export'] === 'csv' && $currentExam) {
    $filename = "Results_Report_" . preg_replace('/[^a-zA-Z0-9_-]/', '_', $currentExam['exam_name']) . "_" . date('Y-m-d') . ".csv";

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    // BOM for Excel UTF-8 compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // Title rows
    fputcsv($output, ['EduManage School Portal - Examination Results Report']);
    fputcsv($output, ['Examination:', $currentExam['exam_name'], 'Academic Year:', $currentExam['academic_year'], 'Date:', date('Y-m-d')]);
    fputcsv($output, []);

    // 1. Class Performance
    fputcsv($output, ['CLASS-WISE PERFORMANCE SUMMARY']);
    fputcsv($output, ['Class', 'Total Enrolled', 'Appeared', 'Passed', 'Failed', 'Pass Rate (%)', 'Highest Marks', 'Class Average']);

    $classStatsStmt = $pdo->prepare("
        SELECT 
            s.class,
            COUNT(DISTINCT s.id) as enrolled_count,
            COUNT(DISTINCT em.student_id) as appeared_count,
            SUM(CASE WHEN student_verdict.has_failed = 0 THEN 1 ELSE 0 END) as passed_count,
            SUM(CASE WHEN student_verdict.has_failed = 1 THEN 1 ELSE 0 END) as failed_count,
            MAX(student_verdict.total_score) as highest_score,
            AVG(student_verdict.total_score) as average_score
        FROM students s
        LEFT JOIN (
            SELECT student_id,
                   SUM(obtained_marks) as total_score,
                   MAX(CASE WHEN status IN ('Fail', 'Absent') THEN 1 ELSE 0 END) as has_failed
            FROM exam_marks
            WHERE exam_id = ?
            GROUP BY student_id
        ) as student_verdict ON student_verdict.student_id = s.id
        LEFT JOIN exam_marks em ON em.student_id = s.id AND em.exam_id = ?
        GROUP BY s.class
        ORDER BY s.class ASC
    ");
    $classStatsStmt->execute([$examId, $examId]);
    $csvClassStats = $classStatsStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($csvClassStats as $row) {
        $app = (int)$row['appeared_count'];
        $pass = (int)$row['passed_count'];
        $rate = ($app > 0) ? round(($pass / $app) * 100, 1) : 0;
        fputcsv($output, [
            $row['class'],
            $row['enrolled_count'],
            $app,
            $pass,
            $row['failed_count'],
            $rate . '%',
            round((float)$row['highest_score'], 1),
            round((float)$row['average_score'], 1)
        ]);
    }

    fputcsv($output, []);
    fputcsv($output, ['SUBJECT-WISE PERFORMANCE SUMMARY']);
    fputcsv($output, ['Subject', 'Class', 'Max Marks', 'Pass Marks', 'Examined', 'Passed', 'Failed', 'Subject Pass %', 'Highest Marks', 'Average Marks']);

    $csvSubjStmt = $pdo->prepare("
        SELECT es.subject_name, es.class, es.total_marks, es.pass_marks,
               COUNT(em.id) as examined_count,
               SUM(CASE WHEN em.status = 'Pass' THEN 1 ELSE 0 END) as passed_count,
               SUM(CASE WHEN em.status IN ('Fail', 'Absent') THEN 1 ELSE 0 END) as failed_count,
               MAX(em.obtained_marks) as highest_score,
               AVG(CASE WHEN em.is_absent = 0 THEN em.obtained_marks ELSE NULL END) as average_score
        FROM exam_subjects es
        LEFT JOIN exam_marks em ON em.exam_subject_id = es.id AND em.exam_id = ?
        WHERE es.exam_id = ?
        GROUP BY es.id
        ORDER BY es.class ASC, es.subject_name ASC
    ");
    $csvSubjStmt->execute([$examId, $examId]);
    $csvSubjs = $csvSubjStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($csvSubjs as $sb) {
        $exm = (int)$sb['examined_count'];
        $pas = (int)$sb['passed_count'];
        $rate = ($exm > 0) ? round(($pas / $exm) * 100, 1) : 0;
        fputcsv($output, [
            $sb['subject_name'],
            $sb['class'],
            $sb['total_marks'],
            $sb['pass_marks'],
            $exm,
            $pas,
            $sb['failed_count'],
            $rate . '%',
            round((float)$sb['highest_score'], 1),
            round((float)$sb['average_score'], 1)
        ]);
    }

    fclose($output);
    exit;
}

// ========================================================================
// 1. CLASS-WISE PERFORMANCE SUMMARY
// ========================================================================
$classPerformance = [];
if ($examId > 0) {
    $classStatsStmt = $pdo->prepare("
        SELECT 
            s.class,
            COUNT(DISTINCT s.id) as enrolled_count,
            COUNT(DISTINCT em.student_id) as appeared_count,
            SUM(CASE WHEN student_verdict.has_failed = 0 AND student_verdict.appeared = 1 THEN 1 ELSE 0 END) as passed_count,
            SUM(CASE WHEN student_verdict.has_failed = 1 AND student_verdict.appeared = 1 THEN 1 ELSE 0 END) as failed_count,
            MAX(student_verdict.total_score) as highest_score,
            AVG(CASE WHEN student_verdict.appeared = 1 THEN student_verdict.total_score ELSE NULL END) as average_score
        FROM students s
        LEFT JOIN (
            SELECT student_id,
                   SUM(obtained_marks) as total_score,
                   MAX(CASE WHEN status IN ('Fail', 'Absent') THEN 1 ELSE 0 END) as has_failed,
                   1 as appeared
            FROM exam_marks
            WHERE exam_id = ?
            GROUP BY student_id
        ) as student_verdict ON student_verdict.student_id = s.id
        LEFT JOIN exam_marks em ON em.student_id = s.id AND em.exam_id = ?
        GROUP BY s.class
        ORDER BY s.class ASC
    ");
    $classStatsStmt->execute([$examId, $examId]);
    $classPerformance = $classStatsStmt->fetchAll(PDO::FETCH_ASSOC);
}

// ========================================================================
// 2. SUBJECT-WISE PERFORMANCE ANALYSIS
// ========================================================================
$subjectAnalysis = [];
if ($examId > 0) {
    $subStmt = $pdo->prepare("
        SELECT es.id, es.subject_name, es.class, es.total_marks, es.pass_marks,
               t.teacher_name,
               COUNT(em.id) as examined_count,
               SUM(CASE WHEN em.status = 'Pass' THEN 1 ELSE 0 END) as passed_count,
               SUM(CASE WHEN em.status IN ('Fail', 'Absent') THEN 1 ELSE 0 END) as failed_count,
               MAX(CASE WHEN em.is_absent = 0 THEN em.obtained_marks ELSE 0 END) as highest_score,
               MIN(CASE WHEN em.is_absent = 0 AND em.obtained_marks IS NOT NULL THEN em.obtained_marks ELSE NULL END) as lowest_score,
               AVG(CASE WHEN em.is_absent = 0 THEN em.obtained_marks ELSE NULL END) as average_score
        FROM exam_subjects es
        LEFT JOIN teachers t ON t.id = es.teacher_id
        LEFT JOIN exam_marks em ON em.exam_subject_id = es.id AND em.exam_id = ?
        WHERE es.exam_id = ?
        GROUP BY es.id
        ORDER BY es.class ASC, es.subject_name ASC
    ");
    $subStmt->execute([$examId, $examId]);
    $subjectAnalysis = $subStmt->fetchAll(PDO::FETCH_ASSOC);
}

// ========================================================================
// 3. GRADE DISTRIBUTION CALCULATION
// ========================================================================
$gradeDistribution = [
    'A+' => 0, 'A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'E' => 0, 'F' => 0
];
$totalStudentsEvaluated = 0;

if ($examId > 0) {
    $studentTotalsStmt = $pdo->prepare("
        SELECT em.student_id,
               SUM(em.obtained_marks) as total_obtained,
               SUM(es.total_marks) as total_max
        FROM exam_marks em
        JOIN exam_subjects es ON es.id = em.exam_subject_id
        WHERE em.exam_id = ?
        GROUP BY em.student_id
    ");
    $studentTotalsStmt->execute([$examId]);
    $totals = $studentTotalsStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($totals as $row) {
        $tMax = (float)$row['total_max'];
        $tObt = (float)$row['total_obtained'];
        if ($tMax > 0) {
            $totalStudentsEvaluated++;
            $pct = round(($tObt / $tMax) * 100, 1);
            $gInfo = calculate_grade($pct);
            $gradeDistribution[$gInfo['grade']]++;
        }
    }
}

// ========================================================================
// 4. TOP PERFORMERS (HONOR ROLL)
// ========================================================================
$topPerformers = [];
if ($examId > 0) {
    $topStmt = $pdo->prepare("
        SELECT s.id, s.student_name, s.father_name, s.roll_number, s.class, s.section, s.student_photo,
               SUM(em.obtained_marks) as total_obtained,
               SUM(es.total_marks) as total_max,
               MAX(CASE WHEN em.status IN ('Fail', 'Absent') THEN 1 ELSE 0 END) as has_failed
        FROM exam_marks em
        JOIN students s ON s.id = em.student_id
        JOIN exam_subjects es ON es.id = em.exam_subject_id
        WHERE em.exam_id = ?
        GROUP BY s.id
        HAVING has_failed = 0 AND total_max > 0
        ORDER BY total_obtained DESC
        LIMIT 10
    ");
    $topStmt->execute([$examId]);
    $rawTop = $topStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rawTop as $k => $row) {
        $pct = round(($row['total_obtained'] / $row['total_max']) * 100, 1);
        $gInfo = calculate_grade($pct);
        $row['percentage'] = $pct;
        $row['grade'] = $gInfo['grade'];
        $row['badge_class'] = $gInfo['badge_class'];
        $row['rank'] = $k + 1;
        $topPerformers[] = $row;
    }
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-file-invoice" style="color: var(--primary);"></i>
                <span>Academic Examination Reports &amp; Analytics</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Statistical summaries, class-wide pass rates, subject performance indices, and honor roll recognition.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/exams/reports.php?exam_id=<?= (int)$examId; ?>&export=csv" class="btn btn-success" title="Download Excel/CSV Spreadsheet">
                <i class="fa-solid fa-file-csv"></i> Export to CSV
            </a>
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Print Report
            </button>
        </div>
    </div>
</div>

<!-- ========================================================================
     EXAM SELECTOR TOOLBAR
     ======================================================================== -->
<div class="card no-print" style="margin-bottom: 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/exams/reports.php" id="reportExamForm">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
            <div style="display: flex; align-items: center; gap: 12px; flex: 1; max-width: 450px;">
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); white-space: nowrap;">
                    Select Examination:
                </label>
                <select name="exam_id" class="form-control" onchange="document.getElementById('reportExamForm').submit()">
                    <?php foreach ($examsList as $ex): ?>
                        <option value="<?= (int)$ex['id']; ?>" <?= ($examId === (int)$ex['id']) ? 'selected' : ''; ?>>
                            <?= e($ex['exam_name']); ?> (<?= e($ex['academic_year']); ?> &bull; <?= e($ex['status']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display: flex; gap: 10px;">
                <a href="<?= BASE_URL; ?>/exams/results.php?exam_id=<?= (int)$examId; ?>" class="btn btn-secondary btn-sm">
                    <i class="fa-solid fa-square-poll-vertical"></i> View Results Ledger
                </a>
            </div>
        </div>
    </form>
</div>

<!-- ========================================================================
     GRADE DISTRIBUTION & TOP PERFORMERS SECTION (GRID)
     ======================================================================== -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px; margin-bottom: 24px;">
    
    <!-- Grade Distribution Card -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-chart-pie" style="color: var(--primary);"></i>
                <span>Overall Grade Distribution</span>
            </div>
            <span class="badge badge-info">
                <?= $totalStudentsEvaluated; ?> Students Evaluated
            </span>
        </div>
        
        <div style="padding: 16px 20px;">
            <?php if ($totalStudentsEvaluated === 0): ?>
                <div style="text-align: center; color: var(--text-muted); padding: 30px;">
                    No student results recorded yet for this examination.
                </div>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php
                    $gradeColors = [
                        'A+' => '#16a34a', 'A' => '#22c55e', 'B' => '#2563eb',
                        'C' => '#0ea5e9',  'D' => '#f59e0b', 'E' => '#ea580c', 'F' => '#dc2626'
                    ];
                    foreach ($gradeDistribution as $grd => $count):
                        $barPct = ($totalStudentsEvaluated > 0) ? round(($count / $totalStudentsEvaluated) * 100, 1) : 0;
                    ?>
                        <div>
                            <div style="display: flex; justify-content: space-between; font-size: 0.82rem; font-weight: 700; margin-bottom: 4px;">
                                <span>Grade <?= $grd; ?> (<?= $count; ?> <?= $count === 1 ? 'student' : 'students'; ?>)</span>
                                <span style="color: <?= $gradeColors[$grd]; ?>;"><?= $barPct; ?>%</span>
                            </div>
                            <div style="background: #e2e8f0; height: 10px; border-radius: 5px; overflow: hidden;">
                                <div style="background: <?= $gradeColors[$grd]; ?>; width: <?= $barPct; ?>%; height: 100%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Top High Achievers (Honor Roll) -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-trophy" style="color: #f59e0b;"></i>
                <span>Honor Roll &bull; Top Performers</span>
            </div>
            <span class="badge badge-primary">
                Top 10 High Achievers
            </span>
        </div>

        <?php if (empty($topPerformers)): ?>
            <div class="empty-state" style="padding: 30px;">
                <div class="empty-state-icon" style="font-size: 2rem; margin-bottom: 8px;">
                    <i class="fa-solid fa-award"></i>
                </div>
                <p class="empty-state-text" style="font-size: 0.85rem;">
                    Students who pass all subjects will be recognized here in rank order.
                </p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width: 45px; text-align: center;">Rank</th>
                            <th>Student Name</th>
                            <th>Class</th>
                            <th style="text-align: center;">Score</th>
                            <th style="text-align: center;">Percentage</th>
                            <th style="text-align: center;">Grade</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topPerformers as $top): ?>
                            <tr>
                                <td style="text-align: center; font-weight: 800;">
                                    <?php if ($top['rank'] === 1): ?>
                                        <i class="fa-solid fa-medal" style="color: #eab308; font-size: 1.1rem;" title="1st Place"></i>
                                    <?php elseif ($top['rank'] === 2): ?>
                                        <i class="fa-solid fa-medal" style="color: #94a3b8; font-size: 1.1rem;" title="2nd Place"></i>
                                    <?php elseif ($top['rank'] === 3): ?>
                                        <i class="fa-solid fa-medal" style="color: #d97706; font-size: 1.1rem;" title="3rd Place"></i>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted); font-size: 0.85rem;">#<?= $top['rank']; ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 700; color: var(--dark); font-size: 0.88rem;">
                                        <?= e($top['student_name']); ?>
                                    </div>
                                    <div style="font-size: 0.72rem; color: var(--text-muted);">
                                        Roll #<?= e($top['roll_number']); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-info" style="font-size: 0.72rem;">
                                        <?= e($top['class']); ?> &bull; Sec <?= e($top['section']); ?>
                                    </span>
                                </td>
                                <td style="text-align: center; font-weight: 700; color: var(--dark);">
                                    <?= (float)$top['total_obtained']; ?> <span style="font-size: 0.7rem; color: var(--text-muted); font-weight: 400;">/ <?= (float)$top['total_max']; ?></span>
                                </td>
                                <td style="text-align: center; font-weight: 800; color: var(--primary);">
                                    <?= $top['percentage']; ?>%
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge <?= $top['badge_class']; ?>" style="font-size: 0.75rem;">
                                        <?= $top['grade']; ?>
                                    </span>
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
     CLASS-WISE PERFORMANCE SUMMARY TABLE
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-chalkboard-user" style="color: var(--primary);"></i>
            <span>Class-Wise Performance Summary</span>
        </div>
    </div>

    <?php if (empty($classPerformance)): ?>
        <div class="empty-state">
            <p class="empty-state-text">No class performance records available for this exam.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 45px; text-align: center;">#</th>
                        <th>Class Level</th>
                        <th style="text-align: center;">Enrolled</th>
                        <th style="text-align: center;">Evaluated</th>
                        <th style="text-align: center;">Passed</th>
                        <th style="text-align: center;">Failed</th>
                        <th style="text-align: center;">Pass Percentage</th>
                        <th style="text-align: center;">Highest Score</th>
                        <th style="text-align: center;">Class Average</th>
                        <th style="text-align: right;" class="no-print">Quick Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($classPerformance as $idx => $cp): ?>
                        <?php
                        $appCount = (int)$cp['appeared_count'];
                        $passCount = (int)$cp['passed_count'];
                        $failCount = (int)$cp['failed_count'];
                        $passRate = ($appCount > 0) ? round(($passCount / $appCount) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td style="text-align: center;"><?= $idx + 1; ?></td>
                            <td>
                                <strong style="color: var(--dark); font-size: 0.92rem;"><?= e($cp['class']); ?></strong>
                            </td>
                            <td style="text-align: center; font-weight: 600;">
                                <?= (int)$cp['enrolled_count']; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: var(--dark);">
                                <?= $appCount; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: var(--success);">
                                <?= $passCount; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: var(--danger);">
                                <?= $failCount; ?>
                            </td>
                            <td style="text-align: center;">
                                <span class="badge <?= $passRate >= 70 ? 'badge-success' : ($passRate >= 40 ? 'badge-warning' : 'badge-danger'); ?>" style="font-weight: 700; font-size: 0.78rem;">
                                    <?= $passRate; ?>%
                                </span>
                            </td>
                            <td style="text-align: center; font-weight: 700;">
                                <?= $cp['highest_score'] !== null ? round((float)$cp['highest_score'], 1) : '-'; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700;">
                                <?= $cp['average_score'] !== null ? round((float)$cp['average_score'], 1) : '-'; ?>
                            </td>
                            <td style="text-align: right;" class="no-print">
                                <a href="<?= BASE_URL; ?>/exams/results.php?exam_id=<?= (int)$examId; ?>&class=<?= urlencode($cp['class']); ?>" class="btn btn-sm btn-info" title="View Detailed Roster">
                                    <i class="fa-solid fa-list-check"></i> Details
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ========================================================================
     SUBJECT-WISE PERFORMANCE ANALYSIS TABLE
     ======================================================================== -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-book-bookmark" style="color: var(--primary);"></i>
            <span>Subject-Wise Performance Analysis</span>
        </div>
    </div>

    <?php if (empty($subjectAnalysis)): ?>
        <div class="empty-state">
            <p class="empty-state-text">No subjects configured or evaluated for this exam.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 45px; text-align: center;">#</th>
                        <th>Subject Name</th>
                        <th>Class</th>
                        <th>Subject Faculty</th>
                        <th style="text-align: center;">Max Marks</th>
                        <th style="text-align: center;">Pass Marks</th>
                        <th style="text-align: center;">Examined</th>
                        <th style="text-align: center;">Passed</th>
                        <th style="text-align: center;">Failed</th>
                        <th style="text-align: center;">Subject Pass %</th>
                        <th style="text-align: center;">Highest / Average</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjectAnalysis as $idx => $sa): ?>
                        <?php
                        $exmCount = (int)$sa['examined_count'];
                        $pasCount = (int)$sa['passed_count'];
                        $flCount = (int)$sa['failed_count'];
                        $subPassRate = ($exmCount > 0) ? round(($pasCount / $exmCount) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td style="text-align: center;"><?= $idx + 1; ?></td>
                            <td>
                                <strong style="color: var(--dark); font-size: 0.92rem;"><?= e($sa['subject_name']); ?></strong>
                            </td>
                            <td>
                                <span class="badge badge-info" style="font-size: 0.72rem;"><?= e($sa['class']); ?></span>
                            </td>
                            <td>
                                <?= !empty($sa['teacher_name']) ? e($sa['teacher_name']) : '<span style="color: var(--text-muted); font-size: 0.75rem;"><em>Unassigned</em></span>'; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: var(--dark);">
                                <?= (float)$sa['total_marks']; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: var(--success);">
                                <?= (float)$sa['pass_marks']; ?>
                            </td>
                            <td style="text-align: center; font-weight: 600;">
                                <?= $exmCount; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: var(--success);">
                                <?= $pasCount; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: var(--danger);">
                                <?= $flCount; ?>
                            </td>
                            <td style="text-align: center;">
                                <span class="badge <?= $subPassRate >= 70 ? 'badge-success' : ($subPassRate >= 40 ? 'badge-warning' : 'badge-danger'); ?>" style="font-weight: 700; font-size: 0.78rem;">
                                    <?= $subPassRate; ?>%
                                </span>
                            </td>
                            <td style="text-align: center; font-size: 0.85rem; font-weight: 700;">
                                <span style="color: var(--success);"><?= $sa['highest_score'] !== null ? round((float)$sa['highest_score'], 1) : '-'; ?></span>
                                <span style="color: var(--text-muted); font-weight: 400;">/</span>
                                <span style="color: var(--primary);"><?= $sa['average_score'] !== null ? round((float)$sa['average_score'], 1) : '-'; ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
