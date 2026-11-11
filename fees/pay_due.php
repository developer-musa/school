<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Pay Due Amount';
$activePage = 'fees_pay_due';

// Standard 12 Classes
$classesList = [
    'Class 1', 'Class 2', 'Class 3', 'Class 4',
    'Class 5', 'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'Class 11', 'Class 12'
];

// Pre-selected parameters if passed via URL
$preSelectedFeeId = isset($_GET['fee_id']) ? (int)$_GET['fee_id'] : 0;
$preSelectedStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$preSelectedClass = trim($_GET['class'] ?? '');

if ($preSelectedClass !== '' && is_numeric($preSelectedClass)) {
    $preSelectedClass = 'Class ' . $preSelectedClass;
}

// If fee_id is given, load student and class details
if ($preSelectedFeeId > 0) {
    try {
        $stmtLookup = $pdo->prepare("
            SELECT f.id as fee_id, f.student_id, s.class 
            FROM fees f 
            JOIN students s ON f.student_id = s.id 
            WHERE f.id = :fee_id 
            LIMIT 1
        ");
        $stmtLookup->execute([':fee_id' => $preSelectedFeeId]);
        $rowLookup = $stmtLookup->fetch();
        if ($rowLookup) {
            $preSelectedStudentId = (int)$rowLookup['student_id'];
            $preSelectedClass = $rowLookup['class'];
        }
    } catch (PDOException $e) {}
} elseif ($preSelectedStudentId > 0 && $preSelectedClass === '') {
    try {
        $stClassStmt = $pdo->prepare("SELECT class FROM students WHERE id = :id LIMIT 1");
        $stClassStmt->execute([':id' => $preSelectedStudentId]);
        $stRow = $stClassStmt->fetch();
        if ($stRow) {
            $preSelectedClass = $stRow['class'];
        }
    } catch (PDOException $e) {}
}

$errors = [];
$formData = [
    'class'          => $preSelectedClass,
    'student_id'     => $preSelectedStudentId > 0 ? $preSelectedStudentId : '',
    'fee_id'         => $preSelectedFeeId > 0 ? $preSelectedFeeId : '',
    'due_payment'    => '',
    'payment_date'   => date('Y-m-d'),
    'remarks'        => '',
];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['class']        = trim($_POST['class'] ?? '');
    $formData['student_id']   = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
    $formData['fee_id']       = isset($_POST['fee_id']) ? (int)$_POST['fee_id'] : 0;
    $formData['due_payment']  = trim($_POST['due_payment'] ?? '');
    $formData['payment_date'] = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $formData['remarks']      = trim($_POST['remarks'] ?? '');

    // 1. Validations
    if (empty($formData['class'])) {
        $errors[] = 'Please select a Class first.';
    }

    if (empty($formData['student_id'])) {
        $errors[] = 'Please select a Student.';
    }

    if (empty($formData['fee_id'])) {
        $errors[] = 'Please select the Fee Record / Month with outstanding due amount.';
    }

    if ($formData['due_payment'] === '' || !is_numeric($formData['due_payment'])) {
        $errors[] = 'Due Payment Amount is required and must be a valid number.';
    } elseif (floatval($formData['due_payment']) <= 0) {
        $errors[] = 'Due Payment Amount must be greater than 0.';
    }

    if (empty($formData['payment_date'])) {
        $errors[] = 'Payment Date is required.';
    }

    // 2. Fetch and Verify Fee Record
    $feeRecord = null;
    $studentRecord = null;

    if (empty($errors)) {
        try {
            $feeCheckStmt = $pdo->prepare("
                SELECT 
                    f.*, 
                    s.student_name, 
                    s.father_name, 
                    s.class, 
                    s.section, 
                    s.roll_number 
                FROM fees f 
                JOIN students s ON f.student_id = s.id 
                WHERE f.id = :fee_id AND f.student_id = :student_id 
                LIMIT 1
            ");
            $feeCheckStmt->execute([
                ':fee_id'     => $formData['fee_id'],
                ':student_id' => $formData['student_id'],
            ]);
            $feeRecord = $feeCheckStmt->fetch();

            if (!$feeRecord) {
                $errors[] = 'The selected fee record was not found for this student.';
            } else {
                $currentDue = (float)$feeRecord['due_amount'];
                $duePayment = (float)$formData['due_payment'];

                if ($currentDue <= 0) {
                    $errors[] = 'This fee record does not have any outstanding due amount (Already Paid).';
                } elseif ($duePayment > $currentDue) {
                    $errors[] = "Due Payment Amount (Rs. " . number_format($duePayment, 2) . ") cannot be greater than the Current Due Amount (Rs. " . number_format($currentDue, 2) . ").";
                }
            }
        } catch (PDOException $e) {
            $errors[] = 'Database verification error: ' . $e->getMessage();
        }
    }

    // 3. Process Due Payment & Record History
    if (empty($errors) && $feeRecord) {
        $originalFee = (float)$feeRecord['fee_amount'];
        $previousPaid = (float)$feeRecord['paid_amount'];
        $previousDue = (float)$feeRecord['due_amount'];
        $duePayment = round((float)$formData['due_payment'], 2);

        $remainingDue = max(0, round($previousDue - $duePayment, 2));
        $newPaidTotal = round($previousPaid + $duePayment, 2);

        // Update Payment Status
        $newStatus = ($remainingDue <= 0) ? 'Paid' : 'Partial';

        try {
            // Begin Transaction for Data Integrity
            $pdo->beginTransaction();

            // Insert Immutable History Log into fee_payments
            $logStmt = $pdo->prepare("
                INSERT INTO fee_payments (
                    fee_id, student_id, payment_type, original_fee, previous_paid, 
                    previous_due, amount_paid, remaining_due, payment_date, remarks
                ) VALUES (
                    :fee_id, :student_id, 'Due Payment', :original_fee, :previous_paid, 
                    :previous_due, :amount_paid, :remaining_due, :payment_date, :remarks
                )
            ");
            $logStmt->execute([
                ':fee_id'        => $feeRecord['id'],
                ':student_id'    => $feeRecord['student_id'],
                ':original_fee'  => $originalFee,
                ':previous_paid' => $previousPaid,
                ':previous_due'  => $previousDue,
                ':amount_paid'   => $duePayment,
                ':remaining_due' => $remainingDue,
                ':payment_date'  => $formData['payment_date'],
                ':remarks'       => !empty($formData['remarks']) ? $formData['remarks'] : 'Due payment collected',
            ]);

            $paymentHistoryId = (int)$pdo->lastInsertId();

            // Update Master Fees Record
            $updateFeeStmt = $pdo->prepare("
                UPDATE fees 
                SET paid_amount = :paid_amount,
                    due_amount = :due_amount,
                    payment_status = :payment_status,
                    payment_date = :payment_date
                WHERE id = :id
            ");
            $updateFeeStmt->execute([
                ':paid_amount'    => $newPaidTotal,
                ':due_amount'     => $remainingDue,
                ':payment_status' => $newStatus,
                ':payment_date'   => $formData['payment_date'],
                ':id'             => $feeRecord['id']
            ]);

            $pdo->commit();

            // Format Month Name for Notification
            $mObj = DateTime::createFromFormat('Y-m', $feeRecord['fee_month']);
            $mFormatted = $mObj ? $mObj->format('F Y') : $feeRecord['fee_month'];

            set_flash('success', "Due payment of <strong>Rs. " . number_format($duePayment, 2) . "</strong> for <strong>" . e($feeRecord['student_name']) . "</strong> ({$mFormatted}) recorded successfully! Remaining Due: <strong>Rs. " . number_format($remainingDue, 2) . "</strong>.");

            // Redirect to Due Payment Receipt
            header("Location: " . BASE_URL . "/fees/receipt_due.php?id=" . $paymentHistoryId . "&new=1");
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Failed to process due payment: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-hand-holding-dollar"></i>
            <span>Pay Due Amount</span>
        </div>
        <div class="action-buttons">
            <?php if (!empty($formData['class'])): ?>
                <?php
                preg_match('/\d+/', $formData['class'], $pdClsMatches);
                $pdClsNum = $pdClsMatches[0] ?? $formData['class'];
                ?>
                <a href="<?= BASE_URL; ?>/fees/class.php?class=<?= urlencode($pdClsNum); ?>" class="btn btn-secondary" style="font-weight: 600;">
                    <i class="fa-solid fa-arrow-left"></i> Back to <?= e($formData['class']); ?> Fees
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL; ?>/fees/dues.php" class="btn btn-secondary">
                <i class="fa-solid fa-list-check"></i> View Due Students List
            </a>
            <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-layer-group"></i> All Classes
            </a>
        </div>
    </div>

    <!-- Error Messages Display -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert">
            <i class="fa-solid fa-circle-exclamation alert-icon"></i>
            <div class="alert-text">
                <strong>Please resolve the following issues:</strong>
                <ul style="margin-top: 6px; padding-left: 20px;">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= BASE_URL; ?>/fees/pay_due.php" id="payDueForm" novalidate>
        
        <!-- ========================================================================
             STEP 1 & 2: CLASS & STUDENT SELECTION
             ======================================================================== -->
        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light); display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-user-graduate" style="color: var(--primary);"></i>
            <span>1. Select Class & Student</span>
        </h3>

        <div class="form-grid" style="margin-bottom: 20px;">
            <!-- Select Class (Required First) -->
            <div class="form-group">
                <label class="form-label" for="class_select">Step 1: Select Class <span class="required">*</span></label>
                <select name="class" id="class_select" class="form-control" required style="font-size: 0.95rem; font-weight: 600; height: 44px;">
                    <option value="">-- Choose Class First --</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($formData['class'] === $c) ? 'selected' : ''; ?>>
                            <?= e($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">
                    Class must be selected first to load students.
                </p>
            </div>

            <!-- Select Student (Searchable Student Selector) -->
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label" style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 5px;">
                    <span>Step 2: Select Student <span class="required">*</span></span>
                    <span id="studentCountBadge" class="badge badge-info" style="display: none; font-size: 0.75rem;"></span>
                </label>

                <!-- Modern Searchable Student Selector Component Container -->
                <div id="student_selector_wrapper"></div>

                <p id="studentHint" class="form-hint" style="margin-top: 6px; font-size: 0.8rem; color: var(--text-muted);">
                    Enter student name or Student ID (e.g. Musa or 1) and click Search to select student.
                </p>
            </div>
        </div>

        <!-- ========================================================================
             STEP 3: OUTSTANDING FEE DETAILS CARD (AUTOMATICALLY DISPLAYED)
             ======================================================================== -->
        <div id="dueDetailsCard" style="display: none; margin-bottom: 26px;">
            <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin: 24px 0 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light); display: flex; align-items: center; justify-content: space-between;">
                <span style="display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-file-invoice-dollar" style="color: var(--danger);"></i>
                    <span>2. Outstanding Fee Summary</span>
                </span>
                <span id="totalDueBadge" class="badge badge-danger" style="font-size: 0.88rem; padding: 6px 14px;"></span>
            </h3>

            <!-- Student Profile & Active Outstanding Fee Meta -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-bottom: 16px;">
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 12px 16px;">
                    <div style="font-size: 0.74rem; color: var(--text-muted); text-transform: uppercase; font-weight: 700;">Student Name</div>
                    <div id="dispStudentName" style="font-size: 1.05rem; font-weight: 800; color: var(--dark); margin-top: 2px;">-</div>
                    <div id="dispFatherName" style="font-size: 0.8rem; color: var(--text-muted); margin-top: 1px;">-</div>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 12px 16px;">
                    <div style="font-size: 0.74rem; color: var(--text-muted); text-transform: uppercase; font-weight: 700;">Class & Section</div>
                    <div id="dispClassSec" style="font-size: 1.02rem; font-weight: 800; color: var(--primary); margin-top: 2px;">-</div>
                    <div id="dispRollNo" style="font-size: 0.82rem; color: var(--dark); font-weight: 600; margin-top: 1px;">-</div>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 12px 16px;">
                    <div style="font-size: 0.74rem; color: var(--text-muted); text-transform: uppercase; font-weight: 700;">Fee Month</div>
                    <div id="dispFeeMonth" style="font-size: 1.02rem; font-weight: 800; color: var(--dark); margin-top: 2px;">-</div>
                    <div id="dispFeeMonthCode" style="font-size: 0.78rem; color: var(--text-muted);"></div>
                </div>

                <div style="background: #fff1f2; border: 1px solid #fecdd3; border-radius: var(--radius-md); padding: 12px 16px;">
                    <div style="font-size: 0.74rem; color: #9f1239; text-transform: uppercase; font-weight: 700;">Current Due Amount</div>
                    <div id="dispCurrentDue" style="font-size: 1.25rem; font-weight: 800; color: #b91c1c; margin-top: 2px;">Rs. 0.00</div>
                    <div style="font-size: 0.76rem; color: #9f1239;">Pending Balance</div>
                </div>
            </div>

            <!-- Detailed Breakdown Cards (Original Fee, Paid, Current Due) -->
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; background: #f1f5f9; padding: 14px; border-radius: var(--radius-md); border: 1px solid #cbd5e1; margin-bottom: 20px;">
                <div style="text-align: center; background: #ffffff; padding: 10px; border-radius: var(--radius-sm); border: 1px solid #e2e8f0;">
                    <span style="font-size: 0.76rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600; display: block;">Original Fee Amount</span>
                    <strong id="dispOriginalFee" style="font-size: 1.1rem; color: var(--dark);">Rs. 0.00</strong>
                </div>
                <div style="text-align: center; background: #ffffff; padding: 10px; border-radius: var(--radius-sm); border: 1px solid #e2e8f0;">
                    <span style="font-size: 0.76rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600; display: block;">Already Paid</span>
                    <strong id="dispAlreadyPaid" style="font-size: 1.1rem; color: var(--success);">Rs. 0.00</strong>
                </div>
                <div style="text-align: center; background: #ffffff; padding: 10px; border-radius: var(--radius-sm); border: 1px solid #e2e8f0;">
                    <span style="font-size: 0.76rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600; display: block;">Current Due</span>
                    <strong id="dispCurrentDueBox" style="font-size: 1.1rem; color: var(--danger);">Rs. 0.00</strong>
                </div>
            </div>

            <!-- If student has multiple due months, show selector -->
            <div id="multiMonthWrapper" style="display: none; margin-bottom: 20px;">
                <label class="form-label" for="fee_id_select" style="font-weight: 700; color: var(--dark);">
                    Select Fee Invoice Month to Settle <span class="required">*</span>
                </label>
                <select name="fee_id" id="fee_id_select" class="form-control" style="font-size: 0.95rem; font-weight: 600; height: 44px; background: #ffffff; border: 2px solid var(--primary-light);">
                    <!-- Populated dynamically via JS -->
                </select>
                <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">
                    This student has multiple months with pending dues. Pick the fee record to collect payment for.
                </p>
            </div>
            
            <input type="hidden" name="fee_id" id="fee_id_hidden" value="<?= e($formData['fee_id']); ?>">
        </div>

        <!-- No Dues Notice (when a selected student has 0 dues) -->
        <div id="noDuesAlert" class="alert alert-info" style="display: none; margin-bottom: 24px;">
            <i class="fa-solid fa-circle-check alert-icon" style="color: var(--success);"></i>
            <div class="alert-text">
                <strong style="color: var(--success);">Clear Account:</strong> This student currently has <strong>Rs. 0.00 outstanding dues</strong>. All recorded monthly fees are fully settled!
            </div>
        </div>

        <!-- ========================================================================
             STEP 4 & 5: DUE PAYMENT INPUT & LIVE CALCULATION
             ======================================================================== -->
        <div id="paymentSection" style="display: none;">
            <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin: 24px 0 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light); display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-calculator" style="color: var(--primary);"></i>
                <span>3. Enter Due Payment & Calculate Balance</span>
            </h3>

            <div class="form-grid">
                <!-- Due Payment Amount -->
                <div class="form-group">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 5px;">
                        <label class="form-label" for="due_payment" style="margin-bottom: 0;">
                            Due Payment Amount <span class="required">*</span>
                        </label>
                        <button type="button" id="btnPayFullDue" class="btn btn-sm btn-secondary" style="font-size: 0.75rem; padding: 2px 10px; background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;" title="Fill entire current due amount">
                            <i class="fa-solid fa-check-double"></i> Pay Full Due
                        </button>
                    </div>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-weight: 700; font-size: 0.95rem;">Rs.</span>
                        <input type="number" step="0.01" min="0.01" name="due_payment" id="due_payment" class="form-control" placeholder="0.00" style="padding-left: 46px; font-size: 1.15rem; font-weight: 700; color: var(--dark);" value="<?= e($formData['due_payment']); ?>" required>
                    </div>
                    <p id="duePaymentFeedback" class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">
                        Enter the amount being collected from student now.
                    </p>
                </div>

                <!-- Remaining Due (Auto Calculated) -->
                <div class="form-group">
                    <label class="form-label">Remaining Due (After this Payment)</label>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-weight: 700; font-size: 0.95rem;">Rs.</span>
                        <input type="text" id="dispRemainingDue" class="form-control" value="0.00" readonly style="padding-left: 46px; font-size: 1.15rem; font-weight: 800; background: #f8fafc; color: var(--dark);">
                    </div>
                    <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">
                        Calculated as: Current Due &minus; Due Payment.
                    </p>
                </div>

                <!-- Payment Date -->
                <div class="form-group">
                    <label class="form-label" for="payment_date">Payment Date <span class="required">*</span></label>
                    <input type="date" name="payment_date" id="payment_date" class="form-control" value="<?= e($formData['payment_date']); ?>" required>
                    <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">Date of receiving this due payment installment.</p>
                </div>

                <!-- Live Resulting Status -->
                <div class="form-group">
                    <label class="form-label">Resulting Payment Status</label>
                    <div style="display: flex; align-items: center; gap: 10px; height: 42px; padding: 0 14px; background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                        <span id="resStatusBadge" class="badge" style="font-size: 0.85rem; padding: 5px 12px;">
                            <i id="resStatusIcon" class="fa-solid fa-clock"></i>
                            <span id="resStatusText">Pending Input</span>
                        </span>
                        <span id="resStatusDesc" style="font-size: 0.82rem; color: var(--text-muted);"></span>
                    </div>
                    <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">Status will become <strong>Paid</strong> (if Remaining Due = 0) or <strong>Partial</strong>.</p>
                </div>

                <!-- Remarks -->
                <div class="form-group form-grid-full">
                    <label class="form-label" for="remarks">Payment Notes / Remarks (Optional)</label>
                    <textarea name="remarks" id="remarks" class="form-control" rows="2" placeholder="e.g. Cleared 2nd installment via Cash / Bank Slip #12345..."><?= e($formData['remarks']); ?></textarea>
                </div>
            </div>

            <!-- Form Actions -->
            <div class="form-actions" style="margin-top: 30px; display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding-top: 18px; border-top: 1px solid var(--border-light);">
                <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                    <i class="fa-solid fa-xmark"></i> Cancel
                </a>
                <button type="submit" class="btn btn-primary" id="btnSubmitDue" style="padding: 11px 28px; font-size: 0.98rem; font-weight: 700;">
                    <i class="fa-solid fa-money-bill-check"></i> Collect & Pay Due Amount
                </button>
            </div>
        </div>

    </form>
</div>

<!-- ========================================================================
     JAVASCRIPT WORKFLOW ENGINE
     ======================================================================== -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const classSelect = document.getElementById('class_select');
    const studentSelect = document.getElementById('student_id');
    const studentSearchWrapper = document.getElementById('studentSearchWrapper');
    const studentSearchInput = document.getElementById('studentSearchInput');
    const studentCountBadge = document.getElementById('studentCountBadge');
    const studentHint = document.getElementById('studentHint');

    const dueDetailsCard = document.getElementById('dueDetailsCard');
    const totalDueBadge = document.getElementById('totalDueBadge');
    const noDuesAlert = document.getElementById('noDuesAlert');
    const paymentSection = document.getElementById('paymentSection');

    const dispStudentName = document.getElementById('dispStudentName');
    const dispFatherName = document.getElementById('dispFatherName');
    const dispClassSec = document.getElementById('dispClassSec');
    const dispRollNo = document.getElementById('dispRollNo');
    const dispFeeMonth = document.getElementById('dispFeeMonth');
    const dispFeeMonthCode = document.getElementById('dispFeeMonthCode');
    const dispCurrentDue = document.getElementById('dispCurrentDue');
    const dispOriginalFee = document.getElementById('dispOriginalFee');
    const dispAlreadyPaid = document.getElementById('dispAlreadyPaid');
    const dispCurrentDueBox = document.getElementById('dispCurrentDueBox');

    const multiMonthWrapper = document.getElementById('multiMonthWrapper');
    const feeIdSelect = document.getElementById('fee_id_select');
    const feeIdHidden = document.getElementById('fee_id_hidden');

    const duePaymentInput = document.getElementById('due_payment');
    const btnPayFullDue = document.getElementById('btnPayFullDue');
    const dispRemainingDue = document.getElementById('dispRemainingDue');
    const duePaymentFeedback = document.getElementById('duePaymentFeedback');

    const resStatusBadge = document.getElementById('resStatusBadge');
    const resStatusIcon = document.getElementById('resStatusIcon');
    const resStatusText = document.getElementById('resStatusText');
    const resStatusDesc = document.getElementById('resStatusDesc');
    const btnSubmitDue = document.getElementById('btnSubmitDue');
    const payDueForm = document.getElementById('payDueForm');

    let currentStudentDues = [];
    let activeFeeRecord = null;

    const initClass = "<?= addslashes($formData['class']); ?>";
    const initStudentId = "<?= addslashes((string)$formData['student_id']); ?>";
    const initFeeId = "<?= addslashes((string)$formData['fee_id']); ?>";

    // 1. Initialize Modern Searchable Student Selector Component
    const studentSelector = new SearchableStudentSelector({
        container: '#student_selector_wrapper',
        inputName: 'student_id',
        inputId: 'student_id',
        classFilterElement: classSelect,
        duesOnly: false,
        placeholder: 'Search student by name or ID...',
        initialStudentId: initStudentId || null,
        onSelect: function(st) {
            duePaymentInput.value = '';
            if (st.class && !classSelect.value) {
                classSelect.value = st.class;
            }
            loadStudentDueFees(st.id, initFeeId);
        },
        onClear: function() {
            duePaymentInput.value = '';
            hideDueSections();
        }
    });

    // 2. Load Student's Outstanding Dues via AJAX
    function loadStudentDueFees(studentId, preSelectedFeeId = null) {
        if (!studentId) {
            hideDueSections();
            return;
        }

        studentHint.textContent = 'Checking outstanding dues...';

        fetch('<?= BASE_URL; ?>/fees/get_student_dues.php?student_id=' + encodeURIComponent(studentId))
            .then(res => res.json())
            .then(data => {
                if (!data.success || !data.student) {
                    hideDueSections();
                    studentHint.textContent = 'Could not retrieve fee dues.';
                    return;
                }

                studentHint.textContent = 'Student details loaded.';
                const st = data.student;
                currentStudentDues = data.dues || [];

                if (currentStudentDues.length === 0) {
                    // No outstanding dues
                    dueDetailsCard.style.display = 'none';
                    paymentSection.style.display = 'none';
                    noDuesAlert.style.display = 'block';
                    return;
                }

                noDuesAlert.style.display = 'none';

                // Render student basics
                dispStudentName.textContent = st.student_name;
                dispFatherName.textContent = 'Father: ' + (st.father_name || 'N/A');
                dispClassSec.textContent = st.class + ' (Section ' + st.section + ')';
                dispRollNo.textContent = 'Roll No: ' + st.roll_number;
                totalDueBadge.textContent = 'Total Outstanding: Rs. ' + data.total_due_formatted;

                // Handle Fee Record selection
                if (currentStudentDues.length === 1) {
                    multiMonthWrapper.style.display = 'none';
                    activeFeeRecord = currentStudentDues[0];
                    feeIdHidden.value = activeFeeRecord.id;
                    displayActiveFeeDetails(activeFeeRecord);
                } else {
                    multiMonthWrapper.style.display = 'block';
                    feeIdSelect.innerHTML = '';
                    
                    let targetRecord = currentStudentDues[0];
                    currentStudentDues.forEach(due => {
                        const opt = document.createElement('option');
                        opt.value = due.id;
                        opt.textContent = due.formatted_month + ' — Fee: Rs. ' + due.fee_amount_formatted + ' | Paid: Rs. ' + due.paid_amount_formatted + ' | Due: Rs. ' + due.due_amount_formatted;
                        
                        if (preSelectedFeeId && String(due.id) === String(preSelectedFeeId)) {
                            opt.selected = true;
                            targetRecord = due;
                        }
                        feeIdSelect.appendChild(opt);
                    });

                    activeFeeRecord = targetRecord;
                    feeIdHidden.value = activeFeeRecord.id;
                    displayActiveFeeDetails(activeFeeRecord);
                }

                dueDetailsCard.style.display = 'block';
                paymentSection.style.display = 'block';
                calculateRemainingDue();
            })
            .catch(err => {
                console.error('Error fetching student dues:', err);
                hideDueSections();
            });
    }

    function displayActiveFeeDetails(fee) {
        dispFeeMonth.textContent = fee.formatted_month;
        dispFeeMonthCode.textContent = 'Billing Cycle: ' + fee.fee_month;
        dispOriginalFee.textContent = 'Rs. ' + parseFloat(fee.fee_amount).toFixed(2);
        dispAlreadyPaid.textContent = 'Rs. ' + parseFloat(fee.paid_amount).toFixed(2);
        dispCurrentDue.textContent = 'Rs. ' + parseFloat(fee.due_amount).toFixed(2);
        dispCurrentDueBox.textContent = 'Rs. ' + parseFloat(fee.due_amount).toFixed(2);

        // Pre-fill full due if input is empty
        if (!duePaymentInput.value || parseFloat(duePaymentInput.value) <= 0) {
            duePaymentInput.value = parseFloat(fee.due_amount).toFixed(2);
        }

        calculateRemainingDue();
    }

    // Fee record selection change (when multiple months have dues)
    feeIdSelect.addEventListener('change', function() {
        const selectedId = this.value;
        activeFeeRecord = currentStudentDues.find(d => String(d.id) === String(selectedId));
        if (activeFeeRecord) {
            feeIdHidden.value = activeFeeRecord.id;
            displayActiveFeeDetails(activeFeeRecord);
        }
    });

    // Student selection changes are handled by SearchableStudentSelector onSelect/onClear callbacks

    function hideDueSections() {
        dueDetailsCard.style.display = 'none';
        noDuesAlert.style.display = 'none';
        paymentSection.style.display = 'none';
        currentStudentDues = [];
        activeFeeRecord = null;
        feeIdHidden.value = '';
    }

    // 3. Quick "Pay Full Due" button
    btnPayFullDue.addEventListener('click', function() {
        if (activeFeeRecord) {
            duePaymentInput.value = parseFloat(activeFeeRecord.due_amount).toFixed(2);
            calculateRemainingDue();
        }
    });

    // 4. Live Calculation: Remaining Due = Current Due - Due Payment
    function calculateRemainingDue() {
        if (!activeFeeRecord) {
            dispRemainingDue.value = '0.00';
            updateResultStatus('Pending', 'secondary', 'fa-clock', 'Select student and fee record');
            return;
        }

        const currentDue = parseFloat(activeFeeRecord.due_amount) || 0;
        const duePaymentVal = parseFloat(duePaymentInput.value);

        duePaymentFeedback.style.color = 'var(--text-muted)';
        duePaymentFeedback.textContent = 'Enter the amount being collected from student now.';
        btnSubmitDue.disabled = false;

        if (isNaN(duePaymentVal) || duePaymentVal <= 0) {
            dispRemainingDue.value = currentDue.toFixed(2);
            updateResultStatus('Pending', 'secondary', 'fa-clock', 'Enter a payment amount');
            return;
        }

        if (duePaymentVal > currentDue) {
            const overpay = (duePaymentVal - currentDue).toFixed(2);
            duePaymentFeedback.style.color = 'var(--danger)';
            duePaymentFeedback.textContent = 'Cannot exceed Current Due of Rs. ' + currentDue.toFixed(2) + ' (Exceeded by Rs. ' + overpay + ')';
            dispRemainingDue.value = '0.00';
            updateResultStatus('Invalid', 'danger', 'fa-circle-xmark', 'Amount exceeds outstanding due');
            btnSubmitDue.disabled = true;
            return;
        }

        const remaining = Math.max(0, currentDue - duePaymentVal);
        dispRemainingDue.value = remaining.toFixed(2);

        if (remaining === 0) {
            updateResultStatus('Paid', 'success', 'fa-circle-check', 'Fully settled (Remaining Due: Rs. 0.00)');
        } else {
            updateResultStatus('Partial', 'warning', 'fa-circle-half-stroke', 'Partial settlement (Remaining Due: Rs. ' + remaining.toFixed(2) + ')');
        }
    }

    function updateResultStatus(text, type, iconClass, description) {
        resStatusBadge.className = 'badge';
        resStatusIcon.className = 'fa-solid ' + iconClass;
        resStatusText.textContent = text;
        resStatusDesc.textContent = description || '';

        if (type === 'success') {
            resStatusBadge.style.backgroundColor = 'var(--success-light)';
            resStatusBadge.style.color = 'var(--success)';
            resStatusBadge.style.border = '1px solid #a7f3d0';
        } else if (type === 'warning') {
            resStatusBadge.style.backgroundColor = 'var(--warning-light)';
            resStatusBadge.style.color = '#b45309';
            resStatusBadge.style.border = '1px solid #fde68a';
        } else if (type === 'danger') {
            resStatusBadge.style.backgroundColor = 'var(--danger-light)';
            resStatusBadge.style.color = 'var(--danger)';
            resStatusBadge.style.border = '1px solid #fecaca';
        } else {
            resStatusBadge.style.backgroundColor = '#f1f5f9';
            resStatusBadge.style.color = '#64748b';
            resStatusBadge.style.border = '1px solid #e2e8f0';
        }
    }

    duePaymentInput.addEventListener('input', calculateRemainingDue);
    duePaymentInput.addEventListener('change', calculateRemainingDue);

    // Client-side Validation on Submit
    payDueForm.addEventListener('submit', function(e) {
        const studentInput = document.getElementById('student_id');
        if (!classSelect.value) {
            e.preventDefault();
            alert('Please select a Class first.');
            classSelect.focus();
            return false;
        }

        if (!studentInput || !studentInput.value) {
            e.preventDefault();
            alert('Please select a Student.');
            return false;
        }

        if (!activeFeeRecord || !feeIdHidden.value) {
            e.preventDefault();
            alert('Please select an active Fee Record with dues.');
            return false;
        }

        const curDue = parseFloat(activeFeeRecord.due_amount) || 0;
        const duePay = parseFloat(duePaymentInput.value);

        if (isNaN(duePay) || duePay <= 0) {
            e.preventDefault();
            alert('Please enter a valid Due Payment Amount greater than 0.');
            duePaymentInput.focus();
            return false;
        }

        if (duePay > curDue) {
            e.preventDefault();
            alert('Due Payment Amount (Rs. ' + duePay.toFixed(2) + ') cannot be greater than the Current Due Amount (Rs. ' + curDue.toFixed(2) + ').');
            duePaymentInput.focus();
            return false;
        }
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
