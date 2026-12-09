<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <span>Panier</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Votre sélection</p>
    <h1>Mon panier</h1>
</section>

<?php if ($articles === []): ?>
    <section class="empty-state">
        <h2>Votre panier est vide</h2>
        <p>Parcourez notre catalogue pour trouver les fleurs qui vous feront plaisir.</p>
        <a class="button-link" href="/">Découvrir le catalogue</a>
    </section>
<?php else: ?>
    <div class="cart-layout">
        <section class="cart-items" aria-label="Articles du panier">
            <?php foreach ($articles as $article): ?>
                <article class="cart-item">
                    <div class="cart-item-info">
                        <?php if ($article['produit'] === null): ?>
                            <h2>Produit indisponible</h2>
                            <p>Ce produit ne figure plus dans le catalogue. Supprimez-le pour continuer.</p>
                        <?php else: ?>
                            <h2><a href="/produits/<?= (int) $article['produit']['id'] ?>"><?= htmlspecialchars($article['produit']['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a></h2>
                            <p><?= number_format((float) $article['prix_unitaire'], 2, ',', ' ') ?> € l’unité</p>
                        <?php endif; ?>
                    </div>
                    <?php if ($article['produit'] !== null): ?>
                        <form action="/panier/modifier" method="post" class="quantity-form">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                            <input type="hidden" name="produit_id" value="<?= (int) $article['produit']['id'] ?>">
                            <label for="quantite-<?= (int) $article['produit']['id'] ?>">Quantité</label>
                            <input id="quantite-<?= (int) $article['produit']['id'] ?>" type="number" name="quantite" min="1" max="99" value="<?= htmlspecialchars(($oldInput['produit_id'] ?? '') === (string) $article['produit']['id'] ? ($oldInput['quantite'] ?? (string) $article['quantite']) : (string) $article['quantite'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                            <noscript><button type="submit" class="text-button">Mettre à jour</button></noscript>
                        </form>
                        <strong class="cart-subtotal" data-cart-subtotal="<?= (int) $article['produit_id'] ?>"><?= number_format((float) $article['sous_total'], 2, ',', ' ') ?> €</strong>
                    <?php endif; ?>
                    <form action="/panier/supprimer" method="post" class="remove-form" onsubmit="return confirm('Confirmer la suppression de cet article ?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                        <input type="hidden" name="produit_id" value="<?= (int) $article['produit_id'] ?>">
                        <button type="submit" name="confirmer" value="oui" class="text-button text-danger">Supprimer</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </section>

        <aside class="order-summary">
            <h2>Récapitulatif</h2>
            <p><span>Sous-total</span><strong data-cart-total><?= number_format((float) $total, 2, ',', ' ') ?> €</strong></p>
            <p class="summary-note">Le prix unitaire tient compte des promotions affichées au catalogue.</p>
            <?php if ($checkoutEnabled): ?>
                <a class="button-link full-button" href="/commande">Passer à la commande</a>
            <?php else: ?>
                <p class="notice-text">Retirez les produits indisponibles pour continuer.</p>
            <?php endif; ?>
            <a class="back-link" href="/">Continuer mes achats</a>
        </aside>
    </div>
<?php endif; ?>
