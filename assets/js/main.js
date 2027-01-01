/**
 * HomeServices - Core Client JavaScript Library
 * Premium Interactivity, AJAX Helpers & UI Enhancements
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Initialize Bootstrap Tooltips & Popovers
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // 2. Auto-dismiss Flash Alerts after 6 seconds
    const flashAlerts = document.querySelectorAll('.flash-messages-container .alert');
    flashAlerts.forEach(alertEl => {
        setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alertEl);
            bsAlert.close();
        }, 6000);
    });

    // 3. Password Show/Hide Toggle Button
    const passwordToggles = document.querySelectorAll('.toggle-password-btn');
    passwordToggles.forEach(btn => {
        btn.addEventListener('click', function () {
            const targetInputId = this.getAttribute('data-target');
            const input = document.getElementById(targetInputId);
            const icon = this.querySelector('i');
            if (input) {
                if (input.type === 'password') {
                    input.type = 'text';
                    if (icon) {
                        icon.classList.remove('bi-eye');
                        icon.classList.add('bi-eye-slash');
                    }
                } else {
                    input.type = 'password';
                    if (icon) {
                        icon.classList.remove('bi-eye-slash');
                        icon.classList.add('bi-eye');
                    }
                }
            }
        });
    });

    // 4. Image Upload Preview Helper
    const imageUploadInputs = document.querySelectorAll('input[type="file"][data-preview-target]');
    imageUploadInputs.forEach(input => {
        input.addEventListener('change', function () {
            const targetSelector = this.getAttribute('data-preview-target');
            const previewEl = document.querySelector(targetSelector);
            if (previewEl && this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    previewEl.src = e.target.result;
                    previewEl.classList.remove('d-none');
                };
                reader.readAsDataURL(this.files[0]);
            }
        });
    });

    // 5. Generic Action Confirmation Dialogue
    const confirmButtons = document.querySelectorAll('[data-confirm]');
    confirmButtons.forEach(btn => {
        btn.addEventListener('click', function (e) {
            const message = this.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            if (!confirm(message)) {
                e.preventDefault();
                return false;
            }
        });
    });
});

/**
 * Debounce helper for instant search / inputs
 */
function debounce(func, wait = 300) {
    let timeout;
    return function (...args) {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), wait);
    };
}
