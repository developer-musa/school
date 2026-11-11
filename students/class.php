<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$rawClass = trim($_GET['class'] ?? '');
if ($rawClass === '') {
    set_flash('danger', 'No class specified. Please select a class.');
    header('Location: ' . BASE_URL . '/students/index.php');
    exit;
}

// Canonical class name (e.g., if '10' passed -> 'Class 10')
$className = is_numeric($rawClass) ? "Class " . $rawClass : $rawClass;
preg_match('/\d+/', $className, $matches);
$classNumber = $matches[0] ?? $rawClass;
$altName = "Grade " . $classNumber;

$pageTitle = $className . ' Students';
$activePage = 'students_classes';

// Standard 12 Classes List for top class navigation cards
$classesList = [
    'Class 1', 'Class 2', 'Class 3', 'Class 4',
    'Class 5', 'Class 6', 'Class 7', 'Class 8',
    'Class 9', 'Class 10', 'Class 11', 'Class 12'
];

// Filter inputs
$search = trim($_GET['search'] ?? '');
$filterSection = trim($_GET['section'] ?? '');

$sectionsList = ['A', 'B', 'C', 'D', 'Rose', 'Tulip'];

try {
    // 1. Total count of students in this class without filters
    $classCountStmt = $pdo->prepare("SELECT COUNT(*) AS total FROM students WHERE (class = :c1 OR class = :c2 OR class = :c3)");
    $classCountStmt->execute([
        ':c1' => $className,
        ':c2' => $rawClass,
        ':c3' => $altName
    ]);
    $totalInClass = (int)$classCountStmt->fetch()['total'];

    // 2. Distinct active sections in this class from database
    $secStmt = $pdo->prepare("SELECT DISTINCT section FROM students WHERE (class = :c1 OR class = :c2 OR class = :c3) AND section != '' ORDER BY section ASC");
    $secStmt->execute([
        ':c1' => $className,
        ':c2' => $rawClass,
        ':c3' => $altName
    ]);
    $activeSections = $secStmt->fetchAll(PDO::FETCH_COLUMN);

    // Merge standard sections with active ones for the filter dropdown
    $availableSections = array_unique(array_merge($sectionsList, $activeSections));
    sort($availableSections);

    // 3. Build Filter SQL with prepared statements
    $whereClauses = ["(class = :c1 OR class = :c2 OR class = :c3)"];
    $params = [
        ':c1' => $className,
        ':c2' => $rawClass,
        ':c3' => $altName
    ];

    if ($search !== '') {
        $whereClauses[] = "(student_name LIKE :search OR father_name LIKE :search OR roll_number LIKE :search OR phone LIKE :search)";
        $params[':search'] = "%{$search}%";
    }

    if ($filterSection !== '') {
        $whereClauses[] = "section = :fsection";
        $params[':fsection'] = $filterSection;
    }

    $whereSql = implode(" AND ", $whereClauses);

    // 4. Count matching filtered records
    $countSql = "SELECT COUNT(*) AS total FROM students WHERE {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalFiltered = (int)$countStmt->fetch()['total'];

    // 5. Fetch all matching students ordered by section, roll_number, student_name
    $dataSql = "SELECT * FROM students WHERE {$whereSql} ORDER BY section ASC, CAST(roll_number AS UNSIGNED) ASC, student_name ASC";
    $dataStmt = $pdo->prepare($dataSql);
    $dataStmt->execute($params);
    $students = $dataStmt->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    $students = [];
    $totalInClass = 0;
    $totalFiltered = 0;
    $availableSections = $sectionsList;
}

// Group students by section dynamically
$studentsBySection = [];
foreach ($students as $st) {
    $sec = trim($st['section'] ?? '');
    if ($sec === '') {
        $sec = 'General';
    }
    $studentsBySection[$sec][] = $st;
}
ksort($studentsBySection, SORT_NATURAL | SORT_FLAG_CASE);

