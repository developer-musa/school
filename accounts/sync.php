<?php
/**
 * School Management System - Safe Fee & Payroll Accounting Synchronization
 * Explicitly links student fees and teacher salaries to the general ledger without duplicate counting
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Fee & Payroll Synchronization';
$activePage = 'accounts_sync';

// Ensure CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// -------------------------------------------------------------
// POST Handlers: Import Fee Payments or Salary Payments
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        set_flash('danger', 'Security token mismatch. Please try again.');
        header('Location: ' . BASE_URL . '/accounts/sync.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $adminInfo = get_logged_in_admin();
    $recordedBy = $adminInfo['name'] ?? 'Admin';

    // 1. IMPORT STUDENT FEES TO INCOME
    if ($action === 'import_fees') {
        $selectedIds = $_POST['fee_payment_ids'] ?? [];
        if (!is_array($selectedIds) || empty($selectedIds)) {
            set_flash('warning', 'No fee payments selected for import.');
            header('Location: ' . BASE_URL . '/accounts/sync.php');
            exit;
        }

        $importedCount = 0;
        $skippedCount  = 0;

        try {
            $pdo->beginTransaction();

            // Find or get category ID for Admission Income / Student Fees
            $catId = null;
            $catStmt = $pdo->prepare("SELECT id FROM school_account_categories WHERE type = 'Income' AND name = 'Admission Income' LIMIT 1");
            $catStmt->execute();
            $catRow = $catStmt->fetch();
            if ($catRow) {
                $catId = (int)$catRow['id'];
            }

            $fetchPayStmt = $pdo->prepare("
                SELECT fp.*, s.student_name, s.roll_number, s.class 
                FROM fee_payments fp
                JOIN students s ON fp.student_id = s.id
                WHERE fp.id = ?
            ");

            $checkLinkedStmt = $pdo->prepare("
                SELECT id FROM school_income 
                WHERE source_module = 'fee_payment' AND source_id = ? 
                LIMIT 1
            ");

            $insertIncStmt = $pdo->prepare("
                INSERT INTO school_income (
                    title, category_id, category, amount, transaction_date, 
                    payment_method, received_from, reference_no, description, 
                    source_module, source_id, created_by
                ) VALUES (
                    ?, ?, 'Admission Income', ?, ?, 
                    'Cash', ?, ?, ?, 
                    'fee_payment', ?, ?
                )
            ");

            foreach ($selectedIds as $rawId) {
                $fId = (int)$rawId;
                if ($fId <= 0) continue;

                // Idempotency check: Ensure payment is not already in ledger
                $checkLinkedStmt->execute([$fId]);
                if ($checkLinkedStmt->fetch()) {
                    $skippedCount++;
                    continue;
                }

                $fetchPayStmt->execute([$fId]);
                $pay = $fetchPayStmt->fetch();
                if (!$pay) continue;

                $title = "Student Fee: " . $pay['student_name'] . " (" . $pay['class'] . ")";
                $receivedFrom = $pay['student_name'] . " (Roll: " . $pay['roll_number'] . ")";
                $refNo = "FEE-PAY-" . $pay['id'];
                $desc = "Imported from Student Fee Management. Payment ID #" . $pay['id'] . ". " . ($pay['remarks'] ? 'Note: ' . $pay['remarks'] : '');

                $insertIncStmt->execute([
                    $title,
                    $catId,
                    (float)$pay['amount_paid'],
                    $pay['payment_date'],
                    $receivedFrom,
                    $refNo,
                    $desc,
                    $fId,
                    $recordedBy
                ]);

                $importedCount++;
            }

            $pdo->commit();

            if ($importedCount > 0) {
                set_flash('success', "Successfully imported {$importedCount} student fee payment(s) into School Income ledger. Duplicate prevention skipped {$skippedCount} record(s).");
            } else {
                set_flash('info', "No new records imported ({$skippedCount} were already accounted for in the ledger).");
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Error importing fee payments: ' . $e->getMessage());
        }

        header('Location: ' . BASE_URL . '/accounts/sync.php');
        exit;

    // 2. IMPORT TEACHER SALARY PAYMENTS TO EXPENSES
    } elseif ($action === 'import_salaries') {
        $selectedIds = $_POST['salary_payment_ids'] ?? [];
        if (!is_array($selectedIds) || empty($selectedIds)) {
            set_flash('warning', 'No salary payments selected for import.');
            header('Location: ' . BASE_URL . '/accounts/sync.php');
            exit;
        }

        $importedCount = 0;
        $skippedCount  = 0;

        try {
            $pdo->beginTransaction();

            $catId = null;
            $catStmt = $pdo->prepare("SELECT id FROM school_account_categories WHERE type = 'Expense' AND name = 'Teacher Salary' LIMIT 1");
            $catStmt->execute();
            $catRow = $catStmt->fetch();
            if ($catRow) {
                $catId = (int)$catRow['id'];
            }

            $fetchSalStmt = $pdo->prepare("
                SELECT sp.*, t.teacher_name, t.subject, ts.salary_month 
                FROM teacher_salary_payments sp
                JOIN teachers t ON sp.teacher_id = t.id
                JOIN teacher_salaries ts ON sp.salary_id = ts.id
                WHERE sp.id = ?
            ");

            $checkLinkedStmt = $pdo->prepare("
                SELECT id FROM school_expenses 
                WHERE source_module = 'payroll_payment' AND source_id = ? 
                LIMIT 1
            ");

            $insertExpStmt = $pdo->prepare("
                INSERT INTO school_expenses (
                    title, category_id, category, amount, expense_date, 
                    payment_method, paid_to, reference_no, description, 
                    source_module, source_id, created_by
                ) VALUES (
                    ?, ?, 'Teacher Salary', ?, ?, 
                    ?, ?, ?, ?, 
                    'payroll_payment', ?, ?
                )
            ");

            foreach ($selectedIds as $rawId) {
                $sId = (int)$rawId;
                if ($sId <= 0) continue;

                // Idempotency check: Ensure payment is not already in ledger
                $checkLinkedStmt->execute([$sId]);
                if ($checkLinkedStmt->fetch()) {
                    $skippedCount++;
                    continue;
                }

                $fetchSalStmt->execute([$sId]);
                $sal = $fetchSalStmt->fetch();
                if (!$sal) continue;

                $method = in_array($sal['payment_method'], ['Cash', 'Bank Transfer', 'Other']) ? $sal['payment_method'] : 'Cash';
                $title = "Teacher Salary: " . $sal['teacher_name'] . " (" . $sal['salary_month'] . ")";
                $paidTo = $sal['teacher_name'] . " (" . $sal['subject'] . ")";
                $refNo = $sal['reference_no'] ?: ("SAL-PAY-" . $sal['id']);
                $desc = "Imported from Teacher Salary & Payroll module. Payment ID #" . $sal['id'] . ". Month: " . $sal['salary_month'] . ". " . ($sal['remarks'] ? 'Note: ' . $sal['remarks'] : '');

                $insertExpStmt->execute([
                    $title,
                    $catId,
                    (float)$sal['amount_paid'],
                    $sal['payment_date'],
                    $method,
                    $paidTo,
                    $refNo,
                    $desc,
                    $sId,
                    $recordedBy
                ]);

                $importedCount++;
            }

            $pdo->commit();

            if ($importedCount > 0) {
                set_flash('success', "Successfully imported {$importedCount} teacher salary payment(s) into School Expenses ledger. Duplicate prevention skipped {$skippedCount} record(s).");
            } else {
                set_flash('info', "No new records imported ({$skippedCount} were already accounted for in the ledger).");
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Error importing salary payments: ' . $e->getMessage());
        }

        header('Location: ' . BASE_URL . '/accounts/sync.php');
        exit;
    }
}

// -------------------------------------------------------------
// Data Fetching: Unlinked vs. Linked Statistics
// -------------------------------------------------------------
try {
    // 1. Fee Payments Data
    $totalFeePayments = (int)$pdo->query("SELECT COUNT(*) FROM fee_payments")->fetchColumn();
    $linkedFeePayments = (int)$pdo->query("SELECT COUNT(*) FROM school_income WHERE source_module = 'fee_payment'")->fetchColumn();

    $unlinkedFeesStmt = $pdo->query("
        SELECT fp.*, s.student_name, s.roll_number, s.class 
        FROM fee_payments fp
        JOIN students s ON fp.student_id = s.id
        WHERE fp.id NOT IN (
            SELECT source_id FROM school_income WHERE source_module = 'fee_payment' AND source_id IS NOT NULL
        )
        ORDER BY fp.payment_date DESC, fp.id DESC
        LIMIT 50
    ");
    $unlinkedFeePayments = $unlinkedFeesStmt->fetchAll();

    // 2. Teacher Salary Payments Data
    $totalSalaryPayments = (int)$pdo->query("SELECT COUNT(*) FROM teacher_salary_payments")->fetchColumn();
    $linkedSalaryPayments = (int)$pdo->query("SELECT COUNT(*) FROM school_expenses WHERE source_module = 'payroll_payment'")->fetchColumn();

    $unlinkedSalStmt = $pdo->query("
        SELECT sp.*, t.teacher_name, t.subject, ts.salary_month 
        FROM teacher_salary_payments sp
        JOIN teachers t ON sp.teacher_id = t.id
        JOIN teacher_salaries ts ON sp.salary_id = ts.id
        WHERE sp.id NOT IN (
            SELECT source_id FROM school_expenses WHERE source_module = 'payroll_payment' AND source_id IS NOT NULL
        )
        ORDER BY sp.payment_date DESC, sp.id DESC
        LIMIT 50
    ");
    $unlinkedSalaryPayments = $unlinkedSalStmt->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Error querying sync status: ' . $e->getMessage());
    $totalFeePayments = $linkedFeePayments = 0;
    $totalSalaryPayments = $linkedSalaryPayments = 0;
    $unlinkedFeePayments = $unlinkedSalaryPayments = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Header -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-rotate" style="color: var(--primary); margin-right: 8px;"></i>
                Duplicate-Safe Fee & Payroll Synchronization
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: .88rem;">
                Optionally link existing student fee payments and teacher salary payments into the general accounts ledger.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/accounts/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Dashboard
            </a>
        </div>
    </div>
</div>

<!-- Integration Safeguards Notice Banner -->
<div class="card" style="margin-bottom: 24px; border-left: 4px solid #3b82f6; background: #f0f9ff;">
    <div style="display: flex; gap: 12px; align-items: flex-start;">
        <i class="fa-solid fa-shield-halved" style="color: #2563eb; font-size: 1.5rem; margin-top: 2px;"></i>
        <div>
            <h4 style="margin: 0 0 4px 0; color: #1e40af; font-size: 1rem; font-weight: 700;">
                Duplicate Accounting Safeguards in Effect
            </h4>
            <ul style="margin: 0; padding-left: 20px; font-size: 0.85rem; color: #1e3a8a; line-height: 1.6;">
                <li>Transactions are never automatically duplicated or double-counted.</li>
                <li>Importing fee or payroll records links each transaction uniquely using its source ID.</li>
                <li>If an accounting entry is subsequently edited or deleted in Accounts, the originating student fee payment or teacher payroll record is <strong>never modified or deleted</strong>.</li>
            </ul>
        </div>
    </div>
</div>

<!-- Overview Status Cards -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <!-- Student Fee Status -->
    <div class="card" style="padding: 16px; border-left: 4px solid #10b981;">
        <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #10b981;">Student Fee Payments</span>
        <div style="display: flex; justify-content: space-between; align-items: baseline; margin-top: 6px;">
            <h3 style="font-size: 1.45rem; font-weight: 800; color: var(--dark); margin: 0;">
                <?= $linkedFeePayments; ?> / <?= $totalFeePayments; ?>
            </h3>
            <span class="badge" style="background: <?= (count($unlinkedFeePayments) === 0) ? '#dcfce7; color: #15803d;' : '#fef3c7; color: #b45309;'; ?>">
                <?= count($unlinkedFeePayments); ?> unlinked
            </span>
        </div>
        <small style="color: var(--text-muted); font-size: 0.78rem;">payments accounted for in Accounts ledger</small>
    </div>

    <!-- Teacher Salary Status -->
    <div class="card" style="padding: 16px; border-left: 4px solid #ef4444;">
        <span style="font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #ef4444;">Teacher Salary Payments</span>
        <div style="display: flex; justify-content: space-between; align-items: baseline; margin-top: 6px;">
            <h3 style="font-size: 1.45rem; font-weight: 800; color: var(--dark); margin: 0;">
                <?= $linkedSalaryPayments; ?> / <?= $totalSalaryPayments; ?>
            </h3>
            <span class="badge" style="background: <?= (count($unlinkedSalaryPayments) === 0) ? '#dcfce7; color: #15803d;' : '#fef3c7; color: #b45309;'; ?>">
                <?= count($unlinkedSalaryPayments); ?> unlinked
            </span>
        </div>
        <small style="color: var(--text-muted); font-size: 0.78rem;">disbursements accounted for in Accounts ledger</small>
    </div>
</div>

<!-- Section 1: Unlinked Student Fee Payments -->
<div class="card" style="margin-bottom: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h3 style="font-size: 1.15rem; font-weight: 700; color: #047857; margin: 0;">
                <i class="fa-solid fa-graduation-cap" style="margin-right: 6px;"></i>
                Unlinked Student Fee Payments (<?= count($unlinkedFeePayments); ?>)
            </h3>
            <p style="margin: 2px 0 0; color: var(--text-muted); font-size: 0.82rem;">
                Fee receipts that are currently in the Fee Module but not yet included in the School Accounts ledger.
            </p>
        </div>
        <?php if (!empty($unlinkedFeePayments)): ?>
            <button type="button" class="btn btn-sm btn-success" style="background: #10b981; border-color: #10b981;" onclick="submitFeeImportForm();">
                <i class="fa-solid fa-file-import"></i> Import Selected to Income
            </button>
        <?php endif; ?>
    </div>

    <?php if (empty($unlinkedFeePayments)): ?>
        <div style="padding: 30px; text-align: center; color: var(--text-muted);">
            <i class="fa-solid fa-circle-check" style="color: #10b981; font-size: 2rem; margin-bottom: 8px; display: block;"></i>
            All student fee payments are synchronized with the Accounts ledger. No unlinked payments found.
        </div>
    <?php else: ?>
        <form method="POST" action="<?= BASE_URL; ?>/accounts/sync.php" id="feeImportForm">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="import_fees">

            <div class="table-responsive">
                <table class="data-table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th style="padding: 10px; width: 40px; text-align: center;">
                                <input type="checkbox" id="selectAllFees" onclick="toggleSelectAll('feeImportForm', 'fee_payment_ids[]', this.checked);" checked>
                            </th>
                            <th style="padding: 10px;">Payment ID</th>
                            <th style="padding: 10px;">Date</th>
                            <th style="padding: 10px;">Student Name</th>
                            <th style="padding: 10px;">Class & Roll</th>
                            <th style="padding: 10px; text-align: right;">Amount Paid</th>
                            <th style="padding: 10px;">Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($unlinkedFeePayments as $fp): ?>
                            <tr>
                                <td style="padding: 10px; text-align: center;">
                                    <input type="checkbox" name="fee_payment_ids[]" value="<?= (int)$fp['id']; ?>" checked>
                                </td>
                                <td style="padding: 10px; font-weight: 700; color: var(--text-muted);">#<?= (int)$fp['id']; ?></td>
                                <td style="padding: 10px; font-size: 0.85rem;"><?= format_school_date($fp['payment_date']); ?></td>
                                <td style="padding: 10px; font-weight: 600; color: var(--dark);"><?= e($fp['student_name']); ?></td>
                                <td style="padding: 10px; font-size: 0.85rem;"><?= e($fp['class']); ?> &bull; Roll: <?= e($fp['roll_number']); ?></td>
                                <td style="padding: 10px; text-align: right; font-weight: 700; color: #10b981;">
                                    <?= format_currency_pkr($fp['amount_paid']); ?>
                                </td>
                                <td style="padding: 10px; font-size: 0.82rem; color: var(--text-muted);"><?= e($fp['remarks'] ?? '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="padding: 14px 0 0; display: flex; justify-content: flex-end;">
                <button type="submit" class="btn btn-success" style="background: #10b981; border-color: #10b981;">
                    <i class="fa-solid fa-file-import"></i> Import Selected Student Fees to Income
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<!-- Section 2: Unlinked Teacher Salary Payments -->
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h3 style="font-size: 1.15rem; font-weight: 700; color: #b91c1c; margin: 0;">
                <i class="fa-solid fa-chalkboard-user" style="margin-right: 6px;"></i>
                Unlinked Teacher Salary Payments (<?= count($unlinkedSalaryPayments); ?>)
            </h3>
            <p style="margin: 2px 0 0; color: var(--text-muted); font-size: 0.82rem;">
                Salary disbursements in the Payroll Module not yet included in the School Accounts ledger.
            </p>
        </div>
        <?php if (!empty($unlinkedSalaryPayments)): ?>
            <button type="button" class="btn btn-sm btn-danger" style="background: #ef4444; border-color: #ef4444;" onclick="submitSalaryImportForm();">
                <i class="fa-solid fa-file-import"></i> Import Selected to Expenses
            </button>
        <?php endif; ?>
    </div>

    <?php if (empty($unlinkedSalaryPayments)): ?>
        <div style="padding: 30px; text-align: center; color: var(--text-muted);">
            <i class="fa-solid fa-circle-check" style="color: #10b981; font-size: 2rem; margin-bottom: 8px; display: block;"></i>
            All teacher payroll disbursements are synchronized with the Accounts ledger. No unlinked payments found.
        </div>
    <?php else: ?>
        <form method="POST" action="<?= BASE_URL; ?>/accounts/sync.php" id="salaryImportForm">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="import_salaries">

            <div class="table-responsive">
                <table class="data-table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th style="padding: 10px; width: 40px; text-align: center;">
                                <input type="checkbox" id="selectAllSalaries" onclick="toggleSelectAll('salaryImportForm', 'salary_payment_ids[]', this.checked);" checked>
                            </th>
                            <th style="padding: 10px;">Payment ID</th>
                            <th style="padding: 10px;">Date</th>
                            <th style="padding: 10px;">Teacher Name</th>
                            <th style="padding: 10px;">Subject & Month</th>
                            <th style="padding: 10px;">Method</th>
                            <th style="padding: 10px; text-align: right;">Amount Paid</th>
                            <th style="padding: 10px;">Ref #</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($unlinkedSalaryPayments as $sp): ?>
                            <tr>
                                <td style="padding: 10px; text-align: center;">
                                    <input type="checkbox" name="salary_payment_ids[]" value="<?= (int)$sp['id']; ?>" checked>
                                </td>
                                <td style="padding: 10px; font-weight: 700; color: var(--text-muted);">#<?= (int)$sp['id']; ?></td>
                                <td style="padding: 10px; font-size: 0.85rem;"><?= format_school_date($sp['payment_date']); ?></td>
                                <td style="padding: 10px; font-weight: 600; color: var(--dark);"><?= e($sp['teacher_name']); ?></td>
                                <td style="padding: 10px; font-size: 0.85rem;"><?= e($sp['subject']); ?> &bull; Month: <?= e($sp['salary_month']); ?></td>
                                <td style="padding: 10px; font-size: 0.85rem;"><?= e($sp['payment_method']); ?></td>
                                <td style="padding: 10px; text-align: right; font-weight: 700; color: #ef4444;">
                                    <?= format_currency_pkr($sp['amount_paid']); ?>
                                </td>
                                <td style="padding: 10px; font-size: 0.82rem; color: var(--text-muted);"><?= e($sp['reference_no'] ?? '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="padding: 14px 0 0; display: flex; justify-content: flex-end;">
                <button type="submit" class="btn btn-danger" style="background: #ef4444; border-color: #ef4444;">
                    <i class="fa-solid fa-file-import"></i> Import Selected Teacher Salaries to Expenses
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<script>
function toggleSelectAll(formId, inputName, isChecked) {
    const form = document.getElementById(formId);
    if (!form) return;
    const checkboxes = form.querySelectorAll(`input[name="${inputName}"]`);
    checkboxes.forEach(cb => cb.checked = isChecked);
}

function submitFeeImportForm() {
    const form = document.getElementById('feeImportForm');
    if (form) form.submit();
}

function submitSalaryImportForm() {
    const form = document.getElementById('salaryImportForm');
    if (form) form.submit();
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
