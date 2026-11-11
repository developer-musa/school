<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
global $pdo;

$rawClass = trim($_GET['class'] ?? '');
if ($rawClass === '') {
    set_flash('danger', 'No class specified. Please select a class.');
    header('Location: ' . BASE_URL . '/fees/index.php');
    exit;
}

// Canonical class name parsing (matches 'Class 1', '1', 'Grade 1')
$className = is_numeric($rawClass) ? "Class " . $rawClass : $rawClass;
preg_match('/\d+/', $className, $matches);
$classNumber = $matches[0] ?? $rawClass;
$altName = "Grade " . $classNumber;

// Selected Section (Default to Section A)
$selectedSection = strtoupper(trim($_GET['section'] ?? 'A'));

$pageTitle = $className . ' (Section ' . $selectedSection . ') Fee Records';
$activePage = 'fees_list';

// Standard 12 Classes List for top class navigation
$classesList = [
    'Class 1', 'Class 2', 'Class 3', 'Class 4',
    'Class 5', 'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'Class 11', 'Class 12'
];

// Filter inputs
$search = trim($_GET['search'] ?? '');
$filterStatus = strtolower(trim($_GET['status'] ?? 'all'));
if (!in_array($filterStatus, ['all', 'paid', 'pending', 'partial', 'unpaid'])) {
    $filterStatus = 'all';
}
$selectedMonth = trim($_GET['month'] ?? '');

