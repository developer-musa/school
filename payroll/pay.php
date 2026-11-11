<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Pay Salary';
$activePage = 'payroll_pay';

$salaryId = isset($_GET['salary_id']) ? (int)$_GET['salary_id'] : 0;
$errors   = [];
$salaryRecord = null;
$previousPayments = [];

// Load a specific salary record if salary_id given
if ($salaryId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT ts.*, t.teacher_name, t.subject, t.phone, t.email
            FROM teacher_salaries ts
            JOIN teachers t ON ts.teacher_id = t.id
            WHERE ts.id = ?
            LIMIT 1
        ");
        $stmt->execute([$salaryId]);
        $salaryRecord = $stmt->fetch();

        if ($salaryRecord) {
            $payHistStmt = $pdo->prepare("
                SELECT * FROM teacher_salary_payments
                WHERE salary_id = ?
                ORDER BY payment_date DESC, id DESC
            ");
            $payHistStmt->execute([$salaryId]);
            $previousPayments = $payHistStmt->fetchAll();
        }
    } catch (PDOException $e) {
        set_flash('danger', 'Error loading record: ' . $e->getMessage());
    }
}

// Handle POST
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postSalaryId  = (int)($_POST['salary_id'] ?? 0);
    $payAmount     = (float)($_POST['pay_amount'] ?? 0);
    $paymentDate   = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');
    $referenceNo   = trim($_POST['reference_no'] ?? '');
    $remarks       = trim($_POST['remarks'] ?? '');

    if ($postSalaryId <= 0) {
        $errors[] = 'Invalid salary record selected.';
    }
    if ($payAmount <= 0) {
        $errors[] = 'Payment amount must be greater than zero.';
    }
    if (empty($paymentDate)) {
        $errors[] = 'Payment date is required.';
    }
    if (empty($paymentMethod)) {
        $errors[] = 'Payment method is required.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $lockStmt = $pdo->prepare("SELECT * FROM teacher_salaries WHERE id = ? FOR UPDATE");
            $lockStmt->execute([$postSalaryId]);
            $rec = $lockStmt->fetch();

            if (!$rec) {
                $pdo->rollBack();
                $errors[] = 'Salary record not found.';
            } elseif ($rec['payment_status'] === 'Paid' || (float)$rec['remaining_amount'] <= 0) {
                $pdo->rollBack();
                $errors[] = 'This salary has already been fully paid.';
            } else {
                $prevPaid = (float)$rec['paid_amount'];
                $prevDue  = (float)$rec['remaining_amount'];

                if ($payAmount > $prevDue) {
                    $payAmount = $prevDue; // cap payment to remaining due balance
                }

                $newPaid      = $prevPaid + $payAmount;
                $newRemaining = (float)$rec['net_salary'] - $newPaid;
                if ($newRemaining < 0) $newRemaining = 0;

                // Determine new status accurately
                if ($newRemaining <= 0) {
                    $newStatus = 'Paid';
                    $newRemaining = 0;
                } elseif ($newPaid > 0) {
                    $newStatus = 'Partial';
                } else {
                    $newStatus = 'Unpaid';
                }

                // Update teacher_salaries master record
                $updStmt = $pdo->prepare("
                    UPDATE teacher_salaries SET
                        paid_amount = ?,
                        remaining_amount = ?,
                        payment_status = ?,
                        payment_method = ?,
                        payment_date = ?,
                        reference_no = ?,
                        remarks = ?,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $updStmt->execute([
                    $newPaid,
                    $newRemaining,
                    $newStatus,
                    $paymentMethod,
                    $paymentDate,
                    $referenceNo,
                    $remarks,
                    $postSalaryId
                ]);

                // Insert into teacher_salary_payments transaction log
                $adminInfo = get_logged_in_admin();
                $adminName = $adminInfo['name'] ?? 'Admin';

                $payStmt = $pdo->prepare("
                    INSERT INTO teacher_salary_payments
                        (salary_id, teacher_id, amount_paid, previous_paid, previous_due,
                         payment_date, payment_method, reference_no, remarks, paid_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?)
                ");
                $payStmt->execute([
                    $postSalaryId,
                    $rec['teacher_id'],
                    $payAmount,
                    $prevPaid,
                    $prevDue,
                    $paymentDate,
                    $paymentMethod,
                    $referenceNo,
                    $remarks,
                    $adminName
                ]);

                $pdo->commit();

                $statusLabel = $newStatus === 'Paid' ? 'Fully Paid' : 'Partially Paid (Remaining: Rs. ' . number_format($newRemaining) . ')';
                set_flash('success', "Payment of Rs. " . number_format($payAmount) . " recorded successfully. Status: {$statusLabel}.");
                header('Location: ' . BASE_URL . '/payroll/records.php');
                exit;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }

    // Reload record for re-display if errors
    if (!empty($errors) && $postSalaryId > 0) {
        $stmt2 = $pdo->prepare("
            SELECT ts.*, t.teacher_name, t.subject, t.phone, t.email
            FROM teacher_salaries ts JOIN teachers t ON ts.teacher_id=t.id
            WHERE ts.id = ? LIMIT 1
        ");
        $stmt2->execute([$postSalaryId]);
        $salaryRecord = $stmt2->fetch();
        $salaryId = $postSalaryId;
    }
}

// For finding salaries when no specific ID is given
$searchTeacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
$searchMonth     = trim($_GET['salary_month'] ?? '');
$pendingRecords  = [];
$allTeachers     = [];

try {
    $allTeachers = $pdo->query("SELECT id, teacher_name, subject FROM teachers WHERE status='Active' ORDER BY teacher_name")->fetchAll();

    if (!$salaryRecord) {
        $where = ["ts.payment_status != 'Paid'"];
        $params = [];
        if ($searchTeacherId > 0) {
            $where[] = 'ts.teacher_id = ?';
            $params[] = $searchTeacherId;
        }
        if ($searchMonth !== '') {
            $where[] = 'ts.salary_month = ?';
            $params[] = $searchMonth;
        }
        $whereSQL = implode(' AND ', $where);

        $pendStmt = $pdo->prepare("
            SELECT ts.*, t.teacher_name, t.subject
            FROM teacher_salaries ts
            JOIN teachers t ON ts.teacher_id = t.id
            WHERE {$whereSQL}
            ORDER BY ts.salary_month DESC, t.teacher_name ASC
            LIMIT 50
        ");
        $pendStmt->execute($params);
        $pendingRecords = $pendStmt->fetchAll();
    }
} catch (PDOException $e) {
    $allTeachers = [];
    $pendingRecords = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="card" style="margin-bottom:24px;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;">
        <div>
            <h2 style="font-size:1.35rem;font-weight:800;color:var(--dark);margin:0;">
                <i class="fa-solid fa-hand-holding-dollar" style="color:var(--primary);margin-right:8px;"></i>
                Pay Teacher Salary
            </h2>
            <p style="margin:4px 0 0;color:var(--text-muted);font-size:.88rem;">
                Process full or partial teacher salary payments with payment receipt logging.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL ?>/payroll/records.php" class="btn btn-secondary">
                <i class="fa-solid fa-table-list"></i> Salary Records
            </a>
            <a href="<?= BASE_URL ?>/payroll/dashboard.php" class="btn btn-primary">
                <i class="fa-solid fa-gauge-high"></i> Dashboard
            </a>
        </div>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger alert-dismissible" role="alert">
        <i class="fa-solid fa-circle-exclamation alert-icon"></i>
        <div class="alert-text">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="alert-close" onclick="this.parentElement.remove();">&times;</button>
    </div>
<?php endif; ?>

<?php if ($salaryRecord): ?>
    <!-- Active Payment Form -->
    <div class="card" style="margin-bottom:24px;">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-money-bill-wave"></i>
                <span>Disburse Salary Payment</span>
            </div>
            <a href="<?= BASE_URL ?>/payroll/pay.php" class="btn btn-sm btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Change Teacher
            </a>
        </div>

        <div style="padding:24px;">
            <!-- Summary Information Box -->
            <div style="background:var(--light,#f8f9fa);border-radius:10px;padding:18px 22px;margin-bottom:24px;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;border:1px solid var(--border);">
                <div>
                    <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Teacher</div>
                    <div style="font-weight:800;font-size:1.05rem;color:var(--dark);"><?= e($salaryRecord['teacher_name']) ?></div>
                    <div style="font-size:.8rem;color:var(--text-muted);"><?= e($salaryRecord['subject']) ?></div>
                </div>
                <div>
                    <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Salary Month</div>
                    <div style="font-weight:800;font-size:1.05rem;color:var(--primary);"><?= date('F Y', strtotime($salaryRecord['salary_month'] . '-01')) ?></div>
                    <div style="font-size:.8rem;color:var(--text-muted);"><?= e($salaryRecord['salary_month']) ?></div>
                </div>
                <div>
                    <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Total Net Salary</div>
                    <div style="font-weight:800;font-size:1.15rem;color:var(--dark);">Rs. <?= number_format($salaryRecord['net_salary']) ?></div>
                </div>
                <div>
                    <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Previously Paid</div>
                    <div style="font-weight:800;font-size:1.15rem;color:var(--success);">Rs. <?= number_format($salaryRecord['paid_amount']) ?></div>
                </div>
                <div>
                    <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Remaining Balance</div>
                    <div style="font-weight:800;font-size:1.25rem;color:var(--danger);" id="remainingDisplay">
                        Rs. <?= number_format($salaryRecord['remaining_amount']) ?>
                    </div>
                </div>
                <div>
                    <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Current Status</div>
                    <?php
                    $bc = $salaryRecord['payment_status'] === 'Paid' ? 'badge-success' :
                         ($salaryRecord['payment_status'] === 'Partial' ? 'badge-warning' : 'badge-secondary');
                    $bl = $salaryRecord['payment_status'] === 'Partial' ? 'Partially Paid' : $salaryRecord['payment_status'];
                    ?>
                    <div style="margin-top:4px;"><span class="badge <?= $bc ?>"><?= e($bl) ?></span></div>
                </div>
            </div>

            <?php if ($salaryRecord['payment_status'] === 'Paid' || (float)$salaryRecord['remaining_amount'] <= 0): ?>
                <div class="alert alert-success" role="alert" style="margin-bottom:20px;">
                    <i class="fa-solid fa-circle-check alert-icon"></i>
                    <div class="alert-text">
                        This salary has already been <strong>fully paid</strong>. No outstanding balance remains.
                    </div>
                </div>
                <div class="action-buttons">
                    <a href="<?= BASE_URL ?>/payroll/slip.php?id=<?= (int)$salaryRecord['id'] ?>" class="btn btn-primary" target="_blank">
                        <i class="fa-solid fa-print"></i> View / Print Salary Slip
                    </a>
                    <a href="<?= BASE_URL ?>/payroll/records.php" class="btn btn-secondary">
                        <i class="fa-solid fa-arrow-left"></i> Back to Records
                    </a>
                </div>
            <?php else: ?>
                <!-- Payment Submission Form -->
                <form method="POST" action="<?= BASE_URL ?>/payroll/pay.php">
                    <input type="hidden" name="salary_id" value="<?= (int)$salaryRecord['id'] ?>">

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:20px;margin-bottom:20px;">
                        <div>
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                                <label style="font-weight:700;font-size:.9rem;margin:0;">
                                    Payment Amount (Rs.) <span style="color:var(--danger);">*</span>
                                </label>
                                <button type="button" style="background:none;border:none;color:var(--primary);font-size:.78rem;font-weight:700;cursor:pointer;text-decoration:underline;"
                                        onclick="fillFullAmount(<?= (float)$salaryRecord['remaining_amount'] ?>)">
                                    Pay Full Due
                                </button>
                            </div>
                            <input type="number" name="pay_amount" id="payAmountInput" class="form-control"
                                   min="1" max="<?= (float)$salaryRecord['remaining_amount'] ?>" step="1" required
                                   value="<?= (float)$salaryRecord['remaining_amount'] ?>"
                                   placeholder="Enter payment amount">
                            <div style="font-size:.75rem;color:var(--text-muted);margin-top:4px;">
                                Maximum remaining payable: <strong>Rs. <?= number_format($salaryRecord['remaining_amount']) ?></strong>
                            </div>
                        </div>

                        <div>
                            <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                                Payment Date <span style="color:var(--danger);">*</span>
                            </label>
                            <input type="date" name="payment_date" class="form-control" required value="<?= date('Y-m-d') ?>">
                        </div>

                        <div>
                            <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                                Payment Method <span style="color:var(--danger);">*</span>
                            </label>
                            <select name="payment_method" class="form-control" required>
                                <option value="Cash">Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>

                        <div>
                            <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Reference / Cheque / Trx No.</label>
                            <input type="text" name="reference_no" class="form-control" placeholder="e.g. TRX-98712 (optional)" maxlength="100">
                        </div>
                    </div>

                    <div style="margin-bottom:24px;">
                        <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Remarks / Note</label>
                        <textarea name="remarks" class="form-control" rows="2" placeholder="Optional payment remarks..."></textarea>
                    </div>

                    <div class="action-buttons">
                        <button type="submit" class="btn btn-primary" style="font-size:1rem;padding:11px 32px;">
                            <i class="fa-solid fa-money-bill-wave"></i> Confirm & Save Payment
                        </button>
                        <a href="<?= BASE_URL ?>/payroll/records.php" class="btn btn-secondary">
                            <i class="fa-solid fa-xmark"></i> Cancel
                        </a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Prior Payments for this Salary Record -->
    <?php if (!empty($previousPayments)): ?>
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Payment History for This Salary (<?= count($previousPayments) ?> Transaction(s))</span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Receipt ID</th>
                            <th>Date</th>
                            <th style="text-align:right;">Amount Paid</th>
                            <th style="text-align:right;">Prev Paid</th>
                            <th style="text-align:right;">Prev Due</th>
                            <th>Method</th>
                            <th>Reference</th>
                            <th>Remarks</th>
                            <th>Processed By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($previousPayments as $pp): ?>
                            <tr>
                                <td style="font-weight:700;">#REC-<?= sprintf('%05d', $pp['id']) ?></td>
                                <td><?= date('d M Y', strtotime($pp['payment_date'])) ?></td>
                                <td style="text-align:right;font-weight:800;color:var(--success);">Rs. <?= number_format($pp['amount_paid']) ?></td>
                                <td style="text-align:right;">Rs. <?= number_format($pp['previous_paid']) ?></td>
                                <td style="text-align:right;color:var(--danger);">Rs. <?= number_format($pp['previous_due']) ?></td>
                                <td><span class="badge badge-info"><?= e($pp['payment_method']) ?></span></td>
                                <td><?= e($pp['reference_no'] ?: '—') ?></td>
                                <td><?= e($pp['remarks'] ?: '—') ?></td>
                                <td><?= e($pp['paid_by']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

<?php else: ?>
    <!-- Salary Search / Selection view -->
    <div class="card" style="margin-bottom:24px;">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-magnifying-glass"></i>
                <span>Find Pending Salary to Pay</span>
            </div>
        </div>
        <div style="padding:20px;">
            <form method="GET" action="<?= BASE_URL ?>/payroll/pay.php">
                <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end;">
                    <div style="flex:1;min-width:200px;">
                        <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:6px;">Filter by Teacher</label>
                        <select name="teacher_id" class="form-control">
                            <option value="">All Teachers</option>
                            <?php foreach ($allTeachers as $t): ?>
                                <option value="<?= (int)$t['id'] ?>" <?= $searchTeacherId == $t['id'] ? 'selected' : '' ?>>
                                    <?= e($t['teacher_name']) ?> (<?= e($t['subject']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:6px;">Salary Month (YYYY-MM)</label>
                        <input type="month" name="salary_month" class="form-control" value="<?= e($searchMonth) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-filter"></i> Filter Pending
                    </button>
                    <?php if ($searchTeacherId || $searchMonth): ?>
                        <a href="<?= BASE_URL ?>/payroll/pay.php" class="btn btn-secondary">
                            <i class="fa-solid fa-rotate-left"></i> Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Pending / Partial Salaries Table -->
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-clock"></i>
                <span>Pending & Partially Paid Salaries</span>
            </div>
            <span class="badge badge-warning" style="font-size:.82rem;padding:5px 12px;">
                <?= count($pendingRecords) ?> Pending Disbursal
            </span>
        </div>

        <?php if (empty($pendingRecords)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i class="fa-solid fa-circle-check"></i></div>
                <h4 class="empty-state-title">No Pending Salaries!</h4>
                <p class="empty-state-text">
                    All generated salaries have been fully paid, or no salary records match your filter.
                </p>
                <a href="<?= BASE_URL ?>/payroll/generate.php" class="btn btn-primary">
                    <i class="fa-solid fa-file-invoice-dollar"></i> Generate Next Month
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Teacher</th>
                            <th style="text-align:center;">Month</th>
                            <th style="text-align:right;">Net Salary</th>
                            <th style="text-align:right;">Paid So Far</th>
                            <th style="text-align:right;">Remaining Due</th>
                            <th style="text-align:center;">Payment Status</th>
                            <th style="text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingRecords as $pr): ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700;"><?= e($pr['teacher_name']) ?></div>
                                    <div style="font-size:.75rem;color:var(--text-muted);"><?= e($pr['subject']) ?></div>
                                </td>
                                <td style="text-align:center;font-weight:600;white-space:nowrap;">
                                    <?= date('M Y', strtotime($pr['salary_month'] . '-01')) ?>
                                </td>
                                <td style="text-align:right;font-weight:700;">Rs. <?= number_format($pr['net_salary']) ?></td>
                                <td style="text-align:right;color:var(--success);font-weight:600;">Rs. <?= number_format($pr['paid_amount']) ?></td>
                                <td style="text-align:right;color:var(--danger);font-weight:800;font-size:1.02rem;">
                                    Rs. <?= number_format($pr['remaining_amount']) ?>
                                </td>
                                <td style="text-align:center;">
                                    <?php
                                    $pClass = $pr['payment_status'] === 'Partial' ? 'badge-warning' : 'badge-secondary';
                                    $pText = $pr['payment_status'] === 'Partial' ? 'Partially Paid' : 'Unpaid';
                                    ?>
                                    <span class="badge <?= $pClass ?>"><?= $pText ?></span>
                                </td>
                                <td style="text-align:right;">
                                    <div class="action-buttons" style="justify-content:flex-end;">
                                        <a href="<?= BASE_URL ?>/payroll/pay.php?salary_id=<?= (int)$pr['id'] ?>"
                                           class="btn btn-sm btn-success" style="background:var(--success);border-color:var(--success);">
                                            <i class="fa-solid fa-hand-holding-dollar"></i> Pay Now
                                        </a>
                                        <a href="<?= BASE_URL ?>/payroll/edit.php?id=<?= (int)$pr['id'] ?>" class="btn btn-sm btn-warning">
                                            <i class="fa-solid fa-pen-to-square"></i>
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
<?php endif; ?>

<script>
function fillFullAmount(rem) {
    const input = document.getElementById('payAmountInput');
    if (input) {
        input.value = rem;
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
