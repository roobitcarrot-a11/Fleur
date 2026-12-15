    //catalogue.php
    <section class="intro">
        <p class="eyebrow">La beauté des fleurs, simplement</p>
        <h1><?= htmlspecialchars(t('catalogue.title'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars(t('catalogue.intro'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </section>

    <form class="filter-form" action="/" method="get">
        <label>
            <span><?= htmlspecialchars(t('catalogue.search'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            <input type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="Ex. roses">
        </label>
        <label>
            <span><?= htmlspecialchars(t('catalogue.type'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            <select name="type">
                <option value=""><?= htmlspecialchars(t('catalogue.all'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></option>
                <option value="bouquet" <?= $type === 'bouquet' ? 'selected' : '' ?>>Bouquets</option>
                <option value="fleur" <?= $type === 'fleur' ? 'selected' : '' ?>>Fleurs à l’unité</option>
            </select>
        </label>
        <button type="submit" class="button-link"><?= htmlspecialchars(t('catalogue.filter'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></button>
    </form>

    <?php if ($produits === []): ?>
        <section class="empty-state">
            <h2>Aucun résultat</h2>
            <p>Aucun produit ne correspond à votre recherche. Essayez un autre terme ou retirez le filtre.</p>
            <a class="button-link" href="/">Afficher tout le catalogue</a>
        </section>
    <?php else: ?>
    <section class="product-grid" aria-label="Fleurs et bouquets">
        <?php foreach ($produits as $produit): ?>
            <article class="product-card">
                <a class="product-link" href="/produits/<?= (int) $produit['id'] ?>">
                    <?php if (!empty($produit['image_path'])): ?>
                        <div class="product-art">
                            <img src="/<?= htmlspecialchars(ltrim((string) $produit['image_path'], '/'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="<?= htmlspecialchars($produit['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" loading="lazy">
                        </div>
                    <?php else: ?>
                        <div class="product-art product-placeholder" aria-hidden="true">
                            <span><?= htmlspecialchars($produit['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="product-info">
                        <p class="product-type"><?= htmlspecialchars(ucfirst($produit['type']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                        <h2><?= htmlspecialchars($produit['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2>
                    </div>
                </a>
                <div class="price-row">
                    <?php if ($produit['promo'] > 0): ?>
                        <span class="promo-badge">-<?= (int) $produit['promo'] ?>%</span>
                        <span class="price-old"><?= number_format((float) $produit['prix'], 2, ',', ' ') ?> €</span>
                        <strong class="price-current"><?= number_format((float) $produit['prix_final'], 2, ',', ' ') ?> €</strong>
                    <?php else: ?>
                        <strong class="price-current"><?= number_format((float) $produit['prix'], 2, ',', ' ') ?> €</strong>
                    <?php endif; ?>
                </div>
                <div class="product-card-actions">
                    <form action="/panier/ajouter" method="post">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                        <input type="hidden" name="produit_id" value="<?= (int) $produit['id'] ?>">
                        <input type="hidden" name="quantite" value="1">
                        <button type="submit" class="button-link button-outline">Ajouter au panier</button>
                    </form>
                    <a class="details-link" href="/produits/<?= (int) $produit['id'] ?>">Voir le produit</a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
