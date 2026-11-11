<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    set_flash('danger', 'Invalid teacher ID specified.');
    header('Location: ' . BASE_URL . '/teachers/index.php');
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM teachers WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $teacher = $stmt->fetch();

    if (!$teacher) {
        set_flash('danger', 'Teacher record not found.');
        header('Location: ' . BASE_URL . '/teachers/index.php');
        exit;
    }
} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    header('Location: ' . BASE_URL . '/teachers/index.php');
    exit;
}

$pageTitle = 'Teacher Profile - ' . $teacher['teacher_name'];
$activePage = 'teachers_list';

$assignedClasses = get_teacher_assigned_classes($teacher['id']);

include __DIR__ . '/../includes/header.php';
$avatarUrl = get_teacher_avatar($teacher['teacher_photo']);
?>

<div class="card" style="padding: 0; overflow: hidden;">
    <div style="background: linear-gradient(135deg, #4f46e5, #3730a3); color: #fff; padding: 24px 32px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.4rem; font-weight: 700; margin: 0; color: #fff;">Faculty Member Profile</h2>
            <p style="margin: 0; opacity: 0.8; font-size: 0.85rem;">Faculty ID: #T-<?= str_pad($teacher['id'], 4, '0', STR_PAD_LEFT); ?></p>
        </div>
        <div class="action-buttons">
            <button type="button" onclick="window.print()" class="btn btn-secondary" style="background: rgba(255,255,255,0.15); color: #fff; border-color: rgba(255,255,255,0.3);">
                <i class="fa-solid fa-print"></i> Print
            </button>
            <a href="<?= BASE_URL; ?>/teachers/edit.php?id=<?= $teacher['id']; ?>" class="btn btn-warning">
                <i class="fa-solid fa-pen-to-square"></i> Edit Details
            </a>
            <button type="button" class="btn btn-danger" onclick="confirmDeleteTeacher(<?= (int)$teacher['id']; ?>, '<?= e(addslashes($teacher['teacher_name'])); ?>')">
                <i class="fa-solid fa-trash"></i> Delete
            </button>
            <a href="<?= BASE_URL; ?>/teachers/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> All Teachers
            </a>
        </div>
    </div>

    <div style="padding: 32px;">
        <div class="profile-card" style="border: none; padding: 0; box-shadow: none;">
            <!-- Left Sidebar Avatar & Basic Info -->
            <div class="profile-sidebar">
                <?php if ($avatarUrl): ?>
                    <img src="<?= e($avatarUrl); ?>" alt="<?= e($teacher['teacher_name']); ?>" class="profile-avatar-lg">
                <?php else: ?>
                    <div class="profile-placeholder-lg">
                        <?= strtoupper(substr($teacher['teacher_name'], 0, 1)); ?>
                    </div>
                <?php endif; ?>

                <h3 class="profile-name"><?= e($teacher['teacher_name']); ?></h3>
                <div class="profile-roll">Subject: <strong><?= e($teacher['subject']); ?></strong></div>

                <div style="display: flex; gap: 8px; justify-content: center; margin-bottom: 20px;">
                    <span class="badge badge-primary" style="font-size: 0.85rem; padding: 6px 14px;">
                        <?= e($teacher['qualification']); ?>
                    </span>
                    <span class="badge <?= $teacher['status'] === 'Active' ? 'badge-success' : 'badge-warning'; ?>" style="font-size: 0.85rem; padding: 6px 14px;">
                        <?= e($teacher['status']); ?>
                    </span>
                </div>

                <div style="text-align: left; background-color: #f8fafc; border-radius: var(--radius-md); padding: 16px; border: 1px solid var(--border-light);">
                    <div style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 4px;">Direct Contact</div>
                    <a href="tel:<?= e($teacher['phone']); ?>" style="font-weight: 700; color: var(--dark); font-size: 0.95rem; display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
                        <i class="fa-solid fa-phone" style="color: var(--primary);"></i> <?= e($teacher['phone']); ?>
                    </a>
                    <a href="mailto:<?= e($teacher['email']); ?>" style="font-size: 0.85rem; color: var(--text-muted); display: flex; align-items: center; gap: 8px; word-break: break-all;">
                        <i class="fa-solid fa-envelope" style="color: var(--primary);"></i> <?= e($teacher['email']); ?>
                    </a>
                </div>
            </div>

            <!-- Right Main Information Grid -->
            <div>
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light);">
                    <i class="fa-solid fa-address-card" style="color: var(--primary); margin-right: 6px;"></i> Complete Faculty Record
                </h3>

                <div class="details-grid">
                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-user"></i> Full Teacher Name</div>
                        <div class="detail-value"><?= e($teacher['teacher_name']); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-venus-mars"></i> Gender</div>
                        <div class="detail-value">
                            <span class="badge <?= $teacher['gender'] === 'Male' ? 'badge-gender-male' : ($teacher['gender'] === 'Female' ? 'badge-gender-female' : 'badge-info'); ?>">
                                <?= e($teacher['gender']); ?>
                            </span>
                        </div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-graduation-cap"></i> Qualification</div>
                        <div class="detail-value"><?= e($teacher['qualification']); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-book-open"></i> Primary Subject</div>
                        <div class="detail-value"><?= e($teacher['subject']); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-clock-rotate-left"></i> Experience</div>
                        <div class="detail-value"><?= !empty($teacher['experience']) ? e($teacher['experience']) : '-'; ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-calendar-check"></i> Joining Date</div>
                        <div class="detail-value"><?= date('F j, Y', strtotime($teacher['joining_date'])); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-money-bill-wave"></i> Monthly Salary</div>
                        <div class="detail-value" style="color: var(--success); font-weight: 700;">$<?= number_format($teacher['salary'], 2); ?></div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-shield-halved"></i> Employment Status</div>
                        <div class="detail-value">
                            <span class="badge <?= $teacher['status'] === 'Active' ? 'badge-success' : 'badge-warning'; ?>">
                                <?= e($teacher['status']); ?>
                            </span>
                        </div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label"><i class="fa-solid fa-key"></i> Portal Username</div>
                        <div class="detail-value">
                            <code style="background: #f1f5f9; padding: 3px 8px; border-radius: 4px; font-weight: 700; color: #0f172a;">
                                <?= !empty($teacher['username']) ? '@' . e($teacher['username']) : 'Not configured'; ?>
                            </code>
                        </div>
                    </div>

                    <div class="detail-item" style="grid-column: 1 / -1;">
                        <div class="detail-label" style="display: flex; align-items: center; justify-content: space-between;">
                            <span><i class="fa-solid fa-chalkboard"></i> Assigned Classes & Sections</span>
                            <a href="<?= BASE_URL; ?>/attendance/manage_assignments.php" class="btn btn-sm btn-secondary" style="font-size: 0.75rem; padding: 2px 8px;">
                                <i class="fa-solid fa-user-gear"></i> Manage Assignments
                            </a>
                        </div>
                        <div class="detail-value" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 6px;">
                            <?php if (!empty($assignedClasses)): ?>
                                <?php foreach ($assignedClasses as $ac): ?>
                                    <span class="badge badge-primary" style="font-size: 0.82rem; padding: 5px 10px;">
                                        <?= e($ac['class']); ?> &bull; Sec <?= e($ac['section']); ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span style="color: var(--text-muted); font-size: 0.88rem;">No classes currently assigned to this teacher.</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="detail-item" style="grid-column: 1 / -1;">
                        <div class="detail-label"><i class="fa-solid fa-location-dot"></i> Residential Address</div>
                        <div class="detail-value" style="font-weight: 500;"><?= !empty($teacher['address']) ? nl2br(e($teacher['address'])) : '-'; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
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