try {
    // 1. Fetch distinct months from database and prepare available months list
    $dbMonthsStmt = $pdo->query("SELECT DISTINCT fee_month FROM fees ORDER BY fee_month DESC");
    $dbMonths = $dbMonthsStmt->fetchAll(PDO::FETCH_COLUMN);

    $curMonth = date('Y-m');
    $availableMonths = array_unique(array_merge([$curMonth], $dbMonths));
    for ($i = -6; $i <= 2; $i++) {
        $m = date('Y-m', strtotime("$i month"));
        if (!in_array($m, $availableMonths)) {
            $availableMonths[] = $m;
        }
    }
    rsort($availableMonths);

    // Default to current month or latest month
    if ($selectedMonth === '' || !preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
        $selectedMonth = in_array($curMonth, $availableMonths) ? $curMonth : ($dbMonths[0] ?? $curMonth);
    }

    // 2. Dynamic class enrollment count for top class navigation cards
    $classCountStmt = $pdo->query("SELECT class, COUNT(*) as count FROM students GROUP BY class");
    $rawCounts = $classCountStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $classCounts = [];
    foreach ($classesList as $c) {
        preg_match('/\d+/', $c, $cM);
        $num = $cM[0] ?? '';
        $cnt = 0;
        if (isset($rawCounts[$c])) {
            $cnt += (int)$rawCounts[$c];
        }
        if ($num !== '' && isset($rawCounts[$num])) {
            $cnt += (int)$rawCounts[$num];
        }
        if ($num !== '' && isset($rawCounts["Grade " . $num])) {
            $cnt += (int)$rawCounts["Grade " . $num];
        }
        $classCounts[$c] = $cnt;
    }

    // 3. Find standard or average fee amount for this class
    $clsFeeStmt = $pdo->prepare("
        SELECT f.fee_amount 
        FROM fees f 
        JOIN students s ON f.student_id = s.id 
        WHERE (s.class = :c1 OR s.class = :c2 OR s.class = :c3) AND f.fee_amount > 0 
        ORDER BY f.id DESC 
        LIMIT 1
    ");
    $clsFeeStmt->execute([':c1' => $className, ':c2' => $rawClass, ':c3' => $altName]);
    $standardClassFee = (float)$clsFeeStmt->fetchColumn();
    if ($standardClassFee <= 0) {
        $standardClassFee = 2000.00;
    }

    // 4. Fetch active sections in database for this class
    $secStmt = $pdo->prepare("
        SELECT DISTINCT section FROM students 
        WHERE (class = :c1 OR class = :c2 OR class = :c3) AND section != '' 
        ORDER BY section ASC
    ");
    $secStmt->execute([':c1' => $className, ':c2' => $rawClass, ':c3' => $altName]);
    $activeSectionsDb = $secStmt->fetchAll(PDO::FETCH_COLUMN);

    // Section A and Section B are strictly required for every class
    $sectionsList = array_values(array_unique(array_merge(['A', 'B'], $activeSectionsDb)));
    sort($sectionsList);

    // Validate selected section
    if (!in_array($selectedSection, $sectionsList)) {
        $selectedSection = 'A';
    }

    // 5. Independent Section-Wise Fee Calculations for Each Section (Section A, Section B)
    $sectionData = [];
    $totalAllEnrolledInClass = 0;

    foreach ($sectionsList as $sec) {
        $secQuery = "
            SELECT 
                s.id AS student_id,
                s.student_name,
                s.father_name,
                s.gender,
                s.class,
                s.section,
                s.roll_number,
                s.phone,
                s.student_photo,
                f.id AS fee_id,
                f.fee_month,
                f.fee_amount,
                f.paid_amount,
                f.due_amount,
                f.payment_status,
                f.payment_date,
                f.remarks
            FROM students s
            LEFT JOIN fees f ON f.id = (
                SELECT id FROM fees 
                WHERE student_id = s.id AND fee_month = :fee_month 
                ORDER BY id DESC 
                LIMIT 1
            )
            WHERE (s.class = :c1 OR s.class = :c2 OR s.class = :c3)
              AND s.section = :sec
            ORDER BY CAST(s.roll_number AS UNSIGNED) ASC, s.student_name ASC
        ";

        $stStmt = $pdo->prepare($secQuery);
        $stStmt->execute([
            ':fee_month' => $selectedMonth,
            ':c1'        => $className,
            ':c2'        => $rawClass,
            ':c3'        => $altName,
            ':sec'       => $sec
        ]);
        $secRawStudents = $stStmt->fetchAll();

        $secPaidCount = 0;
        $secPartialCount = 0;
        $secUnpaidCount = 0;
        $secTotalFees = 0.0;
        $secCollectedFees = 0.0;
        $secOutstandingFees = 0.0;
        $processedSecStudents = [];

        foreach ($secRawStudents as $st) {
            $hasFeeRecord = !empty($st['fee_id']);
            if ($hasFeeRecord) {
                $feeAmt = (float)$st['fee_amount'];
                $paidAmt = (float)$st['paid_amount'];
                $dueAmt = (float)$st['due_amount'];

                // Full payment requires remaining due <= 0 and paid >= fee
                if ($dueAmt <= 0 && $paidAmt >= $feeAmt && $feeAmt > 0) {
                    $status = 'Paid';
                } elseif ($paidAmt > 0 && $dueAmt > 0) {
                    $status = 'Partial';
                } else {
                    $status = 'Unpaid';
                }
            } else {
                $feeAmt = $standardClassFee;
                $paidAmt = 0.00;
                $dueAmt = $standardClassFee;
                $status = 'Unpaid';
            }

            $secTotalFees += $feeAmt;
            $secCollectedFees += $paidAmt;
            $secOutstandingFees += $dueAmt;

            if ($status === 'Paid') {
                $secPaidCount++;
            } elseif ($status === 'Partial') {
                $secPartialCount++;
            } else {
                $secUnpaidCount++;
            }

            $processedSecStudents[] = array_merge($st, [
                'effective_fee'    => $feeAmt,
                'effective_paid'   => $paidAmt,
                'effective_due'    => $dueAmt,
                'effective_status' => $status,
                'has_record'       => $hasFeeRecord,
            ]);
        }

        $totalAllEnrolledInClass += count($processedSecStudents);

        $sectionData[$sec] = [
            'students'          => $processedSecStudents,
            'total_students'    => count($processedSecStudents),
            'paid_count'        => $secPaidCount,
            'partial_count'     => $secPartialCount,
            'unpaid_count'      => $secUnpaidCount,
            'pending_count'     => $secPartialCount + $secUnpaidCount,
            'total_fees'        => $secTotalFees,
            'collected_fees'    => $secCollectedFees,
            'outstanding_fees'  => $secOutstandingFees,
        ];
    }

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $availableMonths = [date('Y-m')];
    $selectedMonth = date('Y-m');
    $standardClassFee = 2000.00;
    $classCounts = [];
    $sectionsList = ['A', 'B'];
    $sectionData = [
        'A' => ['students' => [], 'total_students' => 0, 'paid_count' => 0, 'partial_count' => 0, 'unpaid_count' => 0, 'pending_count' => 0, 'total_fees' => 0, 'collected_fees' => 0, 'outstanding_fees' => 0],
        'B' => ['students' => [], 'total_students' => 0, 'paid_count' => 0, 'partial_count' => 0, 'unpaid_count' => 0, 'pending_count' => 0, 'total_fees' => 0, 'collected_fees' => 0, 'outstanding_fees' => 0],
    ];
    $totalAllEnrolledInClass = 0;
}

// 6. Active Section Data & Filtering
$activeSecData = $sectionData[$selectedSection] ?? [
    'students' => [], 'total_students' => 0, 'paid_count' => 0, 'partial_count' => 0,
    'unpaid_count' => 0, 'pending_count' => 0, 'total_fees' => 0.0, 'collected_fees' => 0.0, 'outstanding_fees' => 0.0
];

$paidGroup = [];
$pendingGroup = [];

foreach ($activeSecData['students'] as $st) {
    // Search filter
    if ($search !== '') {
        $match = (
            stripos($st['student_name'] ?? '', $search) !== false ||
            stripos((string)($st['roll_number'] ?? ''), $search) !== false ||
            stripos((string)($st['student_id'] ?? ''), $search) !== false ||
            stripos($st['father_name'] ?? '', $search) !== false
        );
        if (!$match) {
            continue;
        }
    }

    $status = $st['effective_status'];

    if ($status === 'Paid') {
        if ($filterStatus === 'all' || $filterStatus === 'paid') {
            $paidGroup[] = $st;
        }
    } elseif ($status === 'Partial') {
        if ($filterStatus === 'all' || $filterStatus === 'partial' || $filterStatus === 'pending') {
            $pendingGroup[] = $st;
        }
    } else { // Unpaid
        if ($filterStatus === 'all' || $filterStatus === 'unpaid' || $filterStatus === 'pending') {
            $pendingGroup[] = $st;
        }
    }
}

// Sort Paid Group: Latest payment date, newest first
usort($paidGroup, function($a, $b) {
    $dateA = !empty($a['payment_date']) ? strtotime($a['payment_date']) : 0;
    $dateB = !empty($b['payment_date']) ? strtotime($b['payment_date']) : 0;
    if ($dateA !== $dateB) {
        return $dateB <=> $dateA;
    }
    $rollA = (int)($a['roll_number'] ?? 0);
    $rollB = (int)($b['roll_number'] ?? 0);
    if ($rollA !== $rollB) {
        return $rollA <=> $rollB;
    }
    return strcasecmp($a['student_name'] ?? '', $b['student_name'] ?? '');
});

// Sort Pending Group: Unpaid first, then Partial, then roll number
usort($pendingGroup, function($a, $b) {
    $isPartialA = ($a['effective_paid'] > 0) ? 1 : 0;
    $isPartialB = ($b['effective_paid'] > 0) ? 1 : 0;
    if ($isPartialA !== $isPartialB) {
        return $isPartialA <=> $isPartialB;
    }
    $rollA = (int)($a['roll_number'] ?? 0);
    $rollB = (int)($b['roll_number'] ?? 0);
    if ($rollA !== $rollB) {
        return $rollA <=> $rollB;
    }
    return strcasecmp($a['student_name'] ?? '', $b['student_name'] ?? '');
});

// Format month for display
$monthObj = DateTime::createFromFormat('Y-m', $selectedMonth);
$monthFormatted = $monthObj ? $monthObj->format('F Y') : $selectedMonth;

$isFiltered = ($search !== '' || $filterStatus !== 'all');

include __DIR__ . '/../includes/header.php';
?>

<!-- ========================================================================
     1. CLASS CARDS NAVIGATION RIBBON (Class 1 to Class 12)
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="margin-bottom: 14px;">
        <div class="card-title">
            <i class="fa-solid fa-layer-group"></i>
            <span>Academic Classes</span>
        </div>
        <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600;">
            Select any class to manage independent fee records
        </span>
    </div>

    <div class="classes-grid" style="margin-bottom: 0;">
        <?php foreach ($classesList as $index => $cName): ?>
            <?php
            preg_match('/\d+/', $cName, $cMatches);
            $cNum = $cMatches[0] ?? ($index + 1);
            $isCurrentClass = ($cNum == $classNumber || $cName === $className);
            ?>
            <div class="class-card <?= $isCurrentClass ? 'active-class-card' : ''; ?>" style="<?= $isCurrentClass ? 'border-color: var(--primary); background-color: #f5f7ff;' : ''; ?>">
                <div class="class-card-header">
                    <div class="class-icon-circle" style="<?= $isCurrentClass ? 'background: var(--primary); color: #fff;' : ''; ?>">
                        <span><?= $cNum; ?></span>
                    </div>
                </div>

                <div class="class-card-body">
                    <h4 class="class-card-title"><?= e($cName); ?></h4>
                </div>

                <div class="class-card-footer">
                    <a href="<?= BASE_URL; ?>/fees/class.php?class=<?= $cNum; ?>&section=<?= urlencode($selectedSection); ?>&month=<?= urlencode($selectedMonth); ?>" class="btn <?= $isCurrentClass ? 'btn-primary' : 'btn-secondary'; ?> class-card-btn">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i> <?= $isCurrentClass ? 'Selected' : 'View Fee Records'; ?>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ========================================================================
     2. SELECTED CLASS BANNER & QUICK ACTIONS
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div class="class-badge-lg">
                <i class="fa-solid fa-receipt"></i>
            </div>
            <div>
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <h2 style="font-size: 1.4rem; font-weight: 800; color: var(--dark); margin: 0;"><?= e($className); ?> Fee Accounting</h2>
                    <span class="badge badge-primary" style="font-size: 0.85rem; padding: 5px 12px;">
                        <?= $totalAllEnrolledInClass; ?> <?= $totalAllEnrolledInClass === 1 ? 'Student Enrolled' : 'Students Enrolled'; ?>
                    </span>
                    <span class="badge badge-info" style="font-size: 0.85rem; padding: 5px 12px;">
                        <i class="fa-solid fa-calendar-days" style="margin-right: 4px;"></i>
                        Billing Month: <?= e($monthFormatted); ?>
                    </span>
                </div>
                <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                    Independent fee records and accounting for <?= e($className); ?>, kept strictly separated between Section A and Section B.
                </p>
            </div>
        </div>

        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/fees/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> All Classes
            </a>
            <a href="<?= BASE_URL; ?>/fees/add.php?class=<?= urlencode($className); ?>&section=<?= urlencode($selectedSection); ?>&month=<?= urlencode($selectedMonth); ?>" class="btn btn-primary">
                <i class="fa-solid fa-plus"></i> Collect Fee
            </a>
            <a href="<?= BASE_URL; ?>/fees/pay_due.php?class=<?= urlencode($className); ?>&section=<?= urlencode($selectedSection); ?>" class="btn btn-secondary" style="border-color: #0284c7; color: #0284c7;">
                <i class="fa-solid fa-hand-holding-dollar"></i> Pay Due Amount
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     3. SEPARATE SECTION CARDS (Section A and Section B completely separate)
     ======================================================================== -->
<div style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
        <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-people-roof" style="color: var(--primary);"></i>
            <span>Select Section for <?= e($className); ?></span>
        </h3>
        <span style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">
            Active Section: <strong>Section <?= e($selectedSection); ?></strong>
        </span>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px;">
        <?php foreach ($sectionsList as $sec): ?>
            <?php
            $isSecActive = ($sec === $selectedSection);
            $sData = $sectionData[$sec] ?? ['total_students' => 0, 'collected_fees' => 0, 'outstanding_fees' => 0, 'total_fees' => 0];
            ?>
            <div class="card" style="margin-bottom: 0; border: 2px solid <?= $isSecActive ? 'var(--primary)' : 'var(--border-color)'; ?>; background-color: <?= $isSecActive ? '#f8faff' : '#ffffff'; ?>; box-shadow: <?= $isSecActive ? 'var(--shadow-md)' : 'var(--shadow-sm)'; ?>;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div class="class-icon-circle" style="width: 44px; height: 44px; font-size: 1.1rem; <?= $isSecActive ? 'background: var(--primary); color: #fff;' : ''; ?>">
                            <span><?= e($sec); ?></span>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 1.15rem; font-weight: 800; color: var(--dark);">
                                <?= e($className); ?> — Section <?= e($sec); ?>
                            </h3>
                            <span style="font-size: 0.8rem; color: var(--text-muted); font-weight: 600;">
                                <?= $sData['total_students']; ?> Students Enrolled
                            </span>
                        </div>
                    </div>

                    <?php if ($isSecActive): ?>
                        <span class="badge badge-primary" style="font-size: 0.78rem; padding: 4px 10px;">
                            <i class="fa-solid fa-circle-check"></i> Active
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Independent Section Summary Numbers -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 14px; background: <?= $isSecActive ? '#edf2fe' : '#f8fafc'; ?>; padding: 10px; border-radius: var(--radius-md);">
                    <div>
                        <div style="font-size: 0.74rem; color: var(--text-muted); font-weight: 600;">Collected Fees</div>
                        <div style="font-size: 0.95rem; font-weight: 800; color: var(--success);">
                            Rs. <?= number_format($sData['collected_fees'], 2); ?>
                        </div>
                    </div>
                    <div>
                        <div style="font-size: 0.74rem; color: var(--text-muted); font-weight: 600;">Outstanding Due</div>
                        <div style="font-size: 0.95rem; font-weight: 800; color: var(--danger);">
                            Rs. <?= number_format($sData['outstanding_fees'], 2); ?>
                        </div>
                    </div>
                </div>

                <div>
                    <a href="<?= BASE_URL; ?>/fees/class.php?class=<?= urlencode($classNumber); ?>&section=<?= urlencode($sec); ?>&month=<?= urlencode($selectedMonth); ?>" class="btn <?= $isSecActive ? 'btn-primary' : 'btn-secondary'; ?>" style="width: 100%; justify-content: center; font-size: 0.85rem; padding: 8px 12px; font-weight: 700;">
                        <i class="fa-solid <?= $isSecActive ? 'fa-check' : 'fa-arrow-right-to-bracket'; ?>"></i>
                        <?= $isSecActive ? 'Section ' . e($sec) . ' Selected' : 'Open Section ' . e($sec); ?>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ========================================================================
     4. INDEPENDENT FINANCIAL CALCULATIONS & METRICS (Strictly for Selected Section)
     ======================================================================== -->
<div class="stats-grid" style="margin-bottom: 24px; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
    <!-- 1. Total Students in this Section -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Section <?= e($selectedSection); ?> Students</div>
            <div class="stat-value"><?= $activeSecData['total_students']; ?></div>
            <div class="stat-sub"><?= e($className); ?> Section <?= e($selectedSection); ?></div>
        </div>
        <div class="stat-icon-wrapper icon-blue">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>
    </div>

    <!-- 2. Fully Paid Students in this Section -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Fully Paid Students</div>
            <div class="stat-value" style="color: var(--success);"><?= $activeSecData['paid_count']; ?></div>
            <div class="stat-sub">100% Fees Cleared</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-circle-check"></i>
        </div>
    </div>

    <!-- 3. Fee Pending Students in this Section -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Fee Pending Students</div>
            <div class="stat-value" style="color: #ea580c;"><?= $activeSecData['pending_count']; ?></div>
            <div class="stat-sub"><?= $activeSecData['partial_count']; ?> Partial, <?= $activeSecData['unpaid_count']; ?> Unpaid</div>
        </div>
        <div class="stat-icon-wrapper icon-amber">
            <i class="fa-solid fa-clock"></i>
        </div>
    </div>

    <!-- 4. Total Fees for this Section -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Section <?= e($selectedSection); ?> Total Fees</div>
            <div class="stat-value" style="font-size: 1.25rem;">Rs. <?= number_format($activeSecData['total_fees'], 2); ?></div>
            <div class="stat-sub">Invoiced for <?= e($monthFormatted); ?></div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-file-invoice-dollar"></i>
        </div>
    </div>

    <!-- 5. Total Collected in this Section -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Amount Collected</div>
            <div class="stat-value" style="font-size: 1.25rem; color: var(--success);">Rs. <?= number_format($activeSecData['collected_fees'], 2); ?></div>
            <div class="stat-sub">Paid in Section <?= e($selectedSection); ?></div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-money-bill-check"></i>
        </div>
    </div>

    <!-- 6. Outstanding Balance in this Section -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Outstanding Due</div>
            <div class="stat-value" style="font-size: 1.25rem; color: var(--danger);">Rs. <?= number_format($activeSecData['outstanding_fees'], 2); ?></div>
            <div class="stat-sub">Balance in Section <?= e($selectedSection); ?></div>
        </div>
        <div class="stat-icon-wrapper icon-pink">
            <i class="fa-solid fa-hand-holding-dollar"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     5. SEARCH & STATUS FILTER TOOLBAR (Scoped to Current Section)
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-filter"></i>
            <span>Filter Fee Records in <?= e($className); ?> — Section <?= e($selectedSection); ?></span>
        </div>

        <?php if ($isFiltered): ?>
            <span class="badge badge-info" style="font-size: 0.8rem; padding: 6px 12px;">
                <i class="fa-solid fa-check"></i> Active Filters Applied
            </span>
        <?php endif; ?>
    </div>

    <form method="GET" action="<?= BASE_URL; ?>/fees/class.php">
        <input type="hidden" name="class" value="<?= e($classNumber); ?>">
        <input type="hidden" name="section" value="<?= e($selectedSection); ?>">

        <div class="filter-form-grid" style="grid-template-columns: 2fr 1.2fr 1.2fr auto auto;">
            <!-- Search Box -->
            <div class="search-input-group">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" name="search" class="form-control" placeholder="Search student name, father, roll no..." value="<?= e($search); ?>">
            </div>

            <!-- Month Dropdown -->
            <div>
                <select name="month" class="form-control" onchange="this.form.submit()">
                    <?php foreach ($availableMonths as $m): ?>
                        <?php
                        $mObj = DateTime::createFromFormat('Y-m', $m);
                        $mLabel = $mObj ? $mObj->format('F Y') : $m;
                        if ($m === date('Y-m')) {
                            $mLabel .= ' (Current)';
                        }
                        ?>
                        <option value="<?= e($m); ?>" <?= ($selectedMonth === $m) ? 'selected' : ''; ?>>
                            <?= e($mLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Status Filter Dropdown -->
            <div>
                <select name="status" class="form-control" onchange="this.form.submit()">
                    <option value="all" <?= ($filterStatus === 'all') ? 'selected' : ''; ?>>All Statuses (<?= $activeSecData['total_students']; ?>)</option>
                    <option value="paid" <?= ($filterStatus === 'paid') ? 'selected' : ''; ?>>Section <?= e($selectedSection); ?> — Fee Paid (<?= $activeSecData['paid_count']; ?>)</option>
                    <option value="pending" <?= ($filterStatus === 'pending') ? 'selected' : ''; ?>>Section <?= e($selectedSection); ?> — Fee Pending (<?= $activeSecData['pending_count']; ?>)</option>
                    <option value="partial" <?= ($filterStatus === 'partial') ? 'selected' : ''; ?>>Partial Dues (<?= $activeSecData['partial_count']; ?>)</option>
                    <option value="unpaid" <?= ($filterStatus === 'unpaid') ? 'selected' : ''; ?>>Unpaid (<?= $activeSecData['unpaid_count']; ?>)</option>
                </select>
            </div>

            <!-- Submit Button -->
            <button type="submit" class="btn btn-primary" style="white-space: nowrap;">
                <i class="fa-solid fa-magnifying-glass"></i> Search
            </button>

            <!-- Reset Button -->
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/fees/class.php?class=<?= urlencode($classNumber); ?>&section=<?= urlencode($selectedSection); ?>&month=<?= urlencode($selectedMonth); ?>" class="btn btn-outline-danger" title="Reset Filters" style="white-space: nowrap;">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ========================================================================
     6. TABLE 1: SECTION <?= e($selectedSection); ?> — FEE PAID (At the Top)
     ======================================================================== -->
<?php if ($filterStatus === 'all' || $filterStatus === 'paid'): ?>
<div class="card" style="margin-bottom: 28px; border-top: 4px solid var(--success);">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <div class="card-title" style="display: flex; align-items: center; gap: 10px;">
            <span style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; background: #ecfdf5; color: #047857;">
                <i class="fa-solid fa-circle-check"></i>
            </span>
            <span style="font-size: 1.15rem; font-weight: 800; color: #065f46;">
                Section <?= e($selectedSection); ?> — Fee Paid
            </span>
            <span class="badge badge-success" style="font-size: 0.8rem; padding: 4px 10px;">
                <?= count($paidGroup); ?> Paid
            </span>
        </div>
        <span style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">
            <i class="fa-solid fa-arrow-down-short-wide" style="margin-right: 4px;"></i>
            Showing students with 100% fees cleared for <?= e($monthFormatted); ?> in Section <?= e($selectedSection); ?>
        </span>
    </div>

    <?php if (empty($paidGroup)): ?>
        <div class="empty-state" style="padding: 36px 20px;">
            <div class="empty-state-icon" style="color: #cbd5e1;">
                <i class="fa-solid fa-receipt"></i>
            </div>
            <h4 class="empty-state-title">No fully paid students found</h4>
            <p class="empty-state-text">
                <?= $isFiltered ? 'No fully paid records match your search filter.' : 'No students in ' . e($className) . ' Section ' . e($selectedSection) . ' have fully cleared their fees for ' . e($monthFormatted) . ' yet.'; ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Student ID</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th style="text-align: right;">Total Fee</th>
                        <th style="text-align: right;">Amount Paid</th>
                        <th style="text-align: right;">Remaining Balance</th>
                        <th>Payment Date</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: right; width: 230px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paidGroup as $idx => $st): ?>
                        <?php $avatarUrl = get_student_avatar($st['student_photo']); ?>
                        <tr>
                            <!-- # -->
                            <td><?= $idx + 1; ?></td>

                            <!-- Student ID -->
                            <td>
                                <span class="badge" style="background: #f1f5f9; color: var(--dark); font-weight: 700; font-size: 0.85rem;">
                                    #<?= e($st['student_id']); ?>
                                </span>
                                <?php if (!empty($st['roll_number'])): ?>
                                    <span style="font-size: 0.76rem; color: var(--text-muted); display: block; margin-top: 2px;">
                                        Roll: <?= e($st['roll_number']); ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Student Name -->
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <?php if ($avatarUrl): ?>
                                        <img src="<?= e($avatarUrl); ?>" alt="Photo" class="student-photo">
                                    <?php else: ?>
                                        <div class="avatar-placeholder student-photo">
                                            <?= strtoupper(substr($st['student_name'], 0, 1)); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="student-cell">
                                        <div class="student-title">
                                            <a href="<?= BASE_URL; ?>/students/view.php?id=<?= $st['student_id']; ?>" style="color: var(--dark); font-weight: 700;">
                                                <?= e($st['student_name']); ?>
                                            </a>
                                        </div>
                                        <div class="student-sub">Father: <?= e($st['father_name'] ?: 'N/A'); ?></div>
                                    </div>
                                </div>
                            </td>

                            <!-- Class -->
                            <td>
                                <span class="badge badge-primary">
                                    <?= e($className); ?> - Sec <?= e($st['section'] ?: $selectedSection); ?>
                                </span>
                            </td>

                            <!-- Total Fee -->
                            <td style="text-align: right; font-weight: 600;">
                                Rs. <?= number_format($st['effective_fee'], 2); ?>
                            </td>

                            <!-- Amount Paid -->
                            <td style="text-align: right; font-weight: 700; color: var(--success);">
                                Rs. <?= number_format($st['effective_paid'], 2); ?>
                            </td>

                            <!-- Remaining Balance -->
                            <td style="text-align: right; font-weight: 600; color: #64748b;">
                                Rs. 0.00
                            </td>

                            <!-- Payment Date -->
                            <td>
                                <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 500;">
                                    <?= !empty($st['payment_date']) ? date('M d, Y', strtotime($st['payment_date'])) : 'Recorded'; ?>
                                </span>
                            </td>

                            <!-- Status -->
                            <td style="text-align: center;">
                                <span class="badge badge-success" style="font-weight: 700; padding: 6px 12px; font-size: 0.82rem;">
                                    <i class="fa-solid fa-circle-check"></i> PAID
                                </span>
                            </td>

                            <!-- Actions -->
                            <td style="text-align: right;">
                                <div class="action-buttons" style="justify-content: flex-end; gap: 6px; flex-wrap: wrap;">
                                    <?php if (!empty($st['fee_id'])): ?>
                                        <a href="<?= BASE_URL; ?>/fees/receipt.php?id=<?= $st['fee_id']; ?>" class="btn btn-secondary btn-sm" title="View Fee Receipt">
                                            <i class="fa-solid fa-eye"></i> View Receipt
                                        </a>
                                        <a href="<?= BASE_URL; ?>/fees/receipt.php?id=<?= $st['fee_id']; ?>&print=1" class="btn btn-primary btn-sm" title="Print Fee Receipt">
                                            <i class="fa-solid fa-print"></i> Print Receipt
                                        </a>
                                    <?php endif; ?>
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

<!-- ========================================================================
     7. TABLE 2: SECTION <?= e($selectedSection); ?> — FEE PENDING (Below Table 1)
     ======================================================================== -->
<?php if ($filterStatus === 'all' || $filterStatus === 'pending' || $filterStatus === 'unpaid' || $filterStatus === 'partial'): ?>
<div class="card" style="margin-bottom: 28px; border-top: 4px solid #ea580c;">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <div class="card-title" style="display: flex; align-items: center; gap: 10px;">
            <span style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; background: #fff7ed; color: #ea580c;">
                <i class="fa-solid fa-clock"></i>
            </span>
            <span style="font-size: 1.15rem; font-weight: 800; color: #9a3412;">
                Section <?= e($selectedSection); ?> — Fee Pending
            </span>
            <span class="badge badge-warning" style="font-size: 0.8rem; padding: 4px 10px; background: #fff7ed; color: #c2410c; border: 1px solid #fdba74;">
                <?= count($pendingGroup); ?> Pending
            </span>
        </div>
        <span style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">
            <i class="fa-solid fa-arrow-down-short-wide" style="margin-right: 4px;"></i>
            Showing students with unpaid or partially paid fees for <?= e($monthFormatted); ?> in Section <?= e($selectedSection); ?>
        </span>
    </div>

    <?php if (empty($pendingGroup)): ?>
        <div class="empty-state" style="padding: 36px 20px;">
            <div class="empty-state-icon" style="color: #10b981;">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <h4 class="empty-state-title" style="color: #047857;">No pending fees found</h4>
            <p class="empty-state-text">
                <?= $isFiltered ? 'No pending fee records match your search filter.' : 'All students in ' . e($className) . ' Section ' . e($selectedSection) . ' have successfully cleared their fees for ' . e($monthFormatted) . '.'; ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Student ID</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th style="text-align: right;">Total Fee</th>
                        <th style="text-align: right;">Amount Paid</th>
                        <th style="text-align: right;">Remaining Balance</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: right; width: 260px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingGroup as $idx => $st): ?>
                        <?php 
                        $isPartial = ($st['effective_status'] === 'Partial');
                        $isUnpaid = ($st['effective_status'] === 'Unpaid');
                        $avatarUrl = get_student_avatar($st['student_photo']);
                        ?>
                        <tr>
                            <!-- # -->
                            <td><?= $idx + 1; ?></td>

                            <!-- Student ID -->
                            <td>
                                <span class="badge" style="background: #f1f5f9; color: var(--dark); font-weight: 700; font-size: 0.85rem;">
                                    #<?= e($st['student_id']); ?>
                                </span>
                                <?php if (!empty($st['roll_number'])): ?>
                                    <span style="font-size: 0.76rem; color: var(--text-muted); display: block; margin-top: 2px;">
                                        Roll: <?= e($st['roll_number']); ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Student Name -->
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <?php if ($avatarUrl): ?>
                                        <img src="<?= e($avatarUrl); ?>" alt="Photo" class="student-photo">
                                    <?php else: ?>
                                        <div class="avatar-placeholder student-photo">
                                            <?= strtoupper(substr($st['student_name'], 0, 1)); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="student-cell">
                                        <div class="student-title">
                                            <a href="<?= BASE_URL; ?>/students/view.php?id=<?= $st['student_id']; ?>" style="color: var(--dark); font-weight: 700;">
                                                <?= e($st['student_name']); ?>
                                            </a>
                                        </div>
                                        <div class="student-sub">Father: <?= e($st['father_name'] ?: 'N/A'); ?></div>
                                    </div>
                                </div>
                            </td>

                            <!-- Class -->
                            <td>
                                <span class="badge badge-primary">
                                    <?= e($className); ?> - Sec <?= e($st['section'] ?: $selectedSection); ?>
                                </span>
                            </td>

                            <!-- Total Fee -->
                            <td style="text-align: right; font-weight: 600;">
                                Rs. <?= number_format($st['effective_fee'], 2); ?>
                            </td>

                            <!-- Amount Paid -->
                            <td style="text-align: right; font-weight: 700; color: <?= $isPartial ? '#b45309' : 'var(--text-muted)'; ?>;">
                                Rs. <?= number_format($st['effective_paid'], 2); ?>
                            </td>

                            <!-- Remaining Balance -->
                            <td style="text-align: right; font-weight: 800; color: var(--danger); font-size: 0.96rem;">
                                Rs. <?= number_format($st['effective_due'], 2); ?>
                            </td>

                            <!-- Status Badge (UNPAID or PARTIAL) -->
                            <td style="text-align: center;">
                                <?php if ($isPartial): ?>
                                    <span class="badge badge-warning" style="font-weight: 700; padding: 6px 12px; font-size: 0.82rem; background: #fffbeb; color: #b45309; border: 1px solid #fde68a;">
                                        <i class="fa-solid fa-circle-half-stroke"></i> PARTIAL
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-danger" style="font-weight: 700; padding: 6px 12px; font-size: 0.82rem;">
                                        <i class="fa-solid fa-circle-xmark"></i> UNPAID
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Actions -->
                            <td style="text-align: right;">
                                <div class="action-buttons" style="justify-content: flex-end; gap: 6px; flex-wrap: wrap;">
                                    <?php if ($isPartial && !empty($st['fee_id'])): ?>
                                        <!-- Pay Due Button for Partial -->
                                        <a href="<?= BASE_URL; ?>/fees/pay_due.php?fee_id=<?= $st['fee_id']; ?>&student_id=<?= $st['student_id']; ?>&class=<?= urlencode($className); ?>&section=<?= urlencode($selectedSection); ?>" class="btn btn-primary btn-sm" style="font-size: 0.8rem; padding: 6px 10px; background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); border-color: #0284c7;" title="Pay Remaining Due Amount">
                                            <i class="fa-solid fa-hand-holding-dollar"></i> Pay Fee
                                        </a>

                                        <!-- Generate Fee Slip Button -->
                                        <a href="<?= BASE_URL; ?>/fees/slip.php?fee_id=<?= $st['fee_id']; ?>&class=<?= urlencode($className); ?>" class="btn btn-secondary btn-sm" style="font-size: 0.8rem; padding: 6px 10px; border-color: #f59e0b; color: #b45309;" title="Generate Due Fee Slip">
                                            <i class="fa-solid fa-file-invoice-dollar"></i> Fee Slip
                                        </a>

                                        <!-- View Paid Receipt -->
                                        <a href="<?= BASE_URL; ?>/fees/receipt.php?id=<?= $st['fee_id']; ?>" class="btn btn-secondary btn-sm" style="font-size: 0.8rem; padding: 6px 10px;" title="View Receipt">
                                            <i class="fa-solid fa-receipt"></i> Receipt
                                        </a>
                                    <?php else: ?>
                                        <!-- Pay Fee Button for Unpaid -->
                                        <a href="<?= BASE_URL; ?>/fees/add.php?student_id=<?= $st['student_id']; ?>&class=<?= urlencode($className); ?>&section=<?= urlencode($selectedSection); ?>&month=<?= urlencode($selectedMonth); ?>&fee_amount=<?= $st['effective_fee']; ?>" class="btn btn-primary btn-sm" style="font-size: 0.8rem; padding: 6px 10px; background: linear-gradient(135deg, #059669 0%, #047857 100%); border-color: #059669;" title="Record Fee Payment">
                                            <i class="fa-solid fa-money-bill-wave"></i> Pay Fee
                                        </a>

                                        <!-- Generate Fee Slip Button -->
                                        <a href="<?= BASE_URL; ?>/fees/slip.php?student_id=<?= $st['student_id']; ?>&class=<?= urlencode($className); ?>&month=<?= urlencode($selectedMonth); ?>" class="btn btn-secondary btn-sm" style="font-size: 0.8rem; padding: 6px 10px; border-color: #f59e0b; color: #b45309;" title="Generate Unpaid Fee Slip">
                                            <i class="fa-solid fa-file-invoice-dollar"></i> Fee Slip
                                        </a>
                                    <?php endif; ?>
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

<?php include __DIR__ . '/../includes/footer.php'; ?>
