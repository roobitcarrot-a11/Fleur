<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <span>Connexion</span>
</nav>

<section class="form-panel narrow-panel">
    <p class="eyebrow">Espace client</p>
    <h1>Connectez-vous</h1>
    <p>Connectez-vous à votre compte client ou administrateur.</p>
    <form action="/connexion" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="email">Adresse e-mail</label>
        <input id="email" type="email" name="email" value="<?= htmlspecialchars($oldInput['email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="username" required>

        <label for="mot_de_passe">Mot de passe</label>
        <input id="mot_de_passe" type="password" name="mot_de_passe" autocomplete="current-password" required>
        <button type="submit" class="button-link">Se connecter</button>
    </form>

    <p class="account-prompt"><a href="/mot-de-passe-oublie">Mot de passe oublié ?</a></p>

    <p class="account-prompt">Nouveau client ? <a href="/inscription">Créer un compte</a></p>

    <aside class="demo-hint">
        <p>Les comptes de l’équipe sont créés par un administrateur. Les mots de passe ne sont jamais affichés.</p>
    </aside>
</section>
