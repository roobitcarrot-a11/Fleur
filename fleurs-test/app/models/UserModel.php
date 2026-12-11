<?php

declare(strict_types=1);

final class UserModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id_utilisateur AS id, u.nom, u.email, u.telephone,
                    u.adresse_livraison, u.mot_de_passe, LOWER(r.code) AS role,
                    c.id_client AS client_id
             FROM utilisateur AS u
             INNER JOIN role AS r ON r.id_role = u.id_role
             LEFT JOIN client AS c ON c.id_utilisateur = u.id_utilisateur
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
            'SELECT id, nom, email, telephone, adresse_livraison,
                    mot_de_passe, role
             FROM utilisateurs
             WHERE id = :id AND deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $this->hydrateUser($user);
    }

    public function create(
        string $name,
        string $email,
        ?string $phone,
        ?string $address,
        string $passwordHash
    ): array {
        $statement = $this->pdo->prepare(
            'INSERT INTO utilisateurs
                (nom, email, telephone, adresse_livraison, mot_de_passe, role)
             VALUES
                (:nom, :email, :telephone, :adresse, :mot_de_passe, \'client\')'
        );
        $statement->execute([
            'nom' => $name,
            'email' => $email,
            'telephone' => $phone ?? '',
            'adresse' => $address ?? '',
            'mot_de_passe' => $passwordHash,
        ]);

        $user = $this->findById((int) $this->pdo->lastInsertId());
        if ($user === null) {
            throw new RuntimeException('Le compte créé est introuvable.');
        }

        return $user;
    }

    public function updateProfile(int $userId, string $name, string $email, string $phone, string $address): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE utilisateurs
             SET nom = :nom, email = :email, telephone = :telephone,
                 adresse_livraison = :adresse, date_modification = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );

        return $statement->execute([
            'nom' => $name,
            'email' => $email,
            'telephone' => $phone,
            'adresse' => $address,
            'id' => $userId,
        ]);
    }

    public function updatePassword(int $userId, string $newPasswordHash): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE utilisateurs
             SET mot_de_passe = :mot_de_passe, date_modification = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );

        return $statement->execute([
            'mot_de_passe' => $newPasswordHash,
            'id' => $userId,
        ]);
    }

    public function getClients(?string $roleFilter = 'client'): array
    {
        $where = $roleFilter === null
            ? ''
            : ($roleFilter === 'client' ? ' AND role IN (\'client\', \'utilisateur\')' : ' AND role = :role');
        $statement = $this->pdo->prepare(
            'SELECT id, nom, email, telephone, adresse_livraison, date_creation
             FROM utilisateurs
             WHERE deleted_at IS NULL' . $where . '
             ORDER BY nom, id'
        );
        if ($roleFilter !== null && $roleFilter !== 'client') {
            $statement->bindValue(':role', $roleFilter, PDO::PARAM_STR);
        }
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findClient(string|int $id): ?array
    {
        $validId = filter_var($id, FILTER_VALIDATE_INT);
        if ($validId === false || $validId < 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT id, nom, email, telephone, adresse_livraison, date_creation
             FROM utilisateurs
             WHERE id = :id AND role IN (\'client\', \'utilisateur\') AND deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $validId]);
        $client = $statement->fetch();

        return $client === false ? null : $client;
    }

    public function countClients(?string $roleFilter = 'client'): int
    {
        $where = $roleFilter === null
            ? ''
            : ($roleFilter === 'client' ? ' AND role IN (\'client\', \'utilisateur\')' : ' AND role = :role');
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM utilisateurs WHERE deleted_at IS NULL' . $where
        );
        if ($roleFilter !== null && $roleFilter !== 'client') {
            $statement->bindValue(':role', $roleFilter, PDO::PARAM_STR);
        }
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    public function hasOrders(int $userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM commandes
             WHERE utilisateur_id = :id AND deleted_at IS NULL'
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
            'mot_de_passe' => (string) $data['mot_de_passe'],
            'role' => strtolower((string) $data['role']),
            'client_id' => isset($data['client_id']) ? (int) $data['client_id'] : null,
        ];
    }
}
