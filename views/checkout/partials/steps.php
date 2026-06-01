<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var int $step
 */
$steps = [1 => 'Your details', 2 => 'Billing', 3 => 'Review', 4 => 'Payment'];
$current = $step ?? 1;
?>
<ol class="mb-8 flex items-center gap-2 text-sm">
    <?php foreach ($steps as $num => $label): ?>
        <li class="flex flex-1 items-center gap-2">
            <span class="grid h-8 w-8 flex-none place-items-center rounded-full text-xs font-bold
                <?= $num < $current ? 'bg-emerald-500 text-white' : ($num === $current ? 'bg-brand-600 text-white' : 'bg-slate-200 text-slate-500 dark:bg-slate-700') ?>">
                <?php if ($num < $current): ?>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path d="M5 13l4 4L19 7"/></svg>
                <?php else: ?>
                    <?= $num ?>
                <?php endif; ?>
            </span>
            <span class="hidden font-medium <?= $num === $current ? 'text-brand-600' : 'text-slate-500' ?> sm:inline"><?= $this->e($label) ?></span>
            <?php if ($num < 4): ?>
                <span class="mx-1 hidden h-px flex-1 bg-slate-200 dark:bg-slate-700 sm:block"></span>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>
