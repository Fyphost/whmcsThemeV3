<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $order
 * @var bool $paid
 */
use function DedicatedCart\Support\url;
use function DedicatedCart\Support\config;
$this->layout('layouts.app', ['title' => 'Order complete']);
$cur = $order['currency'] ?? ['prefix' => ''];
$totalFmt = ($cur['prefix'] ?? '') . number_format((float) ($order['total'] ?? 0), 2) . ($cur['suffix'] ?? '');
// Generate the WHMCS SSO token ON DEMAND via this route (it 302-redirects to a
// fresh single-use token), passing the purchased service so it lands on the
// product. Never embed the raw token URL - it is single-use and expires fast.
$sid = (int) ($order['service_id'] ?? 0);
$ordersUrl = url('sso/whmcs') . ($sid > 0 ? ('?service_id=' . $sid) : '');
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-xl px-4 py-16 text-center">
    <div class="mx-auto grid h-16 w-16 place-items-center rounded-full <?= $paid ? 'bg-emerald-100 text-emerald-600' : 'bg-amber-100 text-amber-600' ?>">
        <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <?php if ($paid): ?><path d="M5 13l4 4L19 7"/><?php else: ?><path d="M12 8v4m0 4h.01M12 3a9 9 0 100 18 9 9 0 000-18z"/><?php endif; ?>
        </svg>
    </div>

    <h1 class="mt-6 text-3xl font-extrabold tracking-tight">
        <?= $paid ? 'Payment received!' : 'Order placed!' ?>
    </h1>
    <p class="mt-2 text-slate-500">
        <?= $paid
            ? 'Thank you. Your server is being provisioned and a receipt has been emailed to you.'
            : 'Your order has been placed. Complete payment to start provisioning.' ?>
    </p>

    <?php if (!empty($order['formatted_savings']) && (float) ($order['savings'] ?? 0) > 0): ?>
        <div class="mx-auto mt-5 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-4 py-2 text-sm font-bold text-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-300">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M5 13l4 4L19 7"/></svg>
            You saved <?= $this->e((string) $order['formatted_savings']) ?> on this order
        </div>
    <?php endif; ?>

    <div class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 text-left dark:border-slate-800 dark:bg-slate-900">
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-slate-500">Order number</dt><dd class="font-semibold">#<?= $this->e((string) ($order['order_num'] ?? '')) ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Invoice</dt><dd class="font-semibold">#<?= (int) ($order['invoice_id'] ?? 0) ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Total</dt><dd class="font-semibold"><?= $this->e($totalFmt) ?></dd></div>
            <?php foreach (($order['domains'] ?? []) as $d): ?>
            <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Domain</dt>
                <dd class="min-w-0 break-all text-right font-semibold">
                    <?= $this->e((string) $d['domain']) ?>
                    · <span class="<?= !empty($d['free']) ? 'text-emerald-600' : '' ?>"><?= !empty($d['free']) ? 'Free (1 yr)' : $this->e((string) $d['price']) ?></span>
                    <?php if (!empty($d['registered'])): ?>
                        <span class="block text-xs font-normal text-slate-400">
                            Registration · <?= $this->e((string) ($d['period'] ?? '1 Year')) ?><?= !empty($d['privacy']) ? ' · privacy included' : '' ?>
                        </span>
                    <?php endif; ?>
                </dd>
            </div>
            <?php endforeach; ?>
            <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd class="font-semibold <?= $paid ? 'text-emerald-600' : 'text-amber-600' ?>"><?= $paid ? 'Paid' : 'Awaiting payment' ?></dd></div>
        </dl>
    </div>

    <?php if ($paid): ?>
        <!-- SSO to the WHMCS order overview is offered ONLY after a completed payment. -->
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="<?= $this->e($ordersUrl) ?>" class="rounded-xl bg-brand-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">View your orders</a>
            <a href="<?= $this->e((string) config('catalog.url', url('/'))) ?>" class="rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-semibold dark:border-slate-700">Order more</a>
        </div>
        <p class="mt-4 text-xs text-slate-400">Taking you to your order overview&hellip;</p>
    <?php else: ?>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="<?= $this->e(url('checkout/payment')) ?>" class="rounded-xl bg-brand-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Complete payment</a>
            <a href="<?= $this->e((string) config('catalog.url', url('/'))) ?>" class="rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-semibold dark:border-slate-700">Order more</a>
        </div>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>

<?php if ($paid): ?>
<?php $this->section('scripts'); ?>
<script>
(function () {
    // After a successful payment, take the customer to their WHMCS order overview.
    setTimeout(function () { window.location.href = <?= json_encode($ordersUrl) ?>; }, 3500);
})();
</script>
<?php $this->endSection(); ?>
<?php endif; ?>