$isFiltered = ($search !== '' || $filterSection !== '');

include __DIR__ . '/../includes/header.php';
?>

<!-- ========================================================================
     1. CLASS CARDS NAVIGATION (Class 1 to Class 12)
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="margin-bottom: 14px;">
        <div class="card-title">
            <i class="fa-solid fa-layer-group"></i>
            <span>Academic Classes</span>
        </div>
        <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600;">
            Select any class to view section-wise students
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
                    <a href="<?= BASE_URL; ?>/students/class.php?class=<?= $cNum; ?>" class="btn <?= $isCurrentClass ? 'btn-primary' : 'btn-secondary'; ?> class-card-btn">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i> <?= $isCurrentClass ? 'Selected' : 'View Students'; ?>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ========================================================================
     2. SELECTED CLASS HEADER & ACTIONS BANNER
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div class="class-badge-lg">
                <i class="fa-solid fa-chalkboard-user"></i>
            </div>
            <div>
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <h2 style="font-size: 1.4rem; font-weight: 800; color: var(--dark); margin: 0;"><?= e($className); ?></h2>
                    <span class="badge badge-primary" style="font-size: 0.85rem; padding: 5px 12px;">
                        <?= $totalInClass; ?> <?= $totalInClass === 1 ? 'Student Enrolled' : 'Students Enrolled'; ?>
                    </span>
                    <span class="badge badge-info" style="font-size: 0.85rem; padding: 5px 12px;">
                        <?= count($studentsBySection); ?> <?= count($studentsBySection) === 1 ? 'Section' : 'Sections'; ?>
                    </span>
                </div>
                <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                    Students in <?= e($className); ?> are organized below into separate tables for each section.
                </p>
            </div>
        </div>

        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/students/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> All Students
            </a>
            <a href="<?= BASE_URL; ?>/students/add.php?class=<?= urlencode($className); ?>" class="btn btn-primary">
                <i class="fa-solid fa-user-plus"></i> Add Student to <?= e($className); ?>
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     3. SEARCH & SECTION FILTER BAR
     ======================================================================== -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-filter"></i>
            <span>Filter Students in <?= e($className); ?></span>
        </div>

        <?php if ($isFiltered): ?>
            <span class="badge badge-info" style="font-size: 0.8rem; padding: 6px 12px;">
                <i class="fa-solid fa-check"></i> Found <?= $totalFiltered; ?> matching in <?= e($className); ?>
            </span>
        <?php endif; ?>
    </div>

    <!-- Filter Form -->
    <form method="GET" action="<?= BASE_URL; ?>/students/class.php">
        <input type="hidden" name="class" value="<?= e($rawClass); ?>">

        <div class="filter-form-grid" style="grid-template-columns: 2fr 1.2fr auto auto;">
            <!-- Search Box -->
            <div class="search-input-group">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" name="search" class="form-control" placeholder="Search name, father, roll no, phone..." value="<?= e($search); ?>">
            </div>

            <!-- Section Filter -->
            <div>
                <select name="section" class="form-control">
                    <option value="">All Sections</option>
                    <?php foreach ($availableSections as $sec): ?>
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
                <a href="<?= BASE_URL; ?>/students/class.php?class=<?= urlencode($rawClass); ?>" class="btn btn-outline-danger" title="Reset Filters" style="white-space: nowrap;">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ========================================================================
     4. SEPARATE STUDENT TABLES BY SECTION (SECTION A, SECTION B, SECTION C...)
     ======================================================================== -->
