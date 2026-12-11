<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <span>Administration</span>
    <span aria-hidden="true">/</span>
    <span>Tableau de bord</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Espace sécurisé</p>
    <h1>Tableau de bord</h1>
    <p>Un aperçu de l’activité de Tiana Petals.</p>
</section>

<section class="admin-dashboard" aria-label="Résumé de l’activité">
    <article class="dashboard-card">
        <span>Total des commandes</span>
        <strong><?= (int) $nombreCommandes ?></strong>
    </article>
    <?php foreach ($repartitionStatuts as $status => $count): ?>
        <article class="dashboard-card">
            <span><?= htmlspecialchars(ucfirst($status), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            <strong><?= (int) $count ?></strong>
        </article>
    <?php endforeach; ?>
    <article class="dashboard-card">
        <span>Produits actifs</span>
        <strong><?= (int) $nombreProduits ?></strong>
    </article>
    <article class="dashboard-card dashboard-total">
        <span>Montant total hors commandes annulées</span>
        <strong><?= number_format((float) $montantTotal, 2, ',', ' ') ?> €</strong>
    </article>
</section>

<section class="admin-section dashboard-alerts" aria-labelledby="dashboard-alerts-title">
    <h2 id="dashboard-alerts-title"><?= htmlspecialchars(t('dashboard.alerts'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2>
    <div class="dashboard-alert-list">
        <a class="dashboard-alert-card <?= $nombreStocksBas > 0 ? 'has-alert' : 'is-clear' ?>" href="/admin/produits?stock_bas=1">
            <span class="dashboard-alert-icon" aria-hidden="true"><?= $nombreStocksBas > 0 ? '⚠️' : '✅' ?></span>
            <span class="dashboard-alert-copy">
                <strong><?= htmlspecialchars(t($nombreStocksBas > 0 ? 'dashboard.low_stock' : 'dashboard.stock_ok'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong>
                <span><?= htmlspecialchars(sprintf(t('dashboard.stock_count'), (int) $nombreStocksBas, (int) $seuilStockBas), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                <span class="dashboard-alert-link-label"><?= htmlspecialchars(t('dashboard.show_products'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            </span>
        </a>
        <a class="dashboard-alert-card <?= $nombreCommandesEnRetard > 0 ? 'has-alert' : 'is-clear' ?>" href="/admin/commandes?statut=en%20attente&amp;retard=1">
            <span class="dashboard-alert-icon" aria-hidden="true"><?= $nombreCommandesEnRetard > 0 ? '⏰' : '✅' ?></span>
            <span class="dashboard-alert-copy">
                <strong><?= htmlspecialchars(t($nombreCommandesEnRetard > 0 ? 'dashboard.overdue' : 'dashboard.orders_ok'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong>
                <span><?= htmlspecialchars(sprintf(t('dashboard.overdue_count'), (int) $nombreCommandesEnRetard, (int) $heuresRetard), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                <span class="dashboard-alert-link-label"><?= htmlspecialchars(t('dashboard.show_orders'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            </span>
        </a>
    </div>
</section>

<section class="admin-section dashboard-chart" aria-labelledby="status-chart-title">
    <h2 id="status-chart-title">Répartition des commandes</h2>
    <?php foreach ($repartitionStatuts as $status => $count): ?>
        <?php $percentage = $nombreCommandes > 0 ? (int) round($count / $nombreCommandes * 100) : 0; ?>
        <div class="chart-row">
            <span><?= htmlspecialchars(ucfirst($status), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            <div class="chart-track" role="img" aria-label="<?= (int) $count ?> commande(s), <?= $percentage ?> %">
                <span style="width: <?= $percentage ?>%"></span>
            </div>
            <strong><?= (int) $count ?></strong>
        </div>
    <?php endforeach; ?>
</section>

<section class="admin-task-links" aria-label="Accès rapide">
    <a class="admin-task-card" href="/admin/commandes">
        <p class="eyebrow">Suivi des ventes</p>
        <h2>Commandes</h2>
        <span>Consulter les commandes, les livreurs et les statuts</span>
    </a>
    <a class="admin-task-card" href="/admin/produits">
        <p class="eyebrow">Catalogue</p>
        <h2>Produits et promotions</h2>
        <span>Gérer les fleurs, les bouquets, les stocks et les promotions</span>
    </a>
    <a class="admin-task-card" href="/admin/clients">
        <p class="eyebrow">Relation client</p>
        <h2>Clients</h2>
        <span>Consulter les fiches et gérer les comptes clients</span>
    </a>
    <?php if ($canManageAccess): ?>
        <a class="admin-task-card" href="/admin/acces">
            <p class="eyebrow">Sécurité</p>
            <h2>Comptes et rôles</h2>
            <span>Créer des comptes internes et attribuer leurs droits</span>
        </a>
    <?php endif; ?>
</section>
