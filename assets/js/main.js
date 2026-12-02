/* CRUST FOOD - main.js : global helpers */

(function () {
    'use strict';

    // Sidebar toggle (mobile)
    var toggle = document.getElementById('sidebarToggle');
    var sidebar = document.getElementById('crustSidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var closeBtn = document.getElementById('sidebarClose');

    function openSidebar()  { sidebar && sidebar.classList.add('open');  overlay && overlay.classList.add('show'); }
    function closeSidebar() { sidebar && sidebar.classList.remove('open'); overlay && overlay.classList.remove('show'); }
    if (toggle)  toggle.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);

    // Auto-dismiss alerts
    document.querySelectorAll('.alert-dismissible').forEach(function (a) {
        setTimeout(function () {
            var bs = bootstrap.Alert.getOrCreateInstance(a);
            bs.close();
        }, 5000);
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
    t.innerHTML = '<i class="fa-solid fa-' + (type === 'error' ? 'circle-xmark' : 'circle-check') + ' me-2"></i>' + message;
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

/* ---------- Cart helpers (customer site) ---------- */
function crustAddToCart(foodId, qty) {
    qty = qty || 1;
    fetch(BASE_URL + '/api/menu/add_to_cart.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'food_id=' + foodId + '&qty=' + qty + '&csrf_token=' + (window.CSRF_TOKEN || '')
    }).then(function (r) { return r.json(); })
      .then(function (d) {
          if (d.success) {
              crustToast('Added to cart!');
              updateCartCount();
          } else {
              crustToast(d.message || 'Could not add to cart', 'error');
          }
      });
}

function updateCartCount() {
    var badge = document.getElementById('cartCount');
    if (!badge) return;
    fetch(BASE_URL + '/api/menu/cart_count.php')
        .then(function (r) { return r.json(); })
        .then(function (d) { if (d.success) badge.textContent = d.count; });
}
