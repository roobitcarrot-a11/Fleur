<?php

declare(strict_types=1);

final class ClientController extends BaseController
{
    private const MAX_QUANTITY = 99;

    public function registerForm(): void
    {
        if ($this->currentClient() !== null) {
            $client = $this->currentClient();
            Flight::redirect($this->homeForRole($client['role']), 303);
            return;
        }

        $this->renderPage('inscription', 'Créer un compte', [
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function register(): void
    {
        if (!$this->requireCsrf('/inscription')) {
            return;
        }

        $name = $this->postString('nom');
        $email = strtolower($this->postString('email'));
        $telephone = $this->postString('telephone');
        $address = $this->postString('adresse');
        $password = $this->postRawString('mot_de_passe');
        $confirmation = $this->postRawString('confirmation_mot_de_passe');
        $oldInput = [
            'nom' => $name,
            'email' => $email,
            'telephone' => $telephone,
            'adresse' => $address,
        ];

        if (
            $name === ''
            || strlen($name) > 120
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strlen($email) > 180
            || strlen($telephone) > 40
            || $address === ''
            || strlen($address) > 65535
            || strlen($password) < 8
            || strlen($password) > 72
            || $password !== $confirmation
        ) {
            $this->setFlash(
                'error',
                'Vérifiez les champs : nom, adresse e-mail valide, adresse de livraison et mot de passe (8 à 72 octets, confirmation identique).',
                $oldInput
            );
            Flight::redirect('/inscription', 303);
            return;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $this->pdo->beginTransaction();
            $statement = $this->pdo->prepare(
                'INSERT INTO utilisateurs (nom, email, telephone, adresse_livraison, mot_de_passe)
                 VALUES (:nom, :email, :telephone, :adresse, :mot_de_passe)'
            );
            $statement->execute([
                'nom' => $name,
                'email' => $email,
                'telephone' => $telephone,
                'adresse' => $address,
                'mot_de_passe' => $passwordHash,
            ]);
            $clientStatement = $this->pdo->prepare(
                'INSERT INTO clients (utilisateur_id) VALUES (:utilisateur_id)'
            );
            $clientStatement->execute(['utilisateur_id' => (int) $this->pdo->lastInsertId()]);
            $this->pdo->commit();
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if (
                ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062)
                || str_contains(strtolower($exception->getMessage()), 'unique constraint failed')
            ) {
                $this->setFlash('error', 'Cette adresse e-mail est déjà associée à un compte.', $oldInput);
                Flight::redirect('/inscription', 303);
                return;
            }

            throw $exception;
        }

        $this->setFlash('success', 'Votre compte client est créé. Vous pouvez maintenant vous connecter.');
        Flight::redirect('/connexion', 303);
    }

    public function loginForm(): void
    {
        $client = $this->currentClient();
        if ($client !== null) {
            Flight::redirect($this->homeForRole($client['role']), 303);
            return;
        }

        $this->renderPage('connexion', 'Connexion', [
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function login(): void
    {
        if (!$this->requireCsrf('/connexion')) {
            return;
        }

        $email = strtolower($this->postString('email'));
        $password = $this->postRawString('mot_de_passe');

        $statement = $this->pdo->prepare(
            'SELECT u.id, u.nom, u.email, u.telephone, u.adresse_livraison,
                    u.mot_de_passe, u.`role`, c.utilisateur_id AS client_id
             FROM utilisateurs AS u
             LEFT JOIN clients AS c ON c.utilisateur_id = u.id
             WHERE u.email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $account = $statement->fetch();

        if (
            is_array($account)
            && in_array($account['role'], ['client', 'utilisateur', 'gestionnaire', 'admin'], true)
            && ($account['role'] !== 'client' || $account['client_id'] !== null)
            && password_verify($password, (string) $account['mot_de_passe'])
        ) {
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);
            $_SESSION['client'] = [
                'id' => (int) $account['id'],
                'nom' => (string) $account['nom'],
                'email' => (string) $account['email'],
                'contact' => (string) $account['telephone'],
                'adresse' => (string) $account['adresse_livraison'],
                'role' => (string) $account['role'],
            ];

            $defaultDestination = $this->homeForRole((string) $account['role']);
            $destination = $_SESSION['return_after_login'] ?? $defaultDestination;
            unset($_SESSION['return_after_login']);
            $this->setFlash('success', 'Connexion réussie. Bienvenue chez Tiana Petals !');
            Flight::redirect($this->safeLocalPath($destination), 303);
            return;
        }

        $this->setFlash('error', 'Adresse e-mail ou mot de passe incorrect.', ['email' => $email]);
        Flight::redirect('/connexion', 303);
    }

    public function logout(): void
    {
        if (!$this->requireCsrf('/')) {
            return;
        }

        $_SESSION = [];
        session_regenerate_id(true);
        $this->setFlash('success', 'Vous êtes déconnecté(e).');
        Flight::redirect('/', 303);
    }

    public function account(): void
    {
        if (!$this->requireClient('/compte')) {
            return;
        }

        $this->renderProfile(false);
    }

    public function profile(): void
    {
        if (!$this->requireClient('/profil')) {
            return;
        }

        $this->renderProfile(true);
    }

    public function updateAccount(): void
    {
        $this->saveProfile('/compte');
    }

    public function updateProfile(): void
    {
        $this->saveProfile('/profil');
    }

    public function cart(): void
    {
        $items = $this->cartItems();
        $this->renderPage('panier', 'Mon panier', [
            'articles' => $items,
            'total' => $this->itemsTotal($items),
            'checkoutEnabled' => $items !== [] && !$this->hasUnavailableProducts($items),
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function addToCart(): void
    {
        if (!$this->requireCsrf('/')) {
            return;
        }

        unset($_SESSION['achat_direct']);
        $productId = $this->postPositiveInteger('produit_id');
        $quantity = $this->postPositiveInteger('quantite');
        $product = $productId === null ? null : $this->findProduct($productId);

        if ($product === null || $quantity === null || $quantity > self::MAX_QUANTITY) {
            $this->setFlash('error', 'Choisissez un produit existant et une quantité comprise entre 1 et 99.', [
                'produit_id' => (string) ($productId ?? ''),
                'quantite' => $this->postString('quantite'),
            ]);
            Flight::redirect($product === null ? '/' : '/produits/' . $productId, 303);
            return;
        }

        $cart = $this->sessionCart();
        $newQuantity = ($cart[$productId] ?? 0) + $quantity;
        if ($newQuantity > self::MAX_QUANTITY) {
            $this->setFlash('error', 'La quantité maximale par produit est de 99.');
            Flight::redirect('/produits/' . $productId, 303);
            return;
        }

        $cart[$productId] = $newQuantity;
        $_SESSION['panier'] = $cart;
        $this->setFlash('success', $product['nom'] . ' a été ajouté au panier.');
        Flight::redirect('/panier', 303);
    }

    public function updateCart(): void
    {
        if (!$this->requireCsrf('/panier')) {
            return;
        }

        $productId = $this->postPositiveInteger('produit_id');
        $quantity = $this->postPositiveInteger('quantite');
        $cart = $this->sessionCart();

        if (
            $productId === null
            || $quantity === null
            || $quantity > self::MAX_QUANTITY
            || !isset($cart[$productId])
            || $this->findProduct($productId) === null
        ) {
            $this->setFlash('error', 'Vérifiez le produit et indiquez une quantité comprise entre 1 et 99.', [
                'produit_id' => (string) ($productId ?? ''),
                'quantite' => $this->postString('quantite'),
            ]);
            Flight::redirect('/panier', 303);
            return;
        }

        $cart[$productId] = $quantity;
        $_SESSION['panier'] = $cart;
        $this->setFlash('success', 'La quantité du panier a été mise à jour.');
        Flight::redirect('/panier', 303);
    }

    public function removeFromCart(): void
    {
        if (!$this->requireCsrf('/panier')) {
            return;
        }

        $productId = $this->postPositiveInteger('produit_id');
        $cart = $this->sessionCart();
        if (
            $productId === null
            || !isset($cart[$productId])
            || $this->postString('confirmer') !== 'oui'
        ) {
            $this->setFlash('error', 'Confirmez la suppression de l’article sélectionné.');
            Flight::redirect('/panier', 303);
            return;
        }

        unset($cart[$productId]);
        $_SESSION['panier'] = $cart;
        $this->setFlash('success', 'L’article a été supprimé du panier.');
        Flight::redirect('/panier', 303);
    }

    public function buyNow(): void
    {
        if (!$this->requireCsrf('/')) {
            return;
        }
        $productId = $this->postPositiveInteger('produit_id');
        $quantity = $this->postPositiveInteger('quantite');
        if (
            $productId === null
            || $quantity === null
            || $quantity > self::MAX_QUANTITY
            || $this->findProduct($productId) === null
        ) {
            $productExists = $productId !== null && $this->findProduct($productId) !== null;
            $this->setFlash('error', 'Choisissez un produit existant et une quantité comprise entre 1 et 99.', [
                'produit_id' => (string) ($productId ?? ''),
                'quantite' => $this->postString('quantite'),
            ]);
            Flight::redirect($productExists ? '/produits/' . $productId : '/', 303);
            return;
        }

        $_SESSION['achat_direct'] = ['produit_id' => $productId, 'quantite' => $quantity];
        if (!$this->requireClient('/commande')) {
            return;
        }

        Flight::redirect('/commande', 303);
    }

    public function checkout(): void
    {
        if (!$this->requireClient('/commande')) {
            return;
        }

        $articles = $this->checkoutItems();
        if ($articles === [] || $this->hasUnavailableProducts($articles)) {
            $this->setFlash('info', 'Votre panier est vide ou contient un produit indisponible.');
            Flight::redirect('/panier', 303);
            return;
        }

        $this->renderPage('commande', 'Valider ma commande', [
            'articles' => $articles,
            'total' => $this->itemsTotal($articles),
            'client' => $this->currentClient(),
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function placeOrder(): void
    {
        if (!$this->requireCsrf('/commande')) {
            return;
        }
        if (!$this->requireClient('/commande')) {
            return;
        }

        $articles = $this->checkoutItems();
        if ($articles === [] || $this->hasUnavailableProducts($articles)) {
            $this->setFlash('error', 'Aucun article disponible à commander.');
            Flight::redirect('/panier', 303);
            return;
        }

        $paymentMethod = $this->postString('mode_paiement');
        $paymentReference = $this->postString('reference_paiement');
        if (
            !in_array($paymentMethod, ['mobile_money', 'cash'], true)
            || strlen($paymentReference) > 100
        ) {
            $this->setFlash('error', 'Choisissez un mode de paiement valide et une référence de 100 caractères maximum.', [
                'mode_paiement' => $paymentMethod,
                'reference_paiement' => $paymentReference,
            ]);
            Flight::redirect('/commande', 303);
            return;
        }

        $client = $this->currentClient();
        if ($client === null || trim((string) ($client['adresse'] ?? '')) === '') {
            $this->setFlash('error', 'Ajoutez une adresse de livraison dans votre profil avant de commander.');
            Flight::redirect('/profil', 303);
            return;
        }

        $order = [
            'id' => 'CMD-' . strtoupper(bin2hex(random_bytes(5))),
            'client_id' => $client['id'],
            'client_nom' => $client['nom'],
            'client_email' => $client['email'],
            'adresse_livraison' => $client['adresse'],
            'articles' => array_map(
                static fn (array $article): array => [
                    'produit_id' => $article['produit']['id'],
                    'nom' => $article['produit']['nom'],
                    'quantite' => $article['quantite'],
                    'prix_unitaire' => $article['prix_unitaire'],
                    'sous_total' => $article['sous_total'],
                ],
                $articles
            ),
            'total' => $this->itemsTotal($articles),
            'mode_paiement' => $paymentMethod,
            'reference_paiement' => $paymentReference === '' ? null : $paymentReference,
            'statut' => 'en attente',
            'livreur' => null,
            'created_at' => date(DATE_ATOM),
        ];

        JsonStore::appendRecord($this->config['paths']['orders'], $order);
        if (isset($_SESSION['achat_direct'])) {
            unset($_SESSION['achat_direct']);
        } else {
            $_SESSION['panier'] = [];
        }

        $this->setFlash('success', 'Commande ' . $order['id'] . ' enregistrée. Elle est en attente de traitement.');
        Flight::redirect('/profil', 303);
    }

    private function renderProfile(bool $showOrders): void
    {
        $client = $this->currentClient();
        if ($client === null) {
            Flight::redirect('/connexion', 303);
            return;
        }

        $orders = [];
        if ($showOrders) {
            $ordersByReference = [];
            foreach (JsonStore::readList($this->config['paths']['orders']) as $order) {
                if ((int) ($order['client_id'] ?? 0) === (int) $client['id']) {
                    $ordersByReference[(string) $order['id']] = $order;
                }
            }

            $statement = $this->pdo->prepare(
                'SELECT co.`reference` AS id, co.utilisateur_id AS client_id,
                        co.date_creation AS created_at, co.montant_total AS total,
                        co.statut, co.paiement_mode AS mode_paiement,
                        ca.nom_produit AS article_nom, ca.prix_unitaire AS article_prix,
                        ca.quantite AS article_quantite
                 FROM commandes AS co
                 LEFT JOIN commande_articles AS ca ON ca.commande_id = co.id
                 WHERE co.utilisateur_id = :utilisateur_id
                 ORDER BY co.date_creation DESC, co.id DESC, ca.id'
            );
            $statement->execute(['utilisateur_id' => (int) $client['id']]);
            $databaseReferences = [];
            foreach ($statement->fetchAll() as $row) {
                $reference = (string) $row['id'];
                if (!isset($databaseReferences[$reference])) {
                    $ordersByReference[$reference] = [
                        'id' => $reference,
                        'client_id' => (int) $row['client_id'],
                        'created_at' => $row['created_at'],
                        'total' => (float) $row['total'],
                        'statut' => $row['statut'],
                        'mode_paiement' => $row['mode_paiement'],
                        'articles' => [],
                    ];
                    $databaseReferences[$reference] = true;
                }
                if ($row['article_nom'] !== null) {
                    $ordersByReference[$reference]['articles'][] = [
                        'nom' => $row['article_nom'],
                        'prix_unitaire' => (float) $row['article_prix'],
                        'quantite' => (int) $row['article_quantite'],
                    ];
                }
            }

            $orders = array_values($ordersByReference);
            usort(
                $orders,
                static fn (array $left, array $right): int =>
                    (strtotime((string) ($right['created_at'] ?? '')) ?: 0)
                    <=> (strtotime((string) ($left['created_at'] ?? '')) ?: 0)
            );
        }

        $this->renderPage('profil', $showOrders ? 'Mon profil et mes commandes' : 'Mon compte', [
            'client' => $client,
            'commandes' => $orders,
            'showOrders' => $showOrders,
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    private function saveProfile(string $returnTo): void
    {
        if (!$this->requireCsrf($returnTo)) {
            return;
        }
        if (!$this->requireClient($returnTo)) {
            return;
        }

        $name = $this->postString('nom');
        $contact = $this->postString('contact');
        $address = $this->postString('adresse');
        $oldPassword = $this->postRawString('ancien_mot_de_passe');
        $newPassword = $this->postRawString('nouveau_mot_de_passe');
        $passwordConfirmation = $this->postRawString('confirmation_mot_de_passe');
        $oldInput = ['nom' => $name, 'contact' => $contact, 'adresse' => $address];

        if (
            $name === ''
            || $contact === ''
            || $address === ''
            || strlen($name) > 120
            || strlen($contact) > 40
            || strlen($address) > 500
        ) {
            $this->setFlash('error', 'Le nom, le contact et l’adresse de livraison sont obligatoires.', $oldInput);
            Flight::redirect($returnTo, 303);
            return;
        }

        $client = $this->currentClient();
        $clientId = filter_var($client['id'] ?? null, FILTER_VALIDATE_INT);
        $accountStatement = $this->pdo->prepare(
            'SELECT mot_de_passe FROM utilisateurs WHERE id = :id LIMIT 1'
        );
        $accountStatement->execute(['id' => $clientId === false ? 0 : $clientId]);
        $account = $accountStatement->fetch();

        if ($clientId === false || $account === false) {
            $_SESSION = [];
            $this->setFlash('error', 'Votre session a expiré. Veuillez vous reconnecter.');
            Flight::redirect('/connexion', 303);
            return;
        }

        $changingPassword = $oldPassword !== '' || $newPassword !== '' || $passwordConfirmation !== '';
        $passwordHash = (string) $account['mot_de_passe'];
        if ($changingPassword) {
            if (
                $oldPassword === ''
                || !password_verify($oldPassword, $passwordHash)
            ) {
                $this->setFlash('error', 'Le mot de passe actuel est incorrect.', $oldInput);
                Flight::redirect($returnTo, 303);
                return;
            }
            if (
                strlen($newPassword) < 8
                || strlen($newPassword) > 72
                || $newPassword !== $passwordConfirmation
            ) {
                $this->setFlash('error', 'Le nouveau mot de passe doit contenir entre 8 et 72 octets et les deux saisies doivent correspondre.', $oldInput);
                Flight::redirect($returnTo, 303);
                return;
            }
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        $updateStatement = $this->pdo->prepare(
            'UPDATE utilisateurs
             SET nom = :nom, telephone = :telephone, adresse_livraison = :adresse,
                 mot_de_passe = :mot_de_passe
             WHERE id = :id'
        );
        $updateStatement->execute([
            'nom' => $name,
            'telephone' => $contact,
            'adresse' => $address,
            'mot_de_passe' => $passwordHash,
            'id' => $clientId,
        ]);

        $_SESSION['client']['nom'] = $name;
        $_SESSION['client']['contact'] = $contact;
        $_SESSION['client']['adresse'] = $address;
        $this->setFlash('success', 'Votre profil a été mis à jour.');
        Flight::redirect($returnTo, 303);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cartItems(): array
    {
        $items = [];
        foreach ($this->sessionCart() as $productId => $quantity) {
            $product = $this->findProduct((int) $productId);
            $unitPrice = $product === null ? 0.0 : (float) $product['prix_final'];
            $items[] = [
                'produit_id' => (int) $productId,
                'produit' => $product,
                'quantite' => $quantity,
                'prix_unitaire' => $unitPrice,
                'sous_total' => round($unitPrice * $quantity, 2),
            ];
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function checkoutItems(): array
    {
        $directPurchase = $_SESSION['achat_direct'] ?? null;
        if (
            is_array($directPurchase)
            && isset($directPurchase['produit_id'], $directPurchase['quantite'])
            && is_int($directPurchase['produit_id'])
            && is_int($directPurchase['quantite'])
        ) {
            $product = $this->findProduct($directPurchase['produit_id']);
            if ($product === null) {
                return [[
                    'produit_id' => $directPurchase['produit_id'],
                    'produit' => null,
                    'quantite' => $directPurchase['quantite'],
                    'prix_unitaire' => 0.0,
                    'sous_total' => 0.0,
                ]];
            }

            $unitPrice = (float) $product['prix_final'];
            return [[
                'produit_id' => $directPurchase['produit_id'],
                'produit' => $product,
                'quantite' => $directPurchase['quantite'],
                'prix_unitaire' => $unitPrice,
                'sous_total' => round($unitPrice * $directPurchase['quantite'], 2),
            ]];
        }

        return $this->cartItems();
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function itemsTotal(array $items): float
    {
        return round(array_sum(array_column($items, 'sous_total')), 2);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function hasUnavailableProducts(array $items): bool
    {
        foreach ($items as $item) {
            if ($item['produit'] === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, int>
     */
    private function sessionCart(): array
    {
        $cart = $_SESSION['panier'] ?? [];
        if (!is_array($cart)) {
            return [];
        }

        $validCart = [];
        foreach ($cart as $productId => $quantity) {
            $validId = filter_var((string) $productId, FILTER_VALIDATE_INT);
            if (
                $validId !== false
                && $validId > 0
                && is_int($quantity)
                && $quantity > 0
                && $quantity <= self::MAX_QUANTITY
            ) {
                $validCart[$validId] = $quantity;
            }
        }

        return $validCart;
    }

    /**
     * @return array{id: int, nom: string, type: string, prix: float, promo: int, prix_final: float}|null
     */
    private function findProduct(int $id): ?array
    {
        foreach ($this->loadProducts() as $product) {
            if ($product['id'] === $id) {
                return $product;
            }
        }

        return null;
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
        $products = $statement->fetchAll();

        foreach ($products as &$product) {
            $product['id'] = (int) $product['id'];
            $product['prix'] = (float) $product['prix'];
            $product['promo'] = (int) $product['promo'];
            $product['prix_final'] = round($product['prix'] * (1 - $product['promo'] / 100), 2);
            $product['stock'] = (int) $product['stock'];
            $product['image_path'] = $this->productImagePath($product['image_path']);
        }
        unset($product);

        return $products;
    }

    /**
     * @return array{id: int|string, nom: string, email: string, contact: string, adresse: string, role: string}|null
     */
    private function currentClient(): ?array
    {
        $client = $_SESSION['client'] ?? null;

        return is_array($client) && isset($client['id'], $client['email'], $client['role']) ? $client : null;
    }

    private function safeLocalPath(mixed $path): string
    {
        if (!is_string($path) || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '/profil';
        }

        return $path;
    }

    private function homeForRole(string $role): string
    {
        return match ($role) {
            'utilisateur' => '/admin/commandes',
            'gestionnaire', 'admin' => '/admin',
            default => '/profil',
        };
    }
}
