<section class="intro">
    <p class="eyebrow">La beauté des fleurs, simplement</p>
    <h1>Notre catalogue</h1>
    <p>Découvrez nos fleurs à l’unité et nos bouquets, préparés avec soin.</p>
</section>

<form class="filter-form" action="/" method="get" data-live-filter>
    <label>
        <span>Rechercher une fleur ou un bouquet</span>
        <input type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="Ex. roses">
    </label>
    <label>
        <span>Type</span>
        <select name="type">
            <option value="">Tous les produits</option>
            <option value="bouquet" <?= $type === 'bouquet' ? 'selected' : '' ?>>Bouquets</option>
            <option value="fleur" <?= $type === 'fleur' ? 'selected' : '' ?>>Fleurs à l’unité</option>
        </select>
    </label>
    <label>
        <span>Trier par</span>
        <select name="tri">
            <option value="nom" <?= $sort === 'nom' ? 'selected' : '' ?>>Nom</option>
            <option value="prix" <?= $sort === 'prix' ? 'selected' : '' ?>>Prix</option>
        </select>
    </label>
    <label>
        <span>Ordre</span>
        <select name="sens">
            <option value="asc" <?= $direction === 'asc' ? 'selected' : '' ?>>Croissant</option>
            <option value="desc" <?= $direction === 'desc' ? 'selected' : '' ?>>Décroissant</option>
        </select>
    </label>
    <button type="submit" class="button-link">Filtrer</button>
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
                    <span class="price-old"><?=  $produit['prix'], ' ' ?> Ariary</span>
                    <strong class="price-current"><?= $produit['prix_final'], ' '?> Ariary</strong>
                <?php else: ?>
                    <strong class="price-current"><?=$produit['prix'], ' ' ?> Ariary</strong>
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
