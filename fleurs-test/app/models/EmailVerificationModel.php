<?php

declare(strict_types=1);

final class EmailVerificationModel
{
    private const TTL_HOURS = 24;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createToken(int $userId, string $targetEmail, string $purpose): string
    {
        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + (self::TTL_HOURS * 3600));

        $invalidate = $this->pdo->prepare(
            'UPDATE email_verifications
             SET verified_at = :now
             WHERE utilisateur_id = :user_id AND purpose = :purpose AND verified_at IS NULL'
        );
        $invalidate->execute([
            'now' => $now,
            'user_id' => $userId,
            'purpose' => $purpose,
        ]);

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $stmt = $this->pdo->prepare(
            'INSERT INTO email_verifications
                (utilisateur_id, target_email, purpose, token_hash, expires_at, created_at)
             VALUES
                (:user_id, :target_email, :purpose, :token_hash, :expires_at, :created_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'target_email' => strtolower(trim($targetEmail)),
            'purpose' => $purpose,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'created_at' => $now,
        ]);

        return $rawToken;
    }

    public function verifyToken(string $rawToken): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return null;
        }

        $tokenHash = hash('sha256', $rawToken);
        $now = gmdate('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT ev.id, ev.utilisateur_id, ev.target_email, ev.purpose
                 FROM email_verifications ev
                 INNER JOIN utilisateurs u ON u.id = ev.utilisateur_id
                 WHERE ev.token_hash = :token_hash
                   AND ev.verified_at IS NULL
                   AND ev.expires_at > :now
                   AND u.deleted_at IS NULL
                 LIMIT 1'
            );
            $stmt->execute([
                'token_hash' => $tokenHash,
                'now' => $now,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row === false) {
                $this->pdo->rollBack();
                return null;
            }

            $mark = $this->pdo->prepare(
                'UPDATE email_verifications
                 SET verified_at = :now
                 WHERE id = :id AND verified_at IS NULL'
            );
            $mark->execute([
                'now' => $now,
                'id' => (int) $row['id'],
            ]);

            if ($mark->rowCount() !== 1) {
                $this->pdo->rollBack();
                return null;
            }

            if ($row['purpose'] === 'change_email') {
                $upd = $this->pdo->prepare(
                    'UPDATE utilisateurs
                     SET email = :email, email_verified_at = :now, date_modification = CURRENT_TIMESTAMP
                     WHERE id = :user_id AND deleted_at IS NULL'
                );
                $upd->execute([
                    'email' => (string) $row['target_email'],
                    'now' => $now,
                    'user_id' => (int) $row['utilisateur_id'],
                ]);
            } else {
                $upd = $this->pdo->prepare(
                    'UPDATE utilisateurs
                     SET email_verified_at = :now, date_modification = CURRENT_TIMESTAMP
                     WHERE id = :user_id AND deleted_at IS NULL'
                );
                $upd->execute([
                    'now' => $now,
                    'user_id' => (int) $row['utilisateur_id'],
                ]);
            }

            if ($upd->rowCount() !== 1) {
                $this->pdo->rollBack();
                return null;
            }

            $this->pdo->commit();
            return $row;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function isUserEmailVerified(int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT email_verified_at FROM utilisateurs WHERE id = :id AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $val = $stmt->fetchColumn();

        return is_string($val) && trim($val) !== '';
    }
}