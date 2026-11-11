<?php
/**
 * School Management System - Add Income
 * Records new institutional revenue transactions
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Add Income';
$activePage = 'accounts_add_income';

// Ensure CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$formData = [
    'title'            => '',
    'category'         => '',
    'amount'           => '',
    'transaction_date' => date('Y-m-d'),
    'payment_method'   => 'Cash',
    'received_from'    => '',
    'reference_no'     => '',
    'description'      => ''
];

// Handle new category quick-add via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_category') {
    $newCatName = trim($_POST['new_category_name'] ?? '');
    $newCatDesc = trim($_POST['new_category_desc'] ?? '');

    if (empty($newCatName)) {
        set_flash('danger', 'Category name cannot be empty.');
    } else {
        try {
            $catStmt = $pdo->prepare("INSERT INTO school_account_categories (type, name, description, is_system) VALUES ('Income', ?, ?, 0)");
            $catStmt->execute([$newCatName, $newCatDesc]);
            set_flash('success', "Category '{$newCatName}' successfully created.");
            header('Location: ' . BASE_URL . '/accounts/add_income.php');
            exit;
        } catch (PDOException $e) {
            set_flash('danger', 'Error adding category (it may already exist): ' . $e->getMessage());
        }
    }
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!isset($_POST['action']) || $_POST['action'] === 'save_income')) {
    // CSRF Check
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Security token mismatch. Please try again.';
    }

    $formData['title']            = trim($_POST['title'] ?? '');
    $formData['category']         = trim($_POST['category'] ?? '');
    $formData['amount']           = trim($_POST['amount'] ?? '');
    $formData['transaction_date'] = trim($_POST['transaction_date'] ?? date('Y-m-d'));
    $formData['payment_method']   = trim($_POST['payment_method'] ?? 'Cash');
    $formData['received_from']    = trim($_POST['received_from'] ?? '');
    $formData['reference_no']     = trim($_POST['reference_no'] ?? '');
    $formData['description']      = trim($_POST['description'] ?? '');

    // Validation
    if (empty($formData['title'])) {
        $errors[] = 'Income title is required.';
    }

    if (empty($formData['category'])) {
        $errors[] = 'Please select or enter an income category.';
    }

    if ($formData['amount'] === '' || !is_numeric($formData['amount'])) {
        $errors[] = 'Amount must be a valid numeric value.';
    } elseif ((float)$formData['amount'] <= 0) {
        $errors[] = 'Amount must be greater than zero. Negative or zero values are not allowed.';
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

    // Save to Database
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $adminInfo = get_logged_in_admin();
            $createdBy = $adminInfo['name'] ?? 'Admin';

            // Find category ID if exists
            $catId = null;
            $catCheck = $pdo->prepare("SELECT id FROM school_account_categories WHERE type = 'Income' AND name = ? LIMIT 1");
            $catCheck->execute([$formData['category']]);
            $foundCat = $catCheck->fetch();
            if ($foundCat) {
                $catId = (int)$foundCat['id'];
            }

            $insertStmt = $pdo->prepare("
                INSERT INTO school_income (
                    title, category_id, category, amount, transaction_date, 
                    payment_method, received_from, reference_no, description, 
                    source_module, source_id, created_by
                ) VALUES (
                    ?, ?, ?, ?, ?, 
                    ?, ?, ?, ?, 
                    'manual', NULL, ?
                )
            ");

            $insertStmt->execute([
                $formData['title'],
                $catId,
                $formData['category'],
                (float)$formData['amount'],
                $formData['transaction_date'],
                $formData['payment_method'],
                $formData['received_from'],
                $formData['reference_no'] !== '' ? $formData['reference_no'] : null,
                $formData['description'] !== '' ? $formData['description'] : null,
                $createdBy
            ]);

            $pdo->commit();

            // Refresh CSRF token to prevent duplicate resubmissions
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            set_flash('success', "Income transaction of " . format_currency_pkr($formData['amount']) . " successfully recorded.");
            header('Location: ' . BASE_URL . '/accounts/income_records.php');
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Database error while saving income: ' . $e->getMessage();
        }
    }
}

// Fetch categories
$incomeCategories = get_account_categories('Income');

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs / Page Title -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-circle-plus" style="color: #10b981; margin-right: 8px;"></i>
                Record New Income
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: .88rem;">
                Enter institutional revenue, grant receipts, donations, or auxiliary income.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/accounts/income_records.php" class="btn btn-secondary">
                <i class="fa-solid fa-list"></i> View Income Records
            </a>
            <a href="<?= BASE_URL; ?>/accounts/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Dashboard
            </a>
        </div>
    </div>
</div>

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

<!-- Main Income Form -->
<div class="card" style="max-width: 900px; margin: 0 auto 30px;">
    <form method="POST" action="<?= BASE_URL; ?>/accounts/add_income.php" id="incomeForm" onsubmit="return handleFormSubmit(this);">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="action" value="save_income">

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-bottom: 20px;">
            <!-- Title -->
            <div class="form-group" style="grid-column: 1 / -1;">
                <label for="title" class="form-label" style="font-weight: 700;">
                    Income Title <span style="color: #ef4444;">*</span>
                </label>
                <input type="text" name="title" id="title" class="form-control" 
                       placeholder="e.g. Annual Alumni Donation, Government Science Lab Grant" 
                       value="<?= e($formData['title']); ?>" required autofocus maxlength="255">
            </div>

            <!-- Category -->
            <div class="form-group">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <label for="category" class="form-label" style="font-weight: 700; margin-bottom: 0;">
                        Income Category <span style="color: #ef4444;">*</span>
                    </label>
                    <button type="button" class="btn btn-link btn-sm" style="padding: 0; font-size: 0.8rem; text-decoration: underline; color: var(--primary);" onclick="openCategoryModal();">
                        + New Category
                    </button>
                </div>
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
                <small style="color: var(--text-muted); font-size: 0.75rem;">Enter amount in PKR (positive number only)</small>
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
                       placeholder="e.g. Ministry of Education, Patron Name, Sponsor" 
                       value="<?= e($formData['received_from']); ?>" required maxlength="255">
            </div>

            <!-- Reference Number -->
            <div class="form-group">
                <label for="reference_no" class="form-label" style="font-weight: 700;">
                    Reference Number <small style="color: var(--text-muted); font-weight: normal;">(Optional)</small>
                </label>
                <input type="text" name="reference_no" id="reference_no" class="form-control" 
                       placeholder="e.g. Cheque #, Bank Ref, Receipt #" 
                       value="<?= e($formData['reference_no']); ?>" maxlength="100">
            </div>

            <!-- Description -->
            <div class="form-group" style="grid-column: 1 / -1;">
                <label for="description" class="form-label" style="font-weight: 700;">
                    Description / Notes <small style="color: var(--text-muted); font-weight: normal;">(Optional)</small>
                </label>
                <textarea name="description" id="description" class="form-control" rows="3" 
                          placeholder="Provide any additional context or details regarding this income..."><?= e($formData['description']); ?></textarea>
            </div>
        </div>

        <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 24px 0;">

        <!-- Form Actions -->
        <div style="display: flex; justify-content: flex-end; gap: 12px; align-items: center;">
            <a href="<?= BASE_URL; ?>/accounts/income_records.php" class="btn btn-secondary">
                <i class="fa-solid fa-xmark"></i> Cancel
            </a>
            <button type="submit" class="btn btn-success" id="submitBtn" style="background: #10b981; border-color: #10b981; padding: 10px 24px; font-weight: 700;">
                <i class="fa-solid fa-check"></i> Save Income Record
            </button>
        </div>
    </form>
</div>

<!-- Quick Add Category Modal -->
<div class="modal-overlay" id="categoryModal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-box" style="max-width: 480px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 class="modal-title" style="margin: 0; font-size: 1.2rem;">Add New Income Category</h3>
            <button type="button" class="alert-close" onclick="closeCategoryModal();">&times;</button>
        </div>
        <form method="POST" action="<?= BASE_URL; ?>/accounts/add_income.php">
            <input type="hidden" name="action" value="add_category">
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" style="font-weight: 700;">Category Name <span style="color: #ef4444;">*</span></label>
                <input type="text" name="new_category_name" class="form-control" placeholder="e.g. Examination Fees, Tuck Shop" required maxlength="100">
            </div>
            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label" style="font-weight: 700;">Description <small style="color: var(--text-muted); font-weight: normal;">(Optional)</small></label>
                <textarea name="new_category_desc" class="form-control" rows="2" placeholder="Brief explanation of this income category..." maxlength="255"></textarea>
            </div>
            <div class="modal-actions" style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-secondary" onclick="closeCategoryModal();">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i> Add Category
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openCategoryModal() {
    const modal = document.getElementById('categoryModal');
    if (modal) modal.style.display = 'flex';
}

function closeCategoryModal() {
    const modal = document.getElementById('categoryModal');
    if (modal) modal.style.display = 'none';
}

// Close modal when clicking outside
window.addEventListener('click', function(e) {
    const modal = document.getElementById('categoryModal');
    if (modal && e.target === modal) {
        modal.style.display = 'none';
    }
});

// Duplicate submission prevention
function handleFormSubmit(form) {
    const submitBtn = document.getElementById('submitBtn');
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
    }
    return true;
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
