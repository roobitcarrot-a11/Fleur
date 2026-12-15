<?php

declare(strict_types=1);

class ProductModel
{
    public function __construct(protected PDO $pdo)
    {
    }

    public function loadActive(): array
    {
        $statement = $this->pdo->query(
            'SELECT p.id_produit AS id, p.nom, LOWER(c.code) AS type, p.prix,
                    p.promo, p.stock, p.image_path, p.description
             FROM produit AS p
             INNER JOIN categorie AS c ON c.id_categorie = p.id_categorie
             WHERE p.actif = 1 AND p.deleted_at IS NULL
             ORDER BY p.id_produit'
        );

        return array_map(fn(array $product) => $this->format($product), $statement->fetchAll());
    }

    public function countLowStock(int $threshold): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM produit
             WHERE actif = 1 AND deleted_at IS NULL AND stock <= :threshold'
        );
        $statement->execute(['threshold' => max(0, $threshold)]);

        return (int) $statement->fetchColumn();
    }

    public function loadDeleted(): array
    {
        $statement = $this->pdo->query(
            'SELECT p.id_produit AS id, p.nom, LOWER(c.code) AS type, p.prix,
                    p.promo, p.stock, p.image_path, p.description, p.deleted_at
             FROM produit AS p
             INNER JOIN categorie AS c ON c.id_categorie = p.id_categorie
             WHERE p.deleted_at IS NOT NULL
             ORDER BY p.deleted_at DESC, p.id_produit DESC'
        );

        return array_map(fn(array $product): array => array_merge(
            $this->format($product),
            ['deleted_at' => (string) $product['deleted_at']]
        ), $statement->fetchAll());
    }

    public function findDeletedById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id_produit AS id, p.nom, LOWER(c.code) AS type, p.prix,
                    p.promo, p.stock, p.image_path, p.description, p.deleted_at
             FROM produit AS p
             INNER JOIN categorie AS c ON c.id_categorie = p.id_categorie
             WHERE p.id_produit = :id AND p.deleted_at IS NOT NULL LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $product = $statement->fetch(PDO::FETCH_ASSOC);

        return $product === false ? null : array_merge(
            $this->format($product),
            ['deleted_at' => (string) $product['deleted_at']]
        );
    }
    public function deactivate(int $productId): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE produit
         SET actif = 0, deleted_at = CURRENT_TIMESTAMP, date_modification = CURRENT_TIMESTAMP
         WHERE id_produit = :id'
        );
        $statement->execute(['id' => $productId]);
    }
    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id_produit AS id, p.nom, LOWER(c.code) AS type, p.prix,
                    p.promo, p.stock, p.image_path, p.description
             FROM produit AS p
             INNER JOIN categorie AS c ON c.id_categorie = p.id_categorie
             WHERE p.id_produit = :id AND p.actif = 1 AND p.deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $product = $statement->fetch();

        return $product === false ? null : $this->format($product);
    }

    public function search(string $search, string $type = '', ?int $lowStockThreshold = null): array
    {
        $conditions = ['p.actif = 1', 'p.deleted_at IS NULL'];
        $parameters = [];
        if ($search !== '') {
            $conditions[] = '(p.nom LIKE :nom OR p.description LIKE :description)';
            $parameters['nom'] = '%' . $search . '%';
            $parameters['description'] = '%' . $search . '%';
        }
        if ($type !== '') {
            $conditions[] = 'LOWER(c.code) = :type';
            $parameters['type'] = strtolower($type);
        }
        if ($lowStockThreshold !== null) {
            $conditions[] = 'p.stock <= :low_stock_threshold';
            $parameters['low_stock_threshold'] = max(0, $lowStockThreshold);
        }

        $statement = $this->pdo->prepare(
            'SELECT p.id_produit AS id, p.nom, LOWER(c.code) AS type, p.prix,
                    p.promo, p.stock, p.image_path, p.description
             FROM produit AS p
             INNER JOIN categorie AS c ON c.id_categorie = p.id_categorie
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY p.id_produit'
        );
        $statement->execute($parameters);

        return array_map(fn(array $product) => $this->format($product), $statement->fetchAll());
    }

    public function create(string $name, string $type, float $price, int $promo, int $stock, ?string $imagePath, string $description, ?int $actorUserId = null): bool
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO produit (id_categorie, nom, prix, promo, stock, image_path, description)
                 VALUES ((SELECT id_categorie FROM categorie WHERE LOWER(code) = :type),
                         :nom, :prix, :promo, :stock, :image_path, :description)'
            );
            $statement->execute([
                'type' => strtolower($type),
                'nom' => $name,
                'prix' => $price,
                'promo' => $promo,
                'stock' => $stock,
                'image_path' => $imagePath,
                'description' => $description === '' ? null : $description,
            ]);
            $this->recordHistory((int) $this->pdo->lastInsertId(), 'CREATION', $actorUserId);
            $this->pdo->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
    public function decrementStock(int $id, int $quantity, ?int $actorUserId = null): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE produit
         SET stock = stock - :quantite, date_modification = CURRENT_TIMESTAMP
         WHERE id_produit = :id
           AND stock >= :quantite_min
           AND actif = 1
           AND deleted_at IS NULL'
        );
        $statement->execute(['quantite' => $quantity, 'quantite_min' => $quantity, 'id' => $id]);
        if ($statement->rowCount() === 0) {
            return false;
        }

        $this->recordHistory($id, 'VENTE', $actorUserId);
        return true;
    }

    public function restoreStock(int $id, int $quantity, ?int $actorUserId = null): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE produit
         SET stock = stock + :quantite, date_modification = CURRENT_TIMESTAMP
         WHERE id_produit = :id'
        );
        $statement->execute(['quantite' => $quantity, 'id' => $id]);
        if ($statement->rowCount() > 0) {
            $this->recordHistory($id, 'RETOUR_STOCK', $actorUserId);
        }
    }
    public function update(int $id, string $name, string $type, float $price, int $promo, int $stock, ?string $imagePath, string $description, ?int $actorUserId = null): bool
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'UPDATE produit
                 SET nom = :nom,
                     id_categorie = (SELECT id_categorie FROM categorie WHERE LOWER(code) = :type),
                     prix = :prix, promo = :promo, stock = :stock,
                     image_path = :image_path, description = :description,
                     date_modification = CURRENT_TIMESTAMP
                 WHERE id_produit = :id AND actif = 1 AND deleted_at IS NULL'
            );
            $statement->execute([
                'id' => $id,
                'nom' => $name,
                'type' => strtolower($type),
                'prix' => $price,
                'promo' => $promo,
                'stock' => $stock,
                'image_path' => $imagePath,
                'description' => $description === '' ? null : $description,
            ]);
            $updated = $statement->rowCount() > 0;
            if ($updated) {
                $this->recordHistory($id, 'MODIFICATION', $actorUserId);
            }
            $this->pdo->commit();
            return $updated;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function delete(int $id, ?int $actorUserId = null): bool
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'UPDATE produit
                 SET actif = 0, deleted_at = CURRENT_TIMESTAMP, date_modification = CURRENT_TIMESTAMP
                 WHERE id_produit = :id AND actif = 1 AND deleted_at IS NULL'
            );
            $statement->execute(['id' => $id]);
            $deleted = $statement->rowCount() > 0;
            if ($deleted) {
                $this->recordHistory($id, 'DESACTIVATION', $actorUserId);
            }
            $this->pdo->commit();
            return $deleted;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function restore(int $id, ?int $actorUserId = null): bool
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'UPDATE produit SET actif = 1, deleted_at = NULL, date_modification = CURRENT_TIMESTAMP
                 WHERE id_produit = :id AND deleted_at IS NOT NULL'
            );
            $statement->execute(['id' => $id]);
            $restored = $statement->rowCount() > 0;
            if ($restored) {
                $this->recordHistory($id, 'REACTIVATION', $actorUserId);
            }
            $this->pdo->commit();
            return $restored;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function deletePermanently(int $id, ?int $actorUserId = null): bool
    {
        $this->pdo->beginTransaction();
        try {
            $exists = $this->pdo->prepare(
                'SELECT 1 FROM produit WHERE id_produit = :id AND deleted_at IS NOT NULL'
            );
            $exists->execute(['id' => $id]);
            if ($exists->fetchColumn() === false) {
                $this->pdo->commit();
                return false;
            }

            // Keep a final audit snapshot; its product FK becomes NULL on DELETE.
            $this->recordHistory($id, 'SUPPRESSION_DEFINITIVE', $actorUserId);
            $statement = $this->pdo->prepare('DELETE FROM produit WHERE id_produit = :id');
            $statement->execute(['id' => $id]);
            $deleted = $statement->rowCount() > 0;
            $this->pdo->commit();
            return $deleted;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function recordHistory(int $productId, string $actionCode, ?int $actorUserId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO historique_produit
                (id_produit, id_action, id_utilisateur, nom, prix, promo, stock)
             SELECT p.id_produit, a.id_action, :utilisateur, p.nom, p.prix, p.promo, p.stock
             FROM produit AS p
             CROSS JOIN action_produit AS a
             WHERE p.id_produit = :produit AND a.code = :action'
        );
        $statement->execute([
            'produit' => $productId,
            'action' => $actionCode,
            'utilisateur' => $actorUserId,
        ]);
    }

    private function format(array $product): array
    {
        $price = (float) $product['prix'];
        $promo = (int) $product['promo'];

        return [
            'id' => (int) $product['id'],
            'nom' => (string) $product['nom'],
            'type' => (string) $product['type'],
            'prix' => $price,
            'promo' => $promo,
            'prix_final' => round($price * (1 - $promo / 100), 2),
            'stock' => (int) $product['stock'],
            'image_path' => $product['image_path'],
            'description' => $product['description'] === null ? '' : (string) $product['description'],
        ];
    }
}
