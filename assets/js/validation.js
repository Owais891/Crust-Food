/* CRUST FOOD - validation.js : client-side form validation */
(function () {
    'use strict';

    function showError(field, msg) {
        var el = document.querySelector('[data-error-for="' + field + '"]');
        if (el) {
            if (!el.id) el.id = field + '-error';
            el.textContent = msg;
            el.style.display = 'block';
            el.setAttribute('aria-live', 'polite');
        }
        var input = document.querySelector('[name="' + field + '"]');
        if (input) {
            input.classList.add('is-invalid');
            input.setAttribute('aria-invalid', 'true');
            if (el && el.id) input.setAttribute('aria-describedby', el.id);
        }
    }
    function clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(function (i) {
            i.classList.remove('is-invalid');
            i.removeAttribute('aria-invalid');
            var errorId = i.getAttribute('aria-describedby');
            var error = errorId ? document.getElementById(errorId) : null;
            if (error && error.hasAttribute('data-error-for')) i.removeAttribute('aria-describedby');
        });
        form.querySelectorAll('[data-error-for]').forEach(function (e) { e.style.display = 'none'; e.textContent = ''; });
    }

    document.querySelectorAll('form[data-validate]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.submitting === 'true') {
                e.preventDefault();
                return;
            }
            clearErrors(form);
            var ok = true;
            var firstInvalid = null;
            form.querySelectorAll('[data-rules]').forEach(function (input) {
                if (input.disabled || input.getClientRects().length === 0) return;
                var rules = input.getAttribute('data-rules').split('|');
                var name = input.getAttribute('name');
                var val = (input.value || '').trim();
                var fieldError = '';
                rules.forEach(function (rule) {
                    if (fieldError) return;
                    if (rule === 'required' && !val) {
                        fieldError = 'This field is required.';
                    } else if (rule.indexOf('min:') === 0) {
                        var min = parseInt(rule.split(':')[1], 10);
                        if (val && val.length < min) fieldError = 'Must be at least ' + min + ' characters.';
                    } else if (rule.indexOf('max:') === 0) {
                        var max = parseInt(rule.split(':')[1], 10);
                        if (val && val.length > max) fieldError = 'Must not exceed ' + max + ' characters.';
                    } else if (rule === 'email' && val) {
                        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) fieldError = 'Enter a valid email address.';
                    } else if (rule === 'number' && val) {
                        if (isNaN(parseFloat(val))) fieldError = 'Enter a number.';
                    } else if (rule === 'phone' && val) {
                        if (!/^[0-9+\-\s()]{7,20}$/.test(val)) fieldError = 'Enter a valid phone number.';
                    } else if (rule.indexOf('match:') === 0 && val) {
                        var other = document.getElementById(rule.split(':')[1]);
                        if (other && input.value !== other.value) fieldError = 'The values do not match.';
                    }
                });
                if (fieldError) {
                    showError(name, fieldError);
                    if (!firstInvalid) firstInvalid = input;
                    ok = false;
                }
            });
            if (!ok) {
                e.preventDefault();
                if (firstInvalid) firstInvalid.focus();
                return;
            }

            if (form.hasAttribute('data-disable-on-submit')) {
                form.dataset.submitting = 'true';
                var submitButton = form.querySelector('button[type="submit"], input[type="submit"]');
                if (submitButton) {
                    submitButton.disabled = true;
                    submitButton.setAttribute('aria-busy', 'true');
                    if (submitButton.tagName === 'BUTTON') {
                        submitButton.textContent = form.getAttribute('data-submitting-label') || 'Submitting...';
                    } else {
                        submitButton.value = form.getAttribute('data-submitting-label') || 'Submitting...';
                    }
                }
                var status = form.querySelector('[data-submit-status]');
                if (status) status.textContent = form.getAttribute('data-submitting-label') || 'Submitting...';
            }
        });
    });
})();
