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
}