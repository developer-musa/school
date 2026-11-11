<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Student Management';
$activePage = 'students_list';

// Configured Classes & Sections
$classesList = get_classes_list();
$sectionsList = get_sections_list();

// Filter inputs
$search = trim($_GET['search'] ?? '');
$filterClass = trim($_GET['class'] ?? '');
$filterSection = trim($_GET['section'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10; // 10 students per page

try {
    // 1. Dynamic total students count and per-class counts for Class Cards
    $classCountStmt = $pdo->query("SELECT class, COUNT(*) as count FROM students GROUP BY class");
    $rawCounts = $classCountStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $classCounts = [];
    $totalAllStudents = 0;

    foreach ($classesList as $c) {
        preg_match('/\d+/', $c, $matches);
        $num = $matches[0] ?? '';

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
        $totalAllStudents += $cnt;
    }

    // Fetch students grouped by class for embedding inside Class Cards
    $stmtAllForCards = $pdo->query("SELECT id, student_name, roll_number, class, section, student_photo, gender FROM students ORDER BY section ASC, roll_number ASC, student_name ASC");
    $allCardsStudents = $stmtAllForCards->fetchAll();

    $classStudents = [];
    foreach ($classesList as $c) {
        $classStudents[$c] = [];
    }

    foreach ($allCardsStudents as $st) {
        $stClass = trim($st['class']);
        preg_match('/\d+/', $stClass, $matches);
        $stNum = $matches[0] ?? '';

        foreach ($classesList as $c) {
            preg_match('/\d+/', $c, $cMatches);
            $cNum = $cMatches[0] ?? '';

            if ($stClass === $c || ($stNum !== '' && $stNum === $cNum) || $stClass === "Grade " . $cNum) {
                $classStudents[$c][] = $st;
                break;
            }
        }
    }

    // 2. Build SQL with prepared statements for filtered students list
    $whereClauses = ["1=1"];
    $params = [];

    // Search filter (Name, Father Name, Roll Number, Phone Number)
    if ($search !== '') {
        $whereClauses[] = "(student_name LIKE :search OR father_name LIKE :search OR roll_number LIKE :search OR phone LIKE :search)";
        $params[':search'] = "%{$search}%";
    }

    // Class filter
    if ($filterClass !== '') {
        preg_match('/\d+/', $filterClass, $cMatches);
        $cNum = $cMatches[0] ?? '';

        $whereClauses[] = "(class = :fc1 OR class = :fc2 OR class = :fc3)";
        $params[':fc1'] = $filterClass;
        $params[':fc2'] = $cNum !== '' ? $cNum : $filterClass;
        $params[':fc3'] = $cNum !== '' ? "Grade " . $cNum : $filterClass;
    }

    // Section filter
    if ($filterSection !== '') {
        $whereClauses[] = "section = :fsection";
        $params[':fsection'] = $filterSection;
    }

    $whereSql = implode(" AND ", $whereClauses);

    // 3. Count matching records for pagination & dynamic display
    $countSql = "SELECT COUNT(*) AS total FROM students WHERE {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalFiltered = (int)$countStmt->fetch()['total'];

    // 4. Calculate pagination
    $totalPages = max(1, (int)ceil($totalFiltered / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $limit;

    // 5. Fetch paginated results
    $dataSql = "SELECT * FROM students WHERE {$whereSql} ORDER BY class ASC, section ASC, roll_number ASC LIMIT :limit OFFSET :offset";
    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $key => $val) {
        $dataStmt->bindValue($key, $val);
    }
    $dataStmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $dataStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $dataStmt->execute();
    $students = $dataStmt->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Database query error: ' . $e->getMessage());
    $classCounts = array_fill_keys($classesList, 0);
    $totalAllStudents = 0;
    $totalFiltered = 0;
    $totalPages = 1;
    $students = [];
}

// Helper to preserve active query parameters in pagination URLs
function get_page_url($targetPage) {
    $queryParams = $_GET;
    $queryParams['page'] = $targetPage;
    return BASE_URL . '/students/index.php?' . http_build_query($queryParams);
}

$isFiltered = ($search !== '' || $filterClass !== '' || $filterSection !== '');

include __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-graduation-cap" style="color: var(--primary); margin-right: 8px;"></i>
                Student Module Directory
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Browse students by class cards or filter records across all grades.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/students/add.php" class="btn btn-primary">
                <i class="fa-solid fa-user-plus"></i> Add New Student
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     1. CLASS CARDS SECTION (Class 1 to Class 12)
     ======================================================================== -->
<div style="margin-bottom: 28px;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px;">
        <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-layer-group" style="color: var(--primary);"></i>
            <span>Classes</span>
        </h3>
        <span style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">
            Total Enrolled: <strong><?= $totalAllStudents; ?> Students</strong>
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
                    <a href="<?= BASE_URL; ?>/students/class.php?class=<?= $cNum; ?>" class="btn btn-primary class-card-btn">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i> View Students
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ========================================================================
     2. SEARCH, FILTERING & STUDENT LIST SECTION
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-filter"></i>
            <span>Filter & Search Students</span>
        </div>

        <?php if ($isFiltered): ?>
            <span class="badge badge-info" style="font-size: 0.8rem; padding: 6px 12px;">
                <i class="fa-solid fa-check"></i> Found <?= $totalFiltered; ?> matching student<?= $totalFiltered === 1 ? '' : 's'; ?>
            </span>
        <?php else: ?>
            <span class="badge badge-primary" style="font-size: 0.8rem; padding: 6px 12px;">
                Total <?= $totalFiltered; ?> Enrolled
            </span>
        <?php endif; ?>
    </div>

    <!-- Filter Form -->
    <form method="GET" action="<?= BASE_URL; ?>/students/index.php">
        <div class="filter-form-grid">
            <!-- Search Box -->
            <div class="search-input-group">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" name="search" class="form-control" placeholder="Search name, father, roll no, phone..." value="<?= e($search); ?>">
            </div>

            <!-- Class Filter -->
            <div>
                <select name="class" class="form-control">
                    <option value="">All Classes</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= $c; ?>" <?= ($filterClass === $c) ? 'selected' : ''; ?>><?= $c; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Section Filter -->
            <div>
                <select name="section" class="form-control">
                    <option value="">All Sections</option>
                    <?php foreach ($sectionsList as $sec): ?>
                        <option value="<?= $sec; ?>" <?= ($filterSection === $sec) ? 'selected' : ''; ?>>
                            Section <?= $sec; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Submit Button -->
            <button type="submit" class="btn btn-primary" style="white-space: nowrap;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>

            <!-- Reset Button -->
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/students/index.php" class="btn btn-outline-danger" title="Reset Filters" style="white-space: nowrap;">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ========================================================================
     3. SECTION-WISE STUDENT TABLES (Class -> Section -> Table Hierarchy)
     ======================================================================== -->
<?php
// Group fetched students by Class and Section
$groupedStudents = [];
foreach ($students as $st) {
    $c = trim($st['class'] ?? 'General');
    $s = trim($st['section'] ?? 'General');
    $groupedStudents[$c][$s][] = $st;
}
?>

<?php if (empty($students)): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-user-xmark"></i>
            </div>
            <h4 class="empty-state-title">No Students Found</h4>
            <p class="empty-state-text">
                <?= $isFiltered ? 'No student records match your search or filter criteria.' : 'There are currently no students registered in the system.'; ?>
            </p>
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/students/index.php" class="btn btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i> Reset Filters
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL; ?>/students/add.php" class="btn btn-primary">
                    <i class="fa-solid fa-user-plus"></i> Add New Student
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($groupedStudents as $clsName => $secGroup): ?>
        <div style="margin-bottom: 28px;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; padding-bottom: 8px; border-bottom: 2px solid var(--border-color);">
                <h3 style="font-size: 1.2rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-chalkboard-user" style="color: var(--primary);"></i>
                    <span><?= e($clsName); ?></span>
                </h3>
                <a href="<?= BASE_URL; ?>/students/class.php?class=<?= urlencode(preg_replace('/[^0-9]/', '', $clsName) ?: $clsName); ?>" class="btn btn-sm btn-secondary">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> Open <?= e($clsName); ?>
                </a>
            </div>

            <?php foreach ($secGroup as $secName => $secStudents): ?>
                <div class="card" style="margin-bottom: 20px;">
                    <div class="card-header">
                        <div class="card-title">
                            <i class="fa-solid fa-people-roof" style="color: var(--primary);"></i>
                            <span>SECTION <?= e($secName); ?></span>
                        </div>
                        <span class="badge badge-primary" style="font-size: 0.82rem; padding: 5px 12px;">
                            <?= count($secStudents); ?> <?= count($secStudents) === 1 ? 'Student' : 'Students'; ?>
                        </span>
                    </div>

                    <!-- Separate Table for This Section -->
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Photo</th>
                                    <th>Student Name</th>
                                    <th>Father Name</th>
                                    <th>Roll Number</th>
                                    <th>Phone</th>
                                    <th>Admission Date</th>
                                    <th style="text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($secStudents as $idx => $student): ?>
                                    <tr>
                                        <td><?= $idx + 1; ?></td>
                                        <td>
                                            <?php $photo = get_student_avatar($student['student_photo']); ?>
                                            <?php if ($photo): ?>
                                                <img src="<?= e($photo); ?>" alt="<?= e($student['student_name']); ?>" class="student-photo">
                                            <?php else: ?>
                                                <div class="avatar-placeholder student-photo">
                                                    <?= strtoupper(substr($student['student_name'], 0, 1)); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="<?= BASE_URL; ?>/students/view.php?id=<?= (int)$student['id']; ?>" class="student-title" style="font-weight: 700; color: var(--dark);">
                                                <?= e($student['student_name']); ?>
                                            </a>
                                        </td>
                                        <td><?= e($student['father_name']); ?></td>
                                        <td>
                                            <span class="badge badge-info" style="font-weight: 700;">
                                                <?= e($student['roll_number']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($student['phone'])): ?>
                                                <a href="tel:<?= e($student['phone']); ?>" style="color: inherit;">
                                                    <i class="fa-solid fa-phone" style="font-size: 0.8rem; color: var(--text-muted); margin-right: 4px;"></i>
                                                    <?= e($student['phone']); ?>
                                                </a>
                                            <?php else: ?>
                                                <span style="color: var(--text-light);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= date('M d, Y', strtotime($student['admission_date'])); ?></td>
                                        <td style="text-align: right;">
                                            <div class="action-buttons" style="justify-content: flex-end;">
                                                <a href="<?= BASE_URL; ?>/students/view.php?id=<?= (int)$student['id']; ?>" class="btn btn-sm btn-info" title="View Profile">
                                                    <i class="fa-solid fa-eye"></i> View
                                                </a>
                                                <a href="<?= BASE_URL; ?>/students/edit.php?id=<?= (int)$student['id']; ?>" class="btn btn-sm btn-warning" title="Edit Student">
                                                    <i class="fa-solid fa-pen-to-square"></i> Edit
                                                </a>
                                                <button type="button" class="btn btn-sm btn-outline-danger" title="Delete Student" onclick="confirmDelete(<?= (int)$student['id']; ?>, '<?= e(addslashes($student['student_name'])); ?>')">
                                                    <i class="fa-solid fa-trash"></i> Delete
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <!-- Pagination Controls -->
    <?php if ($totalPages > 1): ?>
        <div class="card" style="padding: 14px 20px; margin-top: 24px;">
            <div class="pagination-wrapper" style="margin-top: 0; padding-top: 0; border-top: none;">
                <div class="pagination-info">
                    Showing <strong><?= ($offset + 1); ?></strong> to <strong><?= min($offset + $limit, $totalFiltered); ?></strong> of <strong><?= $totalFiltered; ?></strong> students
                </div>
                <ul class="pagination-list">
                    <!-- Previous -->
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : ''; ?>">
                        <a href="<?= ($page > 1) ? get_page_url($page - 1) : '#'; ?>" class="page-link" aria-label="Previous">
                            <i class="fa-solid fa-chevron-left"></i>
                        </a>
                    </li>

                    <!-- Page Numbers -->
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= ($page === $i) ? 'active' : ''; ?>">
                            <a href="<?= get_page_url($i); ?>" class="page-link"><?= $i; ?></a>
                        </li>
                    <?php endfor; ?>

                    <!-- Next -->
                    <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : ''; ?>">
                        <a href="<?= ($page < $totalPages) ? get_page_url($page + 1) : '#'; ?>" class="page-link" aria-label="Next">
                            <i class="fa-solid fa-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>


<?php include __DIR__ . '/../includes/footer.php'; ?>

