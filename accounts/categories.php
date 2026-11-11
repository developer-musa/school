<?php
/**
 * School Management System - Accounts Categories Management
 * View, add, and manage income & expense accounting categories
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Accounting Categories';
$activePage = 'accounts_categories';

// Ensure CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        set_flash('danger', 'Security token mismatch. Please try again.');
        header('Location: ' . BASE_URL . '/accounts/categories.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    // 1. ADD CATEGORY
    if ($action === 'add') {
        $type = trim($_POST['type'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');

        if (!in_array($type, ['Income', 'Expense'], true)) {
            $errors[] = 'Invalid category type.';
        }
        if (empty($name)) {
            $errors[] = 'Category name is required.';
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO school_account_categories (type, name, description, is_system) VALUES (?, ?, ?, 0)");
                $stmt->execute([$type, $name, $desc]);
                set_flash('success', "New {$type} category '{$name}' created successfully.");
                header('Location: ' . BASE_URL . '/accounts/categories.php');
                exit;
            } catch (PDOException $e) {
                $errors[] = "Error adding category (name may already exist for this type): " . $e->getMessage();
            }
        }

    // 2. DELETE CATEGORY
    } elseif ($action === 'delete') {
        $catId = (int)($_POST['id'] ?? 0);

        try {
            $chk = $pdo->prepare("SELECT * FROM school_account_categories WHERE id = ?");
            $chk->execute([$catId]);
            $cat = $chk->fetch();

            if (!$cat) {
                set_flash('danger', 'Category not found.');
            } elseif ($cat['is_system'] == 1) {
                set_flash('warning', 'Default system categories cannot be deleted.');
            } else {
                // Check if category is currently used in transactions
                $tbl = ($cat['type'] === 'Income') ? 'school_income' : 'school_expenses';
                $useStmt = $pdo->prepare("SELECT COUNT(*) FROM {$tbl} WHERE category = ?");
                $useStmt->execute([$cat['name']]);
                $usedCount = (int)$useStmt->fetchColumn();

                if ($usedCount > 0) {
                    set_flash('warning', "Cannot delete category '{$cat['name']}' because {$usedCount} transaction(s) are currently associated with it.");
                } else {
                    $delStmt = $pdo->prepare("DELETE FROM school_account_categories WHERE id = ?");
                    $delStmt->execute([$catId]);
                    set_flash('success', "Category '{$cat['name']}' successfully deleted.");
                }
            }
        } catch (PDOException $e) {
            set_flash('danger', 'Database error: ' . $e->getMessage());
        }

        header('Location: ' . BASE_URL . '/accounts/categories.php');
        exit;
    }
}

// Fetch all categories
try {
    $incomeCats = $pdo->query("
        SELECT c.*, 
               (SELECT COUNT(*) FROM school_income WHERE category = c.name) AS txn_count,
               (SELECT COALESCE(SUM(amount), 0) FROM school_income WHERE category = c.name) AS total_amount
        FROM school_account_categories c
        WHERE c.type = 'Income'
        ORDER BY c.name ASC
    ")->fetchAll();

    $expenseCats = $pdo->query("
        SELECT c.*, 
               (SELECT COUNT(*) FROM school_expenses WHERE category = c.name) AS txn_count,
               (SELECT COALESCE(SUM(amount), 0) FROM school_expenses WHERE category = c.name) AS total_amount
        FROM school_account_categories c
        WHERE c.type = 'Expense'
        ORDER BY c.name ASC
    ")->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Error loading categories: ' . $e->getMessage());
    $incomeCats = $expenseCats = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Header -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-tags" style="color: var(--primary); margin-right: 8px;"></i>
                Income & Expense Categories
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: .88rem;">
                Manage classification categories for institutional revenue and expenditure.
            </p>
        </div>
        <div class="action-buttons">
            <button type="button" class="btn btn-primary" onclick="openAddModal();">
                <i class="fa-solid fa-plus"></i> Add New Category
            </button>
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
            <strong>Errors occurred:</strong>
            <ul style="margin: 6px 0 0; padding-left: 20px;">
                <?php foreach ($errors as $e): ?>
                    <li><?= e($e); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<!-- Two Column Layout: Income Categories & Expense Categories -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 24px;">
    <!-- Income Categories Card -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.15rem; font-weight: 700; color: #047857; margin: 0;">
                <i class="fa-solid fa-arrow-down-long" style="margin-right: 6px;"></i>
                Income Categories (<?= count($incomeCats); ?>)
            </h3>
            <button type="button" class="btn btn-sm btn-success" style="background: #10b981; border-color: #10b981;" onclick="openAddModal('Income');">
                + Add Income Category
            </button>
        </div>

        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 10px;">Category Name</th>
                        <th style="padding: 10px; text-align: center;">Txns</th>
                        <th style="padding: 10px; text-align: right;">Total Received</th>
                        <th style="padding: 10px; text-align: center; width: 80px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($incomeCats as $c): ?>
                        <tr>
                            <td style="padding: 10px;">
                                <div style="font-weight: 700; color: var(--dark);"><?= e($c['name']); ?></div>
                                <?php if (!empty($c['description'])): ?>
                                    <small style="color: var(--text-muted); font-size: 0.78rem; display: block;"><?= e($c['description']); ?></small>
                                <?php endif; ?>
                                <?php if ($c['is_system'] == 1): ?>
                                    <span class="badge" style="background: #e2e8f0; color: #475569; font-size: 0.68rem; padding: 2px 5px; border-radius: 4px;">System Default</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px; text-align: center; font-weight: 600;"><?= (int)$c['txn_count']; ?></td>
                            <td style="padding: 10px; text-align: right; font-weight: 700; color: #10b981;">
                                <?= format_currency_pkr($c['total_amount']); ?>
                            </td>
                            <td style="padding: 10px; text-align: center;">
                                <?php if ($c['is_system'] == 0): ?>
                                    <form method="POST" action="<?= BASE_URL; ?>/accounts/categories.php" onsubmit="return confirm('Delete category \'<?= addslashes(e($c['name'])); ?>\'?');" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$c['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" style="padding: 3px 8px;" title="Delete Custom Category">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span style="color: #cbd5e1; font-size: 0.8rem;" title="Default category cannot be deleted"><i class="fa-solid fa-lock"></i></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Expense Categories Card -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.15rem; font-weight: 700; color: #b91c1c; margin: 0;">
                <i class="fa-solid fa-arrow-up-long" style="margin-right: 6px;"></i>
                Expense Categories (<?= count($expenseCats); ?>)
            </h3>
            <button type="button" class="btn btn-sm btn-danger" style="background: #ef4444; border-color: #ef4444;" onclick="openAddModal('Expense');">
                + Add Expense Category
            </button>
        </div>

        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 10px;">Category Name</th>
                        <th style="padding: 10px; text-align: center;">Txns</th>
                        <th style="padding: 10px; text-align: right;">Total Spent</th>
                        <th style="padding: 10px; text-align: center; width: 80px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expenseCats as $c): ?>
                        <tr>
                            <td style="padding: 10px;">
                                <div style="font-weight: 700; color: var(--dark);"><?= e($c['name']); ?></div>
                                <?php if (!empty($c['description'])): ?>
                                    <small style="color: var(--text-muted); font-size: 0.78rem; display: block;"><?= e($c['description']); ?></small>
                                <?php endif; ?>
                                <?php if ($c['is_system'] == 1): ?>
                                    <span class="badge" style="background: #e2e8f0; color: #475569; font-size: 0.68rem; padding: 2px 5px; border-radius: 4px;">System Default</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px; text-align: center; font-weight: 600;"><?= (int)$c['txn_count']; ?></td>
                            <td style="padding: 10px; text-align: right; font-weight: 700; color: #ef4444;">
                                <?= format_currency_pkr($c['total_amount']); ?>
                            </td>
                            <td style="padding: 10px; text-align: center;">
                                <?php if ($c['is_system'] == 0): ?>
                                    <form method="POST" action="<?= BASE_URL; ?>/accounts/categories.php" onsubmit="return confirm('Delete category \'<?= addslashes(e($c['name'])); ?>\'?');" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$c['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" style="padding: 3px 8px;" title="Delete Custom Category">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span style="color: #cbd5e1; font-size: 0.8rem;" title="Default category cannot be deleted"><i class="fa-solid fa-lock"></i></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal-overlay" id="addCategoryModal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-box" style="max-width: 480px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 class="modal-title" style="margin: 0; font-size: 1.2rem;">Create Accounting Category</h3>
            <button type="button" class="alert-close" onclick="closeAddModal();">&times;</button>
        </div>
        <form method="POST" action="<?= BASE_URL; ?>/accounts/categories.php">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="add">

            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" style="font-weight: 700;">Category Type <span style="color: #ef4444;">*</span></label>
                <select name="type" id="modalCategoryType" class="form-control" required>
                    <option value="Income">Income (Revenue)</option>
                    <option value="Expense">Expense (Expenditure)</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" style="font-weight: 700;">Category Name <span style="color: #ef4444;">*</span></label>
                <input type="text" name="name" class="form-control" placeholder="e.g. Science Lab Supplies, Sports Fund" required maxlength="100">
            </div>

            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label" style="font-weight: 700;">Description <small style="color: var(--text-muted); font-weight: normal;">(Optional)</small></label>
                <textarea name="description" class="form-control" rows="2" placeholder="Brief explanation of transactions classified under this category..." maxlength="255"></textarea>
            </div>

            <div class="modal-actions" style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-secondary" onclick="closeAddModal();">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-check"></i> Save Category
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal(defaultType) {
    if (defaultType) {
        document.getElementById('modalCategoryType').value = defaultType;
    }
    const modal = document.getElementById('addCategoryModal');
    if (modal) modal.style.display = 'flex';
}

function closeAddModal() {
    const modal = document.getElementById('addCategoryModal');
    if (modal) modal.style.display = 'none';
}

window.addEventListener('click', function(e) {
    const modal = document.getElementById('addCategoryModal');
    if (modal && e.target === modal) {
        modal.style.display = 'none';
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
