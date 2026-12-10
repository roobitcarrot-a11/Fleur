<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <a href="/panier">Panier</a>
    <span aria-hidden="true">/</span>
    <span>Commande</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Dernière étape</p>
    <h1>Valider ma commande</h1>
    <p>Livraison à : <strong><?= htmlspecialchars($client['adresse'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></p>
    <a class="back-link" href="/compte">Modifier mon adresse de livraison</a>
</section>

<div class="checkout-layout">
    <section class="form-panel">
        <h2>Mode de paiement</h2>
        <form action="/commande" method="post" class="stacked-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <input type="hidden" name="order_token" value="<?= htmlspecialchars($orderSubmissionToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <fieldset class="payment-options">
                <legend>Choisissez comment régler</legend>
                <label class="choice-card">
                    <input type="radio" name="mode_paiement" value="mobile_money" <?= ($oldInput['mode_paiement'] ?? 'mobile_money') === 'mobile_money' ? 'checked' : '' ?> required>
                    <span><strong>Mobile Money</strong><small>Simulation de paiement mobile. La référence ou le numéro est facultatif.</small></span>
                </label>
                <label class="choice-card">
                    <input type="radio" name="mode_paiement" value="cash" <?= ($oldInput['mode_paiement'] ?? '') === 'cash' ? 'checked' : '' ?>>
                    <span><strong>Cash à la livraison</strong><small>Le paiement sera remis au livreur à la réception.</small></span>
                </label>
            </fieldset>
            <label for="reference_paiement">Référence ou numéro Mobile Money (facultatif)</label>
            <input id="reference_paiement" type="text" name="reference_paiement" maxlength="100" value="<?= htmlspecialchars($oldInput['reference_paiement'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" autocomplete="off">
            <button type="submit" class="button-link">Confirmer la commande</button>
        </form>
    </section>

    <aside class="order-summary">
        <h2>Votre commande</h2>
        <?php foreach ($articles as $article): ?>
            <p class="summary-line">
                <span><?= htmlspecialchars($article['produit']['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> × <?= (int) $article['quantite'] ?></span>
                <strong><?= number_format((float) $article['sous_total'], 2, ',', ' ') ?> €</strong>
            </p>
        <?php endforeach; ?>
        <p class="summary-total"><span>Total</span><strong><?= number_format((float) $total, 2, ',', ' ') ?> €</strong></p>
        <p class="summary-note">Votre commande sera enregistrée avec le statut « en attente ».</p>
    </aside>
</div>
