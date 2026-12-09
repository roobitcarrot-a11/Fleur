<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$currentPath = is_string($currentPath) ? $currentPath : '/';
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title . ' | ' . $appName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
    <meta name="theme-color" content="#f4f7f2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>
    <aside class="site-sidebar">
        <a class="brand" href="/" aria-label="<?= htmlspecialchars($appName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> - accueil">
            <?= htmlspecialchars($appName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
        </a>
        <p class="sidebar-subtitle">Fleurs choisies avec soin</p>

        <?php $role = is_array($client) ? ($client['role'] ?? '') : ''; ?>
        <?php $isAdmin = $role === 'admin'; ?>
        <?php $isManager = in_array($role, ['gestionnaire', 'admin'], true); ?>
        <?php $isOrderStaff = in_array($role, ['gestionnaire', 'admin'], true); ?>
        <?php $isClient = is_array($client) && in_array($role, ['client', 'utilisateur'], true); ?>
        <?php $navLabel = $isAdmin ? 'Navigation administrateur' : ($isManager ? 'Navigation gestionnaire' : ($isOrderStaff ? 'Navigation utilisateur' : 'Navigation principale')); ?>
        <nav class="main-nav<?= $isOrderStaff ? ' main-nav-admin' : '' ?>" aria-label="<?= htmlspecialchars($navLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <a class="nav-link<?= $currentPath === '/' ? ' is-active' : '' ?>" href="/">Catalogue</a>
            <?php if ($isManager): ?>
                <a class="nav-link<?= $currentPath === '/admin' ? ' is-active' : '' ?>" href="/admin">Tableau de bord</a>
            <?php endif; ?>
            <?php if ($isOrderStaff): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/commandes') ? ' is-active' : '' ?>" href="/admin/commandes">Commandes</a>
            <?php endif; ?>
            <?php if ($isManager): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/produits') ? ' is-active' : '' ?>" href="/admin/produits">Produits et promotions</a>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/clients') ? ' is-active' : '' ?>" href="/admin/clients">Clients</a>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/admin/acces') ? ' is-active' : '' ?>" href="/admin/acces">Comptes et rôles</a>
            <?php endif; ?>
            <?php if ($isClient || !is_array($client)): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/panier') ? ' is-active' : '' ?>" href="/panier">
                    Panier <span class="nav-count"><?= (int) $cartCount ?></span>
                </a>
            <?php endif; ?>
            <?php if ($isClient): ?>
                <a class="nav-link<?= str_starts_with($currentPath, '/compte') ? ' is-active' : '' ?>" href="/compte">Mon compte</a>
                <a class="nav-link<?= str_starts_with($currentPath, '/profil') ? ' is-active' : '' ?>" href="/profil">Mes commandes</a>
            <?php endif; ?>
            <?php if ($isOrderStaff || $isClient): ?>
                <form action="/deconnexion" method="post" class="nav-logout">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                    <button type="submit" class="nav-link nav-button">Déconnexion</button>
                </form>
            <?php endif; ?>
        </nav>

        <p class="sidebar-note">Boutique en ligne<br>Livraison à domicile</p>
    </aside>

    <div class="site-main">
        <main class="main-content">
            <?php if (!is_array($client)): ?>
                <aside class="visitor-banner">
                    <div>
                        <p class="eyebrow">Espace personnel</p>
                        <h1>Vous n’êtes pas connecté</h1>
                    </div>
                    <a class="button-link button-outline" href="/connexion">Se connecter</a>
                </aside>
            <?php endif; ?>
            <div class="page-content">
            <?php if (is_array($flash)): ?>
                <div class="initial-toast" data-initial-toast data-type="<?= htmlspecialchars($flash['type'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-message="<?= htmlspecialchars($flash['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-field-errors="<?= htmlspecialchars(json_encode($flash['fieldErrors'] ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-error-form="<?= htmlspecialchars($fieldErrorForm, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" data-error-id="<?= htmlspecialchars($fieldErrorId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" hidden></div>
            <?php endif; ?>
            <?= $content ?>
            </div>
        </main>
        <footer class="site-footer">Des fleurs choisies avec soin, livrées chez vous.</footer>
    </div>
    <div class="toast-container" id="toast-container" aria-live="polite" aria-atomic="false"></div>
    <script src="/js/app.js" defer></script>
</body>
</html>
