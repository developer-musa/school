<?php
/**
 * School Management System - Financial Reports
 * Comprehensive financial statement generator with 7 report types, print styling, and CSV export
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Financial Reports';
$activePage = 'accounts_reports';

// Report Parameters
$reportType = trim($_GET['type'] ?? 'monthly');
$validTypes = ['daily', 'monthly', 'annual', 'date_range', 'category_income', 'category_expense', 'net_balance'];
if (!in_array($reportType, $validTypes, true)) {
    $reportType = 'monthly';
}

$filterDate     = trim($_GET['date'] ?? date('Y-m-d'));
$filterYear     = trim($_GET['year'] ?? date('Y'));
$filterMonth    = trim($_GET['month'] ?? date('m'));
$filterCategory = trim($_GET['category'] ?? '');
$filterMethod   = trim($_GET['payment_method'] ?? '');
$startDate      = trim($_GET['start_date'] ?? date('Y-m-01'));
$endDate        = trim($_GET['end_date'] ?? date('Y-m-d'));
$isExportCSV    = isset($_GET['export']) && $_GET['export'] === 'csv';

$schoolName    = get_setting('school_name', 'School Management System');
$schoolTagline = get_setting('school_tagline', 'Excellence in Education');
$schoolAddress = get_setting('school_address', '');
$schoolPhone   = get_setting('school_phone', '');

$years = range((int)date('Y') - 5, (int)date('Y') + 1);
$months = [
    '01' => 'January',   '02' => 'February', '03' => 'March',    '04' => 'April',
    '05' => 'May',       '06' => 'June',     '07' => 'July',     '08' => 'August',
    '09' => 'September', '10' => 'October',  '11' => 'November', '12' => 'December'
];

// Data containers
$reportTitle  = '';
$periodLabel  = '';
$incomeRows   = [];
$expenseRows  = [];
$netRows      = []; // for aggregated views
$totalIncome  = 0.00;
$totalExpense = 0.00;

try {
    // -------------------------------------------------------------
    // 1. DAILY REPORT
    // -------------------------------------------------------------
    if ($reportType === 'daily') {
        $reportTitle = 'Daily Income & Expenses Report';
        $periodLabel = format_school_date($filterDate, 'l, F j, Y');

        $incStmt = $pdo->prepare("SELECT * FROM school_income WHERE transaction_date = ? ORDER BY id ASC");
        $incStmt->execute([$filterDate]);
        $incomeRows = $incStmt->fetchAll();

        $expStmt = $pdo->prepare("SELECT * FROM school_expenses WHERE expense_date = ? ORDER BY id ASC");
        $expStmt->execute([$filterDate]);
        $expenseRows = $expStmt->fetchAll();

    // -------------------------------------------------------------
    // 2. MONTHLY REPORT
    // -------------------------------------------------------------
    } elseif ($reportType === 'monthly') {
        $monthKey = sprintf('%04d-%02d', $filterYear, (int)$filterMonth);
        $reportTitle = 'Monthly Financial Report';
        $periodLabel = ($months[sprintf('%02d', (int)$filterMonth)] ?? 'Month') . ' ' . $filterYear;

        $incStmt = $pdo->prepare("SELECT * FROM school_income WHERE DATE_FORMAT(transaction_date, '%Y-%m') = ? ORDER BY transaction_date ASC, id ASC");
        $incStmt->execute([$monthKey]);
        $incomeRows = $incStmt->fetchAll();

        $expStmt = $pdo->prepare("SELECT * FROM school_expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ? ORDER BY expense_date ASC, id ASC");
        $expStmt->execute([$monthKey]);
        $expenseRows = $expStmt->fetchAll();

    // -------------------------------------------------------------
    // 3. ANNUAL REPORT
    // -------------------------------------------------------------
    } elseif ($reportType === 'annual') {
        $reportTitle = 'Annual Financial Report';
        $periodLabel = 'Calendar Year ' . $filterYear;

        // Fetch all transactions for the year
        $incStmt = $pdo->prepare("SELECT * FROM school_income WHERE DATE_FORMAT(transaction_date, '%Y') = ? ORDER BY transaction_date ASC, id ASC");
        $incStmt->execute([$filterYear]);
        $incomeRows = $incStmt->fetchAll();

        $expStmt = $pdo->prepare("SELECT * FROM school_expenses WHERE DATE_FORMAT(expense_date, '%Y') = ? ORDER BY expense_date ASC, id ASC");
        $expStmt->execute([$filterYear]);
        $expenseRows = $expStmt->fetchAll();

        // Build monthly breakdown table
        for ($m = 1; $m <= 12; $m++) {
            $mKey = sprintf('%04d-%02d', $filterYear, $m);
            $mName = $months[sprintf('%02d', $m)];

            $mInc = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM school_income WHERE DATE_FORMAT(transaction_date, '%Y-%m') = '{$mKey}'")->fetchColumn();
            $mExp = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM school_expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = '{$mKey}'")->fetchColumn();

            $netRows[] = [
                'period'      => $mName . ' ' . $filterYear,
                'income'      => $mInc,
                'expenses'    => $mExp,
                'net_balance' => $mInc - $mExp
            ];
        }

    // -------------------------------------------------------------
    // 4. DATE RANGE REPORT
    // -------------------------------------------------------------
    } elseif ($reportType === 'date_range') {
        $reportTitle = 'Date Range Financial Report';
        $periodLabel = format_school_date($startDate) . ' to ' . format_school_date($endDate);

        $incStmt = $pdo->prepare("SELECT * FROM school_income WHERE transaction_date BETWEEN ? AND ? ORDER BY transaction_date ASC, id ASC");
        $incStmt->execute([$startDate, $endDate]);
        $incomeRows = $incStmt->fetchAll();

        $expStmt = $pdo->prepare("SELECT * FROM school_expenses WHERE expense_date BETWEEN ? AND ? ORDER BY expense_date ASC, id ASC");
        $expStmt->execute([$startDate, $endDate]);
        $expenseRows = $expStmt->fetchAll();

    // -------------------------------------------------------------
    // 5. CATEGORY-WISE INCOME REPORT
    // -------------------------------------------------------------
    } elseif ($reportType === 'category_income') {
        $reportTitle = 'Category-wise Income Report';
        $periodLabel = format_school_date($startDate) . ' to ' . format_school_date($endDate);

        $sql = "SELECT * FROM school_income WHERE transaction_date BETWEEN ? AND ?";
        $params = [$startDate, $endDate];
        if (!empty($filterCategory)) {
            $sql .= " AND category = ?";
            $params[] = $filterCategory;
            $periodLabel .= " — Category: {$filterCategory}";
        }
        $sql .= " ORDER BY category ASC, transaction_date ASC";

        $incStmt = $pdo->prepare($sql);
        $incStmt->execute($params);
        $incomeRows = $incStmt->fetchAll();
        $expenseRows = []; // No expenses in this report

    // -------------------------------------------------------------
    // 6. CATEGORY-WISE EXPENSE REPORT
    // -------------------------------------------------------------
    } elseif ($reportType === 'category_expense') {
        $reportTitle = 'Category-wise Expense Report';
        $periodLabel = format_school_date($startDate) . ' to ' . format_school_date($endDate);

        $sql = "SELECT * FROM school_expenses WHERE expense_date BETWEEN ? AND ?";
        $params = [$startDate, $endDate];
        if (!empty($filterCategory)) {
            $sql .= " AND category = ?";
            $params[] = $filterCategory;
            $periodLabel .= " — Category: {$filterCategory}";
        }
        $sql .= " ORDER BY category ASC, expense_date ASC";

        $expStmt = $pdo->prepare($sql);
        $expStmt->execute($params);
        $expenseRows = $expStmt->fetchAll();
        $incomeRows = []; // No income in this report

    // -------------------------------------------------------------
    // 7. NET BALANCE REPORT
    // -------------------------------------------------------------
    } elseif ($reportType === 'net_balance') {
        $reportTitle = 'Net Balance Financial Statement';
        $periodLabel = format_school_date($startDate) . ' to ' . format_school_date($endDate);

        $incStmt = $pdo->prepare("SELECT * FROM school_income WHERE transaction_date BETWEEN ? AND ? ORDER BY transaction_date ASC, id ASC");
        $incStmt->execute([$startDate, $endDate]);
        $incomeRows = $incStmt->fetchAll();

        $expStmt = $pdo->prepare("SELECT * FROM school_expenses WHERE expense_date BETWEEN ? AND ? ORDER BY expense_date ASC, id ASC");
        $expStmt->execute([$startDate, $endDate]);
        $expenseRows = $expStmt->fetchAll();
    }

    // Calculate totals
    foreach ($incomeRows as $inc) {
        $totalIncome += (float)$inc['amount'];
    }
    foreach ($expenseRows as $exp) {
        $totalExpense += (float)$exp['amount'];
    }
    $netBalance = $totalIncome - $totalExpense;

} catch (PDOException $e) {
    set_flash('danger', 'Error generating report: ' . $e->getMessage());
    $incomeRows = $expenseRows = $netRows = [];
    $totalIncome = $totalExpense = $netBalance = 0;
}

// -------------------------------------------------------------
// CSV Export Handler
// -------------------------------------------------------------
if ($isExportCSV) {
    $cleanFilename = 'Financial_Report_' . str_replace(' ', '_', $reportType) . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $cleanFilename);

    $output = fopen('php://output', 'w');
    // UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // School & Report Metadata
    fputcsv($output, [$schoolName]);
    fputcsv($output, [$reportTitle]);
    fputcsv($output, ['Period: ' . $periodLabel]);
    fputcsv($output, ['Generated On: ' . date('d M Y, h:i A')]);
    fputcsv($output, []); // blank line

    // Summary Header
    fputcsv($output, ['--- SUMMARY METRICS ---']);
    fputcsv($output, ['Total Income', 'Rs. ' . number_format($totalIncome, 2)]);
    fputcsv($output, ['Total Expenses', 'Rs. ' . number_format($totalExpense, 2)]);
    fputcsv($output, ['Net Balance', 'Rs. ' . number_format($netBalance, 2)]);
    fputcsv($output, []); // blank line

    // Transaction Details Header
    fputcsv($output, ['Type', 'Txn ID', 'Date', 'Title', 'Category', 'Amount (PKR)', 'Payment Method', 'Party (Received From / Paid To)', 'Ref #', 'Source', 'Description']);

    // Write Income rows
    foreach ($incomeRows as $r) {
        fputcsv($output, [
            'Income',
            '#' . str_pad((string)$r['id'], 5, '0', STR_PAD_LEFT),
            $r['transaction_date'],
            $r['title'],
            $r['category'],
            number_format((float)$r['amount'], 2, '.', ''),
            $r['payment_method'],
            $r['received_from'],
            $r['reference_no'] ?? '',
            ($r['source_module'] === 'fee_payment') ? 'Linked Student Fee' : 'Manual',
            $r['description'] ?? ''
        ]);
    }

    // Write Expense rows
    foreach ($expenseRows as $r) {
        fputcsv($output, [
            'Expense',
            '#' . str_pad((string)$r['id'], 5, '0', STR_PAD_LEFT),
            $r['expense_date'],
            $r['title'],
            $r['category'],
            number_format((float)$r['amount'], 2, '.', ''),
            $r['payment_method'],
            $r['paid_to'],
            $r['reference_no'] ?? '',
            ($r['source_module'] === 'payroll_payment') ? 'Linked Teacher Payroll' : 'Manual',
            $r['description'] ?? ''
        ]);
    }

    // Write grand total row
    fputcsv($output, []);
    fputcsv($output, ['TOTAL INCOME', '', '', '', '', number_format($totalIncome, 2, '.', '')]);
    fputcsv($output, ['TOTAL EXPENSES', '', '', '', '', number_format($totalExpense, 2, '.', '')]);
    fputcsv($output, ['NET BALANCE', '', '', '', '', number_format($netBalance, 2, '.', '')]);

    fclose($output);
    exit;
}

// Fetch categories for filter dropdowns
$allIncomeCats  = get_account_categories('Income');
$allExpenseCats = get_account_categories('Expense');

include __DIR__ . '/../includes/header.php';
?>

<!-- Print Stylesheet Specifically Formatted for Clean In-browser Printing -->
<style>
@media print {
    /* Hide non-printable elements */
    .sidebar, .topbar, .header-bar, .no-print, .action-buttons, .report-tabs, 
    .filter-card, .btn, .alert-close, #sidebarToggle, footer {
        display: none !important;
    }

    body {
        background: #ffffff !important;
        color: #000000 !important;
        font-size: 10pt !important;
        font-family: Arial, sans-serif !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .app-wrapper, .main-wrapper, .content-body {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }

    .card {
        box-shadow: none !important;
        border: 1px solid #cbd5e1 !important;
        margin-bottom: 15px !important;
        padding: 12px !important;
        page-break-inside: avoid;
    }

    /* Print Header Display */
    .print-header-banner {
        display: block !important;
        text-align: center;
        border-bottom: 2px solid #1e3a5f;
        padding-bottom: 12px;
        margin-bottom: 16px;
    }

    .print-header-banner h1 {
        font-size: 1.6rem !important;
        color: #1e3a5f !important;
        margin: 0 0 4px 0 !important;
        font-weight: 800;
    }

    .print-header-banner p {
        margin: 2px 0 !important;
        font-size: 0.85rem !important;
        color: #475569 !important;
    }

    .print-summary-box {
        display: flex !important;
        justify-content: space-between;
        margin-bottom: 16px;
        border: 1px solid #94a3b8;
        background: #f8fafc;
        padding: 10px;
    }

    .data-table {
        font-size: 9pt !important;
        border: 1px solid #94a3b8 !important;
    }

    .data-table th, .data-table td {
        padding: 6px 8px !important;
        border: 1px solid #cbd5e1 !important;
    }

    .data-table th {
        background: #f1f5f9 !important;
        color: #0f172a !important;
    }
}

