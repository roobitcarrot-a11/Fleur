<?php

declare(strict_types=1);

class UserModel
{
    public function __construct(protected PDO $pdo) {}

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id_utilisateur AS id, u.nom, u.email, u.telephone,
                    u.adresse_livraison, u.mot_de_passe, u.email_verified_at, LOWER(r.code) AS role,
                    c.id_client AS client_id
             FROM utilisateur AS u
             INNER JOIN role AS r ON r.id_role = u.id_role
             LEFT JOIN client AS c ON c.id_utilisateur = u.id_utilisateur
             WHERE LOWER(u.email) = LOWER(:email)
             LIMIT 1'
        );
        $statement->execute(['email' => trim($email)]);
        $user = $statement->fetch();

        return $user === false ? null : $this->hydrateUser($user);
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id_utilisateur AS id, u.nom, u.email, u.telephone,
                    u.adresse_livraison, u.mot_de_passe, u.email_verified_at, LOWER(r.code) AS role,
                    c.id_client AS client_id
             FROM utilisateur AS u
             INNER JOIN role AS r ON r.id_role = u.id_role
             LEFT JOIN client AS c ON c.id_utilisateur = u.id_utilisateur
             WHERE u.id_utilisateur = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $this->hydrateUser($user);
    }

    public function create(string $name, string $email, ?string $phone, ?string $address, string $passwordHash): array
    {
        $this->pdo->beginTransaction();

        try {
            $userStatement = $this->pdo->prepare(
                'INSERT INTO utilisateur
                    (id_role, nom, email, telephone, adresse_livraison, mot_de_passe)
                 VALUES (
                    (SELECT id_role FROM role WHERE code = \'CLIENT\'),
                    :nom, :email, :telephone, :adresse, :mot_de_passe
                 )'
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
                'INSERT INTO client (id_utilisateur) VALUES (:id_utilisateur)'
            );
            $clientStatement->execute(['id_utilisateur' => $userId]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return $this->findById($userId) ?? throw new RuntimeException('Le compte créé est introuvable.');
    }

    public function updateProfile(int $userId, string $name, string $phone, string $address): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE utilisateur
             SET nom = :nom, telephone = :telephone, adresse_livraison = :adresse
             WHERE id_utilisateur = :id'
        );

        return $statement->execute([
            'nom' => $name,
            'telephone' => $phone,
            'adresse' => $address,
            'id' => $userId,
        ]);
    }

    public function updateClient(int $userId, string $name, string $email, string $phone, string $address, ?string $passwordHash = null): bool
    {
        $sql = 'UPDATE utilisateur
                SET nom = :nom, email = :email, telephone = :telephone,
                    adresse_livraison = :adresse';
        $parameters = [
            'nom' => $name, 'email' => $email, 'telephone' => $phone,
            'adresse' => $address, 'id' => $userId,
        ];
        if ($passwordHash !== null) {
            $sql .= ', mot_de_passe = :mot_de_passe';
            $parameters['mot_de_passe'] = $passwordHash;
        }
        $sql .= ' WHERE id_utilisateur = :id
                  AND id_role = (SELECT id_role FROM role WHERE code = \'CLIENT\')
                  AND EXISTS (SELECT 1 FROM client WHERE id_utilisateur = :id)';
        return $this->pdo->prepare($sql)->execute($parameters);
    }

    public function deleteClient(int $userId): bool
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM utilisateur
             WHERE id_utilisateur = :id
               AND id_role = (SELECT id_role FROM role WHERE code = \'CLIENT\')
               AND EXISTS (SELECT 1 FROM client WHERE id_utilisateur = :id)'
        );
        return $statement->execute(['id' => $userId]);
    }

    public function updatePassword(int $userId, string $newPasswordHash): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE utilisateur SET mot_de_passe = :mot_de_passe WHERE id_utilisateur = :id'
        );

        return $statement->execute(['mot_de_passe' => $newPasswordHash, 'id' => $userId]);
    }

    public function getClients($roleFilter = null): array
    {
        $sql = 'SELECT u.id_utilisateur AS id, u.nom, u.email, u.telephone,
                       u.adresse_livraison, u.date_creation
                FROM utilisateur AS u
                INNER JOIN client AS c ON c.id_utilisateur = u.id_utilisateur';
        $parameters = [];
        if ($roleFilter !== null) {
            $sql .= ' INNER JOIN role AS r ON r.id_role = u.id_role WHERE LOWER(r.code) = :role';
            $parameters['role'] = strtolower((string) $roleFilter);
        }
        $sql .= ' ORDER BY u.nom, u.id_utilisateur';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findClient($id): ?array
    {
        $validId = filter_var($id, FILTER_VALIDATE_INT);
        if ($validId === false || $validId < 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT u.id_utilisateur AS id, u.nom, u.email, u.telephone,
                    u.adresse_livraison, u.date_creation
             FROM utilisateur AS u
             INNER JOIN client AS c ON c.id_utilisateur = u.id_utilisateur
             INNER JOIN role AS r ON r.id_role = u.id_role
             WHERE u.id_utilisateur = :id AND r.code = \'CLIENT\'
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
             FROM utilisateur AS u
             INNER JOIN client AS c ON c.id_utilisateur = u.id_utilisateur
             INNER JOIN role AS r ON r.id_role = u.id_role
             WHERE LOWER(r.code) = :role'
        );
        $statement->execute(['role' => strtolower((string) $roleFilter)]);

        return (int) $statement->fetchColumn();
    }

    public function hasOrders($userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM commande AS co
             INNER JOIN client AS c ON c.id_client = co.id_client
             WHERE c.id_utilisateur = :id'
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
            'email_verified_at' => $data['email_verified_at'] ?? null,
            'role' => strtolower((string) $data['role']),
            'client_id' => isset($data['client_id']) && $data['client_id'] !== null ? (int) $data['client_id'] : null,
        ];
    }
}
