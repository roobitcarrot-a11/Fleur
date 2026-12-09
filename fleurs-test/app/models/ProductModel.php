<?php

declare(strict_types=1);

class ProductModel
{
    public function __construct(protected PDO $pdo) {}

    public function loadActive(): array
    {
        $statement = $this->pdo->query(
            'SELECT p.id_produit AS id, p.nom, LOWER(c.code) AS type, p.prix,
                    p.promo, p.stock, p.image_path, p.description
             FROM produit AS p
             INNER JOIN categorie AS c ON c.id_categorie = p.id_categorie
             WHERE p.actif = 1
             ORDER BY p.id_produit'
        );

        return array_map(fn (array $product) => $this->format($product), $statement->fetchAll());
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id_produit AS id, p.nom, LOWER(c.code) AS type, p.prix,
                    p.promo, p.stock, p.image_path, p.description
             FROM produit AS p
             INNER JOIN categorie AS c ON c.id_categorie = p.id_categorie
             WHERE p.id_produit = :id AND p.actif = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $product = $statement->fetch();

        return $product === false ? null : $this->format($product);
    }

    public function search(string $search, string $type = ''): array
    {
        $conditions = ['p.actif = 1'];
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

        $statement = $this->pdo->prepare(
            'SELECT p.id_produit AS id, p.nom, LOWER(c.code) AS type, p.prix,
                    p.promo, p.stock, p.image_path, p.description
             FROM produit AS p
             INNER JOIN categorie AS c ON c.id_categorie = p.id_categorie
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY p.id_produit'
        );
        $statement->execute($parameters);

        return array_map(fn (array $product) => $this->format($product), $statement->fetchAll());
    }

    public function create(string $name, string $type, float $price, int $promo, int $stock, ?string $imagePath, string $description): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO produit (id_categorie, nom, prix, promo, stock, image_path, description)
             VALUES ((SELECT id_categorie FROM categorie WHERE LOWER(code) = :type),
                     :nom, :prix, :promo, :stock, :image_path, :description)'
        );

        return $statement->execute([
            'type' => strtolower($type), 'nom' => $name, 'prix' => $price, 'promo' => $promo,
            'stock' => $stock, 'image_path' => $imagePath,
            'description' => $description === '' ? null : $description,
        ]);
    }

    public function update(int $id, string $name, string $type, float $price, int $promo, int $stock, ?string $imagePath, string $description): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE produit
             SET nom = :nom,
                 id_categorie = (SELECT id_categorie FROM categorie WHERE LOWER(code) = :type),
                 prix = :prix, promo = :promo, stock = :stock,
                 image_path = :image_path, description = :description
             WHERE id_produit = :id AND actif = 1'
        );

        return $statement->execute([
            'id' => $id, 'nom' => $name, 'type' => strtolower($type), 'prix' => $price,
            'promo' => $promo, 'stock' => $stock, 'image_path' => $imagePath,
            'description' => $description === '' ? null : $description,
        ]);
    }

    public function delete(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM produit WHERE id_produit = :id');
        return $statement->execute(['id' => $id]);
    }

    private function format(array $product): array
    {
        $price = (float) $product['prix'];
        $promo = (int) $product['promo'];

        return [
            'id' => (int) $product['id'], 'nom' => (string) $product['nom'],
            'type' => (string) $product['type'], 'prix' => $price, 'promo' => $promo,
            'prix_final' => round($price * (1 - $promo / 100), 2),
            'stock' => (int) $product['stock'], 'image_path' => $product['image_path'],
            'description' => $product['description'] === null ? '' : (string) $product['description'],
        ];
    }
}
