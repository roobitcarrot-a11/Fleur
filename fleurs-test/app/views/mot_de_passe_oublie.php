<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <a href="/connexion">Connexion</a>
    <span aria-hidden="true">/</span>
    <span>Mot de passe oublié</span>
</nav>

<section class="form-panel narrow-panel">
    <p class="eyebrow">Récupération du compte</p>
    <h1>Mot de passe oublié ?</h1>
    <p>Saisissez l’adresse e-mail associée à votre compte. Si elle existe, vous recevrez un lien valable 30 minutes.</p>

    <?php if (isset($developmentResetMessage) && is_string($developmentResetMessage)): ?>
        <aside class="demo-hint"><p><?= htmlspecialchars($developmentResetMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></aside>
    <?php endif; ?>

    <?php if (isset($developmentResetUrl) && is_string($developmentResetUrl)): ?>
        <aside class="demo-hint">
            <p>Le serveur local ne peut pas envoyer de courriels. Clique ici pour continuer la réinitialisation :</p>
            <a class="button-link" href="<?= htmlspecialchars($developmentResetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Choisir un nouveau mot de passe</a>
        </aside>
    <?php endif; ?>

    <form action="/mot-de-passe-oublie" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="email">Adresse e-mail</label>
        <input id="email" type="email" name="email" maxlength="180" value="<?= htmlspecialchars($oldInput['email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="email" required>
        <button type="submit" class="button-link">Envoyer le lien de réinitialisation</button>
    </form>

    <p class="account-prompt"><a href="/connexion">Retour à la connexion</a></p>
</section>
