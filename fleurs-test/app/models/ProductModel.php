<?php

declare(strict_types=1);

class ProductModel
{
    public function __construct(protected PDO $pdo) {}

    public function loadActive(): array
    {
        $statement = $this->pdo->query(
            'SELECT id, nom, `type`, prix, promo, stock, image_path, description
             FROM produits
             WHERE actif = 1
             ORDER BY id'
        );
        $products = $statement->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(fn (array $product) => $this->format($product), $products);
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, nom, `type`, prix, promo, stock, image_path, description
             FROM produits
             WHERE id = :id AND actif = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $product = $statement->fetch();

        return $product === false ? null : $this->format($product);
    }

    public function search(string $search, string $type = ''): array
    {
        $conditions = ['actif = 1'];
        $parameters = [];

        if ($search !== '') {
            $conditions[] = '(nom LIKE :nom OR description LIKE :description)';
            $parameters['nom'] = '%' . $search . '%';
            $parameters['description'] = '%' . $search . '%';
        }

        if ($type !== '') {
            $conditions[] = '\`type\` = :type';
            $parameters['type'] = $type;
        }

        $where = implode(' AND ', $conditions);
        $statement = $this->pdo->prepare(
            'SELECT id, nom, `type`, prix, promo, stock, image_path, description
             FROM produits
             WHERE ' . $where . '
             ORDER BY id'
        );

        foreach ($parameters as $key => $value) {
            $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }

        $statement->execute();
        return array_map(fn (array $product) => $this->format($product), $statement->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function create(string $name, string $type, float $price, int $promo, int $stock, ?string $imagePath, string $description): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO produits (nom, `type`, prix, promo, stock, image_path, description)
             VALUES (:nom, :type, :prix, :promo, :stock, :image_path, :description)'
        );

        return $statement->execute([
            'nom' => $name,
            'type' => $type,
            'prix' => $price,
            'promo' => $promo,
            'stock' => $stock,
            'image_path' => $imagePath ?? null,
            'description' => $description === '' ? null : $description,
        ]);
    }

    public function update(int $id, string $name, string $type, float $price, int $promo, int $stock, ?string $imagePath, string $description): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE produits
             SET nom = :nom, `type` = :type, prix = :prix, promo = :promo,
                 stock = :stock, image_path = :image_path, description = :description
             WHERE id = :id AND actif = 1'
        );

        return $statement->execute([
            'id' => $id,
            'nom' => $name,
            'type' => $type,
            'prix' => $price,
            'promo' => $promo,
            'stock' => $stock,
            'image_path' => $imagePath,
            'description' => $description === '' ? null : $description,
        ]);
    }

    public function delete(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM produits WHERE id = :id');
        return $statement->execute(['id' => $id]);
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