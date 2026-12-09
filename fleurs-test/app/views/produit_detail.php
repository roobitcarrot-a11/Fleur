<?php if ($produit === null): ?>
    <section class="empty-state">
        <p class="eyebrow">Oups !</p>
        <h1>Produit introuvable</h1>
        <p>Ce produit n’existe pas ou n’est plus disponible dans notre catalogue.</p>
        <a class="button-link" href="/">Retour au catalogue</a>
    </section>
<?php else: ?>
    <nav class="breadcrumbs" aria-label="Fil d’Ariane">
        <a href="/">Catalogue</a>
        <span aria-hidden="true">/</span>
        <span><?= htmlspecialchars($produit['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
    </nav>
    <article class="product-detail">
        <?php if (!empty($produit['image_path'])): ?>
            <div class="product-art product-art-large">
                <img src="/<?= htmlspecialchars(ltrim((string) $produit['image_path'], '/'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="<?= htmlspecialchars($produit['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            </div>
        <?php else: ?>
            <div class="product-art product-placeholder product-art-large" aria-hidden="true">
                <span><?= htmlspecialchars($produit['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>
        <div class="detail-info">
            <p class="product-type"><?= htmlspecialchars(ucfirst($produit['type']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
            <h1><?= htmlspecialchars($produit['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
            <p class="detail-description"><?= htmlspecialchars(
                $produit['description'] !== ''
                    ? $produit['description']
                    : ($produit['type'] === 'bouquet'
                    ? 'Un bouquet préparé avec soin pour apporter une touche de fraîcheur et de beauté à votre journée.'
                    : 'Une fleur choisie avec soin, parfaite seule ou pour composer votre propre arrangement.'),
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            ) ?></p>
            <dl class="product-facts">
                <div><dt>Catégorie</dt><dd><?= htmlspecialchars(ucfirst($produit['type']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
                <div><dt>Prix catalogue</dt><dd><?= number_format((float) $produit['prix'], 2, ',', ' ') ?> €</dd></div>
                <div><dt>Livraison</dt><dd>À l’adresse indiquée lors de la commande</dd></div>
            </dl>
            <div class="price-row detail-price">
                <?php if ($produit['promo'] > 0): ?>
                    <span class="promo-badge">-<?= (int) $produit['promo'] ?>%</span>
                    <span class="price-old"><?= number_format((float) $produit['prix'], 2, ',', ' ') ?> €</span>
                    <strong class="price-current"><?= number_format((float) $produit['prix_final'], 2, ',', ' ') ?> €</strong>
                <?php else: ?>
                    <strong class="price-current"><?= number_format((float) $produit['prix'], 2, ',', ' ') ?> €</strong>
                <?php endif; ?>
            </div>
            <div class="product-actions">
                <form action="/panier/ajouter" method="post" class="inline-product-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                    <input type="hidden" name="produit_id" value="<?= (int) $produit['id'] ?>">
                    <label for="quantite-panier">Quantité</label>
                    <input id="quantite-panier" type="number" name="quantite" min="1" max="99" value="<?= htmlspecialchars(($oldInput['produit_id'] ?? '') === (string) $produit['id'] ? ($oldInput['quantite'] ?? '1') : '1', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                    <button type="submit" class="button-link">Ajouter au panier</button>
                </form>
                <form action="/commande/achat" method="post" class="inline-product-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                    <input type="hidden" name="produit_id" value="<?= (int) $produit['id'] ?>">
                    <label for="quantite-achat">Quantité</label>
                    <input id="quantite-achat" type="number" name="quantite" min="1" max="99" value="<?= htmlspecialchars(($oldInput['produit_id'] ?? '') === (string) $produit['id'] ? ($oldInput['quantite'] ?? '1') : '1', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                    <button type="submit" class="button-link button-secondary">Acheter</button>
                </form>
            </div>
            <a class="back-link" href="/">Retour au catalogue</a>
        </div>
    </article>
<?php endif; ?>
