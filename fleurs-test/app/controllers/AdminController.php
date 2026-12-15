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
        $this->orderModel = new OrderModel($pdo, $config['paths']['orders'] ?? 'orders.json');
        $this->auditLog = new AuditLogModel($pdo);
    }

    private UserModel $userModel;
    private ProductModel $productModel;
    private OrderModel $orderModel;
    private AuditLogModel $auditLog;
    private const AUDIT_PAGE_SIZE = 20;
    public function dashboard(): void
    {
        if (!$this->requireManager('/admin')) {
            return;
        }

        $allOrders = $this->orderModel->listAll('utilisateur', null, null);
        $statusCounts = array_fill_keys(['en attente' => 'En attente que le livreur reçoive la commande', 'en cours' => 'Le livreur est en route', 'livré' => 'Le livreur a reçu le paiement et livré au client', 'annulé' => 'Le client n\u2019a pas pris la commande'], 0);
        $totalAmount = 0.0;

        foreach ($allOrders as $order) {
            $status = $order['statut'] ?? '';
            if (isset($statusCounts[$status])) {
                $statusCounts[$status]++;
            }
            if ($status !== 'annulé') {
                $totalAmount += (float) ($order['total'] ?? 0);
            }
        }

        $lowStockThreshold = (int) ($this->config['low_stock_threshold'] ?? 5);
        $overdueHours = (int) ($this->config['order_overdue_hours'] ?? 48);

        $this->renderPage('admin_dashboard', t('nav.dashboard'), [
            'nombreCommandes' => count($allOrders),
            'repartitionStatuts' => $statusCounts,
            'montantTotal' => round($totalAmount, 2),
            'nombreProduits' => count($this->productModel->loadActive()),
            'nombreStocksBas' => $this->productModel->countLowStock($lowStockThreshold),
            'seuilStockBas' => $lowStockThreshold,
            'nombreCommandesEnRetard' => $this->orderModel->countOverduePending($overdueHours),
            'heuresRetard' => $overdueHours,
            'canManageAccess' => ($_SESSION['client']['role'] ?? '') === 'admin',
        ]);
    }


    public function orders(): void
    {
        if (!$this->requireOrderStaff('/admin/commandes')) {
            return;
        }

        $allOrders = $this->orderModel->listAll(null, null, null);
        $selectedStatus = $this->queryString('statut');
        //control
        if ($selectedStatus !== '' && !array_key_exists($selectedStatus, self::STATUSES)) {
            $selectedStatus = '';
        }
        $search = $this->queryString('q');
        $overdueOnly = $this->queryString('retard') === '1';
        $overdueHours = (int) ($this->config['order_overdue_hours'] ?? 48);
        $overdueCutoff = gmdate('Y-m-d H:i:s', time() - $overdueHours * 3600);
        $filteredOrders = array_values(array_filter(
            $allOrders,
            fn(array $order): bool => $this->matchesOrderFilters($order, $selectedStatus, $search)
                && (!$overdueOnly || (
                    isset($order['database_id'])
                    && ($order['statut'] ?? '') === 'en attente'
                    && (string) ($order['created_at'] ?? '') <= $overdueCutoff
                ))
        ));
        $sort = $this->queryString('tri');
        $sorters = [
            'commande' => static fn(array $order): string => (string) ($order['id'] ?? ''),
            'client' => static fn(array $order): string => (string) ($order['client_nom'] ?? ''),
            'date' => static fn(array $order): int => strtotime((string) ($order['created_at'] ?? '')) ?: 0,
            'montant' => static fn(array $order): float => (float) ($order['total'] ?? 0),
            'statut' => static fn(array $order): string => (string) ($order['statut'] ?? ''),
            'livreur' => static fn(array $order): string => (string) ($order['livreur'] ?? ''),
        ];
        if (!isset($sorters[$sort])) {
            $sort = 'date';
        }
        $direction = strtolower($this->queryString('sens')) === 'asc' ? 'asc' : 'desc';
        $sorter = $sorters[$sort];
        usort(
            $filteredOrders,
            static function (array $left, array $right) use ($sorter, $direction): int {
                $comparison = $sorter($left) <=> $sorter($right);
                if ($comparison === 0) {
                    $comparison = strcmp((string) ($left['id'] ?? ''), (string) ($right['id'] ?? ''));
                }

                return $direction === 'asc' ? $comparison : -$comparison;
            }
        );
        $sortLabels = [
            'commande' => 'Commande',
            'client' => 'Client',
            'date' => 'Date',
            'montant' => 'Total',
            'statut' => 'Statut',
            'livreur' => 'Livreur',
        ];
        $sortLinks = [];
        foreach ($sortLabels as $column => $label) {
            $isCurrent = $sort === $column;
            $sortLinks[$column] = [
                'label' => $label,
                'url' => '/admin/commandes?' . http_build_query([
                    'q' => $search,
                    'statut' => $selectedStatus,
                    'tri' => $column,
                    'retard' => $overdueOnly ? '1' : '',
                    // un clic sur la colonne déjà triée en croissant passe en décroissant
                    'sens' => ($isCurrent && $direction === 'asc') ? 'desc' : 'asc',
                ]),
                'indicator' => $isCurrent ? ($direction === 'asc' ? '▲' : '▼') : '',
            ];
        }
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
            'sortLinks' => $sortLinks,
            'totalOrders' => $totalOrders,
            'overdueOnly' => $overdueOnly,
            'overdueHours' => $overdueHours,
        ]);
    }

    public function products(): void
    {
        if (!$this->requireManager('/admin/produits')) {
            return;
        }

        $search = $this->queryString('q');
        $lowStockOnly = $this->queryString('stock_bas') === '1';
        $lowStockThreshold = (int) ($this->config['low_stock_threshold'] ?? 5);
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
        $matchingProducts = $this->productModel->search($search, $type, $lowStockOnly ? $lowStockThreshold : null);
        $totalProducts = count($matchingProducts);
        $totalPages = max(1, (int) ceil($totalProducts / self::PRODUCT_PAGE_SIZE));
        $page = max(1, (int) ($this->queryString('page') ?: 1));
        $page = min($page, $totalPages);
        $sortKey = $sortColumns[$sort];
        usort($matchingProducts, static function (array $left, array $right) use ($sortKey, $direction): int {
            $comparison = $left[$sortKey] <=> $right[$sortKey];
            if ($comparison === 0) {
                $comparison = $right['id'] <=> $left['id'];
            }
            return $direction === 'desc' ? -$comparison : $comparison;
        });
        $products = array_map(
            fn(array $product): array => array_merge($product, [
                'image_path' => $this->productImagePath($product['image_path']),
            ]),
            array_slice($matchingProducts, ($page - 1) * self::PRODUCT_PAGE_SIZE, self::PRODUCT_PAGE_SIZE)
        );

        $this->renderPage('admin_produits', 'Produits et promotions', [
            'produits' => $products,
            'search' => $search,
            'selectedType' => $type,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalProducts' => $totalProducts,
            'lowStockOnly' => $lowStockOnly,
            'lowStockThreshold' => $lowStockThreshold,
            'canCreateProduct' => ($_SESSION['client']['role'] ?? '') === 'admin',
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function productTrash(): void
    {
        if (!$this->requireManager('/admin/corbeille')) {
            return;
        }

        $search = $this->queryString('q');
        $products = array_values(array_filter(
            $this->productModel->loadDeleted(),
            static fn(array $product): bool => $search === '' || stripos((string) $product['nom'], $search) !== false
        ));
        $total = count($products);
        $totalPages = max(1, (int) ceil($total / self::PRODUCT_PAGE_SIZE));
        $page = min(max(1, (int) ($this->queryString('page') ?: 1)), $totalPages);
        $products = array_map(
            fn(array $product): array => array_merge($product, [
                'image_path' => $this->productImagePath($product['image_path']),
            ]),
            array_slice($products, ($page - 1) * self::PRODUCT_PAGE_SIZE, self::PRODUCT_PAGE_SIZE)
        );

        $this->renderPage('admin_corbeille', 'Corbeille des produits', [
            'produits' => $products,
            'search' => $search,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalProducts' => $total,
            'isAdmin' => ($_SESSION['client']['role'] ?? '') === 'admin',
        ]);
    }

    public function restoreProduct(): void
    {
        if (!$this->requireManager('/admin/corbeille') || !$this->requireCsrf('/admin/corbeille')) {
            return;
        }

        $productId = $this->postPositiveInteger('produit_id');
        if ($productId === null || !$this->productModel->restore($productId, $this->currentActorUserId())) {
            $this->finishAction('error', 'Ce produit n’est plus présent dans la corbeille.', '/admin/corbeille');
            return;
        }

        $this->finishAction('success', 'Le produit a été restauré dans le catalogue.', '/admin/corbeille');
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
            'historiqueStatuts' => $order === null ? [] : $this->orderModel->loadStatusHistory($id),
            'statuts' => self::STATUSES,
            'livreurs' => self::COURIERS,
            'canUpdateOrder' => ($_SESSION['client']['role'] ?? '') === 'gestionnaire',
            'oldInput' => $this->consumeOldInput(),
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
            $this->finishAction(
                'error',
                'Vérifiez le client, le produit, la quantité (1 à 99) et le mode de paiement.',
                '/admin/commandes/nouveau',
                $oldInput
            );
            return;
        }

        // Verify client exists and is a client
        $customer = $this->userModel->findById($clientId);
        if ($customer === false || ($customer['role'] ?? '') !== 'client' || $customer['client_id'] === null) {
            $this->finishAction(
                'error',
                'Le client ou le produit sélectionné n\u2019est plus disponible.',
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
                'Le client ou le produit sélectionné n\u2019est plus disponible.',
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
                $oldInput
            );
            return;
        }

        // Subtract stock
        $this->productModel->update(
            $productId,
            $product['nom'],
            $product['type'],
            $product['prix'],
            $product['promo'],
            (int) $product['stock'] - $quantity,
            $product['image_path'],
            $product['description']
        );

        $unitPrice = round(
            (float) $product['prix'] * (1 - (int) $product['promo'] / 100),
            2
        );
        $subtotal = round($unitPrice * $quantity, 2);
        $reference = $this->orderModel->create(
            (int) $customer['id'],
            $paymentMethod,
            $paymentReference === '' ? null : $paymentReference,
            [
                [
                    'produit_id' => (int) $product['id'],
                    'nom' => (string) $product['nom'],
                    'quantite' => $quantity,
                    'prix_unitaire' => $unitPrice,
                    'sous_total' => $subtotal,
                ]
            ],
            $subtotal,
            $this->currentActorUserId()
        );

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
        if (!$this->requireAdmin('/admin/produits')) {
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
            $this->finishAction('error', $exception->getMessage(), '/admin/produits', $this->productOldInput('add'));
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
                $values['description'],
                $this->currentActorUserId()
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

        $existingProduct = $this->productModel->findById($productId);
        if ($existingProduct === null) {
            $this->finishAction('error', 'Ce produit n\u2019existe plus dans le catalogue.', '/admin/produits');
            return;
        }

        try {
            $newImagePath = $this->storeProductImage();
        } catch (\InvalidArgumentException $exception) {
            $this->finishAction('error', $exception->getMessage(), '/admin/produits', $this->productOldInput('edit'));
            return;
        }

        try {
            $this->productModel->update(
                $productId,
                $values['nom'],
                $values['type'],
                $values['prix'],
                $values['promo'],
                $values['stock'],
                $newImagePath ?? $existingProduct['image_path'],
                $values['description'],
                $this->currentActorUserId()
            );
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

        $product = $this->productModel->findById($productId);

        $actorId = filter_var($_SESSION['client']['id'] ?? null, FILTER_VALIDATE_INT);
        $actorId = $actorId === false ? null : (int) $actorId;

        // delete() gère sa propre transaction et écrit déjà dans historique_produit.
        if (!$this->productModel->delete($productId, $actorId)) {
            $this->finishAction('error', 'Ce produit n\u2019existe plus dans le catalogue.', '/admin/produits');
            return;
        }

        $this->auditLog->log(
            'SUPPRESSION_LOGIQUE',
            $actorId,
            null,
            'produit',
            $productId,
            'actif=1',
            'actif=0',
            (string) $product['nom']
        );

        // L'image n'est plus supprimée : le produit peut être réactivé.
        $this->finishAction('success', 'Le produit a été retiré du catalogue.', '/admin/produits');

        $this->productModel->delete($productId, $this->currentActorUserId());

        $this->finishAction('success', 'Le produit a été retiré du catalogue et son historique a été enregistré.', '/admin/produits');
    }

    public function auditLogs(): void
    {
        if (!$this->requireAdmin('/admin/journal')) {
            return;
        }

        $actionTypes = $this->auditLog->actionTypes();
        $action = $this->queryString('action');
        if (!array_key_exists($action, $actionTypes)) {
            $action = '';
        }
        $userFilter = trim($this->queryString('utilisateur'));
        $dateFrom = $this->validAuditDate($this->queryString('date_debut'));
        $dateTo = $this->validAuditDate($this->queryString('date_fin'));
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        $filters = [
            'action' => $action,
            'utilisateur' => $userFilter,
            'date_debut' => $dateFrom,
            'date_fin' => $dateTo,
        ];
        $totalLogs = $this->auditLog->count($filters);
        $totalPages = max(1, (int) ceil($totalLogs / self::AUDIT_PAGE_SIZE));
        $page = max(1, (int) ($this->queryString('page') ?: 1));
        $page = min($page, $totalPages);

        $this->renderPage('Admin_audit', 'Journal d’audit', [
            'logs' => $this->auditLog->listPage(
                self::AUDIT_PAGE_SIZE,
                ($page - 1) * self::AUDIT_PAGE_SIZE,
                $filters
            ),
            'actionTypes' => $actionTypes,
            'filters' => $filters,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalLogs' => $totalLogs,
        ]);
    }

    private function validAuditDate(string $date): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return '';
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year) ? $date : '';
    }

    public function deleteProductPermanently(): void
    {
        if (!$this->requireAdmin('/admin/corbeille')) {
            return;
        }
        if (!$this->requireCsrf('/admin/corbeille')) {
            return;
        }

        $productId = $this->postPositiveInteger('produit_id');
        if ($productId === null || $this->postString('confirmer_definitivement') !== 'oui') {
            $this->finishAction('error', 'Confirmez la suppression définitive du produit.', '/admin/corbeille');
            return;
        }

        $product = $this->productModel->findDeletedById($productId);
        if ($product === null) {
            $this->finishAction('error', 'Ce produit n’est plus présent dans la corbeille.', '/admin/corbeille');
            return;
        }
        $actorId = $this->currentActorUserId();

        if (!$this->productModel->deletePermanently($productId, $actorId)) {
            $this->finishAction('error', 'Le produit n’a pas pu être supprimé définitivement.', '/admin/corbeille');
            return;
        }

        $this->auditLog->log(
            'SUPPRESSION_DEFINITIVE',
            $actorId,
            null,
            'produit',
            $productId,
            (string) $product['nom'],   // ancienne valeur : ce qui permet de retrouver quel produit c'était
            null,
            'Suppression définitive depuis la corbeille'
        );

        if ($product['image_path'] !== null) {
            $this->deleteProductImage((string) $product['image_path']);
        }

        $this->finishAction('success', 'Le produit a été supprimé définitivement. Cette action a été inscrite au journal d’audit.', '/admin/corbeille');
    }

    public function updateOrder(): void
    {
        if (!$this->requireOrderManager('/admin/commandes')) {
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
            $this->finishAction(
                'error',
                'Choisissez un statut et un livreur parmi les options proposées.',
                $orderId === '' ? '/admin/commandes' : '/admin/commandes/' . rawurlencode($orderId),
                $oldInput
            );
            return;
        }

        $actorUserId = filter_var($_SESSION['client']['id'] ?? null, FILTER_VALIDATE_INT);
        $update = $this->orderModel->updateStatus(
            $orderId,
            $status,
            $courier === '' ? null : $courier,
            $actorUserId === false ? null : $actorUserId
        );
        if (!$update) {
            $this->finishAction('error', 'Statut invalide.', '/admin/commandes');
            return;
        }

        $this->finishAction(
            'success',
            'Le statut et le livreur de la commande ont été mis à jour.',
            '/admin/commandes/' . rawurlencode($orderId)
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findOrder(string $id): ?array
    {
        return $this->orderModel->findByReference($id);
    }

    private function currentActorUserId(): ?int
    {
        $actorUserId = filter_var($_SESSION['client']['id'] ?? null, FILTER_VALIDATE_INT);

        return $actorUserId === false ? null : $actorUserId;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadOrders(): array
    {
        // This is now handled by OrderModel::listAll
        // Kept for backward compatibility but delegates to model
        return $this->orderModel->listAll('utilisateur', null, null);
    }

    private function matchesOrderFilters(array $order, string $status, string $search): bool
    {
        if ($status !== '' && ($order['statut'] ?? '') !== $status) {
            return false;
        }
        if ($search === '') {
            return true;
        }

        $productNames = array_map(
            static fn(array $item): string => (string) ($item['nom'] ?? ''),
            is_array($order['articles'] ?? null) ? $order['articles'] : []
        );


        $haystack = implode(' ', [
            (string) ($order['id'] ?? ''),
            (string) ($order['client_nom'] ?? ''),
            (string) ($order['client_email'] ?? ''),
            implode(' ', $productNames),
        ]);

        return stripos($haystack, $search) !== false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadProducts(): array
    {
        return array_map(
            fn(array $product): array => array_merge($product, [
                'image_path' => $this->productImagePath($product['image_path']),
            ]),
            $this->productModel->loadActive()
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

        if (
            $name === ''
            || strlen($name) > 150
            || !in_array($type, ['bouquet', 'fleur'], true)
            || $price === false
            || !is_finite((float) $price)
            || $price <= 0
            || $price > 99999999.99
            || $promo === false
            || $promo < 0
            || $promo > 90
            || $stock === false
            || $stock < 0
            || $stock > 4294967295
            || strlen($description) > 5000
        ) {
            $this->finishAction(
                'error',
                'Vérifiez les champs : nom, catégorie, prix positif, stock valide et promotion entière comprise entre 0 et 90 %.',
                '/admin/produits',
                $oldInput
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
            throw new \InvalidArgumentException('Le téléversement de l\u2019image a échoué. Réessayez avec un fichier valide.');
        }

        if ($file['size'] < 1 || $file['size'] > 2 * 1024 * 1204 || !is_uploaded_file($file['tmp_name'])) {
            throw new \InvalidArgumentException('L\u2019image doit être un fichier valide de 2 Mo maximum.');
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
            throw new \RuntimeException('L\u2019image du produit n\u2019a pas pu être enregistrée.');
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
            throw new \RuntimeException('L\u2019image obsolète du produit n\u2019a pas pu être supprimée.');
        }
    }

    /**
     * @param array<string, string> $oldInput
     */
    private function finishAction(string $type, string $message, string $redirect, array $oldInput = []): void
    {
        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse($type === 'success' ? 200 : 422, [
                'ok' => $type === 'success',
                'type' => $type,
                'message' => $message,
                'refresh' => $type === 'success',
                'refreshUrl' => $type === 'success' ? $redirect : null,
            ]);
        }

        $this->setFlash($type, $message, $oldInput);
        Flight::redirect($redirect, 303);
    }

    protected function queryString(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}
