<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Due Payments';
$activePage = 'fees_dues_list';

// Filter inputs
$search = trim($_GET['search'] ?? '');
$filterMonth = trim($_GET['month'] ?? '');
$filterClass = trim($_GET['class'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15;

try {
    // 1. Fetch distinct months for dues filter dropdown
    $monthStmt = $pdo->query("SELECT DISTINCT fee_month FROM fees WHERE due_amount > 0 ORDER BY fee_month DESC");
    $monthsList = $monthStmt->fetchAll(PDO::FETCH_COLUMN);

    // 2. Standard 12 Classes
    $classesList = [
        'Class 1', 'Class 2', 'Class 3', 'Class 4',
        'Class 5', 'Class 6', 'Class 7', 'Class 8',
        'Class 9', 'Class 10', 'Class 11', 'Class 12'
    ];

    // 3. Summary Statistics for Outstanding Dues
    $statTotalDueAmount = (float)$pdo->query("SELECT COALESCE(SUM(due_amount), 0) FROM fees WHERE due_amount > 0")->fetchColumn();
    $statTotalDueStudents = (int)$pdo->query("SELECT COUNT(DISTINCT student_id) FROM fees WHERE due_amount > 0")->fetchColumn();
    $statTotalDueInvoices = (int)$pdo->query("SELECT COUNT(*) FROM fees WHERE due_amount > 0")->fetchColumn();

    // 4. Build Filter Query for Dues
    $whereClauses = ["f.due_amount > 0"];
    $params = [];

    if ($search !== '') {
        $cleanSearch = trim(ltrim($search, '#'));
        if (is_numeric($cleanSearch)) {
            $whereClauses[] = "(s.id = :search_id OR s.student_name LIKE :search1 OR s.roll_number LIKE :search2 OR s.father_name LIKE :search3 OR s.phone LIKE :search4)";
            $params[':search_id'] = (int)$cleanSearch;
            $params[':search1'] = "%{$search}%";
            $params[':search2'] = "%{$search}%";
            $params[':search3'] = "%{$search}%";
            $params[':search4'] = "%{$search}%";
        } else {
            $whereClauses[] = "(s.student_name LIKE :search1 OR s.roll_number LIKE :search2 OR s.father_name LIKE :search3 OR s.phone LIKE :search4)";
            $params[':search1'] = "%{$search}%";
            $params[':search2'] = "%{$search}%";
            $params[':search3'] = "%{$search}%";
            $params[':search4'] = "%{$search}%";
        }
    }

    if ($filterMonth !== '') {
        $whereClauses[] = "f.fee_month = :fmonth";
        $params[':fmonth'] = $filterMonth;
    }

    if ($filterClass !== '') {
        $whereClauses[] = "s.class = :fclass";
        $params[':fclass'] = $filterClass;
    }

    $whereSql = implode(" AND ", $whereClauses);

    // Count matching records for pagination
    $countSql = "
        SELECT COUNT(*) AS total 
        FROM fees f 
        JOIN students s ON f.student_id = s.id 
        WHERE {$whereSql}
    ";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalFiltered = (int)$countStmt->fetch()['total'];

    // Pagination calculations
    $totalPages = max(1, (int)ceil($totalFiltered / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $limit;

    // Fetch Due records
    $dataSql = "
        SELECT 
            f.*, 
            s.student_name, 
            s.father_name, 
            s.class, 
            s.section, 
            s.roll_number, 
            s.phone,
            s.student_photo
        FROM fees f
        JOIN students s ON f.student_id = s.id
        WHERE {$whereSql}
        ORDER BY f.due_amount DESC, f.id DESC
        LIMIT :limit OFFSET :offset
    ";
    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $key => $val) {
        $dataStmt->bindValue($key, $val);
    }
    $dataStmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $dataStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $dataStmt->execute();
    $dueRecords = $dataStmt->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $monthsList = [];
    $statTotalDueAmount = 0;
    $statTotalDueStudents = 0;
    $statTotalDueInvoices = 0;
    $totalFiltered = 0;
    $totalPages = 1;
    $dueRecords = [];
}

// Helper to preserve active query parameters in pagination URLs
function get_dues_page_url($targetPage) {
    $queryParams = $_GET;
    $queryParams['page'] = $targetPage;
    return BASE_URL . '/fees/dues.php?' . http_build_query($queryParams);
}

$isFiltered = ($search !== '' || $filterMonth !== '' || $filterClass !== '');

include __DIR__ . '/../includes/header.php';
?>

<!-- Header & Quick Actions -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-hand-holding-dollar" style="color: var(--danger); margin-right: 8px;"></i>
                Outstanding Due Payments List
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Review all students who have pending fee balances and collect due payments.
            </p>
        </div>

        <div class="quick-actions-bar">
            <a href="<?= BASE_URL; ?>/fees/pay_due.php" class="btn btn-primary">
                <i class="fa-solid fa-money-bill-check"></i> Pay Due Amount
            </a>
            <a href="<?= BASE_URL; ?>/fees/add.php" class="btn btn-secondary">
                <i class="fa-solid fa-plus"></i> Add Student Fee
            </a>
            <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-receipt"></i> All Fee Records
            </a>
        </div>
    </div>
</div>

<!-- Stats Overview Cards -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); margin-bottom: 24px;">
    <!-- Total Outstanding Dues -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Outstanding Dues</div>
            <div class="stat-value" style="color: var(--danger);">Rs. <?= number_format($statTotalDueAmount, 2); ?></div>
            <div class="stat-sub">Pending Student Fees</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-hand-holding-dollar"></i>
        </div>
    </div>

    <!-- Students with Dues -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Students with Dues</div>
            <div class="stat-value" style="color: var(--primary);"><?= number_format($statTotalDueStudents); ?></div>
            <div class="stat-sub">Distinct Students</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-user-clock"></i>
        </div>
    </div>

    <!-- Unsettled Fee Invoices -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Unsettled Invoices</div>
            <div class="stat-value"><?= number_format($statTotalDueInvoices); ?></div>
            <div class="stat-sub">Due Monthly Cycles</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-file-invoice-dollar"></i>
        </div>
    </div>
</div>

<!-- Filter & Search Bar -->
<div class="card" style="margin-bottom: 20px;">
    <form method="GET" action="<?= BASE_URL; ?>/fees/dues.php" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
        <div style="flex: 1 1 200px;">
            <label class="form-label" style="font-size: 0.8rem; margin-bottom: 4px;">Search Student</label>
            <input type="text" name="search" class="form-control" placeholder="Search by student name, roll no..." value="<?= e($search); ?>">
        </div>

        <div style="flex: 0 1 170px;">
            <label class="form-label" style="font-size: 0.8rem; margin-bottom: 4px;">Class</label>
            <select name="class" class="form-control">
                <option value="">All Classes</option>
                <?php foreach ($classesList as $cls): ?>
                    <option value="<?= e($cls); ?>" <?= ($filterClass === $cls) ? 'selected' : ''; ?>><?= e($cls); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="flex: 0 1 170px;">
            <label class="form-label" style="font-size: 0.8rem; margin-bottom: 4px;">Fee Month</label>
            <select name="month" class="form-control">
                <option value="">All Months</option>
                <?php foreach ($monthsList as $m): ?>
                    <option value="<?= e($m); ?>" <?= ($filterMonth === $m) ? 'selected' : ''; ?>><?= e($m); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="height: 40px;">
                <i class="fa-solid fa-magnifying-glass"></i> Search
            </button>
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/fees/dues.php" class="btn btn-secondary" style="height: 40px;" title="Clear Filters">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Due Fee Records Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-triangle-exclamation" style="color: var(--danger);"></i>
            <span>Pending Student Dues (<?= number_format($totalFiltered); ?> entries)</span>
        </div>
        <a href="<?= BASE_URL; ?>/fees/pay_due.php" class="btn btn-sm btn-primary">
            <i class="fa-solid fa-hand-holding-dollar"></i> Pay Due Amount
        </a>
    </div>

    <?php if (empty($dueRecords)): ?>
        <div style="text-align: center; padding: 48px 20px;">
            <div style="width: 64px; height: 64px; border-radius: 50%; background: #ecfdf5; display: inline-flex; align-items: center; justify-content: center; color: var(--success); font-size: 1.8rem; margin-bottom: 16px;">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <h3 style="font-size: 1.15rem; color: var(--dark); font-weight: 700; margin-bottom: 6px;">No Outstanding Dues Found</h3>
            <p style="color: var(--text-muted); font-size: 0.9rem; max-width: 420px; margin: 0 auto 20px;">
                <?= $isFiltered ? 'No students with outstanding dues match your active search and filter criteria.' : 'Great news! There are currently no pending fee dues in the system.'; ?>
            </p>
            <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-receipt"></i> View All Fee Records
            </a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th>Section</th>
                        <th>Fee Month</th>
                        <th>Fee Amount</th>
                        <th>Already Paid</th>
                        <th>Due Amount</th>
                        <th>Last Payment Date</th>
                        <th style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($dueRecords as $index => $due): ?>
                        <?php 
                            $rowNum = $offset + $index + 1;
                            $mObj = DateTime::createFromFormat('Y-m', $due['fee_month']);
                            $monthFormatted = $mObj ? $mObj->format('F Y') : $due['fee_month'];
                        ?>
                        <tr>
                            <td style="color: var(--text-muted); font-weight: 600;"><?= $rowNum; ?></td>
                            <td>
                                <div class="student-cell" style="display: flex; align-items: center; gap: 10px;">
                                    <div class="avatar-placeholder" style="width: 36px; height: 36px; font-size: 0.85rem; flex-shrink: 0;">
                                        <?= strtoupper(substr($due['student_name'], 0, 1)); ?>
                                    </div>
                                    <div>
                                        <div class="student-title">
                                            <a href="<?= BASE_URL; ?>/students/view.php?id=<?= $due['student_id']; ?>" style="color: var(--dark); font-weight: 700;">
                                                <?= e($due['student_name']); ?>
                                            </a>
                                        </div>
                                        <div class="student-sub">Roll No: <?= e($due['roll_number']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge badge-primary"><?= e($due['class']); ?></span>
                            </td>
                            <td>
                                <span class="badge badge-info">Section <?= e($due['section']); ?></span>
                            </td>
                            <td>
                                <strong style="color: var(--dark);"><?= e($monthFormatted); ?></strong>
                                <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($due['fee_month']); ?></div>
                            </td>
                            <td style="font-weight: 600; color: var(--dark);">
                                Rs. <?= number_format($due['fee_amount'], 2); ?>
                            </td>
                            <td style="font-weight: 700; color: var(--success);">
                                Rs. <?= number_format($due['paid_amount'], 2); ?>
                            </td>
                            <td style="font-weight: 800; color: var(--danger); font-size: 1rem;">
                                Rs. <?= number_format($due['due_amount'], 2); ?>
                            </td>
                            <td>
                                <span style="font-size: 0.85rem; color: var(--text-muted);">
                                    <?= date('M d, Y', strtotime($due['payment_date'])); ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <div class="action-buttons" style="justify-content: flex-end; gap: 6px;">
                                    <a href="<?= BASE_URL; ?>/fees/pay_due.php?fee_id=<?= $due['id']; ?>&student_id=<?= $due['student_id']; ?>&class=<?= urlencode($due['class']); ?>" class="btn btn-sm btn-primary" title="Collect Due Payment">
                                        <i class="fa-solid fa-money-bill-check"></i> Pay Due
                                    </a>
                                    <a href="<?= BASE_URL; ?>/fees/receipt.php?id=<?= $due['id']; ?>" class="btn btn-sm btn-secondary" title="Print Fee Invoice Receipt">
                                        <i class="fa-solid fa-print"></i> Print Receipt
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
            <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 20px; flex-wrap: wrap; gap: 12px;">
                <div style="font-size: 0.85rem; color: var(--text-muted);">
                    Showing <?= $offset + 1; ?> to <?= min($offset + $limit, $totalFiltered); ?> of <?= number_format($totalFiltered); ?> records
                </div>
                <div style="display: flex; gap: 6px;">
                    <?php if ($page > 1): ?>
                        <a href="<?= get_dues_page_url($page - 1); ?>" class="btn btn-sm btn-secondary">
                            <i class="fa-solid fa-chevron-left"></i> Prev
                        </a>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="<?= get_dues_page_url($i); ?>" class="btn btn-sm <?= ($i === $page) ? 'btn-primary' : 'btn-secondary'; ?>">
                            <?= $i; ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= get_dues_page_url($page + 1); ?>" class="btn btn-sm btn-secondary">
                            Next <i class="fa-solid fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
