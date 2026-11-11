<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand header-bar">
        <a href="<?= is_admin() ? BASE_URL . '/dashboard.php' : BASE_URL . '/attendance/index.php'; ?>" class="brand-link" title="<?= e(get_setting('school_name', 'EduManage')); ?>">
            <div class="brand-icon header-icon-box" style="overflow: hidden; display: flex; align-items: center; justify-content: center;">
                <?php if (get_school_logo_url() && get_setting('show_logo_header', '1') === '1'): ?>
                    <img src="<?= e(get_school_logo_url()); ?>" alt="School Logo" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                <?php else: ?>
                    <i class="fa-solid fa-graduation-cap"></i>
                <?php endif; ?>
            </div>
            <div class="brand-text header-text-group">
                <h2 class="header-main-title"><?= e(get_setting('school_name', 'EduManage')); ?></h2>
                <span class="header-sub-title"><?= e(get_setting('school_tagline', 'School Portal')); ?></span>
            </div>
        </a>
        <button type="button" class="sidebar-close-btn" id="sidebarClose" aria-label="Close Navigation">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <div class="sidebar-nav">
        <?php if (is_admin()): ?>
            <?php
            $currentPage = $activePage ?? '';

            // Calculate active status for each admin module
            $isMainActive = ($currentPage === 'dashboard');

            $isStudentAttendanceActive = in_array($currentPage, [
                'attendance_dashboard',
                'attendance_take',
                'attendance_reports',
                'attendance_assignments',
                'attendance_register'
            ], true);

            $isTeacherAttendanceActive = in_array($currentPage, [
                'teacher_attendance_dashboard',
                'teacher_attendance_mark',
                'teacher_attendance_reports',
                'teacher_attendance_register'
            ], true);

            $isStudentModuleActive = in_array($currentPage, [
                'students_classes',
                'students_list',
                'students_add'
            ], true);

            $isTeacherModuleActive = in_array($currentPage, [
                'teachers_list',
                'teachers_add'
            ], true);

            $isFeesModuleActive = in_array($currentPage, [
                'fees_list',
                'fees_add',
                'fees_pay_due',
                'fees_dues_list'
            ], true);

            $isExamResultsActive = in_array($currentPage, [
                'exams_overview',
                'exams_manage',
                'exams_subjects',
                'exams_enter_marks',
                'exams_results',
                'exams_report_card',
                'exams_reports'
            ], true);

            $isTimetableActive = in_array($currentPage, [
                'timetable_dashboard',
                'timetable_create',
                'timetable_manage',
                'timetable_class',
                'timetable_teacher'
            ], true);

            $isPayrollModuleActive = in_array($currentPage, [
                'payroll_dashboard',
                'payroll_setup',
                'payroll_generate',
                'payroll_pay',
                'payroll_records',
                'payroll_reports'
            ], true);

            $isAccountsModuleActive = in_array($currentPage, [
                'accounts_dashboard',
                'accounts_add_income',
                'accounts_income_records',
                'accounts_edit_income',
                'accounts_add_expense',
                'accounts_expense_records',
                'accounts_edit_expense',
                'accounts_reports',
                'accounts_categories',
                'accounts_sync'
            ], true);

            $isSettingsModuleActive = in_array($currentPage, [
                'settings_school_info',
                'settings_academic',
                'settings_classes',
                'settings_users',
                'settings_backup',
                'settings_preferences'
            ], true);
            ?>


            <!-- 1. MAIN MENU -->
            <div class="nav-section-title nav-collapsible-title <?= $isMainActive ? 'active-module open' : ''; ?>" 
                 id="mainMenuToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isMainActive ? 'true' : 'false'; ?>"
                 aria-controls="mainMenuDropdown"
                 title="Toggle Main Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-gauge-high nav-title-icon"></i>
                    <span>Main Menu</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isMainActive ? 'rotated' : ''; ?>" id="mainMenuChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isMainActive ? 'expanded' : ''; ?>" 
                id="mainMenuDropdown" 
                style="<?= $isMainActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/dashboard.php" class="nav-link <?= ($currentPage === 'dashboard') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-gauge-high"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
            </ul>

            <!-- 2. STUDENT ATTENDANCE -->
            <div class="nav-section-title nav-collapsible-title <?= $isStudentAttendanceActive ? 'active-module open' : ''; ?>" 
                 id="studentAttendanceToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isStudentAttendanceActive ? 'true' : 'false'; ?>"
                 aria-controls="studentAttendanceMenu"
                 title="Toggle Student Attendance Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-clipboard-user nav-title-icon"></i>
                    <span>Student Attendance</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isStudentAttendanceActive ? 'rotated' : ''; ?>" id="studentAttendanceChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isStudentAttendanceActive ? 'expanded' : ''; ?>" 
                id="studentAttendanceMenu" 
                style="<?= $isStudentAttendanceActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/index.php" class="nav-link <?= ($currentPage === 'attendance_dashboard') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-calendar-check"></i>
                        <span>Daily Overview</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/take.php" class="nav-link <?= ($currentPage === 'attendance_take') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-clipboard-user"></i>
                        <span>Mark Student Attendance</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/reports.php" class="nav-link <?= ($currentPage === 'attendance_reports') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chart-column"></i>
                        <span>Student Attendance Reports</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/register.php" class="nav-link <?= ($currentPage === 'attendance_register' && !isset($_GET['history'])) ? 'active' : ''; ?>">
                        <i class="fa-solid fa-table"></i>
                        <span>Monthly Register</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/register.php?history=1" class="nav-link <?= ($currentPage === 'attendance_register' && isset($_GET['history'])) ? 'active' : ''; ?>">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                        <span>Previous 15 Months</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/manage_assignments.php" class="nav-link <?= ($currentPage === 'attendance_assignments') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-user-gear"></i>
                        <span>Teacher Assignments</span>
                    </a>
                </li>
            </ul>

            <!-- 3. TEACHER ATTENDANCE -->
            <div class="nav-section-title nav-collapsible-title <?= $isTeacherAttendanceActive ? 'active-module open' : ''; ?>" 
                 id="teacherAttendanceToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isTeacherAttendanceActive ? 'true' : 'false'; ?>"
                 aria-controls="teacherAttendanceMenu"
                 title="Toggle Teacher Attendance Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-user-clock nav-title-icon"></i>
                    <span>Teacher Attendance</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isTeacherAttendanceActive ? 'rotated' : ''; ?>" id="teacherAttendanceChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isTeacherAttendanceActive ? 'expanded' : ''; ?>" 
                id="teacherAttendanceMenu" 
                style="<?= $isTeacherAttendanceActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/index.php" class="nav-link <?= ($currentPage === 'teacher_attendance_dashboard') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-calendar-check"></i>
                        <span>Teacher Overview</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/mark.php" class="nav-link <?= ($currentPage === 'teacher_attendance_mark') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-calendar-plus"></i>
                        <span>Mark Teacher Attendance</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/reports.php" class="nav-link <?= ($currentPage === 'teacher_attendance_reports') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-file-waveform"></i>
                        <span>Teacher Reports</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/register.php" class="nav-link <?= ($currentPage === 'teacher_attendance_register') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-table-list"></i>
                        <span>Monthly Teacher Register</span>
                    </a>
                </li>
            </ul>

            <!-- 4. STUDENT MODULE -->
            <div class="nav-section-title nav-collapsible-title <?= $isStudentModuleActive ? 'active-module open' : ''; ?>" 
                 id="studentModuleToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isStudentModuleActive ? 'true' : 'false'; ?>"
                 aria-controls="studentModuleMenu"
                 title="Toggle Student Module Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-graduation-cap nav-title-icon"></i>
                    <span>Student Module</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isStudentModuleActive ? 'rotated' : ''; ?>" id="studentModuleChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isStudentModuleActive ? 'expanded' : ''; ?>" 
                id="studentModuleMenu" 
                style="<?= $isStudentModuleActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/students/index.php" class="nav-link <?= ($currentPage === 'students_classes' || $currentPage === 'students_list') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chalkboard"></i>
                        <span>Student Classes</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/students/add.php" class="nav-link <?= ($currentPage === 'students_add') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-user-plus"></i>
                        <span>Add Student</span>
                    </a>
                </li>
            </ul>

            <!-- 5. TEACHER MODULE -->
            <div class="nav-section-title nav-collapsible-title <?= $isTeacherModuleActive ? 'active-module open' : ''; ?>" 
                 id="teacherModuleToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isTeacherModuleActive ? 'true' : 'false'; ?>"
                 aria-controls="teacherModuleMenu"
                 title="Toggle Teacher Module Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-chalkboard-user nav-title-icon"></i>
                    <span>Teacher Module</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isTeacherModuleActive ? 'rotated' : ''; ?>" id="teacherModuleChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isTeacherModuleActive ? 'expanded' : ''; ?>" 
                id="teacherModuleMenu" 
                style="<?= $isTeacherModuleActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/teachers/index.php" class="nav-link <?= ($currentPage === 'teachers_list') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chalkboard-user"></i>
                        <span>Teacher Management</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/teachers/add.php" class="nav-link <?= ($currentPage === 'teachers_add') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-user-tie"></i>
                        <span>Add Teacher</span>
                    </a>
                </li>
            </ul>

            <!-- 6. FEE MODULE -->
            <div class="nav-section-title nav-collapsible-title <?= $isFeesModuleActive ? 'active-module open' : ''; ?>" 
                 id="feesModuleToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isFeesModuleActive ? 'true' : 'false'; ?>"
                 aria-controls="feesModuleMenu"
                 title="Toggle Fee Module Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-receipt nav-title-icon"></i>
                    <span>Fee Module</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isFeesModuleActive ? 'rotated' : ''; ?>" id="feesModuleChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isFeesModuleActive ? 'expanded' : ''; ?>" 
                id="feesModuleMenu" 
                style="<?= $isFeesModuleActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/fees/index.php" class="nav-link <?= ($currentPage === 'fees_list') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-receipt"></i>
                        <span>Fee Records</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/fees/add.php" class="nav-link <?= ($currentPage === 'fees_add') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-money-bill-wave"></i>
                        <span>Add Student Fee</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/fees/pay_due.php" class="nav-link <?= ($currentPage === 'fees_pay_due') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-hand-holding-dollar"></i>
                        <span>Pay Due Amount</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/fees/dues.php" class="nav-link <?= ($currentPage === 'fees_dues_list') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-list-check"></i>
                        <span>Due Payments</span>
                    </a>
                </li>
            </ul>

            <!-- 7. EXAM & RESULTS -->
            <div class="nav-section-title nav-collapsible-title <?= $isExamResultsActive ? 'active-module open' : ''; ?>" 
                 id="examResultsToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isExamResultsActive ? 'true' : 'false'; ?>"
                 aria-controls="examResultsMenu"
                 title="Toggle Exam & Results Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-square-poll-vertical nav-title-icon"></i>
                    <span>Exam & Results</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isExamResultsActive ? 'rotated' : ''; ?>" id="examResultsChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isExamResultsActive ? 'expanded' : ''; ?>" 
                id="examResultsMenu" 
                style="<?= $isExamResultsActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/exams/index.php" class="nav-link <?= ($currentPage === 'exams_overview') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chart-pie"></i>
                        <span>Exam Overview</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/exams/manage.php" class="nav-link <?= ($currentPage === 'exams_manage') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-calendar-days"></i>
                        <span>Manage Exams</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/exams/subjects.php" class="nav-link <?= ($currentPage === 'exams_subjects') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-book-bookmark"></i>
                        <span>Subjects & Marks</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/exams/enter_marks.php" class="nav-link <?= ($currentPage === 'exams_enter_marks') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-pen-to-square"></i>
                        <span>Enter Marks</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/exams/results.php" class="nav-link <?= ($currentPage === 'exams_results') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-square-poll-vertical"></i>
                        <span>Student Results</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/exams/report_card.php" class="nav-link <?= ($currentPage === 'exams_report_card') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-id-card"></i>
                        <span>Report Cards</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/exams/reports.php" class="nav-link <?= ($currentPage === 'exams_reports') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-file-invoice"></i>
                        <span>Results Reports</span>
                    </a>
                </li>
            </ul>

            <!-- 8. TIMETABLE -->
            <div class="nav-section-title nav-collapsible-title <?= $isTimetableActive ? 'active-module open' : ''; ?>" 
                 id="timetableModuleToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isTimetableActive ? 'true' : 'false'; ?>"
                 aria-controls="timetableModuleMenu"
                 title="Toggle Timetable Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-calendar-days nav-title-icon"></i>
                    <span>Timetable</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isTimetableActive ? 'rotated' : ''; ?>" id="timetableModuleChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isTimetableActive ? 'expanded' : ''; ?>" 
                id="timetableModuleMenu" 
                style="<?= $isTimetableActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/timetable/index.php" class="nav-link <?= ($currentPage === 'timetable_dashboard') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-gauge-high"></i>
                        <span>Timetable Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/timetable/create.php" class="nav-link <?= ($currentPage === 'timetable_create') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-calendar-plus"></i>
                        <span>Create Timetable</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/timetable/manage.php" class="nav-link <?= ($currentPage === 'timetable_manage') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-list-check"></i>
                        <span>Manage Timetables</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/timetable/class_timetable.php" class="nav-link <?= ($currentPage === 'timetable_class') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-table"></i>
                        <span>Class Timetable</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/timetable/teacher_timetable.php" class="nav-link <?= ($currentPage === 'timetable_teacher') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chalkboard-user"></i>
                        <span>Teacher Timetable</span>
                    </a>
                </li>
            </ul>

            <!-- 9. TEACHER SALARY & PAYROLL -->
            <div class="nav-section-title nav-collapsible-title <?= $isPayrollModuleActive ? 'active-module open' : ''; ?>" 
                 id="payrollModuleToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isPayrollModuleActive ? 'true' : 'false'; ?>"
                 aria-controls="payrollModuleMenu"
                 title="Toggle Teacher Salary & Payroll Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-money-check-dollar nav-title-icon"></i>
                    <span>Teacher Salary & Payroll</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isPayrollModuleActive ? 'rotated' : ''; ?>" id="payrollModuleChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isPayrollModuleActive ? 'expanded' : ''; ?>" 
                id="payrollModuleMenu" 
                style="<?= $isPayrollModuleActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/payroll/dashboard.php" class="nav-link <?= ($currentPage === 'payroll_dashboard') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-gauge-high"></i>
                        <span>Salary Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/payroll/setup.php" class="nav-link <?= ($currentPage === 'payroll_setup') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-sliders"></i>
                        <span>Teacher Salary Setup</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/payroll/generate.php" class="nav-link <?= ($currentPage === 'payroll_generate') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                        <span>Generate Monthly Salary</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/payroll/pay.php" class="nav-link <?= ($currentPage === 'payroll_pay') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-hand-holding-dollar"></i>
                        <span>Pay Salary</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/payroll/records.php" class="nav-link <?= ($currentPage === 'payroll_records') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-table-list"></i>
                        <span>Salary Records</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/payroll/reports.php" class="nav-link <?= ($currentPage === 'payroll_reports') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chart-column"></i>
                        <span>Salary Reports</span>
                    </a>
                </li>
            </ul>

            <!-- 9. SCHOOL ACCOUNTS -->
            <div class="nav-section-title nav-collapsible-title <?= $isAccountsModuleActive ? 'active-module open' : ''; ?>" 
                 id="accountsModuleToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isAccountsModuleActive ? 'true' : 'false'; ?>"
                 aria-controls="accountsModuleMenu"
                 title="Toggle School Accounts Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-wallet nav-title-icon"></i>
                    <span>School Accounts</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isAccountsModuleActive ? 'rotated' : ''; ?>" id="accountsModuleChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isAccountsModuleActive ? 'expanded' : ''; ?>" 
                id="accountsModuleMenu" 
                style="<?= $isAccountsModuleActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/accounts/index.php" class="nav-link <?= ($currentPage === 'accounts_dashboard') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-gauge-high"></i>
                        <span>Accounts Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/accounts/add_income.php" class="nav-link <?= ($currentPage === 'accounts_add_income') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-circle-plus"></i>
                        <span>Add Income</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/accounts/income_records.php" class="nav-link <?= ($currentPage === 'accounts_income_records' || $currentPage === 'accounts_edit_income') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                        <span>Income Records</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/accounts/add_expense.php" class="nav-link <?= ($currentPage === 'accounts_add_expense') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-circle-minus"></i>
                        <span>Add Expense</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/accounts/expense_records.php" class="nav-link <?= ($currentPage === 'accounts_expense_records' || $currentPage === 'accounts_edit_expense') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-receipt"></i>
                        <span>Expense Records</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/accounts/reports.php" class="nav-link <?= ($currentPage === 'accounts_reports') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chart-pie"></i>
                        <span>Financial Reports</span>
                    </a>
                </li>
            </ul>

            <!-- 10. SETTINGS -->
            <div class="nav-section-title nav-collapsible-title <?= $isSettingsModuleActive ? 'active-module open' : ''; ?>" 
                 id="settingsModuleToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isSettingsModuleActive ? 'true' : 'false'; ?>"
                 aria-controls="settingsModuleMenu"
                 title="Toggle Settings Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-gear nav-title-icon"></i>
                    <span>Settings</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isSettingsModuleActive ? 'rotated' : ''; ?>" id="settingsModuleChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isSettingsModuleActive ? 'expanded' : ''; ?>" 
                id="settingsModuleMenu" 
                style="<?= $isSettingsModuleActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/settings/school_info.php" class="nav-link <?= ($currentPage === 'settings_school_info') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-school"></i>
                        <span>School Information</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/settings/academic.php" class="nav-link <?= ($currentPage === 'settings_academic') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-graduation-cap"></i>
                        <span>Academic Settings</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/settings/classes_sections.php" class="nav-link <?= ($currentPage === 'settings_classes') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chalkboard-user"></i>
                        <span>Class & Section Settings</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/settings/users.php" class="nav-link <?= ($currentPage === 'settings_users') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-user-shield"></i>
                        <span>User & Password Settings</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/settings/backup.php" class="nav-link <?= ($currentPage === 'settings_backup') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-database"></i>
                        <span>Backup & Restore</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/settings/preferences.php" class="nav-link <?= ($currentPage === 'settings_preferences') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-sliders"></i>
                        <span>System Preferences</span>
                    </a>
                </li>
            </ul>

        <?php elseif (is_teacher()): ?>
            <?php
            $currentPage = $activePage ?? '';

            $isStudentAttendanceActive = in_array($currentPage, [
                'attendance_dashboard',
                'attendance_take',
                'attendance_reports',
                'attendance_register'
            ], true);

            $isTeacherAttendanceActive = in_array($currentPage, [
                'teacher_my_attendance',
                'teacher_attendance_register'
            ], true);

            $isTeacherExamActive = in_array($currentPage, [
                'exams_enter_marks',
                'exams_results',
                'exams_report_card'
            ], true);

            $isTeacherTimetableActive = in_array($currentPage, [
                'timetable_class',
                'timetable_teacher'
            ], true);
            ?>

            <!-- TEACHER PORTAL: STUDENT ATTENDANCE -->
            <div class="nav-section-title nav-collapsible-title <?= $isStudentAttendanceActive ? 'active-module open' : ''; ?>" 
                 id="teacherStudentAttendanceToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isStudentAttendanceActive ? 'true' : 'false'; ?>"
                 aria-controls="teacherStudentAttendanceMenu"
                 title="Toggle Student Attendance Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-clipboard-user nav-title-icon"></i>
                    <span>Student Attendance</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isStudentAttendanceActive ? 'rotated' : ''; ?>" id="teacherStudentAttendanceChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isStudentAttendanceActive ? 'expanded' : ''; ?>" 
                id="teacherStudentAttendanceMenu" 
                style="<?= $isStudentAttendanceActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/index.php" class="nav-link <?= ($currentPage === 'attendance_dashboard') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-house-user"></i>
                        <span>My Classes Overview</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/take.php" class="nav-link <?= ($currentPage === 'attendance_take') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-clipboard-check"></i>
                        <span>Mark Student Attendance</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/reports.php" class="nav-link <?= ($currentPage === 'attendance_reports') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chart-pie"></i>
                        <span>Student Attendance Records</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/register.php" class="nav-link <?= ($currentPage === 'attendance_register' && !isset($_GET['history'])) ? 'active' : ''; ?>">
                        <i class="fa-solid fa-table"></i>
                        <span>Monthly Register</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/attendance/register.php?history=1" class="nav-link <?= ($currentPage === 'attendance_register' && isset($_GET['history'])) ? 'active' : ''; ?>">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                        <span>Previous 15 Months</span>
                    </a>
                </li>
            </ul>

            <!-- TEACHER PORTAL: TEACHER ATTENDANCE -->
            <div class="nav-section-title nav-collapsible-title <?= $isTeacherAttendanceActive ? 'active-module open' : ''; ?>" 
                 id="teacherMyAttendanceToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isTeacherAttendanceActive ? 'true' : 'false'; ?>"
                 aria-controls="teacherMyAttendanceMenu"
                 title="Toggle Teacher Attendance Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-user-clock nav-title-icon"></i>
                    <span>Teacher Attendance</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isTeacherAttendanceActive ? 'rotated' : ''; ?>" id="teacherMyAttendanceChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isTeacherAttendanceActive ? 'expanded' : ''; ?>" 
                id="teacherMyAttendanceMenu" 
                style="<?= $isTeacherAttendanceActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/my_attendance.php" class="nav-link <?= ($currentPage === 'teacher_my_attendance') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-id-badge"></i>
                        <span>My Attendance Records</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/teacher_attendance/register.php" class="nav-link <?= ($currentPage === 'teacher_attendance_register') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-table-list"></i>
                        <span>Monthly Teacher Register</span>
                    </a>
                </li>
            </ul>

            <!-- TEACHER PORTAL: EXAM & RESULTS -->
            <div class="nav-section-title nav-collapsible-title <?= $isTeacherExamActive ? 'active-module open' : ''; ?>" 
                 id="teacherExamToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isTeacherExamActive ? 'true' : 'false'; ?>"
                 aria-controls="teacherExamMenu"
                 title="Toggle Exam & Results Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-square-poll-vertical nav-title-icon"></i>
                    <span>Exam & Results</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isTeacherExamActive ? 'rotated' : ''; ?>" id="teacherExamChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isTeacherExamActive ? 'expanded' : ''; ?>" 
                id="teacherExamMenu" 
                style="<?= $isTeacherExamActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/exams/enter_marks.php" class="nav-link <?= ($currentPage === 'exams_enter_marks') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-pen-to-square"></i>
                        <span>Enter Marks</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/exams/results.php" class="nav-link <?= ($currentPage === 'exams_results') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-square-poll-vertical"></i>
                        <span>Student Results</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/exams/report_card.php" class="nav-link <?= ($currentPage === 'exams_report_card') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-id-card"></i>
                        <span>Report Cards</span>
                    </a>
                </li>
            </ul>

            <!-- TEACHER PORTAL: TIMETABLE -->
            <div class="nav-section-title nav-collapsible-title <?= $isTeacherTimetableActive ? 'active-module open' : ''; ?>" 
                 id="teacherTimetableToggle" 
                 role="button" 
                 tabindex="0" 
                 aria-expanded="<?= $isTeacherTimetableActive ? 'true' : 'false'; ?>"
                 aria-controls="teacherTimetableMenu"
                 title="Toggle Timetable Menu">
                <span class="nav-title-label">
                    <i class="fa-solid fa-calendar-days nav-title-icon"></i>
                    <span>Timetable</span>
                </span>
                <i class="fa-solid fa-chevron-down nav-collapse-chevron <?= $isTeacherTimetableActive ? 'rotated' : ''; ?>" id="teacherTimetableChevron"></i>
            </div>
            <ul class="nav-list nav-collapsible-menu <?= $isTeacherTimetableActive ? 'expanded' : ''; ?>" 
                id="teacherTimetableMenu" 
                style="<?= $isTeacherTimetableActive ? 'display: flex;' : 'display: none;'; ?>">
                <li>
                    <a href="<?= BASE_URL; ?>/timetable/teacher_timetable.php" class="nav-link <?= ($currentPage === 'timetable_teacher') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-chalkboard-user"></i>
                        <span>My Timetable</span>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL; ?>/timetable/class_timetable.php" class="nav-link <?= ($currentPage === 'timetable_class') ? 'active' : ''; ?>">
                        <i class="fa-solid fa-table"></i>
                        <span>Class Timetable</span>
                    </a>
                </li>
            </ul>
        <?php endif; ?>

        <div class="nav-section-title">Account</div>
        <ul class="nav-list">
            <?php if (is_teacher()): ?>
            <li>
                <a href="<?= BASE_URL; ?>/settings/users.php" class="nav-link <?= ($currentPage === 'settings_users') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-key"></i>
                    <span>Change Password</span>
                </a>
            </li>
            <?php endif; ?>
            <li>
                <a href="<?= BASE_URL; ?>/logout.php" class="nav-link nav-link-logout">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span>Logout</span>
                </a>
            </li>
        </ul>
    </div>
</aside>
