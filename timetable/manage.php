<?php
/**
 * Timetable Management Module - Manage Timetables
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/helper.php';

require_admin();

$pageTitle = 'Manage Timetables';
$activePage = 'timetable_manage';

// Master data for filters
$classesList  = get_classes_list();
$sectionsList = get_sections_list();
$schoolDays   = get_school_week_days($pdo);
$sessionsList = get_timetable_academic_sessions($pdo);
$teachersList = $pdo->query("SELECT id, teacher_name, subject FROM teachers WHERE status = 'Active' ORDER BY teacher_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Filter Parameters
$filterSession = trim($_GET['session'] ?? get_setting('academic_session', '2024-2025'));
$filterClass   = trim($_GET['class'] ?? '');
$filterSection = trim($_GET['section'] ?? '');
$filterDay     = trim($_GET['day'] ?? '');
$filterTeacher = trim($_GET['teacher_id'] ?? '');
$filterSubject = trim($_GET['subject'] ?? '');
$searchKeyword = trim($_GET['search'] ?? '');

// Build Query
$where = [];
$params = [];

if ($filterSession !== '' && $filterSession !== 'all') {
    $where[] = "t.academic_session = :session";
    $params[':session'] = $filterSession;
}
if ($filterClass !== '' && $filterClass !== 'all') {
    $where[] = "t.class = :class";
    $params[':class'] = $filterClass;
}
if ($filterSection !== '' && $filterSection !== 'all') {
    $where[] = "t.section = :section";
    $params[':section'] = $filterSection;
}
if ($filterDay !== '' && $filterDay !== 'all') {
    $where[] = "t.day_of_week = :day";
    $params[':day'] = $filterDay;
}
if ($filterTeacher !== '' && $filterTeacher !== 'all') {
    $where[] = "t.teacher_id = :teacher_id";
    $params[':teacher_id'] = (int)$filterTeacher;
}
if ($filterSubject !== '') {
    $where[] = "t.subject LIKE :subject";
    $params[':subject'] = '%' . $filterSubject . '%';
}
if ($searchKeyword !== '') {
    $where[] = "(t.subject LIKE :kw OR t.room_number LIKE :kw OR t.period_name LIKE :kw OR tc.teacher_name LIKE :kw)";
    $params[':kw'] = '%' . $searchKeyword . '%';
}

$whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $sql = "
        SELECT t.*, tc.teacher_name, tc.phone AS teacher_phone, tc.email AS teacher_email
        FROM timetable t
        LEFT JOIN teachers tc ON t.teacher_id = tc.id
        {$whereClause}
        ORDER BY 
            FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'),
            t.class ASC,
            t.section ASC,
            t.start_time ASC,
            t.period_number ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $periods = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalFilteredCount = count($periods);

} catch (PDOException $e) {
    set_flash('danger', 'Database query error: ' . $e->getMessage());
    $periods = [];
    $totalFilteredCount = 0;
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Header -->
<div class="card" style="margin-bottom: 24px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
        <div>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--dark); margin: 0; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-list-check" style="color: var(--primary);"></i>
                <span>Manage Timetables</span>
            </h2>
            <p style="margin: 4px 0 0; color: var(--text-muted); font-size: 0.88rem;">
                Search, filter, view details, edit, or delete scheduled timetable periods across all classes and teachers.
            </p>
        </div>
        <div class="action-buttons">
            <a href="<?= BASE_URL; ?>/timetable/create.php" class="btn btn-primary">
                <i class="fa-solid fa-plus"></i> Create Timetable Period
            </a>
            <a href="<?= BASE_URL; ?>/timetable/class_timetable.php" class="btn btn-info">
                <i class="fa-solid fa-table"></i> Weekly Class Matrix
            </a>
            <a href="<?= BASE_URL; ?>/timetable/teacher_timetable.php" class="btn btn-success">
                <i class="fa-solid fa-chalkboard-user"></i> Teacher Timetable
            </a>
        </div>
    </div>
</div>

<!-- Search & Multi-Criteria Filter Bar -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-filter"></i> Search &amp; Filter Timetable Periods
        </div>
        <span class="badge badge-primary"><?= number_format($totalFilteredCount); ?> Records Found</span>
    </div>

    <form method="GET" action="<?= BASE_URL; ?>/timetable/manage.php" style="padding: 20px 24px;">
        <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 16px;">
            
            <!-- Academic Session -->
            <div class="form-group">
                <label class="form-label" for="filter_session">Academic Session</label>
                <select name="session" id="filter_session" class="form-control">
                    <option value="all">All Sessions</option>
                    <?php foreach ($sessionsList as $sess): ?>
                        <option value="<?= e($sess); ?>" <?= ($filterSession === $sess) ? 'selected' : ''; ?>>
                            <?= e($sess); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Class -->
            <div class="form-group">
                <label class="form-label" for="filter_class">Class</label>
                <select name="class" id="filter_class" class="form-control">
                    <option value="">All Classes</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= e($c); ?>" <?= ($filterClass === $c) ? 'selected' : ''; ?>>
                            <?= e($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Section -->
            <div class="form-group">
                <label class="form-label" for="filter_section">Section</label>
                <select name="section" id="filter_section" class="form-control">
                    <option value="">All Sections</option>
                    <?php foreach ($sectionsList as $s): ?>
                        <option value="<?= e($s); ?>" <?= ($filterSection === $s) ? 'selected' : ''; ?>>
                            Section <?= e($s); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Day of Week -->
            <div class="form-group">
                <label class="form-label" for="filter_day">Day of Week</label>
                <select name="day" id="filter_day" class="form-control">
                    <option value="">All Days</option>
                    <?php foreach ($schoolDays as $d): ?>
                        <option value="<?= e($d); ?>" <?= ($filterDay === $d) ? 'selected' : ''; ?>>
                            <?= e($d); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Teacher -->
            <div class="form-group">
                <label class="form-label" for="filter_teacher">Teacher</label>
                <select name="teacher_id" id="filter_teacher" class="form-control">
                    <option value="">All Teachers</option>
                    <?php foreach ($teachersList as $t): ?>
                        <option value="<?= (int)$t['id']; ?>" <?= ($filterTeacher === (string)$t['id']) ? 'selected' : ''; ?>>
                            <?= e($t['teacher_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Keyword Search -->
            <div class="form-group">
                <label class="form-label" for="filter_search">Subject / Room / Keyword</label>
                <input type="text" name="search" id="filter_search" class="form-control" 
                       value="<?= e($searchKeyword); ?>" placeholder="e.g. Mathematics, Room 101">
            </div>

        </div>

        <div style="display: flex; justify-content: flex-end; gap: 10px; align-items: center;">
            <a href="<?= BASE_URL; ?>/timetable/manage.php" class="btn btn-secondary">
                <i class="fa-solid fa-rotate-left"></i> Reset
            </a>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-magnifying-glass"></i> Apply Filters
            </button>
        </div>
    </form>
</div>

<!-- Timetable Periods Data Table -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div class="card-title">
            <i class="fa-solid fa-table-list"></i> Scheduled Periods
        </div>
        <?php if (!empty($filterClass) || !empty($filterDay)): ?>
            <div style="font-size: 0.85rem; color: var(--text-muted);">
                Showing records for: 
                <?= !empty($filterClass) ? '<strong>' . e($filterClass) . '</strong> ' : ''; ?>
                <?= !empty($filterSection) ? '(Section ' . e($filterSection) . ') ' : ''; ?>
                <?= !empty($filterDay) ? 'on <strong>' . e($filterDay) . '</strong>' : ''; ?>
            </div>
        <?php endif; ?>
    </div>

    <div style="padding: 20px 24px;">
        <?php if (empty($periods)): ?>
            <div style="text-align: center; padding: 48px 16px;">
                <div style="font-size: 2.8rem; color: var(--text-muted); margin-bottom: 14px;">
                    <i class="fa-regular fa-calendar-xmark"></i>
                </div>
                <h3 style="font-size: 1.15rem; color: var(--dark); font-weight: 700; margin-bottom: 8px;">No Timetable Records Match Your Filter</h3>
                <p style="color: var(--text-muted); max-width: 450px; margin: 0 auto 20px; font-size: 0.88rem;">
                    No scheduled periods found matching the chosen criteria. You can clear your filters or schedule a new period.
                </p>
                <div style="display: flex; justify-content: center; gap: 10px;">
                    <a href="<?= BASE_URL; ?>/timetable/manage.php" class="btn btn-secondary">
                        <i class="fa-solid fa-rotate-left"></i> Clear Filters
                    </a>
                    <a href="<?= BASE_URL; ?>/timetable/create.php" class="btn btn-primary">
                        <i class="fa-solid fa-plus"></i> Create Timetable Period
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table" style="width: 100%;">
                    <thead>
                        <tr>
                            <th style="width: 100px;">Session</th>
                            <th style="width: 110px;">Day</th>
                            <th style="width: 90px;">Period</th>
                            <th style="width: 145px;">Time Slot</th>
                            <th>Class &amp; Section</th>
                            <th>Subject</th>
                            <th>Teacher</th>
                            <th>Room</th>
                            <th style="width: 135px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($periods as $p): ?>
                            <?php $isBreak = (bool)$p['is_break']; ?>
                            <tr style="<?= $isBreak ? 'background-color: #fffdf5;' : ''; ?>">
                                <td>
                                    <span class="badge" style="background: #f1f5f9; color: #475569; font-size: 0.78rem;">
                                        <?= e($p['academic_session']); ?>
                                    </span>
                                </td>
                                <td>
                                    <strong><?= e($p['day_of_week']); ?></strong>
                                </td>
                                <td>
                                    <?php if ($isBreak): ?>
                                        <span class="badge" style="background: #f59e0b; color: #fff;">Break</span>
                                    <?php else: ?>
                                        <span class="badge badge-primary">Period <?= (int)$p['period_number']; ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: var(--dark); white-space: nowrap;">
                                        <?= format_time_range($p['start_time'], $p['end_time']); ?>
                                    </div>
                                    <?php if (!empty($p['period_name']) && $p['period_name'] !== ('Period ' . $p['period_number'])): ?>
                                        <small style="color: var(--text-muted); display: block; font-size: 0.75rem;"><?= e($p['period_name']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong style="color: var(--dark);"><?= e($p['class']); ?></strong>
                                    <span class="badge" style="background: #e2e8f0; color: #334155; margin-left: 4px;"><?= e($p['section']); ?></span>
                                </td>
                                <td>
                                    <?php if ($isBreak): ?>
                                        <span style="color: #b45309; font-weight: 700;">
                                            <i class="fa-solid fa-mug-hot" style="margin-right: 4px;"></i> <?= e($p['subject']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="font-weight: 600; color: var(--primary);">
                                            <?= e($p['subject']); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($p['teacher_name'])): ?>
                                        <span style="display: flex; align-items: center; gap: 6px;">
                                            <i class="fa-solid fa-user-tie" style="color: var(--text-muted); font-size: 0.8rem;"></i>
                                            <span><?= e($p['teacher_name']); ?></span>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted); font-style: italic;">
                                            <?= $isBreak ? 'None (Break)' : 'Unassigned'; ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($p['room_number'])): ?>
                                        <span class="badge" style="background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;">
                                            <i class="fa-solid fa-door-open" style="margin-right: 3px; font-size: 0.75rem;"></i> <?= e($p['room_number']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">-</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <!-- View Details Modal Trigger -->
                                    <button type="button" class="btn btn-sm btn-info" title="View Period Details"
                                            onclick='viewPeriodDetails(<?= json_encode($p, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'
                                            style="padding: 4px 8px;">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>

                                    <!-- Edit Link -->
                                    <a href="<?= BASE_URL; ?>/timetable/create.php?edit_id=<?= (int)$p['id']; ?>" 
                                       class="btn btn-sm btn-secondary" title="Edit Period" style="padding: 4px 8px;">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>

                                    <!-- Delete Button -->
                                    <button type="button" class="btn btn-sm btn-danger" title="Delete Period" 
                                            onclick="confirmDeletePeriod(<?= (int)$p['id']; ?>, '<?= e($p['class'] . ' - ' . $p['subject'] . ' (Period ' . $p['period_number'] . ') on ' . $p['day_of_week']); ?>')" 
                                            style="padding: 4px 8px;">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Details Modal -->
<div class="modal-overlay" id="periodDetailsModal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-box" style="max-width: 550px; text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-light); padding-bottom: 12px;">
            <h3 class="modal-title" style="margin: 0; font-size: 1.15rem; color: var(--dark); display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-calendar-check" style="color: var(--primary);"></i>
                <span>Timetable Period Details</span>
            </h3>
            <button type="button" class="btn btn-sm btn-secondary" onclick="closeDetailsModal()" style="padding: 3px 8px;">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div id="detailsModalContent" style="font-size: 0.9rem;">
            <!-- Injected by JavaScript -->
        </div>

        <div class="modal-actions" style="margin-top: 20px; border-top: 1px solid var(--border-light); padding-top: 14px; justify-content: flex-end;">
            <button type="button" class="btn btn-secondary" onclick="closeDetailsModal()">Close</button>
            <a href="#" id="modalEditBtn" class="btn btn-primary"><i class="fa-solid fa-pen"></i> Edit Period</a>
        </div>
    </div>
</div>

<!-- Timetable Period Delete Modal -->
<div class="modal-overlay" id="deletePeriodModal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-box">
        <div class="modal-icon-danger">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h3 class="modal-title">Delete Timetable Period</h3>
        <p class="modal-desc">
            Are you sure you want to delete this period: <strong id="deletePeriodName"></strong>?
            This schedule slot will be permanently removed.
        </p>
        <form method="POST" action="<?= BASE_URL; ?>/timetable/delete.php" id="deletePeriodForm">
            <input type="hidden" name="id" id="deletePeriodIdInput" value="">
            <input type="hidden" name="return_url" value="<?= e($_SERVER['REQUEST_URI']); ?>">
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeDeletePeriodModal()">Cancel</button>
                <button type="submit" class="btn btn-danger">
                    <i class="fa-solid fa-trash"></i> Yes, Delete
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function viewPeriodDetails(p) {
    const modal = document.getElementById('periodDetailsModal');
    const content = document.getElementById('detailsModalContent');
    const editBtn = document.getElementById('modalEditBtn');

    if (!modal || !content) return;

    editBtn.href = '<?= BASE_URL; ?>/timetable/create.php?edit_id=' + p.id;

    function formatTime(t) {
        if (!t) return '-';
        const parts = t.split(':');
        let hours = parseInt(parts[0], 10);
        const mins = parts[1];
        const ampm = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12 || 12;
        return hours + ':' + mins + ' ' + ampm;
    }

    const isBreak = parseInt(p.is_break, 10) === 1;

    let html = `
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
            <div>
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Class & Section</span>
                <strong style="color: var(--dark); font-size: 1rem;">${p.class} (${p.section})</strong>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Day of Week</span>
                <strong style="color: var(--dark); font-size: 1rem;">${p.day_of_week}</strong>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Period</span>
                <strong style="color: var(--dark);">${p.period_name || ('Period ' + p.period_number)}</strong>
                ${isBreak ? '<span class="badge" style="background:#f59e0b;color:#fff;margin-left:4px;">Break</span>' : ''}
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Time Slot</span>
                <strong style="color: var(--dark);">${formatTime(p.start_time)} - ${formatTime(p.end_time)}</strong>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Subject</span>
                <strong style="color: var(--primary); font-size: 1rem;">${p.subject}</strong>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Classroom / Lab</span>
                <strong style="color: var(--dark);">${p.room_number || 'Not Specified'}</strong>
            </div>
            <div style="grid-column: span 2;">
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Assigned Teacher</span>
                <strong style="color: var(--dark);">${p.teacher_name ? p.teacher_name : (isBreak ? 'None (Break Period)' : 'Unassigned')}</strong>
                ${p.teacher_phone ? `<div style="font-size:0.8rem;color:var(--text-muted);margin-top:2px;"><i class="fa-solid fa-phone"></i> ${p.teacher_phone}</div>` : ''}
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Academic Session</span>
                <span>${p.academic_session}</span>
            </div>
            <div>
                <span style="color: var(--text-muted); font-size: 0.8rem; display: block;">Record Created</span>
                <span>${p.created_at || '-'}</span>
            </div>
        </div>
    `;

    content.innerHTML = html;
    modal.style.display = 'flex';
}

function closeDetailsModal() {
    const modal = document.getElementById('periodDetailsModal');
    if (modal) modal.style.display = 'none';
}

function confirmDeletePeriod(id, label) {
    const modal = document.getElementById('deletePeriodModal');
    const labelSpan = document.getElementById('deletePeriodName');
    const input = document.getElementById('deletePeriodIdInput');
    if (labelSpan) labelSpan.textContent = label;
    if (input) input.value = id;
    if (modal) modal.style.display = 'flex';
}

function closeDeletePeriodModal() {
    const modal = document.getElementById('deletePeriodModal');
    if (modal) modal.style.display = 'none';
}

window.addEventListener('click', (e) => {
    const dModal = document.getElementById('periodDetailsModal');
    if (e.target === dModal) closeDetailsModal();
    const delModal = document.getElementById('deletePeriodModal');
    if (e.target === delModal) closeDeletePeriodModal();
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
