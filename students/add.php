<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle = 'Add New Student';
$activePage = 'students_add';

// Check if class passed in query param (e.g. ?class=5 or ?class=Class 5)
$preSelectedClass = trim($_GET['class'] ?? '');
if ($preSelectedClass !== '') {
    if (is_numeric($preSelectedClass)) {
        $preSelectedClass = 'Class ' . $preSelectedClass;
    }
}

$errors = [];
$formData = [
    'student_name'   => '',
    'father_name'    => '',
    'gender'         => 'Male',
    'date_of_birth'  => '',
    'class'          => $preSelectedClass,
    'section'        => '',
    'roll_number'    => '',
    'phone'          => '',
    'address'        => '',
    'admission_date' => date('Y-m-d'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and populate form data
    $formData['student_name']   = trim($_POST['student_name'] ?? '');
    $formData['father_name']    = trim($_POST['father_name'] ?? '');
    $formData['gender']         = trim($_POST['gender'] ?? 'Male');
    $formData['date_of_birth']  = trim($_POST['date_of_birth'] ?? '');
    $formData['class']          = trim($_POST['class'] ?? '');
    $formData['section']        = trim($_POST['section'] ?? '');
    $formData['roll_number']    = trim($_POST['roll_number'] ?? '');
    $formData['phone']          = trim($_POST['phone'] ?? '');
    $formData['address']        = trim($_POST['address'] ?? '');
    $formData['admission_date'] = trim($_POST['admission_date'] ?? date('Y-m-d'));

    // 1. Validation for Required Fields
    if (empty($formData['student_name'])) {
        $errors[] = 'Student Name is required.';
    }
    if (empty($formData['father_name'])) {
        $errors[] = 'Father Name is required.';
    }
    if (!in_array($formData['gender'], ['Male', 'Female', 'Other'])) {
        $errors[] = 'Please select a valid gender (Male or Female).';
    }
    if (empty($formData['date_of_birth'])) {
        $errors[] = 'Date of Birth is required.';
    }
    if (empty($formData['class'])) {
        $errors[] = 'Class is required.';
    }
    if (empty($formData['section'])) {
        $errors[] = 'Section is required.';
    }
    if (empty($formData['roll_number'])) {
        $errors[] = 'Roll Number is required.';
    }
    if (empty($formData['phone'])) {
        $errors[] = 'Phone Number is required.';
    }
    if (empty($formData['address'])) {
        $errors[] = 'Address is required.';
    }
    if (empty($formData['admission_date'])) {
        $errors[] = 'Admission Date is required.';
    }

    // 2. Prevent Duplicate Roll Number for the same Class and Section
    if (empty($errors)) {
        try {
            $checkStmt = $pdo->prepare("SELECT id FROM students WHERE class = :class AND section = :section AND roll_number = :roll_number LIMIT 1");
            $checkStmt->execute([
                ':class'       => $formData['class'],
                ':section'     => $formData['section'],
                ':roll_number' => $formData['roll_number']
            ]);
            if ($checkStmt->fetch()) {
                $errors[] = "Roll Number '{$formData['roll_number']}' already exists in Class '{$formData['class']}', Section '{$formData['section']}'.";
            }
        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }

    // 3. Photo Upload Validation & Storage
    $photoFileName = null;
    if (isset($_FILES['student_photo']) && $_FILES['student_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['student_photo'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Photo upload failed with error code: ' . $file['error'];
        } else {
            // File size validation (Max: 2MB)
            if ($file['size'] > 2 * 1024 * 1024) {
                $errors[] = 'Student photo must be smaller than 2MB.';
            }

            // Extension validation
            $fileInfo = pathinfo($file['name']);
            $extension = strtolower($fileInfo['extension'] ?? '');
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

            // MIME type validation
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

            if (!in_array($extension, $allowedExtensions) || !in_array($mimeType, $allowedMimes)) {
                $errors[] = 'Invalid photo format. Only JPG, JPEG, PNG, and WEBP image files are allowed.';
            } else {
                // Ensure upload folder exists
                if (!is_dir(UPLOAD_DIR)) {
                    mkdir(UPLOAD_DIR, 0755, true);
                }

                // Generate a unique filename
                $photoFileName = 'student_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $extension;
                $targetFilePath = UPLOAD_DIR . $photoFileName;

                if (!move_uploaded_file($file['tmp_name'], $targetFilePath)) {
                    $errors[] = 'Failed to save the uploaded image to uploads/students/.';
                    $photoFileName = null;
                }
            }
        }
    }

    // 4. Secure Database Insertion via Prepared Statements
    if (empty($errors)) {
        try {
            $insertSql = "INSERT INTO students (
                student_name, father_name, gender, date_of_birth,
                class, section, roll_number, phone, address,
                admission_date, student_photo
            ) VALUES (
                :student_name, :father_name, :gender, :date_of_birth,
                :class, :section, :roll_number, :phone, :address,
                :admission_date, :student_photo
            )";

            $stmt = $pdo->prepare($insertSql);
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
            ]);

            // Set flash message and redirect to students/index.php
            set_flash('success', "Student <strong>" . e($formData['student_name']) . "</strong> was successfully added to <strong>" . e($formData['class']) . "</strong>!");
            header("Location: " . BASE_URL . "/students/index.php");
            exit;
        } catch (PDOException $e) {
            // Delete uploaded photo if DB query failed
            if ($photoFileName && file_exists(UPLOAD_DIR . $photoFileName)) {
                @unlink(UPLOAD_DIR . $photoFileName);
            }
            $errors[] = 'Database insertion failed: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-user-plus"></i>
            <span>Add New Student</span>
        </div>
        <a href="<?= BASE_URL; ?>/students/index.php" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back to Classes
        </a>
    </div>

    <!-- Error Messages Display -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert">
            <i class="fa-solid fa-circle-exclamation alert-icon"></i>
            <div class="alert-text">
                <strong>Please resolve the following issues:</strong>
                <ul style="margin-top: 6px; padding-left: 20px;">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= BASE_URL; ?>/students/add.php<?= $preSelectedClass !== '' ? '?class=' . urlencode($preSelectedClass) : ''; ?>" enctype="multipart/form-data" novalidate>
        <!-- Photo Upload Box -->
        <div style="margin-bottom: 28px;">
            <label class="form-label" style="font-size: 0.9rem;">
                <i class="fa-solid fa-camera" style="color: var(--primary); margin-right: 4px;"></i>
                Student Photo (Optional)
            </label>
            <div class="photo-upload-box">
                <input type="file" name="student_photo" id="student_photo" class="file-input" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                <div class="preview-container">
                    <img id="photoPreview" src="" alt="Student Photo Preview" class="preview-image" style="display: none;">
                    <div id="photoPlaceholder" class="avatar-placeholder" style="width: 80px; height: 80px; font-size: 1.8rem;">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                    </div>
                    <div>
                        <strong style="font-size: 0.95rem;">Click to browse or drag and drop photo here</strong>
                        <p class="form-hint">Accepted formats: JPG, JPEG, PNG, WEBP (Max file size: 2MB)</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 1: Personal Details -->
        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin-bottom: 18px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light);">
            <i class="fa-solid fa-id-card" style="color: var(--primary); margin-right: 6px;"></i> Personal Information
        </h3>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="student_name">Student Name <span class="required">*</span></label>
                <input type="text" name="student_name" id="student_name" class="form-control" placeholder="Enter student full name" value="<?= e($formData['student_name']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="father_name">Father Name <span class="required">*</span></label>
                <input type="text" name="father_name" id="father_name" class="form-control" placeholder="Enter father / guardian name" value="<?= e($formData['father_name']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="gender">Gender <span class="required">*</span></label>
                <select name="gender" id="gender" class="form-control" required>
                    <option value="Male" <?= ($formData['gender'] === 'Male') ? 'selected' : ''; ?>>Male</option>
                    <option value="Female" <?= ($formData['gender'] === 'Female') ? 'selected' : ''; ?>>Female</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="date_of_birth">Date of Birth <span class="required">*</span></label>
                <input type="date" name="date_of_birth" id="date_of_birth" class="form-control" value="<?= e($formData['date_of_birth']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="phone">Phone Number <span class="required">*</span></label>
                <input type="tel" name="phone" id="phone" class="form-control" placeholder="e.g. +92 300 1234567" value="<?= e($formData['phone']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="admission_date">Admission Date <span class="required">*</span></label>
                <input type="date" name="admission_date" id="admission_date" class="form-control" value="<?= e($formData['admission_date']); ?>" required>
            </div>

            <div class="form-group form-grid-full">
                <label class="form-label" for="address">Address <span class="required">*</span></label>
                <textarea name="address" id="address" class="form-control" rows="3" placeholder="Enter full residential address..." required><?= e($formData['address']); ?></textarea>
            </div>
        </div>

        <!-- Section 2: Academic Details -->
        <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--dark); margin: 30px 0 18px; padding-bottom: 8px; border-bottom: 1px solid var(--border-light);">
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
                        <option value="<?= $c; ?>" <?= ($formData['class'] === $c) ? 'selected' : ''; ?>><?= $c; ?></option>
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
                <input type="text" name="roll_number" id="roll_number" class="form-control" placeholder="e.g. 101" value="<?= e($formData['roll_number']); ?>" required>
                <p class="form-hint">Unique roll number for the chosen class and section.</p>
            </div>
        </div>

        <!-- Form Submission Buttons -->
        <div class="form-actions">
            <a href="<?= BASE_URL; ?>/students/index.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Classes
            </a>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk"></i> Save Student
            </button>
        </div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
