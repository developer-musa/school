/**
 * School Management System - Main JavaScript File
 */

document.addEventListener('DOMContentLoaded', () => {
    // --------------------------------------------------------------------------
    // 1. Mobile Sidebar Toggle & Close
    // --------------------------------------------------------------------------
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarClose = document.getElementById('sidebarClose');
    const sidebar = document.getElementById('sidebar');

    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            sidebar.classList.toggle('show');
        });

        if (sidebarClose) {
            sidebarClose.addEventListener('click', (e) => {
                e.stopPropagation();
                sidebar.classList.remove('show');
            });
        }

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 992 && sidebar.classList.contains('show')) {
                if (!sidebar.contains(e.target) && e.target !== sidebarToggle && (!sidebarClose || !sidebarClose.contains(e.target))) {
                    sidebar.classList.remove('show');
                }
            }
        });
    }

    // --------------------------------------------------------------------------
    // 2. Student Photo Upload Live Preview
    // --------------------------------------------------------------------------
    const photoInput = document.getElementById('student_photo');
    const photoPreview = document.getElementById('photoPreview');
    const photoPlaceholder = document.getElementById('photoPlaceholder');

    if (photoInput && photoPreview) {
        photoInput.addEventListener('change', function () {
            const file = this.files[0];
            if (file) {
                // Check file size (max 2MB = 2 * 1024 * 1024 bytes)
                if (file.size > 2 * 1024 * 1024) {
                    alert('Image file size must not exceed 2MB.');
                    this.value = '';
                    return;
                }

                // Check file type
                const validTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/jpg'];
                if (!validTypes.includes(file.type)) {
                    alert('Please choose a valid image file (JPG, PNG, or WEBP).');
                    this.value = '';
                    return;
                }

                const reader = new FileReader();
                reader.onload = function (e) {
                    photoPreview.src = e.target.result;
                    photoPreview.style.display = 'block';
                    if (photoPlaceholder) {
                        photoPlaceholder.style.display = 'none';
                    }
                };
                reader.readAsDataURL(file);
            }
        });
    }

    // --------------------------------------------------------------------------
    // 3. Auto-hide Flash Alerts After 5 Seconds
    // --------------------------------------------------------------------------
    const flashAlerts = document.querySelectorAll('.alert-dismissible');
    flashAlerts.forEach((alert) => {
        setTimeout(() => {
            alert.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
            alert.style.opacity = '0';
            alert.style.transform = 'translateY(-10px)';
            setTimeout(() => alert.remove(), 400);
        }, 5000);
    });
    // --------------------------------------------------------------------------
    // 4. Ensure In-App Navigation Remains in Current Tab (Single-Tab Experience)
    // --------------------------------------------------------------------------
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a');
        if (!link) return;

        const href = link.getAttribute('href');
        if (!href || href === '#' || href.startsWith('javascript:')) return;

        // If link has target="_blank", ensure internal application links open in same tab
        const target = link.getAttribute('target');
        if (target && target.toLowerCase() === '_blank') {
            const isMailOrTel = href.startsWith('mailto:') || href.startsWith('tel:');
            const isFullHttp = href.startsWith('http://') || href.startsWith('https://');
            const isInternalHttp = isFullHttp && (
                (typeof window.BASE_URL === 'string' && href.startsWith(window.BASE_URL)) ||
                href.startsWith(window.location.origin)
            );

            if (!isMailOrTel && (!isFullHttp || isInternalHttp)) {
                link.removeAttribute('target');
                link.target = '_self';
            }
        }
    });

    // --------------------------------------------------------------------------
    // 5. Accordion Collapsible Sidebar Modules
    // --------------------------------------------------------------------------
    const collapsibleTitles = document.querySelectorAll('.sidebar-nav .nav-collapsible-title');

    collapsibleTitles.forEach((title) => {
        const targetId = title.getAttribute('aria-controls');
        const menu = targetId ? document.getElementById(targetId) : title.nextElementSibling;
        const chevron = title.querySelector('.nav-collapse-chevron');

        function toggleModule() {
            if (!menu) return;

            const isCurrentlyOpen = menu.classList.contains('expanded') || 
                                    menu.style.display === 'flex' || 
                                    menu.style.display === 'block';

            if (isCurrentlyOpen) {
                // Clicking an already-expanded module title collapses it
                menu.style.display = 'none';
                menu.classList.remove('expanded');
                title.classList.remove('open');
                title.setAttribute('aria-expanded', 'false');
                if (chevron) {
                    chevron.classList.remove('rotated');
                }
            } else {
                // Accordion behavior: collapse all other modules before expanding this one
                collapsibleTitles.forEach((otherTitle) => {
                    if (otherTitle !== title) {
                        const otherTargetId = otherTitle.getAttribute('aria-controls');
                        const otherMenu = otherTargetId ? document.getElementById(otherTargetId) : otherTitle.nextElementSibling;
                        const otherChevron = otherTitle.querySelector('.nav-collapse-chevron');

                        if (otherMenu) {
                            otherMenu.style.display = 'none';
                            otherMenu.classList.remove('expanded');
                        }
                        otherTitle.classList.remove('open');
                        otherTitle.setAttribute('aria-expanded', 'false');
                        if (otherChevron) {
                            otherChevron.classList.remove('rotated');
                        }
                    }
                });

                // Expand clicked module
                menu.style.display = 'flex';
                menu.classList.add('expanded');
                title.classList.add('open');
                title.setAttribute('aria-expanded', 'true');
                if (chevron) {
                    chevron.classList.add('rotated');
                }
            }
        }

        title.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            toggleModule();
        });

        // Accessibility: allow Enter and Space key activation
        title.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                e.stopPropagation();
                toggleModule();
            }
        });
    });
});

// --------------------------------------------------------------------------
// 5. Modal & Delete Helper (Global function for onclick events)
// --------------------------------------------------------------------------
let studentIdToDelete = null;

function confirmDelete(id, name) {
    studentIdToDelete = id;
    const modal = document.getElementById('deleteModal');
    const nameSpan = document.getElementById('deleteStudentName');
    const deleteIdInput = document.getElementById('deleteStudentIdInput');

    if (nameSpan) {
        nameSpan.textContent = name;
    }
    if (deleteIdInput) {
        deleteIdInput.value = id;
    }

    if (modal) {
        modal.style.display = 'flex';
    }
}

function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    if (modal) {
        modal.style.display = 'none';
    }
    studentIdToDelete = null;
}

// Close modal when clicking on overlay backdrop
window.addEventListener('click', (e) => {
    const modal = document.getElementById('deleteModal');
    if (e.target === modal) {
        closeDeleteModal();
    }
});
