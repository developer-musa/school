<?php
/**
 * School Management System - Income Records
 * Searchable, filterable list of all institutional revenue transactions
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Income Records';
$activePage = 'accounts_income_records';

// Ensure CSRF token for delete actions
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// -------------------------------------------------------------
// Filters & Search
// -------------------------------------------------------------
$search        = trim($_GET['search'] ?? '');
$filterCat     = trim($_GET['category'] ?? '');
$filterMethod  = trim($_GET['payment_method'] ?? '');
$filterSource  = trim($_GET['source'] ?? ''); // 'manual', 'fee_payment', ''
$startDate     = trim($_GET['start_date'] ?? '');
$endDate       = trim($_GET['end_date'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$limit         = 20;

try {
    // Categories for filter dropdown
    $incomeCategories = get_account_categories('Income');

    // Build WHERE clauses
    $where = ["1=1"];
    $params = [];

    if ($search !== '') {
        $cleanSearch = trim(ltrim($search, '#'));
        if (is_numeric($cleanSearch)) {
            $where[] = "(id = ? OR title LIKE ? OR reference_no LIKE ? OR received_from LIKE ?)";
            $params[] = (int)$cleanSearch;
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        } else {
            $where[] = "(title LIKE ? OR reference_no LIKE ? OR received_from LIKE ?)";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }
    }

    if ($filterCat !== '') {
        $where[] = "category = ?";
        $params[] = $filterCat;
    }

    if ($filterMethod !== '') {
        $where[] = "payment_method = ?";
        $params[] = $filterMethod;
    }

    if ($filterSource !== '') {
        $where[] = "source_module = ?";
        $params[] = $filterSource;
    }

    if ($startDate !== '') {
        $where[] = "transaction_date >= ?";
        $params[] = $startDate;
    }

    if ($endDate !== '') {
        $where[] = "transaction_date <= ?";
        $params[] = $endDate;
    }

    $whereSQL = implode(" AND ", $where);

    // 1. Total Income for the currently filtered set
    $sumStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM school_income WHERE {$whereSQL}");
    $sumStmt->execute($params);
    $filteredTotalAmount = (float)$sumStmt->fetchColumn();

    // 2. Total Count of filtered records
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM school_income WHERE {$whereSQL}");
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($totalRecords / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $limit;

    // 3. Paginated Data Fetch
    $dataStmt = $pdo->prepare("
        SELECT * FROM school_income 
        WHERE {$whereSQL} 
        ORDER BY transaction_date DESC, id DESC 
        LIMIT ? OFFSET ?
    ");
    $queryParams = array_merge($params, [$limit, $offset]);
    $dataStmt->execute($queryParams);
    $records = $dataStmt->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $incomeCategories = $records = [];
    $filteredTotalAmount = 0;
    $totalRecords = 0;
    $totalPages = 1;
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Header & Quick Actions -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-file-invoice-dollar" style="color: #10b981; margin-right: 8px;"></i>
                School Income Records
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: .88rem;">
                Browse, search, filter, view, edit, and manage all school revenue receipts.
            </p>
        </div>
        <div class="action-buttons" style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="<?= BASE_URL; ?>/accounts/add_income.php" class="btn btn-success" style="background: #10b981; border-color: #10b981;">
                <i class="fa-solid fa-circle-plus"></i> Add New Income
            </a>
            <a href="<?= BASE_URL; ?>/accounts/reports.php?type=category_income" class="btn btn-secondary">
                <i class="fa-solid fa-chart-pie"></i> Income Report
            </a>
            <a href="<?= BASE_URL; ?>/accounts/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Dashboard
            </a>
        </div>
    </div>
</div>

<!-- Filtered Total Banner -->
<div class="card" style="padding: 16px 20px; margin-bottom: 20px; background: linear-gradient(135deg, #f0fdf4 0%, #e6fced 100%); border-left: 4px solid #10b981;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div>
            <span style="font-size: 0.82rem; font-weight: 700; color: #047857; text-transform: uppercase; letter-spacing: 0.5px;">Filtered Income Summary</span>
            <div style="font-size: 1.6rem; font-weight: 800; color: #065f46; margin-top: 2px;">
                <?= format_currency_pkr($filteredTotalAmount); ?>
            </div>
            <small style="color: #047857; font-size: 0.8rem;">
                Showing <?= number_format($totalRecords); ?> matching <?= ($totalRecords === 1) ? 'record' : 'records'; ?>
            </small>
        </div>
        <div>
            <a href="<?= BASE_URL; ?>/accounts/income_records.php" class="btn btn-sm btn-secondary" style="background: #ffffff;">
                <i class="fa-solid fa-rotate-left"></i> Reset Filters
            </a>
        </div>
    </div>
</div>

<!-- Search & Filter Controls -->
<div class="card" style="margin-bottom: 24px;">
    <form method="GET" action="<?= BASE_URL; ?>/accounts/income_records.php">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; align-items: flex-end;">
            <!-- Free Text Search -->
            <div class="form-group" style="margin-bottom: 0;">
                <label for="search" class="form-label" style="font-size: 0.82rem; font-weight: 700;">Search Keyword</label>
                <input type="text" name="search" id="search" class="form-control" 
                       placeholder="Title, Txn ID, Ref #, Payer..." value="<?= e($search); ?>">
            </div>

            <!-- Category Filter -->
            <div class="form-group" style="margin-bottom: 0;">
                <label for="category" class="form-label" style="font-size: 0.82rem; font-weight: 700;">Category</label>
                <select name="category" id="category" class="form-control">
                    <option value="">All Categories</option>
                    <?php foreach ($incomeCategories as $c): ?>
                        <option value="<?= e($c['name']); ?>" <?= ($filterCat === $c['name']) ? 'selected' : ''; ?>>
                            <?= e($c['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Payment Method Filter -->
            <div class="form-group" style="margin-bottom: 0;">
                <label for="payment_method" class="form-label" style="font-size: 0.82rem; font-weight: 700;">Payment Method</label>
                <select name="payment_method" id="payment_method" class="form-control">
                    <option value="">All Methods</option>
                    <option value="Cash" <?= ($filterMethod === 'Cash') ? 'selected' : ''; ?>>Cash</option>
                    <option value="Bank Transfer" <?= ($filterMethod === 'Bank Transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                    <option value="Other" <?= ($filterMethod === 'Other') ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>

            <!-- Source Filter -->
            <div class="form-group" style="margin-bottom: 0;">
                <label for="source" class="form-label" style="font-size: 0.82rem; font-weight: 700;">Record Source</label>
                <select name="source" id="source" class="form-control">
                    <option value="">All Sources</option>
                    <option value="manual" <?= ($filterSource === 'manual') ? 'selected' : ''; ?>>Manual Entry</option>
                    <option value="fee_payment" <?= ($filterSource === 'fee_payment') ? 'selected' : ''; ?>>Linked Student Fees</option>
                </select>
            </div>

            <!-- Start Date -->
            <div class="form-group" style="margin-bottom: 0;">
                <label for="start_date" class="form-label" style="font-size: 0.82rem; font-weight: 700;">Start Date</label>
                <input type="date" name="start_date" id="start_date" class="form-control" value="<?= e($startDate); ?>">
            </div>

            <!-- End Date -->
            <div class="form-group" style="margin-bottom: 0;">
                <label for="end_date" class="form-label" style="font-size: 0.82rem; font-weight: 700;">End Date</label>
                <input type="date" name="end_date" id="end_date" class="form-control" value="<?= e($endDate); ?>">
            </div>

            <!-- Submit Button -->
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary" style="flex: 1;">
                    <i class="fa-solid fa-filter"></i> Apply
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Income Records Table -->
<div class="card">
    <div class="table-responsive">
        <table class="data-table" style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="padding: 12px 14px; width: 85px;">ID</th>
                    <th style="padding: 12px 14px;">Title & Source</th>
                    <th style="padding: 12px 14px;">Category</th>
                    <th style="padding: 12px 14px; text-align: right;">Amount</th>
                    <th style="padding: 12px 14px;">Date</th>
                    <th style="padding: 12px 14px;">Method</th>
                    <th style="padding: 12px 14px;">Received From</th>
                    <th style="padding: 12px 14px;">Ref #</th>
                    <th style="padding: 12px 14px; text-align: center; width: 140px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($records)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 40px; color: var(--text-muted);">
                            <i class="fa-solid fa-inbox" style="font-size: 2.5rem; opacity: 0.3; margin-bottom: 12px; display: block;"></i>
                            <div style="font-weight: 600; font-size: 1.05rem;">No income records found</div>
                            <small>Try adjusting your search filters or <a href="<?= BASE_URL; ?>/accounts/add_income.php" style="color: var(--primary);">record a new income transaction</a>.</small>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($records as $r): ?>
                        <tr>
                            <!-- Transaction ID -->
                            <td style="padding: 12px 14px; font-weight: 700; color: var(--text-muted);">
                                #<?= str_pad((string)$r['id'], 5, '0', STR_PAD_LEFT); ?>
                            </td>

                            <!-- Title & Source Badge -->
                            <td style="padding: 12px 14px;">
                                <div style="font-weight: 700; color: var(--dark); font-size: 0.93rem;"><?= e($r['title']); ?></div>
                                <?php if ($r['source_module'] === 'fee_payment'): ?>
                                    <span class="badge" style="background: #e0e7ff; color: #3730a3; font-size: 0.72rem; padding: 2px 6px; border-radius: 4px;">
                                        <i class="fa-solid fa-link"></i> Fee Payment #<?= (int)$r['source_id']; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge" style="background: #f1f5f9; color: var(--text-muted); font-size: 0.7rem; padding: 2px 5px; border-radius: 4px;">Manual</span>
                                <?php endif; ?>
                            </td>

                            <!-- Category -->
                            <td style="padding: 12px 14px;">
                                <span class="badge" style="background: rgba(16, 185, 129, 0.12); color: #047857; font-weight: 600; font-size: 0.8rem; padding: 4px 8px; border-radius: 4px;">
                                    <?= e($r['category']); ?>
                                </span>
                            </td>

                            <!-- Amount -->
                            <td style="padding: 12px 14px; text-align: right; font-weight: 800; color: #10b981; font-size: 0.98rem;">
                                <?= format_currency_pkr($r['amount']); ?>
                            </td>

                            <!-- Date -->
                            <td style="padding: 12px 14px; font-size: 0.88rem; color: var(--dark);">
                                <?= format_school_date($r['transaction_date']); ?>
                            </td>

                            <!-- Payment Method -->
                            <td style="padding: 12px 14px; font-size: 0.85rem;">
                                <span style="display: inline-flex; align-items: center; gap: 5px;">
                                    <i class="fa-solid <?= $r['payment_method'] === 'Cash' ? 'fa-money-bill-wave' : ($r['payment_method'] === 'Bank Transfer' ? 'fa-building-columns' : 'fa-credit-card'); ?>" style="color: var(--text-muted);"></i>
                                    <?= e($r['payment_method']); ?>
                                </span>
                            </td>

                            <!-- Received From -->
                            <td style="padding: 12px 14px; font-size: 0.88rem; color: var(--dark);">
                                <?= e($r['received_from']); ?>
                            </td>

                            <!-- Reference Number -->
                            <td style="padding: 12px 14px; font-size: 0.85rem; color: var(--text-muted);">
                                <?= !empty($r['reference_no']) ? e($r['reference_no']) : '<span style="color:#cbd5e1;">-</span>'; ?>
                            </td>

                            <!-- Actions -->
                            <td style="padding: 12px 14px; text-align: center;">
                                <div style="display: inline-flex; gap: 6px; align-items: center;">
                                    <!-- View Button -->
                                    <button type="button" class="btn btn-sm btn-secondary" 
                                            title="View Details"
                                            onclick='viewIncomeDetails(<?= json_encode([
                                                "id"               => "#" . str_pad((string)$r["id"], 5, "0", STR_PAD_LEFT),
                                                "title"            => $r["title"],
                                                "category"         => $r["category"],
                                                "amount"           => format_currency_pkr($r["amount"]),
                                                "transaction_date" => format_school_date($r["transaction_date"]),
                                                "payment_method"   => $r["payment_method"],
                                                "received_from"    => $r["received_from"],
                                                "reference_no"     => $r["reference_no"] ?: "-",
                                                "description"      => $r["description"] ?: "No additional notes provided.",
                                                "source"           => ($r["source_module"] === "fee_payment") ? "Linked Student Fee Payment (#" . (int)$r["source_id"] . ")" : "Manual Entry",
                                                "created_by"       => $r["created_by"],
                                                "created_at"       => format_school_date($r["created_at"], "d M Y, h:i A")
                                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                        <i class="fa-solid fa-eye"></i>
                                    </button>

                                    <!-- Edit Button -->
                                    <a href="<?= BASE_URL; ?>/accounts/edit_income.php?id=<?= (int)$r['id']; ?>" 
                                       class="btn btn-sm btn-primary" title="Edit Transaction">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>

                                    <!-- Delete Button -->
                                    <button type="button" class="btn btn-sm btn-danger" 
                                            title="Delete Transaction"
                                            onclick="confirmDeleteIncome(<?= (int)$r['id']; ?>, <?= json_encode($r['title']); ?>, <?= json_encode(format_currency_pkr($r['amount'])); ?>, <?= json_encode($r['source_module']); ?>)">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-top: 1px solid #e2e8f0; flex-wrap: wrap; gap: 12px;">
            <div style="color: var(--text-muted); font-size: 0.88rem;">
                Page <strong><?= $page; ?></strong> of <strong><?= $totalPages; ?></strong> (<?= number_format($totalRecords); ?> total records)
            </div>
            <div style="display: flex; gap: 6px;">
                <?php
                $queryParams = $_GET;
                if ($page > 1) {
                    $queryParams['page'] = $page - 1;
                    echo '<a href="?' . http_build_query($queryParams) . '" class="btn btn-sm btn-secondary">&laquo; Previous</a>';
                }
                if ($page < $totalPages) {
                    $queryParams['page'] = $page + 1;
                    echo '<a href="?' . http_build_query($queryParams) . '" class="btn btn-sm btn-secondary">Next &raquo;</a>';
                }
                ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- View Income Details Modal -->
<div class="modal-overlay" id="viewModal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-box" style="max-width: 550px; text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px;">
            <h3 class="modal-title" style="margin: 0; font-size: 1.25rem;">
                <i class="fa-solid fa-file-invoice" style="color: #10b981; margin-right: 6px;"></i>
                Income Transaction Details
            </h3>
            <button type="button" class="alert-close" onclick="closeViewModal();">&times;</button>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; font-size: 0.9rem; margin-bottom: 16px;">
            <div>
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Transaction ID</span>
                <div id="v_id" style="font-weight: 700; color: var(--dark);"></div>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Amount</span>
                <div id="v_amount" style="font-weight: 800; color: #10b981; font-size: 1.15rem;"></div>
            </div>
            <div style="grid-column: 1 / -1;">
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Income Title</span>
                <div id="v_title" style="font-weight: 700; color: var(--dark); font-size: 1rem;"></div>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Category</span>
                <div id="v_category" style="font-weight: 600;"></div>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Transaction Date</span>
                <div id="v_date"></div>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Payment Method</span>
                <div id="v_method"></div>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Reference #</span>
                <div id="v_ref"></div>
            </div>
            <div style="grid-column: 1 / -1;">
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Received From</span>
                <div id="v_from" style="font-weight: 600;"></div>
            </div>
            <div style="grid-column: 1 / -1;">
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Source / Provenance</span>
                <div id="v_source" style="font-size: 0.85rem;"></div>
            </div>
            <div style="grid-column: 1 / -1;">
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Description / Notes</span>
                <div id="v_desc" style="background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px solid #e2e8f0; margin-top: 4px;"></div>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">Recorded By</span>
                <div id="v_creator" style="font-size: 0.85rem;"></div>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700;">System Timestamp</span>
                <div id="v_created_at" style="font-size: 0.85rem; color: var(--text-muted);"></div>
            </div>
        </div>

        <div class="modal-actions" style="display: flex; justify-content: flex-end;">
            <button type="button" class="btn btn-secondary" onclick="closeViewModal();">Close</button>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal-overlay" id="deleteConfirmModal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-box" style="max-width: 460px;">
        <div class="modal-icon-danger" style="color: #ef4444; font-size: 2.5rem; margin-bottom: 12px;">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h3 class="modal-title" style="margin-bottom: 8px;">Delete Income Record</h3>
        <p class="modal-desc" style="color: var(--text-muted); font-size: 0.9rem; line-height: 1.5;">
            Are you sure you want to permanently delete transaction <strong id="deleteIncomeTitle"></strong> (<span id="deleteIncomeAmount" style="color:#10b981;font-weight:700;"></span>)?
        </p>
        <div id="deleteLinkedNotice" style="display: none; background: #e0e7ff; color: #3730a3; padding: 10px; border-radius: 6px; font-size: 0.82rem; margin-bottom: 16px; text-align: left;">
            <i class="fa-solid fa-circle-info"></i> Notice: This transaction is linked to a Student Fee Payment. Deleting this accounting ledger entry will <strong>not</strong> delete or modify the original student fee receipt.
        </div>
        <form method="POST" action="<?= BASE_URL; ?>/accounts/delete_income.php" id="deleteIncomeForm">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="id" id="deleteIncomeId" value="">
            <div class="modal-actions" style="display: flex; justify-content: center; gap: 12px;">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteModal();">Cancel</button>
                <button type="submit" class="btn btn-danger" style="background: #ef4444; border-color: #ef4444;">
                    <i class="fa-solid fa-trash"></i> Yes, Delete
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function viewIncomeDetails(data) {
    document.getElementById('v_id').textContent = data.id;
    document.getElementById('v_amount').textContent = data.amount;
    document.getElementById('v_title').textContent = data.title;
    document.getElementById('v_category').textContent = data.category;
    document.getElementById('v_date').textContent = data.transaction_date;
    document.getElementById('v_method').textContent = data.payment_method;
    document.getElementById('v_ref').textContent = data.reference_no;
    document.getElementById('v_from').textContent = data.received_from;
    document.getElementById('v_source').textContent = data.source;
    document.getElementById('v_desc').textContent = data.description;
    document.getElementById('v_creator').textContent = data.created_by;
    document.getElementById('v_created_at').textContent = data.created_at;

    const modal = document.getElementById('viewModal');
    if (modal) modal.style.display = 'flex';
}

function closeViewModal() {
    const modal = document.getElementById('viewModal');
    if (modal) modal.style.display = 'none';
}

function confirmDeleteIncome(id, title, amount, sourceModule) {
    document.getElementById('deleteIncomeId').value = id;
    document.getElementById('deleteIncomeTitle').textContent = title;
    document.getElementById('deleteIncomeAmount').textContent = amount;

    const linkedNotice = document.getElementById('deleteLinkedNotice');
    if (linkedNotice) {
        linkedNotice.style.display = (sourceModule === 'fee_payment') ? 'block' : 'none';
    }

    const modal = document.getElementById('deleteConfirmModal');
    if (modal) modal.style.display = 'flex';
}

function closeDeleteModal() {
    const modal = document.getElementById('deleteConfirmModal');
    if (modal) modal.style.display = 'none';
}

// Close modals on backdrop click
window.addEventListener('click', function(e) {
    const viewModal = document.getElementById('viewModal');
    const delModal = document.getElementById('deleteConfirmModal');
    if (e.target === viewModal) viewModal.style.display = 'none';
    if (e.target === delModal) delModal.style.display = 'none';
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
