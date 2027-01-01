/**
 * HomeServices - Client-side Interactive JavaScript
 * Premium Urban Company-inspired UI Interactions
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Initialize Bootstrap Tooltips
    const tooltips = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltips.forEach(function (el) {
        new bootstrap.Tooltip(el);
    });

    // 2. Auto dismiss flash notification alerts
    const alerts = document.querySelectorAll('.alert-dismissible');
    alerts.forEach(function (alertEl) {
        setTimeout(function () {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alertEl);
            if (bsAlert) bsAlert.close();
        }, 5000);
    });

    // 3. Location Selector Synchronizer
    const locationSelects = document.querySelectorAll('select[name="location"]');
    const savedLocation = localStorage.getItem('homeservices_user_location');

    if (savedLocation) {
        locationSelects.forEach(function (sel) {
            sel.value = savedLocation;
        });
        const locDisplay = document.getElementById('selectedLocationDisplay');
        if (locDisplay) locDisplay.textContent = savedLocation + ', NCR';
    }

    locationSelects.forEach(function (sel) {
        sel.addEventListener('change', function () {
            const chosen = this.value;
            localStorage.setItem('homeservices_user_location', chosen);
            locationSelects.forEach(s => s.value = chosen);
            const locDisplay = document.getElementById('selectedLocationDisplay');
            if (locDisplay) locDisplay.textContent = chosen;
        });
    });

    // 4. Smooth Anchor Scrolling
    document.querySelectorAll('a[href^="#"]').forEach(function (anchor) {
        anchor.addEventListener('click', function (e) {
            const targetId = this.getAttribute('href');
            if (targetId && targetId !== '#' && document.querySelector(targetId)) {
                e.preventDefault();
                document.querySelector(targetId).scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });

    // 5. Password Visibility Toggle
    document.querySelectorAll('.toggle-password-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = this.getAttribute('data-target');
            const input = document.getElementById(targetId);
            const icon = this.querySelector('i');
            if (input) {
                if (input.type === 'password') {
                    input.type = 'text';
                    if (icon) icon.className = 'bi bi-eye-slash';
                } else {
                    input.type = 'password';
                    if (icon) icon.className = 'bi bi-eye';
                }
            }
        });
    });
});

/**
 * Debounce helper for search inputs
 */
function debounce(fn, delay = 250) {
    let timer;
    return function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), delay);
    };
}
