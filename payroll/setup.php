<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Teacher Salary Setup';
$activePage = 'payroll_setup';

// Handle Delete Setup Action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $delId = (int)$_GET['id'];
    try {
        $delStmt = $pdo->prepare("DELETE FROM teacher_salary_setup WHERE id = ?");
        $delStmt->execute([$delId]);
        set_flash('success', 'Custom salary setup removed successfully. Teacher will use profile base salary.');
        header('Location: ' . BASE_URL . '/payroll/setup.php');
        exit;
    } catch (PDOException $e) {
        set_flash('danger', 'Failed to remove setup: ' . $e->getMessage());
        header('Location: ' . BASE_URL . '/payroll/setup.php');
        exit;
    }
}

// Load all teachers (active first, then inactive)
$allTeachers = $pdo->query("SELECT id, teacher_name, subject, salary, status FROM teachers ORDER BY status ASC, teacher_name ASC")->fetchAll();

// Load all existing setups keyed by teacher_id
$setupRows = $pdo->query("
    SELECT ss.*, t.teacher_name, t.subject, t.status AS teacher_status, t.salary AS profile_salary
    FROM teacher_salary_setup ss
    JOIN teachers t ON ss.teacher_id = t.id
    ORDER BY t.teacher_name ASC
")->fetchAll();

$setupMap = [];
foreach ($setupRows as $s) {
    $setupMap[$s['teacher_id']] = $s;
}

$errors    = [];
$editSetup = null;

// Determine mode: edit or pre-select teacher
$editTeacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
if ($editTeacherId > 0) {
    if (isset($setupMap[$editTeacherId])) {
        $editSetup = $setupMap[$editTeacherId];
    } else {
        foreach ($allTeachers as $t) {
            if ($t['id'] == $editTeacherId) {
                $editSetup = [
                    'teacher_id'      => $t['id'],
                    'basic_salary'    => (float)$t['salary'],
                    'allowances'      => 0.00,
                    'bonuses'         => 0.00,
                    'deductions'      => 0.00,
                    'advances'        => 0.00,
                    'net_salary'      => (float)$t['salary'],
                    'allowance_notes' => '',
                    'deduction_notes' => ''
                ];
                break;
            }
        }
    }
}

// Handle Auto-Initialize for all teachers
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['init_all'])) {
    try {
        $pdo->beginTransaction();
        $insStmt = $pdo->prepare("
            INSERT IGNORE INTO teacher_salary_setup
                (teacher_id, basic_salary, allowances, bonuses, deductions, advances, net_salary)
            VALUES (?, ?, 0.00, 0.00, 0.00, 0.00, ?)
        ");
        $initialized = 0;
        foreach ($allTeachers as $t) {
            if ($t['status'] === 'Active' && !isset($setupMap[$t['id']])) {
                $base = (float)$t['salary'];
                $insStmt->execute([$t['id'], $base, $base]);
                if ($insStmt->rowCount() > 0) {
                    $initialized++;
                }
            }
        }
        $pdo->commit();
        set_flash('success', "Initialized salary setup for {$initialized} active teacher(s) with their default profile salaries.");
        header('Location: ' . BASE_URL . '/payroll/setup.php');
        exit;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $errors[] = 'Initialization failed: ' . $e->getMessage();
    }
}

// Handle Setup Form POST
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !isset($_POST['init_all'])) {
    $teacherId      = (int)($_POST['teacher_id'] ?? 0);
    $basicSalary    = (float)($_POST['basic_salary'] ?? 0);
    $allowances     = (float)($_POST['allowances'] ?? 0);
    $bonuses        = (float)($_POST['bonuses'] ?? 0);
    $deductions     = (float)($_POST['deductions'] ?? 0);
    $advances       = (float)($_POST['advances'] ?? 0);
    $allowanceNotes = trim($_POST['allowance_notes'] ?? '');
    $deductionNotes = trim($_POST['deduction_notes'] ?? '');

    if ($teacherId <= 0)   $errors[] = 'Please select a teacher from the list.';
    if ($basicSalary <= 0) $errors[] = 'Basic salary must be greater than zero.';
    if ($allowances < 0)   $errors[] = 'Allowances cannot be negative.';
    if ($bonuses < 0)      $errors[] = 'Bonuses cannot be negative.';
    if ($deductions < 0)   $errors[] = 'Deductions cannot be negative.';
    if ($advances < 0)     $errors[] = 'Advances cannot be negative.';

    if (empty($errors)) {
        // Formula: Net Salary = Basic Salary + Allowances + Bonuses - Deductions - Advances
        $netSalary = max(0, $basicSalary + $allowances + $bonuses - $deductions - $advances);

        try {
            $existing = $pdo->prepare("SELECT id FROM teacher_salary_setup WHERE teacher_id = ?");
            $existing->execute([$teacherId]);
            $existRow = $existing->fetch();

            if ($existRow) {
                $stmt = $pdo->prepare("
                    UPDATE teacher_salary_setup SET
                        basic_salary    = ?,
                        allowances      = ?,
                        bonuses         = ?,
                        deductions      = ?,
                        advances        = ?,
                        net_salary      = ?,
                        allowance_notes = ?,
                        deduction_notes = ?,
                        updated_at      = CURRENT_TIMESTAMP
                    WHERE teacher_id    = ?
                ");
                $stmt->execute([
                    $basicSalary, $allowances, $bonuses, $deductions, $advances,
                    $netSalary, $allowanceNotes, $deductionNotes, $teacherId
                ]);
                set_flash('success', 'Salary setup updated successfully. Net Salary: Rs. ' . number_format($netSalary));
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO teacher_salary_setup
                        (teacher_id, basic_salary, allowances, bonuses, deductions, advances, net_salary, allowance_notes, deduction_notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $teacherId, $basicSalary, $allowances, $bonuses, $deductions, $advances,
                    $netSalary, $allowanceNotes, $deductionNotes
                ]);
                set_flash('success', 'Salary setup configured successfully. Net Salary: Rs. ' . number_format($netSalary));
            }
            header('Location: ' . BASE_URL . '/payroll/setup.php');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="card" style="margin-bottom:24px;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;">
        <div>
            <h2 style="font-size:1.35rem;font-weight:800;color:var(--dark);margin:0;">
                <i class="fa-solid fa-sliders" style="color:var(--primary);margin-right:8px;"></i>
                Teacher Salary Setup
            </h2>
            <p style="margin:4px 0 0;color:var(--text-muted);font-size:.88rem;">
                Configure basic monthly salary, recurring allowances, bonuses, deductions and advances for each teacher.
            </p>
        </div>
        <div class="action-buttons">
            <form method="POST" action="<?= BASE_URL ?>/payroll/setup.php" onsubmit="return confirm('Initialize default setup for all active teachers from their profile base salary?');" style="display:inline;">
                <button type="submit" name="init_all" value="1" class="btn btn-secondary" title="Populate setup using base salary for all unconfigured teachers">
                    <i class="fa-solid fa-wand-magic-sparkles"></i> Auto-Sync All Teachers
                </button>
            </form>
            <a href="<?= BASE_URL ?>/payroll/generate.php" class="btn btn-primary">
                <i class="fa-solid fa-file-invoice-dollar"></i> Generate Salary
            </a>
        </div>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger alert-dismissible" role="alert">
        <i class="fa-solid fa-circle-exclamation alert-icon"></i>
        <div class="alert-text">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="alert-close" onclick="this.parentElement.remove();">&times;</button>
    </div>
<?php endif; ?>

<!-- Setup Form Card -->
<div class="card" style="margin-bottom:28px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-pen-ruler"></i>
            <span><?= $editSetup ? 'Edit Salary Setup' : 'Configure Teacher Salary' ?></span>
        </div>
        <?php if ($editSetup): ?>
            <a href="<?= BASE_URL ?>/payroll/setup.php" class="btn btn-sm btn-secondary">
                <i class="fa-solid fa-plus"></i> New Setup
            </a>
        <?php endif; ?>
    </div>
    <div style="padding:24px;">
        <form method="POST" action="<?= BASE_URL ?>/payroll/setup.php" id="salarySetupForm">

            <!-- Teacher Select -->
            <div style="margin-bottom:22px;">
                <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                    Select Teacher <span style="color:var(--danger);">*</span>
                </label>
                <select name="teacher_id" id="teacherSelect" class="form-control" required onchange="loadTeacherSetup(this.value)">
                    <option value="">— Select an existing Teacher from Database —</option>
                    <?php foreach ($allTeachers as $t): ?>
                        <?php
                        $hasCustom = isset($setupMap[$t['id']]);
                        $basicVal = $hasCustom ? $setupMap[$t['id']]['basic_salary'] : $t['salary'];
                        $allowVal = $setupMap[$t['id']]['allowances'] ?? 0;
                        $bonusVal = $setupMap[$t['id']]['bonuses'] ?? 0;
                        $deductVal = $setupMap[$t['id']]['deductions'] ?? 0;
                        $advVal   = $setupMap[$t['id']]['advances'] ?? 0;
                        $allowNotes = $setupMap[$t['id']]['allowance_notes'] ?? '';
                        $deductNotes = $setupMap[$t['id']]['deduction_notes'] ?? '';
                        $selected = ($editSetup && $editSetup['teacher_id'] == $t['id']) ? 'selected' : '';
                        ?>
                        <option value="<?= (int)$t['id'] ?>"
                            data-basic="<?= (float)$basicVal ?>"
                            data-allowances="<?= (float)$allowVal ?>"
                            data-bonuses="<?= (float)$bonusVal ?>"
                            data-deductions="<?= (float)$deductVal ?>"
                            data-advances="<?= (float)$advVal ?>"
                            data-allowance-notes="<?= e($allowNotes) ?>"
                            data-deduction-notes="<?= e($deductNotes) ?>"
                            <?= $selected ?>>
                            <?= e($t['teacher_name']) ?> — <?= e($t['subject']) ?>
                            (Profile Salary: Rs. <?= number_format($t['salary']) ?>)
                            <?= $hasCustom ? ' [Configured ✓]' : '' ?>
                            <?= $t['status'] === 'Inactive' ? ' (Inactive)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size:.78rem;color:var(--text-muted);margin-top:4px;">
                    Selecting a teacher will automatically pre-load their basic salary from their teacher profile or existing setup.
                </div>
            </div>

            <!-- Salary Fields Grid -->
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;margin-bottom:22px;">
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Basic Monthly Salary (Rs.) <span style="color:var(--danger);">*</span>
                    </label>
                    <input type="number" name="basic_salary" id="basicSalary" class="form-control"
                           min="0" step="1" placeholder="e.g. 50000" required
                           value="<?= $editSetup ? (float)$editSetup['basic_salary'] : '' ?>"
                           oninput="calcNet()">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Allowances (Rs.)
                    </label>
                    <input type="number" name="allowances" id="allowances" class="form-control"
                           min="0" step="1" placeholder="e.g. 5000"
                           value="<?= $editSetup ? (float)$editSetup['allowances'] : 0 ?>"
                           oninput="calcNet()">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Bonuses (Rs.)
                    </label>
                    <input type="number" name="bonuses" id="bonuses" class="form-control"
                           min="0" step="1" placeholder="e.g. 2000"
                           value="<?= $editSetup ? (float)$editSetup['bonuses'] : 0 ?>"
                           oninput="calcNet()">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Deductions (Rs.)
                    </label>
                    <input type="number" name="deductions" id="deductions" class="form-control"
                           min="0" step="1" placeholder="e.g. 1500"
                           value="<?= $editSetup ? (float)$editSetup['deductions'] : 0 ?>"
                           oninput="calcNet()">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Advances (Rs.)
                    </label>
                    <input type="number" name="advances" id="advances" class="form-control"
                           min="0" step="1" placeholder="e.g. 0"
                           value="<?= $editSetup ? (float)$editSetup['advances'] : 0 ?>"
                           oninput="calcNet()">
                </div>

                <!-- Auto Calculated Net Salary Box -->
                <div style="display:flex;flex-direction:column;justify-content:flex-end;">
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Calculated Net Salary (Auto)
                    </label>
                    <div id="netDisplay" style="background:var(--success);color:#fff;padding:10px 16px;border-radius:8px;font-size:1.18rem;font-weight:800;text-align:center;">
                        Rs. 0
                    </div>
                </div>
            </div>

            <!-- Notes Row -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px;">
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Allowance & Bonus Description
                    </label>
                    <textarea name="allowance_notes" id="allowanceNotes" class="form-control" rows="2"
                              placeholder="e.g. Medical Allowance, Transport Allowance, Extra Classes Bonus"><?= e($editSetup['allowance_notes'] ?? '') ?></textarea>
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Deduction & Advance Description
                    </label>
                    <textarea name="deduction_notes" id="deductionNotes" class="form-control" rows="2"
                              placeholder="e.g. Loan Recovery, Absenteeism Penalty, Security"><?= e($editSetup['deduction_notes'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="action-buttons">
                <button type="submit" class="btn btn-primary" style="padding:10px 28px;font-size:1rem;">
                    <i class="fa-solid fa-floppy-disk"></i> Save Salary Setup
                </button>
                <a href="<?= BASE_URL ?>/payroll/setup.php" class="btn btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i> Clear
                </a>
            </div>
        </form>
    </div>
</div>

<!-- All Setups Table Card -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-table"></i>
            <span>Configured Teacher Salary Setups</span>
        </div>
        <span class="badge badge-primary" style="font-size:.82rem;padding:5px 12px;">
            <?= count($setupRows) ?> Configured
        </span>
    </div>

    <?php if (empty($setupRows)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fa-solid fa-file-circle-plus"></i></div>
            <h4 class="empty-state-title">No Teacher Salary Configurations Yet</h4>
            <p class="empty-state-text">
                Use the form above to configure a teacher's salary structure, or click <strong>Auto-Sync All Teachers</strong> above to initialize with default salaries.
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Teacher Name</th>
                        <th style="text-align:right;">Basic Salary</th>
                        <th style="text-align:right;">Allowances</th>
                        <th style="text-align:right;">Bonuses</th>
                        <th style="text-align:right;">Deductions</th>
                        <th style="text-align:right;">Advances</th>
                        <th style="text-align:right;">Net Salary</th>
                        <th style="text-align:center;">Last Updated</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($setupRows as $s): ?>
                        <tr>
                            <td>
                                <div style="font-weight:700;color:var(--dark);"><?= e($s['teacher_name']) ?></div>
                                <div style="font-size:.75rem;color:var(--text-muted);"><?= e($s['subject']) ?></div>
                            </td>
                            <td style="text-align:right;font-weight:600;">Rs. <?= number_format($s['basic_salary']) ?></td>
                            <td style="text-align:right;color:var(--success);">+ Rs. <?= number_format($s['allowances']) ?></td>
                            <td style="text-align:right;color:var(--success);">+ Rs. <?= number_format($s['bonuses']) ?></td>
                            <td style="text-align:right;color:var(--danger);">- Rs. <?= number_format($s['deductions']) ?></td>
                            <td style="text-align:right;color:var(--danger);">- Rs. <?= number_format($s['advances']) ?></td>
                            <td style="text-align:right;font-weight:800;color:var(--primary);font-size:1.02rem;">
                                Rs. <?= number_format($s['net_salary']) ?>
                            </td>
                            <td style="text-align:center;font-size:.82rem;white-space:nowrap;">
                                <?= date('d M Y', strtotime($s['updated_at'])) ?>
                            </td>
                            <td style="text-align:right;">
                                <div class="action-buttons" style="justify-content:flex-end;gap:5px;">
                                    <a href="<?= BASE_URL ?>/payroll/setup.php?teacher_id=<?= (int)$s['teacher_id'] ?>"
                                       class="btn btn-sm btn-warning" title="Edit this teacher setup">
                                        <i class="fa-solid fa-pen-to-square"></i> Edit
                                    </a>
                                    <a href="<?= BASE_URL ?>/payroll/setup.php?action=delete&id=<?= (int)$s['id'] ?>"
                                       class="btn btn-sm btn-danger" onclick="return confirm('Remove custom salary setup for <?= addslashes($s['teacher_name']) ?>?\n\nThe teacher will revert to base profile salary.');" title="Delete setup">
                                        <i class="fa-solid fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
function calcNet() {
    const basic      = parseFloat(document.getElementById('basicSalary').value) || 0;
    const allowances = parseFloat(document.getElementById('allowances').value)  || 0;
    const bonuses    = parseFloat(document.getElementById('bonuses').value)      || 0;
    const deductions = parseFloat(document.getElementById('deductions').value)  || 0;
    const advances   = parseFloat(document.getElementById('advances').value)    || 0;
    const net        = Math.max(0, basic + allowances + bonuses - deductions - advances);
    document.getElementById('netDisplay').textContent = 'Rs. ' + net.toLocaleString('en-PK');
}

function loadTeacherSetup(teacherId) {
    const sel = document.getElementById('teacherSelect');
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !teacherId) return;

    document.getElementById('basicSalary').value     = opt.dataset.basic || '';
    document.getElementById('allowances').value      = opt.dataset.allowances || 0;
    document.getElementById('bonuses').value         = opt.dataset.bonuses || 0;
    document.getElementById('deductions').value      = opt.dataset.deductions || 0;
    document.getElementById('advances').value        = opt.dataset.advances || 0;
    document.getElementById('allowanceNotes').value  = opt.dataset.allowanceNotes || '';
    document.getElementById('deductionNotes').value  = opt.dataset.deductionNotes || '';
    calcNet();
}

document.addEventListener('DOMContentLoaded', calcNet);
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
