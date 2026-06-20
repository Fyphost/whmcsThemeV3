/**
 * Dedicated Server Cart - front-end AJAX helpers.
 *
 * Handles: toast notifications, the live header cart counter, add/remove/update
 * cart actions and the live configurator pricing. All POST requests include the
 * CSRF token from the <meta> tag / window.CSRF_TOKEN.
 */
(function () {
    'use strict';

    var BASE = (window.CART_BASE || '/').replace(/\/+$/, '/');
    var CSRF = window.CSRF_TOKEN || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function url(path) {
        return BASE.replace(/\/$/, '') + '/' + String(path).replace(/^\//, '');
    }

    // --- Toasts -------------------------------------------------------------
    function ensureToastRoot() {
        var root = document.getElementById('toast-root');
        if (!root) {
            root = document.createElement('div');
            root.id = 'toast-root';
            document.body.appendChild(root);
        }
        return root;
    }

    function toast(message, type) {
        var root = ensureToastRoot();
        var el = document.createElement('div');
        el.className = 'toast toast--' + (type || 'info');
        el.textContent = message;
        root.appendChild(el);
        setTimeout(function () {
            el.style.opacity = '0';
            el.style.transition = 'opacity .3s';
            setTimeout(function () { el.remove(); }, 300);
        }, 3200);
    }
    window.cartToast = toast;

    // --- Fetch helper -------------------------------------------------------
    function postJson(path, data) {
        return fetch(url(path), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            body: JSON.stringify(data || {})
        }).then(function (r) {
            return r.json().then(function (json) {
                return { ok: r.ok, status: r.status, body: json };
            });
        });
    }

    function getJson(path) {
        return fetch(url(path), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); });
    }

    // WAF-safe GET through the front controller. Some hosts (ModSecurity/nginx)
    // block POSTs or keyword paths and return an HTML 404; routing via
    // index.php?__route with no Referer avoids that. Parses the body defensively
    // so a blocked request surfaces a real message instead of failing silently.
    function safeGet(route, params) {
        var endpoint = url('index.php') + '?__route=' + encodeURIComponent(route);
        var p = params || {};
        Object.keys(p).forEach(function (k) {
            if (p[k] !== undefined && p[k] !== null) {
                endpoint += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(p[k]);
            }
        });
        return fetch(endpoint, {
            method: 'GET',
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin',
            referrerPolicy: 'no-referrer'
        }).then(function (r) {
            return r.text().then(function (text) {
                var json = null;
                try { json = JSON.parse(text); } catch (e) { /* non-JSON (blocked) */ }
                return { ok: r.ok, status: r.status, body: json };
            });
        });
    }

    // --- Cart counter -------------------------------------------------------
    function updateCounter(count) {
        document.querySelectorAll('[data-cart-count]').forEach(function (el) {
            el.textContent = count;
            el.classList.add('price-flash');
            setTimeout(function () { el.classList.remove('price-flash'); }, 400);
        });
    }

    function refreshCart() {
        getJson('api/cart').then(function (data) {
            if (data && typeof data.item_count !== 'undefined') {
                updateCounter(data.item_count);
            }
        }).catch(function () {});
    }
    window.refreshCart = refreshCart;

    // --- Add to cart --------------------------------------------------------
    function bindAddToCart() {
        document.querySelectorAll('[data-add-to-cart]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var btn = form.querySelector('[type="submit"]');
                var original = btn ? btn.innerHTML : '';
                if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner"></span>'; }

                var payload = collectForm(form);
                postJson('cart/add', payload).then(function (res) {
                    if (res.ok && res.body.success) {
                        updateCounter(res.body.item_count);
                        toast(res.body.message || 'Added to cart', 'success');
                        if (form.dataset.redirect) {
                            window.location.href = url(form.dataset.redirect);
                            return;
                        }
                    } else {
                        toast((res.body && res.body.message) || 'Could not add to cart', 'error');
                    }
                }).catch(function () {
                    toast('Network error. Please try again.', 'error');
                }).finally(function () {
                    if (btn) { btn.disabled = false; btn.innerHTML = original; }
                });
            });
        });
    }

    function collectForm(form) {
        var data = { product_id: parseInt(form.dataset.productId || '0', 10), config: {} };
        data.billing_cycle = (form.querySelector('[name="billing_cycle"]:checked') ||
            form.querySelector('[name="billing_cycle"]') || {}).value || 'monthly';
        var domainEl = form.querySelector('[name="domain"]');
        if (domainEl) { data.domain = domainEl.value; }

        form.querySelectorAll('[data-config-id]').forEach(function (el) {
            var cid = el.getAttribute('data-config-id');
            if (el.type === 'checkbox') {
                if (el.checked) { data.config[cid] = { optionid: el.value, qty: 1 }; }
            } else if (el.type === 'radio') {
                if (el.checked) { data.config[cid] = { optionid: el.value, qty: 1 }; }
            } else if (el.tagName === 'SELECT') {
                if (el.value) { data.config[cid] = { optionid: el.value, qty: 1 }; }
            } else if (el.dataset.quantityFor) {
                data.config[el.dataset.quantityFor] = { optionid: el.dataset.optionid, qty: parseInt(el.value || '1', 10) };
            }
        });
        return data;
    }
    window.collectConfiguratorForm = collectForm;

    // --- Live configurator pricing -----------------------------------------
    function bindLivePricing() {
        var form = document.querySelector('[data-configurator]');
        if (!form) { return; }
        var pid = form.dataset.productId;

        function recalc() {
            var payload = collectForm(form);
            postJson('api/servers/' + pid + '/price', payload).then(function (res) {
                if (res.ok && res.body.success) {
                    var p = res.body.pricing;
                    setText('[data-price-recurring]', p.formatted_recurring);
                    setText('[data-price-first]', p.formatted_first);
                    setText('[data-price-cycle]', p.billing_cycle_label);
                    flash('[data-price-first]');
                }
            }).catch(function () {});
        }

        form.addEventListener('change', recalc);
        form.querySelectorAll('input[type="number"]').forEach(function (el) {
            el.addEventListener('input', debounce(recalc, 350));
        });
        recalc();
    }

    function setText(sel, value) {
        document.querySelectorAll(sel).forEach(function (el) { el.textContent = value; });
    }
    function flash(sel) {
        document.querySelectorAll(sel).forEach(function (el) {
            el.classList.add('price-flash');
            setTimeout(function () { el.classList.remove('price-flash'); }, 400);
        });
    }
    function debounce(fn, wait) {
        var t; return function () { clearTimeout(t); var a = arguments, c = this; t = setTimeout(function () { fn.apply(c, a); }, wait); };
    }

    // --- Cart page actions --------------------------------------------------
    function bindCartActions() {
        document.querySelectorAll('[data-remove-item]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                postJson('cart/remove', { line_id: btn.dataset.removeItem }).then(function (res) {
                    if (res.ok && res.body.success) { window.location.reload(); }
                    else { toast('Could not remove item', 'error'); }
                });
            });
        });

        var promoForm = document.querySelector('[data-promo-form]');
        if (promoForm) {
            promoForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var code = (promoForm.querySelector('[name="promo_code"]') || {}).value || '';
                var btn = promoForm.querySelector('[type="submit"]');
                var label = btn ? btn.textContent : '';
                if (btn) { btn.disabled = true; btn.textContent = '…'; }
                safeGet('/api/cart/apply', { c: code }).then(function (res) {
                    if (res.ok && res.body && res.body.success) { window.location.reload(); return; }
                    var msg = (res.body && res.body.message)
                        || (res.status === 404 ? 'Coupon service is blocked by the server firewall. Please contact support.' : 'Invalid promo code');
                    toast(msg, 'error');
                }).catch(function () {
                    toast('Network error applying coupon.', 'error');
                }).finally(function () {
                    if (btn) { btn.disabled = false; btn.textContent = label; }
                });
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        bindAddToCart();
        bindLivePricing();
        bindCartActions();
        refreshCart();
    });
})();
