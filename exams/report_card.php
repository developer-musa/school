<?php
/**
 * Exam & Results Module - Student Report Card (Printable Marksheet)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

// Auth Guard: Admin or Teacher
require_auth();

$pageTitle = 'Student Report Card';
$activePage = 'exams_report_card';

$examId = (int)($_GET['exam_id'] ?? 0);
$studentId = (int)($_GET['student_id'] ?? 0);
$classFilter = trim($_GET['class'] ?? '');

// Fetch all available exams
$examsList = $pdo->query("SELECT id, exam_name, academic_year, class, section, status FROM exams ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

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

// Fetch all students for quick selection
$stWhere = ["1=1"];
$stParams = [];
if ($classFilter !== '') {
    $stWhere[] = "class = ?";
    $stParams[] = $classFilter;
}
$stWhereSql = implode(" AND ", $stWhere);
$allStudentsStmt = $pdo->prepare("SELECT id, student_name, roll_number, class, section FROM students WHERE {$stWhereSql} ORDER BY class ASC, section ASC, CAST(roll_number AS UNSIGNED) ASC");
$allStudentsStmt->execute($stParams);
$allStudents = $allStudentsStmt->fetchAll(PDO::FETCH_ASSOC);

// If no student selected, pick the first student with recorded marks or first student in roster
if ($studentId === 0 && !empty($allStudents)) {
    // Try to find a student who has marks in this exam
    $firstWithMarks = $pdo->prepare("SELECT student_id FROM exam_marks WHERE exam_id = ? LIMIT 1");
    $firstWithMarks->execute([$examId]);
    $foundId = (int)$firstWithMarks->fetchColumn();
    $studentId = $foundId ?: (int)$allStudents[0]['id'];
}

// Fetch selected student details
$student = null;
if ($studentId > 0) {
    $sStmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
    $sStmt->execute([$studentId]);
    $student = $sStmt->fetch(PDO::FETCH_ASSOC);
}

// Fetch subject breakdown and marks for this student and exam
$reportSubjects = [];
$grandTotalMax = 0;
$grandTotalObtained = 0;
$hasAnyFail = false;
$hasAnyAbsent = false;
$subjectsRecorded = 0;

if ($student && $examId > 0) {
    $stClass = $student['class'];

    $subStmt = $pdo->prepare("
        SELECT es.id AS exam_subject_id, es.subject_name, es.total_marks, es.pass_marks,
               t.teacher_name,
               em.obtained_marks, em.is_absent, em.status AS mark_status, em.remarks
        FROM exam_subjects es
        LEFT JOIN teachers t ON t.id = es.teacher_id
        LEFT JOIN exam_marks em ON em.exam_subject_id = es.id AND em.student_id = ? AND em.exam_id = ?
        WHERE es.exam_id = ? AND (es.class = ? OR es.class = 'All')
        ORDER BY es.subject_name ASC
    ");
    $subStmt->execute([$studentId, $examId, $examId, $stClass]);
    $reportSubjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($reportSubjects as $k => $sb) {
        $tMarks = (float)$sb['total_marks'];
        $pMarks = (float)$sb['pass_marks'];
        $grandTotalMax += $tMarks;

        $isAbs = (bool)($sb['is_absent'] ?? 0);
        $rawObt = $sb['obtained_marks'];

        if ($isAbs) {
            $hasAnyAbsent = true;
            $hasAnyFail = true;
            $reportSubjects[$k]['display_score'] = 'ABS';
            $reportSubjects[$k]['percentage'] = 0;
            $reportSubjects[$k]['grade'] = 'F';
            $reportSubjects[$k]['status'] = 'Absent';
            $subjectsRecorded++;
        } elseif ($rawObt !== null) {
            $obt = (float)$rawObt;
            $grandTotalObtained += $obt;
            $subjectsRecorded++;

            $subPct = ($tMarks > 0) ? round(($obt / $tMarks) * 100, 1) : 0;
            $gInfo = calculate_grade($subPct);

            $status = ($obt >= $pMarks) ? 'Pass' : 'Fail';
            if ($status === 'Fail') {
                $hasAnyFail = true;
            }

            $reportSubjects[$k]['display_score'] = $obt;
            $reportSubjects[$k]['percentage'] = $subPct;
            $reportSubjects[$k]['grade'] = $gInfo['grade'];
            $reportSubjects[$k]['status'] = $status;
        } else {
            $reportSubjects[$k]['display_score'] = '-';
            $reportSubjects[$k]['percentage'] = 0;
            $reportSubjects[$k]['grade'] = '-';
            $reportSubjects[$k]['status'] = 'Pending';
        }
    }

    // Overall Percentage & Grade
    $overallPct = ($grandTotalMax > 0 && $subjectsRecorded > 0)
        ? round(($grandTotalObtained / $grandTotalMax) * 100, 1)
        : 0;
    $overallGradeInfo = calculate_grade($overallPct);

    if ($subjectsRecorded === 0) {
        $finalVerdict = 'Pending';
        $verdictClass = 'badge-warning';
    } elseif ($hasAnyFail || $hasAnyAbsent) {
        $finalVerdict = 'Failed';
        $verdictClass = 'badge-danger';
    } else {
        $finalVerdict = 'Passed';
        $verdictClass = 'badge-success';
    }

    // Calculate Class Position/Rank
    $rankQuery = $pdo->prepare("
        SELECT student_id, SUM(obtained_marks) as total_score
        FROM exam_marks
        JOIN students ON students.id = exam_marks.student_id
        WHERE exam_id = ? AND students.class = ? AND is_absent = 0
        GROUP BY student_id
        ORDER BY total_score DESC
    ");
    $rankQuery->execute([$examId, $stClass]);
    $rankedScores = $rankQuery->fetchAll(PDO::FETCH_ASSOC);

    $studentRank = '-';
    $totalRanked = count($rankedScores);
    foreach ($rankedScores as $idx => $rRow) {
        if ((int)$rRow['student_id'] === $studentId) {
            $studentRank = ($idx + 1);
            break;
        }
    }
}

$classesList = get_exam_classes_list($pdo);

include __DIR__ . '/../includes/header.php';
?>

<!-- ========================================================================
     NAVIGATION & PRINT TOOLBAR (SCREEN ONLY)
     ======================================================================== -->
<div class="card no-print" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-id-card" style="color: var(--primary);"></i>
                <span>Official Student Report Card</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Select examination series and student to review, print, or export an authentic academic marksheet.
            </p>
        </div>
        <div class="action-buttons">
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Print Report Card
            </button>
            <a href="<?= BASE_URL; ?>/exams/results.php?exam_id=<?= (int)$examId; ?>" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Results
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     STUDENT & EXAM SELECTOR (SCREEN ONLY)
     ======================================================================== -->
<div class="card no-print" style="margin-bottom: 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/exams/report_card.php" id="selectorForm">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; align-items: flex-end;">
            
            <!-- Exam Selector -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Select Examination
                </label>
                <select name="exam_id" class="form-control" onchange="document.getElementById('selectorForm').submit()">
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
                    Filter Class
                </label>
                <select name="class" class="form-control" onchange="document.getElementById('selectorForm').submit()">
                    <option value="">All Classes</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($classFilter === $c) ? 'selected' : ''; ?>><?= e($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Student Selector -->
            <div>
                <label style="font-weight: 700; font-size: 0.85rem; color: var(--dark); display: block; margin-bottom: 6px;">
                    Select Student
                </label>
                <select name="student_id" class="form-control" onchange="document.getElementById('selectorForm').submit()">
                    <?php if (empty($allStudents)): ?>
                        <option value="">No students found</option>
                    <?php else: ?>
                        <?php foreach ($allStudents as $st): ?>
                            <option value="<?= (int)$st['id']; ?>" <?= ($studentId === (int)$st['id']) ? 'selected' : ''; ?>>
                                Roll #<?= e($st['roll_number']); ?> - <?= e($st['student_name']); ?> (<?= e($st['class']); ?> &bull; Sec <?= e($st['section']); ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div>
                <button type="submit" class="btn btn-primary" style="width: 100%; height: 38px;">
                    <i class="fa-solid fa-id-card"></i> View Report Card
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ========================================================================
     AUTHENTIC PRINTABLE REPORT CARD DOCUMENT
     ======================================================================== -->
<?php if (!$student): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-user-xmark"></i>
            </div>
            <h4 class="empty-state-title">No Student Selected</h4>
            <p class="empty-state-text">Please choose an enrolled student above to display their report card.</p>
        </div>
    </div>
<?php else: ?>
    <div class="report-card-container" id="printableReportCard">
        
        <!-- Document Top Branding & Header -->
        <div class="rc-header">
            <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 2px solid #1e3a8a; padding-bottom: 16px;">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <div class="rc-logo-box" style="overflow: hidden; display: flex; align-items: center; justify-content: center;">
                        <?php if (get_school_logo_url() && get_setting('show_logo_slip', '1') === '1'): ?>
                            <img src="<?= e(get_school_logo_url()); ?>" alt="School Logo" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                        <?php else: ?>
                            <i class="fa-solid fa-graduation-cap"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h1 class="rc-school-name"><?= e(strtoupper(get_setting('school_name', 'EDUMANAGE PUBLIC HIGH SCHOOL'))); ?></h1>
                        <p class="rc-school-meta"><?= e(get_setting('school_tagline', 'Affiliated with Board of Intermediate & Secondary Education')); ?></p>
                        <p class="rc-school-meta"><?= e(get_setting('school_address', 'Campus Road, Model Town')); ?> &bull; Tel: <?= e(get_setting('school_phone', '+92 300 1234567')); ?> &bull; <?= e(get_setting('school_email', 'info@edumanage.edu')); ?></p>
                    </div>
                </div>
                <div style="text-align: right;">
                    <div class="rc-exam-title"><?= strtoupper(e($currentExam['exam_name'])); ?></div>
                    <div style="font-size: 0.85rem; font-weight: 700; color: #475569;">SESSION <?= e($currentExam['academic_year']); ?></div>
                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 2px;">
                        Date: <?= date('d M, Y'); ?>
                    </div>
                </div>
            </div>

            <div class="rc-badge-ribbon">
                <span>OFFICIAL STUDENT ACADEMIC PROGRESS REPORT</span>
            </div>
        </div>

        <!-- Student Profile Box -->
        <div class="rc-student-grid">
            <div style="display: flex; gap: 16px; align-items: center;">
                <?php if (!empty($student['student_photo'])): ?>
                    <img src="<?= UPLOAD_URL . e($student['student_photo']); ?>" alt="Student" class="rc-student-photo">
                <?php else: ?>
                    <div class="rc-student-placeholder">
                        <?= strtoupper(substr($student['student_name'], 0, 1)); ?>
                    </div>
                <?php endif; ?>
                <div>
                    <h2 style="font-size: 1.25rem; font-weight: 800; color: #0f172a; margin: 0; line-height: 1.2;">
                        <?= e($student['student_name']); ?>
                    </h2>
                    <div style="font-size: 0.85rem; color: #475569; margin-top: 3px;">
                        Father's Name: <strong><?= e($student['father_name']); ?></strong>
                    </div>
                    <div style="font-size: 0.78rem; color: #64748b; margin-top: 2px;">
                        Student ID: <strong>ED-<?= str_pad($student['id'], 5, '0', STR_PAD_LEFT); ?></strong>
                    </div>
                </div>
            </div>

            <div class="rc-info-table-wrap">
                <table class="rc-info-table">
                    <tr>
                        <th>Class:</th>
                        <td><strong><?= e($student['class']); ?></strong></td>
                        <th>Section:</th>
                        <td><strong><?= e($student['section'] ?? 'A'); ?></strong></td>
                    </tr>
                    <tr>
                        <th>Roll Number:</th>
                        <td><strong style="color: #1e40af; font-size: 1.05rem;"><?= e($student['roll_number']); ?></strong></td>
                        <th>Gender:</th>
                        <td><?= e($student['gender'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <th>Admission Date:</th>
                        <td><?= !empty($student['admission_date']) ? date('M d, Y', strtotime($student['admission_date'])) : 'N/A'; ?></td>
                        <th>Class Rank:</th>
                        <td>
                            <?php if ($studentRank !== '-'): ?>
                                <strong style="color: #b45309; font-size: 1.05rem;"><?= $studentRank; ?></strong> <span style="font-size: 0.75rem; color: #64748b;">of <?= $totalRanked; ?></span>
                            <?php else: ?>
                                <span>-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Academic Marksheet Table -->
        <table class="rc-marks-table">
            <thead>
                <tr>
                    <th style="width: 45px; text-align: center;">#</th>
                    <th>Subject Title</th>
                    <th style="text-align: center; width: 100px;">Total Marks</th>
                    <th style="text-align: center; width: 100px;">Pass Marks</th>
                    <th style="text-align: center; width: 120px;">Marks Obtained</th>
                    <th style="text-align: center; width: 85px;">Percentage</th>
                    <th style="text-align: center; width: 80px;">Grade</th>
                    <th style="text-align: center; width: 90px;">Status</th>
                    <th style="min-width: 140px;">Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reportSubjects)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 24px; color: #64748b;">
                            No subjects configured for <?= e($student['class']); ?> in this exam.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reportSubjects as $idx => $sb): ?>
                        <tr>
                            <td style="text-align: center;"><?= $idx + 1; ?></td>
                            <td>
                                <strong><?= e($sb['subject_name']); ?></strong>
                                <?php if (!empty($sb['teacher_name'])): ?>
                                    <div style="font-size: 0.72rem; color: #64748b;">Faculty: <?= e($sb['teacher_name']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: #475569;">
                                <?= (float)$sb['total_marks']; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700; color: #16a34a;">
                                <?= (float)$sb['pass_marks']; ?>
                            </td>
                            <td style="text-align: center; font-weight: 800; font-size: 1rem; color: #0f172a;">
                                <?php if ($sb['display_score'] === 'ABS'): ?>
                                    <span style="color: #dc2626;">ABSENT</span>
                                <?php elseif ($sb['display_score'] === '-'): ?>
                                    <span style="color: #94a3b8;">-</span>
                                <?php else: ?>
                                    <span style="<?= ($sb['status'] === 'Fail') ? 'color: #dc2626;' : 'color: #0f172a;'; ?>">
                                        <?= $sb['display_score']; ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700;">
                                <?= ($sb['display_score'] !== '-' && $sb['display_score'] !== 'ABS') ? $sb['percentage'] . '%' : '-'; ?>
                            </td>
                            <td style="text-align: center; font-weight: 800; font-size: 0.95rem;">
                                <?= $sb['grade']; ?>
                            </td>
                            <td style="text-align: center; font-weight: 700;">
                                <?php if ($sb['status'] === 'Pass'): ?>
                                    <span style="color: #16a34a;"><i class="fa-solid fa-check"></i> PASS</span>
                                <?php elseif ($sb['status'] === 'Fail'): ?>
                                    <span style="color: #dc2626;"><i class="fa-solid fa-xmark"></i> FAIL</span>
                                <?php elseif ($sb['status'] === 'Absent'): ?>
                                    <span style="color: #dc2626;">ABSENT</span>
                                <?php else: ?>
                                    <span style="color: #d97706;">PENDING</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size: 0.78rem; color: #475569;">
                                <?= e($sb['remarks'] ?? ($sb['status'] === 'Pass' ? 'Good performance' : 'Need more practice')); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr style="background: #f1f5f9; font-weight: 800;">
                    <td colspan="2" style="text-align: right; padding: 10px 14px; font-size: 0.92rem; text-transform: uppercase;">
                        Grand Total &bull; Overall Assessment:
                    </td>
                    <td style="text-align: center; font-size: 1rem; color: #1e293b;"><?= $grandTotalMax; ?></td>
                    <td style="text-align: center; color: #16a34a;">-</td>
                    <td style="text-align: center; font-size: 1.15rem; color: #1e40af;"><?= $grandTotalObtained; ?></td>
                    <td style="text-align: center; font-size: 1.05rem;"><?= $overallPct; ?>%</td>
                    <td style="text-align: center; font-size: 1.15rem; color: #1e40af;"><?= $overallGradeInfo['grade']; ?></td>
                    <td style="text-align: center;">
                        <span class="badge <?= $verdictClass; ?>" style="font-size: 0.85rem; padding: 4px 10px;">
                            <?= strtoupper($finalVerdict); ?>
                        </span>
                    </td>
                    <td style="font-size: 0.85rem; color: #1e293b;"><?= $overallGradeInfo['remarks']; ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- Grading Legend & Summary Card -->
        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-top: 16px;">
            <div style="border: 1px solid #cbd5e1; border-radius: 8px; padding: 12px; background: #fafafa;">
                <div style="font-size: 0.76rem; font-weight: 800; color: #1e3a8a; text-transform: uppercase; margin-bottom: 6px;">
                    Grading Scale &amp; Performance Standard
                </div>
                <div style="display: flex; gap: 12px; flex-wrap: wrap; font-size: 0.72rem; color: #475569;">
                    <div><strong>A+</strong>: 90% - 100% (Outstanding)</div>
                    <div><strong>A</strong>: 80% - 89% (Excellent)</div>
                    <div><strong>B</strong>: 70% - 79% (Very Good)</div>
                    <div><strong>C</strong>: 60% - 69% (Good)</div>
                    <div><strong>D</strong>: 50% - 59% (Fair)</div>
                    <div><strong>E</strong>: 40% - 49% (Pass)</div>
                    <div><strong>F</strong>: &lt; 40% (Fail)</div>
                </div>
            </div>

            <div style="border: 2px solid <?= ($finalVerdict === 'Passed') ? '#16a34a' : '#dc2626'; ?>; border-radius: 8px; padding: 12px; text-align: center; background: #ffffff;">
                <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">FINAL VERDICT</div>
                <div style="font-size: 1.35rem; font-weight: 900; color: <?= ($finalVerdict === 'Passed') ? '#16a34a' : '#dc2626'; ?>; margin-top: 2px;">
                    <?= ($finalVerdict === 'Passed') ? 'PASSED / PROMOTED' : (($finalVerdict === 'Failed') ? 'NEEDS RE-APPEAR' : 'PENDING'); ?>
                </div>
            </div>
        </div>

        <!-- Official Signatures Block -->
        <div class="rc-signatures">
            <div class="rc-sign-box">
                <div class="rc-sign-line"></div>
                <div class="rc-sign-title">Class Teacher Signature</div>
                <div style="font-size: 0.72rem; color: #64748b;">Checked &amp; Verified</div>
            </div>

            <div class="rc-sign-box">
                <div class="rc-sign-line"></div>
                <div class="rc-sign-title">Controller of Examinations</div>
                <div style="font-size: 0.72rem; color: #64748b;">Academic Affairs</div>
            </div>

            <div class="rc-sign-box">
                <div class="rc-sign-line"></div>
                <div class="rc-sign-title"><?= e(get_setting('principal_name', 'Principal')); ?> &bull; Official Stamp</div>
                <div style="font-size: 0.72rem; color: #64748b;"><?= e(get_setting('school_name', 'EduManage High School')); ?></div>
            </div>
        </div>

        <div style="text-align: center; font-size: 0.72rem; color: #94a3b8; margin-top: 20px; border-top: 1px dashed #cbd5e1; padding-top: 8px;">
            This document is a computer-generated official academic report card issued by <?= e(get_setting('school_name', 'EduManage Portal')); ?> on <?= format_school_date(date('Y-m-d')); ?>. Any erasure or alteration invalidates this record.
        </div>

    </div>
<?php endif; ?>

<style>
/* Screen & Print Report Card Styles */
.report-card-container {
    background: #ffffff;
    border-radius: var(--radius-lg, 12px);
    box-shadow: 0 4px 16px rgba(0,0,0,0.06);
    border: 1px solid #cbd5e1;
    padding: 36px 40px;
    margin-bottom: 30px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    color: #1e293b;
}

