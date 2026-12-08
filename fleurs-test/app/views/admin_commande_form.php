<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <a href="/admin/commandes">Commandes</a>
    <span aria-hidden="true">/</span>
    <span>Saisir une commande</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Saisie par l’équipe</p>
    <h1>Nouvelle commande</h1>
    <p>La commande est enregistrée au nom d’un client existant, avec son adresse de livraison actuelle.</p>
</section>

<?php if ($clients === [] || $produits === []): ?>
    <section class="empty-state compact-empty">
        <h2>La commande ne peut pas être saisie</h2>
        <p><?= $clients === [] ? 'Créez d’abord un compte client.' : 'Aucun produit actif n’est disponible.' ?></p>
        <?php if ($clients === [] && $canManageClients): ?>
            <a class="button-link" href="/admin/clients/nouveau">Ajouter un client</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="form-panel narrow-panel">
        <form action="/admin/commandes/nouveau" method="post" class="stacked-form" data-ajax-form>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            <label for="client-id">Client</label>
            <select id="client-id" name="client_id" required>
                <option value="">Choisir un client</option>
                <?php foreach ($clients as $customer): ?>
                    <option value="<?= (int) $customer['id'] ?>" <?= (string) ($oldInput['client_id'] ?? '') === (string) $customer['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($customer['nom'] . ' — ' . $customer['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="produit-id">Produit</label>
            <select id="produit-id" name="produit_id" required>
                <option value="">Choisir un produit</option>
                <?php foreach ($produits as $product): ?>
                    <option value="<?= (int) $product['id'] ?>" <?= (string) ($oldInput['produit_id'] ?? '') === (string) $product['id'] ? 'selected' : '' ?> <?= $product['stock'] < 1 ? 'disabled' : '' ?>>
                        <?= htmlspecialchars($product['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                        — <?= number_format((float) $product['prix_final'], 0, ',', ' ') ?> Ariary
                        (stock : <?= (int) $product['stock'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="quantite">Quantité (maximum 99)</label>
            <input id="quantite" type="number" name="quantite" min="1" max="99" value="<?= htmlspecialchars($oldInput['quantite'] ?? '1', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>

            <fieldset class="payment-options">
                <legend>Mode de paiement</legend>
                <label class="choice-card">
                    <input type="radio" name="mode_paiement" value="mobile_money" <?= ($oldInput['mode_paiement'] ?? 'mobile_money') === 'mobile_money' ? 'checked' : '' ?>>
                    <span>Mobile Money</span>
                </label>
                <label class="choice-card">
                    <input type="radio" name="mode_paiement" value="cash" <?= ($oldInput['mode_paiement'] ?? '') === 'cash' ? 'checked' : '' ?>>
                    <span>Cash à la livraison</span>
                </label>
            </fieldset>

            <label for="reference-paiement">Référence ou numéro Mobile Money (facultatif)</label>
            <input id="reference-paiement" type="text" name="reference_paiement" maxlength="100" value="<?= htmlspecialchars($oldInput['reference_paiement'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            <button type="submit" class="button-link">Enregistrer la commande</button>
        </form>
        <a class="back-link" href="/admin/commandes">Retour aux commandes</a>
    </section>
<?php endif; ?>
