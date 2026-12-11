<?php

declare(strict_types=1);

final class EmailVerificationModel
{
    private const TOKEN_LIFETIME_MINUTES = 1440;
    private const MAX_REQUESTS = 3;
    private const RATE_WINDOW_MINUTES = 15;

    public function __construct(private readonly PDO $pdo) {}

    public function createToken(int $userId, bool $enforceRateLimit = true): ?string
    {
        if ($enforceRateLimit) {
            $rate = $this->pdo->prepare(
                "SELECT COUNT(*) FROM verification_email
                 WHERE id_utilisateur = :id AND date_creation >= datetime('now', '-15 minutes')"
            );
            $rate->execute(['id' => $userId]);
            if ((int) $rate->fetchColumn() >= self::MAX_REQUESTS) {
                return null;
            }
        }

        $token = bin2hex(random_bytes(32));
        $this->pdo->beginTransaction();
        try {
            $invalidate = $this->pdo->prepare(
                'UPDATE verification_email SET date_utilisation = CURRENT_TIMESTAMP
                 WHERE id_utilisateur = :id AND date_utilisation IS NULL'
            );
            $invalidate->execute(['id' => $userId]);
            $insert = $this->pdo->prepare(
                "INSERT INTO verification_email (id_utilisateur, empreinte_jeton, date_expiration)
                 VALUES (:id, :hash, datetime('now', '+24 hours'))"
            );
            $insert->execute(['id' => $userId, 'hash' => hash('sha256', $token)]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return $token;
    }

    public function verifyToken(string $token): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $find = $this->pdo->prepare(
                "SELECT id_verification, id_utilisateur FROM verification_email
                 WHERE empreinte_jeton = :hash AND date_utilisation IS NULL
                   AND date_expiration > CURRENT_TIMESTAMP LIMIT 1"
            );
            $find->execute(['hash' => hash('sha256', $token)]);
            $verification = $find->fetch(PDO::FETCH_ASSOC);
            if ($verification === false) {
                $this->pdo->rollBack();
                return false;
            }

            $user = $this->pdo->prepare(
                'UPDATE utilisateur SET email_verified_at = COALESCE(email_verified_at, CURRENT_TIMESTAMP)
                 WHERE id_utilisateur = :id'
            );
            $user->execute(['id' => (int) $verification['id_utilisateur']]);
            $consume = $this->pdo->prepare(
                'UPDATE verification_email SET date_utilisation = CURRENT_TIMESTAMP
                 WHERE id_verification = :id AND date_utilisation IS NULL'
            );
            $consume->execute(['id' => (int) $verification['id_verification']]);
            $this->pdo->commit();
            return $consume->rowCount() === 1;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function createEmailChangeToken(int $userId, string $newEmail): ?string
    {
        $existing = $this->pdo->prepare(
            'SELECT email FROM utilisateur WHERE LOWER(email) = LOWER(:email) AND id_utilisateur <> :id LIMIT 1'
        );
        $existing->execute(['email' => $newEmail, 'id' => $userId]);
        if ($existing->fetchColumn() !== false) {
            throw new DomainException('Cette adresse e-mail est déjà utilisée.');
        }

        $recent = $this->pdo->prepare(
            "SELECT COUNT(*) FROM changement_email
             WHERE id_utilisateur = :id AND date_creation >= datetime('now', '-15 minutes')"
        );
        $recent->execute(['id' => $userId]);
        if ((int) $recent->fetchColumn() >= self::MAX_REQUESTS) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'UPDATE changement_email SET date_utilisation = CURRENT_TIMESTAMP
                 WHERE id_utilisateur = :id AND date_utilisation IS NULL'
            )->execute(['id' => $userId]);
            $insert = $this->pdo->prepare(
                "INSERT INTO changement_email
                    (id_utilisateur, nouvelle_adresse, empreinte_jeton, date_expiration)
                 VALUES (:id, :email, :hash, datetime('now', '+24 hours'))"
            );
            $insert->execute(['id' => $userId, 'email' => $newEmail, 'hash' => hash('sha256', $token)]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return $token;
    }

    /** @return 'verified'|'invalid'|'taken' */
    public function confirmEmailChange(string $token): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return 'invalid';
        }

        $this->pdo->beginTransaction();
        try {
            $find = $this->pdo->prepare(
                "SELECT id_changement, id_utilisateur, nouvelle_adresse FROM changement_email
                 WHERE empreinte_jeton = :hash AND date_utilisation IS NULL
                   AND date_expiration > CURRENT_TIMESTAMP LIMIT 1"
            );
            $find->execute(['hash' => hash('sha256', $token)]);
            $request = $find->fetch(PDO::FETCH_ASSOC);
            if ($request === false) {
                $this->pdo->rollBack();
                return 'invalid';
            }

            $occupied = $this->pdo->prepare(
                'SELECT 1 FROM utilisateur WHERE LOWER(email) = LOWER(:email) AND id_utilisateur <> :id LIMIT 1'
            );
            $occupied->execute(['email' => $request['nouvelle_adresse'], 'id' => (int) $request['id_utilisateur']]);
            if ($occupied->fetchColumn() !== false) {
                $this->pdo->prepare(
                    'UPDATE changement_email SET date_utilisation = CURRENT_TIMESTAMP WHERE id_changement = :id'
                )->execute(['id' => (int) $request['id_changement']]);
                $this->pdo->commit();
                return 'taken';
            }

            $update = $this->pdo->prepare(
                'UPDATE utilisateur SET email = :email, email_verified_at = CURRENT_TIMESTAMP
                 WHERE id_utilisateur = :id'
            );
            $update->execute(['email' => $request['nouvelle_adresse'], 'id' => (int) $request['id_utilisateur']]);
            $this->pdo->prepare(
                'UPDATE changement_email SET date_utilisation = CURRENT_TIMESTAMP WHERE id_changement = :id'
            )->execute(['id' => (int) $request['id_changement']]);
            $this->pdo->commit();
            return 'verified';
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
