<?php
/**
 * School Management System - Accounts Dashboard
 * Comprehensive financial overview with live metrics, monthly summaries, and recent activity
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Accounts Dashboard';
$activePage = 'accounts_dashboard';

// Dates for metrics
$todayDate    = date('Y-m-d');
$currentMonth = date('Y-m');
$currentYear  = date('Y');

try {
    // -------------------------------------------------------------
    // 1. Live Summary Card Calculations
    // -------------------------------------------------------------

    // Today's Totals
    $stmtTodayInc = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_income WHERE transaction_date = ?");
    $stmtTodayInc->execute([$todayDate]);
    $todayIncome = (float)$stmtTodayInc->fetchColumn();

    $stmtTodayExp = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_expenses WHERE expense_date = ?");
    $stmtTodayExp->execute([$todayDate]);
    $todayExpenses = (float)$stmtTodayExp->fetchColumn();

    $todayNetBalance = $todayIncome - $todayExpenses;

    // Monthly Totals (Current Month)
    $stmtMonthInc = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_income WHERE DATE_FORMAT(transaction_date, '%Y-%m') = ?");
    $stmtMonthInc->execute([$currentMonth]);
    $monthlyIncome = (float)$stmtMonthInc->fetchColumn();

    $stmtMonthExp = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?");
    $stmtMonthExp->execute([$currentMonth]);
    $monthlyExpenses = (float)$stmtMonthExp->fetchColumn();

    $monthlyNetBalance = $monthlyIncome - $monthlyExpenses;

    // Annual Totals (Current Year)
    $stmtYearInc = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_income WHERE DATE_FORMAT(transaction_date, '%Y') = ?");
    $stmtYearInc->execute([$currentYear]);
    $annualIncome = (float)$stmtYearInc->fetchColumn();

    $stmtYearExp = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_expenses WHERE DATE_FORMAT(expense_date, '%Y') = ?");
    $stmtYearExp->execute([$currentYear]);
    $annualExpenses = (float)$stmtYearExp->fetchColumn();

    $annualNetBalance = $annualIncome - $annualExpenses;

    // Overall Totals (All Time)
    $totalIncomeAll = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM school_income")->fetchColumn();
    $totalExpensesAll = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM school_expenses")->fetchColumn();
    $overallNetBalance = $totalIncomeAll - $totalExpensesAll;

    // -------------------------------------------------------------
    // 2. Recent Transactions (Latest 10 each)
    // -------------------------------------------------------------
    $recentIncomeStmt = $pdo->query("
        SELECT * FROM school_income 
        ORDER BY transaction_date DESC, id DESC 
        LIMIT 10
    ");
    $recentIncome = $recentIncomeStmt->fetchAll();

    $recentExpenseStmt = $pdo->query("
        SELECT * FROM school_expenses 
        ORDER BY expense_date DESC, id DESC 
        LIMIT 10
    ");
    $recentExpenses = $recentExpenseStmt->fetchAll();

    // -------------------------------------------------------------
    // 3. Category-wise Expense Breakdown (Current Year)
    // -------------------------------------------------------------
    $catExpStmt = $pdo->prepare("
        SELECT category, COALESCE(SUM(amount), 0) AS total_amount, COUNT(*) AS txn_count
        FROM school_expenses
        WHERE DATE_FORMAT(expense_date, '%Y') = ?
        GROUP BY category
        ORDER BY total_amount DESC
    ");
    $catExpStmt->execute([$currentYear]);
    $categoryExpenses = $catExpStmt->fetchAll();

    // -------------------------------------------------------------
    // 4. Monthly Income vs. Expenses Summary (Last 6 Months)
    // -------------------------------------------------------------
    $monthlyHistory = [];
    for ($i = 5; $i >= 0; $i--) {
        $mKey = date('Y-m', strtotime("-{$i} month"));
        $mLabel = date('M Y', strtotime("-{$i} month"));

        $mIncStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_income WHERE DATE_FORMAT(transaction_date, '%Y-%m') = ?");
        $mIncStmt->execute([$mKey]);
        $incVal = (float)$mIncStmt->fetchColumn();

        $mExpStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?");
        $mExpStmt->execute([$mKey]);
        $expVal = (float)$mExpStmt->fetchColumn();

        $monthlyHistory[] = [
            'month_key'   => $mKey,
            'label'       => $mLabel,
            'income'      => $incVal,
            'expenses'    => $expVal,
            'net_balance' => $incVal - $expVal
        ];
    }

} catch (PDOException $e) {
    set_flash('danger', 'Database error loading accounts dashboard: ' . $e->getMessage());
    $todayIncome = $todayExpenses = $todayNetBalance = 0;
    $monthlyIncome = $monthlyExpenses = $monthlyNetBalance = 0;
    $annualIncome = $annualExpenses = $annualNetBalance = 0;
    $overallNetBalance = 0;
    $recentIncome = $recentExpenses = $categoryExpenses = $monthlyHistory = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Header / Actions Card -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-wallet" style="color: var(--primary); margin-right: 8px;"></i>
                School Income & Expenses Dashboard
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: .88rem;">
                Real-time financial summary, revenue tracking, expenditure metrics, and net balance for <strong><?= date('F Y'); ?></strong>
            </p>
        </div>
        <div class="action-buttons" style="display: flex; flex-wrap: wrap; gap: 8px;">
            <a href="<?= BASE_URL; ?>/accounts/add_income.php" class="btn btn-success" style="background: #10b981; border-color: #10b981;">
                <i class="fa-solid fa-circle-plus"></i> Add Income
            </a>
            <a href="<?= BASE_URL; ?>/accounts/add_expense.php" class="btn btn-danger" style="background: #ef4444; border-color: #ef4444;">
                <i class="fa-solid fa-circle-minus"></i> Add Expense
            </a>
            <a href="<?= BASE_URL; ?>/accounts/reports.php" class="btn btn-primary">
                <i class="fa-solid fa-chart-pie"></i> Financial Reports
            </a>
            <a href="<?= BASE_URL; ?>/accounts/sync.php" class="btn btn-secondary" title="Safely link unrecorded student fees or teacher salaries">
                <i class="fa-solid fa-rotate"></i> Sync Module
            </a>
        </div>
    </div>
</div>

<!-- 9 Key Summary Metric Cards (Today, Monthly, Annual, Overall) -->
<div style="margin-bottom: 24px;">
    <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
        <i class="fa-solid fa-chart-line" style="color: var(--primary);"></i>
        Financial Overview at a Glance
    </h3>

    <!-- Row 1: Today's Metrics -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 16px;">
        <!-- Today's Income -->
        <div class="card" style="padding: 18px; border-left: 4px solid #10b981;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #10b981; letter-spacing: 0.5px;">Today's Income</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: var(--dark); margin: 6px 0 0;"><?= format_currency_pkr($todayIncome); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;"><?= date('d M Y'); ?></small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: rgba(16, 185, 129, 0.12); color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-arrow-down-long"></i>
                </div>
            </div>
        </div>

        <!-- Today's Expenses -->
        <div class="card" style="padding: 18px; border-left: 4px solid #ef4444;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #ef4444; letter-spacing: 0.5px;">Today's Expenses</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: var(--dark); margin: 6px 0 0;"><?= format_currency_pkr($todayExpenses); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;"><?= date('d M Y'); ?></small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: rgba(239, 68, 68, 0.12); color: #ef4444; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-arrow-up-long"></i>
                </div>
            </div>
        </div>

        <!-- Today's Net Balance -->
        <div class="card" style="padding: 18px; border-left: 4px solid <?= $todayNetBalance >= 0 ? '#3b82f6' : '#f59e0b'; ?>;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: <?= $todayNetBalance >= 0 ? '#3b82f6' : '#f59e0b'; ?>; letter-spacing: 0.5px;">Today's Net Balance</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: <?= $todayNetBalance >= 0 ? '#1e3a5f' : '#b45309'; ?>; margin: 6px 0 0;"><?= format_currency_pkr($todayNetBalance); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;">Income − Expenses</small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: <?= $todayNetBalance >= 0 ? 'rgba(59, 130, 246, 0.12)' : 'rgba(245, 158, 11, 0.15)'; ?>; color: <?= $todayNetBalance >= 0 ? '#3b82f6' : '#f59e0b'; ?>; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-scale-balanced"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Row 2: Monthly Metrics (Current Month) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 16px;">
        <!-- Monthly Income -->
        <div class="card" style="padding: 18px; border-left: 4px solid #10b981;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #10b981; letter-spacing: 0.5px;">Monthly Income</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: var(--dark); margin: 6px 0 0;"><?= format_currency_pkr($monthlyIncome); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;"><?= date('F Y'); ?></small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: rgba(16, 185, 129, 0.12); color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-calendar-check"></i>
                </div>
            </div>
        </div>

        <!-- Monthly Expenses -->
        <div class="card" style="padding: 18px; border-left: 4px solid #ef4444;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #ef4444; letter-spacing: 0.5px;">Monthly Expenses</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: var(--dark); margin: 6px 0 0;"><?= format_currency_pkr($monthlyExpenses); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;"><?= date('F Y'); ?></small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: rgba(239, 68, 68, 0.12); color: #ef4444; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-receipt"></i>
                </div>
            </div>
        </div>

        <!-- Monthly Net Balance -->
        <div class="card" style="padding: 18px; border-left: 4px solid <?= $monthlyNetBalance >= 0 ? '#3b82f6' : '#ef4444'; ?>;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: <?= $monthlyNetBalance >= 0 ? '#3b82f6' : '#ef4444'; ?>; letter-spacing: 0.5px;">Monthly Net Balance</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: <?= $monthlyNetBalance >= 0 ? '#1e3a5f' : '#b91c1c'; ?>; margin: 6px 0 0;"><?= format_currency_pkr($monthlyNetBalance); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;"><?= $monthlyNetBalance >= 0 ? 'Surplus this month' : 'Deficit this month'; ?></small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: <?= $monthlyNetBalance >= 0 ? 'rgba(59, 130, 246, 0.12)' : 'rgba(239, 68, 68, 0.12)'; ?>; color: <?= $monthlyNetBalance >= 0 ? '#3b82f6' : '#ef4444'; ?>; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-coins"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Row 3: Annual & Overall Metrics -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
        <!-- Annual Income -->
        <div class="card" style="padding: 18px; border-left: 4px solid #10b981;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #10b981; letter-spacing: 0.5px;">Annual Income (<?= $currentYear; ?>)</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: var(--dark); margin: 6px 0 0;"><?= format_currency_pkr($annualIncome); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;">Year to date</small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: rgba(16, 185, 129, 0.12); color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-piggy-bank"></i>
                </div>
            </div>
        </div>

        <!-- Annual Expenses -->
        <div class="card" style="padding: 18px; border-left: 4px solid #ef4444;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #ef4444; letter-spacing: 0.5px;">Annual Expenses (<?= $currentYear; ?>)</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: var(--dark); margin: 6px 0 0;"><?= format_currency_pkr($annualExpenses); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;">Year to date</small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: rgba(239, 68, 68, 0.12); color: #ef4444; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-credit-card"></i>
                </div>
            </div>
        </div>

        <!-- Overall Net Balance -->
        <div class="card" style="padding: 18px; border-left: 4px solid #6366f1; background: linear-gradient(135deg, #ffffff 0%, #f0f4ff 100%);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #4338ca; letter-spacing: 0.5px;">Overall Net Balance</span>
                    <h3 style="font-size: 1.55rem; font-weight: 800; color: #1e3a5f; margin: 6px 0 0;"><?= format_currency_pkr($overallNetBalance); ?></h3>
                    <small style="color: var(--text-muted); font-size: 0.75rem;">Total Income − Total Expenses (All Time)</small>
                </div>
                <div style="width: 46px; height: 46px; border-radius: 10px; background: rgba(99, 102, 241, 0.15); color: #4338ca; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                    <i class="fa-solid fa-vault"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Middle Section: Monthly Comparison & Category-wise Expense Breakdown -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 24px; margin-bottom: 24px;">
    <!-- Monthly Income vs. Expenses Summary -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-chart-column" style="color: var(--primary); margin-right: 8px;"></i>
                Monthly Income vs. Expenses (Past 6 Months)
            </h3>
            <a href="<?= BASE_URL; ?>/accounts/reports.php?type=monthly" class="btn btn-sm btn-secondary">
                View Full Report
            </a>
        </div>

        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 10px 12px;">Month</th>
                        <th style="padding: 10px 12px; text-align: right;">Income</th>
                        <th style="padding: 10px 12px; text-align: right;">Expenses</th>
                        <th style="padding: 10px 12px; text-align: right;">Net Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($monthlyHistory)): ?>
                        <tr><td colspan="4" class="text-center" style="padding: 16px; color: var(--text-muted);">No monthly transactions recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($monthlyHistory as $m): ?>
                            <tr>
                                <td style="padding: 10px 12px; font-weight: 600; color: var(--dark);"><?= e($m['label']); ?></td>
                                <td style="padding: 10px 12px; text-align: right; color: #10b981; font-weight: 600;"><?= format_currency_pkr($m['income']); ?></td>
                                <td style="padding: 10px 12px; text-align: right; color: #ef4444; font-weight: 600;"><?= format_currency_pkr($m['expenses']); ?></td>
                                <td style="padding: 10px 12px; text-align: right; font-weight: 700; color: <?= $m['net_balance'] >= 0 ? '#10b981' : '#ef4444'; ?>;">
                                    <?= format_currency_pkr($m['net_balance']); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Category-wise Expense Breakdown -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-pie-chart" style="color: #ef4444; margin-right: 8px;"></i>
                Category-wise Expenses (<?= $currentYear; ?>)
            </h3>
            <a href="<?= BASE_URL; ?>/accounts/categories.php" class="btn btn-sm btn-secondary">
                Manage Categories
            </a>
        </div>

        <?php if (empty($categoryExpenses)): ?>
            <div style="padding: 30px; text-align: center; color: var(--text-muted);">
                <i class="fa-solid fa-receipt" style="font-size: 2rem; opacity: 0.4; margin-bottom: 10px; display: block;"></i>
                No expenses recorded for year <?= $currentYear; ?> yet.
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php 
                $maxCatExp = max(array_column($categoryExpenses, 'total_amount')) ?: 1;
                foreach (array_slice($categoryExpenses, 0, 7) as $cat): 
                    $pct = ($annualExpenses > 0) ? round(($cat['total_amount'] / $annualExpenses) * 100, 1) : 0;
                ?>
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; font-size: 0.88rem;">
                            <span style="font-weight: 600; color: var(--dark);"><?= e($cat['category']); ?> (<?= (int)$cat['txn_count']; ?>)</span>
                            <span style="font-weight: 700; color: #ef4444;"><?= format_currency_pkr($cat['total_amount']); ?> <small style="color: var(--text-muted); font-weight: normal;">(<?= $pct; ?>%)</small></span>
                        </div>
                        <div style="height: 7px; background: #f1f5f9; border-radius: 4px; overflow: hidden;">
                            <div style="height: 100%; width: <?= min(100, ($cat['total_amount'] / $maxCatExp) * 100); ?>%; background: linear-gradient(90deg, #f87171, #ef4444); border-radius: 4px;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Bottom Section: Recent Income & Recent Expenses -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 24px;">
    <!-- Recent Income Transactions -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-arrow-down" style="color: #10b981; margin-right: 8px;"></i>
                Recent Income Transactions
            </h3>
            <a href="<?= BASE_URL; ?>/accounts/income_records.php" class="btn btn-sm btn-secondary">
                View All
            </a>
        </div>

        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 10px;">Date</th>
                        <th style="padding: 10px;">Title & Category</th>
                        <th style="padding: 10px;">Received From</th>
                        <th style="padding: 10px; text-align: right;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentIncome)): ?>
                        <tr><td colspan="4" class="text-center" style="padding: 20px; color: var(--text-muted);">No income transactions recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentIncome as $inc): ?>
                            <tr>
                                <td style="padding: 10px; font-size: 0.85rem; color: var(--text-muted);"><?= format_school_date($inc['transaction_date']); ?></td>
                                <td style="padding: 10px;">
                                    <div style="font-weight: 600; color: var(--dark); font-size: 0.9rem;"><?= e($inc['title']); ?></div>
                                    <span class="badge" style="background: rgba(16, 185, 129, 0.12); color: #047857; font-size: 0.72rem; padding: 2px 6px; border-radius: 4px;"><?= e($inc['category']); ?></span>
                                    <?php if ($inc['source_module'] === 'fee_payment'): ?>
                                        <span class="badge" style="background: #e0e7ff; color: #3730a3; font-size: 0.7rem; padding: 2px 5px; border-radius: 4px;">Fee Linked</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px; font-size: 0.88rem; color: var(--dark);"><?= e($inc['received_from']); ?></td>
                                <td style="padding: 10px; text-align: right; font-weight: 700; color: #10b981;"><?= format_currency_pkr($inc['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Expense Transactions -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-arrow-up" style="color: #ef4444; margin-right: 8px;"></i>
                Recent Expense Transactions
            </h3>
            <a href="<?= BASE_URL; ?>/accounts/expense_records.php" class="btn btn-sm btn-secondary">
                View All
            </a>
        </div>

        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 10px;">Date</th>
                        <th style="padding: 10px;">Title & Category</th>
                        <th style="padding: 10px;">Paid To</th>
                        <th style="padding: 10px; text-align: right;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentExpenses)): ?>
                        <tr><td colspan="4" class="text-center" style="padding: 20px; color: var(--text-muted);">No expense transactions recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentExpenses as $exp): ?>
                            <tr>
                                <td style="padding: 10px; font-size: 0.85rem; color: var(--text-muted);"><?= format_school_date($exp['expense_date']); ?></td>
                                <td style="padding: 10px;">
                                    <div style="font-weight: 600; color: var(--dark); font-size: 0.9rem;"><?= e($exp['title']); ?></div>
                                    <span class="badge" style="background: rgba(239, 68, 68, 0.12); color: #b91c1c; font-size: 0.72rem; padding: 2px 6px; border-radius: 4px;"><?= e($exp['category']); ?></span>
                                    <?php if ($exp['source_module'] === 'payroll_payment'): ?>
                                        <span class="badge" style="background: #e0e7ff; color: #3730a3; font-size: 0.7rem; padding: 2px 5px; border-radius: 4px;">Salary Linked</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px; font-size: 0.88rem; color: var(--dark);"><?= e($exp['paid_to']); ?></td>
                                <td style="padding: 10px; text-align: right; font-weight: 700; color: #ef4444;"><?= format_currency_pkr($exp['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
