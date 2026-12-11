<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <span><?= $showOrders ? 'Mon profil et mes commandes' : 'Mon compte' ?></span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Espace client</p>
    <h1><?= $showOrders ? 'Mon profil et mes commandes' : 'Mon compte' ?></h1>
    <p>Connecté(e) en tant que <strong><?= htmlspecialchars($client['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></p>
</section>

<section class="account-status">
    <?php if (!empty($emailVerified)): ?>
        <p class="badge-success">Adresse e-mail vérifiée.</p>
    <?php else: ?>
        <p class="badge-warning">Adresse e-mail non vérifiée — la validation de commande est bloquée tant que vous n'avez pas cliqué sur le lien reçu.</p>
        <form action="/renvoyer-verification" method="post" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <button type="submit" class="button-link">Renvoyer le lien de vérification</button>
        </form>
    <?php endif; ?>
</section>

<section class="form-panel profile-panel">
    <h2>Informations personnelles et livraison</h2>
    <p>L’adresse de livraison est obligatoire : Tiana Petals est une boutique en ligne sans boutique physique.</p>
    <form action="<?= $showOrders ? '/profil' : '/compte' ?>" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="nom">Nom complet</label>
        <input id="nom" type="text" name="nom" maxlength="120" value="<?= htmlspecialchars($oldInput['nom'] ?? $client['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>

        <label for="email">Adresse e-mail</label>
        <input id="email" type="email" name="email" maxlength="180" value="<?= htmlspecialchars($oldInput['email'] ?? $client['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="email" required>

        <label for="contact">Contact (téléphone ou autre moyen)</label>
        <input id="contact" type="text" name="contact" maxlength="40" value="<?= htmlspecialchars($oldInput['contact'] ?? $client['contact'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>

        <label for="adresse">Adresse de livraison</label>
        <textarea id="adresse" name="adresse" rows="3" maxlength="500" required><?= htmlspecialchars($oldInput['adresse'] ?? $client['adresse'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>

        <fieldset class="password-fields">
            <legend>Changer le mot de passe (facultatif)</legend>
            <label for="ancien_mot_de_passe">Mot de passe actuel</label>
            <input id="ancien_mot_de_passe" type="password" name="ancien_mot_de_passe" autocomplete="current-password">
            <label for="nouveau_mot_de_passe">Nouveau mot de passe (8 à 72 octets)</label>
            <input id="nouveau_mot_de_passe" type="password" name="nouveau_mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password">
            <label for="confirmation_mot_de_passe">Confirmer le nouveau mot de passe</label>
            <input id="confirmation_mot_de_passe" type="password" name="confirmation_mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password">
        </fieldset>
        <button type="submit" class="button-link">Enregistrer mon profil</button>
    </form>

    <form action="/deconnexion" method="post" class="logout-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <button type="submit" class="button-link">Se déconnecter</button>
    </form>
</section>

<?php if ($showOrders): ?>
    <section class="orders-section">
        <div class="page-heading">
            <p class="eyebrow">Suivi client</p>
            <h2>Mes commandes</h2>
        </div>
        <div class="dashboard-summary">
            <p><strong><?= count($commandes) ?></strong><span>commande(s)</span></p>
            <p><strong><?= array_sum(array_map(static fn (array $order): float => (float) $order['total'], $commandes)) ?> Ariary</strong><span>montant cumulé</span></p>
        </div>

        <?php if ($commandes === []): ?>
            <div class="empty-state compact-empty">
                <h3>Aucune commande pour le moment</h3>
                <p>Vos commandes apparaîtront ici après leur validation.</p>
                <a class="button-link" href="/">Découvrir le catalogue</a>
            </div>
        <?php else: ?>
            <div class="orders-list">
                <?php foreach ($commandes as $order): ?>
                    <article class="order-card">
                        <div class="order-card-heading">
                            <h3>Commande <?= htmlspecialchars($order['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h3>
                            <span class="status-label">État : <?= htmlspecialchars($order['statut'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                        </div>
                        <p><?= htmlspecialchars(date('d/m/Y à H:i', strtotime($order['created_at'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> · <?= $order['mode_paiement'] === 'cash' ? 'Cash à la livraison' : 'Mobile Money' ?></p>
                        <ul>
                            <?php foreach ($order['articles'] as $item): ?>
                                <li><?= htmlspecialchars($item['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> — <?= (int) $item['quantite'] ?> × <?= number_format((float) $item['prix_unitaire'], 2, ',', ' ') ?> Ariary</li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="order-total">Total : <strong><?= number_format((float) $order['total'], 2, ',', ' ') ?> Ariary</strong></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>