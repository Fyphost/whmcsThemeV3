<?php
/**
 * Admin layout.
 * @var \DedicatedCart\Core\View $this
 * @var string $title
 * @var string $active
 */
use function DedicatedCart\Support\config;
use function DedicatedCart\Support\url;
$active = $active ?? '';
$nav = [
    'dashboard' => ['Dashboard', 'admin', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
    'orders'    => ['Orders', 'admin/orders', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
    'customers' => ['Customers', 'admin/customers', 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-1.13a4 4 0 10-4-4 4 4 0 004 4z'],
    'analytics' => ['Analytics', 'admin/analytics', 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
    'abandoned' => ['Abandoned Carts', 'admin/abandoned', 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17'],
];
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= $this->e($csrf_token ?? '') ?>">
    <title><?= $this->e($title ?? 'Admin') ?> · Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { darkMode: 'class', theme: { extend: { colors: { brand: { 500:'#3385fc',600:'#1f66f1',700:'#1850de' } } } } }</script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body{font-family:Inter,sans-serif}</style>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="min-h-screen bg-slate-100 text-slate-800 dark:bg-slate-950 dark:text-slate-100">
<div class="flex min-h-screen">
    <!-- Sidebar -->
    <aside class="hidden w-64 flex-none flex-col border-r border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900 lg:flex">
        <div class="flex h-16 items-center gap-2 border-b border-slate-200 px-6 font-extrabold dark:border-slate-800">
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-brand-600 text-white text-xs">DC</span>
            Cart Admin
        </div>
        <nav class="flex-1 space-y-1 p-4">
            <?php foreach ($nav as $key => $item): ?>
                <a href="<?= $this->e(url($item[1])) ?>" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition <?= $active === $key ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' ?>">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $item[2] ?>"/></svg>
                    <?= $this->e($item[0]) ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="border-t border-slate-200 p-4 text-xs text-slate-400 dark:border-slate-800">
            <div class="mb-2">Signed in as <span class="font-semibold text-slate-600 dark:text-slate-200"><?= $this->e((string) ($admin_username ?? 'admin')) ?></span></div>
            <a href="<?= $this->e(url('admin/logout')) ?>" class="text-rose-500 hover:underline">Sign out</a>
        </div>
    </aside>

    <!-- Main -->
    <div class="flex flex-1 flex-col">
        <header class="flex h-16 items-center justify-between border-b border-slate-200 bg-white px-6 dark:border-slate-800 dark:bg-slate-900">
            <h1 class="text-lg font-bold"><?= $this->e($title ?? '') ?></h1>
            <a href="<?= $this->e(url('/')) ?>" target="_blank" class="text-sm text-brand-600 hover:underline">View storefront &rarr;</a>
        </header>

        <?php if (!empty($flash_success)): ?>
            <div class="mx-6 mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-800 dark:border-emerald-800/50 dark:bg-emerald-900/30 dark:text-emerald-200"><?= $this->e((string) $flash_success) ?></div>
        <?php endif; ?>
        <?php if (!empty($flash_error)): ?>
            <div class="mx-6 mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-2 text-sm text-rose-800 dark:border-rose-800/50 dark:bg-rose-900/30 dark:text-rose-200"><?= $this->e((string) $flash_error) ?></div>
        <?php endif; ?>

        <main class="flex-1 p-6"><?= $this->yield('content') ?></main>
    </div>
</div>
</body>
</html>
