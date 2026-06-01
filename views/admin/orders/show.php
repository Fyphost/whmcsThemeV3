<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $order
 * @var array<string,mixed>|null $client
 * @var array<int,array<string,mixed>> $services
 * @var array<string,mixed>|null $invoice
 */
use function DedicatedCart\Support\url;
$this->layout('admin.layouts.admin', ['title' => 'Order #' . ($order['ordernum'] ?? ''), 'active' => 'orders']);
?>
<?php $this->section('content'); ?>
<a href="<?= $this->e(url('admin/orders')) ?>" class="text-sm text-slate-400 hover:text-brand-600">&larr; Back to orders</a>

<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <div class="lg:col-span-2 space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold">Order #<?= $this->e((string) $order['ordernum']) ?></h2>
                <?= $this->partial('admin.partials.status', ['status' => $order['status']]) ?>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-slate-400">Placed</dt><dd><?= $this->e((string) $order['date']) ?></dd></div>
                <div><dt class="text-slate-400">Payment method</dt><dd><?= $this->e((string) $order['paymentmethod']) ?></dd></div>
                <div><dt class="text-slate-400">Amount</dt><dd class="font-semibold"><?= $this->e(number_format((float) $order['amount'], 2)) ?></dd></div>
                <div><dt class="text-slate-400">IP address</dt><dd><?= $this->e((string) ($order['ipaddress'] ?? '')) ?></dd></div>
            </dl>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="border-b border-slate-200 px-6 py-4 dark:border-slate-800"><h3 class="font-bold">Services</h3></div>
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase text-slate-400"><tr><th class="px-6 py-3">Product</th><th class="px-6 py-3">Hostname</th><th class="px-6 py-3">Cycle</th><th class="px-6 py-3">Amount</th><th class="px-6 py-3">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($services as $s): ?>
                        <tr>
                            <td class="px-6 py-3 font-medium"><?= $this->e((string) ($s['product'] ?? '—')) ?></td>
                            <td class="px-6 py-3 text-slate-500"><?= $this->e((string) $s['domain']) ?: '—' ?></td>
                            <td class="px-6 py-3 text-slate-500"><?= $this->e((string) $s['billingcycle']) ?></td>
                            <td class="px-6 py-3"><?= $this->e(number_format((float) $s['amount'], 2)) ?></td>
                            <td class="px-6 py-3"><?= $this->partial('admin.partials.status', ['status' => $s['status']]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
            <h3 class="font-bold">Customer</h3>
            <?php if ($client): ?>
                <p class="mt-3 font-medium"><?= $this->e(($client['firstname'] ?? '') . ' ' . ($client['lastname'] ?? '')) ?></p>
                <p class="text-sm text-slate-500"><?= $this->e((string) $client['email']) ?></p>
                <p class="text-sm text-slate-500"><?= $this->e((string) ($client['phonenumber'] ?? '')) ?></p>
                <a href="<?= $this->e(url('admin/customers/' . $client['id'])) ?>" class="mt-3 inline-block text-sm text-brand-600 hover:underline">View customer &rarr;</a>
            <?php else: ?>
                <p class="mt-3 text-sm text-slate-400">Customer not found.</p>
            <?php endif; ?>
        </div>

        <?php if ($invoice): ?>
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h3 class="font-bold">Invoice #<?= (int) $invoice['id'] ?></h3>
                <dl class="mt-3 space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-400">Total</dt><dd class="font-semibold"><?= $this->e(number_format((float) $invoice['total'], 2)) ?></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-400">Status</dt><dd><?= $this->partial('admin.partials.status', ['status' => $invoice['status']]) ?></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-400">Due</dt><dd><?= $this->e((string) $invoice['duedate']) ?></dd></div>
                </dl>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php $this->endSection(); ?>
