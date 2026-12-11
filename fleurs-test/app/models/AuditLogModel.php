<?php

declare(strict_types=1);

final class AuditLogModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $details
     */
    public function log(
        ?int $actorId,
        ?string $actorEmail,
        ?string $actorRole,
        string $action,
        string $targetType,
        string|int|null $targetId = null,
        array $details = []
    ): void {
        $encodedDetails = $details === []
            ? null
            : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $ip = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? substr($_SERVER['REMOTE_ADDR'], 0, 45) : null;
        $ua = is_string($_SERVER['HTTP_USER_AGENT'] ?? null) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_logs
                (actor_id, actor_email, actor_role, action, target_type, target_id, details, ip_address, user_agent, created_at)
             VALUES
                (:actor_id, :actor_email, :actor_role, :action, :target_type, :target_id, :details, :ip_address, :user_agent, :created_at)'
        );
        $stmt->execute([
            'actor_id' => $actorId,
            'actor_email' => $actorEmail,
            'actor_role' => $actorRole,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId === null ? null : (string) $targetId,
            'details' => $encodedDetails,
            'ip_address' => $ip,
            'user_agent' => $ua,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRecent(?string $actionFilter = null, ?string $search = null, int $limit = 100): array
    {
        $conditions = [];
        $params = [];

        if ($actionFilter !== null && $actionFilter !== '') {
            $conditions[] = 'action = :action';
            $params['action'] = $actionFilter;
        }
        if ($search !== null && $search !== '') {
            $conditions[] = '(actor_email LIKE :q OR target_type LIKE :q OR target_id LIKE :q OR details LIKE :q)';
            $params['q'] = '%' . $search . '%';
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $stmt = $this->pdo->prepare(
            "SELECT id, actor_id, actor_email, actor_role, action, target_type, target_id, details, ip_address, created_at
             FROM audit_logs
             {$where}
             ORDER BY id DESC
             LIMIT :limit"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<string>
     */
    public function distinctActions(): array
    {
        return $this->pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
    }
}