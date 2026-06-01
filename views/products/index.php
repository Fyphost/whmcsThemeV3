<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<int,array<string,mixed>> $products
 * @var array<int,array{id:int,name:string}> $groups
 * @var array<int,string> $locations
 * @var array<string,mixed> $filters
 */
use function DedicatedCart\Support\url;
$this->layout('layouts.app', ['title' => $title ?? 'Dedicated Servers']);
?>
<?php $this->section('content'); ?>
<div class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <h1 class="text-3xl font-extrabold tracking-tight">Dedicated Servers</h1>
        <p class="mt-2 text-slate-500 dark:text-slate-400">Choose a base configuration, then customize every component.</p>
    </div>
</div>

<div class="mx-auto max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid lg:grid-cols-[260px_1fr] lg:px-8">
    <!-- Filters -->
    <aside class="mb-8 lg:mb-0">
        <form method="get" action="<?= $this->e(url('servers')) ?>" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div>
                <label class="text-xs font-semibold uppercase tracking-wide text-slate-400">Search</label>
                <input type="search" name="q" value="<?= $this->e((string) $filters['search']) ?>" placeholder="e.g. Xeon, NVMe"
                    class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-800">
            </div>

            <?php if (!empty($groups)): ?>
            <div>
                <label class="text-xs font-semibold uppercase tracking-wide text-slate-400">Category</label>
                <select name="group" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <option value="">All categories</option>
                    <?php foreach ($groups as $group): ?>
                        <option value="<?= (int) $group['id'] ?>" <?= ((int) $filters['group'] === (int) $group['id']) ? 'selected' : '' ?>>
                            <?= $this->e($group['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if (!empty($locations)): ?>
            <div>
                <label class="text-xs font-semibold uppercase tracking-wide text-slate-400">Location</label>
                <select name="location" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <option value="">Any location</option>
                    <?php foreach ($locations as $loc): ?>
                        <option value="<?= $this->e($loc) ?>" <?= ($filters['location'] === $loc) ? 'selected' : '' ?>><?= $this->e($loc) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div>
                <label class="text-xs font-semibold uppercase tracking-wide text-slate-400">Sort by</label>
                <select name="sort" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <?php foreach (['recommended' => 'Recommended', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name'] as $val => $label): ?>
                        <option value="<?= $val ?>" <?= ($filters['sort'] === $val) ? 'selected' : '' ?>><?= $this->e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="w-full rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Apply filters</button>
            <a href="<?= $this->e(url('servers')) ?>" class="block text-center text-xs text-slate-400 hover:text-brand-600">Reset</a>
        </form>
    </aside>

    <!-- Results -->
    <div>
        <div class="mb-4 text-sm text-slate-500"><?= count($products) ?> server<?= count($products) === 1 ? '' : 's' ?> available</div>
        <?php if (empty($products)): ?>
            <div class="rounded-2xl border border-dashed border-slate-300 p-12 text-center text-slate-500 dark:border-slate-700">
                No servers match your filters.
            </div>
        <?php else: ?>
            <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                <?php foreach ($products as $product): ?>
                    <?= $this->partial('products.partials.card', ['product' => $product]) ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php $this->endSection(); ?>
