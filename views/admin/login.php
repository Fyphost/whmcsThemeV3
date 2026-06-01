<?php
/** @var \DedicatedCart\Core\View $this */
use function DedicatedCart\Support\url;
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin sign in</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config={darkMode:'class',theme:{extend:{colors:{brand:{600:'#1f66f1',700:'#1850de'}}}}}</script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body{font-family:Inter,sans-serif}</style>
</head>
<body class="grid min-h-screen place-items-center bg-slate-950 text-slate-100">
    <div class="w-full max-w-sm rounded-2xl border border-slate-800 bg-slate-900 p-8 shadow-2xl">
        <div class="mb-6 flex items-center gap-2 font-extrabold">
            <span class="grid h-9 w-9 place-items-center rounded-lg bg-brand-600 text-white text-sm">DC</span>
            Cart Admin
        </div>
        <h1 class="text-xl font-bold">Sign in</h1>
        <p class="mt-1 text-sm text-slate-400">Use your WHMCS admin credentials.</p>

        <?php if (!empty($flash_error)): ?>
            <div class="mt-4 rounded-lg border border-rose-800/50 bg-rose-900/30 px-4 py-2 text-sm text-rose-200"><?= $this->e((string) $flash_error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= $this->e(url('admin/login')) ?>" class="mt-6 space-y-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf_token ?? '') ?>">
            <div>
                <label class="text-sm font-medium">Username</label>
                <input type="text" name="username" required autofocus class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2.5 text-sm focus:border-brand-600">
            </div>
            <div>
                <label class="text-sm font-medium">Password</label>
                <input type="password" name="password" required class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2.5 text-sm focus:border-brand-600">
            </div>
            <button type="submit" class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Sign in</button>
        </form>
    </div>
</body>
</html>
