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
                    <div class="font-semibold">Pay with UPI, Cards, Net Banking &amp; Wallets</div>

                    <div class="mt-4 space-y-2.5">
                        <!-- UPI -->
                        <button type="button" data-rzp-method="upi" class="rzp-row flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-left transition hover:border-brand-400 hover:shadow-sm dark:border-slate-700 dark:bg-slate-800">
                            <span class="flex h-8 w-16 flex-none items-center">
                                <svg viewBox="0 0 80 32" class="h-6 w-auto"><path d="M4 3h11L9 29H-2z" fill="#FF7300"/><path d="M13 3h11L18 29H7z" fill="#0C8A3E"/><text x="30" y="23" font-family="Arial, Helvetica, sans-serif" font-weight="700" font-size="19" fill="#0F3CC9">UPI</text></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">UPI</span>
                                <span class="block text-[11px] text-slate-400">GPay, PhonePe, Paytm &amp; more</span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                        </button>

                        <!-- Cards -->
                        <button type="button" data-rzp-method="card" class="rzp-row flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-left transition hover:border-brand-400 hover:shadow-sm dark:border-slate-700 dark:bg-slate-800">
                            <span class="flex h-8 w-16 flex-none items-center gap-1.5">
                                <span class="text-sm font-extrabold italic leading-none tracking-tight text-[#1A1F71]">VISA</span>
                                <svg viewBox="0 0 36 24" class="h-5 w-auto" aria-label="Mastercard"><circle cx="15" cy="12" r="8" fill="#EB001B"/><circle cx="23" cy="12" r="8" fill="#F79E1B"/><path d="M19 6.5a8 8 0 000 11 8 8 0 000-11z" fill="#FF5F00"/></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">Cards</span>
                                <span class="block text-[11px] text-slate-400">Visa, Mastercard, RuPay · Credit &amp; Debit</span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                        </button>

                        <!-- Net Banking -->
                        <button type="button" data-rzp-method="netbanking" class="rzp-row flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-left transition hover:border-brand-400 hover:shadow-sm dark:border-slate-700 dark:bg-slate-800">
                            <span class="flex h-8 w-16 flex-none items-center justify-center">
                                <svg class="h-7 w-7 text-[#1f66f1]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 10l9-6 9 6M4 10h16v9H4z"/><path d="M8 14v3M12 14v3M16 14v3"/></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">Net Banking</span>
                                <span class="block text-[11px] text-slate-400">All major banks</span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                        </button>

                        <!-- Wallets -->
                        <button type="button" data-rzp-method="wallet" class="rzp-row flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-left transition hover:border-brand-400 hover:shadow-sm dark:border-slate-700 dark:bg-slate-800">
                            <span class="flex h-8 w-16 flex-none items-center gap-1">
                                <svg viewBox="0 0 24 24" class="h-5 w-5" aria-label="PhonePe"><rect width="24" height="24" rx="5" fill="#5F259F"/><text x="12" y="16" text-anchor="middle" font-family="Arial" font-size="10" font-weight="700" fill="#fff">Pe</text></svg>
                                <span class="text-[11px] font-extrabold leading-none"><span class="text-[#00BAF2]">pay</span><span class="text-[#012B72]">tm</span></span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold">Wallets</span>
                                <span class="block text-[11px] text-slate-400">Paytm, PhonePe, Mobikwik &amp; more</span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                        </button>
                    </div>

                    <button id="pay-razorpay" data-rzp-method="" class="mt-4 w-full rounded-lg bg-brand-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-700">
                        Pay <?= $this->e($totalFmt) ?>
                    </button>
                </div>
            <?php endif; ?>

            <?php if (!empty($gateways['paypal'])): ?>
                <div class="rounded-2xl border border-slate-200 p-5 dark:border-slate-700">
                    <div class="font-semibold">Pay with PayPal</div>
                    <a href="<?= $this->e(url('payment/paypal/create?invoice=' . (int) $pending['invoice_id'])) ?>"
                       class="mt-4 flex w-full items-center gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-left transition hover:border-[#0070ba] hover:shadow-sm dark:border-slate-700 dark:bg-slate-800">
                        <span class="flex h-8 w-16 flex-none items-center">
                            <span class="text-lg font-extrabold italic leading-none tracking-tight"><span class="text-[#003087]">Pay</span><span class="text-[#009CDE]">Pal</span></span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold">PayPal</span>
                            <span class="block text-[11px] text-slate-400">Pay securely with your PayPal account</span>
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
