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

// Render a payment-method logo: load the REAL brand logo from a CDN (the
// visitor's browser fetches it) and fall back to a bundled local SVG if the
// CDN is unreachable, so a logo always renders. Pass an empty $cdnName to use
// the local asset only (for generic, non-brand icons).
$cdnBase = 'https://cdn.jsdelivr.net/gh/gilbarbara/logos/logos/';
$payLogo = static function (string $cdnName, string $local, string $alt, string $cls) use ($cdnBase): string {
    $fallback = url('assets/img/pay/' . $local);
    $src = $cdnName === '' ? $fallback : (str_contains($cdnName, '://') ? $cdnName : $cdnBase . $cdnName);
    $onerr = $cdnName !== ''
        ? ' onerror="this.onerror=null;this.src=\'' . htmlspecialchars($fallback, ENT_QUOTES) . '\'"'
        : '';
    return '<img src="' . htmlspecialchars($src, ENT_QUOTES) . '"' . $onerr
        . ' alt="' . htmlspecialchars($alt, ENT_QUOTES) . '" loading="lazy" class="' . htmlspecialchars($cls, ENT_QUOTES) . '">';
};
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8">
    <h1 class="text-2xl font-extrabold tracking-tight">Checkout</h1>
    <div class="mt-6"><?= $this->partial('checkout.partials.steps', ['step' => 4]) ?></div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900 max-sm:rounded-none max-sm:border-0 max-sm:bg-transparent max-sm:p-0 max-sm:dark:bg-transparent">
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

        <?php if (!empty($pending['domains'])): ?>
        <div class="mt-4 space-y-1.5 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/50">
            <?php foreach ($pending['domains'] as $d): ?>
            <div class="flex items-center justify-between gap-2">
                <span class="flex min-w-0 items-center gap-1.5 text-slate-600 dark:text-slate-300">
                    <svg class="h-4 w-4 flex-none text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
                    <span class="truncate"><?= $this->e((string) $d['domain']) ?></span>
                </span>
                <span class="flex-none font-semibold <?= !empty($d['free']) ? 'text-emerald-600' : '' ?>"><?= !empty($d['free']) ? 'Free · 1 yr' : $this->e((string) $d['price']) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="mt-6 space-y-4">
            <?php if (!empty($gateways['razorpay'])): ?>
                <div class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700 sm:p-5 max-sm:rounded-none max-sm:border-0 max-sm:p-0">
                    <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">Pay with UPI, Cards, Net Banking &amp; Wallets</div>

                    <div class="mt-4 space-y-3">
                        <!-- UPI -->
                        <button type="button" data-rzp-method="upi" class="flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 text-left transition hover:border-brand-400 hover:bg-brand-50/40 active:scale-[.99] dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700/40 max-sm:border-0 max-sm:shadow-sm">
                            <span class="grid h-11 w-11 flex-none place-items-center rounded-lg bg-white ring-1 ring-slate-100 dark:bg-slate-900/50 dark:ring-slate-700">
                                <?= $payLogo('https://upload.wikimedia.org/wikipedia/commons/e/e1/UPI-Logo-vector.svg', 'upi.svg', 'UPI', 'h-6 w-auto max-w-9 object-contain') ?>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">UPI</span>
                                <span class="block text-xs text-slate-400">GPay, PhonePe, Paytm &amp; more</span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                        </button>

                        <!-- Cards -->
                        <button type="button" data-rzp-method="card" class="flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 text-left transition hover:border-brand-400 hover:bg-brand-50/40 active:scale-[.99] dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700/40 max-sm:border-0 max-sm:shadow-sm">
                            <span class="grid h-11 w-11 flex-none place-items-center rounded-lg bg-white ring-1 ring-slate-100 dark:bg-slate-900/50 dark:ring-slate-700">
                                <?= $payLogo('', 'card.svg', 'Card', 'h-6 w-auto max-w-9 object-contain') ?>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">Cards</span>
                                <span class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex h-7 w-11 items-center justify-center rounded-md border border-slate-200 bg-white"><img src="https://www.fyphost.com/wp-content/uploads/2025/07/VISA.png" alt="Visa" class="max-h-4 max-w-9 object-contain" loading="lazy"></span>
                                    <span class="inline-flex h-7 w-11 items-center justify-center rounded-md border border-slate-200 bg-white"><img src="https://www.fyphost.com/wp-content/uploads/2025/07/MC.png" alt="Mastercard" class="max-h-5 max-w-9 object-contain" loading="lazy"></span>
                                    <span class="inline-flex h-7 w-11 items-center justify-center rounded-md border border-slate-200 bg-white"><img src="https://www.fyphost.com/wp-content/uploads/2025/07/RUPAY.png" alt="RuPay" class="max-h-4 max-w-9 object-contain" loading="lazy"></span>
                                </span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                        </button>

                        <!-- Net Banking -->
                        <button type="button" data-rzp-method="netbanking" class="flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 text-left transition hover:border-brand-400 hover:bg-brand-50/40 active:scale-[.99] dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700/40 max-sm:border-0 max-sm:shadow-sm">
                            <span class="grid h-11 w-11 flex-none place-items-center rounded-lg bg-white ring-1 ring-slate-100 dark:bg-slate-900/50 dark:ring-slate-700">
                                <?= $payLogo('', 'netbanking.svg', 'Net Banking', 'h-6 w-auto max-w-9 object-contain') ?>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">Net Banking</span>
                                <span class="block text-xs text-slate-400">All major banks</span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                        </button>

                        <!-- Wallets -->
                        <button type="button" data-rzp-method="wallet" class="flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 text-left transition hover:border-brand-400 hover:bg-brand-50/40 active:scale-[.99] dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700/40 max-sm:border-0 max-sm:shadow-sm">
                            <span class="grid h-11 w-11 flex-none place-items-center rounded-lg bg-white ring-1 ring-slate-100 dark:bg-slate-900/50 dark:ring-slate-700">
                                <?= $payLogo('', 'wallet.svg', 'Wallet', 'h-6 w-auto max-w-9 object-contain') ?>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">Wallets</span>
                                <span class="block text-xs text-slate-400">Paytm, PhonePe, Mobikwik &amp; more</span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                        </button>
                    </div>

                    <button id="pay-razorpay" data-rzp-method="" class="mt-5 w-full rounded-xl bg-brand-600 px-5 py-3.5 text-sm font-semibold text-white shadow-lg shadow-brand-600/20 transition hover:bg-brand-700">
                        Pay <?= $this->e($totalFmt) ?>
                    </button>
                </div>
            <?php endif; ?>

            <?php if (!empty($gateways['paypal'])): ?>
                <div class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700 sm:p-5 max-sm:rounded-none max-sm:border-0 max-sm:p-0" data-paypal-invoice="<?= (int) $pending['invoice_id'] ?>">
                    <div class="flex items-center gap-2">
                        <span class="grid h-9 w-9 flex-none place-items-center rounded-lg bg-white ring-1 ring-slate-100 dark:bg-slate-900/50 dark:ring-slate-700">
                            <?= $payLogo('paypal', 'paypal.svg', 'PayPal', 'h-5 w-auto max-w-9 object-contain') ?>
                        </span>
                        <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">Pay with PayPal or Card</div>
                    </div>

                    <!-- PayPal smart buttons (PayPal balance / Pay Later / etc.) -->
                    <div id="paypal-buttons" class="mt-4 min-h-[3rem]"></div>

                    <!-- Advanced credit / debit card fields (no PayPal account needed) -->
                    <div id="paypal-card-section" class="mt-4 hidden">
                        <div class="relative my-4 flex items-center gap-3 text-xs text-slate-400">
                            <span class="h-px flex-1 bg-slate-200 dark:bg-slate-700"></span>
                            <span>or pay with debit / credit card</span>
                            <span class="h-px flex-1 bg-slate-200 dark:bg-slate-700"></span>
                        </div>
                        <div class="space-y-3">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-slate-500">Name on card</label>
                                <div id="card-name-field" class="paypal-card-input"></div>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-slate-500">Card number</label>
                                <div id="card-number-field" class="paypal-card-input"></div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-500">Expiry</label>
                                    <div id="card-expiry-field" class="paypal-card-input"></div>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-500">CVV</label>
                                    <div id="card-cvv-field" class="paypal-card-input"></div>
                                </div>
                            </div>
                        </div>
                        <button id="paypal-card-submit" type="button"
                                class="mt-4 w-full rounded-xl bg-slate-900 px-5 py-3.5 text-sm font-semibold text-white shadow-lg transition hover:bg-slate-800 disabled:opacity-60 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-white">
                            Pay <?= $this->e($totalFmt) ?> with card
                        </button>
                        <p class="mt-2 flex items-center justify-center gap-1.5 text-center text-xs text-slate-400">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            Secured by PayPal · your card details never touch our servers
                        </p>
                    </div>

                    <!-- Fallback: if the SDK cannot load, hand off to PayPal's hosted page -->
                    <div id="paypal-fallback" class="mt-4 hidden">
                        <a href="<?= $this->e(url('payment/paypal/create?invoice=' . (int) $pending['invoice_id'])) ?>"
                           class="flex w-full items-center justify-center gap-2 rounded-xl border border-[#0070ba] bg-[#0070ba]/5 px-5 py-3.5 text-sm font-semibold text-[#0070ba] transition hover:bg-[#0070ba]/10">
                            Continue to PayPal
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($gateways['razorpay']) && empty($gateways['paypal'])): ?>
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-800/50 dark:bg-amber-900/20 dark:text-amber-200">
                    No payment gateway is available for this currency. Please contact support.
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
    .paypal-card-input {
        height: 3rem;
        border: 1px solid rgb(203 213 225);
        border-radius: 0.75rem;
        padding: 0 0.875rem;
        background: #fff;
    }
    .dark .paypal-card-input { border-color: rgb(51 65 85); background: rgb(30 41 59); }
    .paypal-card-input.pp-invalid { border-color: rgb(239 68 68); }
    .paypal-card-input.pp-valid { border-color: rgb(16 185 129); }
