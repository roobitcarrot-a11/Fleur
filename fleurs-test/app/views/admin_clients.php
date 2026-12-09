<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <span>Clients</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Relation client</p>
    <h1>Gestion des clients</h1>
    <p><?= (int) $totalClients ?> compte(s) client(s) · Recherche, tri et pagination.</p>
</section>

<div class="admin-list-toolbar">
    <form action="/admin/clients" method="get" class="filter-form admin-filter" data-live-filter>
        <label>
            <span>Rechercher un nom, e-mail ou téléphone</span>
            <input type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="Ex. client@exemple.fr">
        </label>
        <label>
            <span>Trier par</span>
            <select name="tri">
                <option value="nom" <?= $sort === 'nom' ? 'selected' : '' ?>>Nom</option>
                <option value="email" <?= $sort === 'email' ? 'selected' : '' ?>>E-mail</option>
                <option value="date" <?= $sort === 'date' ? 'selected' : '' ?>>Date de création</option>
                <option value="commandes" <?= $sort === 'commandes' ? 'selected' : '' ?>>Commandes</option>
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
    <a class="button-link" href="/admin/clients/nouveau">Ajouter un client</a>
</div>

<?php if ($clients === []): ?>
    <section class="empty-state compact-empty">
        <h2>Aucun client à afficher</h2>
        <p>Modifiez votre recherche ou créez un nouveau compte client.</p>
        <a class="button-link" href="/admin/clients/nouveau">Créer un compte client</a>
    </section>
<?php else: ?>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Client</th>
                    <th>Contact et adresse</th>
                    <th>Commandes</th>
                    <th>Inscription</th>
                    <th>Fiche</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($clients as $customer): ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($customer['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong><br>
                            <small><?= htmlspecialchars($customer['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small>
                        </td>
                        <td>
                            <?= htmlspecialchars($customer['telephone'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><br>
                            <small><?= htmlspecialchars($customer['adresse_livraison'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small>
                        </td>
                        <td><?= (int) $customer['nombre_commandes'] ?></td>
                        <td><?= htmlspecialchars(date('d/m/Y', strtotime($customer['date_creation'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                        <td><a class="table-link" href="/admin/clients/<?= (int) $customer['id'] ?>">Consulter</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Pagination des clients">
            <?php if ($page > 1): ?>
                <a href="/admin/clients?<?= htmlspecialchars(http_build_query(['q' => $search, 'tri' => $sort, 'sens' => $direction, 'page' => $page - 1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Page précédente</a>
            <?php endif; ?>
            <span>Page <?= (int) $page ?> sur <?= (int) $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a href="/admin/clients?<?= htmlspecialchars(http_build_query(['q' => $search, 'tri' => $sort, 'sens' => $direction, 'page' => $page + 1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Page suivante</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php if ($isAdmin && $archivedClients !== []): ?>
    <section class="admin-section">
        <h2>Comptes archivés</h2>
        <p>Les comptes ayant des commandes ne peuvent pas être supprimés définitivement afin de préserver l’historique.</p>
        <?php foreach ($archivedClients as $archivedClient): ?>
            <form action="/admin/clients/supprimer-definitivement" method="post" class="admin-delete-form" data-ajax-form data-confirm="Supprimer définitivement ce compte client ?">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <input type="hidden" name="client_id" value="<?= (int) $archivedClient['id'] ?>">
                <span><?= htmlspecialchars($archivedClient['nom'] . ' — ' . $archivedClient['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                <label class="confirm-label"><input type="checkbox" name="confirmer" value="oui" required> Je confirme</label>
                <button type="submit" class="text-button text-danger">Supprimer définitivement</button>
            </form>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
