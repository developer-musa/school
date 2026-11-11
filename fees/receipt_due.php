<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$paymentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($paymentId <= 0) {
    set_flash('danger', 'Invalid Due Payment ID specified.');
    header('Location: ' . BASE_URL . '/fees/index.php');
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT 
            fp.*,
            f.fee_month,
            f.fee_amount as current_total_fee,
            f.paid_amount as total_cumulative_paid,
            f.due_amount as current_due_after,
            f.payment_status,
            s.student_name, 
            s.father_name, 
            s.class, 
            s.section, 
            s.roll_number, 
            s.phone, 
            s.address, 
            s.student_photo
        FROM fee_payments fp
        JOIN fees f ON fp.fee_id = f.id
        JOIN students s ON fp.student_id = s.id
        WHERE fp.id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $paymentId]);
    $receipt = $stmt->fetch();

    if (!$receipt) {
        set_flash('danger', 'Due payment receipt record was not found.');
        header('Location: ' . BASE_URL . '/fees/index.php');
        exit;
    }
} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    header('Location: ' . BASE_URL . '/fees/index.php');
    exit;
}

$pageTitle = 'Due Payment Receipt #' . str_pad($receipt['id'], 5, '0', STR_PAD_LEFT);
$activePage = 'fees_pay_due';

// Format Month Name (e.g. September 2026)
$monthDate = DateTime::createFromFormat('Y-m', $receipt['fee_month']);
$formattedMonth = $monthDate ? $monthDate->format('F Y') : $receipt['fee_month'];

// Generate clean receipt voucher code
$receiptNo = 'DUE-' . str_replace('-', '', $receipt['fee_month']) . '-' . str_pad($receipt['id'], 4, '0', STR_PAD_LEFT);

include __DIR__ . '/../includes/header.php';
?>

<!-- Non-Printable Action Toolbar -->
<div class="card no-print" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.3rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-receipt" style="color: var(--primary);"></i>
                Due Payment Receipt Voucher
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.85rem;">
                Official receipt generated for fee due payment installment. Click Print to print or save as PDF.
            </p>
        </div>

        <div class="action-buttons">
            <button type="button" onclick="window.print()" class="btn btn-primary" style="padding: 9px 20px; font-size: 0.92rem;">
                <i class="fa-solid fa-print"></i> Print Receipt
            </button>
            <?php
            preg_match('/\d+/', $receipt['class'], $rcMatches);
            $rcNum = $rcMatches[0] ?? $receipt['class'];
            $secParam = !empty($receipt['section']) ? '&section=' . urlencode($receipt['section']) : '';
            ?>
            <a href="<?= BASE_URL; ?>/fees/class.php?class=<?= urlencode($rcNum); ?><?= $secParam; ?>" class="btn btn-secondary" style="font-weight: 600;">
                <i class="fa-solid fa-arrow-left"></i> Back to <?= e($receipt['class']); ?> <?= !empty($receipt['section']) ? 'Sec ' . e($receipt['section']) : ''; ?> Fees
            </a>
            <a href="<?= BASE_URL; ?>/fees/pay_due.php?class=<?= urlencode($receipt['class']); ?>&student_id=<?= $receipt['student_id']; ?>" class="btn btn-secondary">
                <i class="fa-solid fa-hand-holding-dollar"></i> Pay Another Due
            </a>
            <a href="<?= BASE_URL; ?>/fees/dues.php" class="btn btn-secondary">
                <i class="fa-solid fa-list-check"></i> Due Payments List
            </a>
            <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Fee Records
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     OFFICIAL DUE PAYMENT RECEIPT (Printable & PDF-Ready)
     ======================================================================== -->
