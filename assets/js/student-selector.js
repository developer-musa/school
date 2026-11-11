/**
 * Searchable Student Selector Component
 * Renders database-backed student search with a horizontal row layout directly below the search field,
 * matching the user's reference design with serial number, circular photo, bold name, class,
 * circular section badge, student ID, and formatted admission date.
 */
class SearchableStudentSelector {
    constructor(options) {
        this.container = typeof options.container === 'string' 
            ? document.querySelector(options.container) 
            : options.container;

        if (!this.container) {
            console.error('SearchableStudentSelector: Container element not found.');
            return;
        }

        this.inputName = options.inputName || 'student_id';
        this.inputId = options.inputId || 'student_id';
        this.placeholder = options.placeholder || 'Search student by name or ID...';
        this.classFilterElement = options.classFilterElement || null;
        this.sectionFilterElement = options.sectionFilterElement || null;
        this.duesOnly = Boolean(options.duesOnly);
        this.required = options.required !== false;
        this.onSelect = options.onSelect || function() {};
        this.onClear = options.onClear || function() {};

        // Dynamically resolve API endpoint
        let resolvedApi = options.apiUrl;
        if (!resolvedApi) {
            if (typeof window.BASE_URL === 'string' && window.BASE_URL.length > 0) {
                resolvedApi = window.BASE_URL.replace(/\/+$/, '') + '/fees/get_students_by_class.php';
            } else {
                const path = window.location.pathname;
                if (path.includes('/fees/')) {
                    resolvedApi = 'get_students_by_class.php';
                } else if (path.includes('/school/')) {
                    resolvedApi = '/school/fees/get_students_by_class.php';
                } else {
                    resolvedApi = '/fees/get_students_by_class.php';
                }
            }
        }
        this.apiUrl = resolvedApi;

        this.matchingStudents = [];
        this.selectedStudent = null;
        this.isLoading = false;

        this.buildUI();
        this.bindEvents();

        // If an initial student ID was provided
        if (options.initialStudent) {
            this.setStudent(options.initialStudent, false);
        } else if (options.initialStudentId) {
            this.fetchStudentById(options.initialStudentId);
        }
    }

    buildUI() {
        this.container.classList.add('ssp-container');
        this.container.innerHTML = `
            <!-- Search Field & Search Button -->
            <div class="ssp-search-box">
                <div class="ssp-input-group">
                    <div class="ssp-input-wrapper">
                        <i class="fa-solid fa-user-graduate ssp-search-icon"></i>
                        <input type="text" 
                               class="form-control ssp-search-input" 
                               placeholder="${this.escapeHtml(this.placeholder)}" 
                               autocomplete="off" 
                               spellcheck="false"
                               aria-label="${this.escapeHtml(this.placeholder)}">
                        <button type="button" class="ssp-clear-btn" title="Clear search input" aria-label="Clear search input">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                        <span class="ssp-spinner" title="Searching database...">
                            <i class="fa-solid fa-circle-notch fa-spin"></i>
                        </span>
                    </div>
                    <button type="button" class="btn btn-primary ssp-search-btn" title="Click to search students">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <span>Search</span>
                    </button>
                </div>

                <!-- Direct In-Page Results Panel (Appears directly below search input) -->
                <div class="ssp-results-panel" style="display: none;"></div>
            </div>

            <!-- Selected Student Card (Shown after a student is selected) -->
            <div class="ssp-selected-box" style="display: none;">
                <div class="ssp-selected-left">
                    <div class="ssp-selected-avatar">
                        <span class="ssp-avatar-initial">S</span>
                    </div>
                    <div class="ssp-selected-info">
                        <div class="ssp-selected-title">
                            <span class="ssp-selected-name">-</span>
                            <span class="badge ssp-selected-id-badge">ID #-</span>
                            <span class="badge badge-primary ssp-selected-class-badge">-</span>
                            <span class="ssp-section-circle ssp-selected-sec-badge">A</span>
                            <span class="badge badge-info ssp-selected-roll-badge">Roll: -</span>
                        </div>
                        <div class="ssp-selected-sub">
                            <span class="ssp-selected-father"><i class="fa-solid fa-user"></i> Father: <span>-</span></span>
                            <span class="ssp-selected-date"><i class="fa-regular fa-calendar-days"></i> Admitted: <span>-</span></span>
                            <span class="ssp-selected-dues-tag"></span>
                        </div>
                    </div>
                </div>
                <button type="button" class="ssp-change-btn" title="Change selected student">
                    <i class="fa-solid fa-arrows-rotate"></i> Change Student
                </button>
            </div>

            <!-- Hidden Form Field preserving the actual student database ID -->
            <input type="hidden" name="${this.inputName}" id="${this.inputId}" value="" ${this.required ? 'required' : ''}>
        `;

        this.searchBox = this.container.querySelector('.ssp-search-box');
        this.searchInput = this.container.querySelector('.ssp-search-input');
        this.searchBtn = this.container.querySelector('.ssp-search-btn');
        this.clearBtn = this.container.querySelector('.ssp-clear-btn');
        this.spinner = this.container.querySelector('.ssp-spinner');
        this.resultsPanel = this.container.querySelector('.ssp-results-panel');
        this.selectedBox = this.container.querySelector('.ssp-selected-box');
        this.hiddenInput = this.container.querySelector('input[type="hidden"]');

        this.avatarContainer = this.container.querySelector('.ssp-selected-avatar');
        this.selectedName = this.container.querySelector('.ssp-selected-name');
        this.selectedIdBadge = this.container.querySelector('.ssp-selected-id-badge');
        this.selectedClassBadge = this.container.querySelector('.ssp-selected-class-badge');
        this.selectedSecBadge = this.container.querySelector('.ssp-selected-sec-badge');
        this.selectedRollBadge = this.container.querySelector('.ssp-selected-roll-badge');
        this.selectedFather = this.container.querySelector('.ssp-selected-father span');
        this.selectedDate = this.container.querySelector('.ssp-selected-date span');
        this.selectedDuesTag = this.container.querySelector('.ssp-selected-dues-tag');
        this.changeBtn = this.container.querySelector('.ssp-change-btn');
    }

