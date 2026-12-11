<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <a href="/admin/produits">Produits et promotions</a>
    <span aria-hidden="true">/</span>
    <span>Corbeille</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Gestion du catalogue</p>
    <h1>Corbeille des produits</h1>
    <p><?= (int) $totalProducts ?> produit(s) retiré(s) du catalogue. La restauration le remettra en ligne.</p>
</section>

<form action="/admin/corbeille" method="get" class="filter-form admin-filter">
    <label>
        <span>Rechercher un produit supprimé</span>
        <input type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="Nom du produit">
    </label>
    <button type="submit" class="button-link">Rechercher</button>
</form>

<?php if ($produits === []): ?>
    <section class="empty-state compact-empty">
        <h2>La corbeille est vide</h2>
        <p>Les produits retirés du catalogue apparaîtront ici.</p>
        <a class="button-link" href="/admin/produits">Retour aux produits</a>
    </section>
<?php else: ?>
    <div class="admin-products">
        <?php foreach ($produits as $product): ?>
            <article class="admin-product-card">
                <div class="admin-product-heading">
                    <?php if (!empty($product['image_path'])): ?>
                        <img class="admin-product-image" src="/<?= htmlspecialchars($product['image_path'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="<?= htmlspecialchars($product['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" loading="lazy">
                    <?php endif; ?>
                    <div>
                        <h2><?= htmlspecialchars($product['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2>
                        <p>
                            <?= htmlspecialchars(ucfirst($product['type']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                            · Stock : <?= (int) $product['stock'] ?>
                            · Prix : <?= number_format((float) $product['prix_final'], 2, ',', ' ') ?> €
                        </p>
                        <p>Retiré le <?= htmlspecialchars(date('d/m/Y à H:i', strtotime($product['deleted_at']) ?: 0), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                    </div>
                </div>

                <form action="/admin/corbeille/restaurer" method="post" class="admin-delete-form" data-ajax-form data-confirm="Restaurer ce produit dans le catalogue ?">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                    <input type="hidden" name="produit_id" value="<?= (int) $product['id'] ?>">
                    <button type="submit" class="button-link">Restaurer le produit</button>
                </form>

                <?php if ($isAdmin): ?>
                    <form action="/admin/corbeille/supprimer-definitivement" method="post" class="admin-delete-form" data-ajax-form data-confirm="Supprimer définitivement ce produit ? Cette action est irréversible.">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                        <input type="hidden" name="produit_id" value="<?= (int) $product['id'] ?>">
                        <label class="confirm-label"><input type="checkbox" name="confirmer_definitivement" value="oui" required> Je confirme la suppression définitive</label>
                        <button type="submit" class="text-button text-danger">Supprimer définitivement</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Pagination de la corbeille">
            <?php if ($page > 1): ?>
                <a href="/admin/corbeille?<?= htmlspecialchars(http_build_query(['q' => $search, 'page' => $page - 1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Page précédente</a>
            <?php endif; ?>
            <span>Page <?= (int) $page ?> sur <?= (int) $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a href="/admin/corbeille?<?= htmlspecialchars(http_build_query(['q' => $search, 'page' => $page + 1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Page suivante</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
