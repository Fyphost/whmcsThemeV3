<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $pending
 * @var array<string,bool> $gateways
 */
use function DedicatedCart\Support\url;
$this->layout('layouts.app', ['title' => 'Payment']);
$cur = $pending['currency'] ?? ['prefix' => ''];
$totalFmt = ($cur['prefix'] ?? '') . number_format((float) $pending['total'], 2) . ($cur['suffix'] ?? '');
$paypalCards = !empty($paypal_cards ?? false);
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8">
    <h1 class="text-2xl font-extrabold tracking-tight">Checkout</h1>
    <div class="mt-6"><?= $this->partial('checkout.partials.steps', ['step' => 4]) ?></div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between border-b border-slate-100 pb-4 dark:border-slate-800">
            <div>
                <div class="text-sm text-slate-500">Order #<?= $this->e((string) $pending['order_num']) ?> · Invoice #<?= (int) $pending['invoice_id'] ?></div>
                <h2 class="text-lg font-bold">Complete your payment</h2>
            </div>
            <div class="text-right">
                <div class="text-xs text-slate-400">Amount due</div>
                <div class="text-2xl font-extrabold text-brand-600"><?= $this->e($totalFmt) ?></div>
            </div>
        </div>

        <div class="mt-6 space-y-4">
            <?php if (!empty($gateways['razorpay'])): ?>
                <div class="rounded-2xl border border-slate-200 p-5 dark:border-slate-700">
                    <div class="flex items-center justify-between">
                        <div class="font-semibold">Pay with UPI, Cards, Net Banking &amp; Wallets</div>
                        <span class="text-xs text-slate-400">Secured by Razorpay</span>
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <!-- UPI -->
                        <button type="button" data-rzp-method="upi" class="rzp-tile group flex flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 text-center transition hover:border-brand-500 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                            <span class="grid h-9 w-14 place-items-center rounded-md bg-slate-900 text-[11px] font-extrabold tracking-wide text-white">UPI</span>
                            <span class="text-sm font-semibold">UPI</span>
                            <span class="text-[11px] text-slate-400">GPay · PhonePe · Paytm</span>
                        </button>
                        <!-- Net Banking -->
                        <button type="button" data-rzp-method="netbanking" class="rzp-tile group flex flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 text-center transition hover:border-brand-500 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                            <svg class="h-9 w-9 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M3 10l9-6 9 6M4 10h16v9H4z"/><path d="M8 14v3M12 14v3M16 14v3"/></svg>
                            <span class="text-sm font-semibold">Net Banking</span>
                            <span class="text-[11px] text-slate-400">All major banks</span>
                        </button>
                        <!-- Cards -->
                        <button type="button" data-rzp-method="card" class="rzp-tile group flex flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 text-center transition hover:border-brand-500 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                            <span class="flex items-center gap-1">
                                <span class="rounded bg-[#1a1f71] px-1.5 py-0.5 text-[9px] font-bold italic text-white">VISA</span>
                                <span class="rounded bg-[#eb001b] px-1.5 py-0.5 text-[9px] font-bold text-white">MC</span>
                                <span class="rounded bg-[#0d7a3e] px-1.5 py-0.5 text-[9px] font-bold text-white">RuPay</span>
                            </span>
                            <span class="text-sm font-semibold">Cards</span>
                            <span class="text-[11px] text-slate-400">Credit &amp; Debit</span>
                        </button>
                        <!-- Wallets -->
                        <button type="button" data-rzp-method="wallet" class="rzp-tile group flex flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 text-center transition hover:border-brand-500 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                            <svg class="h-9 w-9 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M3 7a2 2 0 012-2h12a2 2 0 012 2v2h-4a3 3 0 000 6h4v2a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><path d="M21 9v6h-4a3 3 0 010-6z"/></svg>
                            <span class="text-sm font-semibold">Wallets</span>
                            <span class="text-[11px] text-slate-400">Paytm · Mobikwik</span>
                        </button>
                    </div>
                    <button id="pay-razorpay" data-rzp-method="" class="mt-4 w-full rounded-lg bg-brand-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-700">
                        Pay <?= $this->e($totalFmt) ?>
                    </button>
                </div>
            <?php endif; ?>

            <?php if (!empty($gateways['paypal'])): ?>
                <div id="paypal-section" class="rounded-2xl border border-slate-200 p-5 dark:border-slate-700">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-4 dark:border-slate-800">
                        <div class="flex items-center gap-3">
                            <span class="grid h-10 w-10 place-items-center rounded-lg bg-[#003087] text-white text-xs font-bold">PP</span>
                            <div>
                                <div class="font-semibold">PayPal</div>
                                <div class="text-xs text-slate-400">PayPal balance, Credit &amp; Debit Cards</div>
                            </div>
                        </div>
                    </div>

                    <!-- PayPal smart buttons (wallet / Pay Later) -->
                    <div id="paypal-button-container" class="mt-4"></div>
                    <p id="paypal-fx-note" class="mt-2 text-center text-xs text-slate-500 dark:text-slate-400"></p>

                    <!-- Advanced Credit & Debit Card payments (hosted card fields) -->
                    <?php if ($paypalCards): ?>
                    <div id="paypal-card-wrap" class="mt-4 hidden">
                        <div class="relative flex items-center py-2">
                            <div class="flex-grow border-t border-slate-200 dark:border-slate-700"></div>
                            <span class="mx-3 text-xs uppercase tracking-wide text-slate-400">Or pay by card</span>
                            <div class="flex-grow border-t border-slate-200 dark:border-slate-700"></div>
                        </div>
                        <div class="space-y-3">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-slate-500">Name on card</label>
                                <div id="card-name-field-container" class="paypal-card-field"></div>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-slate-500">Card number</label>
                                <div id="card-number-field-container" class="paypal-card-field"></div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-500">Expiry</label>
                                    <div id="card-expiry-field-container" class="paypal-card-field"></div>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-500">CVV</label>
                                    <div id="card-cvv-field-container" class="paypal-card-field"></div>
                                </div>
                            </div>
                            <button id="paypal-card-submit" type="button" class="mt-2 w-full rounded-lg bg-[#003087] px-5 py-3 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-60">
                                Pay <?= $this->e($totalFmt) ?> by card
                            </button>
                            <p class="text-center text-[11px] text-slate-400">Card details are entered in secure fields hosted by PayPal.</p>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div id="paypal-loading" class="mt-4 text-sm text-slate-400">Loading PayPal&hellip;</div>
                    <div id="paypal-error" class="mt-3 hidden rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-800/50 dark:bg-rose-900/20 dark:text-rose-200"></div>
                </div>
            <?php endif; ?>

            <?php if (empty($gateways['razorpay']) && empty($gateways['paypal'])): ?>
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-800/50 dark:bg-amber-900/20 dark:text-amber-200">
                    No payment gateway is configured. Add Razorpay or PayPal credentials to your .env file.
                </div>
            <?php endif; ?>
        </div>

        <p class="mt-6 text-center text-xs text-slate-400">
            Payments are processed securely. Your invoice in WHMCS will be marked paid automatically on success.
        </p>
    </div>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<?php if (!empty($gateways['razorpay'])): ?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(function () {
    var triggers = Array.prototype.slice.call(document.querySelectorAll('[data-rzp-method]'));
    if (!triggers.length) { return; }
    var payBtn = document.getElementById('pay-razorpay');
    var BASE = window.CART_BASE.replace(/\/+$/, '/');
    function u(p){ return BASE.replace(/\/$/, '') + '/' + p.replace(/^\//, ''); }
    var busy = false;

    function resetPayBtn(){ if (payBtn) { payBtn.disabled = false; payBtn.textContent = 'Pay <?= $this->e($totalFmt) ?>'; } }

    function start(method) {
        if (busy) { return; }
        busy = true;
        if (payBtn) { payBtn.disabled = true; payBtn.innerHTML = '<span class="spinner"></span>'; }

        fetch(u('payment/razorpay/create'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({ invoice_id: <?= (int) $pending['invoice_id'] ?>, method: method || '' })
        }).then(function (r) {
            return r.text().then(function (text) {
                try { return JSON.parse(text); }
                catch (e) {
                    var snippet = (text || '').replace(/<[^>]*>/g, ' ').trim().slice(0, 140);
                    throw new Error('Payment service error (HTTP ' + r.status + ')' + (snippet ? ': ' + snippet : ''));
                }
            });
        }).then(function (data) {
            if (!data.success) { window.cartToast(data.message || 'Could not start payment', 'error'); busy = false; resetPayBtn(); return; }
            var options = {
                key: data.key_id,
                order_id: data.order_id,
                amount: data.amount,
                currency: data.currency,
                name: <?= json_encode((string) \DedicatedCart\Support\config('app.name', 'Dedicated Servers')) ?>,
                description: 'Invoice #<?= (int) $pending['invoice_id'] ?>',
                prefill: data.prefill || {},
                theme: { color: '#1f66f1' },
                handler: function (response) {
                    var form = document.createElement('form');
                    form.method = 'POST';
                    form.action = u('payment/razorpay/callback');
                    var fields = {
                        _token: window.CSRF_TOKEN,
                        invoice_id: <?= (int) $pending['invoice_id'] ?>,
                        razorpay_payment_id: response.razorpay_payment_id,
                        razorpay_order_id: response.razorpay_order_id,
                        razorpay_signature: response.razorpay_signature
                    };
                    Object.keys(fields).forEach(function (k) {
                        var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = fields[k]; form.appendChild(i);
                    });
                    document.body.appendChild(form); form.submit();
                },
                modal: { ondismiss: function () { busy = false; resetPayBtn(); } }
            };
            // Pre-select the chosen method screen (UPI / Net Banking / Card / Wallet).
            if (data.method) { options.prefill = options.prefill || {}; options.prefill.method = data.method; }
            var rzp = new Razorpay(options);
            rzp.on('payment.failed', function (resp) {
                window.cartToast((resp && resp.error && resp.error.description) ? resp.error.description : 'Payment failed', 'error');
            });
            rzp.open();
        }).catch(function (err) { window.cartToast((err && err.message) ? err.message : 'Network error', 'error'); busy = false; resetPayBtn(); });
    }

    triggers.forEach(function (el) {
        el.addEventListener('click', function () { start(el.getAttribute('data-rzp-method') || ''); });
    });
})();
</script>
<?php endif; ?>

<?php if (!empty($gateways['paypal'])): ?>
<style>
.paypal-card-field{border:1px solid #cbd5e1;border-radius:0.5rem;padding:0 0.75rem;height:44px;background:#fff;}
.dark .paypal-card-field{background:#1e293b;border-color:#334155;}
</style>
<script>
(function () {
    if (window.console) { console.log('[cart] PayPal build 2026-06-20-routing loaded'); }
    var INVOICE = <?= (int) $pending['invoice_id'] ?>;
    var PP_CARDS = <?= $paypalCards ? 'true' : 'false' ?>;
    var BASE = (window.CART_BASE || '/').replace(/\/+$/, '/');
    function u(p) { return BASE.replace(/\/$/, '') + '/' + p.replace(/^\//, ''); }
    // Post/Get through the real front-controller file (index.php) and pass the
    // intended route via __route. This avoids hosts whose nginx only forwards
    // GET (not POST) for clean/extensionless URLs to the front controller.
    function routeUrl(route) { return u('index.php') + '?__route=' + encodeURIComponent(route); }

    var loadingEl = document.getElementById('paypal-loading');
    var errorEl = document.getElementById('paypal-error');
    function showError(msg) {
        if (errorEl) { errorEl.textContent = msg; errorEl.classList.remove('hidden'); }
        if (loadingEl) { loadingEl.classList.add('hidden'); }
    }
    function clearError() { if (errorEl) { errorEl.classList.add('hidden'); } }
    function hideLoading() { if (loadingEl) { loadingEl.classList.add('hidden'); } }

    // This host's nginx rejects POST for these routes, so the SDK flow runs over
    // GET (which is forwarded to the app). Params go in the query string. The
    // PayPal order id is an unguessable secret only known after buyer approval,
    // and RequireAuth still enforces invoice ownership server-side.
    function callJson(route, params) {
        var endpoint = routeUrl(route);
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
                try { return JSON.parse(text); }
                catch (e) {
                    var snippet = (text || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
                    if (window.console) { console.error('PayPal endpoint returned non-JSON', { url: endpoint, status: r.status, body: text }); }
                    throw new Error('HTTP ' + r.status + ' at ' + endpoint + (snippet ? ' \u2014 ' + snippet : ''));
                }
            });
        });
    }

    function createOrder() {
        return callJson('/api/paypal/setup', { s: 2, i: INVOICE }).then(function (data) {
            if (!data.success || !data.id) { throw new Error(data.message || 'Could not start PayPal payment'); }
            return data.id;
        });
    }
    function onApprove(data) {
        return callJson('/api/paypal/setup', { s: 3, i: INVOICE, r: data.orderID }).then(function (res) {
            if (res.success && res.redirect) { window.location.href = res.redirect; return; }
            throw new Error(res.message || 'We could not confirm your PayPal payment.');
        });
    }

    // 1) Fetch the public client-id + a fresh client token, then load the SDK.
    var tokenUrl = routeUrl('/api/paypal/setup') + '&i=' + encodeURIComponent(INVOICE);
    fetch(tokenUrl, { method: 'GET', headers: { 'Accept': 'application/json' }, credentials: 'same-origin', referrerPolicy: 'no-referrer' })
        .then(function (r) {
            return r.text().then(function (text) {
                try { return JSON.parse(text); }
                catch (e) {
                    var snippet = (text || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
                    if (window.console) { console.error('PayPal token endpoint returned non-JSON', { url: tokenUrl, status: r.status, body: text }); }
                    throw new Error('HTTP ' + r.status + ' at ' + tokenUrl + (snippet ? ' \u2014 ' + snippet : ''));
                }
            });
        })
        .then(function (cfg) {
            if (!cfg.success) { showError(cfg.message || 'Could not initialise PayPal.'); return; }

            // Reflect the actual charge currency/amount in the UI (PayPal is
            // processed in USD even though the invoice is in another currency).
            var cur = cfg.currency || 'USD';
            if (cfg.amount) {
                var amt = Number(cfg.amount).toFixed(2);
                var cardBtn = document.getElementById('paypal-card-submit');
                if (cardBtn) { cardBtn.textContent = 'Pay ' + cur + ' ' + amt + ' by card'; }
                var note = document.getElementById('paypal-fx-note');
                if (note) { note.textContent = 'Payments via PayPal are processed in ' + cur + ' (' + cur + ' ' + amt + ').'; }
            }

            var params = new URLSearchParams({
                'client-id': cfg.client_id,
                'currency': cur,
                'intent': 'capture',
                'components': PP_CARDS ? 'buttons,card-fields' : 'buttons'
            });
            var s = document.createElement('script');
            s.src = 'https://www.paypal.com/sdk/js?' + params.toString();
            s.setAttribute('data-client-token', cfg.client_token);
            s.onload = initPaypal;
            s.onerror = function () { showError('Failed to load the PayPal SDK.'); };
            document.head.appendChild(s);
        })
        .catch(function (err) { showError((err && err.message) ? ('Could not initialise PayPal: ' + err.message) : 'Could not initialise PayPal.'); });

    // 2) Render the wallet buttons and the advanced card fields.
    function initPaypal() {
        hideLoading();
        if (!window.paypal) { showError('PayPal SDK unavailable.'); return; }

        if (window.paypal.Buttons) {
            try {
                window.paypal.Buttons({
                    style: { layout: 'vertical', shape: 'rect', label: 'paypal' },
                    createOrder: createOrder,
                    onApprove: onApprove,
                    onError: function (err) { showError('PayPal error: ' + (err && err.message ? err.message : 'unknown')); }
                }).render('#paypal-button-container');
            } catch (e) { /* button render is non-fatal */ }
        }

        if (PP_CARDS && window.paypal.CardFields) {
            var cardField = window.paypal.CardFields({
                createOrder: createOrder,
                onApprove: onApprove,
                onError: function (err) { showError('Card payment failed: ' + (err && err.message ? err.message : 'unknown')); }
            });

            if (cardField.isEligible()) {
                document.getElementById('paypal-card-wrap').classList.remove('hidden');
                cardField.NameField().render('#card-name-field-container');
                cardField.NumberField().render('#card-number-field-container');
                cardField.ExpiryField().render('#card-expiry-field-container');
                cardField.CVVField().render('#card-cvv-field-container');

                var submitBtn = document.getElementById('paypal-card-submit');
                submitBtn.addEventListener('click', function () {
                    clearError();
                    var label = submitBtn.textContent;
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Processing…';
                    cardField.submit().catch(function (err) {
                        showError('Card payment failed: ' + (err && err.message ? err.message : 'please check your card details.'));
                    }).then(function () {
                        submitBtn.disabled = false;
                        submitBtn.textContent = label;
                    });
                });
            }
        }
    }
})();
</script>
<?php endif; ?>
<?php $this->endSection(); ?>
