<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    set_flash('danger', 'Invalid salary slip requested.');
    header('Location: ' . BASE_URL . '/payroll/records.php');
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT ts.*, t.teacher_name, t.gender, t.phone, t.email, t.qualification,
               t.subject, t.experience, t.joining_date, t.address,
               ss.allowance_notes, ss.deduction_notes
        FROM teacher_salaries ts
        JOIN teachers t ON ts.teacher_id = t.id
        LEFT JOIN teacher_salary_setup ss ON ss.teacher_id = t.id
        WHERE ts.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $slip = $stmt->fetch();

    if (!$slip) {
        set_flash('danger', 'Salary record not found.');
        header('Location: ' . BASE_URL . '/payroll/records.php');
        exit;
    }

    // Load payment history transactions for this salary
    $payStmt = $pdo->prepare("
        SELECT * FROM teacher_salary_payments
        WHERE salary_id = ?
        ORDER BY payment_date ASC, id ASC
    ");
    $payStmt->execute([$id]);
    $payments = $payStmt->fetchAll();

} catch (PDOException $e) {
    die("Database error: " . htmlspecialchars($e->getMessage()));
}

// Convert number to words helper in Pakistani Rupees
function number_to_words_pkr($number) {
    $num = (int)$number;
    if ($num === 0) return 'Zero';

    $ones = [
        0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
        5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
        10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen',
        14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen',
        18 => 'Eighteen', 19 => 'Nineteen'
    ];
    $tens = [
        2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
        6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'
    ];

    $crore = floor($num / 10000000);
    $num -= $crore * 10000000;
    $lakh  = floor($num / 100000);
    $num -= $lakh * 100000;
    $thousand = floor($num / 1000);
    $num -= $thousand * 1000;
    $hundred = floor($num / 100);
    $num -= $hundred * 100;

    $words = [];
    if ($crore > 0)    $words[] = number_to_words_pkr($crore) . ' Crore';
    if ($lakh > 0)     $words[] = number_to_words_pkr($lakh) . ' Lakh';
    if ($thousand > 0) $words[] = number_to_words_pkr($thousand) . ' Thousand';
    if ($hundred > 0)  $words[] = $ones[$hundred] . ' Hundred';

    if ($num > 0) {
        if ($num < 20) {
            $words[] = $ones[$num];
        } else {
            $t = floor($num / 10);
            $o = $num % 10;
            $words[] = $tens[$t] . ($o ? ' ' . $ones[$o] : '');
        }
    }
    return implode(' ', $words);
}

