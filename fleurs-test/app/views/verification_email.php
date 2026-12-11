<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a><span aria-hidden="true">/</span><a href="/connexion">Connexion</a><span aria-hidden="true">/</span><span>Vérification e-mail</span>
</nav>

<section class="form-panel narrow-panel">
    <p class="eyebrow">Confirmation du compte</p>
    <h1>Vérifiez votre adresse e-mail</h1>
    <p>Un lien valable 24 heures est nécessaire pour activer votre compte client. Consultez votre boîte de réception, puis ouvrez ce lien.</p>

    <?php if (isset($developmentVerificationMessage) && is_string($developmentVerificationMessage)): ?>
        <aside class="demo-hint"><p><?= htmlspecialchars($developmentVerificationMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p></aside>
    <?php endif; ?>

    <?php if (isset($developmentVerificationUrl) && is_string($developmentVerificationUrl)): ?>
        <aside class="demo-hint">
            <p>Environnement local : l’envoi d’e-mail n’est pas disponible. Ouvrez le lien de vérification :</p>
            <a class="button-link" href="<?= htmlspecialchars($developmentVerificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Vérifier mon adresse e-mail</a>
        </aside>
    <?php endif; ?>

    <form action="/verification-email/renvoyer" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="email">Adresse e-mail</label>
        <input id="email" type="email" name="email" maxlength="180" value="<?= htmlspecialchars($email ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="email" required>
        <button type="submit" class="button-link">Renvoyer le lien</button>
    </form>

    <p class="account-prompt"><a href="/connexion">Retour à la connexion</a></p>
</section>
