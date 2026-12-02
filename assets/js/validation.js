/* CRUST FOOD - validation.js : client-side form validation */
(function () {
    'use strict';

    function showError(field, msg) {
        var el = document.querySelector('[data-error-for="' + field + '"]');
        if (el) { el.textContent = msg; el.style.display = 'block'; }
        var input = document.querySelector('[name="' + field + '"]');
        if (input) input.classList.add('is-invalid');
    }
    function clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(function (i) { i.classList.remove('is-invalid'); });
        form.querySelectorAll('[data-error-for]').forEach(function (e) { e.style.display = 'none'; e.textContent = ''; });
    }

    document.querySelectorAll('form[data-validate]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            clearErrors(form);
            var ok = true;
            form.querySelectorAll('[data-rules]').forEach(function (input) {
                var rules = input.getAttribute('data-rules').split('|');
                var name = input.getAttribute('name');
                var val = (input.value || '').trim();
                rules.forEach(function (rule) {
                    if (!ok) return;
                    if (rule === 'required' && !val) {
                        showError(name, 'This field is required.');
                        ok = false;
                    } else if (rule.indexOf('min:') === 0) {
                        var min = parseInt(rule.split(':')[1], 10);
                        if (val && val.length < min) { showError(name, 'Must be at least ' + min + ' characters.'); ok = false; }
                    } else if (rule.indexOf('max:') === 0) {
                        var max = parseInt(rule.split(':')[1], 10);
                        if (val && val.length > max) { showError(name, 'Must not exceed ' + max + ' characters.'); ok = false; }
                    } else if (rule === 'email' && val) {
                        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) { showError(name, 'Invalid email address.'); ok = false; }
                    } else if (rule === 'number' && val) {
                        if (isNaN(parseFloat(val))) { showError(name, 'Must be a number.'); ok = false; }
                    } else if (rule === 'phone' && val) {
                        if (!/^[0-9+\-\s()]{7,20}$/.test(val)) { showError(name, 'Invalid phone number.'); ok = false; }
                    }
                });
            });
            if (!ok) e.preventDefault();
        });
    });
})();
