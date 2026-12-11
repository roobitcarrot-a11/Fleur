<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <span><?= htmlspecialchars(t('login.title'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
</nav>

<section class="form-panel narrow-panel">
    <p class="eyebrow">Espace client</p>
    <h1><?= htmlspecialchars(t('login.title'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
    <p><?= htmlspecialchars(t('login.intro'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <form action="/connexion" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="email"><?= htmlspecialchars(t('login.email'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
        <input id="email" type="email" name="email" value="<?= htmlspecialchars($oldInput['email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="username" required>

        <label for="mot_de_passe"><?= htmlspecialchars(t('login.password'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
        <input id="mot_de_passe" type="password" name="mot_de_passe" autocomplete="current-password" required>
        <button type="submit" class="button-link"><?= htmlspecialchars(t('login.submit'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>

    <p class="account-prompt"><a href="/mot-de-passe-oublie">Mot de passe oublié ?</a></p>

    <p class="account-prompt">Nouveau client ? <a href="/inscription">Créer un compte</a></p>

    <aside class="demo-hint">
        <p>Les comptes de l’équipe sont créés par un administrateur. Les mots de passe ne sont jamais affichés.</p>
    </aside>
</section>
