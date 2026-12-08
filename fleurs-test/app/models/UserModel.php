<?php

declare(strict_types=1);

class UserModel
{
    public function __construct(protected PDO $pdo) {}

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id, u.nom, u.email, u.telephone, u.adresse_livraison,
                    u.mot_de_passe, u.`role`, c.utilisateur_id AS client_id
             FROM utilisateurs AS u
             LEFT JOIN clients AS c ON c.utilisateur_id = u.id
             WHERE u.email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        return $user === false ? null : $this->hydrateUser($user);
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id, u.nom, u.email, u.telephone, u.adresse_livraison,
                    u.mot_de_passe, u.`role`, c.utilisateur_id AS client_id
             FROM utilisateurs AS u
             LEFT JOIN clients AS c ON c.utilisateur_id = u.id
             WHERE u.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $this->hydrateUser($user);
    }

    public function create(string $name, string $email, ?string $phone, ?string $address, string $passwordHash): array
    {
        $this->pdo->beginTransaction();

        $userStatement = $this->pdo->prepare(
            'INSERT INTO utilisateurs (nom, email, telephone, adresse_livraison, mot_de_passe, `role`)
             VALUES (:nom, :email, :telephone, :adresse, :mot_de_passe, \'client\')'
        );
        $userStatement->execute([
            'nom' => $name,
            'email' => $email,
            'telephone' => $phone ?? '',
            'adresse' => $address ?? '',
            'mot_de_passe' => $passwordHash,
        ]);

        $userId = (int) $this->pdo->lastInsertId();

        $clientStatement = $this->pdo->prepare(
            'INSERT INTO clients (utilisateur_id) VALUES (:utilisateur_id)'
        );
        $clientStatement->execute(['utilisateur_id' => $userId]);

        $this->pdo->commit();

        return $this->findById($userId);
    }

    public function updateProfile(int $userId, string $name, string $phone, string $address): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE utilisateurs
             SET nom = :nom, telephone = :telephone, adresse_livraison = :adresse
             WHERE id = :id'
        );
        return $statement->execute([
            'nom' => $name,
            'telephone' => $phone,
            'adresse' => $address,
            'id' => $userId,
        ]);
    }

    public function updatePassword(int $userId, string $newPasswordHash): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE utilisateurs SET mot_de_passe = :mot_de_passe WHERE id = :id'
        );
        return $statement->execute([
            'mot_de_passe' => $newPasswordHash,
            'id' => $userId,
        ]);
    }

    public function getClients($roleFilter = null): array
    {
        $where = $roleFilter !== null ? 'WHERE u.`role` = \'' . $roleFilter . '\'' : '';

        $statement = $this->pdo->prepare(
            'SELECT u.id, u.nom, u.email, u.telephone, u.adresse_livraison, u.date_creation
             FROM utilisateurs AS u
             INNER JOIN clients AS c ON c.utilisateur_id = u.id
             ' . $where . '
             ORDER BY u.nom, u.id'
        );
        $statement->execute();

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findClient($id): ?array
    {
        $validId = filter_var($id, FILTER_VALIDATE_INT);
        if ($validId === false || $validId < 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT u.id, u.nom, u.email, u.telephone, u.adresse_livraison, u.date_creation
             FROM utilisateurs AS u
             INNER JOIN clients AS c ON c.utilisateur_id = u.id
             WHERE u.id = :id AND u.`role` = \'client\'
             LIMIT 1'
        );
        $statement->execute(['id' => $validId]);
        $client = $statement->fetch();

        return $client === false ? null : $client;
    }

    public function countClients($roleFilter = 'client'): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM utilisateurs AS u
             INNER JOIN clients AS c ON c.utilisateur_id = u.id
             WHERE u.`role` = :role'
        );
        $statement->execute(['role' => $roleFilter]);

        return (int) $statement->fetchColumn();
    }

    public function hasOrders($userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM commandes WHERE utilisateur_id = :id'
        );
        $statement->execute(['id' => $userId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function hydrateUser(array $data): array
    {
        return [
            'id' => (int) $data['id'],
            'nom' => (string) $data['nom'],
            'email' => (string) $data['email'],
            'telephone' => (string) $data['telephone'],
            'adresse_livraison' => (string) $data['adresse_livraison'],
            'mot_de_passe' => (string) ($data['mot_de_passe'] ?? ''),
            'role' => (string) $data['role'],
            'client_id' => isset($data['client_id']) && $data['client_id'] !== null ? (int) $data['client_id'] : null,
        ];
    }
}