.rc-logo-box {
    width: 60px;
    height: 60px;
    background: #1e3a8a;
    color: #ffffff;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    box-shadow: 0 4px 8px rgba(30, 58, 138, 0.25);
}

.rc-school-name {
    font-size: 1.45rem;
    font-weight: 900;
    color: #1e3a8a;
    margin: 0;
    letter-spacing: 0.5px;
    line-height: 1.2;
}

.rc-school-meta {
    font-size: 0.78rem;
    color: #475569;
    margin: 2px 0 0 0;
}

.rc-exam-title {
    font-size: 1.2rem;
    font-weight: 900;
    color: #0f172a;
    letter-spacing: 0.5px;
}

.rc-badge-ribbon {
    text-align: center;
    margin-top: 14px;
    margin-bottom: 20px;
}

.rc-badge-ribbon span {
    background: #1e3a8a;
    color: #ffffff;
    padding: 6px 20px;
    font-size: 0.85rem;
    font-weight: 800;
    letter-spacing: 1.5px;
    border-radius: 20px;
    display: inline-block;
}

.rc-student-grid {
    display: grid;
    grid-template-columns: 1fr 1.3fr;
    gap: 20px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 18px 20px;
    margin-bottom: 24px;
}

.rc-student-photo {
    width: 74px;
    height: 74px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid #1e3a8a;
}

