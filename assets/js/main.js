/* CRUST FOOD - main.js : global helpers */

(function () {
    'use strict';

    // Accessible mobile navigation
    var navToggle = document.querySelector('[data-nav-toggle]');
    var navLinks = document.getElementById('navLinks');

    function setNavOpen(open) {
        if (!navToggle || !navLinks) return;
        navLinks.classList.toggle('open', open);
        navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        navToggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
    }

    if (navToggle && navLinks) {
        navToggle.addEventListener('click', function () {
            setNavOpen(navToggle.getAttribute('aria-expanded') !== 'true');
        });
        navLinks.addEventListener('click', function (event) {
            if (event.target.closest('a')) setNavOpen(false);
        });
        document.addEventListener('click', function (event) {
            if (!navLinks.contains(event.target) && !navToggle.contains(event.target)) setNavOpen(false);
        });
    }

    // Sidebar toggle (mobile)
    var toggle = document.getElementById('sidebarToggle');
    var sidebar = document.getElementById('crustSidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var closeBtn = document.getElementById('sidebarClose');

    function setSidebarOpen(open) {
        if (!sidebar) return;
        sidebar.classList.toggle('open', open);
        if (overlay) {
            overlay.classList.toggle('show', open);
            overlay.setAttribute('aria-hidden', open ? 'false' : 'true');
        }
        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.setAttribute('aria-label', open ? 'Close admin navigation' : 'Open admin navigation');
        }

        if (window.matchMedia('(max-width: 992px)').matches) {
            sidebar.setAttribute('aria-hidden', open ? 'false' : 'true');
            sidebar.inert = !open;
        } else {
            sidebar.removeAttribute('aria-hidden');
            sidebar.inert = false;
        }
    }

    function closeSidebar(restoreFocus) {
        setSidebarOpen(false);
        if (restoreFocus && toggle) toggle.focus();
    }

    if (toggle) toggle.addEventListener('click', function () {
        setSidebarOpen(toggle.getAttribute('aria-expanded') !== 'true');
    });
    if (closeBtn) closeBtn.addEventListener('click', function () { closeSidebar(true); });
    if (overlay) overlay.addEventListener('click', function () { closeSidebar(true); });
    if (sidebar) {
        sidebar.addEventListener('click', function (event) {
            if (event.target.closest('a') && window.matchMedia('(max-width: 992px)').matches) {
                closeSidebar(false);
            }
        });
        setSidebarOpen(false);
    }
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            setNavOpen(false);
            if (sidebar && sidebar.classList.contains('open')) closeSidebar(true);
        }
    });
    window.addEventListener('resize', function () {
        if (sidebar && !window.matchMedia('(max-width: 992px)').matches) setSidebarOpen(false);
    });

    // Consistent submit feedback and duplicate-submission prevention.
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function () {
            if (form.dataset.submitting === 'true') return;
            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');
            var submitButtons = form.querySelectorAll('[type="submit"]');
            submitButtons.forEach(function (button) {
                if (button.disabled) return;
                button.disabled = true;
                button.dataset.originalLabel = button.innerHTML;
                var spinner = document.createElement('span');
                spinner.className = 'spinner-border spinner-border-sm me-2';
                spinner.setAttribute('aria-hidden', 'true');
                button.innerHTML = '';
                button.appendChild(spinner);
                button.appendChild(document.createTextNode('Please wait...'));
            });
        });
    });

    // Password visibility controls
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('aria-controls'));
            if (!input) return;
            var visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-pressed', visible ? 'true' : 'false');
            button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            var icon = button.querySelector('i');
            if (icon) icon.className = visible ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
        });
    });

    // Auto-dismiss alerts
    document.querySelectorAll('.alert-dismissible:not(.alert-danger)').forEach(function (a) {
        setTimeout(function () {
            if (window.bootstrap && a.isConnected) {
                window.bootstrap.Alert.getOrCreateInstance(a).close();
            }
        }, 8000);
    });

    // Confirm delete actions
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!confirm(el.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    });

    // Auto-format currency inputs handled in validation.js
})();

/* ---------- Toast helper ---------- */
function crustToast(message, type) {
    type = type || 'success';
    var t = document.createElement('div');
    t.className = 'toast-crust' + (type === 'error' ? ' error' : '');
    t.setAttribute('role', type === 'error' ? 'alert' : 'status');
    t.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');
    var icon = document.createElement('i');
    icon.className = 'fa-solid fa-' + (type === 'error' ? 'circle-xmark' : 'circle-check') + ' me-2';
    icon.setAttribute('aria-hidden', 'true');
    var text = document.createElement('span');
    text.textContent = message;
    t.appendChild(icon);
    t.appendChild(text);
    document.body.appendChild(t);
    setTimeout(function () { t.style.opacity = '0'; t.style.transform = 'translateX(120%)'; }, 3500);
    setTimeout(function () { t.remove(); }, 4000);
}

/* ---------- AJAX helper ---------- */
function crustFetch(url, options) {
    options = options || {};
    options.headers = options.headers || {};
    if (options.body && !(options.body instanceof FormData)) {
        options.headers['Content-Type'] = 'application/x-www-form-urlencoded';
    }
    return fetch(url, options).then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    });
}
