<?php

declare(strict_types=1);

final class AdminController extends BaseController
{
    private const ORDER_PAGE_SIZE = 15;
    private const PRODUCT_PAGE_SIZE = 12;

    private const STATUSES = [
        'en attente' => 'En attente que le livreur reçoive la commande',
        'en cours' => 'Le livreur est en route',
        'livré' => 'Le livreur a reçu le paiement et livré au client',
        'annulé' => 'Le client n’a pas pris la commande',
    ];

    private const COURIERS = ['Marouane', 'Tsiry', 'Rivelio'];

    public function __construct(array $config, PDO $pdo)
    {
        parent::__construct($config, $pdo);
        $this->userModel = new UserModel($pdo);
        $this->productModel = new ProductModel($pdo);
        $this->orderModel = new OrderModel($pdo);
    }

    private UserModel $userModel;
    private ProductModel $productModel;
    private OrderModel $orderModel;

    public function dashboard(): void
    {
        if (!$this->requireManager('/admin')) {
            return;
        }

        $period = strtolower($this->queryString('periode'));
        if (!in_array($period, ['jour', 'semaine', 'mois', 'tout'], true)) {
            $period = 'tout';
        }

        $today = date('Y-m-d');
        $weekAgo = date('Y-m-d', strtotime('-7 days'));
        $monthStart = date('Y-m-01');

        $allOrders = $this->orderModel->listAll();
        $statusCounts = array_fill_keys(array_keys(self::STATUSES), 0);
        $totalAmount = 0.0;
        $filteredCount = 0;
        $todayOrdersCount = 0;

        foreach ($allOrders as $order) {
            $status = $order['statut'] ?? '';
            $orderDate = substr((string) ($order['created_at'] ?? ''), 0, 10);

            if ($orderDate === $today) {
                $todayOrdersCount++;
            }

            $inPeriod = match ($period) {
                'jour' => $orderDate === $today,
                'semaine' => $orderDate !== '' && $orderDate >= $weekAgo,
                'mois' => $orderDate !== '' && $orderDate >= $monthStart,
                default => true,
            };

            if (!$inPeriod) {
                continue;
            }

            $filteredCount++;
            if (isset($statusCounts[$status])) {
                $statusCounts[$status]++;
            }
            if ($status !== 'annulé') {
                $totalAmount += (float) ($order['total'] ?? 0);
            }
        }

        $this->renderPage('admin_dashboard', 'Tableau de bord', [
            'periode' => $period,
            'commandesJour' => $todayOrdersCount,
            'nombreCommandes' => $filteredCount,
            'repartitionStatuts' => $statusCounts,
            'montantTotal' => round($totalAmount, 2),
            'nombreProduits' => (int) $this->pdo->query(
                'SELECT COUNT(*) FROM produits WHERE actif = 1 AND deleted_at IS NULL'
            )->fetchColumn(),
            'canManageAccess' => ($_SESSION['client']['role'] ?? '') === 'admin',
        ]);
    }

    public function orders(): void
    {
        if (!$this->requireOrderStaff('/admin/commandes')) {
            return;
        }

        $selectedStatus = $this->queryString('statut');
        if ($selectedStatus !== '' && !array_key_exists($selectedStatus, self::STATUSES)) {
            $selectedStatus = '';
        }
        $search = $this->queryString('q');
        $sort = $this->queryString('tri');
        if (!in_array($sort, ['date', 'client', 'montant', 'statut'], true)) {
            $sort = 'date';
        }
        $direction = strtolower($this->queryString('sens')) === 'asc' ? 'asc' : 'desc';
        $filteredOrders = $this->orderModel->listAll(
            null,
            $selectedStatus === '' ? null : $selectedStatus,
            $search === '' ? null : $search,
            $sort,
            $direction
        );
        $totalOrders = count($filteredOrders);
        $totalPages = max(1, (int) ceil($totalOrders / self::ORDER_PAGE_SIZE));
        $page = max(1, (int) ($this->queryString('page') ?: 1));
        $page = min($page, $totalPages);
        $filteredOrders = array_slice(
            $filteredOrders,
            ($page - 1) * self::ORDER_PAGE_SIZE,
            self::ORDER_PAGE_SIZE
        );

        $this->renderPage('admin_commandes', 'Commandes', [
            'commandes' => $filteredOrders,
            'statuts' => self::STATUSES,
            'selectedStatus' => $selectedStatus,
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalOrders' => $totalOrders,
            'canManageOrders' => in_array($_SESSION['client']['role'] ?? '', ['gestionnaire', 'admin'], true),
        ]);
    }

