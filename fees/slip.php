<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$feeId = isset($_GET['fee_id']) ? (int)$_GET['fee_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$rawClass = trim($_GET['class'] ?? '');
$month = trim($_GET['month'] ?? date('Y-m'));

if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}

$feeRecord = null;
$student = null;

try {
    // 1. If feeId provided, fetch fee record
    if ($feeId > 0) {
        $stmtFee = $pdo->prepare("
            SELECT f.*, s.student_name, s.father_name, s.class, s.section, s.roll_number, s.phone, s.address, s.student_photo 
            FROM fees f 
            JOIN students s ON f.student_id = s.id 
            WHERE f.id = :id 
            LIMIT 1
        ");
        $stmtFee->execute([':id' => $feeId]);
        $feeRecord = $stmtFee->fetch();
        if ($feeRecord) {
            $studentId = (int)$feeRecord['student_id'];
            $month = $feeRecord['fee_month'];
            $student = $feeRecord;
        }
    }

    // 2. If student not yet loaded, fetch student
    if (!$student && $studentId > 0) {
        $stStmt = $pdo->prepare("SELECT * FROM students WHERE id = :id LIMIT 1");
        $stStmt->execute([':id' => $studentId]);
        $student = $stStmt->fetch();

        if ($student) {
            // Check if fee record exists for this student and month
            $stmtFeeMonth = $pdo->prepare("
                SELECT * FROM fees 
                WHERE student_id = :sid AND fee_month = :month 
                ORDER BY id DESC 
                LIMIT 1
            ");
            $stmtFeeMonth->execute([':sid' => $studentId, ':month' => $month]);
            $feeRecord = $stmtFeeMonth->fetch();
        }
    }

    // If student not found or no student was specified, show searchable student selector page
    if (!$student) {
        $pageTitle = 'Generate Student Fee Due Slip';
        $activePage = 'fees_list';
        include __DIR__ . '/../includes/header.php';
        ?>
        <div class="card" style="max-width: 780px; margin: 30px auto; padding: 28px; border: 1px solid var(--border-light); box-shadow: var(--shadow-md);">
            <div style="text-align: center; margin-bottom: 24px;">
                <div style="width: 58px; height: 58px; border-radius: 50%; background: #fff7ed; color: #ea580c; display: inline-flex; align-items: center; justify-content: center; font-size: 1.6rem; margin-bottom: 12px; border: 1px solid #ffedd5;">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                </div>
                <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">Generate Student Fee Due Slip</h2>
                <p style="color: var(--text-muted); font-size: 0.88rem; margin-top: 4px;">
                    Search and select any student by name or ID to generate and print their official fee voucher.
                </p>
            </div>

            <form method="GET" action="<?= BASE_URL; ?>/fees/slip.php" id="slipGeneratorForm">
                <div class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label" style="font-weight: 700; color: var(--dark); display: flex; align-items: center; justify-content: space-between;">
                        <span>Select Student <span class="required">*</span></span>
                    </label>
                    <div id="slip_student_selector"></div>
                    <p class="form-hint" style="margin-top: 6px; font-size: 0.8rem; color: var(--text-muted);">
                        Type student name or ID (e.g. 1 or #1) to find student across all classes.
                    </p>
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label class="form-label" for="slip_month" style="font-weight: 700; color: var(--dark);">
                        Billing Month Cycle
                    </label>
                    <input type="month" name="month" id="slip_month" class="form-control" value="<?= e($month); ?>" style="height: 44px; font-weight: 600;">
                </div>

                <div style="display: flex; gap: 12px; justify-content: flex-end;">
                    <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                        <i class="fa-solid fa-arrow-left"></i> Back to Fees
                    </a>
                    <button type="submit" class="btn btn-primary" style="background: linear-gradient(135deg, #ea580c 0%, #c2410c 100%); border-color: #ea580c;">
                        <i class="fa-solid fa-file-invoice-dollar"></i> Generate Fee Slip
                    </button>
                </div>
            </form>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            new SearchableStudentSelector({
                container: '#slip_student_selector',
                inputName: 'student_id',
                inputId: 'student_id',
                placeholder: 'Search student by name or ID...',
                onSelect: function(st) {}
            });

            document.getElementById('slipGeneratorForm').addEventListener('submit', function(e) {
                const sid = document.getElementById('student_id').value;
                if (!sid) {
                    e.preventDefault();
                    alert('Please search and select a student first.');
                }
            });
        });
        </script>
        <?php
        include __DIR__ . '/../includes/footer.php';
        exit;
    }

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    header('Location: ' . BASE_URL . '/fees/index.php');
    exit;
}

// Canonical class info
$studentClass = $student['class'] ?? ($rawClass ?: 'Class 1');
preg_match('/\d+/', $studentClass, $cMatches);
$classNum = $cMatches[0] ?? $studentClass;

// Determine fee amounts
if ($feeRecord) {
    $feeAmount = (float)$feeRecord['fee_amount'];
    $paidAmount = (float)$feeRecord['paid_amount'];
    $dueAmount = (float)$feeRecord['due_amount'];
    $status = $feeRecord['payment_status'];
    $feeId = (int)$feeRecord['id'];
} else {
    // Check previous fee amount for this student
    $lastFeeStmt = $pdo->prepare("SELECT fee_amount FROM fees WHERE student_id = :sid ORDER BY id DESC LIMIT 1");
    $lastFeeStmt->execute([':sid' => $studentId]);
    $prevAmount = (float)$lastFeeStmt->fetchColumn();

    if ($prevAmount <= 0) {
        // Fallback to class standard
        $clsFeeStmt = $pdo->prepare("
            SELECT f.fee_amount FROM fees f 
            JOIN students s ON f.student_id = s.id 
            WHERE s.class = :c AND f.fee_amount > 0 
            ORDER BY f.id DESC LIMIT 1
        ");
        $clsFeeStmt->execute([':c' => $studentClass]);
        $prevAmount = (float)$clsFeeStmt->fetchColumn();
    }

    $feeAmount = ($prevAmount > 0) ? $prevAmount : 2000.00;
    $paidAmount = 0.00;
    $dueAmount = $feeAmount;
    $status = 'Unpaid';
    $feeId = 0;
}

// Format billing cycle
$monthObj = DateTime::createFromFormat('Y-m', $month);
$formattedMonth = $monthObj ? $monthObj->format('F Y') : $month;
$slipDueDate = '10 ' . ($monthObj ? $monthObj->format('M Y') : date('M Y'));

// Slip Code
$slipCode = 'SLIP-' . str_replace('-', '', $month) . '-' . str_pad($studentId, 4, '0', STR_PAD_LEFT);

$pageTitle = 'Fee Due Slip - ' . $student['student_name'] . ' (' . $formattedMonth . ')';
$activePage = 'fees_list';

include __DIR__ . '/../includes/header.php';
?>

<!-- Non-Printable Action Toolbar -->
<div class="card no-print" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.3rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-file-invoice-dollar" style="color: #ea580c;"></i>
                Student Fee Due Slip (Unpaid / Pending)
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.85rem;">
                Official school payment demand voucher for outstanding fee. Ready to print or download as PDF.
            </p>
        </div>

        <div class="action-buttons">
            <button type="button" onclick="window.print()" class="btn btn-primary" style="padding: 9px 20px; font-size: 0.92rem; background: linear-gradient(135deg, #ea580c 0%, #c2410c 100%); border-color: #ea580c;">
                <i class="fa-solid fa-print"></i> Print Fee Slip
            </button>

            <?php if ($feeId > 0 && $dueAmount > 0): ?>
                <a href="<?= BASE_URL; ?>/fees/pay_due.php?fee_id=<?= $feeId; ?>&student_id=<?= $studentId; ?>&class=<?= urlencode($studentClass); ?>" class="btn btn-primary" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); border-color: #0284c7;">
                    <i class="fa-solid fa-hand-holding-dollar"></i> Pay Due Amount
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL; ?>/fees/add.php?student_id=<?= $studentId; ?>&class=<?= urlencode($studentClass); ?>&month=<?= urlencode($month); ?>&fee_amount=<?= $feeAmount; ?>" class="btn btn-primary" style="background: linear-gradient(135deg, #059669 0%, #047857 100%); border-color: #059669;">
                    <i class="fa-solid fa-money-bill-wave"></i> Collect Fee Now
                </a>
            <?php endif; ?>

            <a href="<?= BASE_URL; ?>/fees/slip.php" class="btn btn-secondary" style="border-color: #ea580c; color: #ea580c;">
                <i class="fa-solid fa-user-check"></i> Switch / Find Student
            </a>
            <?php $secParam = !empty($student['section']) ? '&section=' . urlencode($student['section']) : ''; ?>
            <a href="<?= BASE_URL; ?>/fees/class.php?class=<?= urlencode($classNum); ?><?= $secParam; ?>&month=<?= urlencode($month); ?>" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to <?= e($studentClass); ?> <?= !empty($student['section']) ? 'Sec ' . e($student['section']) : ''; ?> Fees
            </a>
            <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-receipt"></i> All Fee Records
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     OFFICIAL SCHOOL FEE SLIP / CHALLAN (Printable)
     ======================================================================== -->
<div class="slip-container">
    <div class="slip-card">
        
        <!-- Header -->
        <div class="slip-header">
            <div class="school-brand">
                <div class="school-logo" style="overflow: hidden; display: flex; align-items: center; justify-content: center;">
                    <?php if (get_school_logo_url() && get_setting('show_logo_slip', '1') === '1'): ?>
                        <img src="<?= e(get_school_logo_url()); ?>" alt="School Logo" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                    <?php else: ?>
                        <i class="fa-solid fa-graduation-cap"></i>
                    <?php endif; ?>
                </div>
                <div class="school-details">
                    <h1 class="school-name"><?= e(get_setting('school_name', 'MADINA PUBLIC SCHOOL')); ?></h1>
                    <p class="school-sub"><?= e(get_setting('school_tagline', 'Excellence in Education')); ?> &bull; Accounts &amp; Fee Collection Department</p>
                    <p class="school-contact"><?= e(get_setting('school_address', 'Main Campus, Education City')); ?> &bull; Ph: <?= e(get_setting('school_phone', '+92 (51) 111-222-333')); ?> &bull; <?= e(get_setting('school_email', 'info@edumanage.edu')); ?></p>
                </div>
            </div>

            <div class="slip-meta">
                <div class="slip-tag">STUDENT FEE CHALLAN SLIP</div>
                <div class="slip-num">Challan No: <strong><?= e($slipCode); ?></strong></div>
                <div class="slip-date">Issue Date: <?= date('d M, Y'); ?></div>
                <div class="slip-due-date">Due Date: <strong><?= e($slipDueDate); ?></strong></div>
            </div>
        </div>

        <!-- Prominent Status Banner (NOT A PAID RECEIPT WARNING) -->
        <div class="slip-status-banner <?= ($status === 'Partial') ? 'banner-partial' : 'banner-unpaid'; ?>">
            <div class="status-indicator">
                <?php if ($status === 'Partial'): ?>
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span>PAYMENT STATUS: PARTIALLY PAID &bull; REMAINING DUE: Rs. <?= number_format($dueAmount, 2); ?></span>
                <?php else: ?>
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span>PAYMENT STATUS: UNPAID &bull; TOTAL DUE: Rs. <?= number_format($dueAmount, 2); ?></span>
                <?php endif; ?>
            </div>
            <div class="month-pill">
                Billing Cycle: <strong><?= e($formattedMonth); ?></strong>
            </div>
        </div>

        <!-- Distinct Legal Notice Strip -->
        <div class="legal-notice">
            <i class="fa-solid fa-info-circle"></i>
            <span><strong>DEMAND VOUCHER NOTICE:</strong> This document is an official Fee Demand Slip / Challan. It is <u>NOT</u> a proof of payment. Retain with authorized cashier stamp after payment.</span>
        </div>

        <!-- Student & Academic Information Box -->
        <div class="student-info-grid">
            <div class="info-row">
                <span class="info-label">Student Name:</span>
                <span class="info-value"><strong><?= e($student['student_name']); ?></strong></span>
            </div>
            <div class="info-row">
                <span class="info-label">Student ID:</span>
                <span class="info-value"><strong>#<?= e($studentId); ?></strong></span>
            </div>
            <div class="info-row">
                <span class="info-label">Class & Section:</span>
                <span class="info-value"><strong><?= e($student['class']); ?> — Section <?= e($student['section'] ?? 'A'); ?></strong></span>
            </div>
            <div class="info-row">
                <span class="info-label">Father / Guardian:</span>
                <span class="info-value"><?= e($student['father_name'] ?: 'N/A'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Roll Number:</span>
                <span class="info-value"><strong><?= e($student['roll_number']); ?></strong></span>
            </div>
            <div class="info-row">
                <span class="info-label">Contact Phone:</span>
                <span class="info-value"><?= e($student['phone'] ?: 'N/A'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Payment Due Date:</span>
                <span class="info-value" style="color: #b91c1c; font-weight: 700;"><?= e($slipDueDate); ?></span>
            </div>
        </div>

        <!-- Fee Particulars Table -->
        <table class="slip-table">
            <thead>
                <tr>
                    <th style="width: 8%;">Sr#</th>
                    <th style="width: 52%;">Fee Description</th>
                    <th style="width: 40%; text-align: right;">Amount (PKR)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>1</td>
                    <td>
                        <strong>Monthly Tuition Fee (<?= e($formattedMonth); ?>)</strong>
                        <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">
                            Academic Term &bull; Grade: <?= e($student['class']); ?>, Section: <?= e($student['section'] ?? 'A'); ?>
                        </div>
                    </td>
                    <td style="text-align: right; font-weight: 600;">
                        Rs. <?= number_format($feeAmount, 2); ?>
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="tfoot-row">
                    <td colspan="2" style="text-align: right; font-weight: 700;">Total Invoiced Fee:</td>
                    <td style="text-align: right; font-weight: 700;">Rs. <?= number_format($feeAmount, 2); ?></td>
                </tr>
                <tr class="tfoot-row highlight-paid">
                    <td colspan="2" style="text-align: right; font-weight: 700; color: #047857;">Amount Paid So Far:</td>
                    <td style="text-align: right; font-weight: 800; color: #047857; font-size: 1.02rem;">Rs. <?= number_format($paidAmount, 2); ?></td>
                </tr>
                <tr class="tfoot-row highlight-due">
                    <td colspan="2" style="text-align: right; font-weight: 800; color: #b91c1c; font-size: 1.05rem;">
                        NET OUTSTANDING DUE AMOUNT:
                    </td>
                    <td style="text-align: right; font-weight: 900; color: #b91c1c; font-size: 1.25rem;">
                        Rs. <?= number_format($dueAmount, 2); ?>
                    </td>
                </tr>
            </tfoot>
        </table>

        <!-- Payment Instructions & Banking Terms -->
        <div class="instructions-box">
            <h4 style="margin: 0 0 6px 0; font-size: 0.85rem; font-weight: 800; color: #0f172a; text-transform: uppercase;">
                <i class="fa-solid fa-credit-card" style="margin-right: 5px; color: #ea580c;"></i>
                Payment Instructions & Deadlines:
            </h4>
            <ol style="margin: 0; padding-left: 18px; font-size: 0.8rem; color: #334155; line-height: 1.45;">
                <li>Fee must be paid at the School Accounts Counter or authorized bank before <strong><?= e($slipDueDate); ?></strong>.</li>
                <li>A late payment surcharge of <strong>Rs. 100.00</strong> will be applied after the due date.</li>
                <li>Please bring this voucher to the fee counter when submitting payment. Demand an official stamped receipt.</li>
            </ol>
        </div>

        <!-- Footer Signatures -->
        <div class="slip-footer">
            <div class="sig-box">
                <div class="sig-line"></div>
                <div class="sig-label">Parent / Guardian Signature</div>
            </div>

            <div class="sig-box">
                <div class="school-seal">
                    <i class="fa-solid fa-stamp"></i>
                    <span>SCHOOL STAMP</span>
                </div>
                <div class="sig-line"></div>
                <div class="sig-label">Accounts Officer / Cashier</div>
            </div>
        </div>

    </div>
</div>

<style>
/* Slip Container Styles */
.slip-container {
    max-width: 820px;
    margin: 0 auto 30px;
}

.slip-card {
    background: #ffffff;
    border: 2px solid #b45309;
    border-radius: 8px;
    padding: 30px 34px;
    box-shadow: var(--shadow-md);
    font-family: sans-serif;
    color: #1e293b;
    position: relative;
}

/* Header */
.slip-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    border-bottom: 2px solid #0f172a;
    padding-bottom: 16px;
    margin-bottom: 14px;
    gap: 16px;
}

.school-brand {
    display: flex;
    align-items: center;
    gap: 14px;
}

.school-logo {
    width: 52px;
    height: 52px;
    background: #0f172a;
    color: #ffffff;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.7rem;
    flex-shrink: 0;
}

.school-name {
    font-size: 1.25rem;
    font-weight: 800;
    color: #0f172a;
    margin: 0;
    letter-spacing: 0.02em;
}

.school-sub {
    font-size: 0.78rem;
    font-weight: 600;
    color: #c2410c;
    margin: 2px 0 0 0;
}

.school-contact {
    font-size: 0.72rem;
    color: #64748b;
    margin: 3px 0 0 0;
}

.slip-meta {
    text-align: right;
}

.slip-tag {
    background: #ea580c;
    color: #ffffff;
    font-size: 0.75rem;
    font-weight: 700;
    padding: 4px 12px;
    border-radius: 4px;
    display: inline-block;
    letter-spacing: 0.05em;
    margin-bottom: 6px;
}

.slip-num {
    font-size: 0.85rem;
    color: #1e293b;
}

.slip-date {
    font-size: 0.78rem;
    color: #64748b;
    margin-top: 2px;
}

.slip-due-date {
    font-size: 0.8rem;
    color: #b91c1c;
    margin-top: 3px;
}

/* Status Banner */
.slip-status-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 16px;
    border-radius: 6px;
    font-size: 0.88rem;
    font-weight: 700;
    margin-bottom: 12px;
}

.banner-unpaid {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
}

.banner-partial {
    background: #fffbeb;
    border: 1px solid #fde68a;
    color: #92400e;
}

.month-pill {
    background: #ffffff;
    padding: 3px 10px;
    border-radius: 4px;
    border: 1px solid rgba(0, 0, 0, 0.1);
    font-size: 0.8rem;
}

/* Legal Notice */
.legal-notice {
    background: #fff7ed;
    border: 1px dashed #fdba74;
    border-radius: 6px;
    padding: 8px 14px;
    font-size: 0.78rem;
    color: #9a3412;
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 16px;
}

/* Student Info Grid */
.student-info-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 8px 24px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    padding: 14px 18px;
    margin-bottom: 18px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    font-size: 0.85rem;
    padding: 3px 0;
    border-bottom: 1px dashed #e2e8f0;
}

.info-label {
    color: #64748b;
    font-weight: 500;
}

.info-value {
    color: #0f172a;
    text-align: right;
}

/* Table */
.slip-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 18px;
    font-size: 0.88rem;
}

