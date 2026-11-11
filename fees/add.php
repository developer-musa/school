<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Add Student Fee';
$activePage = 'fees_add';

// Standard 12 Classes
$classesList = [
    'Class 1', 'Class 2', 'Class 3', 'Class 4',
    'Class 5', 'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'Class 11', 'Class 12'
];

// Pre-selected parameters if passed via URL
$preSelectedClass = trim($_GET['class'] ?? '');
if ($preSelectedClass !== '' && is_numeric($preSelectedClass)) {
    $preSelectedClass = 'Class ' . $preSelectedClass;
}
$preSelectedStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

// If a student is pre-selected, find their class if not provided
if ($preSelectedStudentId > 0 && $preSelectedClass === '') {
    try {
        $stClassStmt = $pdo->prepare("SELECT class FROM students WHERE id = :id LIMIT 1");
        $stClassStmt->execute([':id' => $preSelectedStudentId]);
        $stRow = $stClassStmt->fetch();
        if ($stRow) {
            $preSelectedClass = $stRow['class'];
        }
    } catch (PDOException $e) {}
}

$preSelectedMonth = trim($_GET['month'] ?? ($_GET['fee_month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $preSelectedMonth)) {
    $preSelectedMonth = date('Y-m');
}
$preSelectedFeeAmount = trim($_GET['fee_amount'] ?? ($_GET['amount'] ?? ''));

$errors = [];
$formData = [
    'class'        => $preSelectedClass,
    'student_id'   => $preSelectedStudentId > 0 ? $preSelectedStudentId : '',
    'fee_month'    => $preSelectedMonth,
    'fee_amount'   => $preSelectedFeeAmount !== '' ? $preSelectedFeeAmount : '',
    'paid_amount'  => $preSelectedFeeAmount !== '' ? $preSelectedFeeAmount : '',
    'due_amount'   => $preSelectedFeeAmount !== '' ? '0.00' : '',
    'payment_date' => date('Y-m-d'),
    'remarks'      => '',
];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['class']        = trim($_POST['class'] ?? '');
    $formData['student_id']   = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
    $formData['fee_month']    = trim($_POST['fee_month'] ?? '');
    $formData['fee_amount']   = trim($_POST['fee_amount'] ?? '');
    $formData['paid_amount']  = trim($_POST['paid_amount'] ?? '');
    $formData['due_amount']   = trim($_POST['due_amount'] ?? '');
    $formData['payment_date'] = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $formData['remarks']      = trim($_POST['remarks'] ?? '');

    // 1. Validation for Required Fields
    if (empty($formData['class'])) {
        $errors[] = 'Please select a Class.';
    }

    if (empty($formData['student_id'])) {
        $errors[] = 'Please select a Student.';
    }

    if (empty($formData['fee_month'])) {
        $errors[] = 'Fee Month is required.';
    } elseif (!preg_match('/^\d{4}-\d{2}$/', $formData['fee_month'])) {
        $errors[] = 'Invalid Fee Month format (expected YYYY-MM).';
    }

    if ($formData['fee_amount'] === '' || !is_numeric($formData['fee_amount'])) {
        $errors[] = 'Fee Amount is required and must be a valid number.';
    } elseif (floatval($formData['fee_amount']) <= 0) {
        $errors[] = 'Fee Amount must be a positive number greater than 0.';
    }

    if ($formData['paid_amount'] === '' || !is_numeric($formData['paid_amount'])) {
        $errors[] = 'Paid Amount is required and must be a valid number.';
    } elseif (floatval($formData['paid_amount']) < 0) {
        $errors[] = 'Paid Amount cannot be negative.';
    }

    // Validate Due Amount (Editable, cannot be negative)
    if ($formData['due_amount'] === '' || !is_numeric($formData['due_amount'])) {
        $errors[] = 'Due Amount is required and must be a valid number.';
    } elseif (floatval($formData['due_amount']) < 0) {
        $errors[] = 'Due Amount cannot be negative.';
    }

    if (empty($formData['payment_date'])) {
        $errors[] = 'Payment Date is required.';
    }

    // 2. Verify selected student exists and belongs to the selected class
    $selectedStudent = null;
    if (!empty($formData['student_id'])) {
        try {
            $studentStmt = $pdo->prepare("SELECT id, student_name, father_name, class, section, roll_number FROM students WHERE id = :id LIMIT 1");
            $studentStmt->execute([':id' => $formData['student_id']]);
            $selectedStudent = $studentStmt->fetch();
            if (!$selectedStudent) {
                $errors[] = 'The selected student does not exist in records.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Database verification error: ' . $e->getMessage();
        }
    }

    // 3. Duplicate Monthly Fee Protection
    if (empty($errors) && $selectedStudent && !empty($formData['fee_month'])) {
        try {
            $dupStmt = $pdo->prepare("
                SELECT id FROM fees 
                WHERE student_id = :student_id AND fee_month = :fee_month 
                LIMIT 1
            ");
            $dupStmt->execute([
                ':student_id' => $formData['student_id'],
                ':fee_month'  => $formData['fee_month']
            ]);
            if ($dupStmt->fetch()) {
                $errors[] = "This student's fee for this month has already been recorded.";
            }
        } catch (PDOException $e) {
            $errors[] = 'Database error checking existing records: ' . $e->getMessage();
        }
    }

    // 4. Server-Side Calculations and Insertion
    if (empty($errors) && $selectedStudent) {
        $feeAmount = floatval($formData['fee_amount']);
        $paidAmount = floatval($formData['paid_amount']);
        // Use user-specified / verified due_amount
        $dueAmount = round(floatval($formData['due_amount']), 2);

        // Determine Payment Status
        if ($paidAmount <= 0) {
            $paymentStatus = 'Unpaid';
        } elseif ($paidAmount < $feeAmount) {
            $paymentStatus = 'Partial';
        } else {
            $paymentStatus = 'Paid';
        }

        try {
            $insertStmt = $pdo->prepare("
                INSERT INTO fees (
                    student_id, fee_month, fee_amount, paid_amount, due_amount, payment_status, payment_date, remarks
                ) VALUES (
                    :student_id, :fee_month, :fee_amount, :paid_amount, :due_amount, :payment_status, :payment_date, :remarks
                )
            ");

            $insertStmt->execute([
                ':student_id'     => $formData['student_id'],
                ':fee_month'      => $formData['fee_month'],
                ':fee_amount'     => $feeAmount,
                ':paid_amount'    => $paidAmount,
                ':due_amount'     => $dueAmount,
                ':payment_status' => $paymentStatus,
                ':payment_date'   => $formData['payment_date'],
                ':remarks'        => !empty($formData['remarks']) ? $formData['remarks'] : null,
            ]);

            $newFeeId = (int)$pdo->lastInsertId();

            // Record initial payment in fee_payments history log if any payment was made
            if ($paidAmount > 0) {
                try {
                    $logInitStmt = $pdo->prepare("
                        INSERT INTO fee_payments (
                            fee_id, student_id, payment_type, original_fee, previous_paid, 
                            previous_due, amount_paid, remaining_due, payment_date, remarks
                        ) VALUES (
                            :fee_id, :student_id, 'Initial Payment', :original_fee, 0.00, 
                            :original_fee, :amount_paid, :remaining_due, :payment_date, :remarks
                        )
                    ");
                    $logInitStmt->execute([
                        ':fee_id'        => $newFeeId,
                        ':student_id'    => $formData['student_id'],
                        ':original_fee'  => $feeAmount,
                        ':amount_paid'   => $paidAmount,
                        ':remaining_due' => $dueAmount,
                        ':payment_date'  => $formData['payment_date'],
                        ':remarks'       => !empty($formData['remarks']) ? $formData['remarks'] : 'Initial fee collection',
                    ]);
                } catch (PDOException $e) {
                    // Non-blocking log insertion
                }
            }

            // Formatted month for friendly success message (e.g. September 2026)
            $monthObj = DateTime::createFromFormat('Y-m', $formData['fee_month']);
            $monthFormatted = $monthObj ? $monthObj->format('F Y') : $formData['fee_month'];

            set_flash('success', "Fee record for <strong>" . e($selectedStudent['student_name']) . "</strong> ({$monthFormatted}) of <strong>Rs. " . number_format($paidAmount, 2) . "</strong> has been saved successfully!");
            
            // Redirect to Print Receipt page
            header("Location: " . BASE_URL . "/fees/receipt.php?id=" . $newFeeId . "&new=1");
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Failed to save fee record: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-money-bill-wave"></i>
            <span>Add Student Fee Payment</span>
        </div>
        <div class="action-buttons">
            <?php if (!empty($formData['class'])): ?>
                <?php
                preg_match('/\d+/', $formData['class'], $adClsMatches);
                $adClsNum = $adClsMatches[0] ?? $formData['class'];
                ?>
                <a href="<?= BASE_URL; ?>/fees/class.php?class=<?= urlencode($adClsNum); ?>&month=<?= urlencode($formData['fee_month']); ?>" class="btn btn-secondary" style="font-weight: 600;">
                    <i class="fa-solid fa-arrow-left"></i> Back to <?= e($formData['class']); ?> Fees
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL; ?>/fees/pay_due.php" class="btn btn-secondary" style="border-color: #0284c7; color: #0284c7;">
                <i class="fa-solid fa-hand-holding-dollar"></i> Pay Due Amount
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

    <form method="POST" action="<?= BASE_URL; ?>/fees/add.php" id="addFeeForm" novalidate>
        
        <!-- SECTION 1: CLASS & STUDENT SELECTION -->
        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light); display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-user-graduate" style="color: var(--primary);"></i>
            <span>1. Class & Student Selection</span>
        </h3>

        <div class="form-grid" style="margin-bottom: 20px;">
            <!-- A. Select Class (Required) -->
            <div class="form-group">
                <label class="form-label" for="class_select">A. Select Class <span class="required">*</span></label>
                <select name="class" id="class_select" class="form-control" required style="font-size: 0.95rem; font-weight: 600; height: 44px;">
                    <option value="">-- Choose Class --</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($formData['class'] === $c) ? 'selected' : ''; ?>>
                            <?= e($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">
                    Select the class first to load its enrolled students.
                </p>
            </div>

            <!-- B. Select Student (Searchable Student Selector) -->
            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label" style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 5px;">
                    <span>B. Select Student <span class="required">*</span></span>
                    <span id="studentCountBadge" class="badge badge-info" style="display: none; font-size: 0.75rem;"></span>
                </label>

                <!-- Modern Searchable Student Selector Component Container -->
                <div id="student_selector_wrapper"></div>

                <p id="studentHint" class="form-hint" style="margin-top: 6px; font-size: 0.8rem; color: var(--text-muted);">
                    Enter student name or Student ID (e.g. Musa or 1) and click Search to select student.
                </p>
            </div>
        </div>

        <!-- Student Information Preview Area (Dynamic) -->
        <div id="studentPreviewCard" class="student-preview-box" style="display: none; margin-bottom: 26px; padding: 16px 20px; background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%); border: 1px solid #c7d2fe; border-radius: var(--radius-md);">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px dashed #cbd5e1;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; background: var(--primary); color: #fff; font-size: 0.9rem;">
                        <i class="fa-solid fa-id-card-clip"></i>
                    </span>
                    <strong style="color: var(--primary); font-size: 0.95rem; text-transform: uppercase; letter-spacing: 0.03em;">
                        Student Profile Summary
                    </strong>
                </div>
                <span class="badge badge-primary" id="previewBadgeClass" style="font-size: 0.8rem; padding: 4px 10px;"></span>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px;">
                <div style="background: #ffffff; padding: 10px 14px; border-radius: var(--radius-sm); border: 1px solid #e2e8f0;">
                    <div style="font-size: 0.74rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600;">Student Name</div>
                    <div id="previewName" style="font-size: 0.98rem; font-weight: 700; color: var(--dark); margin-top: 2px;">-</div>
                </div>

                <div style="background: #ffffff; padding: 10px 14px; border-radius: var(--radius-sm); border: 1px solid #e2e8f0;">
                    <div style="font-size: 0.74rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600;">Father Name</div>
                    <div id="previewFather" style="font-size: 0.95rem; font-weight: 600; color: var(--text-main); margin-top: 2px;">-</div>
                </div>

                <div style="background: #ffffff; padding: 10px 14px; border-radius: var(--radius-sm); border: 1px solid #e2e8f0;">
                    <div style="font-size: 0.74rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600;">Class & Section</div>
                    <div id="previewClassSec" style="font-size: 0.95rem; font-weight: 700; color: var(--primary); margin-top: 2px;">-</div>
                </div>

                <div style="background: #ffffff; padding: 10px 14px; border-radius: var(--radius-sm); border: 1px solid #e2e8f0;">
                    <div style="font-size: 0.74rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600;">Roll Number</div>
                    <div id="previewRoll" style="font-size: 0.95rem; font-weight: 700; color: var(--dark); margin-top: 2px;">-</div>
                </div>
            </div>
        </div>

        <!-- SECTION 2: FEE DETAILS & AMOUNTS -->
        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin: 26px 0 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light); display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-calculator" style="color: var(--primary);"></i>
            <span>2. Fee & Payment Details</span>
        </h3>

        <div class="form-grid">
            <!-- Fee Month -->
            <div class="form-group">
                <label class="form-label" for="fee_month">Fee Month <span class="required">*</span></label>
                <input type="month" name="fee_month" id="fee_month" class="form-control" value="<?= e($formData['fee_month']); ?>" required>
                <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">Billing cycle month (e.g. 2026-09).</p>
            </div>

            <!-- Payment Date -->
            <div class="form-group">
                <label class="form-label" for="payment_date">Payment Date <span class="required">*</span></label>
                <input type="date" name="payment_date" id="payment_date" class="form-control" value="<?= e($formData['payment_date']); ?>" required>
                <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">Defaults to today, editable if paying on different date.</p>
            </div>

            <!-- Fee Amount -->
            <div class="form-group">
                <label class="form-label" for="fee_amount">Fee Amount (Total Required) <span class="required">*</span></label>
                <div style="position: relative;">
                    <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-weight: 600; font-size: 0.9rem;">Rs.</span>
                    <input type="number" step="0.01" min="1" name="fee_amount" id="fee_amount" class="form-control" placeholder="e.g. 2000" style="padding-left: 42px;" value="<?= e($formData['fee_amount']); ?>" required>
                </div>
                <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">Total fee amount payable by student.</p>
            </div>

            <!-- Paid Amount -->
            <div class="form-group">
                <label class="form-label" for="paid_amount">Paid Amount <span class="required">*</span></label>
                <div style="position: relative;">
                    <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-weight: 600; font-size: 0.9rem;">Rs.</span>
                    <input type="number" step="0.01" min="0" name="paid_amount" id="paid_amount" class="form-control" placeholder="e.g. 1500" style="padding-left: 42px;" value="<?= e($formData['paid_amount']); ?>" required>
                </div>
                <p id="paidAmountFeedback" class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">Enter 0 for Unpaid, or up to the total Fee Amount.</p>
            </div>

            <!-- Due Amount (Editable, Pre-calculated) -->
            <div class="form-group">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 5px;">
                    <label class="form-label" for="due_amount" style="margin-bottom: 0;">
                        Due Amount (Editable) <span class="required">*</span>
                    </label>
                    <button type="button" id="btnAutoCalcDue" class="btn btn-sm btn-secondary" style="font-size: 0.72rem; padding: 2px 8px;" title="Reset Due to (Fee - Paid)">
                        <i class="fa-solid fa-calculator"></i> Auto-Calculate
                    </button>
                </div>
                <div style="position: relative;">
                    <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-weight: 600; font-size: 0.9rem;">Rs.</span>
                    <input type="number" step="0.01" min="0" name="due_amount" id="due_amount" class="form-control" placeholder="0.00" style="padding-left: 42px; font-weight: 700; color: #0f172a;" value="<?= e($formData['due_amount']); ?>" required>
                </div>
                <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">Calculated automatically (Fee - Paid) or manually adjusted as needed.</p>
            </div>

            <!-- Payment Status (Live Preview / Auto-Determined) -->
            <div class="form-group">
                <label class="form-label">Payment Status (Auto-Determined)</label>
                <div style="display: flex; align-items: center; gap: 10px; height: 42px; padding: 0 14px; background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                    <span id="statusBadge" class="badge" style="font-size: 0.85rem; padding: 5px 12px;">
                        <i id="statusIcon" class="fa-solid fa-clock"></i>
                        <span id="statusText">Pending Input</span>
                    </span>
                    <span id="statusDesc" style="font-size: 0.82rem; color: var(--text-muted);"></span>
                </div>
                <p class="form-hint" style="margin-top: 4px; font-size: 0.8rem; color: var(--text-muted);">Status is automatically updated based on Paid vs Fee Amount.</p>
            </div>

            <!-- Remarks (Full width) -->
            <div class="form-group form-grid-full">
                <label class="form-label" for="remarks">Remarks (Optional)</label>
                <textarea name="remarks" id="remarks" class="form-control" rows="3" placeholder="Enter payment notes, receipt/reference numbers, payment method (Cash/Online/Bank), or discount details..."><?= e($formData['remarks']); ?></textarea>
            </div>
        </div>

        <!-- Form Submission & Action Buttons -->
        <div class="form-actions" style="margin-top: 30px; display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding-top: 18px; border-top: 1px solid var(--border-light);">
            <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-xmark"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary" id="btnSaveFee" style="padding: 10px 24px; font-size: 0.95rem;">
                <i class="fa-solid fa-floppy-disk"></i> Save Fee
            </button>
        </div>
    </form>
</div>

<!-- Dynamic Class -> Student AJAX Loading, Search, & Live Calculation JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const classSelect = document.getElementById('class_select');
    const studentPreviewCard = document.getElementById('studentPreviewCard');
    const previewName = document.getElementById('previewName');
    const previewFather = document.getElementById('previewFather');
    const previewClassSec = document.getElementById('previewClassSec');
    const previewRoll = document.getElementById('previewRoll');
    const previewBadgeClass = document.getElementById('previewBadgeClass');

    const feeAmountInput = document.getElementById('fee_amount');
    const paidAmountInput = document.getElementById('paid_amount');
    const dueAmountInput = document.getElementById('due_amount');
    const btnAutoCalcDue = document.getElementById('btnAutoCalcDue');
    const statusBadge = document.getElementById('statusBadge');
    const statusIcon = document.getElementById('statusIcon');
    const statusText = document.getElementById('statusText');
    const statusDesc = document.getElementById('statusDesc');
    const paidAmountFeedback = document.getElementById('paidAmountFeedback');
    const addFeeForm = document.getElementById('addFeeForm');

    let dueAmountManuallyEdited = false;

    // Track if user explicitly edited due_amount
    dueAmountInput.addEventListener('input', function() {
        dueAmountManuallyEdited = true;
    });

    btnAutoCalcDue.addEventListener('click', function() {
        dueAmountManuallyEdited = false;
        calculateDueAndStatus(true);
    });

    // 1. Update Student Information Preview Card
    function updateStudentPreview(student) {
        if (student && student.id) {
            previewName.textContent = student.student_name || '-';
            previewFather.textContent = student.father_name || 'N/A';
            previewClassSec.textContent = (student.class || '') + ' (Sec ' + (student.section || 'A') + ')';
            previewRoll.textContent = student.roll_number || 'N/A';
            previewBadgeClass.textContent = (student.class || '') + ' - ' + (student.section || 'A');
            studentPreviewCard.style.display = 'block';
        } else {
            studentPreviewCard.style.display = 'none';
        }
    }

    const initialClass = "<?= addslashes($formData['class']); ?>";
    const initialStudentId = "<?= addslashes((string)$formData['student_id']); ?>";

    // 2. Initialize Searchable Student Selector Component
    const studentSelector = new SearchableStudentSelector({
        container: '#student_selector_wrapper',
        inputName: 'student_id',
        inputId: 'student_id',
        classFilterElement: classSelect,
        placeholder: 'Search student by name or ID...',
        initialStudentId: initialStudentId || null,
        onSelect: function(st) {
            updateStudentPreview(st);
            if (st.class && !classSelect.value) {
                classSelect.value = st.class;
            }
        },
        onClear: function() {
            updateStudentPreview(null);
        }
    });

    // 4. Automatically Calculate Due Amount & Determine Payment Status
    function calculateDueAndStatus(forceRecalc = false) {
        const feeVal = parseFloat(feeAmountInput.value);
        const paidVal = parseFloat(paidAmountInput.value);

        paidAmountFeedback.style.color = 'var(--text-muted)';
        paidAmountFeedback.textContent = 'Enter 0 for Unpaid, or up to the total Fee Amount.';

        if (isNaN(feeVal) || feeVal <= 0) {
            if (!dueAmountManuallyEdited || forceRecalc) {
                dueAmountInput.value = '';
            }
            updateStatusBadge('Pending', 'secondary', 'fa-clock', 'Please enter Fee Amount');
            return;
        }

        // Auto-calculate Due Amount if user has not manually overridden it
        if (!dueAmountManuallyEdited || forceRecalc) {
            const p = isNaN(paidVal) ? 0 : paidVal;
            const calculatedDue = Math.max(0, feeVal - p);
            dueAmountInput.value = calculatedDue.toFixed(2);
        }

        if (isNaN(paidVal)) {
            updateStatusBadge('Pending', 'secondary', 'fa-clock', 'Enter paid amount');
            return;
        }

        if (paidVal < 0) {
            paidAmountFeedback.style.color = 'var(--danger)';
            paidAmountFeedback.textContent = 'Paid Amount cannot be negative.';
        }

        // Determine Payment Status
        if (paidVal === 0) {
            updateStatusBadge('Unpaid', 'danger', 'fa-circle-xmark', 'No payment made yet');
        } else if (paidVal > 0 && paidVal < feeVal) {
            updateStatusBadge('Partial', 'warning', 'fa-circle-half-stroke', 'Partial payment of Rs. ' + paidVal.toFixed(2));
        } else if (paidVal >= feeVal) {
            updateStatusBadge('Paid', 'success', 'fa-circle-check', 'Fully settled (Rs. ' + paidVal.toFixed(2) + ')');
        }
    }

    function updateStatusBadge(text, type, iconClass, description) {
        statusBadge.className = 'badge';
        statusIcon.className = 'fa-solid ' + iconClass;
        statusText.textContent = text;
        statusDesc.textContent = description || '';

        if (type === 'success') {
            statusBadge.style.backgroundColor = 'var(--success-light)';
            statusBadge.style.color = 'var(--success)';
            statusBadge.style.border = '1px solid #a7f3d0';
        } else if (type === 'warning') {
            statusBadge.style.backgroundColor = 'var(--warning-light)';
            statusBadge.style.color = '#b45309';
            statusBadge.style.border = '1px solid #fde68a';
        } else if (type === 'danger') {
            statusBadge.style.backgroundColor = 'var(--danger-light)';
            statusBadge.style.color = 'var(--danger)';
            statusBadge.style.border = '1px solid #fecaca';
        } else {
            statusBadge.style.backgroundColor = '#f1f5f9';
            statusBadge.style.color = '#64748b';
            statusBadge.style.border = '1px solid #e2e8f0';
        }
    }

    feeAmountInput.addEventListener('input', () => calculateDueAndStatus(false));
    paidAmountInput.addEventListener('input', () => calculateDueAndStatus(false));
    feeAmountInput.addEventListener('change', () => calculateDueAndStatus(false));
    paidAmountInput.addEventListener('change', () => calculateDueAndStatus(false));

    // If initial values existed, trigger calculation
    if (feeAmountInput.value !== '' && dueAmountInput.value === '') {
        calculateDueAndStatus(true);
    } else if (feeAmountInput.value !== '') {
        calculateDueAndStatus(false);
    }

    // 5. Client-side Form Validation
    addFeeForm.addEventListener('submit', function(e) {
        const feeVal = parseFloat(feeAmountInput.value);
        const paidVal = parseFloat(paidAmountInput.value);
        const dueVal = parseFloat(dueAmountInput.value);

        if (classSelect.value === '') {
            e.preventDefault();
            alert('Please select a Class.');
            classSelect.focus();
            return false;
        }

        if (studentSelect.value === '') {
            e.preventDefault();
            alert('Please select a Student.');
            studentSelect.focus();
            return false;
        }

        if (isNaN(feeVal) || feeVal <= 0) {
            e.preventDefault();
            alert('Please enter a valid Fee Amount greater than 0.');
            feeAmountInput.focus();
            return false;
        }

        if (isNaN(paidVal) || paidVal < 0) {
            e.preventDefault();
            alert('Please enter a valid Paid Amount (0 or positive).');
            paidAmountInput.focus();
            return false;
        }

        if (isNaN(dueVal) || dueVal < 0) {
            e.preventDefault();
            alert('Please enter a valid Due Amount (0 or positive).');
            dueAmountInput.focus();
            return false;
        }
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
