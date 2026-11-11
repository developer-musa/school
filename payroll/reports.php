<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Salary Reports';
$activePage = 'payroll_reports';

$reportType    = trim($_GET['type'] ?? 'monthly');
$filterYear    = trim($_GET['year'] ?? date('Y'));
$filterMonth   = trim($_GET['month'] ?? date('m'));
$filterTeacher = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
$filterStatus  = trim($_GET['status'] ?? '');
$exportCSV     = isset($_GET['export']) && $_GET['export'] === 'csv';

$years  = range((int)date('Y') - 4, (int)date('Y') + 1);
$months = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

try {
    $allTeachers = $pdo->query("SELECT id, teacher_name, subject FROM teachers ORDER BY teacher_name")->fetchAll();
    $reportData  = [];
    $reportTitle = '';
    $totBasic = $totAllow = $totBonus = $totDeduct = $totAdv = $totNet = $totPaid = $totRem = 0;

    if ($reportType === 'monthly') {
        $monthKey = sprintf('%04d-%02d', $filterYear, $filterMonth);
        $monthName = date('F Y', strtotime($monthKey . '-01'));
        $reportTitle = "Monthly Salary Report — {$monthName}";

        $where = ['ts.salary_month = ?'];
        $params = [$monthKey];

        if ($filterStatus !== '') {
            $where[] = 'ts.payment_status = ?';
            $params[] = $filterStatus;
        }
        if ($filterTeacher > 0) {
            $where[] = 'ts.teacher_id = ?';
            $params[] = $filterTeacher;
        }

        $whereSQL = implode(' AND ', $where);
        $stmt = $pdo->prepare("
            SELECT ts.*, t.teacher_name, t.subject, t.phone
            FROM teacher_salaries ts
            JOIN teachers t ON ts.teacher_id = t.id
            WHERE {$whereSQL}
            ORDER BY t.teacher_name ASC
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();

    } elseif ($reportType === 'annual') {
        if ($filterTeacher > 0) {
            $tchStmt = $pdo->prepare("SELECT teacher_name, subject FROM teachers WHERE id = ?");
            $tchStmt->execute([$filterTeacher]);
            $tchInfo = $tchStmt->fetch();
            $tchName = $tchInfo ? $tchInfo['teacher_name'] : 'Teacher';
            $reportTitle = "Annual Salary Report ({$filterYear}) — {$tchName}";

            $stmt = $pdo->prepare("
                SELECT ts.*, t.teacher_name, t.subject
                FROM teacher_salaries ts
                JOIN teachers t ON ts.teacher_id = t.id
                WHERE ts.salary_month LIKE ? AND ts.teacher_id = ?
                ORDER BY ts.salary_month ASC
            ");
            $stmt->execute([$filterYear . '-%', $filterTeacher]);
            $reportData = $stmt->fetchAll();
        } else {
            $reportTitle = "Annual School Payroll Summary — {$filterYear}";
            $stmt = $pdo->prepare("
                SELECT ts.salary_month,
                       COALESCE(SUM(ts.basic_salary), 0) AS basic_salary,
                       COALESCE(SUM(ts.allowances), 0) AS allowances,
                       COALESCE(SUM(ts.bonuses), 0) AS bonuses,
                       COALESCE(SUM(ts.deductions), 0) AS deductions,
                       COALESCE(SUM(ts.advances), 0) AS advances,
                       COALESCE(SUM(ts.net_salary), 0) AS net_salary,
                       COALESCE(SUM(ts.paid_amount), 0) AS paid_amount,
                       COALESCE(SUM(ts.remaining_amount), 0) AS remaining_amount,
                       COUNT(DISTINCT ts.teacher_id) AS teacher_count
                FROM teacher_salaries ts
                WHERE ts.salary_month LIKE ?
                GROUP BY ts.salary_month
                ORDER BY ts.salary_month ASC
            ");
            $stmt->execute([$filterYear . '-%']);
            $reportData = $stmt->fetchAll();
        }

    } elseif ($reportType === 'status') {
        $status = $filterStatus ?: 'Unpaid';
        $statusLabel = $status === 'Partial' ? 'Partially Paid' : $status;
        $reportTitle = "{$statusLabel} Salaries Report — {$filterYear}";

        $where = ['ts.payment_status = ?', 'ts.salary_month LIKE ?'];
        $params = [$status, $filterYear . '-%'];

        if ($filterMonth !== '' && $filterMonth !== 'all') {
            $where[] = 'SUBSTRING(ts.salary_month, 6, 2) = ?';
            $params[] = sprintf('%02d', (int)$filterMonth);
            $reportTitle .= ' (' . ($months[(int)$filterMonth] ?? '') . ')';
        }

        $whereSQL = implode(' AND ', $where);
        $stmt = $pdo->prepare("
            SELECT ts.*, t.teacher_name, t.subject
            FROM teacher_salaries ts
            JOIN teachers t ON ts.teacher_id = t.id
            WHERE {$whereSQL}
            ORDER BY ts.salary_month DESC, t.teacher_name ASC
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();
    }

    // Compute totals
    foreach ($reportData as $r) {
        $totBasic  += (float)($r['basic_salary'] ?? 0);
        $totAllow  += (float)($r['allowances'] ?? 0);
        $totBonus  += (float)($r['bonuses'] ?? 0);
        $totDeduct += (float)($r['deductions'] ?? 0);
        $totAdv    += (float)($r['advances'] ?? 0);
        $totNet    += (float)($r['net_salary'] ?? 0);
        $totPaid   += (float)($r['paid_amount'] ?? 0);
        $totRem    += (float)($r['remaining_amount'] ?? 0);
    }

    // CSV Export
    if ($exportCSV && !empty($reportData)) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="salary_report_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM

        if ($reportType === 'annual' && !$filterTeacher) {
            fputcsv($out, ['Month', 'Teachers', 'Basic (Rs.)', 'Allowances (Rs.)', 'Bonuses (Rs.)', 'Deductions (Rs.)', 'Advances (Rs.)', 'Net Salary (Rs.)', 'Paid (Rs.)', 'Remaining (Rs.)']);
            foreach ($reportData as $r) {
                fputcsv($out, [
                    date('F Y', strtotime($r['salary_month'] . '-01')),
                    $r['teacher_count'],
                    number_format($r['basic_salary']),
                    number_format($r['allowances']),
                    number_format($r['bonuses']),
                    number_format($r['deductions']),
                    number_format($r['advances']),
                    number_format($r['net_salary']),
                    number_format($r['paid_amount']),
                    number_format($r['remaining_amount'])
                ]);
            }
        } else {
            fputcsv($out, ['Teacher Name', 'Subject', 'Month', 'Basic (Rs.)', 'Allowances (Rs.)', 'Bonuses (Rs.)', 'Deductions (Rs.)', 'Advances (Rs.)', 'Net Salary (Rs.)', 'Paid (Rs.)', 'Remaining (Rs.)', 'Status']);
            foreach ($reportData as $r) {
                fputcsv($out, [
                    $r['teacher_name'] ?? '',
                    $r['subject'] ?? '',
                    isset($r['salary_month']) ? date('M Y', strtotime($r['salary_month'] . '-01')) : '',
                    number_format($r['basic_salary']),
                    number_format($r['allowances']),
                    number_format($r['bonuses']),
                    number_format($r['deductions']),
                    number_format($r['advances']),
                    number_format($r['net_salary']),
                    number_format($r['paid_amount']),
                    number_format($r['remaining_amount']),
                    $r['payment_status'] ?? ''
                ]);
            }
        }

        fputcsv($out, []);
        fputcsv($out, [
            'TOTALS', '', '',
            number_format($totBasic),
            number_format($totAllow),
            number_format($totBonus),
            number_format($totDeduct),
            number_format($totAdv),
            number_format($totNet),
            number_format($totPaid),
            number_format($totRem),
            ''
        ]);
        fclose($out);
        exit;
    }

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $reportData = [];
    $allTeachers = [];
    $totNet = $totPaid = $totRem = 0;
    $reportTitle = 'Report';
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="card" style="margin-bottom:24px;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;">
        <div>
            <h2 style="font-size:1.35rem;font-weight:800;color:var(--dark);margin:0;">
                <i class="fa-solid fa-chart-column" style="color:var(--primary);margin-right:8px;"></i>
                Teacher Salary & Payroll Reports
            </h2>
            <p style="margin:4px 0 0;color:var(--text-muted);font-size:.88rem;">
                Monthly reports, teacher annual statements, status breakdown, and salary expense tracking.
            </p>
        </div>
        <?php if (!empty($reportData)): ?>
            <div class="action-buttons">
                <a href="<?= BASE_URL ?>/payroll/reports.php?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>"
                   class="btn btn-success" style="background:var(--success);border-color:var(--success);">
                    <i class="fa-solid fa-file-csv"></i> Export to CSV
                </a>
                <button type="button" onclick="window.print()" class="btn btn-secondary">
                    <i class="fa-solid fa-print"></i> Print Statement
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Report Configuration Filter Card -->
<div class="card" style="margin-bottom:24px;" id="reportFilterCard">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-sliders"></i>
            <span>Select Report Criteria</span>
        </div>
    </div>
    <div style="padding:20px;">
        <form method="GET" action="<?= BASE_URL ?>/payroll/reports.php">
            <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:flex-end;">
                <div>
                    <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:4px;">Report Type</label>
                    <select name="type" class="form-control" onchange="toggleReportOptions(this.value)">
                        <option value="monthly" <?= $reportType === 'monthly' ? 'selected' : '' ?>>Monthly Salary Report</option>
                        <option value="annual"  <?= $reportType === 'annual' ? 'selected' : '' ?>>Annual / Teacher Statement</option>
                        <option value="status"  <?= $reportType === 'status' ? 'selected' : '' ?>>Paid / Unpaid Status Report</option>
                    </select>
                </div>

                <div id="monthOpt" <?= $reportType === 'annual' ? 'style="display:none"' : '' ?>>
                    <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:4px;">Month</label>
                    <select name="month" class="form-control" style="min-width:140px;">
                        <?php if ($reportType === 'status'): ?>
                            <option value="all" <?= $filterMonth === 'all' ? 'selected' : '' ?>>All Months</option>
                        <?php endif; ?>
                        <?php foreach ($months as $n => $m): ?>
                            <option value="<?= $n ?>" <?= (int)$filterMonth === $n ? 'selected' : '' ?>><?= $m ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="yearOpt">
                    <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:4px;">Year</label>
                    <select name="year" class="form-control" style="min-width:110px;">
                        <?php foreach ($years as $y): ?>
                            <option value="<?= $y ?>" <?= (int)$filterYear === $y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="teacherOpt" <?= $reportType === 'status' ? 'style="display:none"' : '' ?>>
                    <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:4px;">Teacher</label>
                    <select name="teacher_id" class="form-control" style="min-width:180px;">
                        <option value="">All Teachers (School Wide)</option>
                        <?php foreach ($allTeachers as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $filterTeacher == $t['id'] ? 'selected' : '' ?>>
                                <?= e($t['teacher_name']) ?> (<?= e($t['subject']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="statusOpt" <?= $reportType === 'annual' && $filterTeacher == 0 ? 'style="display:none"' : '' ?>>
                    <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:4px;">Payment Status</label>
                    <select name="status" class="form-control" style="min-width:130px;">
                        <?php if ($reportType !== 'status'): ?>
                            <option value="">All Statuses</option>
                        <?php endif; ?>
                        <option value="Unpaid"  <?= $filterStatus === 'Unpaid' ? 'selected' : '' ?>>Unpaid</option>
                        <option value="Partial" <?= $filterStatus === 'Partial' ? 'selected' : '' ?>>Partially Paid</option>
                        <option value="Paid"    <?= $filterStatus === 'Paid' ? 'selected' : '' ?>>Fully Paid</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary" style="padding:9px 22px;">
                    <i class="fa-solid fa-chart-pie"></i> Generate Report
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Print Only School Header -->
<div class="print-only-header" style="display:none;margin-bottom:20px;text-align:center;border-bottom:2px solid #0f172a;padding-bottom:12px;">
    <h2 style="margin:0;font-size:1.4rem;font-weight:800;">EduManage Academy</h2>
    <div style="font-size:.85rem;color:#475569;">Teacher Payroll & Salary Statement</div>
    <div style="font-size:1rem;font-weight:700;color:#0f172a;margin-top:6px;"><?= e($reportTitle) ?></div>
    <div style="font-size:.78rem;color:#64748b;">Printed on <?= date('d M Y, h:i A') ?></div>
</div>

<!-- Total Salary Expenses Cards -->
<?php if (!empty($reportData)): ?>
    <div class="stats-grid directory-stats-grid" style="margin-bottom:24px;">
        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-label">Total Net Salary</div>
                <div class="stat-value" style="font-size:1.15rem;">Rs. <?= number_format($totNet) ?></div>
                <div class="stat-sub">Total payroll expenses</div>
            </div>
            <div class="stat-icon-wrapper icon-purple"><i class="fa-solid fa-sack-dollar"></i></div>
        </div>

        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-label">Total Salary Paid</div>
                <div class="stat-value" style="color:var(--success);font-size:1.15rem;">Rs. <?= number_format($totPaid) ?></div>
                <div class="stat-sub">Disbursed amount</div>
            </div>
            <div class="stat-icon-wrapper icon-green"><i class="fa-solid fa-money-bill-check"></i></div>
        </div>

        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-label">Total Outstanding</div>
                <div class="stat-value" style="color:var(--danger);font-size:1.15rem;">Rs. <?= number_format($totRem) ?></div>
                <div class="stat-sub">Remaining balance</div>
            </div>
            <div class="stat-icon-wrapper icon-pink"><i class="fa-solid fa-hand-holding-dollar"></i></div>
        </div>

        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-label">Record Count</div>
                <div class="stat-value"><?= count($reportData) ?></div>
                <div class="stat-sub">Lines evaluated</div>
            </div>
            <div class="stat-icon-wrapper icon-blue"><i class="fa-solid fa-file-invoice"></i></div>
        </div>
    </div>
<?php endif; ?>

<!-- Report Table Card -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-table"></i>
            <span><?= e($reportTitle) ?></span>
        </div>
        <span class="badge badge-primary" style="font-size:.82rem;padding:5px 12px;"><?= count($reportData) ?> Entries</span>
    </div>

    <?php if (empty($reportData)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fa-solid fa-inbox"></i></div>
            <h4 class="empty-state-title">No Records Found</h4>
            <p class="empty-state-text">No salary data matched your selected criteria for this report.</p>
        </div>
    <?php elseif ($reportType === 'annual' && !$filterTeacher): ?>
        <!-- School-Wide Annual Aggregated Report -->
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Salary Month</th>
                        <th style="text-align:center;">Teachers</th>
                        <th style="text-align:right;">Basic Salary</th>
                        <th style="text-align:right;">Allowances</th>
                        <th style="text-align:right;">Bonuses</th>
                        <th style="text-align:right;">Deductions</th>
                        <th style="text-align:right;">Advances</th>
                        <th style="text-align:right;">Net Salary</th>
                        <th style="text-align:right;">Paid</th>
                        <th style="text-align:right;">Remaining</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData as $r): ?>
                        <tr>
                            <td style="font-weight:700;white-space:nowrap;">
                                <?= date('F Y', strtotime($r['salary_month'] . '-01')) ?>
                            </td>
                            <td style="text-align:center;font-weight:600;"><?= $r['teacher_count'] ?></td>
                            <td style="text-align:right;">Rs. <?= number_format($r['basic_salary']) ?></td>
                            <td style="text-align:right;color:var(--success);">+ Rs. <?= number_format($r['allowances']) ?></td>
                            <td style="text-align:right;color:var(--success);">+ Rs. <?= number_format($r['bonuses']) ?></td>
                            <td style="text-align:right;color:var(--danger);">- Rs. <?= number_format($r['deductions']) ?></td>
                            <td style="text-align:right;color:var(--danger);">- Rs. <?= number_format($r['advances']) ?></td>
                            <td style="text-align:right;font-weight:800;color:var(--primary);">Rs. <?= number_format($r['net_salary']) ?></td>
                            <td style="text-align:right;font-weight:700;color:var(--success);">Rs. <?= number_format($r['paid_amount']) ?></td>
                            <td style="text-align:right;font-weight:700;color:var(--danger);">Rs. <?= number_format($r['remaining_amount']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background:var(--light,#f8f9fa);font-weight:800;font-size:.95rem;">
                        <td>TOTAL ANNUAL EXPENSES:</td>
                        <td></td>
                        <td style="text-align:right;">Rs. <?= number_format($totBasic) ?></td>
                        <td style="text-align:right;color:var(--success);">Rs. <?= number_format($totAllow) ?></td>
                        <td style="text-align:right;color:var(--success);">Rs. <?= number_format($totBonus) ?></td>
                        <td style="text-align:right;color:var(--danger);">Rs. <?= number_format($totDeduct) ?></td>
                        <td style="text-align:right;color:var(--danger);">Rs. <?= number_format($totAdv) ?></td>
                        <td style="text-align:right;color:var(--primary);font-size:1.05rem;">Rs. <?= number_format($totNet) ?></td>
                        <td style="text-align:right;color:var(--success);font-size:1.05rem;">Rs. <?= number_format($totPaid) ?></td>
                        <td style="text-align:right;color:var(--danger);font-size:1.05rem;">Rs. <?= number_format($totRem) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php else: ?>
        <!-- Individual / Monthly / Status Breakdown Table -->
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Teacher</th>
                        <?php if ($reportType !== 'monthly'): ?>
                            <th style="text-align:center;">Month</th>
                        <?php endif; ?>
                        <th style="text-align:right;">Basic Salary</th>
                        <th style="text-align:right;">Allowances</th>
                        <th style="text-align:right;">Bonuses</th>
                        <th style="text-align:right;">Deductions</th>
                        <th style="text-align:right;">Advances</th>
                        <th style="text-align:right;">Net Salary</th>
                        <th style="text-align:right;">Paid</th>
                        <th style="text-align:right;">Remaining</th>
                        <th style="text-align:center;">Status</th>
                        <th style="text-align:right;" class="no-print">Slip</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reportData as $r): ?>
                        <tr>
                            <td>
                                <div style="font-weight:700;"><?= e($r['teacher_name'] ?? '') ?></div>
                                <div style="font-size:.75rem;color:var(--text-muted);"><?= e($r['subject'] ?? '') ?></div>
                            </td>
                            <?php if ($reportType !== 'monthly'): ?>
                                <td style="text-align:center;white-space:nowrap;font-weight:600;">
                                    <?= date('M Y', strtotime(($r['salary_month'] ?? date('Y-m')) . '-01')) ?>
                                </td>
                            <?php endif; ?>
                            <td style="text-align:right;">Rs. <?= number_format($r['basic_salary']) ?></td>
                            <td style="text-align:right;color:var(--success);">+ Rs. <?= number_format($r['allowances']) ?></td>
                            <td style="text-align:right;color:var(--success);">+ Rs. <?= number_format($r['bonuses']) ?></td>
                            <td style="text-align:right;color:var(--danger);">- Rs. <?= number_format($r['deductions']) ?></td>
                            <td style="text-align:right;color:var(--danger);">- Rs. <?= number_format($r['advances']) ?></td>
                            <td style="text-align:right;font-weight:800;color:var(--primary);">Rs. <?= number_format($r['net_salary']) ?></td>
                            <td style="text-align:right;font-weight:700;color:var(--success);">Rs. <?= number_format($r['paid_amount']) ?></td>
                            <td style="text-align:right;font-weight:700;color:var(--danger);">Rs. <?= number_format($r['remaining_amount']) ?></td>
                            <td style="text-align:center;">
                                <?php
                                $st = $r['payment_status'] ?? 'Unpaid';
                                $bc = $st === 'Paid' ? 'badge-success' : ($st === 'Partial' ? 'badge-warning' : 'badge-secondary');
                                $bl = $st === 'Partial' ? 'Partially Paid' : $st;
                                ?>
                                <span class="badge <?= $bc ?>"><?= e($bl) ?></span>
                            </td>
                            <td style="text-align:right;" class="no-print">
                                <a href="<?= BASE_URL ?>/payroll/slip.php?id=<?= (int)$r['id'] ?>" target="_blank" class="btn btn-sm btn-info" title="View / Print Salary Slip">
                                    <i class="fa-solid fa-print"></i> Slip
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background:var(--light,#f8f9fa);font-weight:800;">
                        <td <?= $reportType !== 'monthly' ? 'colspan="2"' : '' ?>>TOTAL:</td>
                        <td style="text-align:right;">Rs. <?= number_format($totBasic) ?></td>
                        <td style="text-align:right;color:var(--success);">Rs. <?= number_format($totAllow) ?></td>
                        <td style="text-align:right;color:var(--success);">Rs. <?= number_format($totBonus) ?></td>
                        <td style="text-align:right;color:var(--danger);">Rs. <?= number_format($totDeduct) ?></td>
                        <td style="text-align:right;color:var(--danger);">Rs. <?= number_format($totAdv) ?></td>
                        <td style="text-align:right;color:var(--primary);font-size:1.05rem;">Rs. <?= number_format($totNet) ?></td>
                        <td style="text-align:right;color:var(--success);font-size:1.05rem;">Rs. <?= number_format($totPaid) ?></td>
                        <td style="text-align:right;color:var(--danger);font-size:1.05rem;">Rs. <?= number_format($totRem) ?></td>
                        <td></td>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
function toggleReportOptions(type) {
    const monthOpt   = document.getElementById('monthOpt');
    const teacherOpt = document.getElementById('teacherOpt');
    const statusOpt  = document.getElementById('statusOpt');

    if (type === 'monthly') {
        monthOpt.style.display   = '';
        teacherOpt.style.display = '';
        statusOpt.style.display  = '';
    } else if (type === 'annual') {
        monthOpt.style.display   = 'none';
        teacherOpt.style.display = '';
        statusOpt.style.display  = 'none';
    } else if (type === 'status') {
        monthOpt.style.display   = '';
        teacherOpt.style.display = 'none';
        statusOpt.style.display  = '';
    }
}
</script>

<style>
@media print {
    #reportFilterCard, .topbar, .sidebar, .action-buttons, .no-print {
        display: none !important;
    }
    .print-only-header {
        display: block !important;
    }
    .main-content {
        margin: 0 !important;
        padding: 0 !important;
    }
    .card {
        box-shadow: none !important;
        border: 1px solid #cbd5e1 !important;
    }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
