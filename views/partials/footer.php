<?php
/** @var \DedicatedCart\Core\View $this */
use function DedicatedCart\Support\config;
$appName = (string) config('app.name', 'Fyphost');
$year = date('Y');
?>
<footer class="mt-20 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950">
    <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-3 px-4 py-6 text-sm text-slate-500 sm:flex-row sm:px-6 lg:px-8">
        <p>&copy; <?= $year ?> Fyphost. All rights reserved.</p>
        <div class="flex items-center gap-5">
            <a href="https://www.fyphost.com/privacy" target="_blank" rel="noopener" class="transition hover:text-brand-600">Privacy Policy</a>
            <a href="https://www.fyphost.com/terms" target="_blank" rel="noopener" class="transition hover:text-brand-600">Terms of Service</a>
        </div>
    </div>
</footer>
