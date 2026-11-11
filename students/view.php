<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    set_flash('danger', 'Invalid student ID specified.');
    header('Location: ' . BASE_URL . '/students/index.php');
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $student = $stmt->fetch();

    if (!$student) {
        set_flash('danger', 'Student record was not found.');
        header('Location: ' . BASE_URL . '/students/index.php');
        exit;
    }
} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    header('Location: ' . BASE_URL . '/students/index.php');
    exit;
}

$pageTitle = 'Student Profile - ' . $student['student_name'];
$activePage = 'students_list';

include __DIR__ . '/../includes/header.php';
$avatarUrl = get_student_avatar($student['student_photo']);
?>

<div class="card" style="padding: 0; overflow: hidden;">
    <div style="background: linear-gradient(135deg, #4f46e5, #3730a3); color: #fff; padding: 24px 32px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.4rem; font-weight: 700; margin: 0; color: #fff;">Student Admission Profile</h2>
            <p style="margin: 0; opacity: 0.8; font-size: 0.85rem;">System Student ID: #<?= str_pad($student['id'], 5, '0', STR_PAD_LEFT); ?></p>
        </div>
        <div class="action-buttons">
            <button type="button" onclick="window.print()" class="btn btn-secondary" style="background: rgba(255,255,255,0.15); color: #fff; border-color: rgba(255,255,255,0.3);">
                <i class="fa-solid fa-print"></i> Print
            </button>
            <a href="<?= BASE_URL; ?>/students/edit.php?id=<?= $student['id']; ?>" class="btn btn-warning">
                <i class="fa-solid fa-pen-to-square"></i> Edit Details
            </a>
            <button type="button" class="btn btn-danger" onclick="confirmDelete(<?= (int)$student['id']; ?>, '<?= e(addslashes($student['student_name'])); ?>')">
                <i class="fa-solid fa-trash"></i> Delete
            </button>
            <a href="<?= BASE_URL; ?>/students/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> All Students
            </a>
        </div>
    </div>

    <div style="padding: 32px;">
        <div class="profile-card" style="border: none; padding: 0; box-shadow: none;">
            <!-- Left Sidebar Avatar & Basic Info -->
            <div class="profile-sidebar">
                <?php if ($avatarUrl): ?>
                    <img src="<?= e($avatarUrl); ?>" alt="<?= e($student['student_name']); ?>" class="profile-avatar-lg">
                <?php else: ?>
                    <div class="profile-placeholder-lg">
                        <?= strtoupper(substr($student['student_name'], 0, 1)); ?>
                    </div>
                <?php endif; ?>

                <h3 class="profile-name"><?= e($student['student_name']); ?></h3>
                <div class="profile-roll">Roll No: <strong><?= e($student['roll_number']); ?></strong></div>

                <div style="display: flex; gap: 8px; justify-content: center; margin-bottom: 20px;">
                    <span class="badge badge-primary" style="font-size: 0.85rem; padding: 6px 14px;">
                        <?= e($student['class']); ?>
                    </span>
                    <span class="badge badge-info" style="font-size: 0.85rem; padding: 6px 14px;">
                        Section <?= e($student['section']); ?>
                    </span>
                </div>

                <div style="text-align: left; background-color: #f8fafc; border-radius: var(--radius-md); padding: 16px; border: 1px solid var(--border-light);">
                    <div style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 4px;">Direct Contact</div>
                    <a href="tel:<?= e($student['phone']); ?>" style="font-weight: 700; color: var(--dark); font-size: 0.95rem; display: flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-phone" style="color: var(--primary);"></i> <?= e($student['phone']); ?>
                    </a>
                </div>
            </div>

            <!-- Right Main Information Grid -->
            <div>
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light);">
                    <i class="fa-solid fa-address-card" style="color: var(--primary); margin-right: 6px;"></i> Complete Student Record
                </h3>

                <div class="details-grid">
                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-user"></i> Full Student Name</div>
                        <div class="detail-value"><?= e($student['student_name']); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-person-breastfeeding"></i> Father / Guardian Name</div>
                        <div class="detail-value"><?= e($student['father_name']); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-venus-mars"></i> Gender</div>
                        <div class="detail-value">
                            <span class="badge <?= $student['gender'] === 'Male' ? 'badge-gender-male' : ($student['gender'] === 'Female' ? 'badge-gender-female' : 'badge-info'); ?>" style="font-size: 0.85rem;">
                                <?= e($student['gender']); ?>
                            </span>
                        </div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-cake-candles"></i> Date of Birth</div>
                        <div class="detail-value"><?= date('F j, Y', strtotime($student['date_of_birth'])); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-school"></i> Class & Section</div>
                        <div class="detail-value"><?= e($student['class']); ?> (Section <?= e($student['section']); ?>)</div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-hashtag"></i> Roll Number</div>
                        <div class="detail-value"><?= e($student['roll_number']); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-calendar-check"></i> Admission Date</div>
                        <div class="detail-value"><?= date('F j, Y', strtotime($student['admission_date'])); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-clock"></i> Record Created At</div>
                        <div class="detail-value"><?= date('M d, Y h:i A', strtotime($student['created_at'])); ?></div>
                    </div>

                    <div class="detail-item" style="grid-column: 1 / -1;">
                        <div class="detail-label"><i class="fa-solid fa-location-dot"></i> Residential Address</div>
                        <div class="detail-value" style="font-weight: 500;"><?= nl2br(e($student['address'])); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================
     STUDENT FEE PAYMENT HISTORY & DUE INSTALLMENTS
     ======================================================================== -->
