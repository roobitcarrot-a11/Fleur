<nav class="breadcrumbs" aria-label="Fil d’Ariane">
    <a href="/admin">Tableau de bord</a>
    <span aria-hidden="true">/</span>
    <span>Journal des actions sensibles</span>
</nav>

<section class="page-heading">
    <p class="eyebrow">Sécurité et traçabilité</p>
    <h1>Journal des actions sensibles</h1>
</section>

<form method="get" action="/admin/journal" class="filter-bar">
    <label for="action">Action</label>
    <select id="action" name="action">
        <option value="">Toutes les actions</option>
        <?php foreach ($actions as $act): ?>
            <option value="<?= htmlspecialchars((string) $act, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" <?= ($selectedAction ?? '') === $act ? 'selected' : '' ?>>
                <?= htmlspecialchars((string) $act, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label for="q">Recherche</label>
    <input id="q" type="search" name="q" value="<?= htmlspecialchars($search ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="E-mail, cible, détails...">

    <button type="submit" class="button-link">Filtrer</button>
</form>

<div class="table-responsive">
    <table class="data-table">
        <thead>
            <tr>
                <th>Date (UTC)</th>
                <th>Acteur</th>
                <th>Rôle</th>
                <th>Action</th>
                <th>Cible</th>
                <th>Détails</th>
                <th>IP</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($logs === []): ?>
                <tr>
                    <td colspan="7">Aucune entrée enregistrée.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($logs as $entry): ?>
                    <tr>
                        <td><?= htmlspecialchars((string) $entry['created_at'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) ($entry['actor_email'] ?? 'anonyme'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) ($entry['actor_role'] ?? '-'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                        <td><code><?= htmlspecialchars((string) $entry['action'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></code></td>
                        <td><?= htmlspecialchars((string) $entry['target_type'] . ($entry['target_id'] !== null ? ' #' . $entry['target_id'] : ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) ($entry['details'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) ($entry['ip_address'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
