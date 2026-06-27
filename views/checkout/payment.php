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
                <div class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700 sm:p-5 max-sm:rounded-none max-sm:border-0 max-sm:p-0">
                    <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">Pay with PayPal</div>
                    <a href="<?= $this->e(url('payment/paypal/create?invoice=' . (int) $pending['invoice_id'])) ?>"
                       class="mt-4 flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 text-left transition hover:border-[#0070ba] hover:bg-[#0070ba]/5 active:scale-[.99] dark:border-slate-700 dark:bg-slate-800 max-sm:border-0 max-sm:shadow-sm">
                        <span class="grid h-11 w-11 flex-none place-items-center rounded-lg bg-white ring-1 ring-slate-100 dark:bg-slate-900/50 dark:ring-slate-700">
                            <?= $payLogo('paypal', 'paypal.svg', 'PayPal', 'h-6 w-auto max-w-10 object-contain') ?>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold">PayPal</span>
                            <span class="block text-xs text-slate-400">Pay securely with your PayPal account</span>
                        </span>
                        <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                    </a>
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
<?php $this->endSection(); ?>
