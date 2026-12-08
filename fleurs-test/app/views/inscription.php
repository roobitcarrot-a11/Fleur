<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <a href="/connexion">Connexion</a>
    <span aria-hidden="true">/</span>
    <span>Créer un compte</span>
</nav>

<section class="form-panel narrow-panel">
    <p class="eyebrow">Espace client</p>
    <h1>Créer un compte</h1>
    <p>Renseignez vos informations pour commander et recevoir vos fleurs à domicile.</p>
    <form action="/inscription" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

        <label for="nom">Nom complet</label>
        <input id="nom" type="text" name="nom" maxlength="120" value="<?= htmlspecialchars($oldInput['nom'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="name" required>

        <label for="email">Adresse e-mail</label>
        <input id="email" type="email" name="email" maxlength="180" value="<?= htmlspecialchars($oldInput['email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="email" required>

        <label for="telephone">Téléphone (facultatif)</label>
        <input id="telephone" type="tel" name="telephone" maxlength="40" value="<?= htmlspecialchars($oldInput['telephone'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="tel">

        <label for="adresse">Adresse de livraison</label>
        <textarea id="adresse" name="adresse" rows="3" maxlength="500" autocomplete="street-address" required><?= htmlspecialchars($oldInput['adresse'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
        <small>L’adresse est nécessaire : Tiana Petals est une boutique en ligne sans point de vente physique.</small>

        <label for="mot_de_passe">Mot de passe (8 caractères minimum)</label>
        <input id="mot_de_passe" type="password" name="mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" required>

        <label for="confirmation_mot_de_passe">Confirmer le mot de passe</label>
        <input id="confirmation_mot_de_passe" type="password" name="confirmation_mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" required>

        <button type="submit" class="button-link">Créer mon compte client</button>
    </form>

    <p class="account-prompt">Vous avez déjà un compte ? <a href="/connexion">Se connecter</a></p>
</section>
