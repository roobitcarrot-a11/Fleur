<?php
/**
 * @var list<array<string, string>> $logs
 * @var array<string, string> $actionTypes
 * @var array{action: string, utilisateur: string, date_debut: string, date_fin: string} $filters
 * @var int $page
 * @var int $totalPages
 * @var int $totalLogs
 */
$e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$pageUrl = static fn(int $p): string => '/admin/journal?' . http_build_query($filters + ['page' => $p]);
$firstShown = max(1, $page - 2);
$lastShown = min($totalPages, $page + 2);
?>
<section class="admin-audit">
    <h1>Journal d’audit</h1>
    <p><?= $totalLogs ?> opération<?= $totalLogs > 1 ? 's' : '' ?> enregistrée<?= $totalLogs > 1 ? 's' : '' ?>.</p>

    <form action="/admin/journal" method="get" class="filter-form admin-audit-filter">
        <label for="audit-action"><span>Action</span>
            <select id="audit-action" name="action">
                <option value="">Toutes les actions</option>
                <?php foreach ($actionTypes as $code => $label): ?>
                    <option value="<?= $e($code) ?>" <?= $filters['action'] === $code ? 'selected' : '' ?>><?= $e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label for="audit-user"><span>Utilisateur</span>
            <input id="audit-user" type="search" name="utilisateur" value="<?= $e($filters['utilisateur']) ?>" placeholder="Nom ou identifiant">
        </label>
        <label for="audit-date-from"><span>Du</span>
            <input id="audit-date-from" type="date" name="date_debut" value="<?= $e($filters['date_debut']) ?>">
        </label>
        <label for="audit-date-to"><span>Au</span>
            <input id="audit-date-to" type="date" name="date_fin" value="<?= $e($filters['date_fin']) ?>">
        </label>
        <button type="submit" class="button-link">Filtrer</button>
        <a class="button-link button-secondary" href="/admin/journal">Effacer</a>
    </form>

    <?php if ($logs === []): ?>
        <p>Aucune opération enregistrée pour le moment.</p>
    <?php else: ?>
        <div class="table-wrapper" style="overflow-x:auto;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Utilisateur</th>
                        <th>Entité</th>
                        <th>Id</th>
                        <th>Détails</th>
                        <th>Adresse IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= $e($log['date_action']) ?></td>
                            <td><?= $e($log['code']) ?></td>
                            <td><?= $e($log['utilisateur']) ?></td>
                            <td><?= $e($log['entite']) ?></td>
                            <td><?= $e($log['id_entite']) ?></td>
                            <td><?= $e($log['details']) ?></td>
                            <td><?= $e($log['adresse_ip']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Pagination du journal">
                <?php if ($page > 1): ?>
                    <a href="<?= $e($pageUrl($page - 1)) ?>">&laquo; Précédent</a>
                <?php endif; ?>

                <?php if ($firstShown > 1): ?>
                    <a href="<?= $e($pageUrl(1)) ?>">1</a>
                    <?php if ($firstShown > 2): ?><span>…</span><?php endif; ?>
                <?php endif; ?>

                <?php for ($p = $firstShown; $p <= $lastShown; $p++): ?>
                    <?php if ($p === $page): ?>
                        <span class="is-active" aria-current="page"><?= $p ?></span>
                    <?php else: ?>
                        <a href="<?= $e($pageUrl($p)) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($lastShown < $totalPages): ?>
                    <?php if ($lastShown < $totalPages - 1): ?><span>…</span><?php endif; ?>
                    <a href="<?= $e($pageUrl($totalPages)) ?>"><?= $totalPages ?></a>
                <?php endif; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= $e($pageUrl($page + 1)) ?>">Suivant &raquo;</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