<?php
// Fetch student's fee records and payment installments
try {
    $feesHistoryStmt = $pdo->prepare("SELECT * FROM fees WHERE student_id = :id ORDER BY fee_month DESC, id DESC");
    $feesHistoryStmt->execute([':id' => $id]);
    $studentFees = $feesHistoryStmt->fetchAll();

    // Fetch individual payment transaction history
    $payLogStmt = $pdo->prepare("
        SELECT fp.*, f.fee_month 
        FROM fee_payments fp 
        JOIN fees f ON fp.fee_id = f.id 
        WHERE fp.student_id = :id 
        ORDER BY fp.id DESC
    ");
    $payLogStmt->execute([':id' => $id]);
    $studentPayments = $payLogStmt->fetchAll();

    $studentTotalDue = (float)$pdo->prepare("SELECT COALESCE(SUM(due_amount), 0) FROM fees WHERE student_id = :id AND due_amount > 0")->execute([':id' => $id]) ? $pdo->query("SELECT COALESCE(SUM(due_amount), 0) FROM fees WHERE student_id = {$id} AND due_amount > 0")->fetchColumn() : 0;
} catch (PDOException $e) {
    $studentFees = [];
    $studentPayments = [];
    $studentTotalDue = 0;
}
?>

<div class="card" style="margin-top: 24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-receipt" style="color: var(--primary);"></i>
            <span>Monthly Fee Invoices (<?= count($studentFees); ?> records)</span>
        </div>
        <div class="action-buttons">
            <?php if ($studentTotalDue > 0): ?>
                <a href="<?= BASE_URL; ?>/fees/pay_due.php?class=<?= urlencode($student['class']); ?>&student_id=<?= $student['id']; ?>" class="btn btn-sm btn-primary" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); border-color: #0284c7;">
                    <i class="fa-solid fa-hand-holding-dollar"></i> Pay Due (Rs. <?= number_format($studentTotalDue, 2); ?>)
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL; ?>/fees/add.php?class=<?= urlencode($student['class']); ?>&student_id=<?= $student['id']; ?>" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-plus"></i> Add Fee Payment
            </a>
        </div>
    </div>

    <?php if (empty($studentFees)): ?>
        <div style="text-align: center; padding: 32px 20px;">
            <div style="font-size: 1.5rem; color: var(--text-muted); margin-bottom: 8px;">
                <i class="fa-solid fa-receipt"></i>
            </div>
            <h4 style="font-size: 1rem; color: var(--dark); margin-bottom: 4px;">No Fee Payments Recorded</h4>
            <p style="font-size: 0.84rem; color: var(--text-muted); margin-bottom: 14px;">
                This student does not have any recorded monthly fee payments yet.
            </p>
            <a href="<?= BASE_URL; ?>/fees/add.php?class=<?= urlencode($student['class']); ?>&student_id=<?= $student['id']; ?>" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-plus"></i> Record First Fee Payment
            </a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Fee Month</th>
                        <th>Fee Amount</th>
                        <th>Paid Amount</th>
                        <th>Due Amount</th>
                        <th>Payment Status</th>
                        <th>Payment Date</th>
                        <th>Remarks</th>
                        <th style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($studentFees as $idx => $fee): ?>
                        <?php
                            $monthDate = DateTime::createFromFormat('Y-m', $fee['fee_month']);
                            $formattedMonth = $monthDate ? $monthDate->format('F Y') : $fee['fee_month'];

                            $statusBadgeClass = 'badge-info';
                            if ($fee['payment_status'] === 'Paid') {
                                $statusBadgeClass = 'badge-success';
                            } elseif ($fee['payment_status'] === 'Partial') {
                                $statusBadgeClass = 'badge-warning';
                            } elseif ($fee['payment_status'] === 'Unpaid') {
                                $statusBadgeClass = 'badge-danger';
                            }
                        ?>
                        <tr>
                            <td style="color: var(--text-muted); font-weight: 600;"><?= $idx + 1; ?></td>
                            <td>
                                <strong style="color: var(--dark);"><?= e($formattedMonth); ?></strong>
                                <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($fee['fee_month']); ?></div>
                            </td>
                            <td style="font-weight: 600;">Rs. <?= number_format($fee['fee_amount'], 2); ?></td>
                            <td style="font-weight: 700; color: var(--success);">Rs. <?= number_format($fee['paid_amount'], 2); ?></td>
                            <td style="font-weight: 700; color: <?= (float)$fee['due_amount'] > 0 ? 'var(--danger)' : 'var(--text-muted)'; ?>;">
                                Rs. <?= number_format($fee['due_amount'], 2); ?>
                            </td>
                            <td>
                                <span class="badge <?= $statusBadgeClass; ?>">
                                    <?php if ($fee['payment_status'] === 'Paid'): ?>
                                        <i class="fa-solid fa-circle-check"></i>
                                    <?php elseif ($fee['payment_status'] === 'Partial'): ?>
                                        <i class="fa-solid fa-circle-half-stroke"></i>
                                    <?php else: ?>
                                        <i class="fa-solid fa-circle-xmark"></i>
                                    <?php endif; ?>
                                    <?= e($fee['payment_status']); ?>
                                </span>
                            </td>
                            <td><?= date('M d, Y', strtotime($fee['payment_date'])); ?></td>
                            <td style="font-size: 0.82rem; color: var(--text-muted);">
                                <?= !empty($fee['remarks']) ? e($fee['remarks']) : '-'; ?>
                            </td>
                            <td style="text-align: right;">
                                <div class="action-buttons" style="justify-content: flex-end; gap: 6px;">
                                    <?php if ((float)$fee['due_amount'] > 0): ?>
                                        <a href="<?= BASE_URL; ?>/fees/pay_due.php?fee_id=<?= $fee['id']; ?>&student_id=<?= $student['id']; ?>&class=<?= urlencode($student['class']); ?>" class="btn btn-sm btn-primary" title="Pay Due Amount" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); border-color: #0284c7;">
                                            <i class="fa-solid fa-money-bill-check"></i> Pay Due
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= BASE_URL; ?>/fees/receipt.php?id=<?= $fee['id']; ?>" class="btn btn-sm btn-secondary" title="Print Fee Receipt">
                                        <i class="fa-solid fa-print"></i> Receipt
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

