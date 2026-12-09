<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <span>Produits et promotions</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Catalogue</p>
    <h1>Produits et promotions</h1>
    <p><?= (int) $totalProducts ?> produit(s) actif(s) · Recherchez, filtrez et triez le catalogue.</p>
</section>

<form action="/admin/produits" method="get" class="filter-form admin-filter admin-product-filter" data-live-filter>
    <label>
        <span>Rechercher un produit</span>
        <input type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="Ex. roses">
    </label>
    <label>
        <span>Type</span>
        <select name="type">
            <option value="">Tous les types</option>
            <option value="bouquet" <?= $selectedType === 'bouquet' ? 'selected' : '' ?>>Bouquets</option>
            <option value="fleur" <?= $selectedType === 'fleur' ? 'selected' : '' ?>>Fleurs</option>
        </select>
    </label>
    <label>
        <span>Trier par</span>
        <select name="tri">
            <option value="nom" <?= $sort === 'nom' ? 'selected' : '' ?>>Nom</option>
            <option value="prix" <?= $sort === 'prix' ? 'selected' : '' ?>>Prix</option>
            <option value="promo" <?= $sort === 'promo' ? 'selected' : '' ?>>Promotion</option>
            <option value="stock" <?= $sort === 'stock' ? 'selected' : '' ?>>Stock</option>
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

