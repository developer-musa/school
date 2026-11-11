<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Teacher Management';
$activePage = 'teachers_list';
$bodyClass = 'page-teachers-directory';

// Filter inputs
$search = trim($_GET['search'] ?? '');
$filterSubject = trim($_GET['subject'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10; // 10 teachers per page

try {
    // 1. Fetch distinct subjects for filter dropdown
    $subjStmt = $pdo->query("SELECT DISTINCT subject FROM teachers WHERE subject != '' ORDER BY subject ASC");
    $subjectsList = $subjStmt->fetchAll(PDO::FETCH_COLUMN);

    // 2. Fetch stats for top cards
    $totalTeachersStmt = $pdo->query("SELECT COUNT(*) FROM teachers");
    $totalTeachers = (int)$totalTeachersStmt->fetchColumn();

    $activeTeachersStmt = $pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'Active'");
    $activeTeachers = (int)$activeTeachersStmt->fetchColumn();

    $inactiveTeachersStmt = $pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'Inactive'");
    $inactiveTeachers = (int)$inactiveTeachersStmt->fetchColumn();

    // 3. Build Filter Query with prepared statements
    $whereClauses = ["1=1"];
    $params = [];

    if ($search !== '') {
        $whereClauses[] = "(teacher_name LIKE :search OR email LIKE :search OR phone LIKE :search OR qualification LIKE :search OR subject LIKE :search)";
        $params[':search'] = "%{$search}%";
    }

    if ($filterSubject !== '') {
        $whereClauses[] = "subject = :fsubject";
        $params[':fsubject'] = $filterSubject;
    }

    if ($filterStatus !== '') {
        $whereClauses[] = "status = :fstatus";
        $params[':fstatus'] = $filterStatus;
    }

    $whereSql = implode(" AND ", $whereClauses);

    // 4. Count matching records for pagination
    $countSql = "SELECT COUNT(*) AS total FROM teachers WHERE {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalFiltered = (int)$countStmt->fetch()['total'];

    // 5. Calculate pagination
    $totalPages = max(1, (int)ceil($totalFiltered / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $limit;

    // 6. Fetch paginated teachers
    $dataSql = "SELECT * FROM teachers WHERE {$whereSql} ORDER BY id DESC LIMIT :limit OFFSET :offset";
    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $key => $val) {
        $dataStmt->bindValue($key, $val);
    }
    $dataStmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $dataStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $dataStmt->execute();
    $teachers = $dataStmt->fetchAll();

} catch (PDOException $e) {
    set_flash('danger', 'Database query error: ' . $e->getMessage());
    $subjectsList = [];
    $totalTeachers = 0;
    $activeTeachers = 0;
    $inactiveTeachers = 0;
    $totalFiltered = 0;
    $totalPages = 1;
    $teachers = [];
}

// Helper to preserve active query parameters in pagination URLs
function get_teacher_page_url($targetPage) {
    $queryParams = $_GET;
    $queryParams['page'] = $targetPage;
    return BASE_URL . '/teachers/index.php?' . http_build_query($queryParams);
}

$isFiltered = ($search !== '' || $filterSubject !== '' || $filterStatus !== '');

include __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0;">
                <i class="fa-solid fa-chalkboard-user" style="color: var(--primary); margin-right: 8px;"></i>
                Teacher Module Directory
            </h2>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Manage faculty records, qualifications, subjects, and employment status.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/teachers/add.php" class="btn btn-primary">
                <i class="fa-solid fa-user-plus"></i> Add New Teacher
            </a>
        </div>
    </div>
</div>

<!-- ========================================================================
     1. TEACHER STATS CARDS
     ======================================================================== -->
<div class="stats-grid directory-stats-grid">
    <!-- Total Faculty -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Total Faculty</div>
            <div class="stat-value"><?= number_format($totalTeachers); ?></div>
            <div class="stat-sub">Registered Teachers</div>
        </div>
        <div class="stat-icon-wrapper icon-purple">
            <i class="fa-solid fa-users-rectangle"></i>
        </div>
    </div>

    <!-- Active Teachers -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Active Teachers</div>
            <div class="stat-value" style="color: var(--success);"><?= number_format($activeTeachers); ?></div>
            <div class="stat-sub">Currently Teaching</div>
        </div>
        <div class="stat-icon-wrapper icon-green">
            <i class="fa-solid fa-user-check"></i>
        </div>
    </div>

    <!-- Inactive Teachers -->
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Inactive Teachers</div>
            <div class="stat-value" style="color: var(--warning);"><?= number_format($inactiveTeachers); ?></div>
            <div class="stat-sub">On Leave / Inactive</div>
        </div>
        <div class="stat-icon-wrapper icon-pink" style="background-color: var(--warning-light); color: var(--warning);">
            <i class="fa-solid fa-user-clock"></i>
        </div>
    </div>
</div>

<!-- ========================================================================
     2. SEARCH & FILTER BAR
     ======================================================================== -->
<div class="card directory-filter-card">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-filter"></i>
            <span>Filter Faculty Records</span>
        </div>

        <?php if ($isFiltered): ?>
            <span class="badge badge-info" style="font-size: 0.8rem; padding: 6px 12px;">
                <i class="fa-solid fa-check"></i> Found <?= $totalFiltered; ?> matching teacher<?= $totalFiltered === 1 ? '' : 's'; ?>
            </span>
        <?php else: ?>
            <span class="badge badge-primary" style="font-size: 0.8rem; padding: 6px 12px;">
                Total <?= $totalFiltered; ?> Teachers
            </span>
        <?php endif; ?>
    </div>

    <!-- Filter Form -->
    <form method="GET" action="<?= BASE_URL; ?>/teachers/index.php">
        <div class="filter-form-grid">
            <!-- Search Box -->
            <div class="search-input-group">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" name="search" class="form-control" placeholder="Search name, subject, phone, qualification..." value="<?= e($search); ?>">
            </div>

            <!-- Subject Filter -->
            <div>
                <select name="subject" class="form-control">
                    <option value="">All Subjects</option>
                    <?php foreach ($subjectsList as $subj): ?>
                        <option value="<?= e($subj); ?>" <?= ($filterSubject === $subj) ? 'selected' : ''; ?>><?= e($subj); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Status Filter -->
            <div>
                <select name="status" class="form-control">
                    <option value="">All Statuses</option>
                    <option value="Active" <?= ($filterStatus === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="Inactive" <?= ($filterStatus === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>

            <!-- Submit Button -->
            <button type="submit" class="btn btn-primary" style="white-space: nowrap;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>

            <!-- Reset Button -->
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/teachers/index.php" class="btn btn-outline-danger" title="Reset Filters" style="white-space: nowrap;">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ========================================================================
     3. TEACHERS LIST TABLE
     ======================================================================== -->
<div class="card directory-table-card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-list"></i>
            <span>All Teachers</span>
        </div>
        <span class="badge badge-primary" style="font-size: 0.82rem; padding: 5px 12px;">
            <?= $totalFiltered; ?> <?= $totalFiltered === 1 ? 'Teacher' : 'Teachers'; ?>
        </span>
    </div>

    <?php if (empty($teachers)): ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fa-solid fa-user-slash"></i>
            </div>
            <h4 class="empty-state-title">No Teachers Found</h4>
            <p class="empty-state-text">
                <?= $isFiltered ? 'No teacher records match your filter criteria.' : 'There are currently no teachers registered in the database.'; ?>
            </p>
            <?php if ($isFiltered): ?>
                <a href="<?= BASE_URL; ?>/teachers/index.php" class="btn btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i> Reset Filters
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL; ?>/teachers/add.php" class="btn btn-primary">
                    <i class="fa-solid fa-user-plus"></i> Add First Teacher
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 45px; text-align: center;">#</th>
                        <th style="width: 65px; text-align: center;">Teacher Photo</th>
                        <th style="min-width: 170px;">Teacher Name</th>
                        <th style="min-width: 85px;">Gender</th>
                        <th style="min-width: 130px;">Phone</th>
                        <th style="min-width: 130px;">Qualification</th>
                        <th style="min-width: 110px;">Subject</th>
                        <th style="min-width: 100px;">Experience</th>
                        <th style="min-width: 115px;">Joining Date</th>
                        <th style="min-width: 95px;">Salary</th>
                        <th style="min-width: 85px;">Status</th>
                        <th style="text-align: right; min-width: 200px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teachers as $idx => $teacher): ?>
                        <tr>
                            <td style="text-align: center;"><?= $offset + $idx + 1; ?></td>
                            <td style="text-align: center;">
                                <?php $photo = get_teacher_avatar($teacher['teacher_photo']); ?>
                                <?php if ($photo): ?>
                                    <img src="<?= e($photo); ?>" alt="<?= e($teacher['teacher_name']); ?>" class="student-photo-thumb">
                                <?php else: ?>
                                    <div class="avatar-placeholder">
                                        <?= strtoupper(substr($teacher['teacher_name'], 0, 1)); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="<?= BASE_URL; ?>/teachers/view.php?id=<?= (int)$teacher['id']; ?>" class="student-title" style="font-weight: 700; color: var(--dark);">
                                    <?= e($teacher['teacher_name']); ?>
                                </a>
                                <?php if (!empty($teacher['email'])): ?>
                                    <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($teacher['email']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $teacher['gender'] === 'Male' ? 'badge-gender-male' : ($teacher['gender'] === 'Female' ? 'badge-gender-female' : 'badge-info'); ?>">
                                    <?= e($teacher['gender']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($teacher['phone'])): ?>
                                    <a href="tel:<?= e($teacher['phone']); ?>" style="color: inherit; white-space: nowrap;">
                                        <i class="fa-solid fa-phone" style="font-size: 0.8rem; color: var(--text-muted); margin-right: 4px;"></i>
                                        <?= e($teacher['phone']); ?>
                                    </a>
                                <?php else: ?>
                                    <span style="color: var(--text-light);">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($teacher['qualification']); ?></td>
                            <td>
                                <span class="badge badge-primary" style="font-weight: 600;">
                                    <?= e($teacher['subject']); ?>
                                </span>
                            </td>
                            <td><?= e($teacher['experience']); ?></td>
                            <td style="white-space: nowrap;"><?= date('M d, Y', strtotime($teacher['joining_date'])); ?></td>
                            <td style="font-weight: 700; white-space: nowrap;">
                                $<?= number_format($teacher['salary'], 2); ?>
                            </td>
                            <td>
                                <span class="badge <?= $teacher['status'] === 'Active' ? 'badge-success' : 'badge-warning'; ?>">
                                    <?= e($teacher['status']); ?>
                                </span>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <div class="action-buttons" style="justify-content: flex-end;">
                                    <a href="<?= BASE_URL; ?>/teachers/view.php?id=<?= (int)$teacher['id']; ?>" class="btn btn-sm btn-info" title="View Profile">
                                        <i class="fa-solid fa-eye"></i> View
                                    </a>
                                    <a href="<?= BASE_URL; ?>/teachers/edit.php?id=<?= (int)$teacher['id']; ?>" class="btn btn-sm btn-warning" title="Edit Teacher">
                                        <i class="fa-solid fa-pen-to-square"></i> Edit
                                    </a>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete Teacher" onclick="confirmDeleteTeacher(<?= (int)$teacher['id']; ?>, '<?= e(addslashes($teacher['teacher_name'])); ?>')">
                                        <i class="fa-solid fa-trash"></i> Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination Controls -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination-wrapper">
                <div class="pagination-info">
                    Showing <strong><?= ($offset + 1); ?></strong> to <strong><?= min($offset + $limit, $totalFiltered); ?></strong> of <strong><?= $totalFiltered; ?></strong> teachers
                </div>
                <ul class="pagination-list">
                    <!-- Previous -->
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : ''; ?>">
                        <a href="<?= ($page > 1) ? get_teacher_page_url($page - 1) : '#'; ?>" class="page-link" aria-label="Previous">
                            <i class="fa-solid fa-chevron-left"></i>
                        </a>
                    </li>

                    <!-- Page Numbers -->
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= ($page === $i) ? 'active' : ''; ?>">
                            <a href="<?= get_teacher_page_url($i); ?>" class="page-link"><?= $i; ?></a>
                        </li>
                    <?php endfor; ?>

                    <!-- Next -->
                    <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : ''; ?>">
                        <a href="<?= ($page < $totalPages) ? get_teacher_page_url($page + 1) : '#'; ?>" class="page-link" aria-label="Next">
                            <i class="fa-solid fa-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Global Teacher Delete Modal -->
<div class="modal-overlay" id="deleteTeacherModal" role="dialog" aria-modal="true">
    <div class="modal-box">
        <div class="modal-icon-danger">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h3 class="modal-title">Confirm Deletion</h3>
        <p class="modal-desc">
            Are you sure you want to delete teacher <strong id="deleteTeacherName"></strong>? This action cannot be undone.
        </p>
        <form method="POST" action="<?= BASE_URL; ?>/teachers/delete.php" id="deleteTeacherForm">
            <input type="hidden" name="id" id="deleteTeacherIdInput" value="">
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteTeacherModal()">Cancel</button>
                <button type="submit" class="btn btn-danger">
                    <i class="fa-solid fa-trash"></i> Yes, Delete
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function confirmDeleteTeacher(id, name) {
    const modal = document.getElementById('deleteTeacherModal');
    const nameSpan = document.getElementById('deleteTeacherName');
    const deleteIdInput = document.getElementById('deleteTeacherIdInput');

    if (nameSpan) {
        nameSpan.textContent = name;
    }
    if (deleteIdInput) {
        deleteIdInput.value = id;
    }
    if (modal) {
        modal.style.display = 'flex';
    }
}

function closeDeleteTeacherModal() {
    const modal = document.getElementById('deleteTeacherModal');
    if (modal) {
        modal.style.display = 'none';
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
