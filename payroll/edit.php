<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Edit Salary Record';
$activePage = 'payroll_records';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    set_flash('danger', 'Invalid salary record specified.');
    header('Location: ' . BASE_URL . '/payroll/records.php');
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT ts.*, t.teacher_name, t.subject, t.phone, t.email
        FROM teacher_salaries ts
        JOIN teachers t ON ts.teacher_id = t.id
        WHERE ts.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $salary = $stmt->fetch();

    if (!$salary) {
        set_flash('danger', 'Salary record not found.');
        header('Location: ' . BASE_URL . '/payroll/records.php');
        exit;
    }
} catch (PDOException $e) {
    set_flash('danger', 'Database error: ' . $e->getMessage());
    header('Location: ' . BASE_URL . '/payroll/records.php');
    exit;
}

$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $basicSalary = (float)($_POST['basic_salary'] ?? 0);
    $allowances  = (float)($_POST['allowances'] ?? 0);
    $bonuses     = (float)($_POST['bonuses'] ?? 0);
    $deductions  = (float)($_POST['deductions'] ?? 0);
    $advances    = (float)($_POST['advances'] ?? 0);
    $remarks     = trim($_POST['remarks'] ?? '');

    if ($basicSalary <= 0) $errors[] = 'Basic salary must be greater than zero.';
    if ($allowances < 0)   $errors[] = 'Allowances cannot be negative.';
    if ($bonuses < 0)      $errors[] = 'Bonuses cannot be negative.';
    if ($deductions < 0)   $errors[] = 'Deductions cannot be negative.';
    if ($advances < 0)     $errors[] = 'Advances cannot be negative.';

    $newNet = $basicSalary + $allowances + $bonuses - $deductions - $advances;
    if ($newNet < 0) $newNet = 0;

    $currentPaid = (float)$salary['paid_amount'];
    if ($newNet < $currentPaid) {
        $errors[] = 'Net salary (Rs. ' . number_format($newNet) . ') cannot be less than the already paid amount (Rs. ' . number_format($currentPaid) . ').';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $newRemaining = $newNet - $currentPaid;
            if ($newRemaining <= 0 && $currentPaid > 0) {
                $newStatus = 'Paid';
                $newRemaining = 0;
            } elseif ($currentPaid > 0) {
                $newStatus = 'Partial';
            } else {
                $newStatus = 'Unpaid';
            }

            $adminInfo = get_logged_in_admin();
            $adminName = $adminInfo['name'] ?? 'Admin';

            $updStmt = $pdo->prepare("
                UPDATE teacher_salaries SET
                    basic_salary = ?,
                    allowances = ?,
                    bonuses = ?,
                    deductions = ?,
                    advances = ?,
                    net_salary = ?,
                    remaining_amount = ?,
                    payment_status = ?,
                    remarks = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $updStmt->execute([
                $basicSalary,
                $allowances,
                $bonuses,
                $deductions,
                $advances,
                $newNet,
                $newRemaining,
                $newStatus,
                $remarks,
                $id
            ]);

            $pdo->commit();

            set_flash('success', 'Salary record for ' . $salary['teacher_name'] . ' (' . date('F Y', strtotime($salary['salary_month'] . '-01')) . ') updated successfully. New Net Salary: Rs. ' . number_format($newNet));
            header('Location: ' . BASE_URL . '/payroll/records.php');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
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
                <i class="fa-solid fa-pen-to-square" style="color:var(--primary);margin-right:8px;"></i>
                Edit Salary Record
            </h2>
            <p style="margin:4px 0 0;color:var(--text-muted);font-size:.88rem;">
                Authorized editing of generated monthly salary details.
            </p>
        </div>
        <div>
            <a href="<?= BASE_URL ?>/payroll/records.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Records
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

<!-- Teacher & Salary Information Banner -->
<div class="card" style="margin-bottom:24px;">
    <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;background:var(--light,#f8f9fa);border-radius:8px;">
        <div>
            <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Teacher</div>
            <div style="font-weight:800;font-size:1.05rem;color:var(--dark);"><?= e($salary['teacher_name']) ?></div>
            <div style="font-size:.82rem;color:var(--text-muted);"><?= e($salary['subject']) ?></div>
        </div>
        <div>
            <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Salary Month</div>
            <div style="font-weight:800;font-size:1.05rem;color:var(--primary);"><?= date('F Y', strtotime($salary['salary_month'] . '-01')) ?></div>
            <div style="font-size:.82rem;color:var(--text-muted);"><?= e($salary['salary_month']) ?></div>
        </div>
        <div>
            <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Payment Status</div>
            <?php
            $bc = $salary['payment_status'] === 'Paid' ? 'badge-success' :
                 ($salary['payment_status'] === 'Partial' ? 'badge-warning' : 'badge-secondary');
            ?>
            <div style="margin-top:4px;"><span class="badge <?= $bc ?>"><?= e($salary['payment_status']) ?></span></div>
        </div>
        <div>
            <div style="font-size:.75rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;">Paid So Far</div>
            <div style="font-weight:800;font-size:1.05rem;color:var(--success);">Rs. <?= number_format($salary['paid_amount']) ?></div>
            <div style="font-size:.82rem;color:var(--danger);">Remaining: Rs. <?= number_format($salary['remaining_amount']) ?></div>
        </div>
    </div>
</div>

<!-- Edit Form -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-sliders"></i>
            <span>Modify Salary Amounts</span>
        </div>
    </div>
    <div style="padding:24px;">
        <form method="POST" action="<?= BASE_URL ?>/payroll/edit.php?id=<?= (int)$salary['id'] ?>">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;margin-bottom:24px;">
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">
                        Basic Salary (Rs.) <span style="color:var(--danger);">*</span>
                    </label>
                    <input type="number" name="basic_salary" id="basicSalary" class="form-control"
                           min="0" step="1" required
                           value="<?= (float)($_POST['basic_salary'] ?? $salary['basic_salary']) ?>"
                           oninput="calcNet()">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Allowances (Rs.)</label>
                    <input type="number" name="allowances" id="allowances" class="form-control"
                           min="0" step="1"
                           value="<?= (float)($_POST['allowances'] ?? $salary['allowances']) ?>"
                           oninput="calcNet()">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Bonuses (Rs.)</label>
                    <input type="number" name="bonuses" id="bonuses" class="form-control"
                           min="0" step="1"
                           value="<?= (float)($_POST['bonuses'] ?? $salary['bonuses']) ?>"
                           oninput="calcNet()">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Deductions (Rs.)</label>
                    <input type="number" name="deductions" id="deductions" class="form-control"
                           min="0" step="1"
                           value="<?= (float)($_POST['deductions'] ?? $salary['deductions']) ?>"
                           oninput="calcNet()">
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Advances (Rs.)</label>
                    <input type="number" name="advances" id="advances" class="form-control"
                           min="0" step="1"
                           value="<?= (float)($_POST['advances'] ?? $salary['advances']) ?>"
                           oninput="calcNet()">
                </div>
                <div style="display:flex;flex-direction:column;justify-content:flex-end;">
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Net Salary (Calculated)</label>
                    <div id="netDisplay" style="background:var(--success);color:#fff;padding:10px 16px;border-radius:8px;font-size:1.15rem;font-weight:800;text-align:center;">
                        Rs. 0
                    </div>
                </div>
            </div>

            <div style="margin-bottom:24px;">
                <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Remarks / Adjustment Reason</label>
                <textarea name="remarks" class="form-control" rows="2" placeholder="Note reasons for editing this month's salary"><?= e($_POST['remarks'] ?? $salary['remarks']) ?></textarea>
            </div>

            <div class="action-buttons">
                <button type="submit" class="btn btn-primary" style="padding:10px 24px;font-size:1rem;">
                    <i class="fa-solid fa-floppy-disk"></i> Update Salary Record
                </button>
                <a href="<?= BASE_URL ?>/payroll/records.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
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
document.addEventListener('DOMContentLoaded', calcNet);
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
