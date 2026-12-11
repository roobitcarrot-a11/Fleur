<?php

declare(strict_types=1);

final class PasswordResetModel
{
    private const TOKEN_LIFETIME_MINUTES = 30;
    private const MAX_REQUESTS_PER_WINDOW = 3;
    private const REQUEST_WINDOW_MINUTES = 15;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createToken(int $userId, bool $enforceRateLimit = true): ?string
    {
        $now = gmdate('Y-m-d H:i:s');
        if ($enforceRateLimit) {
            $rateLimit = $this->pdo->prepare(
                'SELECT COUNT(*) FROM reinitialisation_mot_de_passe
                 WHERE id_utilisateur = :user_id AND date_creation >= :cutoff'
            );
            $rateLimit->execute([
                'user_id' => $userId,
                'cutoff' => gmdate('Y-m-d H:i:s', time() - self::REQUEST_WINDOW_MINUTES * 60),
            ]);
            if ((int) $rateLimit->fetchColumn() >= self::MAX_REQUESTS_PER_WINDOW) {
                return null;
            }
        }

        $invalidate = $this->pdo->prepare(
            'UPDATE reinitialisation_mot_de_passe
             SET date_utilisation = :now
             WHERE id_utilisateur = :user_id AND date_utilisation IS NULL'
        );
        $invalidate->execute(['now' => $now, 'user_id' => $userId]);

        $token = bin2hex(random_bytes(32));
        $insert = $this->pdo->prepare(
            'INSERT INTO reinitialisation_mot_de_passe
                (id_utilisateur, empreinte_jeton, date_expiration, date_creation)
             VALUES (:user_id, :token_hash, :expires_at, :created_at)'
        );
        $insert->execute([
            'user_id' => $userId,
            'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TOKEN_LIFETIME_MINUTES * 60),
            'created_at' => $now,
        ]);

        return $token;
    }

    public function isValid(string $token): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM reinitialisation_mot_de_passe
             WHERE empreinte_jeton = :token_hash AND date_utilisation IS NULL
                   AND date_expiration > :now LIMIT 1'
        );
        $statement->execute([
            'token_hash' => hash('sha256', $token),
            'now' => gmdate('Y-m-d H:i:s'),
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function resetPassword(string $token, string $passwordHash): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $select = $this->pdo->prepare(
                'SELECT id_reinitialisation, id_utilisateur
                 FROM reinitialisation_mot_de_passe
                 WHERE empreinte_jeton = :token_hash AND date_utilisation IS NULL
                       AND date_expiration > :now LIMIT 1'
            );
            $select->execute(['token_hash' => hash('sha256', $token), 'now' => $now]);
            $row = $select->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                $this->pdo->rollBack();
                return false;
            }

            $updateUser = $this->pdo->prepare(
                'UPDATE utilisateur SET mot_de_passe = :password, date_modification = CURRENT_TIMESTAMP
                 WHERE id_utilisateur = :user_id'
            );
            $updateUser->execute(['password' => $passwordHash, 'user_id' => (int) $row['id_utilisateur']]);
            $consume = $this->pdo->prepare(
                'UPDATE reinitialisation_mot_de_passe
                 SET date_utilisation = :now
                 WHERE id_reinitialisation = :id AND date_utilisation IS NULL'
            );
            $consume->execute(['now' => $now, 'id' => (int) $row['id_reinitialisation']]);
            if ($updateUser->rowCount() !== 1 || $consume->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }

            $this->pdo->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
