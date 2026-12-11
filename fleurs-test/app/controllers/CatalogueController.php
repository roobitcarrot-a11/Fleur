<?php

declare(strict_types=1);

final class CatalogueController extends BaseController
{
    public function __construct(array $config, PDO $pdo)
    {
        parent::__construct($config, $pdo);
        $this->productModel = new ProductModel($pdo);
    }

    private ProductModel $productModel;

    public function index(): void
    {
        $search = $this->queryString('q');
        $requestedType = $this->queryString('type');
        $type = in_array($requestedType, ['bouquet', 'fleur'], true) ? $requestedType : '';

        $products = array_values(array_filter(
            $this->productModel->loadActive(),
            static function (array $product) use ($search, $type): bool {
                $matchesSearch = $search === '' || stripos($product['nom'], $search) !== false;
                $matchesType = $type === '' || $product['type'] === $type;

                return $matchesSearch && $matchesType;
            }
        ));

        $this->renderPage('catalogue', t('nav.catalogue'), [
            'produits' => $products,
            'search' => $search,
            'type' => $type,
        ]);
    }

    public function show(string $id): void
    {
        $productId = filter_var($id, FILTER_VALIDATE_INT);
        $product = $productId === false ? null : $this->productModel->findById((int) $productId);

        if ($product === null) {
            Flight::response()->status(404);
        }

        $this->renderPage('produit_detail', $product === null ? 'Produit introuvable' : $product['nom'], [
            'produit' => $product,
            'oldInput' => $this->consumeOldInput(),
        ]);
    }
}