$monthTime = strtotime($slip['salary_month'] . '-01');
$monthName = date('F Y', $monthTime);
$totalGross = (float)$slip['basic_salary'] + (float)$slip['allowances'] + (float)$slip['bonuses'];
$totalDeductions = (float)$slip['deductions'] + (float)$slip['advances'];
$netSalary = (float)$slip['net_salary'];
$wordsNet = number_to_words_pkr($netSalary);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salary Slip - <?= e($slip['teacher_name']) ?> (<?= $monthName ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --dark: #1e293b;
            --text-muted: #64748b;
            --border: #e2e8f0;
            --bg-light: #f8fafc;
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: #f1f5f9;
            color: var(--dark);
            line-height: 1.5;
            padding: 24px 16px;
        }

        .no-print-bar {
            max-width: 820px;
            margin: 0 auto 20px auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            background: #ffffff;
            padding: 14px 20px;
            border-radius: 10px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.06);
            border: 1px solid var(--border);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 18px;
            font-size: 0.9rem;
            font-weight: 600;
            border-radius: 8px;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.2s ease;
        }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-secondary { background: #e2e8f0; color: var(--dark); }
        .btn-secondary:hover { background: #cbd5e1; }

        .slip-container {
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.08);
            border: 1px solid var(--border);
            padding: 36px 40px;
        }

        /* School Header */
        .school-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 20px;
            margin-bottom: 22px;
        }
        .school-brand {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .school-logo-icon {
            width: 54px;
            height: 54px;
            background: linear-gradient(135deg, var(--primary), #3b82f6);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-size: 26px;
        }
        .school-name {
            font-size: 1.55rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.5px;
            line-height: 1.2;
        }
        .school-tagline {
            font-size: 0.82rem;
            color: var(--text-muted);
            font-weight: 500;
            margin-top: 2px;
        }
        .slip-title-box {
            text-align: right;
        }
        .slip-badge {
            display: inline-block;
            background: #0f172a;
            color: #ffffff;
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 1.5px;
            padding: 5px 14px;
            border-radius: 6px;
            text-transform: uppercase;
        }
        .slip-meta-no {
            font-size: 0.82rem;
            color: var(--text-muted);
            margin-top: 6px;
            font-weight: 600;
        }

        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            background: var(--bg-light);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 16px 20px;
            margin-bottom: 24px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            font-size: 0.88rem;
            padding: 4px 0;
        }
        .info-label {
            color: var(--text-muted);
            font-weight: 600;
        }
        .info-value {
            font-weight: 700;
            color: var(--dark);
            text-align: right;
        }

        /* Salary Tables */
        .salary-breakdown-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 24px;
        }
        .breakdown-box {
            border: 1px solid var(--border);
            border-radius: 8px;
            overflow: hidden;
        }
        .breakdown-header {
            background: #f1f5f9;
            padding: 10px 16px;
            font-weight: 800;
            font-size: 0.86rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid var(--border);
        }
        .breakdown-header.earnings {
            background: #ecfdf5;
            color: #065f46;
            border-bottom-color: #a7f3d0;
        }
        .breakdown-header.deductions {
            background: #fef2f2;
            color: #991b1b;
            border-bottom-color: #fecaca;
        }
        .breakdown-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }
        .breakdown-table td {
            padding: 9px 16px;
            border-bottom: 1px solid #f1f5f9;
        }
        .breakdown-table tr:last-child td {
            border-bottom: none;
        }
        .breakdown-table .amount {
            text-align: right;
            font-weight: 700;
            white-space: nowrap;
        }
        .breakdown-total {
            background: #f8fafc;
            padding: 10px 16px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            font-weight: 800;
            font-size: 0.92rem;
        }

        /* Net Salary Block */
        .net-pay-banner {
            background: linear-gradient(135deg, #0f172a, #1e293b);
            color: #ffffff;
            border-radius: 8px;
            padding: 18px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }
        .net-pay-label {
            font-size: 0.95rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .net-pay-amount {
            font-size: 1.6rem;
            font-weight: 800;
            color: #38bdf8;
        }
        .net-in-words {
            width: 100%;
            font-size: 0.82rem;
            color: #94a3b8;
            font-style: italic;
            border-top: 1px solid rgba(255,255,255,0.12);
            padding-top: 8px;
            margin-top: 4px;
        }

        /* Payment Summary & Status */
        .payment-status-block {
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 14px 18px;
            margin-bottom: 24px;
            background: var(--bg-light);
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 12px;
            text-align: center;
        }
        .ps-item-label {
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
        }
        .ps-item-value {
            font-size: 1.05rem;
            font-weight: 800;
            margin-top: 4px;
        }
        .status-badge {
            display: inline-block;
            font-size: 0.78rem;
            font-weight: 800;
            padding: 4px 12px;
            border-radius: 6px;
            text-transform: uppercase;
            margin-top: 4px;
        }
        .badge-paid { background: #dcfce7; color: #166534; }
        .badge-partial { background: #fef3c7; color: #92400e; }
        .badge-unpaid { background: #fee2e2; color: #991b1b; }

        /* Payment History Table */
        .payments-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84rem;
            margin-top: 10px;
        }
        .payments-table th {
            background: #f1f5f9;
            padding: 8px 12px;
            text-align: left;
            font-weight: 700;
            color: #475569;
            border-bottom: 1px solid var(--border);
        }
        .payments-table td {
            padding: 8px 12px;
            border-bottom: 1px solid #f1f5f9;
        }

        /* Signatures */
        .signatures-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-top: 40px;
            padding-top: 20px;
        }
        .signature-box {
            text-align: center;
        }
        .signature-line {
            border-bottom: 1px dashed #94a3b8;
            margin-bottom: 8px;
            height: 40px;
        }
        .signature-title {
            font-size: 0.82rem;
            font-weight: 700;
            color: var(--dark);
        }
        .signature-sub {
            font-size: 0.72rem;
            color: var(--text-muted);
        }

        .slip-footer {
            margin-top: 28px;
            text-align: center;
            font-size: 0.75rem;
            color: var(--text-muted);
            border-top: 1px solid var(--border);
            padding-top: 12px;
        }

        /* Print Media Styles */
        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
            }
            .no-print-bar {
                display: none !important;
            }
            .slip-container {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                max-width: 100% !important;
            }
            @page {
                size: A4 portrait;
                margin: 12mm 15mm;
            }
        }

        @media (max-width: 680px) {
            .slip-container {
                padding: 20px 16px;
            }
            .info-grid, .salary-breakdown-grid {
                grid-template-columns: 1fr;
            }
            .school-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }
            .slip-title-box {
                text-align: left;
            }
            .signatures-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
        }
    </style>
