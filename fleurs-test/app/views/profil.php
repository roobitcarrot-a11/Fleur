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

<section class="form-panel profile-panel">
    <h2>Informations personnelles et livraison</h2>
    <p>L’adresse de livraison est obligatoire : Tiana Petals est une boutique en ligne sans boutique physique.</p>
    <form action="<?= $showOrders ? '/profil' : '/compte' ?>" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="nom">Nom complet</label>
        <input id="nom" type="text" name="nom" maxlength="120" value="<?= htmlspecialchars($oldInput['nom'] ?? $client['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>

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
</section>

<section class="form-panel narrow-panel">
    <h2>Changer mon adresse e-mail</h2>
    <p>Adresse actuelle : <strong><?= htmlspecialchars($client['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></p>
    <p>La nouvelle adresse ne remplacera celle-ci qu’après confirmation du lien reçu. Le lien expire après 24 heures.</p>
    <?php if (isset($developmentEmailChangeUrl) && is_string($developmentEmailChangeUrl)): ?>
        <aside class="demo-hint">
            <p>Environnement local : ouvrez ce lien pour confirmer la nouvelle adresse.</p>
            <a class="button-link" href="<?= htmlspecialchars($developmentEmailChangeUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Confirmer la nouvelle adresse</a>
        </aside>
    <?php endif; ?>
    <form action="/profil/email" method="post" class="stacked-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="nouvelle_adresse_email">Nouvelle adresse e-mail</label>
        <input id="nouvelle_adresse_email" type="email" name="nouvelle_adresse_email" maxlength="180" autocomplete="email" required>
        <button type="submit" class="button-link">Envoyer le lien de confirmation</button>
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
        <p><strong><?= number_format(array_sum(array_map(static fn (array $order): float => (float) $order['total'], $commandes)), 2, ',', ' ') ?> €</strong><span>montant cumulé</span></p>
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
                                <li><?= htmlspecialchars($item['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> — <?= (int) $item['quantite'] ?> × <?= number_format((float) $item['prix_unitaire'], 2, ',', ' ') ?> €</li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="order-total">Total : <strong><?= number_format((float) $order['total'], 2, ',', ' ') ?> €</strong></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
