<?php
/** @var \DedicatedCart\Core\View $this */
use function DedicatedCart\Support\url;
$this->layout('layouts.app', ['title' => 'Not found']);
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-xl px-4 py-24 text-center">
    <div class="text-7xl font-extrabold text-brand-600">404</div>
    <h1 class="mt-4 text-2xl font-bold">Page not found</h1>
    <p class="mt-2 text-slate-500">The page or server you're looking for doesn't exist.</p>
    <a href="<?= $this->e(url('servers')) ?>" class="mt-6 inline-block rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Browse servers</a>
</div>
<?php $this->endSection(); ?>
