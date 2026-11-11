<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Add New Teacher';
$activePage = 'teachers_add';

$errors = [];
$formData = [
    'teacher_name'  => '',
    'gender'        => 'Male',
    'phone'         => '',
    'email'         => '',
    'qualification' => '',
    'subject'       => '',
    'experience'    => '',
    'joining_date'  => date('Y-m-d'),
    'salary'        => '',
    'address'       => '',
    'status'        => 'Active',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['teacher_name']  = trim($_POST['teacher_name'] ?? '');
    $formData['gender']        = trim($_POST['gender'] ?? 'Male');
    $formData['phone']         = trim($_POST['phone'] ?? '');
    $formData['email']         = trim($_POST['email'] ?? '');
    $formData['qualification'] = trim($_POST['qualification'] ?? '');
    $formData['subject']       = trim($_POST['subject'] ?? '');
    $formData['experience']    = trim($_POST['experience'] ?? '');
    $formData['joining_date']  = trim($_POST['joining_date'] ?? '');
    $formData['salary']        = trim($_POST['salary'] ?? '0.00');
    $formData['address']       = trim($_POST['address'] ?? '');
    $formData['status']        = trim($_POST['status'] ?? 'Active');

    // Basic Validation
    if (empty($formData['teacher_name'])) {
        $errors[] = 'Teacher Full Name is required.';
    }
    if (empty($formData['phone'])) {
        $errors[] = 'Contact Phone number is required.';
    }
    if (empty($formData['email'])) {
        $errors[] = 'Email address is required.';
    }
    if (empty($formData['qualification'])) {
        $errors[] = 'Qualification is required.';
    }
    if (empty($formData['subject'])) {
        $errors[] = 'Subject / Specialization is required.';
    }
    if (empty($formData['joining_date'])) {
        $errors[] = 'Joining Date is required.';
    }

    // Photo Upload handling
    $photoFileName = null;
    if (isset($_FILES['teacher_photo']) && $_FILES['teacher_photo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['teacher_photo'];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (in_array($ext, $allowedExtensions)) {
            if (!is_dir(TEACHER_UPLOAD_DIR)) {
                mkdir(TEACHER_UPLOAD_DIR, 0755, true);
            }
            $photoFileName = 'teacher_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            move_uploaded_file($file['tmp_name'], TEACHER_UPLOAD_DIR . $photoFileName);
        }
    }

    if (empty($errors)) {
        try {
            $insertSql = "INSERT INTO teachers (
                teacher_name, gender, phone, email, qualification, subject, experience, joining_date, salary, address, teacher_photo, status
            ) VALUES (
                :teacher_name, :gender, :phone, :email, :qualification, :subject, :experience, :joining_date, :salary, :address, :teacher_photo, :status
            )";

            $stmt = $pdo->prepare($insertSql);
            $stmt->execute([
                ':teacher_name'  => $formData['teacher_name'],
                ':gender'        => $formData['gender'],
                ':phone'         => $formData['phone'],
                ':email'         => $formData['email'],
                ':qualification' => $formData['qualification'],
                ':subject'       => $formData['subject'],
                ':experience'    => $formData['experience'],
                ':joining_date'  => $formData['joining_date'],
                ':salary'        => (float)$formData['salary'],
                ':address'       => $formData['address'],
                ':teacher_photo' => $photoFileName,
                ':status'        => $formData['status']
            ]);

            $newId = $pdo->lastInsertId();
            set_flash('success', "Teacher <strong>" . e($formData['teacher_name']) . "</strong> added successfully.");
            header('Location: ' . BASE_URL . '/teachers/index.php');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Database insert error: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-user-plus"></i>
            <span>Add New Faculty Member</span>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/teachers/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Teachers List
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert">
            <i class="fa-solid fa-circle-exclamation alert-icon"></i>
            <div class="alert-text">
                <strong>Please correct the following errors:</strong>
                <ul style="margin-top: 6px; padding-left: 20px;">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= BASE_URL; ?>/teachers/add.php" enctype="multipart/form-data">
        <!-- Photo Upload Box -->
        <div style="margin-bottom: 24px;">
            <label class="form-label">Teacher Photo</label>
            <div class="photo-upload-box">
                <input type="file" name="teacher_photo" id="student_photo" class="file-input" accept="image/jpeg,image/png,image/webp">
                <div class="preview-container">
                    <img id="photoPreview" src="" alt="Preview" class="preview-image" style="display: none;">
                    <div id="photoPlaceholder" class="avatar-placeholder" style="width: 80px; height: 80px; font-size: 1.8rem;">
                        <i class="fa-solid fa-camera"></i>
                    </div>
                    <div>
                        <strong>Click or drag to upload photo</strong>
                        <p class="form-hint">JPG, PNG, or WEBP (Max 2MB). Optional.</p>
                    </div>
                </div>
            </div>
        </div>

        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light);">
            <i class="fa-solid fa-user" style="color: var(--primary); margin-right: 6px;"></i> Personal & Contact Information
        </h3>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="teacher_name">Teacher Full Name <span class="required">*</span></label>
                <input type="text" name="teacher_name" id="teacher_name" class="form-control" placeholder="e.g. Prof. Tariq Ahmed" value="<?= e($formData['teacher_name']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="gender">Gender <span class="required">*</span></label>
                <select name="gender" id="gender" class="form-control" required>
                    <option value="Male" <?= ($formData['gender'] === 'Male') ? 'selected' : ''; ?>>Male</option>
                    <option value="Female" <?= ($formData['gender'] === 'Female') ? 'selected' : ''; ?>>Female</option>
                    <option value="Other" <?= ($formData['gender'] === 'Other') ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="phone">Phone Number <span class="required">*</span></label>
                <input type="tel" name="phone" id="phone" class="form-control" placeholder="e.g. +92 300 1234567" value="<?= e($formData['phone']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Email Address <span class="required">*</span></label>
                <input type="email" name="email" id="email" class="form-control" placeholder="e.g. teacher@edumanage.com" value="<?= e($formData['email']); ?>" required>
            </div>

            <div class="form-group form-grid-full">
                <label class="form-label" for="address">Residential Address</label>
                <textarea name="address" id="address" class="form-control" placeholder="Complete address..."><?= e($formData['address']); ?></textarea>
            </div>
        </div>

        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin: 28px 0 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light);">
            <i class="fa-solid fa-briefcase" style="color: var(--primary); margin-right: 6px;"></i> Professional & Employment Details
        </h3>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="qualification">Qualification <span class="required">*</span></label>
                <input type="text" name="qualification" id="qualification" class="form-control" placeholder="e.g. M.Sc Mathematics, Ph.D" value="<?= e($formData['qualification']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="subject">Primary Subject <span class="required">*</span></label>
                <input type="text" name="subject" id="subject" class="form-control" placeholder="e.g. Mathematics, Physics, English" value="<?= e($formData['subject']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="experience">Experience</label>
                <input type="text" name="experience" id="experience" class="form-control" placeholder="e.g. 5 Years" value="<?= e($formData['experience']); ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="joining_date">Joining Date <span class="required">*</span></label>
                <input type="date" name="joining_date" id="joining_date" class="form-control" value="<?= e($formData['joining_date']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="salary">Monthly Salary</label>
                <input type="number" step="0.01" name="salary" id="salary" class="form-control" placeholder="e.g. 60000.00" value="<?= e($formData['salary']); ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="status">Employment Status <span class="required">*</span></label>
                <select name="status" id="status" class="form-control" required>
                    <option value="Active" <?= ($formData['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="Inactive" <?= ($formData['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
        </div>

        <div class="form-actions">
            <a href="<?= BASE_URL; ?>/teachers/index.php" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-check"></i> Save Teacher Record
            </button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
