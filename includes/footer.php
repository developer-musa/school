        </main>
    </div>
</div>

<!-- Global Delete Confirmation Modal (Hidden by default) -->
<div class="modal-overlay" id="deleteModal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-box">
        <div class="modal-icon-danger">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h3 class="modal-title">Confirm Deletion</h3>
        <p class="modal-desc">
            Are you sure you want to delete student <strong id="deleteStudentName"></strong>? This action will permanently remove the record and photo and cannot be undone.
        </p>
        <form method="POST" action="<?= BASE_URL; ?>/students/delete.php" id="deleteStudentForm">
            <input type="hidden" name="id" id="deleteStudentIdInput" value="">
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">Cancel</button>
                <button type="submit" class="btn btn-danger">
                    <i class="fa-solid fa-trash"></i> Yes, Delete
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Student Selector & Main Javascript -->
<script src="<?= BASE_URL; ?>/assets/js/student-selector.js?v=<?= defined('BASE_PATH') && file_exists(BASE_PATH . '/assets/js/student-selector.js') ? filemtime(BASE_PATH . '/assets/js/student-selector.js') : time(); ?>"></script>
<script src="<?= BASE_URL; ?>/assets/js/script.js?v=<?= defined('BASE_PATH') && file_exists(BASE_PATH . '/assets/js/script.js') ? filemtime(BASE_PATH . '/assets/js/script.js') : time(); ?>"></script>
</body>
</html>
