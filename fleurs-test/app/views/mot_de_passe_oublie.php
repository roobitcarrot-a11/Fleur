<section class="form-panel narrow-panel">
    <p class="eyebrow">Récupération de compte</p>
    <h1>Mot de passe oublié</h1>
    <p>Saisissez votre adresse e-mail pour recevoir un lien de réinitialisation valable 30 minutes.</p>

    <form action="/mot-de-passe-oublie" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

        <label for="email">Adresse e-mail</label>
        <input id="email" type="email" name="email" value="<?= htmlspecialchars($oldInput['email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="email" required>
        <?php if (!empty($fieldErrors['email'])): ?>
            <p class="field-error"><?= htmlspecialchars($fieldErrors['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <?php endif; ?>

        <button type="submit" class="button-link">Envoyer le lien</button>
    </form>

    <p class="account-prompt"><a href="/connexion">Retour à la connexion</a></p>
</section>