</style>
<script>
(function () {
    var wrap = document.querySelector('[data-paypal-invoice]');
    if (!wrap) { return; }
    var invoiceId = parseInt(wrap.getAttribute('data-paypal-invoice'), 10);
    var BASE = window.CART_BASE.replace(/\/+$/, '/');
    function u(p){ return BASE.replace(/\/$/, '') + '/' + p.replace(/^\//, ''); }

    function showFallback(msg) {
        var fb = document.getElementById('paypal-fallback');
        if (fb) { fb.classList.remove('hidden'); }
        if (msg) { window.cartToast(msg, 'error'); }
    }

    function jsonFetch(path, body) {
        return fetch(u(path), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify(body || {})
        }).then(function (r) {
            return r.text().then(function (t) {
                try { return JSON.parse(t); }
                catch (e) { throw new Error('PayPal service error (HTTP ' + r.status + ')'); }
            });
        });
    }

    // Shared order/approve handlers used by both the buttons and the card form.
    function createOrder() {
        return jsonFetch('payment/paypal/order', { invoice_id: invoiceId }).then(function (d) {
            if (!d.success || !d.id) { throw new Error(d.message || 'Could not start PayPal payment'); }
            return d.id;
        });
    }
    function onApprove(data) {
        return jsonFetch('payment/paypal/capture', { invoice_id: invoiceId, order_id: data.orderID }).then(function (d) {
            if (!d.success) { window.cartToast(d.message || 'Payment could not be confirmed', 'error'); return; }
            window.location.href = d.redirect || u('checkout/complete');
        });
    }
    function onError(err) {
        window.cartToast((err && err.message) ? err.message : 'PayPal error. Please try again.', 'error');
    }

    function initPaypal() {
        if (!window.paypal) { showFallback('PayPal could not load. Use the button below.'); return; }

        // Smart buttons (PayPal account, Pay Later, etc.)
        try {
            window.paypal.Buttons({
                style: { layout: 'vertical', shape: 'rect', color: 'gold', label: 'paypal', height: 48 },
                createOrder: createOrder,
                onApprove: onApprove,
                onError: onError
            }).render('#paypal-buttons');
        } catch (e) { /* buttons optional */ }

        // Advanced credit / debit card fields.
        if (!window.paypal.CardFields) { return; }
        var cardField = window.paypal.CardFields({ createOrder: createOrder, onApprove: onApprove, onError: onError });
        if (!cardField.isEligible()) { return; }

        var section = document.getElementById('paypal-card-section');
        if (section) { section.classList.remove('hidden'); }

        var styleOpts = { input: { 'font-size': '15px', color: '#0f172a' } };
        var nameField = cardField.NameField ? cardField.NameField({ style: styleOpts }) : null;
        var numberField = cardField.NumberField({ style: styleOpts });
        var expiryField = cardField.ExpiryField({ style: styleOpts });
        var cvvField = cardField.CVVField({ style: styleOpts });

        if (nameField) { nameField.render('#card-name-field'); }
        numberField.render('#card-number-field');
        expiryField.render('#card-expiry-field');
        cvvField.render('#card-cvv-field');

        var submit = document.getElementById('paypal-card-submit');
        if (submit) {
            submit.addEventListener('click', function () {
                submit.disabled = true;
                submit.innerHTML = '<span class="spinner"></span>';
                cardField.submit().catch(function (err) { onError(err); }).then(function () {
                    submit.disabled = false;
                    submit.textContent = 'Pay <?= $this->e($totalFmt) ?> with card';
                });
            });
        }
    }

    // Fetch SDK bootstrap data, then load the PayPal JS SDK with the card-fields component.
    fetch(u('payment/paypal/setup?invoice=' + invoiceId), {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
    }).then(function (r) { return r.json(); }).then(function (cfg) {
        if (!cfg.success || !cfg.client_id) { showFallback(cfg.message || 'PayPal is unavailable right now.'); return; }
        var s = document.createElement('script');
        s.src = 'https://www.paypal.com/sdk/js?client-id=' + encodeURIComponent(cfg.client_id)
            + '&currency=' + encodeURIComponent(cfg.currency || 'USD')
            + '&components=buttons,card-fields&intent=capture&enable-funding=paylater,card';
        s.setAttribute('data-client-token', cfg.client_token || '');
        s.onload = initPaypal;
        s.onerror = function () { showFallback('PayPal could not load. Use the button below.'); };
        document.head.appendChild(s);
    }).catch(function () { showFallback('PayPal could not load. Use the button below.'); });
})();
</script>
<?php endif; ?>
<?php $this->endSection(); ?>
