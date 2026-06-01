<?php
/**
 * Main storefront layout.
 *
 * @var \DedicatedCart\Core\View $this
 * @var string $title
 */
use function DedicatedCart\Support\config;
use function DedicatedCart\Support\url;

$appName = (string) config('app.name', 'Dedicated Servers');
$title = $title ?? $appName;
$csrf = $csrf_token ?? '';
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth" x-data="{ dark: localStorage.getItem('theme') === 'dark' }" :class="{ 'dark': dark }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= $this->e($csrf) ?>">
    <title><?= $this->e($title) ?> &middot; <?= $this->e($appName) ?></title>
    <meta name="description" content="High performance dedicated servers. Configure, order and deploy in minutes.">
    <script>
        // Apply theme before paint to avoid flash of incorrect theme.
        if (localStorage.getItem('theme') === 'dark') { document.documentElement.classList.add('dark'); }
        window.CART_BASE = "<?= $this->e(url('')) ?>";
        window.CSRF_TOKEN = "<?= $this->e($csrf) ?>";
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        brand: {
                            50: '#eef6ff', 100: '#d9ebff', 200: '#bcdcff', 300: '#8ec6ff',
                            400: '#59a6ff', 500: '#3385fc', 600: '#1f66f1', 700: '#1850de',
                            800: '#1a43b4', 900: '#1b3c8e', 950: '#152656'
                        }
                    },
                    fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'] }
                }
            }
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $this->e(url('assets/css/app.css')) ?>">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100 font-sans">
    <?= $this->partial('partials.header') ?>

    <?= $this->partial('partials.flash', ['flash_success' => $flash_success ?? null, 'flash_error' => $flash_error ?? null]) ?>

    <main class="min-h-[60vh]">
        <?= $this->yield('content') ?>
    </main>

    <?= $this->partial('partials.footer') ?>

    <script src="<?= $this->e(url('assets/js/cart.js')) ?>"></script>
    <?= $this->yield('scripts') ?>
</body>
</html>
