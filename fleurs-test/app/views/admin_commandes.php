<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <span>Commandes</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Suivi des ventes</p>
    <h1>Commandes</h1>
    <p><?= (int) $totalOrders ?> commande(s) correspondant à vos critères.</p>
    <a class="button-link" href="/admin/commandes/nouveau">Saisir une commande</a>
</section>

<form action="/admin/commandes" method="get" class="filter-form admin-filter">
    <?php if ($overdueOnly): ?><input type="hidden" name="retard" value="1"><?php endif; ?>
    <label>
        <span>Rechercher une commande, un client ou un produit</span>
        <input type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
            placeholder="Ex. CMD-..., roses">
    </label>
    <label>
        <span>Statut</span>
        <select name="statut">
            <option value="">Tous les statuts</option>
            <?php foreach ($statuts as $status => $description): ?>
                <option value="<?= htmlspecialchars($status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                    <?= $selectedStatus === $status ? 'selected' : '' ?>>
                    <?= htmlspecialchars(ucfirst($status), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        <span>Trier par</span>
        <select name="tri">
            <option value="date" <?= $sort === 'date' ? 'selected' : '' ?>>Date</option>
            <option value="client" <?= $sort === 'client' ? 'selected' : '' ?>>Client</option>
            <option value="montant" <?= $sort === 'montant' ? 'selected' : '' ?>>Montant</option>
            <option value="statut" <?= $sort === 'statut' ? 'selected' : '' ?>>Statut</option>
        </select>
    </label>
    <label>
        <span>Ordre</span>
        <select name="sens">
            <option value="desc" <?= $direction === 'desc' ? 'selected' : '' ?>>Décroissant</option>
            <option value="asc" <?= $direction === 'asc' ? 'selected' : '' ?>>Croissant</option>
        </select>
    </label>
    <button type="submit" class="button-link">Filtrer</button>
</form>
<?php if ($overdueOnly): ?>
    <p class="filter-notice">Filtre actif : commandes « en attente » âgées d’au moins <?= (int) $overdueHours ?> heures. <a href="/admin/commandes">Afficher toutes les commandes</a></p>
<?php endif; ?>

<?php if ($commandes === []): ?>
    <section class="empty-state compact-empty">
        <h2>Aucune commande à afficher</h2>
        <p>Il n’y a pas de commande correspondant à ces filtres.</p>
    </section>
<?php else: ?>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <?php foreach ($sortLinks as $link): ?>
                        <th>
                            <a href="<?= htmlspecialchars($link['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                                <?= htmlspecialchars($link['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                <?= $link['indicator'] ?>
                            </a>
                        </th>
                    <?php endforeach; ?>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($commandes as $order): ?>
                    <tr>
                        <td><?= htmlspecialchars($order['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                        <td>
                            <?= htmlspecialchars($order['client_nom'] ?? 'Client', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><br>
                            <small><?= htmlspecialchars($order['client_email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small>
                        </td>
                        <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($order['created_at'] ?? 'now')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                        </td>
                        <td><?= number_format((float) ($order['total'] ?? 0), 2, ',', ' ') ?> €</td>
                        <td><span class="status-label">État :
                                <?= htmlspecialchars($order['statut'] ?? 'inconnu', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                        </td>
                        <td><?= htmlspecialchars($order['livreur'] ?? 'Non assigné', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                        </td>
                        <td><a class="table-link"
                                href="/admin/commandes/<?= rawurlencode((string) $order['id']) ?>"><?= ($_SESSION['client']['role'] ?? '') === 'gestionnaire' ? 'Mettre à jour statut' : 'Consulter' ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Pagination des commandes">
            <?php if ($page > 1): ?>
                <a
                    href="/admin/commandes?<?= htmlspecialchars(http_build_query(['q' => $search, 'statut' => $selectedStatus, 'tri' => $sort, 'sens' => $direction, 'retard' => $overdueOnly ? '1' : '', 'page' => $page - 1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Page
                    précédente</a>
            <?php endif; ?>
            <span>Page <?= (int) $page ?> sur <?= (int) $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a
                    href="/admin/commandes?<?= htmlspecialchars(http_build_query(['q' => $search, 'statut' => $selectedStatus, 'tri' => $sort, 'sens' => $direction, 'retard' => $overdueOnly ? '1' : '', 'page' => $page + 1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Page
                    suivante</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
