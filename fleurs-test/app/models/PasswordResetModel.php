<?php

declare(strict_types=1);

final class PasswordResetModel
{
    private const TTL_MINUTES = 30;
    private const MAX_REQUESTS_PER_WINDOW = 3;
    private const WINDOW_MINUTES = 15;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createTokenForUser(int $userId): ?string
    {
        $cutoffWindow = gmdate('Y-m-d H:i:s', time() - (self::WINDOW_MINUTES * 60));

        $countStmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM password_resets
             WHERE utilisateur_id = :user_id
               AND created_at >= :cutoff'
        );
        $countStmt->execute([
            'user_id' => $userId,
            'cutoff' => $cutoffWindow,
        ]);

        if ((int) $countStmt->fetchColumn() >= self::MAX_REQUESTS_PER_WINDOW) {
            return null;
        }

        // Invalide les anciens jetons non utilisés de cet utilisateur
        $invalidateStmt = $this->pdo->prepare(
            'UPDATE password_resets
             SET used_at = :now
             WHERE utilisateur_id = :user_id AND used_at IS NULL'
        );
        $now = gmdate('Y-m-d H:i:s');
        $invalidateStmt->execute([
            'now' => $now,
            'user_id' => $userId,
        ]);

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + (self::TTL_MINUTES * 60));

        $insertStmt = $this->pdo->prepare(
            'INSERT INTO password_resets (utilisateur_id, token_hash, expires_at, created_at)
             VALUES (:user_id, :token_hash, :expires_at, :created_at)'
        );
        $insertStmt->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'created_at' => $now,
        ]);

        return $rawToken;
    }

    public function findValidToken(string $rawToken): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return null;
        }

        $tokenHash = hash('sha256', $rawToken);
        $now = gmdate('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            'SELECT pr.id, pr.utilisateur_id, pr.expires_at, pr.used_at, u.email, u.nom
             FROM password_resets pr
             INNER JOIN utilisateurs u ON u.id = pr.utilisateur_id
             WHERE pr.token_hash = :token_hash
               AND pr.used_at IS NULL
               AND pr.expires_at > :now
               AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            'token_hash' => $tokenHash,
            'now' => $now,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    public function consumeTokenAndUpdatePassword(string $rawToken, string $newPasswordHash): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return false;
        }

        $tokenHash = hash('sha256', $rawToken);
        $now = gmdate('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, utilisateur_id
                 FROM password_resets
                 WHERE token_hash = :token_hash
                   AND used_at IS NULL
                   AND expires_at > :now
                 LIMIT 1'
            );
            $stmt->execute([
                'token_hash' => $tokenHash,
                'now' => $now,
            ]);
            $resetRow = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($resetRow === false) {
                $this->pdo->rollBack();
                return false;
            }

            $markUsed = $this->pdo->prepare(
                'UPDATE password_resets
                 SET used_at = :used_at
                 WHERE id = :id AND used_at IS NULL'
            );
            $markUsed->execute([
                'used_at' => $now,
                'id' => (int) $resetRow['id'],
            ]);

            if ($markUsed->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }

            $updateUser = $this->pdo->prepare(
                'UPDATE utilisateurs
                 SET mot_de_passe = :hash, date_modification = CURRENT_TIMESTAMP
                 WHERE id = :user_id AND deleted_at IS NULL'
            );
            $updateUser->execute([
                'hash' => $newPasswordHash,
                'user_id' => (int) $resetRow['utilisateur_id'],
            ]);

            if ($updateUser->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}