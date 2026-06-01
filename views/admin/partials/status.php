<?php
/** @var \DedicatedCart\Core\View $this */
$status = (string) ($status ?? '');
$map = [
    'Active'    => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
    'Paid'      => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
    'Pending'   => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
    'Unpaid'    => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
    'Fraud'     => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300',
    'Cancelled' => 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-300',
];
$cls = $map[$status] ?? 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300';
?>
<span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $cls ?>"><?= $this->e($status ?: '—') ?></span>