</head>
<body>

<!-- Action Bar (Hidden on print) -->
<div class="no-print-bar">
    <div style="display:flex;align-items:center;gap:10px;">
        <span style="font-weight:700;font-size:.95rem;color:var(--dark);">
            <i class="fa-solid fa-receipt" style="color:var(--primary);margin-right:6px;"></i>
            Teacher Salary Slip
        </span>
        <span style="font-size:.82rem;color:var(--text-muted);">— <?= e($slip['teacher_name']) ?> (<?= $monthName ?>)</span>
    </div>
    <div style="display:flex;gap:10px;">
        <a href="<?= BASE_URL ?>/payroll/records.php" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back to Records
        </a>
        <button onclick="window.print()" class="btn btn-primary">
            <i class="fa-solid fa-print"></i> Print Slip
        </button>
    </div>
</div>

<!-- Main Printable Salary Slip -->
<div class="slip-container">

    <!-- School Header -->
    <div class="school-header">
        <div class="school-brand">
            <div class="school-logo-icon" style="overflow: hidden; display: flex; align-items: center; justify-content: center;">
                <?php if (get_school_logo_url() && get_setting('show_logo_slip', '1') === '1'): ?>
                    <img src="<?= e(get_school_logo_url()); ?>" alt="School Logo" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                <?php else: ?>
                    <i class="fa-solid fa-graduation-cap"></i>
                <?php endif; ?>
            </div>
            <div>
                <h1 class="school-name"><?= e(get_setting('school_name', 'EduManage Academy')); ?></h1>
                <div class="school-tagline"><?= e(get_setting('school_tagline', 'Excellence in Education')); ?> &bull; <?= e(get_setting('school_address', 'Official Payroll & Accounts Department')); ?></div>
            </div>
        </div>
        <div class="slip-title-box">
            <div class="slip-badge">Salary Slip</div>
            <div class="slip-meta-no">Ref: SLIP-<?= date('Ym', $monthTime) ?>-<?= sprintf('%04d', $slip['id']) ?></div>
            <div style="font-size:.78rem;color:var(--text-muted);margin-top:2px;">Issued: <?= format_school_date(date('Y-m-d')) ?></div>
        </div>
    </div>

    <!-- Teacher & Period Information -->
    <div class="info-grid">
        <div>
            <div class="info-row">
                <span class="info-label">Teacher Name:</span>
                <span class="info-value"><?= e($slip['teacher_name']) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Teacher ID / Code:</span>
                <span class="info-value">TCH-<?= sprintf('%04d', $slip['teacher_id']) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Subject / Dept:</span>
                <span class="info-value"><?= e($slip['subject']) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Qualification:</span>
                <span class="info-value"><?= e($slip['qualification'] ?: '—') ?></span>
            </div>
        </div>
        <div>
            <div class="info-row">
                <span class="info-label">Salary Month:</span>
                <span class="info-value" style="color:var(--primary);"><?= $monthName ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Contact Number:</span>
                <span class="info-value"><?= e($slip['phone']) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Email Address:</span>
                <span class="info-value"><?= e($slip['email'] ?: '—') ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Joining Date:</span>
                <span class="info-value"><?= !empty($slip['joining_date']) ? date('d M Y', strtotime($slip['joining_date'])) : '—' ?></span>
            </div>
        </div>
    </div>

    <!-- Earnings & Deductions Tables -->
    <div class="salary-breakdown-grid">
        <!-- Earnings -->
        <div class="breakdown-box">
            <div class="breakdown-header earnings">
                <span><i class="fa-solid fa-plus-circle" style="margin-right:6px;"></i> Earnings / Additions</span>
                <span>Amount</span>
            </div>
            <table class="breakdown-table">
                <tbody>
                    <tr>
                        <td>
                            <strong>Basic Salary</strong>
                            <div style="font-size:.75rem;color:var(--text-muted);">Standard monthly base</div>
                        </td>
                        <td class="amount">Rs. <?= number_format($slip['basic_salary']) ?></td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Allowances</strong>
                            <?php if (!empty($slip['allowance_notes'])): ?>
                                <div style="font-size:.75rem;color:var(--text-muted);"><?= e($slip['allowance_notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="amount" style="color:var(--success);">+ Rs. <?= number_format($slip['allowances']) ?></td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Bonuses & Incentives</strong>
                            <div style="font-size:.75rem;color:var(--text-muted);">Performance / Special</div>
                        </td>
                        <td class="amount" style="color:var(--success);">+ Rs. <?= number_format($slip['bonuses']) ?></td>
                    </tr>
                </tbody>
            </table>
            <div class="breakdown-total" style="color:#065f46;">
                <span>Total Gross Earnings</span>
                <span>Rs. <?= number_format($totalGross) ?></span>
            </div>
        </div>

        <!-- Deductions -->
        <div class="breakdown-box">
            <div class="breakdown-header deductions">
                <span><i class="fa-solid fa-minus-circle" style="margin-right:6px;"></i> Deductions / Advances</span>
                <span>Amount</span>
            </div>
            <table class="breakdown-table">
                <tbody>
                    <tr>
                        <td>
                            <strong>General Deductions</strong>
                            <?php if (!empty($slip['deduction_notes'])): ?>
                                <div style="font-size:.75rem;color:var(--text-muted);"><?= e($slip['deduction_notes']) ?></div>
                            <?php else: ?>
                                <div style="font-size:.75rem;color:var(--text-muted);">Absences, taxes, or funds</div>
                            <?php endif; ?>
                        </td>
                        <td class="amount" style="color:var(--danger);">- Rs. <?= number_format($slip['deductions']) ?></td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Salary Advances</strong>
                            <div style="font-size:.75rem;color:var(--text-muted);">Advance loan recovery</div>
                        </td>
                        <td class="amount" style="color:var(--danger);">- Rs. <?= number_format($slip['advances']) ?></td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Other Adjustments</strong>
                            <div style="font-size:.75rem;color:var(--text-muted);">Security / Provident</div>
                        </td>
                        <td class="amount" style="color:var(--text-muted);">Rs. 0</td>
                    </tr>
                </tbody>
            </table>
            <div class="breakdown-total" style="color:#991b1b;">
                <span>Total Deductions</span>
                <span>Rs. <?= number_format($totalDeductions) ?></span>
            </div>
        </div>
    </div>

    <!-- Net Salary Banner -->
    <div class="net-pay-banner">
        <div>
            <div class="net-pay-label">Net Payable Salary</div>
            <div style="font-size:.75rem;opacity:.8;margin-top:2px;">(Basic + Allowances + Bonuses − Deductions − Advances)</div>
        </div>
        <div class="net-pay-amount">
            Rs. <?= number_format($netSalary) ?>
        </div>
        <?php if (!empty($wordsNet)): ?>
            <div class="net-in-words">
                <strong>In Words:</strong> Rupees <?= e($wordsNet) ?> Only
            </div>
        <?php endif; ?>
    </div>

    <!-- Payment Status & Balance -->
    <div class="payment-status-block">
        <div>
            <div class="ps-item-label">Payment Status</div>
            <?php
            $statusBadge = $slip['payment_status'] === 'Paid' ? 'badge-paid' :
                          ($slip['payment_status'] === 'Partial' ? 'badge-partial' : 'badge-unpaid');
            ?>
            <span class="status-badge <?= $statusBadge ?>"><?= e($slip['payment_status']) ?></span>
        </div>
        <div>
            <div class="ps-item-label">Amount Paid</div>
            <div class="ps-item-value" style="color:var(--success);">Rs. <?= number_format($slip['paid_amount']) ?></div>
        </div>
        <div>
            <div class="ps-item-label">Remaining Balance</div>
            <div class="ps-item-value" style="color:var(--danger);">Rs. <?= number_format($slip['remaining_amount']) ?></div>
        </div>
        <div>
            <div class="ps-item-label">Last Payment Method</div>
            <div class="ps-item-value" style="font-size:.95rem;color:var(--dark);">
                <?= e($slip['payment_method'] ?: 'N/A') ?>
            </div>
        </div>
        <div>
            <div class="ps-item-label">Payment Date</div>
            <div class="ps-item-value" style="font-size:.95rem;color:var(--dark);">
                <?= !empty($slip['payment_date']) ? date('d M Y', strtotime($slip['payment_date'])) : 'Pending' ?>
            </div>
        </div>
    </div>

    <?php if (!empty($payments)): ?>
        <!-- Payment Transactions History -->
        <div style="margin-bottom:24px;">
            <div style="font-weight:700;font-size:.85rem;color:var(--dark);margin-bottom:6px;display:flex;align-items:center;gap:6px;">
                <i class="fa-solid fa-clock-rotate-left" style="color:var(--primary);"></i>
                <span>Payment Transactions Log</span>
            </div>
            <table class="payments-table">
                <thead>
                    <tr>
                        <th>Receipt No</th>
                        <th>Payment Date</th>
                        <th>Method</th>
                        <th>Reference</th>
                        <th style="text-align:right;">Amount Paid</th>
                        <th>Received By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $idx => $p): ?>
                        <tr>
                            <td>#REC-<?= sprintf('%05d', $p['id']) ?></td>
                            <td><?= date('d M Y', strtotime($p['payment_date'])) ?></td>
                            <td><?= e($p['payment_method']) ?></td>
                            <td><?= e($p['reference_no'] ?: '—') ?></td>
                            <td style="text-align:right;font-weight:700;color:var(--success);">Rs. <?= number_format($p['amount_paid']) ?></td>
                            <td><?= e($p['paid_by']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if (!empty($slip['remarks'])): ?>
        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:10px 14px;margin-bottom:20px;font-size:.82rem;color:#92400e;">
            <strong>Remarks / Notes:</strong> <?= e($slip['remarks']) ?>
        </div>
    <?php endif; ?>

    <!-- Signatures -->
    <div class="signatures-grid">
        <div class="signature-box">
            <div class="signature-line"></div>
            <div class="signature-title">Prepared By</div>
            <div class="signature-sub">Accounts Officer</div>
        </div>
        <div class="signature-box">
            <div class="signature-line"></div>
            <div class="signature-title">Verified & Approved</div>
            <div class="signature-sub">Principal / Director</div>
        </div>
        <div class="signature-box">
            <div class="signature-line"></div>
            <div class="signature-title">Teacher Signature</div>
            <div class="signature-sub">Acknowledgment of Receipt</div>
        </div>
    </div>

    <!-- Footer Note -->
    <div class="slip-footer">
        This is a computer-generated salary slip and payment document from EduManage School Management System. Generated on <?= date('d M Y, h:i A') ?>.
    </div>

</div>

</body>
</html>