.print-header-banner {
    display: none;
}
</style>

<!-- Report Navigation Tabs (No-Print) -->
<div class="card no-print" style="margin-bottom: 20px; padding: 12px 16px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; flex-wrap: wrap; gap: 6px;">
            <a href="?type=monthly" class="btn btn-sm <?= ($reportType === 'monthly') ? 'btn-primary' : 'btn-secondary'; ?>">
                <i class="fa-solid fa-calendar"></i> Monthly Report
            </a>
            <a href="?type=daily" class="btn btn-sm <?= ($reportType === 'daily') ? 'btn-primary' : 'btn-secondary'; ?>">
                <i class="fa-solid fa-calendar-day"></i> Daily Report
            </a>
            <a href="?type=annual" class="btn btn-sm <?= ($reportType === 'annual') ? 'btn-primary' : 'btn-secondary'; ?>">
                <i class="fa-solid fa-calendar-days"></i> Annual Report
            </a>
            <a href="?type=date_range" class="btn btn-sm <?= ($reportType === 'date_range') ? 'btn-primary' : 'btn-secondary'; ?>">
                <i class="fa-solid fa-arrows-left-right"></i> Date Range
            </a>
            <a href="?type=category_income" class="btn btn-sm <?= ($reportType === 'category_income') ? 'btn-primary' : 'btn-secondary'; ?>">
                <i class="fa-solid fa-arrow-down"></i> Income Categories
            </a>
            <a href="?type=category_expense" class="btn btn-sm <?= ($reportType === 'category_expense') ? 'btn-primary' : 'btn-secondary'; ?>">
                <i class="fa-solid fa-arrow-up"></i> Expense Categories
            </a>
            <a href="?type=net_balance" class="btn btn-sm <?= ($reportType === 'net_balance') ? 'btn-primary' : 'btn-secondary'; ?>">
                <i class="fa-solid fa-scale-balanced"></i> Net Balance
            </a>
        </div>
        <div style="display: flex; gap: 8px;">
            <?php 
            $csvParams = $_GET;
            $csvParams['export'] = 'csv';
            ?>
            <a href="?<?= http_build_query($csvParams); ?>" class="btn btn-sm btn-success" style="background: #10b981; border-color: #10b981;" title="Export currently filtered financial data to CSV spreadsheet">
                <i class="fa-solid fa-file-csv"></i> Export CSV
            </a>
            <button type="button" class="btn btn-sm btn-primary" onclick="window.print();" title="Print formal report statement">
                <i class="fa-solid fa-print"></i> Print Report
            </button>
        </div>
    </div>