<div class="receipt-container">
    <div class="receipt-card">
        
        <!-- Receipt Header -->
        <div class="receipt-header">
            <div class="school-brand">
                <div class="school-logo">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                <div class="school-details">
                    <h1 class="school-name">MADINA PUBLIC SCHOOL</h1>
                    <p class="school-sub">Excellence in Education & Character Development</p>
                    <p class="school-contact">Main Campus, Education City &bull; Ph: +92 (51) 111-222-333 &bull; info@edumanage.edu</p>
                </div>
            </div>

            <div class="receipt-meta">
                <div class="receipt-tag" style="background: #0284c7;">DUE PAYMENT RECEIPT</div>
                <div class="receipt-num">Receipt No: <strong><?= e($receiptNo); ?></strong></div>
                <div class="receipt-date">Payment Date: <?= date('d M, Y', strtotime($receipt['payment_date'])); ?></div>
            </div>
        </div>

        <!-- Receipt Status Ribbon -->
        <?php
            $isFullyCleared = ((float)$receipt['remaining_due'] <= 0);
            $statusClass = $isFullyCleared ? 'status-paid' : 'status-partial';
        ?>
        <div class="status-banner <?= $statusClass; ?>">
            <div class="status-indicator">
                <?php if ($isFullyCleared): ?>
                    <i class="fa-solid fa-circle-check"></i> BALANCE STATUS: FULLY CLEARED (ZERO DUE)
                <?php else: ?>
                    <i class="fa-solid fa-circle-half-stroke"></i> BALANCE STATUS: PARTIALLY SETTLED (REMAINING DUE: Rs. <?= number_format($receipt['remaining_due'], 2); ?>)
                <?php endif; ?>
            </div>
            <div class="month-pill">
                Fee Month: <strong><?= e($formattedMonth); ?></strong>
            </div>
        </div>

        <!-- Student & Academic Information Box -->
        <div class="student-info-grid">
            <div class="info-row">
                <span class="info-label">Student Name:</span>
                <span class="info-value"><strong><?= e($receipt['student_name']); ?></strong></span>
            </div>
            <div class="info-row">
                <span class="info-label">Student ID:</span>
                <span class="info-value"><strong>#<?= e($receipt['student_id']); ?></strong></span>
            </div>
            <div class="info-row">
                <span class="info-label">Class & Section:</span>
                <span class="info-value"><strong><?= e($receipt['class']); ?> — Section <?= e($receipt['section']); ?></strong></span>
            </div>
            <div class="info-row">
                <span class="info-label">Father / Guardian:</span>
                <span class="info-value"><?= e($receipt['father_name'] ?: 'N/A'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Roll Number:</span>
                <span class="info-value"><strong><?= e($receipt['roll_number']); ?></strong></span>
            </div>
            <div class="info-row">
                <span class="info-label">Contact Phone:</span>
                <span class="info-value"><?= e($receipt['phone'] ?: 'N/A'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Payment Date:</span>
                <span class="info-value"><?= date('F j, Y', strtotime($receipt['payment_date'])); ?></span>
            </div>
        </div>

        <!-- Fee Due Particulars Table -->
        <table class="receipt-table">
            <thead>
                <tr>
                    <th style="width: 8%;">Sr#</th>
                    <th style="width: 52%;">Transaction Description</th>
                    <th style="width: 40%; text-align: right;">Amount (PKR)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>1</td>
                    <td>
                        <strong>Monthly Tuition Fee (<?= e($formattedMonth); ?>)</strong>
                        <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">
                            Original Invoiced Fee for Class <?= e($receipt['class']); ?>, Section <?= e($receipt['section']); ?>
                        </div>
                    </td>
                    <td style="text-align: right; font-weight: 600;">
                        Rs. <?= number_format($receipt['original_fee'], 2); ?>
                    </td>
                </tr>
                <tr>
                    <td>2</td>
                    <td>
                        <strong>Previous Outstanding Due Balance</strong>
                        <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">
                            Due amount pending prior to this transaction (Previously Paid: Rs. <?= number_format($receipt['previous_paid'], 2); ?>)
                        </div>
                    </td>
                    <td style="text-align: right; font-weight: 600; color: #b91c1c;">
                        Rs. <?= number_format($receipt['previous_due'], 2); ?>
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="tfoot-row highlight-paid">
                    <td colspan="2" style="text-align: right; font-weight: 700; color: #047857; font-size: 0.95rem;">
                        <i class="fa-solid fa-arrow-down-to-bracket"></i> Due Payment Received (This Receipt):
                    </td>
                    <td style="text-align: right; font-weight: 800; color: #047857; font-size: 1.15rem;">
                        Rs. <?= number_format($receipt['amount_paid'], 2); ?>
                    </td>
                </tr>
                <tr class="tfoot-row highlight-due">
                    <td colspan="2" style="text-align: right; font-weight: 700; color: <?= $isFullyCleared ? '#047857' : '#b91c1c'; ?>;">
                        Remaining Due Amount (After Payment):
                    </td>
                    <td style="text-align: right; font-weight: 800; color: <?= $isFullyCleared ? '#047857' : '#b91c1c'; ?>; font-size: 1.05rem;">
                        Rs. <?= number_format($receipt['remaining_due'], 2); ?>
                    </td>
                </tr>
                <tr class="tfoot-row">
                    <td colspan="2" style="text-align: right; font-weight: 600; color: #64748b; font-size: 0.85rem;">
                        Total Cumulative Paid to Date:
                    </td>
                    <td style="text-align: right; font-weight: 700; color: #0f172a; font-size: 0.92rem;">
                        Rs. <?= number_format($receipt['previous_paid'] + $receipt['amount_paid'], 2); ?>
                    </td>
                </tr>
            </tfoot>
        </table>

        <!-- Remarks (If any) -->
        <?php if (!empty($receipt['remarks'])): ?>
            <div class="receipt-remarks">
                <strong>Remarks / Transaction Notes:</strong>
                <p><?= nl2br(e($receipt['remarks'])); ?></p>
            </div>
        <?php endif; ?>

        <!-- Footer Signatures & Terms -->
        <div class="receipt-footer">
            <div class="footer-note">
                <p><strong>Important Note:</strong></p>
                <ol>
                    <li>This receipt confirms official receipt of the student's fee due payment installment.</li>
                    <li>Fees once deposited are strictly non-refundable and non-transferable.</li>
                    <li>Please preserve this receipt voucher for official reference and record keeping.</li>
                </ol>
            </div>

            <div class="signatures-wrapper">
                <div class="signature-box">
                    <div class="sig-line"></div>
                    <div class="sig-title">Cashier / Accounts Officer</div>
                </div>

                <div class="signature-box">
                    <div class="school-seal">
                        <i class="fa-solid fa-stamp"></i>
                        <span>OFFICIAL SEAL</span>
                    </div>
                    <div class="sig-line"></div>
                    <div class="sig-title">Principal / Authorized Signatory</div>
                </div>
            </div>
        </div>

    </div>
</div>

<style>
/* Receipt Container Styles */
.receipt-container {
    max-width: 820px;
    margin: 0 auto 30px;
}

.receipt-card {
    background: #ffffff;
    border: 2px solid #0f172a;
    border-radius: 8px;
    padding: 32px 36px;
    box-shadow: var(--shadow-md);
    font-family: sans-serif;
    color: #1e293b;
}

/* Header */
.receipt-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    border-bottom: 2px solid #0f172a;
    padding-bottom: 18px;
    margin-bottom: 16px;
    gap: 16px;
}

.school-brand {
    display: flex;
    align-items: center;
    gap: 14px;
}

.school-logo {
    width: 54px;
    height: 54px;
    background: #0f172a;
    color: #ffffff;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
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
    font-size: 0.8rem;
    font-weight: 600;
    color: #4f46e5;
    margin: 2px 0 0 0;
}

.school-contact {
    font-size: 0.72rem;
    color: #64748b;
    margin: 3px 0 0 0;
}

.receipt-meta {
    text-align: right;
}

.receipt-tag {
    background: #0284c7;
    color: #ffffff;
    font-size: 0.75rem;
    font-weight: 700;
    padding: 4px 12px;
    border-radius: 4px;
    display: inline-block;
    letter-spacing: 0.05em;
    margin-bottom: 6px;
}

.receipt-num {
    font-size: 0.85rem;
    color: #1e293b;
}

.receipt-date {
    font-size: 0.78rem;
    color: #64748b;
    margin-top: 2px;
}

/* Status Banner */
.status-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 16px;
    border-radius: 6px;
    font-size: 0.85rem;
    font-weight: 700;
    margin-bottom: 18px;
}

