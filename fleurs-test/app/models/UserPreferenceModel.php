<?php

declare(strict_types=1);

final class UserPreferenceModel
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{langue: string, notifications_active: bool} */
    public function find(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT langue, notifications_active FROM preference_utilisateur WHERE id_utilisateur = :id'
        );
        $statement->execute(['id' => $userId]);
        $preferences = $statement->fetch(PDO::FETCH_ASSOC);

        return $preferences === false
            ? ['langue' => 'fr', 'notifications_active' => true]
            : [
                'langue' => in_array($preferences['langue'], ['fr', 'en'], true) ? $preferences['langue'] : 'fr',
                'notifications_active' => (bool) $preferences['notifications_active'],
            ];
    }

    public function save(int $userId, string $language, bool $notificationsEnabled): void
    {
        if (!in_array($language, ['fr', 'en'], true)) {
            throw new InvalidArgumentException('Langue non prise en charge.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO preference_utilisateur (id_utilisateur, langue, notifications_active)
             VALUES (:id, :langue, :notifications)
             ON CONFLICT(id_utilisateur) DO UPDATE SET
                langue = excluded.langue,
                notifications_active = excluded.notifications_active,
                date_modification = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            'id' => $userId,
            'langue' => $language,
            'notifications' => $notificationsEnabled ? 1 : 0,
        ]);
    }
}
