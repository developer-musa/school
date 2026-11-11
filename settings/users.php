<?php
/**
 * School Management System - Settings Module: User & Password Settings
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_auth(); // Authorized users (Admin or Teacher) can change their own password

$pageTitle = 'User & Password Settings';
$activePage = 'settings_users';

$currentUser = get_logged_in_user();
$isAdmin = is_admin();
$userId = (int)($currentUser['id'] ?? 0);
$userRole = $currentUser['role'] ?? 'admin';

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');

    // ---------------------------------------------------------
    // 1. CHANGE OWN PASSWORD
    // ---------------------------------------------------------
    if ($action === 'change_my_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '') {
            $errors[] = 'Current Password is required to authorize the change.';
        }
        if ($newPassword === '') {
            $errors[] = 'New Password is required.';
        } elseif (strlen($newPassword) < 6) {
            $errors[] = 'New Password must be at least 6 characters in length.';
        }
        if ($newPassword !== $confirmPassword) {
            $errors[] = 'New Password and Confirmation do not match.';
        }

        if (empty($errors)) {
            // Fetch current password hash from database
            if ($userRole === 'admin') {
                $stmt = $pdo->prepare("SELECT password_hash FROM admins WHERE id = :id LIMIT 1");
            } else {
                $stmt = $pdo->prepare("SELECT password_hash FROM teachers WHERE id = :id LIMIT 1");
            }
            $stmt->execute([':id' => $userId]);
            $record = $stmt->fetch();

            if (!$record || empty($record['password_hash']) || !password_verify($currentPassword, $record['password_hash'])) {
                $errors[] = 'The Current Password you entered is incorrect.';
            } else {
                // Hash new password securely
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

                if ($userRole === 'admin') {
                    $upStmt = $pdo->prepare("UPDATE admins SET password_hash = :hash WHERE id = :id");
                } else {
                    $upStmt = $pdo->prepare("UPDATE teachers SET password_hash = :hash WHERE id = :id");
                }
                $upStmt->execute([':hash' => $newHash, ':id' => $userId]);

                set_flash('success', 'Your password has been changed securely. Please remember your new password.');
                header('Location: ' . BASE_URL . '/settings/users.php');
                exit;
            }
        }
    }

    // ---------------------------------------------------------
    // 2. CREATE NEW ADMIN (Admin only)
    // ---------------------------------------------------------
    elseif ($action === 'add_admin' && $isAdmin) {
        $adminUsername = trim($_POST['admin_username'] ?? '');
        $adminFullName = trim($_POST['admin_fullname'] ?? '');
        $adminPassword = $_POST['admin_password'] ?? '';

        if ($adminUsername === '') {
            $errors[] = 'Username is required.';
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $adminUsername)) {
            $errors[] = 'Username must be 3-30 characters (alphanumeric, dots, dashes, underscores).';
        }
        if ($adminFullName === '') {
            $errors[] = 'Full Name is required.';
        }
        if ($adminPassword === '') {
            $errors[] = 'Password is required.';
        } elseif (strlen($adminPassword) < 6) {
            $errors[] = 'Password must be at least 6 characters long.';
        }

        if (empty($errors)) {
            // Check username uniqueness
            $checkStmt = $pdo->prepare("SELECT id FROM admins WHERE LOWER(username) = LOWER(:u) LIMIT 1");
            $checkStmt->execute([':u' => $adminUsername]);
            if ($checkStmt->fetch()) {
                $errors[] = "Administrator username '{$adminUsername}' is already taken.";
            } else {
                $newAdminHash = password_hash($adminPassword, PASSWORD_DEFAULT);
                $insAdmin = $pdo->prepare("INSERT INTO admins (username, password_hash, full_name) VALUES (:u, :p, :n)");
                $insAdmin->execute([
                    ':u' => $adminUsername,
                    ':p' => $newAdminHash,
                    ':n' => $adminFullName
                ]);

                set_flash('success', "New Administrator '{$adminFullName}' (@{$adminUsername}) created successfully.");
                header('Location: ' . BASE_URL . '/settings/users.php');
                exit;
            }
        }
    }

    // ---------------------------------------------------------
    // 3. EDIT ADMIN (Admin only)
    // ---------------------------------------------------------
    elseif ($action === 'edit_admin' && $isAdmin) {
        $editAdminId   = (int)($_POST['edit_admin_id'] ?? 0);
        $editFullName   = trim($_POST['edit_fullname'] ?? '');
        $resetPassword  = $_POST['reset_password'] ?? '';

        if ($editAdminId <= 0 || $editFullName === '') {
            $errors[] = 'Valid Administrator ID and Full Name are required.';
        } else {
            if ($resetPassword !== '') {
                if (strlen($resetPassword) < 6) {
                    $errors[] = 'Reset password must be at least 6 characters.';
                } else {
                    $resetHash = password_hash($resetPassword, PASSWORD_DEFAULT);
                    $upAdm = $pdo->prepare("UPDATE admins SET full_name = :fn, password_hash = :p WHERE id = :id");
                    $upAdm->execute([':fn' => $editFullName, ':p' => $resetHash, ':id' => $editAdminId]);
                }
            } else {
                $upAdm = $pdo->prepare("UPDATE admins SET full_name = :fn WHERE id = :id");
                $upAdm->execute([':fn' => $editFullName, ':id' => $editAdminId]);
            }

            if (empty($errors)) {
                if ($editAdminId === $userId) {
                    $_SESSION['admin_name'] = $editFullName;
                }
                set_flash('success', "Administrator profile updated successfully.");
                header('Location: ' . BASE_URL . '/settings/users.php');
                exit;
            }
        }
    }

    // ---------------------------------------------------------
    // 4. DELETE ADMIN (Admin only)
    // ---------------------------------------------------------
    elseif ($action === 'delete_admin' && $isAdmin) {
        $delAdminId = (int)($_POST['delete_admin_id'] ?? 0);

        if ($delAdminId === $userId) {
            $errors[] = 'You cannot delete your own logged-in administrator account.';
        } else {
            $countAdmins = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
            if ($countAdmins <= 1) {
                $errors[] = 'Cannot delete the only remaining administrator account.';
            } else {
                $delStmt = $pdo->prepare("DELETE FROM admins WHERE id = :id");
                $delStmt->execute([':id' => $delAdminId]);
                set_flash('success', 'Administrator account deleted successfully.');
                header('Location: ' . BASE_URL . '/settings/users.php');
                exit;
            }
        }
    }
}

// Fetch admins list if admin
$adminsList = [];
if ($isAdmin) {
    $adminsList = $pdo->query("SELECT id, username, full_name, created_at FROM admins ORDER BY id ASC")->fetchAll();
}

include __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-exclamation alert-icon"></i>
        <div class="alert-text">
            <ul style="margin: 0; padding-left: 18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px;">
    <!-- ========================================================= -->
    <!-- 1. CHANGE CURRENT USER'S PASSWORD -->
    <!-- ========================================================= -->
    <div>
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div class="card-title">
                    <i class="fa-solid fa-key"></i> Change My Password
                </div>
                <span class="badge badge-primary"><i class="fa-solid fa-user-lock"></i> <?= e($currentUser['badge']); ?></span>
            </div>

            <form method="POST" action="<?= BASE_URL; ?>/settings/users.php" style="padding: 24px;">
                <input type="hidden" name="action" value="change_my_password">

                <!-- Account Information Summary -->
                <div style="display: flex; align-items: center; gap: 14px; background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 14px 18px; margin-bottom: 20px;">
                    <div style="width: 44px; height: 44px; border-radius: 50%; background: var(--primary); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.2rem;">
                        <i class="fa-solid <?= $currentUser['icon'] ?? 'fa-user'; ?>"></i>
                    </div>
                    <div>
                        <div style="font-weight: 800; font-size: 0.95rem;"><?= e($currentUser['name']); ?></div>
                        <div style="font-size: 0.78rem; color: var(--text-muted);">
                            Username: <strong><?= e($currentUser['username'] ?: 'N/A'); ?></strong> &bull; Role: <?= e($currentUser['badge']); ?>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" for="current_password">Current Password <span class="required">*</span></label>
                    <div style="position: relative;">
                        <input type="password" name="current_password" id="current_password" class="form-control" placeholder="Enter your existing password" required style="padding-right: 42px;">
                        <button type="button" class="btn-toggle-pass" onclick="togglePassVisibility('current_password', this)" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-muted); cursor: pointer; padding: 4px;">
                            <i class="fa-solid fa-eye"></i>
                        </button>
                    </div>
                    <p class="form-hint">Verification required to authorize password update.</p>
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" for="new_password">New Password <span class="required">*</span></label>
                    <div style="position: relative;">
                        <input type="password" name="new_password" id="new_password" class="form-control" placeholder="Minimum 6 characters" required style="padding-right: 42px;">
                        <button type="button" class="btn-toggle-pass" onclick="togglePassVisibility('new_password', this)" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-muted); cursor: pointer; padding: 4px;">
                            <i class="fa-solid fa-eye"></i>
                        </button>
                    </div>
                    <p class="form-hint">Use a combination of letters, digits, and symbols.</p>
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label class="form-label" for="confirm_password">Confirm New Password <span class="required">*</span></label>
                    <div style="position: relative;">
                        <input type="password" name="confirm_password" id="confirm_password" class="form-control" placeholder="Re-type your new password" required style="padding-right: 42px;">
                        <button type="button" class="btn-toggle-pass" onclick="togglePassVisibility('confirm_password', this)" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-muted); cursor: pointer; padding: 4px;">
                            <i class="fa-solid fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-actions" style="display: flex; justify-content: flex-end;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-shield-check"></i> Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- 2. ADMINISTRATOR ACCOUNTS MANAGEMENT (Admin Only) -->
    <!-- ========================================================= -->
    <?php if ($isAdmin): ?>
    <div>
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div class="card-title">
                    <i class="fa-solid fa-users-gear"></i> Administrator Accounts
                </div>
                <button type="button" class="btn btn-sm btn-primary" onclick="openAddAdminModal()">
                    <i class="fa-solid fa-user-plus"></i> Add Admin
                </button>
            </div>

            <div class="table-responsive">
                <table class="data-table" style="margin: 0;">
                    <thead>
                        <tr>
                            <th style="width: 10%;">#</th>
                            <th style="width: 45%;">Admin User</th>
                            <th style="width: 25%;">Created</th>
                            <th style="width: 20%; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($adminsList as $idx => $adm): ?>
                            <tr>
                                <td><?= $idx + 1; ?></td>
                                <td>
                                    <strong><?= e($adm['full_name']); ?></strong>
                                    <div style="font-size: 0.78rem; color: var(--text-muted);">
                                        @<?= e($adm['username']); ?>
                                        <?php if ((int)$adm['id'] === $userId): ?>
                                            <span class="badge badge-primary" style="font-size: 0.68rem; padding: 2px 6px;">You</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td style="font-size: 0.8rem; color: var(--text-muted);">
                                    <?= date('d M Y', strtotime($adm['created_at'])); ?>
                                </td>
                                <td style="text-align: right;">
                                    <div class="action-buttons" style="justify-content: flex-end; gap: 6px;">
                                        <button type="button" class="btn btn-sm btn-outline-primary" title="Edit Admin / Reset Password" 
                                                onclick="openEditAdminModal(<?= (int)$adm['id']; ?>, '<?= e(addslashes($adm['full_name'])); ?>', '<?= e(addslashes($adm['username'])); ?>')">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>

                                        <?php if ((int)$adm['id'] === $userId || count($adminsList) <= 1): ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger" title="Cannot delete active/sole administrator" disabled style="opacity: 0.45; cursor: not-allowed;">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        <?php else: ?>
                                            <form method="POST" action="<?= BASE_URL; ?>/settings/users.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete administrator @<?= e(addslashes($adm['username'])); ?>?');">
                                                <input type="hidden" name="action" value="delete_admin">
                                                <input type="hidden" name="delete_admin_id" value="<?= (int)$adm['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Admin">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- ========================================================= -->
<!-- ADD ADMIN MODAL -->
<!-- ========================================================= -->
<?php if ($isAdmin): ?>
<div class="modal-overlay" id="addAdminModal" style="display: none;">
    <div class="modal-box" style="text-align: left; max-width: 460px;">
        <h3 class="modal-title" style="margin-bottom: 16px;">
            <i class="fa-solid fa-user-plus" style="color: var(--primary);"></i> Add Administrator
        </h3>
        <form method="POST" action="<?= BASE_URL; ?>/settings/users.php">
            <input type="hidden" name="action" value="add_admin">
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" for="admin_fullname">Full Name <span class="required">*</span></label>
                <input type="text" name="admin_fullname" id="admin_fullname" class="form-control" placeholder="e.g. Headmaster Ahmad" required>
            </div>
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" for="admin_username">Login Username <span class="required">*</span></label>
                <input type="text" name="admin_username" id="admin_username" class="form-control" placeholder="e.g. ahmad_admin" required>
            </div>
            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label" for="admin_password">Password <span class="required">*</span></label>
                <input type="password" name="admin_password" id="admin_password" class="form-control" placeholder="Minimum 6 characters" required>
            </div>
            <div class="modal-actions" style="justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeAddAdminModal()">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Create Admin</button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================= -->
<!-- EDIT ADMIN MODAL -->
<!-- ========================================================= -->
<div class="modal-overlay" id="editAdminModal" style="display: none;">
    <div class="modal-box" style="text-align: left; max-width: 460px;">
        <h3 class="modal-title" style="margin-bottom: 16px;">
            <i class="fa-solid fa-pen-to-square" style="color: var(--primary);"></i> Edit Administrator
        </h3>
        <form method="POST" action="<?= BASE_URL; ?>/settings/users.php">
            <input type="hidden" name="action" value="edit_admin">
            <input type="hidden" name="edit_admin_id" id="editAdminId" value="">
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label">Username</label>
                <input type="text" id="editAdminUsername" class="form-control" disabled style="background:#e2e8f0; color:#475569;">
            </div>
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" for="editAdminFullName">Full Name <span class="required">*</span></label>
                <input type="text" name="edit_fullname" id="editAdminFullName" class="form-control" required>
            </div>
            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label" for="editAdminResetPassword">Reset Password (Optional)</label>
                <input type="password" name="reset_password" id="editAdminResetPassword" class="form-control" placeholder="Leave blank to keep existing password">
                <p class="form-hint">Only enter a value if you wish to reset this administrator's password.</p>
            </div>
            <div class="modal-actions" style="justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeEditAdminModal()">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function togglePassVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    const icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

function openAddAdminModal() {
    document.getElementById('addAdminModal').style.display = 'flex';
}
function closeAddAdminModal() {
    document.getElementById('addAdminModal').style.display = 'none';
}
function openEditAdminModal(id, fullName, username) {
    document.getElementById('editAdminId').value = id;
    document.getElementById('editAdminFullName').value = fullName;
    document.getElementById('editAdminUsername').value = username;
    document.getElementById('editAdminResetPassword').value = '';
    document.getElementById('editAdminModal').style.display = 'flex';
}
function closeEditAdminModal() {
    document.getElementById('editAdminModal').style.display = 'none';
}

window.addEventListener('click', function(e) {
    const addM = document.getElementById('addAdminModal');
    const editM = document.getElementById('editAdminModal');
    if (addM && e.target === addM) closeAddAdminModal();
    if (editM && e.target === editM) closeEditAdminModal();
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