<form action="/admin/produits/ajouter" method="post" enctype="multipart/form-data" class="form-panel admin-product-form" data-ajax-form>
    <h2>Ajouter un produit</h2>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <label for="nouveau-nom">Nom</label>
    <input id="nouveau-nom" type="text" name="nom" maxlength="150" value="<?= htmlspecialchars(($oldInput['form'] ?? '') === 'add' ? ($oldInput['nom'] ?? '') : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
    <label for="nouveau-type">Type</label>
    <select id="nouveau-type" name="type" required>
        <option value="bouquet" <?= ($oldInput['form'] ?? '') === 'add' && ($oldInput['type'] ?? '') === 'bouquet' ? 'selected' : '' ?>>Bouquet</option>
        <option value="fleur" <?= ($oldInput['form'] ?? '') === 'add' && ($oldInput['type'] ?? '') === 'fleur' ? 'selected' : '' ?>>Fleur</option>
    </select>
    <label for="nouveau-prix">Prix normal (Ariary)</label>
    <input id="nouveau-prix" type="number" name="prix" min="0.01" step="0.01" value="<?= htmlspecialchars(($oldInput['form'] ?? '') === 'add' ? ($oldInput['prix'] ?? '') : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
    <label for="nouveau-promo">Promotion (0 à 90 %)</label>
    <input id="nouveau-promo" type="number" name="promo" min="0" max="90" step="1" value="<?= htmlspecialchars(($oldInput['form'] ?? '') === 'add' ? ($oldInput['promo'] ?? '0') : '0', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
    <label for="nouveau-stock">Stock</label>
    <input id="nouveau-stock" type="number" name="stock" min="0" max="4294967295" step="1" value="<?= htmlspecialchars(($oldInput['form'] ?? '') === 'add' ? ($oldInput['stock'] ?? '0') : '0', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
    <label for="nouveau-description">Description</label>
    <textarea id="nouveau-description" name="description" rows="3" maxlength="5000"><?= htmlspecialchars(($oldInput['form'] ?? '') === 'add' ? ($oldInput['description'] ?? '') : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
    <label for="nouveau-image">Photo (JPEG, PNG ou WebP, 2 Mo maximum)</label>
    <input id="nouveau-image" type="file" name="image" accept="image/jpeg,image/png,image/webp">
    <button type="submit" class="button-link">Ajouter au catalogue</button>
</form>

<?php if ($produits === []): ?>
    <section class="empty-state compact-empty">
        <h2>Aucun produit à afficher</h2>
        <p>Modifiez les filtres ou ajoutez un produit au catalogue.</p>
    </section>
<?php else: ?>
    <div class="admin-products">
        <?php foreach ($produits as $product): ?>
            <?php
                $isEditing = ($oldInput['form'] ?? '') === 'edit'
                    && ($oldInput['produit_id'] ?? '') === (string) $product['id'];
                $editedName = $isEditing ? ($oldInput['nom'] ?? '') : $product['nom'];
                $editedType = $isEditing ? ($oldInput['type'] ?? '') : $product['type'];
            ?>
            <article class="admin-product-card" data-product-card="<?= (int) $product['id'] ?>">
                <div class="admin-product-heading">
                    <?php if (!empty($product['image_path'])): ?>
                        <img class="admin-product-image" src="/<?= htmlspecialchars($product['image_path'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="<?= htmlspecialchars($product['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" loading="lazy">
                    <?php endif; ?>

                    <div>
                        <h3><?= htmlspecialchars($product['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h3>
                        <p>
                            <?= htmlspecialchars(ucfirst($product['type']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                            · Stock : <?= (int) $product['stock'] ?>
                            · Prix affiché : <strong><?= number_format((float) $product['prix_final'], 0, ',', ' ') ?> Ariary</strong>
                            <?php if ($product['promo'] > 0): ?><span class="promo-badge">-<?= (int) $product['promo'] ?>%</span><?php endif; ?>
                        </p>
                    </div>
                </div>
                <form action="/admin/produits/modifier" method="post" enctype="multipart/form-data" class="admin-edit-form" data-ajax-form>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                    <input type="hidden" name="produit_id" value="<?= (int) $product['id'] ?>">
                    <label for="nom-<?= (int) $product['id'] ?>">Nom</label>
                    <input id="nom-<?= (int) $product['id'] ?>" type="text" name="nom" maxlength="150" value="<?= htmlspecialchars($editedName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                    <label for="type-<?= (int) $product['id'] ?>">Type</label>
                    <select id="type-<?= (int) $product['id'] ?>" name="type" required>
                        <option value="bouquet" <?= $editedType === 'bouquet' ? 'selected' : '' ?>>Bouquet</option>
                        <option value="fleur" <?= $editedType === 'fleur' ? 'selected' : '' ?>>Fleur</option>
                    </select>
                    <label for="prix-<?= (int) $product['id'] ?>">Prix normal (Ariary)</label>
                    <input id="prix-<?= (int) $product['id'] ?>" type="number" name="prix" min="0.01" step="0.01" value="<?= htmlspecialchars($isEditing ? ($oldInput['prix'] ?? '') : number_format((float) $product['prix'], 2, '.', ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                    <label for="promo-<?= (int) $product['id'] ?>">Promo (%)</label>
                    <input id="promo-<?= (int) $product['id'] ?>" type="number" name="promo" min="0" max="90" step="1" value="<?= htmlspecialchars($isEditing ? ($oldInput['promo'] ?? '') : (string) $product['promo'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                    <label for="stock-<?= (int) $product['id'] ?>">Stock</label>
                    <input id="stock-<?= (int) $product['id'] ?>" type="number" name="stock" min="0" max="4294967295" step="1" value="<?= htmlspecialchars($isEditing ? ($oldInput['stock'] ?? '') : (string) $product['stock'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                    <label for="description-<?= (int) $product['id'] ?>">Description</label>
                    <textarea id="description-<?= (int) $product['id'] ?>" name="description" rows="3" maxlength="5000"><?= htmlspecialchars($isEditing ? ($oldInput['description'] ?? '') : (string) ($product['description'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
                    <label for="image-<?= (int) $product['id'] ?>">Remplacer la photo (facultatif)</label>
                    <input id="image-<?= (int) $product['id'] ?>" type="file" name="image" accept="image/jpeg,image/png,image/webp">
                    <button type="submit" class="button-link">Enregistrer le produit et sa promo</button>
                </form>
                <form action="/admin/produits/supprimer" method="post" class="admin-delete-form" data-ajax-form data-confirm="Archiver ce produit et le retirer du catalogue ?">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                    <input type="hidden" name="produit_id" value="<?= (int) $product['id'] ?>">
                    <label class="confirm-label"><input type="checkbox" name="confirmer" value="oui" required> Je confirme l’archivage</label>
                    <button type="submit" class="text-button text-danger">Archiver le produit</button>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Pagination des produits">
            <?php if ($page > 1): ?>
                <a href="/admin/produits?<?= htmlspecialchars(http_build_query(['q' => $search, 'type' => $selectedType, 'tri' => $sort, 'sens' => $direction, 'page' => $page - 1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Page précédente</a>
            <?php endif; ?>
            <span>Page <?= (int) $page ?> sur <?= (int) $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a href="/admin/produits?<?= htmlspecialchars(http_build_query(['q' => $search, 'type' => $selectedType, 'tri' => $sort, 'sens' => $direction, 'page' => $page + 1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Page suivante</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php if ($isAdmin && $archivedProducts !== []): ?>
    <section class="admin-section">
        <h2>Produits archivés</h2>
        <p>La suppression définitive retire le produit tout en conservant les lignes de commande historiques.</p>
        <?php foreach ($archivedProducts as $archivedProduct): ?>
            <form action="/admin/produits/supprimer-definitivement" method="post" class="admin-delete-form" data-ajax-form data-confirm="Supprimer définitivement ce produit ?">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <input type="hidden" name="produit_id" value="<?= (int) $archivedProduct['id'] ?>">
                <span><?= htmlspecialchars($archivedProduct['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                <label class="confirm-label"><input type="checkbox" name="confirmer" value="oui" required> Je confirme</label>
                <button type="submit" class="text-button text-danger">Supprimer définitivement</button>
            </form>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
