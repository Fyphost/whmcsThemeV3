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
                <div class="rounded-xl border border-slate-200 p-5 dark:border-slate-700">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <span class="grid h-10 w-10 place-items-center rounded-lg bg-[#003087] text-white text-xs font-bold">PP</span>
                            <div>
                                <div class="font-semibold">PayPal</div>
                                <div class="text-xs text-slate-400">PayPal balance · Cards · Subscriptions</div>
                            </div>
                        </div>
                        <a href="<?= $this->e(url('payment/paypal/create?invoice=' . (int) $pending['invoice_id'])) ?>" class="rounded-lg bg-[#003087] px-5 py-2.5 text-sm font-semibold text-white hover:opacity-90">Pay with PayPal</a>
                    </div>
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
<?php $this->endSection(); ?>