</div>

<!-- Dynamic Filter Form (No-Print) -->
<div class="card filter-card no-print" style="margin-bottom: 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/accounts/reports.php">
        <input type="hidden" name="type" value="<?= e($reportType); ?>">

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; align-items: flex-end;">
            <?php if ($reportType === 'daily'): ?>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="font-weight: 700; font-size: 0.82rem;">Select Date</label>
                    <input type="date" name="date" class="form-control" value="<?= e($filterDate); ?>" required>
                </div>

            <?php elseif ($reportType === 'monthly'): ?>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="font-weight: 700; font-size: 0.82rem;">Month</label>
                    <select name="month" class="form-control">
                        <?php foreach ($months as $num => $name): ?>
                            <option value="<?= $num; ?>" <?= ((int)$filterMonth === (int)$num) ? 'selected' : ''; ?>>
                                <?= $name; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="font-weight: 700; font-size: 0.82rem;">Year</label>
                    <select name="year" class="form-control">
                        <?php foreach ($years as $y): ?>
                            <option value="<?= $y; ?>" <?= ((int)$filterYear === $y) ? 'selected' : ''; ?>><?= $y; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

            <?php elseif ($reportType === 'annual'): ?>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="font-weight: 700; font-size: 0.82rem;">Select Year</label>
                    <select name="year" class="form-control">
                        <?php foreach ($years as $y): ?>
                            <option value="<?= $y; ?>" <?= ((int)$filterYear === $y) ? 'selected' : ''; ?>><?= $y; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

            <?php elseif (in_array($reportType, ['date_range', 'category_income', 'category_expense', 'net_balance'], true)): ?>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="font-weight: 700; font-size: 0.82rem;">Start Date</label>
                    <input type="date" name="start_date" class="form-control" value="<?= e($startDate); ?>" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="font-weight: 700; font-size: 0.82rem;">End Date</label>
                    <input type="date" name="end_date" class="form-control" value="<?= e($endDate); ?>" required>
                </div>

                <?php if ($reportType === 'category_income'): ?>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700; font-size: 0.82rem;">Income Category</label>
                        <select name="category" class="form-control">
                            <option value="">All Income Categories</option>
                            <?php foreach ($allIncomeCats as $c): ?>
                                <option value="<?= e($c['name']); ?>" <?= ($filterCategory === $c['name']) ? 'selected' : ''; ?>>
                                    <?= e($c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php elseif ($reportType === 'category_expense'): ?>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700; font-size: 0.82rem;">Expense Category</label>
                        <select name="category" class="form-control">
                            <option value="">All Expense Categories</option>
                            <?php foreach ($allExpenseCats as $c): ?>
                                <option value="<?= e($c['name']); ?>" <?= ($filterCategory === $c['name']) ? 'selected' : ''; ?>>
                                    <?= e($c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

            <?php endif; ?>

            <div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">
                    <i class="fa-solid fa-arrows-rotate"></i> Generate Report
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Clean Print Header (Visible during Print only) -->
<div class="print-header-banner">
    <h1><?= e($schoolName); ?></h1>
    <?php if (!empty($schoolTagline)): ?><p><em><?= e($schoolTagline); ?></em></p><?php endif; ?>
    <?php if (!empty($schoolAddress) || !empty($schoolPhone)): ?>
        <p><?= e($schoolAddress); ?> <?= (!empty($schoolAddress) && !empty($schoolPhone)) ? '|' : ''; ?> <?= e($schoolPhone); ?></p>
    <?php endif; ?>
    <h2 style="font-size: 1.25rem; margin: 10px 0 2px 0; color: #1e3a5f;"><?= e($reportTitle); ?></h2>
    <p><strong>Reporting Period:</strong> <?= e($periodLabel); ?> &bull; <strong>Date Printed:</strong> <?= date('d M Y, h:i A'); ?></p>
</div>

<!-- Report Header Card (Screen view) -->
<div class="card no-print" style="margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-chart-pie" style="color: var(--primary); margin-right: 8px;"></i>
                <?= e($reportTitle); ?>
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: .88rem;">
                Reporting Period: <strong><?= e($periodLabel); ?></strong>
            </p>
        </div>
        <div style="font-size: 0.85rem; color: var(--text-muted);">
            Generated on: <strong><?= date('d M Y, h:i A'); ?></strong>
        </div>
    </div>
</div>

<!-- Summary Metric Cards (Visible on screen and in print) -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <!-- Total Income -->
    <div class="card" style="padding: 16px; border-left: 4px solid #10b981;">
        <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #10b981; letter-spacing: 0.5px;">Total Income</span>
        <h3 style="font-size: 1.5rem; font-weight: 800; color: #047857; margin: 4px 0 0;"><?= format_currency_pkr($totalIncome); ?></h3>
        <small style="color: var(--text-muted); font-size: 0.75rem;"><?= count($incomeRows); ?> transactions</small>
    </div>

    <!-- Total Expenses -->
    <div class="card" style="padding: 16px; border-left: 4px solid #ef4444;">
        <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #ef4444; letter-spacing: 0.5px;">Total Expenses</span>
        <h3 style="font-size: 1.5rem; font-weight: 800; color: #b91c1c; margin: 4px 0 0;"><?= format_currency_pkr($totalExpense); ?></h3>
        <small style="color: var(--text-muted); font-size: 0.75rem;"><?= count($expenseRows); ?> transactions</small>
    </div>

    <!-- Net Balance -->
    <div class="card" style="padding: 16px; border-left: 4px solid <?= $netBalance >= 0 ? '#3b82f6' : '#ef4444'; ?>; background: <?= $netBalance >= 0 ? '#f0f9ff' : '#fef2f2'; ?>;">
        <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: <?= $netBalance >= 0 ? '#0369a1' : '#b91c1c'; ?>; letter-spacing: 0.5px;">Net Balance</span>
        <h3 style="font-size: 1.5rem; font-weight: 800; color: <?= $netBalance >= 0 ? '#0c4a6e' : '#991b1b'; ?>; margin: 4px 0 0;"><?= format_currency_pkr($netBalance); ?></h3>
        <small style="color: var(--text-muted); font-size: 0.75rem;"><?= $netBalance >= 0 ? 'Net Surplus (Income − Expenses)' : 'Net Deficit (Income − Expenses)'; ?></small>
    </div>
</div>

<!-- Annual Month-by-Month Aggregate Table (Only for Annual Report) -->
<?php if ($reportType === 'annual' && !empty($netRows)): ?>
    <div class="card" style="margin-bottom: 24px;">
        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 14px;">
            <i class="fa-solid fa-table-list" style="color: var(--primary); margin-right: 6px;"></i>
            Monthly Financial Summary Breakdown (<?= $filterYear; ?>)
        </h3>
        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 10px 12px;">Month</th>
                        <th style="padding: 10px 12px; text-align: right;">Total Income</th>
                        <th style="padding: 10px 12px; text-align: right;">Total Expenses</th>
                        <th style="padding: 10px 12px; text-align: right;">Net Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($netRows as $nr): ?>
                        <tr>
                            <td style="padding: 10px 12px; font-weight: 600; color: var(--dark);"><?= e($nr['period']); ?></td>
                            <td style="padding: 10px 12px; text-align: right; color: #10b981; font-weight: 600;"><?= format_currency_pkr($nr['income']); ?></td>
                            <td style="padding: 10px 12px; text-align: right; color: #ef4444; font-weight: 600;"><?= format_currency_pkr($nr['expenses']); ?></td>
                            <td style="padding: 10px 12px; text-align: right; font-weight: 800; color: <?= $nr['net_balance'] >= 0 ? '#10b981' : '#ef4444'; ?>;">
                                <?= format_currency_pkr($nr['net_balance']); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background: #f8fafc; font-weight: 800; border-top: 2px solid #cbd5e1;">
                        <td style="padding: 12px;">TOTAL YEAR <?= $filterYear; ?></td>
                        <td style="padding: 12px; text-align: right; color: #047857;"><?= format_currency_pkr($totalIncome); ?></td>
                        <td style="padding: 12px; text-align: right; color: #b91c1c;"><?= format_currency_pkr($totalExpense); ?></td>
                        <td style="padding: 12px; text-align: right; color: <?= $netBalance >= 0 ? '#047857' : '#b91c1c'; ?>;"><?= format_currency_pkr($netBalance); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Detailed Income Section -->
<?php if ($reportType !== 'category_expense'): ?>
    <div class="card" style="margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <h3 style="font-size: 1.05rem; font-weight: 700; color: #047857; margin: 0;">
                <i class="fa-solid fa-arrow-down-long" style="margin-right: 6px;"></i>
                Income Transactions (<?= count($incomeRows); ?>)
            </h3>
            <span style="font-weight: 700; color: #047857;"><?= format_currency_pkr($totalIncome); ?></span>
        </div>

        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 8px 10px;">ID</th>
                        <th style="padding: 8px 10px;">Date</th>
                        <th style="padding: 8px 10px;">Income Title</th>
                        <th style="padding: 8px 10px;">Category</th>
                        <th style="padding: 8px 10px;">Received From</th>
                        <th style="padding: 8px 10px;">Method</th>
                        <th style="padding: 8px 10px;">Ref #</th>
                        <th style="padding: 8px 10px; text-align: right;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($incomeRows)): ?>
                        <tr><td colspan="8" style="text-align: center; padding: 20px; color: var(--text-muted);">No income transactions recorded for this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($incomeRows as $r): ?>
                            <tr>
                                <td style="padding: 8px 10px; font-weight: 600; color: var(--text-muted);">#<?= str_pad((string)$r['id'], 5, '0', STR_PAD_LEFT); ?></td>
                                <td style="padding: 8px 10px; font-size: 0.85rem;"><?= format_school_date($r['transaction_date']); ?></td>
                                <td style="padding: 8px 10px; font-weight: 600; color: var(--dark);"><?= e($r['title']); ?></td>
                                <td style="padding: 8px 10px;"><span style="font-size: 0.8rem;"><?= e($r['category']); ?></span></td>
                                <td style="padding: 8px 10px; font-size: 0.85rem;"><?= e($r['received_from']); ?></td>
                                <td style="padding: 8px 10px; font-size: 0.85rem;"><?= e($r['payment_method']); ?></td>
                                <td style="padding: 8px 10px; font-size: 0.85rem; color: var(--text-muted);"><?= e($r['reference_no'] ?? '-'); ?></td>
                                <td style="padding: 8px 10px; text-align: right; font-weight: 700; color: #10b981;"><?= format_currency_pkr($r['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: #f0fdf4; font-weight: 800; border-top: 2px solid #cbd5e1;">
                        <td colspan="7" style="padding: 10px; text-align: right;">SUBTOTAL INCOME:</td>
                        <td style="padding: 10px; text-align: right; color: #047857;"><?= format_currency_pkr($totalIncome); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Detailed Expenses Section -->
<?php if ($reportType !== 'category_income'): ?>
    <div class="card" style="margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <h3 style="font-size: 1.05rem; font-weight: 700; color: #b91c1c; margin: 0;">
                <i class="fa-solid fa-arrow-up-long" style="margin-right: 6px;"></i>
                Expense Transactions (<?= count($expenseRows); ?>)
            </h3>
            <span style="font-weight: 700; color: #b91c1c;"><?= format_currency_pkr($totalExpense); ?></span>
        </div>

        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 8px 10px;">ID</th>
                        <th style="padding: 8px 10px;">Date</th>
                        <th style="padding: 8px 10px;">Expense Title</th>
                        <th style="padding: 8px 10px;">Category</th>
                        <th style="padding: 8px 10px;">Paid To</th>
                        <th style="padding: 8px 10px;">Method</th>
                        <th style="padding: 8px 10px;">Ref #</th>
                        <th style="padding: 8px 10px; text-align: right;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($expenseRows)): ?>
                        <tr><td colspan="8" style="text-align: center; padding: 20px; color: var(--text-muted);">No expense transactions recorded for this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($expenseRows as $r): ?>
                            <tr>
                                <td style="padding: 8px 10px; font-weight: 600; color: var(--text-muted);">#<?= str_pad((string)$r['id'], 5, '0', STR_PAD_LEFT); ?></td>
                                <td style="padding: 8px 10px; font-size: 0.85rem;"><?= format_school_date($r['expense_date']); ?></td>
                                <td style="padding: 8px 10px; font-weight: 600; color: var(--dark);"><?= e($r['title']); ?></td>
                                <td style="padding: 8px 10px;"><span style="font-size: 0.8rem;"><?= e($r['category']); ?></span></td>
                                <td style="padding: 8px 10px; font-size: 0.85rem;"><?= e($r['paid_to']); ?></td>
                                <td style="padding: 8px 10px; font-size: 0.85rem;"><?= e($r['payment_method']); ?></td>
                                <td style="padding: 8px 10px; font-size: 0.85rem; color: var(--text-muted);"><?= e($r['reference_no'] ?? '-'); ?></td>
                                <td style="padding: 8px 10px; text-align: right; font-weight: 700; color: #ef4444;"><?= format_currency_pkr($r['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: #fef2f2; font-weight: 800; border-top: 2px solid #cbd5e1;">
                        <td colspan="7" style="padding: 10px; text-align: right;">SUBTOTAL EXPENSES:</td>
                        <td style="padding: 10px; text-align: right; color: #b91c1c;"><?= format_currency_pkr($totalExpense); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Net Balance Final Summary Box (Visible in Print & Screen) -->
<div class="card" style="padding: 18px 24px; background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border: 2px solid #cbd5e1;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h4 style="margin: 0; font-size: 1.1rem; font-weight: 800; color: var(--dark);">
                Statement Summary: <?= e($reportTitle); ?>
            </h4>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.85rem;">
                Total Income: <strong><?= format_currency_pkr($totalIncome); ?></strong> | Total Expenses: <strong><?= format_currency_pkr($totalExpense); ?></strong>
            </p>
        </div>
        <div style="text-align: right;">
            <span style="font-size: 0.85rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Final Net Balance:</span>
            <div style="font-size: 1.8rem; font-weight: 900; color: <?= $netBalance >= 0 ? '#047857' : '#b91c1c'; ?>;">
                <?= format_currency_pkr($netBalance); ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
