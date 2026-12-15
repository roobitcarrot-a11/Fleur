<?php

declare(strict_types=1);

final class AuditLogModel
{

    public function __construct(private PDO $pdo)
    {
    }

    

    public function log(
        string $typeCode,
        ?int $userId = null,
        ?string $identifier = null,
        ?string $entity = null,
        ?int $entityId = null,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?string $details = null
    ): void {
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO audit_log
                    (id_type_audit, id_utilisateur, identifiant, entite, id_entite,
                     ancienne_valeur, nouvelle_valeur, details, adresse_ip, user_agent)
                 VALUES
                    ((SELECT id_type_audit FROM type_audit WHERE code = :code),
                     :user, :identifier, :entity, :entity_id,
                     :old, :new, :details, :ip, :agent)'
            );
            $statement->execute([
                'code' => $typeCode,
                'user' => $userId,
                'identifier' => $identifier,
                'entity' => $entity,
                'entity_id' => $entityId,
                'old' => $oldValue,
                'new' => $newValue,
                'details' => $details,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                'agent' => isset($_SERVER['HTTP_USER_AGENT'])
                    ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255)
                    : null,
            ]);
        } catch (\PDOException $exception) {
            // Un échec d'écriture du journal ne doit pas bloquer la connexion.
            error_log('Audit log : ' . $exception->getMessage());
        }
    }

    /** @return array<string, string> Code => libellé */
    public function actionTypes(): array
    {
        return $this->pdo->query(
            'SELECT code, libelle FROM type_audit ORDER BY libelle, code'
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** @param array{action?: string, utilisateur?: string, date_debut?: string, date_fin?: string} $filters */
    public function count(array $filters = []): int
    {
        [$where, $parameters] = $this->filterSql($filters);
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM audit_log a
             INNER JOIN type_audit t ON t.id_type_audit = a.id_type_audit
             LEFT JOIN utilisateur u ON u.id_utilisateur = a.id_utilisateur' . $where
        );
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return list<array<string, string>>
     */
    public function listPage(int $limit, int $offset, array $filters = []): array
    {
        [$where, $parameters] = $this->filterSql($filters);
        $statement = $this->pdo->prepare(
            'SELECT a.id_audit, a.date_action, t.code,
                    COALESCE(u.nom, a.identifiant, \'\') AS utilisateur,
                    a.entite, a.id_entite, a.details, a.adresse_ip
             FROM audit_log a
             INNER JOIN type_audit t ON t.id_type_audit = a.id_type_audit
             LEFT JOIN utilisateur u ON u.id_utilisateur = a.id_utilisateur' . $where . '
             ORDER BY a.id_audit DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value, PDO::PARAM_STR);
        }
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn(array $log) => $this->format($log), $statement->fetchAll());
    }

    /** @param array{action?: string, utilisateur?: string, date_debut?: string, date_fin?: string} $filters
     *  @return array{string, array<string, string>}
     */
    private function filterSql(array $filters): array
    {
        $conditions = [];
        $parameters = [];
        if (($filters['action'] ?? '') !== '') {
            $conditions[] = 't.code = :action';
            $parameters['action'] = $filters['action'];
        }
        if (($filters['utilisateur'] ?? '') !== '') {
            $conditions[] = '(u.nom LIKE :nom_utilisateur OR a.identifiant LIKE :identifiant_utilisateur)';
            $parameters['nom_utilisateur'] = '%' . $filters['utilisateur'] . '%';
            $parameters['identifiant_utilisateur'] = '%' . $filters['utilisateur'] . '%';
        }
        if (($filters['date_debut'] ?? '') !== '') {
            $conditions[] = 'date(a.date_action) >= :date_debut';
            $parameters['date_debut'] = $filters['date_debut'];
        }
        if (($filters['date_fin'] ?? '') !== '') {
            $conditions[] = 'date(a.date_action) <= :date_fin';
            $parameters['date_fin'] = $filters['date_fin'];
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $parameters];
    }

    private function format(array $log): array
    {
        return [
            'date_action' => (string) $log['date_action'],
            'code' => (string) $log['code'],
            'utilisateur' => (string) ($log['utilisateur'] ?? ''),
            'entite' => $log['entite'] === null ? '' : (string) $log['entite'],
            'id_entite' => $log['id_entite'] === null ? '' : (string) $log['id_entite'],
            'details' => $log['details'] === null ? '' : (string) $log['details'],
            'adresse_ip' => $log['adresse_ip'] === null ? '' : (string) $log['adresse_ip'],
        ];
    }
}
