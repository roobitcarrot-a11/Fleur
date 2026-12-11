<section class="form-panel narrow-panel">
    <p class="eyebrow">Sécurité du compte</p>
    <h1>Définir un nouveau mot de passe</h1>
    <p>Compte concerné : <strong><?= htmlspecialchars($email ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></p>

    <form action="/reinitialiser-mot-de-passe" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

        <label for="mot_de_passe">Nouveau mot de passe (8 à 72 octets)</label>
        <input id="mot_de_passe" type="password" name="mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" required>
        <?php if (!empty($fieldErrors['mot_de_passe'])): ?>
            <p class="field-error"><?= htmlspecialchars($fieldErrors['mot_de_passe'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <?php endif; ?>

        <label for="confirmation_mot_de_passe">Confirmer le nouveau mot de passe</label>
        <input id="confirmation_mot_de_passe" type="password" name="confirmation_mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" required>
        <?php if (!empty($fieldErrors['confirmation_mot_de_passe'])): ?>
            <p class="field-error"><?= htmlspecialchars($fieldErrors['confirmation_mot_de_passe'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <?php endif; ?>

        <button type="submit" class="button-link">Enregistrer le mot de passe</button>
    </form>
</section>