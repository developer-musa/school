<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Fee Records';
$activePage = 'fees_list';

// Filter inputs
$search = trim($_GET['search'] ?? '');
$filterMonth = trim($_GET['month'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterClass = trim($_GET['class'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15; // 15 records per page

try {
    // 1. Fetch distinct months for filter dropdown
    $monthStmt = $pdo->query("SELECT DISTINCT fee_month FROM fees ORDER BY fee_month DESC");
    $monthsList = $monthStmt->fetchAll(PDO::FETCH_COLUMN);

    // 2. Fetch distinct classes for filter dropdown
    $classesList = [
        'Class 1', 'Class 2', 'Class 3', 'Class 4',
        'Class 5', 'Class 6', 'Class 7', 'Class 8',
        'Class 9', 'Class 10', 'Class 11', 'Class 12'
    ];

    // Dynamic student counts for class fee cards
    $classCountStmt = $pdo->query("SELECT class, COUNT(*) as count FROM students GROUP BY class");
    $rawClassCounts = $classCountStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $classCounts = [];
    $totalEnrolledStudents = 0;
    foreach ($classesList as $c) {
        preg_match('/\d+/', $c, $cM);
        $num = $cM[0] ?? '';
        $cnt = 0;
        if (isset($rawClassCounts[$c])) {
            $cnt += (int)$rawClassCounts[$c];
        }
        if ($num !== '' && isset($rawClassCounts[$num])) {
            $cnt += (int)$rawClassCounts[$num];
        }
        if ($num !== '' && isset($rawClassCounts["Grade " . $num])) {
            $cnt += (int)$rawClassCounts["Grade " . $num];
        }
        $classCounts[$c] = $cnt;
        $totalEnrolledStudents += $cnt;
    }

    // 3. Overall Statistics
    $statTotalFees = (float)$pdo->query("SELECT COALESCE(SUM(fee_amount), 0) FROM fees")->fetchColumn();
    $statPaidFees = (float)$pdo->query("SELECT COALESCE(SUM(paid_amount), 0) FROM fees")->fetchColumn();
    $statDueFees = (float)$pdo->query("SELECT COALESCE(SUM(due_amount), 0) FROM fees")->fetchColumn();
    $statTotalRecords = (int)$pdo->query("SELECT COUNT(*) FROM fees")->fetchColumn();

    // 4. Build Filter Query with prepared statements
    $whereClauses = ["1=1"];
    $params = [];

    if ($search !== '') {
        $cleanSearch = trim(ltrim($search, '#'));
        if (is_numeric($cleanSearch)) {
            $whereClauses[] = "(s.id = :search_id OR s.student_name LIKE :search1 OR s.roll_number LIKE :search2 OR s.father_name LIKE :search3 OR f.remarks LIKE :search4)";
            $params[':search_id'] = (int)$cleanSearch;
            $params[':search1'] = "%{$search}%";
            $params[':search2'] = "%{$search}%";
            $params[':search3'] = "%{$search}%";
            $params[':search4'] = "%{$search}%";
        } else {
            $whereClauses[] = "(s.student_name LIKE :search1 OR s.roll_number LIKE :search2 OR s.father_name LIKE :search3 OR f.remarks LIKE :search4)";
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

    if ($filterStatus !== '') {
        $whereClauses[] = "f.payment_status = :fstatus";
        $params[':fstatus'] = $filterStatus;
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

    // Fetch paginated fee records
    $dataSql = "
        SELECT 
            f.*, 
            s.student_name, 
            s.father_name, 
            s.class, 
            s.section, 
            s.roll_number, 
            s.student_photo
        FROM fees f
        JOIN students s ON f.student_id = s.id
        WHERE {$whereSql}
        ORDER BY f.id DESC
        LIMIT :limit OFFSET :offset
    ";
    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $key => $val) {
        $dataStmt->bindValue($key, $val);
    }
    $dataStmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $dataStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $dataStmt->execute();
    $feeRecords = $dataStmt->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $monthsList = [];
    $statTotalFees = 0;
    $statPaidFees = 0;
    $statDueFees = 0;
    $statTotalRecords = 0;
    $totalFiltered = 0;
    $totalPages = 1;
    $feeRecords = [];
}

// Helper to preserve active query parameters in pagination URLs
function get_fees_page_url($targetPage) {
    $queryParams = $_GET;
    $queryParams['page'] = $targetPage;
    return BASE_URL . '/fees/index.php?' . http_build_query($queryParams);
}

$isFiltered = ($search !== '' || $filterMonth !== '' || $filterStatus !== '' || $filterClass !== '');

include __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-receipt" style="color: var(--primary); margin-right: 8px;"></i>
                Fees Module Directory
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Browse fee records by class cards or filter transactions across all grades.
            </p>
        </div>

        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/fees/pay_due.php" class="btn btn-secondary" style="border-color: #0284c7; color: #0284c7;">
                <i class="fa-solid fa-hand-holding-dollar"></i> Pay Due Amount
            </a>
            <a href="<?= BASE_URL; ?>/fees/dues.php" class="btn btn-secondary">
                <i class="fa-solid fa-list-check"></i> Due Payments
            </a>
            <a href="<?= BASE_URL; ?>/fees/add.php" class="btn btn-primary">
                <i class="fa-solid fa-plus"></i> Collect Fee
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     1. CLASS-WISE FEE NAVIGATION CARDS (Class 1 to Class 12)
     ======================================================================== -->
<div style="margin-bottom: 28px;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px;">
        <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-layer-group" style="color: var(--primary);"></i>
            <span>Classes</span>
        </h3>
        <span style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">
            Total Enrolled: <strong><?= $totalEnrolledStudents; ?> Students</strong>
        </span>
    </div>

    <div class="classes-grid">
        <?php foreach ($classesList as $index => $cName): ?>
            <?php
            preg_match('/\d+/', $cName, $matches);
            $cNum = $matches[0] ?? ($index + 1);
            ?>
            <div class="class-card">
                <div class="class-card-header">
                    <div class="class-icon-circle">
                        <span><?= $cNum; ?></span>
                    </div>
                </div>

                <div class="class-card-body">
                    <h4 class="class-card-title"><?= e($cName); ?></h4>
                </div>

                <div class="class-card-footer">
                    <a href="<?= BASE_URL; ?>/fees/class.php?class=<?= $cNum; ?>" class="btn btn-primary class-card-btn">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i> View Fee Records
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Section Header for Global Fee Overview & Records -->
<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
    <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 8px;">
        <i class="fa-solid fa-chart-pie" style="color: var(--primary);"></i>
        <span>Overall Fee Overview & Records</span>
    </h3>
    <span style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">
        Showing all fee transaction logs across all classes
    </span>
</div>

<!-- Stats Overview Cards -->
<div class="stats-grid directory-stats-grid">
    <!-- Total Collected -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Collected</div>
            <div class="stat-value" style="color: var(--success);">Rs. <?= number_format($statPaidFees, 2); ?></div>
            <div class="stat-sub">Total Paid Fees</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-money-bill-check"></i>
        </div>
    </div>

    <!-- Total Due -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Outstanding</div>
            <div class="stat-value" style="color: var(--danger);">Rs. <?= number_format($statDueFees, 2); ?></div>
            <div class="stat-sub">Pending Due Amount</div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-hand-holding-dollar"></i>
        </div>
    </div>

    <!-- Total Invoiced -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Invoiced</div>
            <div class="stat-value">Rs. <?= number_format($statTotalFees, 2); ?></div>
            <div class="stat-sub">Fee Invoices Generated</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-file-invoice-dollar"></i>
        </div>
    </div>

    <!-- Total Records -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Records</div>
            <div class="stat-value"><?= number_format($statTotalRecords); ?></div>
            <div class="stat-sub">Monthly Fee Entries</div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-list-check"></i>
        </div>
    </div>
</div>



<?php include __DIR__ . '/../includes/footer.php'; ?>
