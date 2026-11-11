<?php
/**
 * Exam & Results Module - Student Results Ledger
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin or Teacher
require_auth();

$pageTitle = 'Student Results';
$activePage = 'exams_results';

// 1. Fetch available exams
$examsList = $pdo->query("SELECT id, exam_name, academic_year, class, section, status FROM exams ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

$examId = (int)($_GET['exam_id'] ?? 0);
$selectedClass = trim($_GET['class'] ?? '');
$selectedSection = trim($_GET['section'] ?? '');
$searchStudent = trim($_GET['search'] ?? '');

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

$classesList = get_exam_classes_list($pdo);
$sectionsList = get_exam_sections_list($pdo);

if ($selectedClass === '' && $currentExam && $currentExam['class'] !== 'All') {
    $selectedClass = $currentExam['class'];
}
if ($selectedClass === '' && !empty($classesList)) {
    $selectedClass = $classesList[0];
}

// 2. Fetch configured subjects for this exam and class
$examSubjects = [];
if ($examId > 0 && $selectedClass !== '') {
    $subStmt = $pdo->prepare("
        SELECT id, subject_name, total_marks, pass_marks
        FROM exam_subjects
        WHERE exam_id = ? AND (class = ? OR class = 'All')
        ORDER BY subject_name ASC
    ");
    $subStmt->execute([$examId, $selectedClass]);
    $examSubjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);
}

// 3. Fetch students and their marks in this exam
$studentsResults = [];
$totalClassMarksMax = 0;
foreach ($examSubjects as $es) {
    $totalClassMarksMax += (float)$es['total_marks'];
}

if ($examId > 0 && $selectedClass !== '') {
    $where = ["s.class = ?"];
    $params = [$selectedClass];

    if ($selectedSection !== '' && $selectedSection !== 'All') {
        $where[] = "s.section = ?";
        $params[] = $selectedSection;
    }

    if ($searchStudent !== '') {
        $where[] = "(s.student_name LIKE ? OR s.roll_number LIKE ?)";
        $params[] = "%{$searchStudent}%";
        $params[] = "%{$searchStudent}%";
    }

    $whereSql = implode(" AND ", $where);
    $stQuery = $pdo->prepare("
        SELECT s.id, s.student_name, s.father_name, s.roll_number, s.class, s.section, s.gender, s.student_photo
        FROM students s
        WHERE {$whereSql}
        ORDER BY s.section ASC, CAST(s.roll_number AS UNSIGNED) ASC, s.student_name ASC
    ");
    $stQuery->execute($params);
    $students = $stQuery->fetchAll(PDO::FETCH_ASSOC);

    // Fetch marks for each student
    if (!empty($students) && !empty($examSubjects)) {
        $subjectIds = array_column($examSubjects, 'id');
        $inClause = implode(',', array_fill(0, count($subjectIds), '?'));

        $marksStmt = $pdo->prepare("
            SELECT student_id, exam_subject_id, obtained_marks, is_absent, status
            FROM exam_marks
            WHERE exam_id = ? AND exam_subject_id IN ({$inClause})
        ");
        $marksStmt->execute(array_merge([$examId], $subjectIds));
        $allMarksRaw = $marksStmt->fetchAll(PDO::FETCH_ASSOC);

        // Group marks by student_id and exam_subject_id
        $groupedMarks = [];
        foreach ($allMarksRaw as $m) {
            $groupedMarks[$m['student_id']][$m['exam_subject_id']] = $m;
        }

        foreach ($students as $st) {
            $stId = (int)$st['id'];
            $stMarks = $groupedMarks[$stId] ?? [];

            $totalObtained = 0;
            $hasAnyFail = false;
            $hasAnyAbsent = false;
            $subjectsRecorded = 0;

            $subjectBreakdown = [];
            foreach ($examSubjects as $sb) {
                $sbId = (int)$sb['id'];
                $mEntry = $stMarks[$sbId] ?? null;

                if ($mEntry) {
                    $subjectsRecorded++;
                    if ($mEntry['is_absent']) {
                        $hasAnyAbsent = true;
                        $hasAnyFail = true;
                        $subjectBreakdown[$sbId] = ['marks' => 'ABS', 'status' => 'Absent'];
                    } else {
                        $obt = (float)$mEntry['obtained_marks'];
                        $totalObtained += $obt;
                        if ($mEntry['status'] === 'Fail') {
                            $hasAnyFail = true;
                        }
                        $subjectBreakdown[$sbId] = ['marks' => $obt, 'status' => $mEntry['status']];
                    }
                } else {
                    $subjectBreakdown[$sbId] = ['marks' => '-', 'status' => 'Pending'];
                }
            }

            $percentage = ($totalClassMarksMax > 0 && $subjectsRecorded > 0) 
                ? round(($totalObtained / $totalClassMarksMax) * 100, 1) 
                : 0;

            $gradeInfo = calculate_grade($percentage);
            $finalStatus = ($subjectsRecorded === 0) ? 'Pending' : (($hasAnyFail || $hasAnyAbsent) ? 'Fail' : 'Pass');

            $studentsResults[] = [
                'student' => $st,
                'breakdown' => $subjectBreakdown,
                'total_obtained' => $totalObtained,
                'total_max' => $totalClassMarksMax,
                'percentage' => $percentage,
                'grade' => $gradeInfo['grade'],
                'grade_badge' => $gradeInfo['badge_class'],
                'remarks' => $gradeInfo['remarks'],
                'status' => $finalStatus,
                'subjects_recorded' => $subjectsRecorded
            ];
        }

        // Calculate Rank / Position in Class based on Total Obtained Marks
        usort($studentsResults, function($a, $b) {
            if ($b['total_obtained'] == $a['total_obtained']) {
                return $b['percentage'] <=> $a['percentage'];
            }
            return ($b['total_obtained'] > $a['total_obtained']) ? 1 : -1;
        });

        // Assign ranks (handle ties cleanly)
        $currentRank = 1;
        foreach ($studentsResults as $k => $row) {
            if ($row['subjects_recorded'] > 0 && $row['status'] !== 'Pending') {
                $studentsResults[$k]['rank'] = $currentRank++;
            } else {
                $studentsResults[$k]['rank'] = '-';
            }
        }

        // Sort back by roll number or section for standard ledger view
        usort($studentsResults, function($a, $b) {
            $secCmp = strcmp($a['student']['section'], $b['student']['section']);
            if ($secCmp !== 0) return $secCmp;
            return ((int)$a['student']['roll_number']) <=> ((int)$b['student']['roll_number']);
        });
    }
}

// Analytics for this selected class
$totalClassStudents = count($studentsResults);
$passedInClass = 0;
$failedInClass = 0;
$classTotalScoreSum = 0;
$topScorer = null;
$highestScore = -1;

foreach ($studentsResults as $r) {
    if ($r['subjects_recorded'] > 0) {
        if ($r['status'] === 'Pass') $passedInClass++;
        if ($r['status'] === 'Fail') $failedInClass++;
        $classTotalScoreSum += $r['total_obtained'];
        if ($r['total_obtained'] > $highestScore) {
            $highestScore = $r['total_obtained'];
            $topScorer = $r;
        }
    }
}
$evaluatedClassStudents = $passedInClass + $failedInClass;
$classPassRate = ($evaluatedClassStudents > 0) ? round(($passedInClass / $evaluatedClassStudents) * 100, 1) : 0;
$classAverageScore = ($evaluatedClassStudents > 0) ? round($classTotalScoreSum / $evaluatedClassStudents, 1) : 0;

include __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-square-poll-vertical" style="color: var(--primary);"></i>
                <span>Student Academic Results Ledger</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Consolidated gradebook, class ranking, marks breakdown, and printable student marksheets.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/exams/enter_marks.php?exam_id=<?= (int)$examId; ?>&class=<?= urlencode($selectedClass); ?>" class="btn btn-success">
                <i class="fa-solid fa-pen-to-square"></i> Enter / Edit Marks
            </a>
            <a href="<?= BASE_URL; ?>/exams/reports.php?exam_id=<?= (int)$examId; ?>" class="btn btn-secondary">
                <i class="fa-solid fa-file-invoice"></i> Results Reports
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     FILTER & SEARCH BAR
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/exams/results.php" id="filterForm">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; align-items: flex-end;">
            
            <!-- Exam Selector -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Examination <span style="color: var(--danger);">*</span>
                </label>
                <select name="exam_id" class="form-control" onchange="document.getElementById('filterForm').submit()">
                    <?php foreach ($examsList as $ex): ?>
                        <option value="<?= (int)$ex['id']; ?>" <?= ($examId === (int)$ex['id']) ? 'selected' : ''; ?>>
                            <?= e($ex['exam_name']); ?> (<?= e($ex['academic_year']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Class Filter -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Class <span style="color: var(--danger);">*</span>
                </label>
                <select name="class" class="form-control" onchange="document.getElementById('filterForm').submit()">
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($selectedClass === $c) ? 'selected' : ''; ?>>
                            <?= e($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Section Filter -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Section
                </label>
                <select name="section" class="form-control" onchange="document.getElementById('filterForm').submit()">
                    <option value="All" <?= ($selectedSection === 'All' || $selectedSection === '') ? 'selected' : ''; ?>>All Sections</option>
                    <?php foreach ($sectionsList as $s): ?>
                        <option value="<?= e($s); ?>" <?= ($selectedSection === $s) ? 'selected' : ''; ?>>
                            Section <?= e($s); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Search Student -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Search Student
                </label>
                <input type="text" name="search" class="form-control" placeholder="Search name or roll..." value="<?= e($searchStudent); ?>">
            </div>

            <!-- Filter Buttons -->
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary" style="flex: 1; height: 38px;">
                    <i class="fa-solid fa-filter"></i> Filter
                </button>
                <?php if ($searchStudent !== '' || $selectedSection !== ''): ?>
                    <a href="<?= BASE_URL; ?>/exams/results.php?exam_id=<?= (int)$examId; ?>&class=<?= urlencode($selectedClass); ?>" class="btn btn-outline-danger" title="Clear Filters" style="height: 38px; display: flex; align-items: center;">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<!-- ========================================================================
     CLASS PERFORMANCE SUMMARY CARDS
     ======================================================================== -->
<?php if ($totalClassStudents > 0 && !empty($examSubjects)): ?>
    <div class="stats-grid" style="margin-bottom: 24px;">
        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-label">Enrolled Students</div>
                <div class="stat-value"><?= number_format($totalClassStudents); ?></div>
                <div class="stat-sub"><?= $evaluatedClassStudents; ?> Evaluated</div>
            </div>
            <div class="stat-icon-wrapper icon-blue">
                <i class="fa-solid fa-users"></i>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-label">Class Pass Rate</div>
                <div class="stat-value" style="color: var(--success);"><?= $classPassRate; ?>%</div>
                <div class="stat-sub"><?= $passedInClass; ?> Passed &bull; <?= $failedInClass; ?> Failed</div>
            </div>
            <div class="stat-icon-wrapper icon-green">
                <i class="fa-solid fa-circle-check"></i>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-label">Average Score</div>
                <div class="stat-value"><?= $classAverageScore; ?> <span style="font-size: 0.8rem; font-weight: 400; color: var(--text-muted);">/ <?= $totalClassMarksMax; ?></span></div>
                <div class="stat-sub"><?= ($totalClassMarksMax > 0) ? round(($classAverageScore / $totalClassMarksMax) * 100, 1) : 0; ?>% Average</div>
            </div>
            <div class="stat-icon-wrapper icon-purple">
                <i class="fa-solid fa-chart-line"></i>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-label">Top Performer</div>
                <div class="stat-value" style="font-size: 1.1rem; color: var(--primary);">
                    <?= $topScorer ? e($topScorer['student']['student_name']) : 'N/A'; ?>
                </div>
                <div class="stat-sub">
                    <?= $topScorer ? $topScorer['total_obtained'] . ' Marks (' . $topScorer['percentage'] . '%)' : 'No records yet'; ?>
                </div>
            </div>
            <div class="stat-icon-wrapper icon-pink" style="background: var(--warning-light); color: var(--warning);">
                <i class="fa-solid fa-trophy"></i>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ========================================================================
     CONSOLIDATED RESULTS TABLE
     ======================================================================== -->
<div class="card">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-award" style="color: var(--primary);"></i>
            <span>Results Ledger: <?= $currentExam ? e($currentExam['exam_name']) : 'Exam'; ?> &bull; <?= e($selectedClass); ?></span>
        </div>
        <div class="action-buttons">
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Print Ledger
            </button>
        </div>
    </div>

    <?php if (empty($examSubjects)): ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-book-skull"></i>
            </div>
            <h4 class="empty-state-title">No Subjects Configured</h4>
            <p class="empty-state-text">
                No subjects have been configured for <?= e($selectedClass); ?> in this examination.
            </p>
            <?php if (is_admin()): ?>
                <a href="<?= BASE_URL; ?>/exams/subjects.php?exam_id=<?= (int)$examId; ?>&class=<?= urlencode($selectedClass); ?>" class="btn btn-primary">
                    <i class="fa-solid fa-plus-circle"></i> Configure Subjects Now
                </a>
            <?php endif; ?>
        </div>
    <?php elseif (empty($studentsResults)): ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-user-xmark"></i>
            </div>
            <h4 class="empty-state-title">No Student Records Found</h4>
            <p class="empty-state-text">
                No enrolled students found matching your criteria.
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">Rank</th>
                        <th style="width: 55px; text-align: center;">Roll</th>
                        <th style="min-width: 160px;">Student Name</th>
                        <th style="width: 80px; text-align: center;">Sec</th>
                        
                        <!-- Dynamic Subject Headers -->
                        <?php foreach ($examSubjects as $sb): ?>
                            <th style="text-align: center; min-width: 90px;">
                                <div style="font-weight: 700;"><?= e($sb['subject_name']); ?></div>

                            </th>
                        <?php endforeach; ?>

                        <th style="text-align: center; width: 100px;">Obtained</th>
                        <th style="text-align: center; width: 85px;">%</th>
                        <th style="text-align: center; width: 75px;">Grade</th>
                        <th style="text-align: center; width: 85px;">Status</th>
                        <th style="text-align: right; min-width: 110px;" class="no-print">Report Card</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($studentsResults as $r): ?>
                        <tr>
                            <!-- Rank -->
                            <td style="text-align: center; font-weight: 800;">
                                <?php if ($r['rank'] === 1): ?>
                                    <span class="badge" style="background: #fef3c7; color: #b45309; border: 1px solid #fde68a;">
                                        <i class="fa-solid fa-trophy"></i> 1st
                                    </span>
                                <?php elseif ($r['rank'] === 2): ?>
                                    <span class="badge" style="background: #f1f5f9; color: #475569;">
                                        2nd
                                    </span>
                                <?php elseif ($r['rank'] === 3): ?>
                                    <span class="badge" style="background: #fed7aa; color: #9a3412;">
                                        3rd
                                    </span>
                                <?php else: ?>
                                    <span style="color: var(--text-muted);"><?= $r['rank']; ?></span>
                                <?php endif; ?>
                            </td>

                            <!-- Roll No -->
                            <td style="text-align: center; font-weight: 700; color: var(--dark);">
                                <?= e($r['student']['roll_number']); ?>
                            </td>

                            <!-- Student Info -->
                            <td>
                                <div style="font-weight: 700; color: var(--dark); font-size: 0.88rem;">
                                    <?= e($r['student']['student_name']); ?>
                                </div>
                                <div style="font-size: 0.72rem; color: var(--text-muted);">
                                    Father: <?= e($r['student']['father_name']); ?>
                                </div>
                            </td>

                            <!-- Section -->
                            <td style="text-align: center;">
                                <span class="badge badge-gender-male" style="font-size: 0.72rem;">
                                    <?= e($r['student']['section']); ?>
                                </span>
                            </td>

                            <!-- Subject Scores -->
                            <?php foreach ($examSubjects as $sb): ?>
                                <?php
                                $cell = $r['breakdown'][$sb['id']] ?? ['marks' => '-', 'status' => 'Pending'];
                                ?>
                                <td style="text-align: center;">
                                    <?php if ($cell['status'] === 'Absent'): ?>
                                        <span class="badge badge-danger" style="font-size: 0.7rem;">ABS</span>
                                    <?php elseif ($cell['marks'] === '-'): ?>
                                        <span style="color: var(--text-muted);">-</span>
                                    <?php elseif ($cell['status'] === 'Fail'): ?>
                                        <span style="font-weight: 800; color: var(--danger); font-size: 0.88rem;">
                                            <?= $cell['marks']; ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="font-weight: 700; color: var(--dark); font-size: 0.88rem;">
                                            <?= $cell['marks']; ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>

                            <!-- Total Obtained -->
                            <td style="text-align: center; font-weight: 800; color: var(--dark); font-size: 0.92rem;">
                                <?= $r['total_obtained']; ?> <span style="font-size: 0.7rem; color: var(--text-muted); font-weight: 400;">/ <?= $r['total_max']; ?></span>
                            </td>

                            <!-- Percentage -->
                            <td style="text-align: center; font-weight: 700;">
                                <?= $r['percentage']; ?>%
                            </td>

                            <!-- Grade -->
                            <td style="text-align: center;">
                                <span class="badge <?= $r['grade_badge']; ?>" style="font-weight: 700; font-size: 0.78rem;">
                                    <?= $r['grade']; ?>
                                </span>
                            </td>

                            <!-- Final Status -->
                            <td style="text-align: center;">
                                <?php if ($r['status'] === 'Pass'): ?>
                                    <span class="badge badge-success"><i class="fa-solid fa-check"></i> Pass</span>
                                <?php elseif ($r['status'] === 'Fail'): ?>
                                    <span class="badge badge-danger"><i class="fa-solid fa-xmark"></i> Fail</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Pending</span>
                                <?php endif; ?>
                            </td>

                            <!-- Action: Report Card -->
                            <td style="text-align: right;" class="no-print">
                                <a href="<?= BASE_URL; ?>/exams/report_card.php?exam_id=<?= (int)$examId; ?>&student_id=<?= (int)$r['student']['id']; ?>" class="btn btn-sm btn-primary" title="View Printable Report Card">
                                    <i class="fa-solid fa-id-card"></i> Card
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
