<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$currentPath = is_string($currentPath) ? $currentPath : '/';
?>
<!doctype html>
<html lang="<?= htmlspecialchars($_SESSION['user_preferences']['langue'] ?? 'fr', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title . ' | ' . $appName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
    <meta name="theme-color" content="#f4f7f2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="/css/style.css">
</head>

<body>
    <aside class="site-sidebar">
        <a class="brand" href="/"
            aria-label="<?= htmlspecialchars($appName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> - accueil">
            <?= htmlspecialchars($appName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
        </a>
        <p class="sidebar-subtitle"><?= htmlspecialchars(t('brand.tagline'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>

        <?php $role = is_array($client) ? ($client['role'] ?? '') : ''; ?>
        <?php $isAdmin = $role === 'admin'; ?>
        <?php $isManager = in_array($role, ['gestionnaire', 'admin'], true); ?>
        <?php $isOrderStaff = in_array($role, ['utilisateur', 'gestionnaire', 'admin'], true); ?>
        <?php $isClient = is_array($client) && ($client['role'] ?? '') === 'client'; ?>
        <?php $navLabel = $isAdmin ? t('nav.label_admin') : ($isManager ? t('nav.label_manager') : ($isOrderStaff ? t('nav.label_staff') : t('nav.label_main'))); ?>
        <nav class="main-nav<?= $isOrderStaff ? ' main-nav-admin' : '' ?>"
            aria-label="<?= htmlspecialchars($navLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <a class="nav-link<?= $currentPath === '/' ? ' is-active' : '' ?>" href="/"><?= htmlspecialchars(t('nav.catalogue'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
            <?php if ($isManager): ?>
                <a class="nav-link<?= $currentPath === '/admin' ? ' is-active' : '' ?>" href="/admin"><?= htmlspecialchars(t('nav.dashboard'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
            <?php endif; ?>
            <?php if ($isOrderStaff): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/commandes') ? ' is-active' : '' ?>"
                    href="/admin/commandes"><?= htmlspecialchars(t('nav.orders'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
            <?php endif; ?>
            <?php if ($isManager): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/produits') ? ' is-active' : '' ?>"
                    href="/admin/produits"><?= htmlspecialchars(t('nav.products'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/corbeille') ? ' is-active' : '' ?>"
                    href="/admin/corbeille"><?= htmlspecialchars(t('nav.trash'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/clients') ? ' is-active' : '' ?>"
                    href="/admin/clients"><?= htmlspecialchars(t('nav.clients'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/acces') ? ' is-active' : '' ?>"
                    href="/admin/acces"><?= htmlspecialchars(t('nav.access'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/journal') ? ' is-active' : '' ?>"
                    href="/admin/journal"><?= htmlspecialchars(t('nav.audit'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
            <?php endif; ?>
            <?php if ($isClient || !is_array($client)): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/panier') ? ' is-active' : '' ?>" href="/panier">
                    <?= htmlspecialchars(t('nav.cart'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> <span class="nav-count" data-cart-count><?= (int) $cartCount ?></span>
                </a>
            <?php endif; ?>
            <?php if ($isClient): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/compte') ? ' is-active' : '' ?>" href="/compte"><?= htmlspecialchars(t('nav.account'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
                <a class="nav-link<?= str_starts_with($currentPath, '/profil') ? ' is-active' : '' ?>" href="/profil"><?= htmlspecialchars(t('nav.profile'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
            <?php endif; ?>
            <?php if (is_array($client)): ?>
                <a class="nav-link<?= $currentPath === '/preferences' ? ' is-active' : '' ?>" href="/preferences"><?= htmlspecialchars(t('nav.preferences'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
            <?php endif; ?>
        </nav>

        <?php if (is_array($client)): ?>
            <form action="/deconnexion" method="post" class="sidebar-logout">
                <input type="hidden" name="csrf_token"
                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <button type="submit"><?= htmlspecialchars(t('nav.logout'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
            </form>
        <?php endif; ?>

        <p class="sidebar-note">Boutique en ligne<br>Livraison à domicile</p>
    </aside>

    <div class="site-main">
        <div id="network-status" class="network-status" role="status" aria-live="polite" hidden
            data-offline-message="<?= htmlspecialchars(t('network.offline'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
            data-online-message="<?= htmlspecialchars(t('network.online'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
            data-failed-message="<?= htmlspecialchars(t('network.failed'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
            data-server-error="<?= htmlspecialchars(t('network.server_error'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
            data-retry-label="<?= htmlspecialchars(t('network.retry'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        </div>
        <main class="main-content">
            <?php if (!is_array($client)): ?>
                <aside class="visitor-banner">
                    <div>
                        <p class="eyebrow"><?= htmlspecialchars(t('visitor.eyebrow'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                        <h1><?= htmlspecialchars(t('visitor.title'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
                    </div>
                    <a class="button-link button-outline" href="/connexion"><?= htmlspecialchars(t('nav.signin'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
                </aside>
            <?php endif; ?>
            <div class="page-content">
                <?php if (is_array($flash)): ?>
                    <div class="initial-toast" data-initial-toast
                        data-type="<?= htmlspecialchars($flash['type'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                        data-message="<?= htmlspecialchars($flash['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                        hidden></div>
                <?php endif; ?>
                <?= $content ?>
            </div>
        </main>
        <footer class="site-footer"><?= htmlspecialchars(t('footer'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></footer>
    </div>
    <div class="toast-container" id="toast-container" aria-live="polite" aria-atomic="false"></div>
    <script src="/js/app.js" defer></script>
</body>

</html>
