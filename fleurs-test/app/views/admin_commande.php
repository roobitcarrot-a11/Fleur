<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/">Catalogue</a>
    <span aria-hidden="true">/</span>
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <span>Détail de commande</span>
</nav>

<?php if ($commande === null): ?>
    <section class="empty-state">
        <h1>Commande introuvable</h1>
        <p>Cette commande n’existe pas ou n’est plus disponible.</p>
        <a class="button-link" href="/admin/commandes">Retour aux commandes</a>
    </section>
<?php else: ?>
    <section class="page-heading">
        <p class="eyebrow">Gestion de commande</p>
        <h1>Commande <?= htmlspecialchars($commande['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
        <p><span class="status-label">État : <?= htmlspecialchars($commande['statut'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></p>
    </section>

    <div class="admin-order-layout">
        <section class="form-panel">
            <h2>Informations client</h2>
            <dl class="order-facts">
                <div><dt>Nom</dt><dd><?= htmlspecialchars($commande['client_nom'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
                <div><dt>E-mail</dt><dd><?= htmlspecialchars($commande['client_email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
                <div><dt>Adresse de livraison</dt><dd><?= nl2br(htmlspecialchars($commande['adresse_livraison'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></dd></div>
                <div><dt>Date</dt><dd><?= htmlspecialchars(date('d/m/Y à H:i', strtotime($commande['created_at'] ?? 'now')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
                <div><dt>Paiement</dt><dd><?= ($commande['mode_paiement'] ?? '') === 'cash' ? 'Cash à la livraison' : 'Mobile Money' ?></dd></div>
                <div><dt>Référence de paiement</dt><dd><?= htmlspecialchars($commande['reference_paiement'] ?? 'Non fournie', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
            </dl>
        </section>

        <?php if ($canUpdateOrder): ?>
        <aside class="form-panel">
            <h2>Mettre à jour le suivi</h2>
            <p>Livreur actuel : <strong><?= htmlspecialchars($commande['livreur'] ?? 'Non assigné', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></p>
            <form action="/admin/commandes/modifier" method="post" class="stacked-form" data-ajax-form>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <input type="hidden" name="commande_id" value="<?= htmlspecialchars($commande['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <?php
                    $isEditingOrder = ($oldInput['form'] ?? '') === 'order'
                        && ($oldInput['commande_id'] ?? '') === (string) $commande['id'];
                    $selectedOrderStatus = $isEditingOrder ? ($oldInput['statut'] ?? '') : $commande['statut'];
                    $selectedCourier = $isEditingOrder ? ($oldInput['livreur'] ?? '') : ($commande['livreur'] ?? '');
                ?>
                <label for="statut">Statut</label>
                <select id="statut" name="statut" required>
                    <?php foreach ($statuts as $status => $description): ?>
                        <option value="<?= htmlspecialchars($status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" <?= $selectedOrderStatus === $status ? 'selected' : '' ?>>
                            <?= htmlspecialchars(ucfirst($status) . ' — ' . $description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <label for="livreur">Livreur</label>
                <select id="livreur" name="livreur">
                    <option value="" <?= $selectedCourier === '' ? 'selected' : '' ?>>Non assigné</option>
                    <?php foreach ($livreurs as $courier): ?>
                        <option value="<?= htmlspecialchars($courier, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" <?= $selectedCourier === $courier ? 'selected' : '' ?>>
                            <?= htmlspecialchars($courier, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button-link">Enregistrer le suivi</button>
            </form>
        </aside>
        <?php else: ?>
        <aside class="form-panel">
            <h2>Suivi de la commande</h2>
            <p>Seul un compte gestionnaire peut modifier le statut ou le livreur.</p>
            <p>Livreur actuel : <strong><?= htmlspecialchars($commande['livreur'] ?? 'Non assigné', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></p>
        </aside>
        <?php endif; ?>
    </div>

    <section class="admin-section">
        <h2>Historique des statuts</h2>
        <p>Du plus ancien au plus récent.</p>
        <?php if ($historiqueStatuts === []): ?>
            <p>Aucun changement de statut enregistré.</p>
        <?php else: ?>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Date</th><th>Statut</th><th>Modifié par</th></tr></thead>
                    <tbody>
                        <?php foreach ($historiqueStatuts as $transition): ?>
                            <tr>
                                <td><?= htmlspecialchars(date('d/m/Y à H:i', strtotime($transition['date_changement'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($transition['statut'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($transition['utilisateur'] ?? 'Système', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="admin-section">
        <h2>Articles commandés</h2>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Produit</th><th>Quantité</th><th>Prix unitaire</th><th>Sous-total</th></tr></thead>
                <tbody>
                    <?php foreach ($commande['articles'] as $item): ?>
                        <tr>
                            <td><?= htmlspecialchars($item['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td><?= (int) $item['quantite'] ?></td>
                            <td><?= number_format((float) $item['prix_unitaire'], 2, ',', ' ') ?> €</td>
                            <td><?= number_format((float) $item['sous_total'], 2, ',', ' ') ?> €</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot><tr><th colspan="3">Total</th><th><?= number_format((float) $commande['total'], 2, ',', ' ') ?> €</th></tr></tfoot>
            </table>
        </div>
    </section>
    <a class="back-link" href="/admin/commandes">Retour à la liste des commandes</a>
<?php endif; ?>
