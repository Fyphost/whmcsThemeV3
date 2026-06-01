<?php
/** @var \DedicatedCart\Core\View $this */
$flash_success = $flash_success ?? null;
$flash_error = $flash_error ?? null;
if (!$flash_success && !$flash_error) {
    return;
}
?>
<div class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8" x-data="{ show: true }" x-show="show">
    <?php if ($flash_success): ?>
        <div class="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/50 dark:bg-emerald-900/30 dark:text-emerald-200">
            <svg class="mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M5 13l4 4L19 7"/></svg>
            <span class="flex-1"><?= $this->e((string) $flash_success) ?></span>
            <button @click="show = false" class="text-emerald-500">&times;</button>
        </div>
    <?php endif; ?>
    <?php if ($flash_error): ?>
        <div class="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/50 dark:bg-rose-900/30 dark:text-rose-200">
            <svg class="mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <span class="flex-1"><?= $this->e((string) $flash_error) ?></span>
            <button @click="show = false" class="text-rose-500">&times;</button>
        </div>
    <?php endif; ?>
</div>
