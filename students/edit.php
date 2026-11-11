<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Edit Student Record';
$activePage = 'students_list';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    set_flash('danger', 'Invalid student ID specified.');
    header('Location: ' . BASE_URL . '/students/index.php');
    exit;
}

// Fetch existing student record
try {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $student = $stmt->fetch();

    if (!$student) {
        set_flash('danger', 'Student record not found.');
        header('Location: ' . BASE_URL . '/students/index.php');
        exit;
    }
} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    header('Location: ' . BASE_URL . '/students/index.php');
    exit;
}

$errors = [];
$formData = [
    'student_name'   => $student['student_name'],
    'father_name'    => $student['father_name'],
    'gender'         => $student['gender'],
    'date_of_birth'  => $student['date_of_birth'],
    'class'          => $student['class'],
    'section'        => $student['section'],
    'roll_number'    => $student['roll_number'],
    'phone'          => $student['phone'],
    'address'        => $student['address'],
    'admission_date' => $student['admission_date'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['student_name']   = trim($_POST['student_name'] ?? '');
    $formData['father_name']    = trim($_POST['father_name'] ?? '');
    $formData['gender']         = trim($_POST['gender'] ?? 'Male');
    $formData['date_of_birth']  = trim($_POST['date_of_birth'] ?? '');
    $formData['class']          = trim($_POST['class'] ?? '');
    $formData['section']        = trim($_POST['section'] ?? '');
    $formData['roll_number']    = trim($_POST['roll_number'] ?? '');
    $formData['phone']          = trim($_POST['phone'] ?? '');
    $formData['address']        = trim($_POST['address'] ?? '');
    $formData['admission_date'] = trim($_POST['admission_date'] ?? '');

    // Validations
    if (empty($formData['student_name'])) {
        $errors[] = 'Student Full Name is required.';
    }
    if (empty($formData['father_name'])) {
        $errors[] = 'Father / Guardian Name is required.';
    }
    if (!in_array($formData['gender'], ['Male', 'Female', 'Other'])) {
        $errors[] = 'Please select a valid gender option.';
    }
    if (empty($formData['date_of_birth'])) {
        $errors[] = 'Date of Birth is required.';
    }
    if (empty($formData['class'])) {
        $errors[] = 'Class / Grade is required.';
    }
    if (empty($formData['section'])) {
        $errors[] = 'Section is required.';
    }
    if (empty($formData['roll_number'])) {
        $errors[] = 'Roll Number is required.';
    }
    if (empty($formData['phone'])) {
        $errors[] = 'Contact Phone Number is required.';
    }
    if (empty($formData['address'])) {
        $errors[] = 'Residential Address is required.';
    }
    if (empty($formData['admission_date'])) {
        $errors[] = 'Admission Date is required.';
    }

    // Check duplicate roll number for class and section excluding current student ID
    if (empty($errors)) {
        try {
            $checkStmt = $pdo->prepare("SELECT id FROM students WHERE class = :class AND section = :section AND roll_number = :roll_number AND id != :id LIMIT 1");
            $checkStmt->execute([
                ':class'       => $formData['class'],
                ':section'     => $formData['section'],
                ':roll_number' => $formData['roll_number'],
                ':id'          => $id
            ]);
            if ($checkStmt->fetch()) {
                $errors[] = "Roll Number '{$formData['roll_number']}' is already assigned to another student in Class '{$formData['class']}', Section '{$formData['section']}'.";
            }
        } catch (PDOException $e) {
            $errors[] = 'Database validation error: ' . $e->getMessage();
        }
    }

    // Photo Upload Handling (if new photo provided)
    $photoFileName = $student['student_photo']; // Default to existing photo
    $oldPhotoPath = !empty($student['student_photo']) ? UPLOAD_DIR . $student['student_photo'] : null;

    if (isset($_FILES['student_photo']) && $_FILES['student_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['student_photo'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'File upload failed with error code ' . $file['error'];
        } else {
            // Check file size (max 2MB)
            if ($file['size'] > 2 * 1024 * 1024) {
                $errors[] = 'Student photo must not exceed 2MB.';
            }

            // Check mime type / extension
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
            $fileInfo = pathinfo($file['name']);
            $extension = strtolower($fileInfo['extension'] ?? '');

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

            if (!in_array($extension, $allowedExtensions) || !in_array($mimeType, $allowedMimes)) {
                $errors[] = 'Invalid photo format. Only JPG, PNG, and WEBP images are allowed.';
            } else {
                if (!is_dir(UPLOAD_DIR)) {
                    mkdir(UPLOAD_DIR, 0755, true);
                }

                $newPhotoName = 'student_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
                $targetFilePath = UPLOAD_DIR . $newPhotoName;

                if (move_uploaded_file($file['tmp_name'], $targetFilePath)) {
                    // Delete old photo file if it exists
                    if ($oldPhotoPath && file_exists($oldPhotoPath)) {
                        @unlink($oldPhotoPath);
                    }
                    $photoFileName = $newPhotoName;
                } else {
                    $errors[] = 'Failed to save uploaded photo.';
                }
            }
        }
    }

    // Update record if no errors
    if (empty($errors)) {
        try {
            $updateSql = "UPDATE students SET
                student_name = :student_name,
                father_name = :father_name,
                gender = :gender,
                date_of_birth = :date_of_birth,
                class = :class,
                section = :section,
                roll_number = :roll_number,
                phone = :phone,
                address = :address,
                admission_date = :admission_date,
                student_photo = :student_photo
            WHERE id = :id";

            $stmt = $pdo->prepare($updateSql);
            $stmt->execute([
                ':student_name'   => $formData['student_name'],
                ':father_name'    => $formData['father_name'],
                ':gender'         => $formData['gender'],
                ':date_of_birth'  => $formData['date_of_birth'],
                ':class'          => $formData['class'],
                ':section'        => $formData['section'],
                ':roll_number'    => $formData['roll_number'],
                ':phone'          => $formData['phone'],
                ':address'        => $formData['address'],
                ':admission_date' => $formData['admission_date'],
                ':student_photo'  => $photoFileName,
                ':id'             => $id
            ]);

            set_flash('success', "Student record for <strong>" . e($formData['student_name']) . "</strong> was updated successfully.");
            header("Location: " . BASE_URL . "/students/view.php?id=" . $id);
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Database update error: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-user-pen"></i>
            <span>Edit Student: <?= e($student['student_name']); ?></span>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/students/view.php?id=<?= $id; ?>" class="btn btn-info">
                <i class="fa-solid fa-eye"></i> View Profile
            </a>
            <a href="<?= BASE_URL; ?>/students/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to List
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

    <form method="POST" action="<?= BASE_URL; ?>/students/edit.php?id=<?= $id; ?>" enctype="multipart/form-data">
        <!-- Photo Section -->
        <div style="margin-bottom: 24px;">
            <label class="form-label">Student Photo</label>
            <div class="photo-upload-box">
                <input type="file" name="student_photo" id="student_photo" class="file-input" accept="image/jpeg,image/png,image/webp">
                <div class="preview-container">
                    <?php $currentAvatar = get_student_avatar($student['student_photo']); ?>
                    <img id="photoPreview" src="<?= $currentAvatar ? e($currentAvatar) : ''; ?>" alt="Preview" class="preview-image" style="<?= $currentAvatar ? 'display:block;' : 'display:none;'; ?>">
                    
                    <div id="photoPlaceholder" class="avatar-placeholder" style="width: 90px; height: 90px; font-size: 2rem; <?= $currentAvatar ? 'display:none;' : ''; ?>">
                        <?= strtoupper(substr($student['student_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <strong>Click here to change photo</strong>
                        <p class="form-hint">Leave blank to keep the current photo. Formats: JPG, PNG, WEBP (Max 2MB).</p>
                    </div>
                </div>
            </div>
        </div>

        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light);">
            <i class="fa-solid fa-id-card" style="color: var(--primary); margin-right: 6px;"></i> Personal Information
        </h3>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="student_name">Full Name <span class="required">*</span></label>
                <input type="text" name="student_name" id="student_name" class="form-control" value="<?= e($formData['student_name']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="father_name">Father / Guardian Name <span class="required">*</span></label>
                <input type="text" name="father_name" id="father_name" class="form-control" value="<?= e($formData['father_name']); ?>" required>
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
                <label class="form-label" for="date_of_birth">Date of Birth <span class="required">*</span></label>
                <input type="date" name="date_of_birth" id="date_of_birth" class="form-control" value="<?= e($formData['date_of_birth']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="phone">Contact Phone <span class="required">*</span></label>
                <input type="tel" name="phone" id="phone" class="form-control" value="<?= e($formData['phone']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="admission_date">Admission Date <span class="required">*</span></label>
                <input type="date" name="admission_date" id="admission_date" class="form-control" value="<?= e($formData['admission_date']); ?>" required>
            </div>

            <div class="form-group form-grid-full">
                <label class="form-label" for="address">Residential Address <span class="required">*</span></label>
                <textarea name="address" id="address" class="form-control" required><?= e($formData['address']); ?></textarea>
            </div>
        </div>

        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin: 28px 0 16px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light);">
            <i class="fa-solid fa-graduation-cap" style="color: var(--primary); margin-right: 6px;"></i> Academic Placement
        </h3>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="class">Class <span class="required">*</span></label>
                <select name="class" id="class" class="form-control" required>
                    <option value="">-- Select Class --</option>
                    <?php
                    $classes = get_classes_list();
                    foreach ($classes as $c): ?>
                        <option value="<?= $c; ?>" <?= ($formData['class'] === $c || $formData['class'] === str_replace('Class ', 'Grade ', $c) || $formData['class'] === str_replace('Class ', '', $c)) ? 'selected' : ''; ?>><?= $c; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="section">Section <span class="required">*</span></label>
                <select name="section" id="section" class="form-control" required>
                    <option value="">-- Select Section --</option>
                    <?php foreach (get_sections_list() as $sec): ?>
                        <option value="<?= $sec; ?>" <?= ($formData['section'] === $sec) ? 'selected' : ''; ?>>Section <?= $sec; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="roll_number">Roll Number <span class="required">*</span></label>
                <input type="text" name="roll_number" id="roll_number" class="form-control" value="<?= e($formData['roll_number']); ?>" required>
            </div>
        </div>

        <div class="form-actions">
            <a href="<?= BASE_URL; ?>/students/view.php?id=<?= $id; ?>" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-check"></i> Update Student Record
            </button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
