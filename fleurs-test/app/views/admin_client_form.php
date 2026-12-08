<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <a href="/admin/clients">Clients</a>
    <span aria-hidden="true">/</span>
    <span><?= $client === null ? 'Ajouter' : 'Modifier' ?></span>
</nav>

<?php if (!$isEdit || is_array($client)): ?>
    <?php
        $isEditing = $isEdit;
        $formName = $isEditing ? '/admin/clients/modifier' : '/admin/clients/nouveau';
        $input = static fn (string $key, string $fallback = ''): string =>
            htmlspecialchars((string) ($oldInput[$key] ?? ($client[$key] ?? $fallback)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
    <section class="page-heading">
        <p class="eyebrow">Compte client</p>
        <h1><?= $isEditing ? 'Modifier le client' : 'Ajouter un client' ?></h1>
        <p>L’adresse de livraison est obligatoire pour cette boutique en ligne.</p>
    </section>

    <section class="form-panel narrow-panel">
        <form action="<?= htmlspecialchars($formName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" method="post" class="stacked-form" data-ajax-form>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <?php if ($isEditing): ?>
                <input type="hidden" name="client_id" value="<?= (int) $client['id'] ?>">
            <?php endif; ?>

            <label for="nom">Nom complet</label>
            <input id="nom" type="text" name="nom" maxlength="120" value="<?= $input('nom') ?>" autocomplete="name" required>

            <label for="email">Adresse e-mail</label>
            <input id="email" type="email" name="email" maxlength="180" value="<?= $input('email') ?>" autocomplete="email" required>

            <label for="telephone">Téléphone ou autre contact</label>
            <input id="telephone" type="text" name="telephone" maxlength="40" value="<?= $input('telephone') ?>" autocomplete="tel" required>

            <label for="adresse">Adresse de livraison</label>
            <textarea id="adresse" name="adresse" rows="4" maxlength="65535" autocomplete="street-address" required><?= $input('adresse_livraison', $oldInput['adresse'] ?? '') ?></textarea>

            <label for="mot_de_passe"><?= $isEditing ? 'Nouveau mot de passe (facultatif)' : 'Mot de passe (8 caractères minimum)' ?></label>
            <input id="mot_de_passe" type="password" name="mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" <?= $isEditing ? '' : 'required' ?>>

            <button type="submit" class="button-link"><?= $isEditing ? 'Enregistrer les modifications' : 'Créer le client' ?></button>
        </form>
        <a class="back-link" href="/admin/clients">Retour à la liste des clients</a>
    </section>
<?php else: ?>
    <section class="empty-state">
        <h1>Client introuvable</h1>
        <p>Ce compte n’existe pas ou n’est plus disponible.</p>
        <a class="button-link" href="/admin/clients">Retour aux clients</a>
    </section>
<?php endif; ?>
