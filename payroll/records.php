<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Salary Records';
$activePage = 'payroll_records';

// Filters
$filterTeacher = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
$filterMonth   = trim($_GET['month'] ?? '');
$filterYear    = trim($_GET['year'] ?? '');
$filterStatus  = trim($_GET['status'] ?? '');
$filterSearch  = trim($_GET['search'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$limit         = 20;

try {
    $allTeachers = $pdo->query("SELECT id, teacher_name FROM teachers ORDER BY teacher_name ASC")->fetchAll();

    $where  = ['1=1'];
    $params = [];

    if ($filterTeacher > 0) {
        $where[] = 'ts.teacher_id = ?';
        $params[] = $filterTeacher;
    }
    if ($filterStatus !== '') {
        $where[] = 'ts.payment_status = ?';
        $params[] = $filterStatus;
    }

    // Handle month filter: either 'YYYY-MM' e.g. 2026-10 or month number 1-12
    if ($filterMonth !== '') {
        if (preg_match('/^\d{4}-\d{2}$/', $filterMonth)) {
            $where[] = 'ts.salary_month = ?';
            $params[] = $filterMonth;
        } else {
            $where[] = 'SUBSTRING(ts.salary_month, 6, 2) = ?';
            $params[] = sprintf('%02d', (int)$filterMonth);
        }
    }

    if ($filterYear !== '') {
        $where[] = 'SUBSTRING(ts.salary_month, 1, 4) = ?';
        $params[] = $filterYear;
    }

    if ($filterSearch !== '') {
        $where[] = '(t.teacher_name LIKE ? OR t.subject LIKE ? OR ts.reference_no LIKE ?)';
        $searchWild = '%' . $filterSearch . '%';
        $params[] = $searchWild;
        $params[] = $searchWild;
        $params[] = $searchWild;
    }

    $whereSQL = implode(' AND ', $where);

    // Count
    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM teacher_salaries ts
        JOIN teachers t ON ts.teacher_id = t.id
        WHERE {$whereSQL}
    ");
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();
    $totalPages   = max(1, (int)ceil($totalRecords / $limit));
    $page         = min($page, $totalPages);
    $offset       = ($page - 1) * $limit;

    // Fetch records
    $dataStmt = $pdo->prepare("
        SELECT ts.*, t.teacher_name, t.subject, t.phone, t.email
        FROM teacher_salaries ts
        JOIN teachers t ON ts.teacher_id = t.id
        WHERE {$whereSQL}
        ORDER BY ts.salary_month DESC, t.teacher_name ASC
        LIMIT ? OFFSET ?
    ");
    $allParams = array_merge($params, [$limit, $offset]);
    $dataStmt->execute($allParams);
    $records = $dataStmt->fetchAll();

    // Overall totals for filtered set
    $totStmt = $pdo->prepare("
        SELECT COALESCE(SUM(ts.net_salary), 0) AS total_net,
               COALESCE(SUM(ts.paid_amount), 0) AS total_paid,
               COALESCE(SUM(ts.remaining_amount), 0) AS total_remaining
        FROM teacher_salaries ts
        JOIN teachers t ON ts.teacher_id = t.id
        WHERE {$whereSQL}
    ");
    $totStmt->execute($params);
    $totals = $totStmt->fetch();

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $records = [];
    $allTeachers = [];
    $totalRecords = 0;
    $totalPages = 1;
    $totals = ['total_net' => 0, 'total_paid' => 0, 'total_remaining' => 0];
}

$months = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
    7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'
];
$years = range((int)date('Y') - 3, (int)date('Y') + 1);

$isFiltered = ($filterTeacher || $filterMonth !== '' || $filterYear !== '' || $filterStatus !== '' || $filterSearch !== '');

function salary_page_url($p) {
    $q = $_GET;
    $q['page'] = $p;
    return BASE_URL . '/payroll/records.php?' . http_build_query($q);
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="card" style="margin-bottom:24px;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;">
        <div>
            <h2 style="font-size:1.35rem;font-weight:800;color:var(--dark);margin:0;">
                <i class="fa-solid fa-table-list" style="color:var(--primary);margin-right:8px;"></i>
                Teacher Salary Records
            </h2>
            <p style="margin:4px 0 0;color:var(--text-muted);font-size:.88rem;">
                Search, filter, view details, edit amounts, and print slips for all monthly teacher payrolls.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL ?>/payroll/generate.php" class="btn btn-primary">
                <i class="fa-solid fa-file-invoice-dollar"></i> Generate Monthly Salary
            </a>
            <a href="<?= BASE_URL ?>/payroll/pay.php" class="btn btn-success" style="background:var(--success);border-color:var(--success);">
                <i class="fa-solid fa-hand-holding-dollar"></i> Pay Salary
            </a>
        </div>
    </div>
</div>

<!-- Filters Card -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-filter"></i>
            <span>Filter & Search Salary Records</span>
        </div>
        <?php if ($isFiltered): ?>
            <span class="badge badge-info" style="font-size:.8rem;padding:5px 12px;">
                Filtered: <?= $totalRecords ?> found
            </span>
        <?php endif; ?>
    </div>
    <div style="padding:16px 20px;">
        <form method="GET" action="<?= BASE_URL ?>/payroll/records.php">
            <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
                <div style="flex:1;min-width:180px;">
                    <label style="font-weight:700;font-size:.82rem;display:block;margin-bottom:4px;">Search Teacher / Subject</label>
                    <input type="text" name="search" class="form-control" placeholder="Search by name or subject..." value="<?= e($filterSearch) ?>">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.82rem;display:block;margin-bottom:4px;">Teacher</label>
                    <select name="teacher_id" class="form-control" style="min-width:170px;">
                        <option value="">All Teachers</option>
                        <?php foreach ($allTeachers as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $filterTeacher == $t['id'] ? 'selected' : '' ?>>
                                <?= e($t['teacher_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-weight:700;font-size:.82rem;display:block;margin-bottom:4px;">Month</label>
                    <select name="month" class="form-control" style="min-width:110px;">
                        <option value="">All Months</option>
                        <?php foreach ($months as $n => $m): ?>
                            <?php
                            $isSelected = ($filterMonth == $n || $filterMonth == sprintf('%02d', $n) || substr($filterMonth, -2) == sprintf('%02d', $n));
                            ?>
                            <option value="<?= $n ?>" <?= $isSelected ? 'selected' : '' ?>><?= $m ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-weight:700;font-size:.82rem;display:block;margin-bottom:4px;">Year</label>
                    <select name="year" class="form-control" style="min-width:105px;">
                        <option value="">All Years</option>
                        <?php foreach ($years as $y): ?>
                            <option value="<?= $y ?>" <?= $filterYear == $y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-weight:700;font-size:.82rem;display:block;margin-bottom:4px;">Status</label>
                    <select name="status" class="form-control" style="min-width:115px;">
                        <option value="">All Statuses</option>
                        <option value="Unpaid"  <?= $filterStatus === 'Unpaid' ? 'selected' : '' ?>>Unpaid</option>
                        <option value="Partial" <?= $filterStatus === 'Partial' ? 'selected' : '' ?>>Partially Paid</option>
                        <option value="Paid"    <?= $filterStatus === 'Paid' ? 'selected' : '' ?>>Paid</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" style="padding:9px 18px;">
                    <i class="fa-solid fa-filter"></i> Filter
                </button>
                <?php if ($isFiltered): ?>
                    <a href="<?= BASE_URL ?>/payroll/records.php" class="btn btn-secondary" style="padding:9px 14px;" title="Clear all filters">
                        <i class="fa-solid fa-rotate-left"></i> Reset
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Totals Summary Grid -->
<div class="stats-grid directory-stats-grid" style="margin-bottom:24px;">
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Net Salary</div>
            <div class="stat-value" style="font-size:1.15rem;">Rs. <?= number_format($totals['total_net']) ?></div>
            <div class="stat-sub">Sum of net payable</div>
        </div>
        <div class="stat-icon-wrapper icon-purple"><i class="fa-solid fa-sack-dollar"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Amount Paid</div>
            <div class="stat-value" style="color:var(--success);font-size:1.15rem;">Rs. <?= number_format($totals['total_paid']) ?></div>
            <div class="stat-sub">Disbursed to teachers</div>
        </div>
        <div class="stat-icon-wrapper icon-green"><i class="fa-solid fa-money-bill-check"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Remaining Balance</div>
            <div class="stat-value" style="color:var(--danger);font-size:1.15rem;">Rs. <?= number_format($totals['total_remaining']) ?></div>
            <div class="stat-sub">Pending disbursement</div>
        </div>
        <div class="stat-icon-wrapper icon-pink"><i class="fa-solid fa-hand-holding-dollar"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Records</div>
            <div class="stat-value"><?= number_format($totalRecords) ?></div>
            <div class="stat-sub">Salary records listed</div>
        </div>
        <div class="stat-icon-wrapper icon-blue"><i class="fa-solid fa-file-invoice"></i></div>
    </div>
</div>

<!-- Salary Records Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-list-check"></i>
            <span>Salary Records List</span>
        </div>
        <span class="badge badge-primary" style="font-size:.82rem;padding:5px 12px;"><?= $totalRecords ?> Record(s)</span>
    </div>

    <?php if (empty($records)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fa-solid fa-inbox"></i></div>
            <h4 class="empty-state-title">No Salary Records Found</h4>
            <p class="empty-state-text">
                <?= $isFiltered ? 'No records match your selected filter criteria. Try resetting filters.' : 'No salary records have been generated yet.' ?>
            </p>
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL ?>/payroll/records.php" class="btn btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i> Reset Filters
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/payroll/generate.php" class="btn btn-primary">
                    <i class="fa-solid fa-file-invoice-dollar"></i> Generate Monthly Salary
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Teacher Name</th>
                        <th style="text-align:center;">Salary Month</th>
                        <th style="text-align:right;">Basic Salary</th>
                        <th style="text-align:right;">Allowances & Bonuses</th>
                        <th style="text-align:right;">Deductions & Advances</th>
                        <th style="text-align:right;">Net Salary</th>
                        <th style="text-align:right;">Paid Amount</th>
                        <th style="text-align:right;">Remaining Balance</th>
                        <th style="text-align:center;">Payment Status</th>
                        <th style="text-align:right;min-width:180px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): ?>
                        <?php
                        $additions = (float)$r['allowances'] + (float)$r['bonuses'];
                        $deductions = (float)$r['deductions'] + (float)$r['advances'];
                        $statusClass = $r['payment_status'] === 'Paid' ? 'badge-success' :
                                      ($r['payment_status'] === 'Partial' ? 'badge-warning' : 'badge-secondary');
                        $statusLabel = $r['payment_status'] === 'Partial' ? 'Partially Paid' : $r['payment_status'];
                        ?>
                        <tr>
                            <td>
                                <div style="font-weight:700;color:var(--dark);"><?= e($r['teacher_name']) ?></div>
                                <div style="font-size:.75rem;color:var(--text-muted);"><?= e($r['subject']) ?></div>
                            </td>
                            <td style="text-align:center;white-space:nowrap;font-weight:600;">
                                <?= date('M Y', strtotime($r['salary_month'] . '-01')) ?>
                            </td>
                            <td style="text-align:right;font-size:.88rem;">
                                Rs. <?= number_format($r['basic_salary']) ?>
                            </td>
                            <td style="text-align:right;font-size:.88rem;color:var(--success);">
                                <?php if ($additions > 0): ?>
                                    + Rs. <?= number_format($additions) ?>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);">Rs. 0</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;font-size:.88rem;color:var(--danger);">
                                <?php if ($deductions > 0): ?>
                                    - Rs. <?= number_format($deductions) ?>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);">Rs. 0</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;font-weight:800;color:var(--primary);font-size:.95rem;">
                                Rs. <?= number_format($r['net_salary']) ?>
                            </td>
                            <td style="text-align:right;font-weight:700;color:var(--success);">
                                Rs. <?= number_format($r['paid_amount']) ?>
                            </td>
                            <td style="text-align:right;font-weight:700;color:<?= (float)$r['remaining_amount'] > 0 ? 'var(--danger)' : 'var(--text-muted)' ?>;">
                                Rs. <?= number_format($r['remaining_amount']) ?>
                            </td>
                            <td style="text-align:center;">
                                <span class="badge <?= $statusClass ?>"><?= e($statusLabel) ?></span>
                            </td>
                            <td style="text-align:right;">
                                <div class="action-buttons" style="justify-content:flex-end;gap:5px;">
                                    <!-- View Button (Opens Details Modal) -->
                                    <button type="button" class="btn btn-sm btn-info" title="View Detailed Breakdown"
                                            onclick='openViewModal(<?= json_encode($r) ?>)'>
                                        <i class="fa-solid fa-eye"></i> View
                                    </button>

                                    <!-- Edit Button (Allowed to adjust before payment / partial) -->
                                    <a href="<?= BASE_URL ?>/payroll/edit.php?id=<?= (int)$r['id'] ?>"
                                       class="btn btn-sm btn-warning" title="Edit salary details">
                                        <i class="fa-solid fa-pen-to-square"></i> Edit
                                    </a>

                                    <!-- Pay Button (if not fully paid) -->
                                    <?php if ($r['payment_status'] !== 'Paid'): ?>
                                        <a href="<?= BASE_URL ?>/payroll/pay.php?salary_id=<?= (int)$r['id'] ?>"
                                           class="btn btn-sm btn-success" style="background:var(--success);border-color:var(--success);" title="Record Payment">
                                            <i class="fa-solid fa-hand-holding-dollar"></i> Pay
                                        </a>
                                    <?php endif; ?>

                                    <!-- Print Slip Button -->
                                    <a href="<?= BASE_URL ?>/payroll/slip.php?id=<?= (int)$r['id'] ?>"
                                       class="btn btn-sm btn-secondary" target="_blank" title="Print Salary Slip">
                                        <i class="fa-solid fa-print"></i> Print
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination-wrapper" style="padding:16px 20px;border-top:1px solid var(--border);">
                <div class="pagination-info">
                    Showing <strong><?= ($offset + 1) ?></strong> to <strong><?= min($offset + $limit, $totalRecords) ?></strong> of <strong><?= $totalRecords ?></strong> records
                </div>
                <ul class="pagination-list">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a href="<?= $page > 1 ? salary_page_url($page - 1) : '#' ?>" class="page-link" aria-label="Previous">
                            <i class="fa-solid fa-chevron-left"></i>
                        </a>
                    </li>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= $page == $i ? 'active' : '' ?>">
                            <a href="<?= salary_page_url($i) ?>" class="page-link"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a href="<?= $page < $totalPages ? salary_page_url($page + 1) : '#' ?>" class="page-link" aria-label="Next">
                            <i class="fa-solid fa-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Modal: View Salary Details -->
<div class="modal-overlay" id="salaryViewModal" role="dialog" aria-modal="true" style="display:none;z-index:9999;">
    <div class="modal-box" style="max-width:620px;text-align:left;padding:26px;">
        <div style="display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--border);padding-bottom:14px;margin-bottom:18px;">
            <div style="display:flex;align-items:center;gap:10px;">
                <div style="width:38px;height:38px;background:linear-gradient(135deg,var(--primary),#3b82f6);color:#fff;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:18px;">
                    <i class="fa-solid fa-receipt"></i>
                </div>
                <div>
                    <h3 style="margin:0;font-size:1.15rem;font-weight:800;color:var(--dark);" id="vmTeacherName">Teacher Salary Details</h3>
                    <div style="font-size:.8rem;color:var(--text-muted);" id="vmMonth">Month Details</div>
                </div>
            </div>
            <button type="button" style="background:none;border:none;font-size:22px;color:var(--text-muted);cursor:pointer;" onclick="closeViewModal()">&times;</button>
        </div>

        <div style="background:var(--light,#f8f9fa);border-radius:8px;padding:14px 18px;margin-bottom:18px;">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;font-size:.88rem;">
                <div><span style="color:var(--text-muted);">Basic Monthly Salary:</span> <strong id="vmBasic" style="float:right;">Rs. 0</strong></div>
                <div><span style="color:var(--text-muted);">Allowances:</span> <strong id="vmAllowances" style="float:right;color:var(--success);">+ Rs. 0</strong></div>
                <div><span style="color:var(--text-muted);">Bonuses:</span> <strong id="vmBonuses" style="float:right;color:var(--success);">+ Rs. 0</strong></div>
                <div><span style="color:var(--text-muted);">Deductions:</span> <strong id="vmDeductions" style="float:right;color:var(--danger);">- Rs. 0</strong></div>
                <div><span style="color:var(--text-muted);">Advances:</span> <strong id="vmAdvances" style="float:right;color:var(--danger);">- Rs. 0</strong></div>
                <div><span style="color:var(--text-muted);">Net Calculated:</span> <strong id="vmNet" style="float:right;color:var(--primary);font-size:1rem;">Rs. 0</strong></div>
            </div>
        </div>

        <div style="border:1px solid var(--border);border-radius:8px;padding:14px 18px;margin-bottom:20px;display:grid;grid-template-columns:repeat(3,1fr);gap:10px;text-align:center;">
            <div>
                <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;">TOTAL NET</div>
                <div id="vmBoxNet" style="font-weight:800;font-size:1.05rem;color:var(--primary);margin-top:2px;">Rs. 0</div>
            </div>
            <div>
                <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;">PAID SO FAR</div>
                <div id="vmBoxPaid" style="font-weight:800;font-size:1.05rem;color:var(--success);margin-top:2px;">Rs. 0</div>
            </div>
            <div>
                <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;">REMAINING DUE</div>
                <div id="vmBoxRemaining" style="font-weight:800;font-size:1.05rem;color:var(--danger);margin-top:2px;">Rs. 0</div>
            </div>
        </div>

        <div style="font-size:.85rem;margin-bottom:18px;">
            <div style="color:var(--text-muted);margin-bottom:4px;"><strong>Payment Status:</strong> <span id="vmStatusBadge" class="badge"></span></div>
            <div style="color:var(--text-muted);margin-bottom:4px;"><strong>Payment Method:</strong> <span id="vmMethod">—</span></div>
            <div style="color:var(--text-muted);margin-bottom:4px;"><strong>Last Payment Date:</strong> <span id="vmDate">—</span></div>
            <div style="color:var(--text-muted);margin-bottom:4px;"><strong>Reference No:</strong> <span id="vmRef">—</span></div>
            <div style="color:var(--text-muted);"><strong>Remarks:</strong> <span id="vmRemarks">—</span></div>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:10px;border-top:1px solid var(--border);padding-top:16px;">
            <button type="button" class="btn btn-secondary" onclick="closeViewModal()">Close</button>
            <a href="#" id="vmEditLink" class="btn btn-warning"><i class="fa-solid fa-pen-to-square"></i> Edit</a>
            <a href="#" id="vmPayLink" class="btn btn-success" style="background:var(--success);border-color:var(--success);"><i class="fa-solid fa-hand-holding-dollar"></i> Pay</a>
            <a href="#" id="vmSlipLink" class="btn btn-primary" target="_blank"><i class="fa-solid fa-print"></i> Print Slip</a>
        </div>
    </div>
</div>

<script>
function openViewModal(rec) {
    document.getElementById('vmTeacherName').textContent = rec.teacher_name + ' (' + (rec.subject || '') + ')';
    document.getElementById('vmMonth').textContent = 'Salary Month: ' + rec.salary_month;

    document.getElementById('vmBasic').textContent = 'Rs. ' + Number(rec.basic_salary).toLocaleString('en-PK');
    document.getElementById('vmAllowances').textContent = '+ Rs. ' + Number(rec.allowances).toLocaleString('en-PK');
    document.getElementById('vmBonuses').textContent = '+ Rs. ' + Number(rec.bonuses).toLocaleString('en-PK');
    document.getElementById('vmDeductions').textContent = '- Rs. ' + Number(rec.deductions).toLocaleString('en-PK');
    document.getElementById('vmAdvances').textContent = '- Rs. ' + Number(rec.advances).toLocaleString('en-PK');
    document.getElementById('vmNet').textContent = 'Rs. ' + Number(rec.net_salary).toLocaleString('en-PK');

    document.getElementById('vmBoxNet').textContent = 'Rs. ' + Number(rec.net_salary).toLocaleString('en-PK');
    document.getElementById('vmBoxPaid').textContent = 'Rs. ' + Number(rec.paid_amount).toLocaleString('en-PK');
    document.getElementById('vmBoxRemaining').textContent = 'Rs. ' + Number(rec.remaining_amount).toLocaleString('en-PK');

    const statusBadge = document.getElementById('vmStatusBadge');
    statusBadge.textContent = rec.payment_status === 'Partial' ? 'Partially Paid' : rec.payment_status;
    statusBadge.className = 'badge ' + (rec.payment_status === 'Paid' ? 'badge-success' : (rec.payment_status === 'Partial' ? 'badge-warning' : 'badge-secondary'));

    document.getElementById('vmMethod').textContent = rec.payment_method || 'N/A';
    document.getElementById('vmDate').textContent = rec.payment_date || 'Pending';
    document.getElementById('vmRef').textContent = rec.reference_no || 'None';
    document.getElementById('vmRemarks').textContent = rec.remarks || 'None';

    document.getElementById('vmEditLink').href = '<?= BASE_URL ?>/payroll/edit.php?id=' + rec.id;
    document.getElementById('vmSlipLink').href = '<?= BASE_URL ?>/payroll/slip.php?id=' + rec.id;

    const payBtn = document.getElementById('vmPayLink');
    if (rec.payment_status === 'Paid') {
        payBtn.style.display = 'none';
    } else {
        payBtn.style.display = 'inline-flex';
        payBtn.href = '<?= BASE_URL ?>/payroll/pay.php?salary_id=' + rec.id;
    }

    document.getElementById('salaryViewModal').style.display = 'flex';
}

function closeViewModal() {
    document.getElementById('salaryViewModal').style.display = 'none';
}

window.addEventListener('click', function(e) {
    const modal = document.getElementById('salaryViewModal');
    if (e.target === modal) {
        closeViewModal();
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
