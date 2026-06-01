<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<int,array<string,mixed>> $featured
 */
use function DedicatedCart\Support\url;
$this->layout('layouts.app', ['title' => $title ?? 'Dedicated Servers']);
?>
<?php $this->section('content'); ?>

<!-- Hero -->
<section class="relative overflow-hidden bg-gradient-to-b from-white to-slate-50 dark:from-slate-950 dark:to-slate-900">
    <div class="absolute inset-0 -z-10 opacity-60 [mask-image:radial-gradient(60%_50%_at_50%_0%,#000,transparent)]">
        <div class="absolute left-1/2 top-0 h-[40rem] w-[80rem] -translate-x-1/2 rounded-full bg-brand-500/10 blur-3xl"></div>
    </div>
    <div class="mx-auto max-w-7xl px-4 py-20 text-center sm:px-6 lg:px-8 lg:py-28">
        <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 dark:border-brand-800/60 dark:bg-brand-900/30 dark:text-brand-300">
            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Instant provisioning &middot; 99.99% uptime
        </span>
        <h1 class="mx-auto mt-6 max-w-3xl text-4xl font-extrabold tracking-tight sm:text-5xl lg:text-6xl">
            Bare-metal <span class="bg-gradient-to-r from-brand-500 to-indigo-500 bg-clip-text text-transparent">dedicated servers</span> built for performance
        </h1>
        <p class="mx-auto mt-5 max-w-2xl text-lg text-slate-600 dark:text-slate-300">
            Enterprise hardware, fully customizable. Choose your CPU, RAM, storage and control panel, then deploy in minutes with transparent billing.
        </p>
        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            <a href="<?= $this->e(url('servers')) ?>" class="rounded-xl bg-brand-600 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-700">Browse servers</a>
            <a href="<?= $this->e(url('compare')) ?>" class="rounded-xl border border-slate-300 px-6 py-3 text-sm font-semibold text-slate-700 transition hover:border-brand-400 dark:border-slate-700 dark:text-slate-200">Compare plans</a>
        </div>
        <div class="mt-12 grid grid-cols-2 gap-6 sm:grid-cols-4">
            <?php foreach ([
                ['99.99%', 'Uptime SLA'], ['<30s', 'Provisioning'], ['24/7', 'Expert support'], ['10 Gbps', 'Network ports'],
            ] as $stat): ?>
                <div class="rounded-2xl border border-slate-200 bg-white/60 p-4 text-center dark:border-slate-800 dark:bg-slate-900/60">
                    <div class="text-2xl font-extrabold text-brand-600"><?= $this->e($stat[0]) ?></div>
                    <div class="mt-1 text-xs font-medium uppercase tracking-wide text-slate-500"><?= $this->e($stat[1]) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Featured plans -->
<section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
    <div class="flex items-end justify-between">
        <div>
            <h2 class="text-2xl font-bold tracking-tight sm:text-3xl">Popular configurations</h2>
            <p class="mt-2 text-slate-500 dark:text-slate-400">Hand-picked plans to get you started fast.</p>
        </div>
        <a href="<?= $this->e(url('servers')) ?>" class="hidden text-sm font-semibold text-brand-600 hover:underline sm:block">View all &rarr;</a>
    </div>

    <?php if (empty($featured)): ?>
        <div class="mt-8 rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500 dark:border-slate-700">
            No server products are configured yet. Add dedicated server products in WHMCS to see them here.
        </div>
    <?php else: ?>
        <div class="mt-8 grid gap-6 md:grid-cols-3">
            <?php foreach ($featured as $product): ?>
                <?= $this->partial('products.partials.card', ['product' => $product]) ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php $this->endSection(); ?>