<?php if (empty($studentsBySection)): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-user-xmark"></i>
            </div>
            <h4 class="empty-state-title">No Students Found in <?= e($className); ?></h4>
            <p class="empty-state-text">
                <?= $isFiltered ? 'No student records match your search/filter inside this class.' : 'There are currently no students enrolled in ' . e($className) . '.'; ?>
            </p>
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/students/class.php?class=<?= urlencode($rawClass); ?>" class="btn btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i> Clear Filters
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL; ?>/students/add.php?class=<?= urlencode($className); ?>" class="btn btn-primary">
                    <i class="fa-solid fa-user-plus"></i> Enroll First Student
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($studentsBySection as $sectionName => $sectionStudents): ?>
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <div class="card-title">
                    <i class="fa-solid fa-people-roof" style="color: var(--primary);"></i>
                    <span>SECTION <?= e($sectionName); ?></span>
                </div>
                <span class="badge badge-primary" style="font-size: 0.82rem; padding: 5px 12px;">
                    <?= count($sectionStudents); ?> <?= count($sectionStudents) === 1 ? 'Student' : 'Students'; ?>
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
                        <?php foreach ($sectionStudents as $idx => $student): ?>
                            <?php $avatarUrl = get_student_avatar($student['student_photo']); ?>
                            <tr>
                                <td><?= $idx + 1; ?></td>
                                <td>
                                    <?php if ($avatarUrl): ?>
                                        <img src="<?= e($avatarUrl); ?>" alt="Photo" class="student-photo">
                                    <?php else: ?>
                                        <div class="avatar-placeholder student-photo">
                                            <?= strtoupper(substr($student['student_name'], 0, 1)); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="student-cell">
                                        <div class="student-title"><?= e($student['student_name']); ?></div>
                                        <div class="student-sub">Roll No: <?= e($student['roll_number']); ?></div>
                                    </div>
                                </td>
                                <td><?= e($student['father_name']); ?></td>
                                <td>
                                    <span class="badge badge-primary">Roll #<?= e($student['roll_number']); ?></span>
                                </td>
                                <td><?= e($student['phone']); ?></td>
                                <td><?= date('M d, Y', strtotime($student['admission_date'])); ?></td>
                                <td style="text-align: right;">
                                    <div class="action-buttons" style="justify-content: flex-end;">
                                        <a href="<?= BASE_URL; ?>/students/view.php?id=<?= $student['id']; ?>" class="btn btn-sm btn-secondary" title="View Student">
                                            <i class="fa-solid fa-eye"></i> View
                                        </a>
                                        <a href="<?= BASE_URL; ?>/students/edit.php?id=<?= $student['id']; ?>" class="btn btn-sm btn-warning" title="Edit Student">
                                            <i class="fa-solid fa-pen-to-square"></i> Edit
                                        </a>
                                        <button type="button" class="btn btn-sm btn-danger" onclick="confirmDelete(<?= (int)$student['id']; ?>, '<?= e(addslashes($student['student_name'])); ?>')" title="Delete Student">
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
<?php endif; ?>

<!-- Delete Confirmation Modal -->
<div class="modal" id="deleteModal" style="display: none;">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" style="color: var(--danger);">
                    <i class="fa-solid fa-triangle-exclamation"></i> Confirm Student Deletion
                </h4>
                <button type="button" class="btn-close" onclick="closeDeleteModal()">&times;</button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to remove student <strong id="deleteStudentName"></strong> from the database?</p>
                <p style="font-size: 0.82rem; color: var(--text-muted); margin-top: 6px;">
                    This action will permanently delete this student record from the system.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">Cancel</button>
                <a href="#" id="confirmDeleteBtn" class="btn btn-danger">
                    <i class="fa-solid fa-trash"></i> Delete Student
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function confirmDelete(id, name) {
    document.getElementById('deleteStudentName').textContent = name;
    document.getElementById('confirmDeleteBtn').href = '<?= BASE_URL; ?>/students/delete.php?id=' + id + '&redirect=' + encodeURIComponent(window.location.href);
    document.getElementById('deleteModal').style.display = 'flex';
}

function closeDeleteModal() {
    document.getElementById('deleteModal').style.display = 'none';
}

window.onclick = function(event) {
    const modal = document.getElementById('deleteModal');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
};
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
