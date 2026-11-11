<?php
/**
 * School Management System - Edit Income Record
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Edit Income Record';
$activePage = 'accounts_income_records';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('danger', 'Invalid income record ID specified.');
    header('Location: ' . BASE_URL . '/accounts/income_records.php');
    exit;
}

// Ensure CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fetch existing record
$stmt = $pdo->prepare("SELECT * FROM school_income WHERE id = ?");
$stmt->execute([$id]);
$record = $stmt->fetch();

if (!$record) {
    set_flash('danger', 'Income record not found.');
    header('Location: ' . BASE_URL . '/accounts/income_records.php');
    exit;
}

$errors = [];
$formData = [
    'title'            => $record['title'],
    'category'         => $record['category'],
    'amount'           => $record['amount'],
    'transaction_date' => $record['transaction_date'],
    'payment_method'   => $record['payment_method'],
    'received_from'    => $record['received_from'],
    'reference_no'     => $record['reference_no'] ?? '',
    'description'      => $record['description'] ?? ''
];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Security token mismatch. Please try again.';
    }

    $formData['title']            = trim($_POST['title'] ?? '');
    $formData['category']         = trim($_POST['category'] ?? '');
    $formData['amount']           = trim($_POST['amount'] ?? '');
    $formData['transaction_date'] = trim($_POST['transaction_date'] ?? '');
    $formData['payment_method']   = trim($_POST['payment_method'] ?? 'Cash');
    $formData['received_from']    = trim($_POST['received_from'] ?? '');
    $formData['reference_no']     = trim($_POST['reference_no'] ?? '');
    $formData['description']      = trim($_POST['description'] ?? '');

    // Validation
    if (empty($formData['title'])) {
        $errors[] = 'Income title is required.';
    }

    if (empty($formData['category'])) {
        $errors[] = 'Please select an income category.';
    }

    if ($formData['amount'] === '' || !is_numeric($formData['amount'])) {
        $errors[] = 'Amount must be a valid numeric value.';
    } elseif ((float)$formData['amount'] <= 0) {
        $errors[] = 'Amount must be greater than zero.';
    }

    if (empty($formData['transaction_date'])) {
        $errors[] = 'Transaction date is required.';
    }

    $validMethods = ['Cash', 'Bank Transfer', 'Other'];
    if (!in_array($formData['payment_method'], $validMethods, true)) {
        $errors[] = 'Invalid payment method selected.';
    }

    if (empty($formData['received_from'])) {
        $errors[] = 'Received From is required.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Find category ID if exists
            $catId = null;
            $catCheck = $pdo->prepare("SELECT id FROM school_account_categories WHERE type = 'Income' AND name = ? LIMIT 1");
            $catCheck->execute([$formData['category']]);
            $foundCat = $catCheck->fetch();
            if ($foundCat) {
                $catId = (int)$foundCat['id'];
            }

            $updateStmt = $pdo->prepare("
                UPDATE school_income SET 
                    title = ?, 
                    category_id = ?, 
                    category = ?, 
                    amount = ?, 
                    transaction_date = ?, 
                    payment_method = ?, 
                    received_from = ?, 
                    reference_no = ?, 
                    description = ?
                WHERE id = ?
            ");

            $updateStmt->execute([
                $formData['title'],
                $catId,
                $formData['category'],
                (float)$formData['amount'],
                $formData['transaction_date'],
                $formData['payment_method'],
                $formData['received_from'],
                $formData['reference_no'] !== '' ? $formData['reference_no'] : null,
                $formData['description'] !== '' ? $formData['description'] : null,
                $id
            ]);

            $pdo->commit();

            set_flash('success', "Income transaction #{$id} updated successfully.");
            header('Location: ' . BASE_URL . '/accounts/income_records.php');
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

$incomeCategories = get_account_categories('Income');

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs / Page Title -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-pen-to-square" style="color: var(--primary); margin-right: 8px;"></i>
                Edit Income Record #<?= str_pad((string)$id, 5, '0', STR_PAD_LEFT); ?>
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: .88rem;">
                Modify transaction details in the accounting ledger.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/accounts/income_records.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Income Records
            </a>
        </div>
    </div>
</div>

<?php if ($record['source_module'] === 'fee_payment'): ?>
    <div class="alert alert-info" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-info alert-icon"></i>
        <div class="alert-text">
            <strong>Linked to Student Fee Payment (#<?= (int)$record['source_id']; ?>):</strong>
            Editing this income entry updates the accounting ledger. It does not alter or recalculate the original student fee receipt or invoice.
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-exclamation alert-icon"></i>
        <div class="alert-text">
            <strong>Please resolve the following errors:</strong>
            <ul style="margin: 6px 0 0; padding-left: 20px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<!-- Main Edit Form -->
<div class="card" style="max-width: 900px; margin: 0 auto 30px;">
    <form method="POST" action="<?= BASE_URL; ?>/accounts/edit_income.php?id=<?= $id; ?>">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-bottom: 20px;">
            <!-- Title -->
            <div class="form-group" style="grid-column: 1 / -1;">
                <label for="title" class="form-label" style="font-weight: 700;">
                    Income Title <span style="color: #ef4444;">*</span>
                </label>
                <input type="text" name="title" id="title" class="form-control" 
                       value="<?= e($formData['title']); ?>" required maxlength="255">
            </div>

            <!-- Category -->
            <div class="form-group">
                <label for="category" class="form-label" style="font-weight: 700;">
                    Income Category <span style="color: #ef4444;">*</span>
                </label>
                <select name="category" id="category" class="form-control" required>
                    <option value="">-- Select Category --</option>
                    <?php foreach ($incomeCategories as $cat): ?>
                        <option value="<?= e($cat['name']); ?>" <?= ($formData['category'] === $cat['name']) ? 'selected' : ''; ?>>
                            <?= e($cat['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Amount (PKR) -->
            <div class="form-group">
                <label for="amount" class="form-label" style="font-weight: 700;">
                    Amount (PKR) <span style="color: #ef4444;">*</span>
                </label>
                <div style="position: relative;">
                    <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-weight: 700; color: var(--text-muted);">Rs.</span>
                    <input type="number" name="amount" id="amount" class="form-control" 
                           placeholder="15000" min="1" step="any" 
                           style="padding-left: 45px;"
                           value="<?= e($formData['amount']); ?>" required>
                </div>
            </div>

            <!-- Transaction Date -->
            <div class="form-group">
                <label for="transaction_date" class="form-label" style="font-weight: 700;">
                    Transaction Date <span style="color: #ef4444;">*</span>
                </label>
                <input type="date" name="transaction_date" id="transaction_date" class="form-control" 
                       value="<?= e($formData['transaction_date']); ?>" required>
            </div>

            <!-- Payment Method -->
            <div class="form-group">
                <label for="payment_method" class="form-label" style="font-weight: 700;">
                    Payment Method <span style="color: #ef4444;">*</span>
                </label>
                <select name="payment_method" id="payment_method" class="form-control" required>
                    <option value="Cash" <?= ($formData['payment_method'] === 'Cash') ? 'selected' : ''; ?>>Cash</option>
                    <option value="Bank Transfer" <?= ($formData['payment_method'] === 'Bank Transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                    <option value="Other" <?= ($formData['payment_method'] === 'Other') ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>

            <!-- Received From -->
            <div class="form-group">
                <label for="received_from" class="form-label" style="font-weight: 700;">
                    Received From <span style="color: #ef4444;">*</span>
                </label>
                <input type="text" name="received_from" id="received_from" class="form-control" 
                       value="<?= e($formData['received_from']); ?>" required maxlength="255">
            </div>

            <!-- Reference Number -->
            <div class="form-group">
                <label for="reference_no" class="form-label" style="font-weight: 700;">
                    Reference Number <small style="color: var(--text-muted); font-weight: normal;">(Optional)</small>
                </label>
                <input type="text" name="reference_no" id="reference_no" class="form-control" 
                       value="<?= e($formData['reference_no']); ?>" maxlength="100">
            </div>

            <!-- Description -->
            <div class="form-group" style="grid-column: 1 / -1;">
                <label for="description" class="form-label" style="font-weight: 700;">
                    Description / Notes <small style="color: var(--text-muted); font-weight: normal;">(Optional)</small>
                </label>
                <textarea name="description" id="description" class="form-control" rows="3"><?= e($formData['description']); ?></textarea>
            </div>
        </div>

        <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 24px 0;">

        <!-- Form Actions -->
        <div style="display: flex; justify-content: flex-end; gap: 12px; align-items: center;">
            <a href="<?= BASE_URL; ?>/accounts/income_records.php" class="btn btn-secondary">
                <i class="fa-solid fa-xmark"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary" style="padding: 10px 24px; font-weight: 700;">
                <i class="fa-solid fa-floppy-disk"></i> Update Income Record
            </button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
