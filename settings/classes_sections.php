<?php
/**
 * School Management System - Settings Module: Class & Section Settings
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_admin();

$pageTitle = 'Class & Section Settings';
$activePage = 'settings_classes';

$errors = [];
$success = '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');

    // ---------------------------------------------------------
    // 1. ADD CLASS
    // ---------------------------------------------------------
    if ($action === 'add_class') {
        $className = trim($_POST['class_name'] ?? '');
        $orderInput = trim($_POST['numeric_order'] ?? '');

        if ($className === '') {
            $errors[] = 'Class Name is required.';
        } else {
            // Check for duplicate class name (case-insensitive)
            $dupStmt = $pdo->prepare("SELECT id FROM classes WHERE LOWER(class_name) = LOWER(:name) LIMIT 1");
            $dupStmt->execute([':name' => $className]);
            if ($dupStmt->fetch()) {
                $errors[] = "A class named '{$className}' already exists.";
            } else {
                if ($orderInput === '' || !is_numeric($orderInput)) {
                    preg_match('/\d+/', $className, $m);
                    $numericOrder = isset($m[0]) ? (int)$m[0] : 99;
                } else {
                    $numericOrder = (int)$orderInput;
                }

                $insStmt = $pdo->prepare("INSERT INTO classes (class_name, numeric_order) VALUES (:c, :ord)");
                $insStmt->execute([':c' => $className, ':ord' => $numericOrder]);
                set_flash('success', "Class '{$className}' added successfully.");
                header('Location: ' . BASE_URL . '/settings/classes_sections.php');
                exit;
            }
        }
    }

    // ---------------------------------------------------------
    // 2. EDIT CLASS
    // ---------------------------------------------------------
    elseif ($action === 'edit_class') {
        $classId   = (int)($_POST['class_id'] ?? 0);
        $className = trim($_POST['class_name'] ?? '');
        $order     = (int)($_POST['numeric_order'] ?? 0);

        if ($classId <= 0 || $className === '') {
            $errors[] = 'Valid Class ID and Class Name are required.';
        } else {
            // Check duplicate excluding self
            $dupStmt = $pdo->prepare("SELECT id FROM classes WHERE LOWER(class_name) = LOWER(:name) AND id != :id LIMIT 1");
            $dupStmt->execute([':name' => $className, ':id' => $classId]);
            if ($dupStmt->fetch()) {
                $errors[] = "Another class named '{$className}' already exists.";
            } else {
                // Fetch old name to update references in students table if requested
                $oldStmt = $pdo->prepare("SELECT class_name FROM classes WHERE id = :id LIMIT 1");
                $oldStmt->execute([':id' => $classId]);
                $oldClass = $oldStmt->fetch();

                if ($oldClass) {
                    $oldName = $oldClass['class_name'];
                    $upStmt = $pdo->prepare("UPDATE classes SET class_name = :c, numeric_order = :ord WHERE id = :id");
                    $upStmt->execute([':c' => $className, ':ord' => $order, ':id' => $classId]);

                    // Sync student records if class was renamed
                    if ($oldName !== $className) {
                        $syncStmt = $pdo->prepare("UPDATE students SET class = :new_c WHERE class = :old_c");
                        $syncStmt->execute([':new_c' => $className, ':old_c' => $oldName]);

                        $syncExams = $pdo->prepare("UPDATE exams SET class = :new_c WHERE class = :old_c");
                        $syncExams->execute([':new_c' => $className, ':old_c' => $oldName]);
                    }

                    set_flash('success', "Class '{$className}' updated successfully.");
                    header('Location: ' . BASE_URL . '/settings/classes_sections.php');
                    exit;
                }
            }
        }
    }

    // ---------------------------------------------------------
    // 3. DELETE CLASS
    // ---------------------------------------------------------
    elseif ($action === 'delete_class') {
        $classId = (int)($_POST['class_id'] ?? 0);
        $clsStmt = $pdo->prepare("SELECT class_name FROM classes WHERE id = :id LIMIT 1");
        $clsStmt->execute([':id' => $classId]);
        $classRecord = $clsStmt->fetch();

        if ($classRecord) {
            $className = $classRecord['class_name'];

            // Check if any students are enrolled in this class
            $stCountStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE class = :c");
            $stCountStmt->execute([':c' => $className]);
            $studentCount = (int)$stCountStmt->fetchColumn();

            if ($studentCount > 0) {
                $errors[] = "Cannot delete class '{$className}': {$studentCount} student(s) are currently enrolled. Deletion is blocked to preserve student records and enrollment history.";
            } else {
                $delStmt = $pdo->prepare("DELETE FROM classes WHERE id = :id");
                $delStmt->execute([':id' => $classId]);
                set_flash('success', "Class '{$className}' has been deleted successfully.");
                header('Location: ' . BASE_URL . '/settings/classes_sections.php');
                exit;
            }
        }
    }

    // ---------------------------------------------------------
    // 4. ADD SECTION
    // ---------------------------------------------------------
    elseif ($action === 'add_section') {
        $sectionName = trim($_POST['section_name'] ?? '');

        if ($sectionName === '') {
            $errors[] = 'Section Name is required.';
        } else {
            $dupStmt = $pdo->prepare("SELECT id FROM sections WHERE LOWER(section_name) = LOWER(:s) LIMIT 1");
            $dupStmt->execute([':s' => $sectionName]);
            if ($dupStmt->fetch()) {
                $errors[] = "A section named '{$sectionName}' already exists.";
            } else {
                $insSec = $pdo->prepare("INSERT INTO sections (section_name) VALUES (:s)");
                $insSec->execute([':s' => $sectionName]);
                set_flash('success', "Section '{$sectionName}' added successfully.");
                header('Location: ' . BASE_URL . '/settings/classes_sections.php');
                exit;
            }
        }
    }

    // ---------------------------------------------------------
    // 5. EDIT SECTION
    // ---------------------------------------------------------
    elseif ($action === 'edit_section') {
        $sectionId   = (int)($_POST['section_id'] ?? 0);
        $sectionName = trim($_POST['section_name'] ?? '');

        if ($sectionId <= 0 || $sectionName === '') {
            $errors[] = 'Valid Section ID and Name are required.';
        } else {
            $dupStmt = $pdo->prepare("SELECT id FROM sections WHERE LOWER(section_name) = LOWER(:s) AND id != :id LIMIT 1");
            $dupStmt->execute([':s' => $sectionName, ':id' => $sectionId]);
            if ($dupStmt->fetch()) {
                $errors[] = "Another section named '{$sectionName}' already exists.";
            } else {
                $oldSecStmt = $pdo->prepare("SELECT section_name FROM sections WHERE id = :id LIMIT 1");
                $oldSecStmt->execute([':id' => $sectionId]);
                $oldSec = $oldSecStmt->fetch();

                if ($oldSec) {
                    $oldName = $oldSec['section_name'];
                    $upSec = $pdo->prepare("UPDATE sections SET section_name = :s WHERE id = :id");
                    $upSec->execute([':s' => $sectionName, ':id' => $sectionId]);

                    if ($oldName !== $sectionName) {
                        $syncSt = $pdo->prepare("UPDATE students SET section = :new_s WHERE section = :old_s");
                        $syncSt->execute([':new_s' => $sectionName, ':old_s' => $oldName]);
                    }

                    set_flash('success', "Section '{$sectionName}' updated successfully.");
                    header('Location: ' . BASE_URL . '/settings/classes_sections.php');
                    exit;
                }
            }
        }
    }

    // ---------------------------------------------------------
    // 6. DELETE SECTION
    // ---------------------------------------------------------
    elseif ($action === 'delete_section') {
        $sectionId = (int)($_POST['section_id'] ?? 0);
        $secStmt = $pdo->prepare("SELECT section_name FROM sections WHERE id = :id LIMIT 1");
        $secStmt->execute([':id' => $sectionId]);
        $secRecord = $secStmt->fetch();

        if ($secRecord) {
            $secName = $secRecord['section_name'];

            // Check if any students are enrolled in this section
            $stCountStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE section = :s");
            $stCountStmt->execute([':s' => $secName]);
            $studentCount = (int)$stCountStmt->fetchColumn();

            if ($studentCount > 0) {
                $errors[] = "Cannot delete section '{$secName}': {$studentCount} student(s) are currently assigned. Deletion is blocked to preserve student records.";
            } else {
                $delStmt = $pdo->prepare("DELETE FROM sections WHERE id = :id");
                $delStmt->execute([':id' => $sectionId]);
                set_flash('success', "Section '{$secName}' has been deleted successfully.");
                header('Location: ' . BASE_URL . '/settings/classes_sections.php');
                exit;
            }
        }
    }
}

// Fetch all classes with student counts
$classes = $pdo->query("SELECT * FROM classes ORDER BY numeric_order ASC, class_name ASC")->fetchAll();
$studentClassCounts = $pdo->query("SELECT class, COUNT(*) as cnt FROM students GROUP BY class")->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch all sections with student counts
$sections = $pdo->query("SELECT * FROM sections ORDER BY section_name ASC")->fetchAll();
$studentSecCounts = $pdo->query("SELECT section, COUNT(*) as cnt FROM students GROUP BY section")->fetchAll(PDO::FETCH_KEY_PAIR);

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

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 24px;">
    <!-- ========================================================= -->
    <!-- LEFT COLUMN: CLASSES MANAGEMENT -->
    <!-- ========================================================= -->
    <div>
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div class="card-title">
                    <i class="fa-solid fa-chalkboard"></i> Manage Classes
                </div>
                <span class="badge badge-info"><?= count($classes); ?> Classes</span>
            </div>

            <!-- Add New Class Form -->
            <form method="POST" action="<?= BASE_URL; ?>/settings/classes_sections.php" style="padding: 18px 20px; background: #f8fafc; border-bottom: 1px solid var(--border-color);">
                <input type="hidden" name="action" value="add_class">
                <div style="font-weight: 700; font-size: 0.88rem; margin-bottom: 10px; color: var(--primary);">
                    <i class="fa-solid fa-plus-circle"></i> Add New Class
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <div style="flex: 2; min-width: 140px;">
                        <input type="text" name="class_name" class="form-control form-control-sm" placeholder="Class Name (e.g. Class 13, Nursery)" required>
                    </div>
                    <div style="flex: 1; min-width: 90px;">
                        <input type="number" name="numeric_order" class="form-control form-control-sm" placeholder="Order (e.g. 13)">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="fa-solid fa-plus"></i> Add Class
                        </button>
                    </div>
                </div>
            </form>

            <!-- Classes Table -->
            <div class="table-responsive">
                <table class="data-table" style="margin: 0;">
                    <thead>
                        <tr>
                            <th style="width: 10%;">#</th>
                            <th style="width: 40%;">Class Name</th>
                            <th style="width: 25%;">Enrolled</th>
                            <th style="width: 25%; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($classes)): ?>
                            <tr>
                                <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 20px;">No classes configured.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($classes as $idx => $cls): ?>
                                <?php $enrolled = (int)($studentClassCounts[$cls['class_name']] ?? 0); ?>
                                <tr>
                                    <td><?= $idx + 1; ?></td>
                                    <td>
                                        <strong><?= e($cls['class_name']); ?></strong>
                                        <span style="font-size: 0.75rem; color: var(--text-muted); display: block;">Sort Order: <?= (int)$cls['numeric_order']; ?></span>
                                    </td>
                                    <td>
                                        <?php if ($enrolled > 0): ?>
                                            <span class="badge badge-success"><i class="fa-solid fa-user-graduate"></i> <?= $enrolled; ?> Students</span>
                                        <?php else: ?>
                                            <span class="badge" style="background: #e2e8f0; color: #64748b;">0 Students</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="action-buttons" style="justify-content: flex-end; gap: 6px;">
                                            <button type="button" class="btn btn-sm btn-outline-primary" title="Edit Class" 
                                                    onclick="openEditClassModal(<?= (int)$cls['id']; ?>, '<?= e(addslashes($cls['class_name'])); ?>', <?= (int)$cls['numeric_order']; ?>)">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>
                                            <?php if ($enrolled > 0): ?>
                                                <button type="button" class="btn btn-sm btn-outline-danger" title="Cannot delete: <?= $enrolled; ?> students enrolled" disabled style="opacity: 0.45; cursor: not-allowed;">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            <?php else: ?>
                                                <form method="POST" action="<?= BASE_URL; ?>/settings/classes_sections.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete class \'<?= e(addslashes($cls['class_name'])); ?>\'?');">
                                                    <input type="hidden" name="action" value="delete_class">
                                                    <input type="hidden" name="class_id" value="<?= (int)$cls['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Class">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- RIGHT COLUMN: SECTIONS MANAGEMENT -->
    <!-- ========================================================= -->
    <div>
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div class="card-title">
                    <i class="fa-solid fa-layer-group"></i> Manage Sections
                </div>
                <span class="badge badge-info"><?= count($sections); ?> Sections</span>
            </div>

            <!-- Add New Section Form -->
            <form method="POST" action="<?= BASE_URL; ?>/settings/classes_sections.php" style="padding: 18px 20px; background: #f8fafc; border-bottom: 1px solid var(--border-color);">
                <input type="hidden" name="action" value="add_section">
                <div style="font-weight: 700; font-size: 0.88rem; margin-bottom: 10px; color: var(--primary);">
                    <i class="fa-solid fa-plus-circle"></i> Add New Section
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <div style="flex: 1; min-width: 150px;">
                        <input type="text" name="section_name" class="form-control form-control-sm" placeholder="Section Name (e.g. E, Blue, Tulip)" required>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="fa-solid fa-plus"></i> Add Section
                        </button>
                    </div>
                </div>
            </form>

            <!-- Sections Table -->
            <div class="table-responsive">
                <table class="data-table" style="margin: 0;">
                    <thead>
                        <tr>
                            <th style="width: 10%;">#</th>
                            <th style="width: 45%;">Section Name</th>
                            <th style="width: 25%;">Assigned</th>
                            <th style="width: 20%; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sections)): ?>
                            <tr>
                                <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 20px;">No sections configured.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($sections as $idx => $sec): ?>
                                <?php $assigned = (int)($studentSecCounts[$sec['section_name']] ?? 0); ?>
                                <tr>
                                    <td><?= $idx + 1; ?></td>
                                    <td>
                                        <strong>Section <?= e($sec['section_name']); ?></strong>
                                    </td>
                                    <td>
                                        <?php if ($assigned > 0): ?>
                                            <span class="badge badge-success"><i class="fa-solid fa-users"></i> <?= $assigned; ?> Students</span>
                                        <?php else: ?>
                                            <span class="badge" style="background: #e2e8f0; color: #64748b;">0 Students</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="action-buttons" style="justify-content: flex-end; gap: 6px;">
                                            <button type="button" class="btn btn-sm btn-outline-primary" title="Edit Section" 
                                                    onclick="openEditSectionModal(<?= (int)$sec['id']; ?>, '<?= e(addslashes($sec['section_name'])); ?>')">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>
                                            <?php if ($assigned > 0): ?>
                                                <button type="button" class="btn btn-sm btn-outline-danger" title="Cannot delete: <?= $assigned; ?> students assigned" disabled style="opacity: 0.45; cursor: not-allowed;">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            <?php else: ?>
                                                <form method="POST" action="<?= BASE_URL; ?>/settings/classes_sections.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete section \'<?= e(addslashes($sec['section_name'])); ?>\'?');">
                                                    <input type="hidden" name="action" value="delete_section">
                                                    <input type="hidden" name="section_id" value="<?= (int)$sec['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Section">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================= -->
<!-- EDIT CLASS MODAL -->
<!-- ========================================================= -->
<div class="modal-overlay" id="editClassModal" style="display: none;">
    <div class="modal-box" style="text-align: left; max-width: 440px;">
        <h3 class="modal-title" style="margin-bottom: 16px;">
            <i class="fa-solid fa-pen-to-square" style="color: var(--primary);"></i> Edit Class
        </h3>
        <form method="POST" action="<?= BASE_URL; ?>/settings/classes_sections.php">
            <input type="hidden" name="action" value="edit_class">
            <input type="hidden" name="class_id" id="editClassId" value="">
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" for="editClassName">Class Name <span class="required">*</span></label>
                <input type="text" name="class_name" id="editClassName" class="form-control" required>
            </div>
            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label" for="editClassOrder">Numeric Sort Order</label>
                <input type="number" name="numeric_order" id="editClassOrder" class="form-control">
            </div>
            <div class="modal-actions" style="justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeEditClassModal()">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================= -->
<!-- EDIT SECTION MODAL -->
<!-- ========================================================= -->
<div class="modal-overlay" id="editSectionModal" style="display: none;">
    <div class="modal-box" style="text-align: left; max-width: 440px;">
        <h3 class="modal-title" style="margin-bottom: 16px;">
            <i class="fa-solid fa-pen-to-square" style="color: var(--primary);"></i> Edit Section
        </h3>
        <form method="POST" action="<?= BASE_URL; ?>/settings/classes_sections.php">
            <input type="hidden" name="action" value="edit_section">
            <input type="hidden" name="section_id" id="editSectionId" value="">
            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label" for="editSectionName">Section Name <span class="required">*</span></label>
                <input type="text" name="section_name" id="editSectionName" class="form-control" required>
            </div>
            <div class="modal-actions" style="justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeEditSectionModal()">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditClassModal(id, name, order) {
    document.getElementById('editClassId').value = id;
    document.getElementById('editClassName').value = name;
    document.getElementById('editClassOrder').value = order;
    document.getElementById('editClassModal').style.display = 'flex';
}
function closeEditClassModal() {
    document.getElementById('editClassModal').style.display = 'none';
}
function openEditSectionModal(id, name) {
    document.getElementById('editSectionId').value = id;
    document.getElementById('editSectionName').value = name;
    document.getElementById('editSectionModal').style.display = 'flex';
}
function closeEditSectionModal() {
    document.getElementById('editSectionModal').style.display = 'none';
}

window.addEventListener('click', function(e) {
    const clsM = document.getElementById('editClassModal');
    const secM = document.getElementById('editSectionModal');
    if (e.target === clsM) closeEditClassModal();
    if (e.target === secM) closeEditSectionModal();
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
