<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <span>Comptes et rôles</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Accès sécurisé</p>
    <h1>Comptes et rôles</h1>
    <p>Créez les comptes de l’équipe et attribuez uniquement les droits nécessaires à chaque fonction.</p>
</section>

<section class="form-panel staff-create-panel">
    <h2>Créer un compte de l’équipe</h2>
    <form action="/admin/acces/ajouter" method="post" class="staff-create-form" data-ajax-form>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <label for="staff-nom">Nom complet</label>
        <input id="staff-nom" type="text" name="nom" maxlength="120" value="<?= htmlspecialchars($oldInput['nom'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
        <label for="staff-email">Adresse e-mail</label>
        <input id="staff-email" type="email" name="email" maxlength="180" value="<?= htmlspecialchars($oldInput['email'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
        <label for="staff-role">Rôle</label>
        <select id="staff-role" name="role" required>
            <option value="utilisateur" <?= ($oldInput['role'] ?? '') === 'utilisateur' ? 'selected' : '' ?>>Utilisateur — saisie et suivi des commandes</option>
            <option value="gestionnaire" <?= ($oldInput['role'] ?? '') === 'gestionnaire' ? 'selected' : '' ?>>Gestionnaire — suivi et mise à jour des statuts de commande</option>
            <option value="admin" <?= ($oldInput['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrateur — comptes et attribution des rôles</option>
        </select>
        <label for="staff-password">Mot de passe temporaire (8 caractères minimum)</label>
        <input id="staff-password" type="password" name="mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" required>
        <button type="submit" class="button-link">Créer le compte</button>
    </form>
</section>

<section class="admin-section">
    <div class="section-title-row"><h2>Membres de l’équipe</h2></div>
    <?php if ($comptes === []): ?>
        <div class="empty-state compact-empty">
            <h3>Aucun compte interne</h3>
            <p>Créez le premier compte de l’équipe avec le formulaire ci-dessus.</p>
        </div>
    <?php else: ?>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Compte</th><th>Rôle actuel</th><th>Modifier les droits</th></tr></thead>
                <tbody>
                    <?php foreach ($comptes as $account): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($account['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong><br>
                                <small><?= htmlspecialchars($account['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small>
                            </td>
                            <td><?= htmlspecialchars(ucfirst($account['role']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td>
                                <form action="/admin/acces/role" method="post" class="role-update-form" data-ajax-form>
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                                    <input type="hidden" name="utilisateur_id" value="<?= (int) $account['id'] ?>">
                                    <label class="sr-only" for="role-<?= (int) $account['id'] ?>">Nouveau rôle pour <?= htmlspecialchars($account['nom'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></label>
                                    <select id="role-<?= (int) $account['id'] ?>" name="role">
                                        <option value="utilisateur" <?= $account['role'] === 'utilisateur' ? 'selected' : '' ?>>Utilisateur</option>
                                        <option value="gestionnaire" <?= $account['role'] === 'gestionnaire' ? 'selected' : '' ?>>Gestionnaire — statuts des commandes</option>
                                        <option value="admin" <?= $account['role'] === 'admin' ? 'selected' : '' ?>>Administrateur</option>
                                    </select>
                                    <button type="submit" class="button-link button-outline">Enregistrer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
