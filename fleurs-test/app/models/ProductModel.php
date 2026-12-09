<?php

declare(strict_types=1);

final class ProductModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function loadActive(): array
    {
        return $this->search('');
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.nom, c.code AS type, p.prix, p.promo, p.stock,
                    p.image_path, p.description
             FROM produits AS p
             INNER JOIN categories AS c ON c.id = p.categorie_id
             WHERE p.id = :id AND p.actif = 1 AND p.deleted_at IS NULL
                   AND c.deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $product = $statement->fetch();

        return $product === false ? null : $this->format($product);
    }

    public function search(
        string $search,
        string $type = '',
        string $sort = 'nom',
        string $direction = 'asc'
    ): array {
        $sortColumns = [
            'nom' => 'p.nom',
            'prix' => 'p.prix',
            'promo' => 'p.promo',
            'stock' => 'p.stock',
        ];
        $sortColumn = $sortColumns[$sort] ?? $sortColumns['nom'];
        $sortDirection = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';
        $conditions = ['p.actif = 1', 'p.deleted_at IS NULL', 'c.deleted_at IS NULL'];
        $parameters = [];

        if ($search !== '') {
            $conditions[] = '(p.nom LIKE :nom OR p.description LIKE :description)';
            $parameters['nom'] = '%' . $search . '%';
            $parameters['description'] = '%' . $search . '%';
        }
        if ($type !== '') {
            $conditions[] = 'c.code = :type';
            $parameters['type'] = $type;
        }

        $statement = $this->pdo->prepare(
            'SELECT p.id, p.nom, c.code AS type, p.prix, p.promo, p.stock,
                    p.image_path, p.description
             FROM produits AS p
             INNER JOIN categories AS c ON c.id = p.categorie_id
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY ' . $sortColumn . ' ' . $sortDirection . ', p.id DESC'
        );
        $statement->execute($parameters);

        return array_map(
            fn (array $product): array => $this->format($product),
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    public function create(
        string $name,
        string $type,
        float $price,
        int $promo,
        int $stock,
        ?string $imagePath,
        string $description
    ): bool {
        $categoryId = $this->categoryId($type);
        $statement = $this->pdo->prepare(
            'INSERT INTO produits
                (categorie_id, nom, prix, promo, stock, image_path, description)
             VALUES
                (:categorie_id, :nom, :prix, :promo, :stock, :image_path, :description)'
        );

        return $statement->execute([
            'categorie_id' => $categoryId,
            'nom' => $name,
            'prix' => $price,
            'promo' => $promo,
            'stock' => $stock,
            'image_path' => $imagePath,
            'description' => $description === '' ? null : $description,
        ]);
    }

    public function update(
        int $id,
        string $name,
        string $type,
        float $price,
        int $promo,
        int $stock,
        ?string $imagePath,
        string $description
    ): bool {
        $statement = $this->pdo->prepare(
            'UPDATE produits
             SET categorie_id = :categorie_id, nom = :nom, prix = :prix,
                 promo = :promo, stock = :stock, image_path = :image_path,
                 description = :description, date_modification = CURRENT_TIMESTAMP
             WHERE id = :id AND actif = 1 AND deleted_at IS NULL'
        );

        return $statement->execute([
            'id' => $id,
            'categorie_id' => $this->categoryId($type),
            'nom' => $name,
            'prix' => $price,
            'promo' => $promo,
            'stock' => $stock,
            'image_path' => $imagePath,
            'description' => $description === '' ? null : $description,
        ]);
    }

    public function delete(int $id): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE produits
             SET actif = 0, deleted_at = CURRENT_TIMESTAMP,
                 date_modification = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );

        return $statement->execute(['id' => $id]);
    }

    private function categoryId(string $code): int
    {
        $statement = $this->pdo->prepare(
            'SELECT id FROM categories WHERE code = :code AND deleted_at IS NULL LIMIT 1'
        );
        $statement->execute(['code' => $code]);
        $id = $statement->fetchColumn();
        if ($id === false) {
            throw new InvalidArgumentException('La catégorie du produit est inconnue.');
        }

        return (int) $id;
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
