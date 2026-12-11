<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <a href="/connexion">Connexion</a>
    <span aria-hidden="true">/</span>
    <span>Nouveau mot de passe</span>
</nav>

<section class="form-panel narrow-panel">
    <p class="eyebrow">Récupération du compte</p>
    <h1>Choisir un nouveau mot de passe</h1>
    <p>Choisissez un mot de passe de 8 à 72 octets.</p>

    <form action="/reinitialiser-mot-de-passe" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="mot_de_passe">Nouveau mot de passe</label>
        <input id="mot_de_passe" type="password" name="mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" required>
        <label for="confirmation_mot_de_passe">Confirmer le nouveau mot de passe</label>
        <input id="confirmation_mot_de_passe" type="password" name="confirmation_mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" required>
        <button type="submit" class="button-link">Enregistrer le nouveau mot de passe</button>
    </form>
</section>