.rc-student-placeholder {
    width: 74px;
    height: 74px;
    border-radius: 50%;
    background: #e2e8f0;
    color: #1e3a8a;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    font-weight: 800;
    border: 3px solid #1e3a8a;
}

.rc-info-table {
    width: 100%;
    border-collapse: collapse;
}

.rc-info-table th {
    font-size: 0.78rem;
    color: #64748b;
    font-weight: 600;
    padding: 4px 8px;
    text-align: left;
    width: 25%;
}

.rc-info-table td {
    font-size: 0.85rem;
    color: #0f172a;
    padding: 4px 8px;
    width: 25%;
}

.rc-marks-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
}

.rc-marks-table th {
    background: #1e3a8a;
    color: #ffffff;
    font-size: 0.78rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 10px 12px;
    border: 1px solid #1e3a8a;
}

.rc-marks-table td {
    padding: 10px 12px;
    font-size: 0.85rem;
    border: 1px solid #e2e8f0;
}

.rc-marks-table tbody tr:nth-child(even) {
    background: #fbfcfe;
}

.rc-signatures {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 40px;
    margin-top: 48px;
    padding-top: 10px;
    text-align: center;
}

.rc-sign-line {
    border-bottom: 1.5px solid #0f172a;
    margin-bottom: 8px;
}

.rc-sign-title {
    font-weight: 700;
    font-size: 0.84rem;
    color: #0f172a;
}

/* Print Friendly Media Query */
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
    }

    .sidebar, .topbar, .no-print, .action-buttons {
        display: none !important;
    }

    .main-wrapper {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        padding: 0 !important;
        height: auto !important;
        overflow: visible !important;
    }

    .content-body {
        padding: 0 !important;
    }

    .report-card-container {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 !important;
        page-break-after: avoid;
    }

    .rc-marks-table th {
        background-color: #1e3a8a !important;
        color: #ffffff !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .rc-badge-ribbon span {
        background-color: #1e3a8a !important;
        color: #ffffff !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .rc-logo-box {
        background-color: #1e3a8a !important;
        color: #ffffff !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
