<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <a href="/admin/clients">Clients</a>
    <span aria-hidden="true">/</span>
    <span>Fiche client</span>
</nav>

<?php if ($clientDetail === null): ?>
    <section class="empty-state">
        <h1>Client introuvable</h1>
        <p>Ce compte n’existe pas ou n’est plus disponible.</p>
        <a class="button-link" href="/admin/clients">Retour aux clients</a>
    </section>
<?php else: ?>
    <section class="page-heading">
        <p class="eyebrow">Fiche client</p>
        <h1><?= htmlspecialchars($clientDetail['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
        <p>Client depuis le <?= htmlspecialchars(date('d/m/Y', strtotime($clientDetail['date_creation'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    </section>

    <section class="form-panel client-detail-panel">
        <h2>Informations personnelles</h2>
        <dl class="order-facts">
            <div><dt>Adresse e-mail</dt><dd><?= htmlspecialchars($clientDetail['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
            <div><dt>Contact</dt><dd><?= htmlspecialchars($clientDetail['telephone'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
            <div><dt>Adresse de livraison</dt><dd><?= nl2br(htmlspecialchars($clientDetail['adresse_livraison'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></dd></div>
            <div><dt>Commandes connues</dt><dd><?= count($commandes) ?></dd></div>
        </dl>
        <div class="admin-actions">
            <a class="button-link" href="/admin/clients/<?= (int) $clientDetail['id'] ?>/modifier">Modifier le client</a>
            <form action="/admin/clients/supprimer" method="post" class="admin-delete-form" data-ajax-form data-confirm="Confirmer la suppression de ce compte client ?">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <input type="hidden" name="client_id" value="<?= (int) $clientDetail['id'] ?>">
                <label class="confirm-label"><input type="checkbox" name="confirmer" value="oui" required> Je confirme la suppression</label>
                <button type="submit" class="text-button text-danger">Supprimer le client</button>
            </form>
        </div>
    </section>

    <section class="orders-section">
        <div class="page-heading">
            <p class="eyebrow">Historique</p>
            <h2>Commandes du client</h2>
        </div>
        <?php if ($commandes === []): ?>
            <div class="empty-state compact-empty">
                <h3>Aucune commande enregistrée</h3>
                <p>Ce client ne possède pas encore d’historique de commandes.</p>
            </div>
        <?php else: ?>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Référence</th><th>Date</th><th>Statut</th><th>Montant</th><th>Paiement</th></tr></thead>
                    <tbody>
                        <?php foreach ($commandes as $order): ?>
                            <?php $createdAt = strtotime((string) ($order['created_at'] ?? '')); ?>
                            <tr>
                                <td><?= htmlspecialchars((string) ($order['reference'] ?? $order['id'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                                <td><?= $createdAt === false ? 'Date inconnue' : htmlspecialchars(date('d/m/Y H:i', $createdAt), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                                <td><span class="status-label">État : <?= htmlspecialchars((string) ($order['statut'] ?? 'inconnu'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></td>
                                <td><?= number_format((float) ($order['montant_total'] ?? $order['total'] ?? 0), 0, ',', ' ') ?> Ariary</td>
                                <td><?= ($order['paiement_mode'] ?? $order['mode_paiement'] ?? '') === 'cash' ? 'Cash' : 'Mobile Money' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <a class="back-link" href="/admin/clients">Retour à la liste des clients</a>
<?php endif; ?>
