<?php

declare(strict_types=1);

final class AdminController extends BaseController
{
    private const ORDER_PAGE_SIZE = 15;

    private const STATUSES = [
        'en attente' => 'En attente que le livreur reçoive la commande',
        'en cours' => 'Le livreur est en route',
        'livré' => 'Le livreur a reçu le paiement et livré au client',
        'annulé' => 'Le client n’a pas pris la commande',
    ];

    private const COURIERS = ['Marouane', 'Tsiry', 'Rivelio'];
    private const PRODUCT_PAGE_SIZE = 12;

    public function dashboard(): void
    {
        if (!$this->requireManager('/admin')) {
            return;
        }

        $allOrders = $this->loadOrders();
        $statusCounts = array_fill_keys(array_keys(self::STATUSES), 0);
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

        $this->renderPage('admin_dashboard', 'Tableau de bord', [
            'nombreCommandes' => count($allOrders),
            'repartitionStatuts' => $statusCounts,
            'montantTotal' => round($totalAmount, 2),
            'nombreProduits' => (int) $this->pdo->query(
                'SELECT COUNT(*) FROM produits WHERE actif = 1'
            )->fetchColumn(),
            'canManageAccess' => ($_SESSION['client']['role'] ?? '') === 'admin',
        ]);
    }

    public function orders(): void
    {
        if (!$this->requireOrderStaff('/admin/commandes')) {
            return;
        }

        $allOrders = $this->loadOrders();
        $selectedStatus = $this->queryString('statut');
        if ($selectedStatus !== '' && !array_key_exists($selectedStatus, self::STATUSES)) {
            $selectedStatus = '';
        }
        $search = $this->queryString('q');
        $filteredOrders = array_values(array_filter(
            $allOrders,
            fn (array $order): bool => $this->matchesOrderFilters($order, $selectedStatus, $search)
        ));
        $sort = $this->queryString('tri');
        $sorters = [
            'date' => static fn (array $order): int => strtotime((string) ($order['created_at'] ?? '')) ?: 0,
            'client' => static fn (array $order): string => (string) ($order['client_nom'] ?? ''),
            'montant' => static fn (array $order): float => (float) ($order['total'] ?? 0),
            'statut' => static fn (array $order): string => (string) ($order['statut'] ?? ''),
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
        $conditions = ['actif = 1'];
        $parameters = [];
        if ($search !== '') {
            $conditions[] = '(nom LIKE :nom OR description LIKE :description)';
            $parameters['nom'] = '%' . $search . '%';
            $parameters['description'] = '%' . $search . '%';
        }
        if ($type !== '') {
            $conditions[] = '`type` = :type';
            $parameters['type'] = $type;
        }
        $where = implode(' AND ', $conditions);
        $countStatement = $this->pdo->prepare('SELECT COUNT(*) FROM produits WHERE ' . $where);
        $countStatement->execute($parameters);
        $totalProducts = (int) $countStatement->fetchColumn();
        $totalPages = max(1, (int) ceil($totalProducts / self::PRODUCT_PAGE_SIZE));
        $page = max(1, (int) ($this->queryString('page') ?: 1));
        $page = min($page, $totalPages);
        $productStatement = $this->pdo->prepare(
            'SELECT id, nom, `type`, prix, promo, stock, image_path, description
             FROM produits
             WHERE ' . $where . '
             ORDER BY ' . $sortColumns[$sort] . ' ' . strtoupper($direction) . ', id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $productStatement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $productStatement->bindValue(':limit', self::PRODUCT_PAGE_SIZE, PDO::PARAM_INT);
        $productStatement->bindValue(':offset', ($page - 1) * self::PRODUCT_PAGE_SIZE, PDO::PARAM_INT);
        $productStatement->execute();
        $products = $productStatement->fetchAll();
        foreach ($products as &$product) {
            $product['id'] = (int) $product['id'];
            $product['prix'] = (float) $product['prix'];
            $product['promo'] = (int) $product['promo'];
            $product['stock'] = (int) $product['stock'];
            $product['prix_final'] = round($product['prix'] * (1 - $product['promo'] / 100), 2);
            $product['image_path'] = $this->productImagePath($product['image_path']);
        }
        unset($product);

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
        ]);
    }