<!-- ========================================================================
     PAYMENT TRANSACTION HISTORY LOG (Preserving All Installments)
     ======================================================================== -->
<?php if (!empty($studentPayments)): ?>
<div class="card" style="margin-top: 24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-clock-rotate-left" style="color: var(--primary);"></i>
            <span>Payment Installment & Due History (<?= count($studentPayments); ?> transactions)</span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Billing Month</th>
                    <th>Payment Type</th>
                    <th>Original Fee</th>
                    <th>Previous Due</th>
                    <th>Amount Paid</th>
                    <th>Remaining Due</th>
                    <th>Date</th>
                    <th>Receipt</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($studentPayments as $pIdx => $payment): ?>
                    <?php
                        $pMonthDate = DateTime::createFromFormat('Y-m', $payment['fee_month']);
                        $pMonthFormatted = $pMonthDate ? $pMonthDate->format('F Y') : $payment['fee_month'];
                    ?>
                    <tr>
                        <td style="color: var(--text-muted); font-weight: 600;"><?= $pIdx + 1; ?></td>
                        <td><strong><?= e($pMonthFormatted); ?></strong></td>
                        <td>
                            <span class="badge <?= $payment['payment_type'] === 'Due Payment' ? 'badge-primary' : 'badge-info'; ?>">
                                <?= e($payment['payment_type']); ?>
                            </span>
                        </td>
                        <td>Rs. <?= number_format($payment['original_fee'], 2); ?></td>
                        <td style="color: var(--danger); font-weight: 600;">Rs. <?= number_format($payment['previous_due'], 2); ?></td>
                        <td style="color: var(--success); font-weight: 800;">Rs. <?= number_format($payment['amount_paid'], 2); ?></td>
                        <td style="font-weight: 700; color: <?= (float)$payment['remaining_due'] > 0 ? 'var(--danger)' : 'var(--success)'; ?>;">
                            Rs. <?= number_format($payment['remaining_due'], 2); ?>
                        </td>
                        <td><?= date('M d, Y', strtotime($payment['payment_date'])); ?></td>
                        <td>
                            <?php if ($payment['payment_type'] === 'Due Payment'): ?>
                                <a href="<?= BASE_URL; ?>/fees/receipt_due.php?id=<?= $payment['id']; ?>" class="btn btn-sm btn-primary" title="Print Due Receipt">
                                    <i class="fa-solid fa-print"></i> Due Receipt
                                </a>
                            <?php else: ?>
                                <a href="<?= BASE_URL; ?>/fees/receipt.php?id=<?= $payment['fee_id']; ?>" class="btn btn-sm btn-secondary" title="Print Receipt">
                                    <i class="fa-solid fa-print"></i> Receipt
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