    bindEvents() {
        // 1. Search button click
        this.searchBtn.addEventListener('click', (e) => {
            e.preventDefault();
            this.executeSearch();
        });

        // 2. Enter key triggers Search
        this.searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                this.executeSearch();
            }
        });

        // 3. Clear button
        this.searchInput.addEventListener('input', () => {
            const val = this.searchInput.value;
            this.clearBtn.style.display = val.length > 0 ? 'inline-flex' : 'none';
        });

        this.clearBtn.addEventListener('click', () => {
            this.searchInput.value = '';
            this.clearBtn.style.display = 'none';
            this.hideResults();
            this.searchInput.focus();
        });

        // 4. Change Student button
        this.changeBtn.addEventListener('click', () => {
            this.clearSelection(true);
        });

        // 5. Linked Class filter changes
        if (this.classFilterElement) {
            this.classFilterElement.addEventListener('change', () => {
                const clsVal = this.classFilterElement.value;
                if (this.selectedStudent && clsVal && this.selectedStudent.class !== clsVal) {
                    this.clearSelection(false);
                }
                const currentQuery = this.searchInput.value.trim();
                if (currentQuery.length > 0) {
                    this.executeSearch();
                }
            });
        }

        // 6. Linked Section filter changes
        if (this.sectionFilterElement) {
            this.sectionFilterElement.addEventListener('change', () => {
                const secVal = this.sectionFilterElement.value;
                if (this.selectedStudent && secVal && this.selectedStudent.section !== secVal) {
                    this.clearSelection(false);
                }
                const currentQuery = this.searchInput.value.trim();
                if (currentQuery.length > 0) {
                    this.executeSearch();
                }
            });
        }
    }

    executeSearch() {
        const query = this.searchInput.value.trim();

        if (query === '') {
            // Do not display misleading results when search field is empty
            this.resultsPanel.innerHTML = `
                <div class="ssp-no-results-card">
                    <i class="fa-solid fa-magnifying-glass" style="color: var(--primary);"></i>
                    <h4>Search Student</h4>
                    <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0;">
                        Please enter a student name or Student ID (e.g. Musa or 1) and click <strong>Search</strong>.
                    </p>
                </div>
            `;
            this.resultsPanel.style.display = 'block';
            return;
        }

        this.showLoading(true);

        let url = `${this.apiUrl}?search=${encodeURIComponent(query)}`;
        if (this.classFilterElement && this.classFilterElement.value) {
            url += `&class=${encodeURIComponent(this.classFilterElement.value)}`;
        }
        if (this.sectionFilterElement && this.sectionFilterElement.value) {
            url += `&section=${encodeURIComponent(this.sectionFilterElement.value)}`;
        }
        if (this.duesOnly) {
            url += `&dues_only=1`;
        }

        fetch(url)
            .then(res => {
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                return res.json();
            })
            .then(data => {
                this.showLoading(false);
                this.matchingStudents = Array.isArray(data) ? data : [];
                this.renderResults(query);
            })
            .catch(err => {
                console.error('Error fetching students:', err);
                this.showLoading(false);
                this.resultsPanel.innerHTML = `
                    <div class="ssp-no-results-card" style="border-color: #fecaca; background: #fff5f5;">
                        <i class="fa-solid fa-triangle-exclamation" style="color: var(--danger);"></i>
                        <h4 style="color: var(--danger);">Search Error</h4>
                        <p style="font-size: 0.85rem; color: var(--text-muted); margin: 0;">
                            Could not connect to database. Please check your connection and try again.
                        </p>
                    </div>
                `;
                this.resultsPanel.style.display = 'block';
            });
    }

    renderResults(query) {
        if (this.matchingStudents.length === 0) {
            let msg = `No student matching "<strong>${this.escapeHtml(query)}</strong>" was found in the database.`;
            if (this.classFilterElement && this.classFilterElement.value) {
                msg += ` (Filtered by ${this.escapeHtml(this.classFilterElement.value)})`;
            }

            this.resultsPanel.innerHTML = `
                <div class="ssp-no-results-card">
                    <i class="fa-solid fa-user-slash"></i>
                    <h4>No student found</h4>
                    <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0;">${msg}</p>
                </div>
            `;
            this.resultsPanel.style.display = 'block';
            return;
        }

        const countText = `${this.matchingStudents.length} Matching Student${this.matchingStudents.length > 1 ? 's' : ''}`;
        let html = `
            <div class="ssp-results-panel-header">
                <span>Matching Students Found</span>
                <span class="badge badge-info" style="font-size: 0.72rem; font-weight: 700;">${countText}</span>
            </div>
            <div class="ssp-rows-container">
        `;

        this.matchingStudents.forEach((st, idx) => {
            const sn = idx + 1;
            const avatarChar = (st.student_name && st.student_name.trim().length > 0) 
                ? st.student_name.trim()[0].toUpperCase() 
                : 'S';

            const photoHtml = st.photo_url 
                ? `<img src="${this.escapeHtml(st.photo_url)}" alt="${this.escapeHtml(st.student_name)}" class="ssp-student-avatar">` 
                : `<span class="ssp-avatar-initial">${avatarChar}</span>`;

            const sectionChar = st.section ? st.section.toUpperCase() : 'A';
            const admDate = st.admission_date_formatted || 'N/A';

            html += `
                <div class="ssp-student-row" data-index="${idx}" role="button" tabindex="0">
                    <!-- 1. Serial Number on the left -->
                    <div class="ssp-col-sn">${sn}</div>

                    <!-- 2. Circular Profile Photo -->
                    <div class="ssp-col-photo">
                        ${photoHtml}
                    </div>

                    <!-- 3. Student Name in Bold -->
                    <div class="ssp-col-name">
                        <strong class="ssp-student-name">${this.highlightMatch(st.student_name, query)}</strong>
                        <span class="ssp-student-sub">${st.father_name ? 'S/O: ' + this.escapeHtml(st.father_name) : (st.roll_number ? 'Roll: ' + this.escapeHtml(st.roll_number) : '')}</span>
                    </div>

                    <!-- 4. Class Name -->
                    <div class="ssp-col-class">
                        <span>${this.escapeHtml(st.class)}</span>
                    </div>

                    <!-- 5. Section displayed in small circular badge -->
                    <div class="ssp-col-section" title="Section ${sectionChar}">
                        <span class="ssp-section-circle">${sectionChar}</span>
                    </div>

                    <!-- 6. Student ID -->
                    <div class="ssp-col-id">
                        <span class="ssp-id-badge">ID: #${st.id}</span>
                    </div>

                    <!-- 7. Admission date formatted like "Sep 04, 2026" -->
                    <div class="ssp-col-date" title="Admission Date">
                        <i class="fa-regular fa-calendar-days"></i>
                        <span>${admDate}</span>
                    </div>

                    <!-- 8. Select Button -->
                    <div class="ssp-col-action">
                        <button type="button" class="btn btn-sm btn-primary ssp-select-btn" data-index="${idx}">
                            <i class="fa-solid fa-check"></i> Select
                        </button>
                    </div>
                </div>
            `;
        });

        html += `</div>`;
        this.resultsPanel.innerHTML = html;
        this.resultsPanel.style.display = 'block';

        // Attach click listeners to rows and buttons
        const rows = this.resultsPanel.querySelectorAll('.ssp-student-row');
        rows.forEach(row => {
            row.addEventListener('click', () => {
                const index = parseInt(row.getAttribute('data-index'), 10);
                if (this.matchingStudents[index]) {
                    this.setStudent(this.matchingStudents[index], true);
                }
            });

            row.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const index = parseInt(row.getAttribute('data-index'), 10);
                    if (this.matchingStudents[index]) {
                        this.setStudent(this.matchingStudents[index], true);
                    }
                }
            });
        });
    }

    setStudent(student, triggerChange = true) {
        if (!student || !student.id) return;

        this.selectedStudent = student;
        this.hiddenInput.value = student.id;

        // Render Selected Student Card
        const avatarChar = (student.student_name && student.student_name.trim().length > 0) 
            ? student.student_name.trim()[0].toUpperCase() 
            : 'S';

        if (student.photo_url) {
            this.avatarContainer.innerHTML = 
                `<img src="${this.escapeHtml(student.photo_url)}" alt="${this.escapeHtml(student.student_name)}" style="width:100%; height:100%; object-fit:cover; border-radius:50%;">`;
        } else {
            this.avatarContainer.innerHTML = 
                `<span class="ssp-avatar-initial">${avatarChar}</span>`;
        }

        this.selectedName.textContent = student.student_name || 'Unknown Student';
        this.selectedIdBadge.textContent = `ID #${student.id}`;
        this.selectedClassBadge.textContent = student.class || '';
        this.selectedSecBadge.textContent = (student.section || 'A').toUpperCase();
        this.selectedRollBadge.textContent = `Roll: ${student.roll_number || 'N/A'}`;
        this.selectedFather.textContent = student.father_name || 'N/A';
        this.selectedDate.textContent = student.admission_date_formatted || 'N/A';

        if (student.total_due_amount > 0) {
            this.selectedDuesTag.innerHTML = `
                <span class="badge badge-danger" style="font-size: 0.75rem; padding: 3px 8px;">
                    <i class="fa-solid fa-triangle-exclamation"></i> Outstanding Due: Rs. ${parseFloat(student.total_due_amount).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}
                </span>
            `;
        } else {
            this.selectedDuesTag.innerHTML = `
                <span class="badge badge-success" style="font-size: 0.75rem; padding: 3px 8px;">
                    <i class="fa-solid fa-circle-check"></i> Fee Settled
                </span>
            `;
        }

        // Synchronize class dropdown if linked
        if (this.classFilterElement && student.class && this.classFilterElement.value !== student.class) {
            for (let i = 0; i < this.classFilterElement.options.length; i++) {
                if (this.classFilterElement.options[i].value === student.class) {
                    this.classFilterElement.selectedIndex = i;
                    break;
                }
            }
        }

        // Hide search box and results, show selected card
        this.searchBox.style.display = 'none';
        this.hideResults();
        this.selectedBox.style.display = 'flex';

        // Dispatch DOM change event on hidden input so dependent forms/calculations fire
        if (triggerChange) {
            this.hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (typeof this.onSelect === 'function') {
            this.onSelect(student);
        }
    }

    clearSelection(focusSearch = true) {
        this.selectedStudent = null;
        this.hiddenInput.value = '';

        this.selectedBox.style.display = 'none';
        this.searchBox.style.display = 'block';
        this.hideResults();

        if (focusSearch) {
            this.searchInput.value = '';
            this.clearBtn.style.display = 'none';
            this.searchInput.focus();
        }

        this.hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));

        if (typeof this.onClear === 'function') {
            this.onClear();
        }
    }

    fetchStudentById(studentId) {
        this.showLoading(true);
        fetch(`${this.apiUrl}?student_id=${encodeURIComponent(studentId)}`)
            .then(res => res.json())
            .then(data => {
                this.showLoading(false);
                if (Array.isArray(data) && data.length > 0) {
                    this.setStudent(data[0], false);
                }
            })
            .catch(err => {
                console.error('Error fetching student by ID:', err);
                this.showLoading(false);
            });
    }

    hideResults() {
        this.resultsPanel.style.display = 'none';
        this.resultsPanel.innerHTML = '';
        this.matchingStudents = [];
    }

    showLoading(isLoading) {
        this.isLoading = isLoading;
        if (this.spinner) {
            this.spinner.style.display = isLoading ? 'inline-block' : 'none';
        }
        if (this.searchBtn) {
            this.searchBtn.disabled = isLoading;
        }
    }

    highlightMatch(text, query) {
        if (!text) return '';
        if (!query) return this.escapeHtml(text);

        const escaped = this.escapeHtml(text);
        const qEsc = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const regex = new RegExp(`(${qEsc})`, 'gi');
        return escaped.replace(regex, '<mark style="background:#fef08a; color:#713f12; padding:0 2px; border-radius:2px; font-weight:700;">$1</mark>');
    }

    escapeHtml(str) {
        if (typeof str !== 'string') return '';
        return str
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
}

// Global initialization helper
window.initSearchableStudentSelector = function(options) {
    return new SearchableStudentSelector(options);
};
