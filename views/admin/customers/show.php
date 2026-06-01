<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $client
 * @var array<int,array<string,mixed>> $services
 * @var array<int,array<string,mixed>> $orders
 * @var array<int,array<string,mixed>> $invoices
 */
use function DedicatedCart\Support\url;
$this->layout('admin.layouts.admin', ['title' => 'Customer', 'active' => 'customers']);
?>
<?php $this->section('content'); ?>
<a href="<?= $this->e(url('admin/customers')) ?>" class="text-sm text-slate-400 hover:text-brand-600">&larr; Back to customers</a>

<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-lg font-bold"><?= $this->e(($client['firstname'] ?? '') . ' ' . ($client['lastname'] ?? '')) ?></h2>
        <p class="text-sm text-slate-500"><?= $this->e((string) $client['email']) ?></p>
        <dl class="mt-4 space-y-1 text-sm">
            <div class="flex justify-between"><dt class="text-slate-400">Company</dt><dd><?= $this->e((string) ($client['companyname'] ?? '')) ?: '—' ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Phone</dt><dd><?= $this->e((string) ($client['phonenumber'] ?? '')) ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Country</dt><dd><?= $this->e((string) ($client['country'] ?? '')) ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Joined</dt><dd><?= $this->e((string) ($client['datecreated'] ?? '')) ?></dd></div>
        </dl>
    </div>

    <div class="lg:col-span-2 space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="border-b border-slate-200 px-6 py-4 dark:border-slate-800"><h3 class="font-bold">Services (<?= count($services) ?>)</h3></div>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php if (empty($services)): ?><tr><td class="px-6 py-6 text-center text-slate-400">No services.</td></tr><?php endif; ?>
                    <?php foreach ($services as $s): ?>
                        <tr><td class="px-6 py-3"><?= $this->e((string) ($s['product'] ?? '')) ?> <span class="text-slate-400"><?= $this->e((string) $s['domain']) ?></span></td><td class="px-6 py-3 text-right"><?= $this->partial('admin.partials.status', ['status' => $s['status']]) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h3 class="font-bold">Recent orders</h3>
                <ul class="mt-3 space-y-2 text-sm">
                    <?php foreach (array_slice($orders, 0, 6) as $o): ?>
                        <li class="flex justify-between"><a href="<?= $this->e(url('admin/orders/' . $o['id'])) ?>" class="text-brand-600">#<?= $this->e((string) $o['ordernum']) ?></a><span class="text-slate-400"><?= $this->e((string) $o['status']) ?></span></li>
                    <?php endforeach; ?>
                    <?php if (empty($orders)): ?><li class="text-slate-400">No orders.</li><?php endif; ?>
                </ul>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h3 class="font-bold">Recent invoices</h3>
                <ul class="mt-3 space-y-2 text-sm">
                    <?php foreach (array_slice($invoices, 0, 6) as $i): ?>
                        <li class="flex justify-between"><span>#<?= (int) $i['id'] ?> · <?= $this->e(number_format((float) $i['total'], 2)) ?></span><span class="text-slate-400"><?= $this->e((string) $i['status']) ?></span></li>
                    <?php endforeach; ?>
                    <?php if (empty($invoices)): ?><li class="text-slate-400">No invoices.</li><?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php $this->endSection(); ?>
