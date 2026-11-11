<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$pageTitle  = 'Generate Monthly Salary';
$activePage = 'payroll_generate';

$currentYear  = (int)date('Y');
$currentMonth = (int)date('m');

$selYear  = isset($_GET['year'])  ? (int)$_GET['year']  : $currentYear;
$selMonth = isset($_GET['month']) ? (int)$_GET['month'] : $currentMonth;
$selMonth = max(1, min(12, $selMonth));
$selYear  = max(2000, min(2100, $selYear));

$monthKey   = sprintf('%04d-%02d', $selYear, $selMonth);
$monthLabel = date('F Y', mktime(0, 0, 0, $selMonth, 1, $selYear));

$errors  = [];
$preview = [];

// Load active teachers with their salary setup (fallback to teacher profile base salary if no custom setup)
try {
    $stmtPreview = $pdo->prepare("
        SELECT t.id, t.teacher_name, t.subject, t.status, t.salary AS profile_salary,
               COALESCE(ss.basic_salary, t.salary, 0) AS basic_salary,
               COALESCE(ss.allowances, 0) AS allowances,
               COALESCE(ss.bonuses, 0) AS bonuses,
               COALESCE(ss.deductions, 0) AS deductions,
               COALESCE(ss.advances, 0) AS advances,
               COALESCE(ss.net_salary, t.salary, 0) AS net_salary,
               ss.allowance_notes, ss.deduction_notes,
               ss.id AS setup_id,
               ts.id AS existing_id,
               ts.paid_amount,
               ts.remaining_amount,
               ts.payment_status
        FROM teachers t
        LEFT JOIN teacher_salary_setup ss ON ss.teacher_id = t.id
        LEFT JOIN teacher_salaries ts ON ts.teacher_id = t.id AND ts.salary_month = :month_key
        WHERE t.status = 'Active'
        ORDER BY t.teacher_name ASC
    ");
    $stmtPreview->execute([':month_key' => $monthKey]);
    $preview = $stmtPreview->fetchAll();
} catch (PDOException $e) {
    set_flash('danger', 'DB error: ' . $e->getMessage());
    $preview = [];
}

// Handle Generate POST
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['generate'])) {
    $postMonth = trim($_POST['month_key'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $postMonth)) {
        $errors[] = 'Invalid month format.';
    }

    $adminInfo = get_logged_in_admin();
    $adminName = $adminInfo['name'] ?? 'Admin';

    if (empty($errors)) {
        $generated = 0;
        $skipped   = 0;
        try {
            $pdo->beginTransaction();

            $stmtTeachers = $pdo->prepare("
                SELECT t.id,
                       COALESCE(ss.basic_salary, t.salary, 0) AS basic_salary,
                       COALESCE(ss.allowances, 0) AS allowances,
                       COALESCE(ss.bonuses, 0) AS bonuses,
                       COALESCE(ss.deductions, 0) AS deductions,
                       COALESCE(ss.advances, 0) AS advances,
                       COALESCE(ss.net_salary, t.salary, 0) AS net_salary
                FROM teachers t
                LEFT JOIN teacher_salary_setup ss ON ss.teacher_id = t.id
                WHERE t.status = 'Active'
            ");
            $stmtTeachers->execute();
            $teachers = $stmtTeachers->fetchAll();

            $insertStmt = $pdo->prepare("
                INSERT IGNORE INTO teacher_salaries
                    (teacher_id, salary_month, basic_salary, allowances, bonuses,
                     deductions, advances, net_salary, paid_amount, remaining_amount, payment_status, generated_by)
                VALUES (?,?,?,?,?,?,?,?,0.00,?,'Unpaid',?)
            ");

            foreach ($teachers as $t) {
                $basic      = (float)$t['basic_salary'];
                $allowances = (float)$t['allowances'];
                $bonuses    = (float)$t['bonuses'];
                $deductions = (float)$t['deductions'];
                $advances   = (float)$t['advances'];
                $net        = max(0, $basic + $allowances + $bonuses - $deductions - $advances);

                $insertStmt->execute([
                    $t['id'], $postMonth,
                    $basic, $allowances, $bonuses,
                    $deductions, $advances, $net, $net, $adminName
                ]);

                if ($insertStmt->rowCount() > 0) {
                    $generated++;
                } else {
                    $skipped++;
                }
            }
            $pdo->commit();

            if ($generated > 0) {
                set_flash('success', "Salary records for {$monthLabel} generated successfully: {$generated} created" . ($skipped > 0 ? ", {$skipped} skipped (already existed)." : "."));
            } else {
                set_flash('info', "All active teachers already have salary records for {$monthLabel}. No duplicate records were created.");
            }
            header('Location: ' . BASE_URL . '/payroll/records.php?month=' . urlencode($postMonth));
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Failed to generate salary: ' . $e->getMessage();
        }
    }
}

// Build year options
$years = range($currentYear - 3, $currentYear + 1);
$months = [
    1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
    7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
];

include __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="card" style="margin-bottom:24px;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;">
        <div>
            <h2 style="font-size:1.35rem;font-weight:800;color:var(--dark);margin:0;">
                <i class="fa-solid fa-file-invoice-dollar" style="color:var(--primary);margin-right:8px;"></i>
                Generate Monthly Salary
            </h2>
            <p style="margin:4px 0 0;color:var(--text-muted);font-size:.88rem;">
                Review and generate monthly payroll for all active teachers for <strong><?= $monthLabel ?></strong>.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL ?>/payroll/setup.php" class="btn btn-secondary">
                <i class="fa-solid fa-sliders"></i> Teacher Salary Setup
            </a>
            <a href="<?= BASE_URL ?>/payroll/records.php?month=<?= $monthKey ?>" class="btn btn-primary">
                <i class="fa-solid fa-table-list"></i> View Records
            </a>
        </div>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger alert-dismissible" role="alert">
        <i class="fa-solid fa-circle-exclamation alert-icon"></i>
        <div class="alert-text">
            <?php foreach ($errors as $e): ?>
                <div><?= htmlspecialchars($e) ?></div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="alert-close" onclick="this.parentElement.remove();">&times;</button>
    </div>
<?php endif; ?>

<!-- Month Selector Card -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-calendar-days"></i>
            <span>Select Payroll Month & Year</span>
        </div>
    </div>
    <div style="padding:20px;">
        <form method="GET" action="<?= BASE_URL ?>/payroll/generate.php">
            <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end;">
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Month</label>
                    <select name="month" class="form-control" style="min-width:160px;">
                        <?php foreach ($months as $num => $name): ?>
                            <option value="<?= $num ?>" <?= $selMonth == $num ? 'selected' : '' ?>><?= $name ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-weight:700;font-size:.9rem;display:block;margin-bottom:6px;">Year</label>
                    <select name="year" class="form-control" style="min-width:120px;">
                        <?php foreach ($years as $y): ?>
                            <option value="<?= $y ?>" <?= $selYear == $y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-eye"></i> Load Teachers Preview
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Teachers Salary Preview Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-users"></i>
            <span>Active Teachers Payroll Preview — <?= $monthLabel ?></span>
        </div>
        <span class="badge badge-primary" style="font-size:.82rem;padding:5px 12px;">
            <?= count($preview) ?> Active Teacher(s)
        </span>
    </div>

    <?php if (empty($preview)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fa-solid fa-user-slash"></i></div>
            <h4 class="empty-state-title">No Active Teachers Found</h4>
            <p class="empty-state-text">Please ensure teachers are registered and marked Active in Teacher Management.</p>
            <a href="<?= BASE_URL ?>/teachers/add.php" class="btn btn-primary">Add New Teacher</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Teacher</th>
                        <th style="text-align:right;">Basic Salary</th>
                        <th style="text-align:right;">Allowances</th>
                        <th style="text-align:right;">Bonuses</th>
                        <th style="text-align:right;">Deductions</th>
                        <th style="text-align:right;">Advances</th>
                        <th style="text-align:right;">Net Salary</th>
                        <th style="text-align:center;">Setup Mode</th>
                        <th style="text-align:center;">Month Status</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $totalNet = 0;
                    $alreadyCount = 0;
                    $readyCount = 0;

                    foreach ($preview as $r):
                        $hasCustomSetup = !empty($r['setup_id']);
                        $isAlreadyGenerated = !empty($r['existing_id']);
                        $net = (float)$r['net_salary'];
                        $totalNet += $net;

                        if ($isAlreadyGenerated) {
                            $alreadyCount++;
                        } else {
                            $readyCount++;
                        }
                    ?>
                        <tr>
                            <td>
                                <div style="font-weight:700;"><?= e($r['teacher_name']) ?></div>
                                <div style="font-size:.75rem;color:var(--text-muted);"><?= e($r['subject']) ?></div>
                            </td>
                            <td style="text-align:right;font-weight:600;">Rs. <?= number_format($r['basic_salary']) ?></td>
                            <td style="text-align:right;color:var(--success);">+ Rs. <?= number_format($r['allowances']) ?></td>
                            <td style="text-align:right;color:var(--success);">+ Rs. <?= number_format($r['bonuses']) ?></td>
                            <td style="text-align:right;color:var(--danger);">- Rs. <?= number_format($r['deductions']) ?></td>
                            <td style="text-align:right;color:var(--danger);">- Rs. <?= number_format($r['advances']) ?></td>
                            <td style="text-align:right;font-weight:800;color:var(--primary);font-size:1.02rem;">
                                Rs. <?= number_format($net) ?>
                            </td>
                            <td style="text-align:center;">
                                <?php if ($hasCustomSetup): ?>
                                    <span class="badge badge-info" title="Configured via Teacher Salary Setup">Custom Setup</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary" title="Using base salary from Teacher Profile">Profile Base</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center;">
                                <?php if ($isAlreadyGenerated): ?>
                                    <?php
                                    $sClass = $r['payment_status'] === 'Paid' ? 'badge-success' :
                                             ($r['payment_status'] === 'Partial' ? 'badge-warning' : 'badge-secondary');
                                    ?>
                                    <span class="badge <?= $sClass ?>">Generated (<?= e($r['payment_status']) ?>)</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Ready to Generate</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <div class="action-buttons" style="justify-content:flex-end;gap:4px;">
                                    <?php if ($isAlreadyGenerated): ?>
                                        <a href="<?= BASE_URL ?>/payroll/edit.php?id=<?= (int)$r['existing_id'] ?>" class="btn btn-sm btn-warning" title="Edit salary details before payment">
                                            <i class="fa-solid fa-pen-to-square"></i> Edit
                                        </a>
                                        <a href="<?= BASE_URL ?>/payroll/slip.php?id=<?= (int)$r['existing_id'] ?>" class="btn btn-sm btn-info" target="_blank" title="View / Print Salary Slip">
                                            <i class="fa-solid fa-print"></i> Slip
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= BASE_URL ?>/payroll/setup.php?teacher_id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-secondary" title="Customize salary setup before generating">
                                            <i class="fa-solid fa-sliders"></i> Setup
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background:var(--light,#f8f9fa);">
                        <td colspan="6" style="font-weight:800;text-align:right;padding:14px 16px;">
                            Total Estimated Net Payroll (<?= count($preview) ?> Teachers):
                        </td>
                        <td style="font-weight:800;color:var(--primary);text-align:right;padding:14px 16px;font-size:1.1rem;">
                            Rs. <?= number_format($totalNet) ?>
                        </td>
                        <td colspan="3" style="text-align:center;font-size:.85rem;color:var(--text-muted);">
                            <?= $readyCount ?> Ready • <?= $alreadyCount ?> Already Generated
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Generation Action Bar -->
        <div style="padding:22px 24px;border-top:1px solid var(--border-color,#e5e7eb);background:var(--bg-light,#fcfcfd);border-radius:0 0 12px 12px;">
            <form method="POST" action="<?= BASE_URL ?>/payroll/generate.php" onsubmit="return confirm('Generate monthly salary records for <?= $monthLabel ?>?\n\n- Teachers without records will be created.\n- Already generated teachers will be skipped without duplicates.');">
                <input type="hidden" name="month_key" value="<?= e($monthKey) ?>">
                <div style="display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap;">
                    <div>
                        <div style="font-weight:700;font-size:.95rem;color:var(--dark);">
                            Ready to generate monthly salary records for <strong><?= $monthLabel ?></strong>?
                        </div>
                        <div style="font-size:.82rem;color:var(--text-muted);margin-top:2px;">
                            Duplicate prevention is active. Teachers already generated will be automatically protected.
                        </div>
                    </div>
                    <div style="display:flex;gap:10px;">
                        <button type="submit" name="generate" value="1" class="btn btn-primary" style="font-size:1rem;padding:10px 28px;">
                            <i class="fa-solid fa-file-invoice-dollar"></i> Generate Salary for <?= $monthLabel ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
