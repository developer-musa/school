<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Salary Dashboard';
$activePage = 'payroll_dashboard';

$currentMonthKey   = date('Y-m');
$currentMonthLabel = date('F Y');

try {
    // 1. Total Active Teachers
    $totalTeachers = (int)$pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'Active'")->fetchColumn();

    // 2. Total Monthly Salary: sum of configured net salaries or base profile salaries for all active teachers
    $stmtMonthlyCommitment = $pdo->query("
        SELECT COALESCE(SUM(COALESCE(ss.net_salary, t.salary, 0)), 0)
        FROM teachers t
        LEFT JOIN teacher_salary_setup ss ON ss.teacher_id = t.id
        WHERE t.status = 'Active'
    ");
    $totalMonthlySalary = (float)$stmtMonthlyCommitment->fetchColumn();

    // 3. Total Salary Paid This Month
    $stmtPaid = $pdo->prepare("SELECT COALESCE(SUM(paid_amount), 0) FROM teacher_salaries WHERE salary_month = ?");
    $stmtPaid->execute([$currentMonthKey]);
    $paidThisMonth = (float)$stmtPaid->fetchColumn();

    // 4. Total Remaining Salary for This Month
    // If this month records generated, sum remaining_amount.
    // If not yet generated, remaining is the total monthly commitment minus any payments made.
    $stmtGenCount = $pdo->prepare("SELECT COUNT(*) FROM teacher_salaries WHERE salary_month = ?");
    $stmtGenCount->execute([$currentMonthKey]);
    $monthRecordCount = (int)$stmtGenCount->fetchColumn();

    if ($monthRecordCount > 0) {
        $stmtRemain = $pdo->prepare("SELECT COALESCE(SUM(remaining_amount), 0) FROM teacher_salaries WHERE salary_month = ?");
        $stmtRemain->execute([$currentMonthKey]);
        $remainingThisMonth = (float)$stmtRemain->fetchColumn();
    } else {
        $remainingThisMonth = max(0, $totalMonthlySalary - $paidThisMonth);
    }

    // 5. Number of Teachers Not Yet Paid
    $stmtPaidTeachers = $pdo->prepare("
        SELECT COUNT(DISTINCT teacher_id)
        FROM teacher_salaries
        WHERE salary_month = ? AND payment_status = 'Paid'
    ");
    $stmtPaidTeachers->execute([$currentMonthKey]);
    $fullyPaidTeachers = (int)$stmtPaidTeachers->fetchColumn();
    $notYetPaid = max(0, $totalTeachers - $fullyPaidTeachers);

    // This month salary records
    $thisMonthSummary = $pdo->prepare("
        SELECT ts.*, t.teacher_name, t.subject, t.phone
        FROM teacher_salaries ts
        JOIN teachers t ON ts.teacher_id = t.id
        WHERE ts.salary_month = ?
        ORDER BY t.teacher_name ASC
    ");
    $thisMonthSummary->execute([$currentMonthKey]);
    $thisMonthRecords = $thisMonthSummary->fetchAll();

    // Recent salary payments (last 15 payment transactions)
    $recentPayments = $pdo->query("
        SELECT sp.*, t.teacher_name, t.subject, ts.salary_month, ts.net_salary
        FROM teacher_salary_payments sp
        JOIN teachers t ON sp.teacher_id = t.id
        JOIN teacher_salaries ts ON sp.salary_id = ts.id
        ORDER BY sp.payment_date DESC, sp.id DESC
        LIMIT 15
    ")->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $totalTeachers = $totalMonthlySalary = $paidThisMonth = $remainingThisMonth = $notYetPaid = 0;
    $recentPayments = $thisMonthRecords = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="card" style="margin-bottom:24px;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;">
        <div>
            <h2 style="font-size:1.35rem;font-weight:800;color:var(--dark);margin:0;">
                <i class="fa-solid fa-money-check-dollar" style="color:var(--primary);margin-right:8px;"></i>
                Teacher Salary & Payroll Dashboard
            </h2>
            <p style="margin:4px 0 0;color:var(--text-muted);font-size:.88rem;">
                Live payroll summary, payment status, and disbursements for <strong><?= $currentMonthLabel ?></strong>
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL ?>/payroll/generate.php" class="btn btn-primary">
                <i class="fa-solid fa-file-invoice-dollar"></i> Generate Monthly Salary
            </a>
            <a href="<?= BASE_URL ?>/payroll/pay.php" class="btn btn-success" style="background:var(--success);border-color:var(--success);">
                <i class="fa-solid fa-hand-holding-dollar"></i> Pay Salary
            </a>
            <a href="<?= BASE_URL ?>/payroll/setup.php" class="btn btn-secondary">
                <i class="fa-solid fa-sliders"></i> Salary Setup
            </a>
        </div>
    </div>
</div>

<!-- 5 Requirement Summary Stat Cards -->
<div class="stats-grid directory-stats-grid" style="margin-bottom:28px;">
    <!-- 1. Total Teachers -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Teachers</div>
            <div class="stat-value"><?= number_format($totalTeachers) ?></div>
            <div class="stat-sub">Active faculty on payroll</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-chalkboard-user"></i>
        </div>
    </div>

    <!-- 2. Total Monthly Salary -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Monthly Salary</div>
            <div class="stat-value" style="font-size:1.15rem;">Rs. <?= number_format($totalMonthlySalary) ?></div>
            <div class="stat-sub">Monthly payroll budget</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-sack-dollar"></i>
        </div>
    </div>

    <!-- 3. Total Salary Paid This Month -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Paid This Month</div>
            <div class="stat-value" style="color:var(--success);font-size:1.15rem;">Rs. <?= number_format($paidThisMonth) ?></div>
            <div class="stat-sub"><?= $currentMonthLabel ?> disbursed</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-money-bill-check"></i>
        </div>
    </div>

    <!-- 4. Total Remaining Salary -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Remaining Salary</div>
            <div class="stat-value" style="color:var(--danger);font-size:1.15rem;">Rs. <?= number_format($remainingThisMonth) ?></div>
            <div class="stat-sub">Outstanding balance</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-hand-holding-dollar"></i>
        </div>
    </div>

    <!-- 5. Number of Teachers Not Yet Paid -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Teachers Not Yet Paid</div>
            <div class="stat-value" style="color:var(--warning);"><?= number_format($notYetPaid) ?></div>
            <div class="stat-sub">Unpaid or partially paid</div>
        </div>
        <div class="stat-icon-wrapper" style="background:#fef3c7;color:#d97706;">
            <i class="fa-solid fa-clock"></i>
        </div>
    </div>
</div>

<!-- This Month Salary Status -->
<div class="card" style="margin-bottom:28px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-calendar-day"></i>
            <span>Current Month (<?= $currentMonthLabel ?>) — Salary Records</span>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL ?>/payroll/records.php?month=<?= $currentMonthKey ?>" class="btn btn-sm btn-secondary">
                <i class="fa-solid fa-table-list"></i> View All in Records
            </a>
            <?php if (empty($thisMonthRecords)): ?>
                <a href="<?= BASE_URL ?>/payroll/generate.php?month=<?= (int)date('m') ?>&year=<?= (int)date('Y') ?>" class="btn btn-sm btn-primary">
                    <i class="fa-solid fa-file-invoice-dollar"></i> Generate <?= $currentMonthLabel ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($thisMonthRecords)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fa-solid fa-calendar-xmark"></i></div>
            <h4 class="empty-state-title">No Salary Records Generated for <?= $currentMonthLabel ?></h4>
            <p class="empty-state-text">
                Salary records for the current month have not been created yet. Click Generate below to review and create them.
            </p>
            <a href="<?= BASE_URL ?>/payroll/generate.php" class="btn btn-primary">
                <i class="fa-solid fa-file-invoice-dollar"></i> Generate Monthly Salary Now
            </a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Teacher Name</th>
                        <th style="text-align:right;">Basic Salary</th>
                        <th style="text-align:right;">Net Salary</th>
                        <th style="text-align:right;">Paid Amount</th>
                        <th style="text-align:right;">Remaining</th>
                        <th style="text-align:center;">Payment Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($thisMonthRecords as $rec): ?>
                        <?php
                        $bClass = $rec['payment_status'] === 'Paid' ? 'badge-success' :
                                 ($rec['payment_status'] === 'Partial' ? 'badge-warning' : 'badge-secondary');
                        $bText  = $rec['payment_status'] === 'Partial' ? 'Partially Paid' : $rec['payment_status'];
                        ?>
                        <tr>
                            <td>
                                <div style="font-weight:700;color:var(--dark);"><?= e($rec['teacher_name']) ?></div>
                                <div style="font-size:.75rem;color:var(--text-muted);"><?= e($rec['subject']) ?></div>
                            </td>
                            <td style="text-align:right;">Rs. <?= number_format($rec['basic_salary']) ?></td>
                            <td style="text-align:right;font-weight:800;color:var(--primary);">Rs. <?= number_format($rec['net_salary']) ?></td>
                            <td style="text-align:right;color:var(--success);font-weight:700;">Rs. <?= number_format($rec['paid_amount']) ?></td>
                            <td style="text-align:right;color:var(--danger);font-weight:700;">Rs. <?= number_format($rec['remaining_amount']) ?></td>
                            <td style="text-align:center;">
                                <span class="badge <?= $bClass ?>"><?= e($bText) ?></span>
                            </td>
                            <td style="text-align:right;">
                                <div class="action-buttons" style="justify-content:flex-end;gap:5px;">
                                    <?php if ($rec['payment_status'] !== 'Paid'): ?>
                                        <a href="<?= BASE_URL ?>/payroll/pay.php?salary_id=<?= (int)$rec['id'] ?>"
                                           class="btn btn-sm btn-success" style="background:var(--success);border-color:var(--success);" title="Pay Salary">
                                            <i class="fa-solid fa-hand-holding-dollar"></i> Pay
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= BASE_URL ?>/payroll/edit.php?id=<?= (int)$rec['id'] ?>" class="btn btn-sm btn-warning" title="Edit Salary">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <a href="<?= BASE_URL ?>/payroll/slip.php?id=<?= (int)$rec['id'] ?>" class="btn btn-sm btn-info" target="_blank" title="Print Salary Slip">
                                        <i class="fa-solid fa-print"></i> Slip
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

<!-- Recent Salary Payments Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-receipt"></i>
            <span>Recent Salary Payment Transactions (Last 15)</span>
        </div>
        <a href="<?= BASE_URL ?>/payroll/reports.php?type=status&status=Paid" class="btn btn-sm btn-secondary">
            <i class="fa-solid fa-chart-column"></i> Paid Reports
        </a>
    </div>

    <?php if (empty($recentPayments)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fa-solid fa-inbox"></i></div>
            <h4 class="empty-state-title">No Payment Transactions Recorded Yet</h4>
            <p class="empty-state-text">When you record payments using the Pay Salary module, payment transactions will appear here.</p>
            <a href="<?= BASE_URL ?>/payroll/pay.php" class="btn btn-success" style="background:var(--success);border-color:var(--success);">
                <i class="fa-solid fa-hand-holding-dollar"></i> Pay Salary
            </a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Receipt ID</th>
                        <th>Teacher Name</th>
                        <th style="text-align:center;">Salary Month</th>
                        <th style="text-align:right;">Amount Paid</th>
                        <th style="text-align:center;">Payment Method</th>
                        <th style="text-align:center;">Payment Date</th>
                        <th>Reference / Cheque</th>
                        <th>Paid By</th>
                        <th style="text-align:right;">Slip</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentPayments as $p): ?>
                        <tr>
                            <td style="font-weight:700;">#REC-<?= sprintf('%05d', $p['id']) ?></td>
                            <td>
                                <div style="font-weight:700;color:var(--dark);"><?= e($p['teacher_name']) ?></div>
                                <div style="font-size:.75rem;color:var(--text-muted);"><?= e($p['subject']) ?></div>
                            </td>
                            <td style="text-align:center;white-space:nowrap;">
                                <?= date('M Y', strtotime($p['salary_month'] . '-01')) ?>
                            </td>
                            <td style="text-align:right;font-weight:800;color:var(--success);font-size:1.02rem;">
                                Rs. <?= number_format($p['amount_paid']) ?>
                            </td>
                            <td style="text-align:center;">
                                <span class="badge badge-info"><?= e($p['payment_method']) ?></span>
                            </td>
                            <td style="text-align:center;white-space:nowrap;font-size:.85rem;">
                                <?= date('d M Y', strtotime($p['payment_date'])) ?>
                            </td>
                            <td style="font-size:.85rem;"><?= e($p['reference_no'] ?: '—') ?></td>
                            <td style="font-size:.85rem;"><?= e($p['paid_by']) ?></td>
                            <td style="text-align:right;">
                                <a href="<?= BASE_URL ?>/payroll/slip.php?id=<?= (int)$p['salary_id'] ?>" class="btn btn-sm btn-secondary" target="_blank" title="View / Print Salary Slip">
                                    <i class="fa-solid fa-print"></i>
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