.status-paid {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #065f46;
}

.status-partial {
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

/* Student Info Grid */
.student-info-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px 24px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    padding: 14px 18px;
    margin-bottom: 20px;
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

/* Receipt Table */
.receipt-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;
    font-size: 0.88rem;
}

.receipt-table th {
    background: #0f172a;
    color: #ffffff;
    padding: 10px 14px;
    text-align: left;
    font-size: 0.82rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.receipt-table td {
    padding: 12px 14px;
    border-bottom: 1px solid #e2e8f0;
}

.tfoot-row td {
    padding: 8px 14px;
    border-bottom: 1px solid #cbd5e1;
}

.highlight-paid td {
    background: #f0fdf4;
}

.highlight-due td {
    background: #fef2f2;
}

/* Remarks */
.receipt-remarks {
    background: #fffbeb;
    border: 1px solid #fef3c7;
    border-radius: 6px;
    padding: 10px 14px;
    margin-bottom: 22px;
    font-size: 0.82rem;
}

.receipt-remarks p {
    margin: 4px 0 0 0;
    color: #78350f;
}

/* Footer & Signatures */
.receipt-footer {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 24px;
    margin-top: 24px;
    padding-top: 18px;
    border-top: 1px solid #cbd5e1;
}

.footer-note {
    flex: 1;
    font-size: 0.72rem;
    color: #64748b;
    line-height: 1.4;
}

.footer-note ol {
    margin: 4px 0 0 16px;
    padding: 0;
}

.signatures-wrapper {
    display: flex;
    gap: 32px;
    text-align: center;
}

.signature-box {
    width: 150px;
}

.sig-line {
    border-bottom: 1px solid #0f172a;
    margin-bottom: 6px;
    height: 40px;
}

.sig-title {
    font-size: 0.75rem;
    font-weight: 700;
    color: #0f172a;
    text-transform: uppercase;
}

.school-seal {
    font-size: 0.65rem;
    color: #94a3b8;
    margin-bottom: 2px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
}

/* ==========================================================================
   PRINT STYLES (@media print)
   ========================================================================== */
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
        font-family: sans-serif !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .app-wrapper, .main-wrapper, .content-body {
        margin: 0 !important;
        padding: 0 !important;
        display: block !important;
        background: #ffffff !important;
    }

    .sidebar, .topbar, .no-print, .action-buttons, footer, .alert {
        display: none !important;
    }

    .receipt-container {
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .receipt-card {
        border: 2px solid #000000 !important;
        box-shadow: none !important;
        padding: 20px 24px !important;
        margin: 0 !important;
        border-radius: 0 !important;
    }

    .school-logo {
        background: #000000 !important;
        color: #ffffff !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .receipt-tag {
        background: #000000 !important;
        color: #ffffff !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .status-banner {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .receipt-table th {
        background: #000000 !important;
        color: #ffffff !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .highlight-paid td, .highlight-due td {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
