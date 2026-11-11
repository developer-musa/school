<?php
/**
 * Teacher Attendance System - Reports & Analytics
 * Comprehensive faculty attendance reporting: Daily Sheets, Monthly Summaries, Teacher Histories, and Print Exports.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

require_auth();

// If ordinary teacher, redirect to their personal attendance report
if (is_teacher()) {
    header('Location: ' . BASE_URL . '/teacher_attendance/my_attendance.php');
    exit;
}

$pageTitle = 'Teacher Attendance Reports';
$activePage = 'teacher_attendance_reports';

$currentUser = get_logged_in_user();

// View modes: 'daily', 'monthly', 'teacher'
$viewMode = trim($_GET['view'] ?? 'daily');
if (!in_array($viewMode, ['daily', 'monthly', 'teacher'], true)) {
    $viewMode = 'daily';
}

// Filters
$filterDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDate)) {
    $filterDate = date('Y-m-d');
}

$filterMonth = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $filterMonth)) {
    $filterMonth = date('Y-m');
}

$filterStatus = trim($_GET['status'] ?? '');
$filterTeacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
$search = trim($_GET['search'] ?? '');

$reportData = [];
$summaryStats = [
    'total'   => 0,
    'present' => 0,
    'absent'  => 0,
    'late'    => 0,
    'leave'   => 0,
    'rate'    => 0
];

try {
    // Fetch all active teachers for dropdowns
    $allTeachers = $pdo->query("SELECT id, teacher_name, subject, email FROM teachers WHERE status = 'Active' ORDER BY teacher_name ASC")->fetchAll(PDO::FETCH_ASSOC);

    if ($viewMode === 'daily') {
        // Daily Faculty Attendance Sheet for selected date
        $where = ["t.status = 'Active'"];
        $params = [':dt' => $filterDate];

        if ($filterStatus !== '') {
            $where[] = "ta.status = :st";
            $params[':st'] = $filterStatus;
        }

        if ($search !== '') {
            $where[] = "(t.teacher_name LIKE :kw OR t.subject LIKE :kw OR t.phone LIKE :kw)";
            $params[':kw'] = "%{$search}%";
        }

        $whereSql = implode(' AND ', $where);

        $sql = "
            SELECT 
                t.id, t.teacher_name, t.gender, t.phone, t.email, t.subject, t.qualification, t.teacher_photo,
                ta.id AS attendance_id,
                ta.status AS attendance_status,
                ta.check_in_time,
                ta.notes,
                ta.recorded_by
            FROM teachers t
            LEFT JOIN teacher_attendance ta ON ta.teacher_id = t.id AND ta.attendance_date = :dt
            WHERE {$whereSql}
            ORDER BY t.teacher_name ASC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $reportData = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($reportData as $row) {
            $st = $row['attendance_status'];
            if ($st) {
                $summaryStats['total']++;
                $stLower = strtolower($st);
                if (isset($summaryStats[$stLower])) {
                    $summaryStats[$stLower]++;
                }
            }
        }
        if ($summaryStats['total'] > 0) {
            $summaryStats['rate'] = round((($summaryStats['present'] + $summaryStats['late']) / $summaryStats['total']) * 100, 1);
        }

    } elseif ($viewMode === 'monthly') {
        // Monthly Summary Matrix for each active teacher
        $startDate = $filterMonth . '-01';
        $endDate = date('Y-m-t', strtotime($startDate));

        $sql = "
            SELECT 
                t.id, t.teacher_name, t.subject, t.qualification, t.phone, t.teacher_photo,
                COUNT(ta.id) AS recorded_days,
                SUM(CASE WHEN ta.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN ta.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
                SUM(CASE WHEN ta.status = 'Late' THEN 1 ELSE 0 END) AS late_count,
                SUM(CASE WHEN ta.status = 'Leave' THEN 1 ELSE 0 END) AS leave_count
            FROM teachers t
            LEFT JOIN teacher_attendance ta ON ta.teacher_id = t.id AND ta.attendance_date BETWEEN :sd AND :ed
            WHERE t.status = 'Active'
            GROUP BY t.id, t.teacher_name, t.subject, t.qualification, t.phone, t.teacher_photo
            ORDER BY t.teacher_name ASC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':sd' => $startDate, ':ed' => $endDate]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $matrix = [];
        foreach ($rows as $r) {
            $rec = (int)$r['recorded_days'];
            $p = (int)$r['present_count'];
            $a = (int)$r['absent_count'];
            $l = (int)$r['late_count'];
            $lv = (int)$r['leave_count'];
            $rate = ($rec > 0) ? round((($p + $l) / $rec) * 100, 1) : 0;

            $matrix[] = [
                'id'            => $r['id'],
                'teacher_name'  => $r['teacher_name'],
                'subject'       => $r['subject'],
                'qualification' => $r['qualification'],
                'phone'         => $r['phone'],
                'teacher_photo' => $r['teacher_photo'],
                'recorded_days' => $rec,
                'present'       => $p,
                'absent'        => $a,
                'late'          => $l,
                'leave'         => $lv,
                'rate'          => $rate
            ];

            $summaryStats['total'] += $rec;
            $summaryStats['present'] += $p;
            $summaryStats['absent'] += $a;
            $summaryStats['late'] += $l;
            $summaryStats['leave'] += $lv;
        }

        if ($summaryStats['total'] > 0) {
            $summaryStats['rate'] = round((($summaryStats['present'] + $summaryStats['late']) / $summaryStats['total']) * 100, 1);
        }
        $reportData = $matrix;

    } elseif ($viewMode === 'teacher') {
        // Individual Teacher Complete History
        $targetTeacher = null;
        if ($filterTeacherId <= 0 && !empty($allTeachers)) {
            $filterTeacherId = (int)$allTeachers[0]['id'];
        }

        if ($filterTeacherId > 0) {
            $tFind = $pdo->prepare("SELECT id, teacher_name, subject, qualification, email, phone, teacher_photo FROM teachers WHERE id = :id LIMIT 1");
            $tFind->execute([':id' => $filterTeacherId]);
            $targetTeacher = $tFind->fetch(PDO::FETCH_ASSOC);
        }

        if ($targetTeacher) {
            $histStmt = $pdo->prepare("
                SELECT id, attendance_date, status, check_in_time, notes, recorded_by, updated_at
                FROM teacher_attendance
                WHERE teacher_id = :tid
                ORDER BY attendance_date DESC
                LIMIT 150
            ");
            $histStmt->execute([':tid' => $filterTeacherId]);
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
    set_flash('danger', 'Database query error: ' . $e->getMessage());
    $reportData = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Render Flash Messages -->
<?= render_flash(); ?>

<!-- Print Stylesheet -->
<style>
@media print {
    .sidebar, .topbar, .report-nav-card, .filter-card, .btn-print-hide {
        display: none !important;
    }
    .app-wrapper, .main-wrapper, .content-body {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
    }
    .card {
        box-shadow: none !important;
        border: none !important;
    }
    .print-only-header {
        display: block !important;
        text-align: center;
        margin-bottom: 20px;
        border-bottom: 2px solid #000;
        padding-bottom: 12px;
    }
}
.print-only-header {
    display: none;
}
</style>

<!-- Printable Header -->
<div class="print-only-header">
    <h2 style="margin: 0; font-size: 1.5rem;">EDUMANAGE SCHOOL MANAGEMENT SYSTEM</h2>
    <h3 style="margin: 4px 0 0 0; font-size: 1.15rem; color: #333;">Official Faculty Attendance Report</h3>
    <p style="margin: 4px 0 0 0; font-size: 0.85rem; color: #555;">
        Date Generated: <?= date('F j, Y, h:i A'); ?> &bull; Generated By: <?= e($currentUser['name']); ?>
    </p>
</div>

<!-- Header Card -->
<div class="card report-nav-card" style="margin-bottom: 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-file-waveform" style="color: var(--primary);"></i>
                <span>Teacher Attendance Reports</span>
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Official faculty attendance sheets, monthly working statistics, and printable records.
            </p>
        </div>

        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <a href="<?= BASE_URL; ?>/teacher_attendance/register.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-table-list"></i> Monthly Register
            </a>
            <a href="<?= BASE_URL; ?>/teacher_attendance/index.php" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-arrow-left"></i> Overview
            </a>
            <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Print Report
            </button>
        </div>
    </div>
</div>

<!-- Mode Selector & Filter Bar -->
<div class="card filter-card" style="margin-bottom: 24px; padding: 18px 20px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <!-- View Mode Navigation Tabs -->
        <div style="display: inline-flex; background: #f1f5f9; padding: 4px; border-radius: var(--radius-md); border: 1px solid #e2e8f0; flex-wrap: wrap;">
            <a href="<?= BASE_URL; ?>/teacher_attendance/reports.php?view=daily&date=<?= urlencode($filterDate); ?>" 
               class="btn btn-sm" style="font-size: 0.82rem; font-weight: 700; padding: 6px 14px; border-radius: 6px; border: none; <?= ($viewMode === 'daily') ? 'background: var(--primary); color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                <i class="fa-solid fa-calendar-day"></i> Daily Attendance Sheet
            </a>
            <a href="<?= BASE_URL; ?>/teacher_attendance/reports.php?view=monthly&month=<?= urlencode($filterMonth); ?>" 
               class="btn btn-sm" style="font-size: 0.82rem; font-weight: 700; padding: 6px 14px; border-radius: 6px; border: none; <?= ($viewMode === 'monthly') ? 'background: var(--primary); color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                <i class="fa-solid fa-calendar-days"></i> Monthly Summary
            </a>
            <a href="<?= BASE_URL; ?>/teacher_attendance/reports.php?view=teacher<?= $filterTeacherId ? '&teacher_id=' . $filterTeacherId : ''; ?>" 
               class="btn btn-sm" style="font-size: 0.82rem; font-weight: 700; padding: 6px 14px; border-radius: 6px; border: none; <?= ($viewMode === 'teacher') ? 'background: var(--primary); color: #fff;' : 'background: transparent; color: #475569;'; ?>">
                <i class="fa-solid fa-user-clock"></i> Individual Teacher
            </a>
            <a href="<?= BASE_URL; ?>/teacher_attendance/register.php?month_year=<?= urlencode($filterMonth); ?>" 
               class="btn btn-sm btn-outline-primary" style="font-size: 0.82rem; font-weight: 700; padding: 6px 14px; border-radius: 6px;">
                <i class="fa-solid fa-table-list"></i> Monthly Register Sheet
            </a>
        </div>

        <!-- Mode-Specific Filters Form -->
        <form method="GET" action="<?= BASE_URL; ?>/teacher_attendance/reports.php" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <input type="hidden" name="view" value="<?= e($viewMode); ?>">

            <?php if ($viewMode === 'daily'): ?>
                <span style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted);">Date:</span>
                <input type="date" name="date" class="form-control" value="<?= e($filterDate); ?>" max="<?= date('Y-m-d'); ?>" 
                       style="height: 38px; font-weight: 600; width: 145px;" onchange="this.form.submit()">

                <select name="status" class="form-control" style="height: 38px; font-size: 0.85rem;" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="Present" <?= ($filterStatus === 'Present') ? 'selected' : ''; ?>>Present</option>
                    <option value="Absent" <?= ($filterStatus === 'Absent') ? 'selected' : ''; ?>>Absent</option>
                    <option value="Late" <?= ($filterStatus === 'Late') ? 'selected' : ''; ?>>Late</option>
                    <option value="Leave" <?= ($filterStatus === 'Leave') ? 'selected' : ''; ?>>Leave</option>
                </select>
            <?php elseif ($viewMode === 'monthly'): ?>
                <span style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted);">Month:</span>
                <input type="month" name="month" class="form-control" value="<?= e($filterMonth); ?>" max="<?= date('Y-m'); ?>" 
                       style="height: 38px; font-weight: 600; width: 155px;" onchange="this.form.submit()">
            <?php elseif ($viewMode === 'teacher'): ?>
                <span style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted);">Teacher:</span>
                <select name="teacher_id" class="form-control" style="height: 38px; font-weight: 600; min-width: 220px;" onchange="this.form.submit()">
                    <?php foreach ($allTeachers as $t): ?>
                        <option value="<?= $t['id']; ?>" <?= ($t['id'] == $filterTeacherId) ? 'selected' : ''; ?>>
                            <?= e($t['teacher_name']); ?> (<?= e($t['subject']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <button type="submit" class="btn btn-secondary btn-sm" style="height: 38px;">
                <i class="fa-solid fa-filter"></i> Apply
            </button>
        </form>
    </div>
</div>

<!-- ========================================================================
     SUMMARY KPI CARDS
     ======================================================================== -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); margin-bottom: 24px;">
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Records</div>
            <div class="stat-value" style="color: var(--dark);"><?= $summaryStats['total']; ?></div>
            <div class="stat-sub">Tracked Entries</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-clipboard-list"></i>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Present</div>
            <div class="stat-value" style="color: var(--success);"><?= $summaryStats['present']; ?></div>
            <div class="stat-sub">Full Attendance</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-user-check"></i>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Absent</div>
            <div class="stat-value" style="color: var(--danger);"><?= $summaryStats['absent']; ?></div>
            <div class="stat-sub">Unexcused Days</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-user-xmark"></i>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Late Arrival</div>
            <div class="stat-value" style="color: var(--warning);"><?= $summaryStats['late']; ?></div>
            <div class="stat-sub">Arrived Late</div>
        </div>
        <div class="stat-icon-wrapper" style="background: #fffbeb; color: var(--warning);">
            <i class="fa-solid fa-clock"></i>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Approved Leave</div>
            <div class="stat-value" style="color: #6366f1;"><?= $summaryStats['leave']; ?></div>
            <div class="stat-sub">Official Leaves</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-calendar-day"></i>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Attendance Rate</div>
            <div class="stat-value" style="color: var(--primary);"><?= $summaryStats['rate']; ?>%</div>
            <div class="stat-sub">Punctuality Score</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-percent"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     REPORT DATA TABLE
     ======================================================================== -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <?php if ($viewMode === 'daily'): ?>
                <i class="fa-solid fa-calendar-day"></i>
                <span>Faculty Daily Attendance Sheet &mdash; <?= date('l, F j, Y', strtotime($filterDate)); ?></span>
            <?php elseif ($viewMode === 'monthly'): ?>
                <i class="fa-solid fa-calendar-days"></i>
                <span>Monthly Faculty Summary &mdash; <?= date('F Y', strtotime($filterMonth . '-01')); ?></span>
            <?php elseif ($viewMode === 'teacher'): ?>
                <i class="fa-solid fa-user-clock"></i>
                <span>Attendance History: <?= e($targetTeacher['teacher_name'] ?? 'Teacher'); ?> (<?= e($targetTeacher['subject'] ?? ''); ?>)</span>
            <?php endif; ?>
        </div>
        <span class="badge badge-info" style="font-size: 0.8rem;">
            <?= count($reportData); ?> Record<?= count($reportData) > 1 ? 's' : ''; ?>
        </span>
    </div>

    <div class="table-responsive">
        <?php if ($viewMode === 'daily'): ?>
            <!-- DAILY SHEET TABLE -->
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">#</th>
                        <th style="min-width: 240px;">Faculty Member</th>
                        <th style="min-width: 140px;">Subject / Dept</th>
                        <th style="min-width: 130px; text-align: center;">Status</th>
                        <th style="min-width: 120px;">Check-In Time</th>
                        <th style="min-width: 220px;">Remarks / Notes</th>
                        <th style="min-width: 130px;">Recorded By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reportData)): ?>
                        <tr><td colspan="7" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">No records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($reportData as $idx => $r): ?>
                            <?php $st = $r['attendance_status']; ?>
                            <tr>
                                <td style="text-align: center; font-weight: 700; color: var(--text-muted);"><?= $idx + 1; ?></td>
                                <td style="font-weight: 800; color: var(--dark);"><?= e($r['teacher_name']); ?></td>
                                <td><span class="badge badge-primary"><?= e($r['subject']); ?></span></td>
                                <td style="text-align: center;">
                                    <?php if ($st === 'Present'): ?>
                                        <span class="badge badge-status-present"><i class="fa-solid fa-circle-check"></i> Present</span>
                                    <?php elseif ($st === 'Absent'): ?>
                                        <span class="badge badge-status-absent"><i class="fa-solid fa-circle-xmark"></i> Absent</span>
                                    <?php elseif ($st === 'Late'): ?>
                                        <span class="badge badge-status-late"><i class="fa-solid fa-clock"></i> Late</span>
                                    <?php elseif ($st === 'Leave'): ?>
                                        <span class="badge badge-status-leave"><i class="fa-solid fa-envelope-open-text"></i> Leave</span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">Unmarked</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= !empty($r['check_in_time']) ? date('h:i A', strtotime($r['check_in_time'])) : '&mdash;'; ?></td>
                                <td><?= e($r['notes'] ?: '&mdash;'); ?></td>
                                <td style="font-size: 0.82rem; color: var(--text-muted);"><?= e($r['recorded_by'] ?: 'Admin'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

        <?php elseif ($viewMode === 'monthly'): ?>
            <!-- MONTHLY SUMMARY TABLE -->
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">#</th>
                        <th style="min-width: 240px;">Faculty Member</th>
                        <th style="min-width: 130px;">Subject</th>
                        <th style="text-align: center;">Days Tracked</th>
                        <th style="text-align: center;">Present</th>
                        <th style="text-align: center;">Absent</th>
                        <th style="text-align: center;">Late</th>
                        <th style="text-align: center;">Leave</th>
                        <th style="text-align: center;">Attendance %</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reportData)): ?>
                        <tr><td colspan="9" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">No monthly data found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($reportData as $idx => $m): ?>
                            <tr>
                                <td style="text-align: center; font-weight: 700; color: var(--text-muted);"><?= $idx + 1; ?></td>
                                <td style="font-weight: 800; color: var(--dark);"><?= e($m['teacher_name']); ?></td>
                                <td><span class="badge badge-primary"><?= e($m['subject']); ?></span></td>
                                <td style="text-align: center; font-weight: 700;"><?= $m['recorded_days']; ?></td>
                                <td style="text-align: center;"><span class="badge badge-status-present"><?= $m['present']; ?></span></td>
                                <td style="text-align: center;"><span class="badge badge-status-absent"><?= $m['absent']; ?></span></td>
                                <td style="text-align: center;"><span class="badge badge-status-late"><?= $m['late']; ?></span></td>
                                <td style="text-align: center;"><span class="badge badge-status-leave"><?= $m['leave']; ?></span></td>
                                <td style="text-align: center; font-weight: 800; color: var(--primary);"><?= $m['rate']; ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

        <?php elseif ($viewMode === 'teacher'): ?>
            <!-- INDIVIDUAL TEACHER HISTORY TABLE -->
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">#</th>
                        <th style="min-width: 150px;">Date</th>
                        <th style="min-width: 120px;">Day</th>
                        <th style="min-width: 130px; text-align: center;">Status</th>
                        <th style="min-width: 130px;">Check-In Time</th>
                        <th style="min-width: 240px;">Notes / Remarks</th>
                        <th style="min-width: 130px;">Recorded By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reportData)): ?>
                        <tr><td colspan="7" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">No attendance records found for this teacher.</td></tr>
                    <?php else: ?>
                        <?php foreach ($reportData as $idx => $t): ?>
                            <?php $st = $t['status']; ?>
                            <tr>
                                <td style="text-align: center; font-weight: 700; color: var(--text-muted);"><?= $idx + 1; ?></td>
                                <td style="font-weight: 800; color: var(--dark);"><?= date('M d, Y', strtotime($t['attendance_date'])); ?></td>
                                <td style="color: var(--text-muted); font-size: 0.85rem;"><?= date('l', strtotime($t['attendance_date'])); ?></td>
                                <td style="text-align: center;">
                                    <?php if ($st === 'Present'): ?>
                                        <span class="badge badge-status-present"><i class="fa-solid fa-circle-check"></i> Present</span>
                                    <?php elseif ($st === 'Absent'): ?>
                                        <span class="badge badge-status-absent"><i class="fa-solid fa-circle-xmark"></i> Absent</span>
                                    <?php elseif ($st === 'Late'): ?>
                                        <span class="badge badge-status-late"><i class="fa-solid fa-clock"></i> Late</span>
                                    <?php elseif ($st === 'Leave'): ?>
                                        <span class="badge badge-status-leave"><i class="fa-solid fa-envelope-open-text"></i> Leave</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= !empty($t['check_in_time']) ? date('h:i A', strtotime($t['check_in_time'])) : '&mdash;'; ?></td>
                                <td><?= e($t['notes'] ?: '&mdash;'); ?></td>
                                <td style="font-size: 0.82rem; color: var(--text-muted);"><?= e($t['recorded_by'] ?: 'Admin'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