.slip-table th {
    background: #0f172a;
    color: #ffffff;
    padding: 10px 14px;
    text-align: left;
    font-size: 0.82rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.slip-table td {
    padding: 12px 14px;
    border-bottom: 1px solid #e2e8f0;
}

.tfoot-row td {
    padding: 10px 14px;
    border-bottom: 1px solid #e2e8f0;
}

.highlight-paid td {
    background: #f0fdf4;
}

.highlight-due td {
    background: #fef2f2;
    border-top: 2px solid #b91c1c;
    border-bottom: 2px solid #b91c1c;
}

/* Instructions Box */
.instructions-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    padding: 12px 16px;
    margin-bottom: 24px;
}

/* Footer Signatures */
.slip-footer {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-top: 32px;
    padding-top: 16px;
}

.sig-box {
    width: 220px;
    text-align: center;
    position: relative;
}

.sig-line {
    border-top: 1px solid #0f172a;
    margin-bottom: 6px;
}

.sig-label {
    font-size: 0.8rem;
    font-weight: 600;
    color: #475569;
}

.school-seal {
    width: 80px;
    height: 80px;
    border: 1px dashed #cbd5e1;
    border-radius: 50%;
    margin: 0 auto 10px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    color: #94a3b8;
    font-size: 0.65rem;
    font-weight: 700;
}

.school-seal i {
    font-size: 1.2rem;
    margin-bottom: 2px;
}

/* Print Styles */
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .sidebar,
    .dashboard-header,
    .no-print,
    .sidebar-overlay,
    .flash-alert,
    footer,
    .app-footer {
        display: none !important;
    }

    .main-wrapper,
    .main-content {
        margin: 0 !important;
        padding: 0 !important;
        max-width: 100% !important;
        width: 100% !important;
    }

    .slip-container {
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .slip-card {
        border: 2px solid #000000 !important;
        box-shadow: none !important;
        padding: 20px 24px !important;
        page-break-inside: avoid;
    }

    .slip-header,
    .slip-table th {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