    public function orderDetail(string $id): void
    {
        if (!$this->requireOrderStaff('/admin/commandes/' . rawurlencode($id))) {
            return;
        }

        $order = $this->findOrder($id);
        if ($order === null) {
            Flight::response()->status(404);
        }

        $this->renderPage('admin_commande', $order === null ? 'Commande introuvable' : 'Commande ' . $id, [
            'commande' => $order,
            'statuts' => self::STATUSES,
            'livreurs' => self::COURIERS,
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function orderCreateForm(): void
    {
        if (!$this->requireOrderStaff('/admin/commandes/nouveau')) {
            return;
        }

        $clients = $this->pdo->query(
            'SELECT u.id, u.nom, u.email
             FROM utilisateurs AS u
             INNER JOIN clients AS c ON c.utilisateur_id = u.id
             WHERE u.`role` = \'client\'
             ORDER BY u.nom, u.id'
        )->fetchAll();

        $this->renderPage('admin_commande_form', 'Saisir une commande', [
            'clients' => $clients,
            'produits' => $this->loadProducts(),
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

        $clientStatement = $this->pdo->prepare(
            'SELECT u.id, u.nom, u.email, u.adresse_livraison
             FROM utilisateurs AS u
             INNER JOIN clients AS c ON c.utilisateur_id = u.id
             WHERE u.id = :id AND u.`role` = \'client\'
             LIMIT 1'
        );
        $clientStatement->execute(['id' => $clientId]);
        $customer = $clientStatement->fetch();

        $productStatement = $this->pdo->prepare(
            'SELECT id, nom, prix, promo, stock
             FROM produits
             WHERE id = :id AND actif = 1
             LIMIT 1'
        );
        $productStatement->execute(['id' => $productId]);
        $product = $productStatement->fetch();

        if ($customer === false || $product === false) {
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
                $oldInput
            );
            return;
        }

        $unitPrice = round(
            (float) $product['prix'] * (1 - (int) $product['promo'] / 100),
            2
        );
        $subtotal = round($unitPrice * $quantity, 2);
        $order = [
            'id' => 'CMD-' . strtoupper(bin2hex(random_bytes(5))),
            'client_id' => (int) $customer['id'],
            'client_nom' => (string) $customer['nom'],
            'client_email' => (string) $customer['email'],
            'adresse_livraison' => (string) $customer['adresse_livraison'],
            'articles' => [[
                'produit_id' => (int) $product['id'],
                'nom' => (string) $product['nom'],
                'quantite' => $quantity,
                'prix_unitaire' => $unitPrice,
                'sous_total' => $subtotal,
            ]],
            'total' => $subtotal,
            'mode_paiement' => $paymentMethod,
            'reference_paiement' => $paymentMethod === 'mobile_money' && $paymentReference !== ''
                ? $paymentReference
                : null,
            'statut' => 'en attente',
            'livreur' => null,
            'created_at' => date(DATE_ATOM),
        ];
        JsonStore::appendRecord($this->config['paths']['orders'], $order);

        $this->finishAction(
            'success',
            'La commande ' . $order['id'] . ' a été saisie.',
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

        $statement = $this->pdo->prepare(
            'INSERT INTO produits (nom, `type`, prix, promo, stock, image_path, description)
             VALUES (:nom, :type, :prix, :promo, :stock, :image_path, :description)'
        );
        try {
            $imagePath = $this->storeProductImage();
        } catch (InvalidArgumentException $exception) {
            $this->finishAction('error', $exception->getMessage(), '/admin/produits', $this->productOldInput('add'));
            return;
        }

        try {
            $statement->execute([
                'nom' => $values['nom'],
                'type' => $values['type'],
                'prix' => $values['prix'],
                'promo' => $values['promo'],
                'stock' => $values['stock'],
                'image_path' => $imagePath,
                'description' => $values['description'] === '' ? null : $values['description'],
            ]);
        } catch (PDOException $exception) {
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
            'SELECT image_path FROM produits WHERE id = :id AND actif = 1 LIMIT 1'
        );
        $existingStatement->execute(['id' => $productId]);
        $existingProduct = $existingStatement->fetch();
        if ($existingProduct === false) {
            $this->finishAction('error', 'Ce produit n’existe plus dans le catalogue.', '/admin/produits');
            return;
        }

        $updateStatement = $this->pdo->prepare(
            'UPDATE produits
             SET nom = :nom, `type` = :type, prix = :prix, promo = :promo,
                 stock = :stock, description = :description,
                 image_path = COALESCE(:image_path, image_path)
             WHERE id = :id AND actif = 1'
        );
        try {
            $newImagePath = $this->storeProductImage();
        } catch (InvalidArgumentException $exception) {
            $this->finishAction('error', $exception->getMessage(), '/admin/produits', $this->productOldInput('edit'));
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
        } catch (PDOException $exception) {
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
            'SELECT image_path FROM produits WHERE id = :id LIMIT 1'
        );
        $imageStatement->execute(['id' => $productId]);
        $product = $imageStatement->fetch();

        if ($product === false) {
            $this->finishAction('error', 'Ce produit n’existe plus dans le catalogue.', '/admin/produits');
            return;
        }

        $deleteStatement = $this->pdo->prepare('DELETE FROM produits WHERE id = :id');
        $deleteStatement->execute(['id' => $productId]);
        if ($product['image_path'] !== null) {
            $this->deleteProductImage((string) $product['image_path']);
        }

        $this->finishAction('success', 'Le produit a été supprimé du catalogue.', '/admin/produits');
    }

    public function updateOrder(): void
    {
        if (!$this->requireOrderStaff('/admin/commandes')) {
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

        $databaseOrder = $this->pdo->prepare(
            'SELECT id FROM commandes WHERE `reference` = :reference LIMIT 1'
        );
        $databaseOrder->execute(['reference' => $orderId]);
        $databaseOrderId = $databaseOrder->fetchColumn();
        $found = false;

        if ($databaseOrderId !== false) {
            $courierId = null;
            if ($courier !== '') {
                $courierStatement = $this->pdo->prepare(
                    'SELECT id FROM livreurs WHERE nom = :nom AND actif = 1 LIMIT 1'
                );
                $courierStatement->execute(['nom' => $courier]);
                $courierId = $courierStatement->fetchColumn();
                if ($courierId === false) {
                    $this->finishAction(
                        'error',
                        'Le livreur choisi n’est pas disponible.',
                        '/admin/commandes/' . rawurlencode($orderId),
                        $oldInput
                    );
                    return;
                }
            }

            $update = $this->pdo->prepare(
                'UPDATE commandes
                 SET statut = :statut, livreur_id = :livreur_id
                 WHERE id = :id'
            );
            $update->execute([
                'statut' => $status,
                'livreur_id' => $courierId,
                'id' => (int) $databaseOrderId,
            ]);
            $found = true;
        } else {
            JsonStore::updateList(
                $this->config['paths']['orders'],
                static function (array $orders) use ($orderId, $status, $courier, &$found): array {
                    foreach ($orders as &$order) {
                        if (($order['id'] ?? null) === $orderId) {
                            $order['statut'] = $status;
                            $order['livreur'] = $courier === '' ? null : $courier;
                            $found = true;
                            break;
                        }
                    }
                    unset($order);

                    return $orders;
                }
            );
        }

        if (!$found) {
            $this->finishAction('error', 'Cette commande est introuvable.', '/admin/commandes');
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
        foreach ($this->loadOrders() as $order) {
            if (($order['id'] ?? null) === $id) {
                return $order;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadOrders(): array
    {
        $rows = $this->pdo->query(
            'SELECT co.id AS database_id, co.`reference` AS id, co.utilisateur_id AS client_id,
                    u.nom AS client_nom, u.email AS client_email, co.adresse_livraison,
                    co.paiement_mode AS mode_paiement,
                    co.paiement_reference AS reference_paiement,
                    co.montant_total AS total, co.statut, l.nom AS livreur,
                    co.date_creation AS created_at
             FROM commandes AS co
             INNER JOIN utilisateurs AS u ON u.id = co.utilisateur_id
             LEFT JOIN livreurs AS l ON l.id = co.livreur_id
             ORDER BY co.date_creation DESC, co.id DESC'
        )->fetchAll();
        $lines = $this->pdo->query(
            'SELECT co.`reference` AS reference, ca.produit_id, ca.nom_produit,
                    ca.prix_unitaire, ca.quantite
             FROM commande_articles AS ca
             INNER JOIN commandes AS co ON co.id = ca.commande_id
             ORDER BY ca.id'
        )->fetchAll();
        $linesByOrder = [];
        foreach ($lines as $line) {
            $unitPrice = (float) $line['prix_unitaire'];
            $quantity = (int) $line['quantite'];
            $linesByOrder[(string) $line['reference']][] = [
                'produit_id' => $line['produit_id'] === null ? null : (int) $line['produit_id'],
                'nom' => (string) $line['nom_produit'],
                'quantite' => $quantity,
                'prix_unitaire' => $unitPrice,
                'sous_total' => round($unitPrice * $quantity, 2),
            ];
        }

        $ordersByReference = [];
        foreach ($rows as $order) {
            $reference = (string) $order['id'];
            $order['database_id'] = (int) $order['database_id'];
            $order['client_id'] = (int) $order['client_id'];
            $order['total'] = (float) $order['total'];
            $order['articles'] = $linesByOrder[$reference] ?? [];
            $ordersByReference[$reference] = $order;
        }
        foreach (JsonStore::readList($this->config['paths']['orders']) as $order) {
            $reference = (string) ($order['id'] ?? '');
            if ($reference !== '' && !isset($ordersByReference[$reference])) {
                $ordersByReference[$reference] = $order;
            }
        }

        return array_values($ordersByReference);
    }

    /**
     * @param array<string, mixed> $order
     */
    private function matchesOrderFilters(array $order, string $status, string $search): bool
    {
        if ($status !== '' && ($order['statut'] ?? '') !== $status) {
            return false;
        }
        if ($search === '') {
            return true;
        }

        $productNames = array_map(
            static fn (array $item): string => (string) ($item['nom'] ?? ''),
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
        $statement = $this->pdo->query(
            'SELECT id, nom, `type`, prix, promo, stock, image_path, description
             FROM produits
             WHERE actif = 1
             ORDER BY id'
        );
        $products = $statement->fetchAll();
        foreach ($products as &$product) {
            $product['id'] = (int) $product['id'];
            $product['prix'] = (float) $product['prix'];
            $product['promo'] = (int) $product['promo'];
            $product['stock'] = (int) $product['stock'];
            $product['prix_final'] = round($product['prix'] * (1 - $product['promo'] / 100), 2);
            $product['image_path'] = $this->productImagePath($product['image_path']);
        }
        unset($product);

        return $products;
    }

    /**
     * @return array{nom: string, type: string, prix: float, promo: int, stock: int, description: string}|null
     */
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
            throw new InvalidArgumentException('Le téléversement de l’image a échoué. Réessayez avec un fichier valide.');
        }

        if ($file['size'] < 1 || $file['size'] > 2 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
            throw new InvalidArgumentException('L’image doit être un fichier valide de 2 Mo maximum.');
        }

        set_error_handler(
            static function (int $severity, string $message, string $fileName, int $line): never {
                throw new ErrorException($message, 0, $severity, $fileName, $line);
            }
        );
        try {
            $imageInfo = getimagesize($file['tmp_name']);
        } catch (ErrorException) {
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
            throw new InvalidArgumentException('Formats acceptés pour les images : JPEG, PNG ou WebP.');
        }

        $directory = $this->config['paths']['product_uploads'];
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Le dossier des images produits ne peut pas être créé.');
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $fileName)) {
            throw new RuntimeException('L’image du produit n’a pas pu être enregistrée.');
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
            throw new RuntimeException('L’image obsolète du produit n’a pas pu être supprimée.');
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

    private function queryString(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}
