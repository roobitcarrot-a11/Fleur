<?php

declare(strict_types=1);

final class CatalogueController extends BaseController
{
    public function index(): void
    {
        $search = $this->queryString('q');
        $requestedType = $this->queryString('type');
        $type = in_array($requestedType, ['bouquet', 'fleur'], true) ? $requestedType : '';

        $products = array_values(array_filter(
            $this->loadProducts(),
            static function (array $product) use ($search, $type): bool {
                $matchesSearch = $search === '' || stripos($product['nom'], $search) !== false;
                $matchesType = $type === '' || $product['type'] === $type;

                return $matchesSearch && $matchesType;
            }
        ));

        $this->renderPage('catalogue', 'Catalogue', [
            'produits' => $products,
            'search' => $search,
            'type' => $type,
        ]);
    }

    public function show(string $id): void
    {
        $productId = filter_var($id, FILTER_VALIDATE_INT);
        $product = $productId === false ? null : $this->findProduct((int) $productId);

        if ($product === null) {
            Flight::response()->status(404);
        }

        $this->renderPage('produit_detail', $product === null ? 'Produit introuvable' : $product['nom'], [
            'produit' => $product,
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    /**
     * @return list<array{id: int, nom: string, type: string, prix: float, promo: int, prix_final: float}>
     */
    private function loadProducts(): array
    {
        $statement = $this->pdo->query(
            'SELECT id, nom, `type`, prix, promo, stock, image_path, description
             FROM produits
             WHERE actif = 1
             ORDER BY id'
        );

        return array_map(
            fn (array $product): array => $this->formatProduct($product),
            $statement->fetchAll()
        );
    }

    /**
     * @return array{id: int, nom: string, type: string, prix: float, promo: int, prix_final: float}|null
     */
    private function findProduct(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, nom, `type`, prix, promo, stock, image_path, description
             FROM produits
             WHERE id = :id AND actif = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $product = $statement->fetch();

        return $product === false ? null : $this->formatProduct($product);
    }

    /**
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    private function formatProduct(array $product): array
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
            'image_path' => $this->productImagePath($product['image_path']),
            'description' => $product['description'] === null ? '' : (string) $product['description'],
        ];
    }

    private function queryString(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}