    public function products(): void
    {
        if (!$this->requireManager('/admin/produits')) {
            return;
        }

        $search = $this->queryString('q');
        $type = $this->queryString('type');
        if (!in_array($type, ['bouquet', 'fleur'], true)) {
            $type = '';
        }
        $sort = $this->queryString('tri');
        $sortColumns = [
            'nom' => 'nom',
            'prix' => 'prix',
            'promo' => 'promo',
            'stock' => 'stock',
        ];
        if (!isset($sortColumns[$sort])) {
            $sort = 'nom';
        }
        $direction = strtolower($this->queryString('sens')) === 'desc' ? 'desc' : 'asc';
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
        $where = implode(' AND ', $conditions);
        $countStatement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM produits AS p
             INNER JOIN categories AS c ON c.id = p.categorie_id
             WHERE ' . $where
        );
        $countStatement->execute($parameters);
        $totalProducts = (int) $countStatement->fetchColumn();
        $totalPages = max(1, (int) ceil($totalProducts / self::PRODUCT_PAGE_SIZE));
        $page = max(1, (int) ($this->queryString('page') ?: 1));
        $page = min($page, $totalPages);
        $productStatement = $this->pdo->prepare(
            'SELECT p.id, p.nom, c.code AS type, p.prix, p.promo, p.stock,
                    p.image_path, p.description
             FROM produits AS p
             INNER JOIN categories AS c ON c.id = p.categorie_id
             WHERE ' . $where . '
             ORDER BY p.' . $sortColumns[$sort] . ' ' . strtoupper($direction) . ', p.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $productStatement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $productStatement->bindValue(':limit', self::PRODUCT_PAGE_SIZE, PDO::PARAM_INT);
        $productStatement->bindValue(':offset', ($page - 1) * self::PRODUCT_PAGE_SIZE, PDO::PARAM_INT);
        $productStatement->execute();
        $products = [];
        foreach ($productStatement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $products[] = [
                'id' => (int) $row['id'],
                'nom' => (string) $row['nom'],
                'type' => (string) $row['type'],
                'prix' => (float) $row['prix'],
                'promo' => (int) $row['promo'],
                'stock' => (int) $row['stock'],
                'prix_final' => round((float) $row['prix'] * (1 - (int) $row['promo'] / 100), 2),
                'image_path' => $this->productImagePath($row['image_path']),
                'description' => $row['description'] === null ? '' : (string) $row['description'],
            ];
        }
        $isAdmin = ($_SESSION['client']['role'] ?? '') === 'admin';
        $archivedProducts = [];
        if ($isAdmin) {
            $archivedProducts = $this->pdo->query(
                'SELECT id, nom FROM produits WHERE deleted_at IS NOT NULL ORDER BY nom, id'
            )->fetchAll(PDO::FETCH_ASSOC);
        }

        $this->renderPage('admin_produits', 'Produits et promotions', [
            'produits' => $products,
            'search' => $search,
            'selectedType' => $type,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalProducts' => $totalProducts,
            'oldInput' => $this->consumeOldInput(),
            'isAdmin' => $isAdmin,
            'archivedProducts' => $archivedProducts,
        ]);
    }

    public function orderDetail(string $id): void
    {
        if (!$this->requireOrderStaff('/admin/commandes/' . rawurlencode($id))) {
            return;
        }

        $order = $this->orderModel->findByReference($id);
        if ($order === null) {
            Flight::response()->status(404);
        }

        $this->renderPage('admin_commande', $order === null ? 'Commande introuvable' : 'Commande ' . $id, [
            'commande' => $order,
            'statuts' => self::STATUSES,
            'livreurs' => self::COURIERS,
            'oldInput' => $this->consumeOldInput(),
            'canManageOrders' => in_array($_SESSION['client']['role'] ?? '', ['gestionnaire', 'admin'], true),
        ]);
    }

    public function orderCreateForm(): void
    {
        if (!$this->requireOrderStaff('/admin/commandes/nouveau')) {
            return;
        }

        $clients = $this->userModel->getClients('client');

        $this->renderPage('admin_commande_form', 'Saisir une commande', [
            'clients' => $clients,
            'produits' => $this->productModel->loadActive(),
            'canManageClients' => in_array(
                $_SESSION['client']['role'] ?? '',
                ['gestionnaire', 'admin'],
                true
            ),
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function createOrder(): void
    {
        if (!$this->requireOrderStaff('/admin/commandes/nouveau')) {
            return;
        }
        if (!$this->requireCsrf('/admin/commandes/nouveau')) {
            return;
        }

        $clientId = $this->postPositiveInteger('client_id');
        $productId = $this->postPositiveInteger('produit_id');
        $quantity = $this->postPositiveInteger('quantite');
        $paymentMethod = $this->postString('mode_paiement');
        $paymentReference = $this->postString('reference_paiement');
        $oldInput = [
            'client_id' => (string) ($clientId ?? ''),
            'produit_id' => (string) ($productId ?? ''),
            'quantite' => $this->postString('quantite'),
            'mode_paiement' => $paymentMethod,
            'reference_paiement' => $paymentReference,
        ];

        if (
            $clientId === null
            || $productId === null
            || $quantity === null
            || $quantity > 99
            || !in_array($paymentMethod, ['mobile_money', 'cash'], true)
            || strlen($paymentReference) > 100
        ) {
            $fieldErrors = [];
            if ($clientId === null) {
                $fieldErrors['client_id'] = 'Sélectionnez un client.';
            }
            if ($productId === null) {
                $fieldErrors['produit_id'] = 'Sélectionnez un produit.';
            }
            if ($quantity === null || $quantity > 99) {
                $fieldErrors['quantite'] = 'La quantité doit être comprise entre 1 et 99.';
            }
            if (!in_array($paymentMethod, ['mobile_money', 'cash'], true)) {
                $fieldErrors['mode_paiement'] = 'Choisissez un mode de paiement.';
            }
            if (strlen($paymentReference) > 100) {
                $fieldErrors['reference_paiement'] = 'La référence ne peut pas dépasser 100 caractères.';
            }
            $this->finishAction(
                'error',
                'Vérifiez les champs signalés.',
                '/admin/commandes/nouveau',
                $oldInput,
                $fieldErrors
            );
            return;
        }

        // Verify client exists and is a client
        $customer = $this->userModel->findById($clientId);
        if (
            $customer === null
            || !in_array($customer['role'] ?? '', ['client', 'utilisateur'], true)
            || $customer['client_id'] === null
        ) {
            $this->finishAction(
                'error',
                'Le client ou le produit sélectionné n’est plus disponible.',
                '/admin/commandes/nouveau',
                $oldInput
            );
            return;
        }

        // Verify product exists and has enough stock
        $product = $this->productModel->findById($productId);
        if ($product === null) {
            $this->finishAction(
                'error',
                'Le client ou le produit sélectionné n’est plus disponible.',
                '/admin/commandes/nouveau',
                $oldInput
            );
            return;
        }
        if ((int) $product['stock'] < $quantity) {
            $this->finishAction(
                'error',
                'Le stock disponible est insuffisant pour cette quantité.',
                '/admin/commandes/nouveau',
                $oldInput,
                ['quantite' => 'La quantité dépasse le stock disponible.']
            );
            return;
        }

        try {
            $reference = $this->orderModel->create(
                (int) $customer['id'],
                $paymentMethod,
                $paymentReference === '' ? null : $paymentReference,
                [
                    [
                        'produit_id' => (int) $product['id'],
                        'quantite' => $quantity,
                    ]
                ]
            );
        } catch (DomainException $exception) {
            $this->finishAction(
                'error',
                $exception->getMessage(),
                '/admin/commandes/nouveau',
                $oldInput,
                ['quantite' => $exception->getMessage()]
            );
            return;
        }

        $this->finishAction(
            'success',
            'La commande ' . $reference . ' a été saisie.',
            '/admin/commandes',
            [],
            true
        );
    }

    public function addProduct(): void
    {
        if (!$this->requireManager('/admin/produits')) {
            return;
        }
        if (!$this->requireCsrf('/admin')) {
            return;
        }

        $values = $this->validateProductInput('add');
        if ($values === null) {
            return;
        }

        try {
            $imagePath = $this->storeProductImage();
        } catch (\InvalidArgumentException $exception) {
            $this->finishAction(
                'error',
                $exception->getMessage(),
                '/admin/produits',
                $this->productOldInput('add'),
                ['image' => $exception->getMessage()]
            );
            return;
        }

        try {
            $this->productModel->create(
                $values['nom'],
                $values['type'],
                $values['prix'],
                $values['promo'],
                $values['stock'],
                $imagePath,
                $values['description']
            );
        } catch (\PDOException $exception) {
            if ($imagePath !== null) {
                $this->deleteProductImage($imagePath);
            }
            throw $exception;
        }

        $this->finishAction('success', 'Le produit « ' . $values['nom'] . ' » a été ajouté au catalogue.', '/admin/produits');
    }

    public function updateProduct(): void
    {
        if (!$this->requireManager('/admin/produits')) {
            return;
        }
        if (!$this->requireCsrf('/admin')) {
            return;
        }

        $productId = $this->postPositiveInteger('produit_id');
        if ($productId === null) {
            $this->finishAction('error', 'Identifiant de produit invalide.', '/admin/produits', $this->productOldInput('edit'));
            return;
        }

        $values = $this->validateProductInput('edit', $productId);
        if ($values === null) {
            return;
        }

        $existingStatement = $this->pdo->prepare(
            'SELECT image_path FROM produits
             WHERE id = :id AND actif = 1 AND deleted_at IS NULL LIMIT 1'
        );
        $existingStatement->execute(['id' => $productId]);
        $existingProduct = $existingStatement->fetch();
        if ($existingProduct === false) {
            $this->finishAction('error', 'Ce produit n’existe plus dans le catalogue.', '/admin/produits');
            return;
        }

        $updateStatement = $this->pdo->prepare(
            'UPDATE produits
             SET categorie_id = (SELECT id FROM categories WHERE code = :type AND deleted_at IS NULL),
                 nom = :nom, prix = :prix, promo = :promo,
                 stock = :stock, description = :description,
                 image_path = COALESCE(:image_path, image_path),
                 date_modification = CURRENT_TIMESTAMP
             WHERE id = :id AND actif = 1 AND deleted_at IS NULL'
        );
        try {
            $newImagePath = $this->storeProductImage();
        } catch (\InvalidArgumentException $exception) {
            $this->finishAction(
                'error',
                $exception->getMessage(),
                '/admin/produits',
                $this->productOldInput('edit'),
                ['image' => $exception->getMessage()]
            );
            return;
        }

        try {
            $updateStatement->execute([
                'nom' => $values['nom'],
                'type' => $values['type'],
                'prix' => $values['prix'],
                'promo' => $values['promo'],
                'stock' => $values['stock'],
                'description' => $values['description'] === '' ? null : $values['description'],
                'image_path' => $newImagePath,
                'id' => $productId,
            ]);
        } catch (\PDOException $exception) {
            if ($newImagePath !== null) {
                $this->deleteProductImage($newImagePath);
            }
            throw $exception;
        }

        if ($newImagePath !== null && $existingProduct['image_path'] !== null) {
            $this->deleteProductImage((string) $existingProduct['image_path']);
        }

        $this->finishAction('success', 'Le produit, son prix et sa promotion ont été mis à jour.', '/admin/produits');
    }

    public function deleteProduct(): void
    {
        if (!$this->requireManager('/admin/produits')) {
            return;
        }
        if (!$this->requireCsrf('/admin')) {
            return;
        }

        $productId = $this->postPositiveInteger('produit_id');
        if ($productId === null || $this->postString('confirmer') !== 'oui') {
            $this->finishAction('error', 'Sélectionnez un produit et confirmez sa suppression.', '/admin/produits');
            return;
        }

        $imageStatement = $this->pdo->prepare(
            'SELECT image_path FROM produits WHERE id = :id AND deleted_at IS NULL LIMIT 1'
        );
        $imageStatement->execute(['id' => $productId]);
        $product = $imageStatement->fetch();

        if ($product === false) {
            $this->finishAction('error', 'Ce produit n’existe plus dans le catalogue.', '/admin/produits');
            return;
        }

        $this->productModel->delete($productId);

        $this->finishAction('success', 'Le produit a été archivé et retiré du catalogue.', '/admin/produits');
    }

    public function hardDeleteProduct(): void
    {
        if (!$this->requireAdmin('/admin/produits')) {
            return;
        }
        if (!$this->requireCsrf('/admin/produits')) {
            return;
        }

        $productId = $this->postPositiveInteger('produit_id');
        if ($productId === null || $this->postString('confirmer') !== 'oui') {
            $this->finishAction('error', 'Sélectionnez un produit archivé et confirmez sa suppression définitive.', '/admin/produits');
            return;
        }
        $productStatement = $this->pdo->prepare(
            'SELECT image_path FROM produits WHERE id = :id AND deleted_at IS NOT NULL LIMIT 1'
        );
        $productStatement->execute(['id' => $productId]);
        $product = $productStatement->fetch();
        if ($product === false) {
            $this->finishAction('error', 'Seul un produit déjà archivé peut être supprimé définitivement.', '/admin/produits');
            return;
        }

        $delete = $this->pdo->prepare('DELETE FROM produits WHERE id = :id AND deleted_at IS NOT NULL');
        $delete->execute(['id' => $productId]);
        if ($product['image_path'] !== null) {
            $this->deleteProductImage((string) $product['image_path']);
        }
        $this->finishAction('success', 'Le produit a été supprimé définitivement.', '/admin/produits');
    }

    public function updateOrder(): void
    {
        if (!$this->requireManager('/admin/commandes')) {
            return;
        }
        if (!$this->requireCsrf('/admin')) {
            return;
        }

        $orderId = $this->postString('commande_id');
        $status = $this->postString('statut');
        $courier = $this->postString('livreur');
        $oldInput = [
            'form' => 'order',
            'commande_id' => $orderId,
            'statut' => $status,
            'livreur' => $courier,
        ];
        if (
            $orderId === ''
            || strlen($orderId) > 80
            || !array_key_exists($status, self::STATUSES)
            || ($courier !== '' && !in_array($courier, self::COURIERS, true))
        ) {
            $fieldErrors = [];
            if ($orderId === '' || strlen($orderId) > 80) {
                $fieldErrors['commande_id'] = 'La référence de commande est invalide.';
            }
            if (!array_key_exists($status, self::STATUSES)) {
                $fieldErrors['statut'] = 'Choisissez un statut valide.';
            }
            if ($courier !== '' && !in_array($courier, self::COURIERS, true)) {
                $fieldErrors['livreur'] = 'Choisissez un livreur parmi les options proposées.';
            }
            $this->finishAction(
                'error',
                'Vérifiez les champs signalés.',
                $orderId === '' ? '/admin/commandes' : '/admin/commandes/' . rawurlencode($orderId),
                $oldInput,
                $fieldErrors
            );
            return;
        }

        $update = $this->orderModel->updateStatus($orderId, $status, $courier === '' ? null : $courier);
        if (!$update) {
            $this->finishAction(
                'error',
                'La commande est introuvable ou son statut ne peut pas être modifié.',
                '/admin/commandes'
            );
            return;
        }

        $this->finishAction(
            'success',
            'Le statut et le livreur de la commande ont été mis à jour.',
            '/admin/commandes/' . rawurlencode($orderId)
        );
    }

    private function validateProductInput(string $form, ?int $productId = null): ?array
    {
        $name = $this->postString('nom');
        $type = $this->postString('type');
        $rawPrice = str_replace(',', '.', $this->postString('prix'));
        $price = filter_var($rawPrice, FILTER_VALIDATE_FLOAT);
        $rawPromo = $this->postString('promo');
        $promo = filter_var($rawPromo, FILTER_VALIDATE_INT);
        $rawStock = $this->postString('stock');
        $stock = filter_var($rawStock, FILTER_VALIDATE_INT);
        $description = $this->postString('description');
        $oldInput = [
            'form' => $form,
            'produit_id' => (string) ($productId ?? ''),
            'nom' => $name,
            'type' => $type,
            'prix' => $rawPrice,
            'promo' => $rawPromo,
            'stock' => $rawStock,
            'description' => $description,
        ];

        $fieldErrors = [];
        if ($name === '' || strlen($name) > 150) {
            $fieldErrors['nom'] = 'Saisissez un nom de 1 à 150 caractères.';
        }
        if (!in_array($type, ['bouquet', 'fleur'], true)) {
            $fieldErrors['type'] = 'Choisissez une catégorie valide.';
        }
        if ($price === false || !is_finite((float) $price) || $price <= 0 || $price > 99999999.99) {
            $fieldErrors['prix'] = 'Saisissez un prix positif valide.';
        }
        if ($promo === false || $promo < 0 || $promo > 90) {
            $fieldErrors['promo'] = 'La promotion doit être comprise entre 0 et 90 %.';
        }
        if ($stock === false || $stock < 0 || $stock > 4294967295) {
            $fieldErrors['stock'] = 'Saisissez une quantité de stock valide.';
        }
        if (strlen($description) > 5000) {
            $fieldErrors['description'] = 'La description ne peut pas dépasser 5 000 caractères.';
        }
        if ($fieldErrors !== []) {
            $this->finishAction(
                'error',
                'Vérifiez les champs signalés.',
                '/admin/produits',
                $oldInput,
                $fieldErrors
            );
            return null;
        }

        return [
            'nom' => $name,
            'type' => $type,
            'prix' => round((float) $price, 2),
            'promo' => $promo,
            'stock' => $stock,
            'description' => $description,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function productOldInput(string $form): array
    {
        return [
            'form' => $form,
            'produit_id' => $this->postString('produit_id'),
            'nom' => $this->postString('nom'),
            'type' => $this->postString('type'),
            'prix' => $this->postString('prix'),
            'promo' => $this->postString('promo'),
            'stock' => $this->postString('stock'),
            'description' => $this->postString('description'),
        ];
    }

    private function storeProductImage(): ?string
    {
        $file = $_FILES['image'] ?? null;
        if ($file === null || !is_array($file)) {
            return null;
        }

        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (
            $error !== UPLOAD_ERR_OK
            || !isset($file['tmp_name'], $file['size'])
            || !is_string($file['tmp_name'])
            || !is_int($file['size'])
        ) {
            throw new \InvalidArgumentException('Le téléversement de l’image a échoué. Réessayez avec un fichier valide.');
        }

        if ($file['size'] < 1 || $file['size'] > 2 * 1024 * 1204 || !is_uploaded_file($file['tmp_name'])) {
            throw new \InvalidArgumentException('L’image doit être un fichier valide de 2 Mo maximum.');
        }

        set_error_handler(
            static function (int $severity, string $message, string $fileName, int $line): never {
                throw new \ErrorException($message, 0, $severity, $fileName, $line);
            }
        );
        try {
            $imageInfo = getimagesize($file['tmp_name']);
        } catch (\ErrorException) {
            $imageInfo = false;
        } finally {
            restore_error_handler();
        }

        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $mimeType = is_array($imageInfo) ? ($imageInfo['mime'] ?? null) : null;
        if (!is_string($mimeType) || !isset($extensions[$mimeType])) {
            throw new \InvalidArgumentException('Formats acceptés pour les images : JPEG, PNG ou WebP.');
        }

        $directory = $this->config['paths']['product_uploads'];
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Le dossier des images produits ne peut pas être créé.');
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $fileName)) {
            throw new \RuntimeException('L’image du produit n’a pas pu être enregistrée.');
        }

        return 'uploads/produits/' . $fileName;
    }

    private function deleteProductImage(string $imagePath): void
    {
        $fileName = basename($imagePath);
        if ($imagePath !== 'uploads/produits/' . $fileName || $fileName === '') {
            return;
        }

        $fullPath = $this->config['paths']['product_uploads'] . DIRECTORY_SEPARATOR . $fileName;
        if (is_file($fullPath) && !unlink($fullPath)) {
            throw new \RuntimeException('L’image obsolète du produit n’a pas pu être supprimée.');
        }
    }

    /**
     * @param array<string, string> $oldInput
     */
    private function finishAction(
        string $type,
        string $message,
        string $redirect,
        array $oldInput = [],
        array $fieldErrors = []
    ): void
    {
        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse($type === 'success' ? 200 : 422, [
                'ok' => $type === 'success',
                'type' => $type,
                'message' => $message,
                'refresh' => $type === 'success',
                'refreshUrl' => $type === 'success' ? $redirect : null,
                'errors' => $fieldErrors,
            ]);
        }

        $this->setFlash($type, $message, $oldInput, $fieldErrors);
        Flight::redirect($redirect, 303);
    }

    protected function queryString(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}