<?php

declare(strict_types=1);

final class ClientController extends BaseController
{
    public function __construct(array $config, PDO $pdo)
    {
        parent::__construct($config, $pdo);
        $this->userModel = new UserModel($pdo);
        $this->cartModel = new CartModel();
        $this->productModel = new ProductModel($pdo);
    }

    private UserModel $userModel;
    private CartModel $cartModel;
    private ProductModel $productModel;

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

        try {
            $user = $this->userModel->create($name, $email, $telephone, $address, $password);
            // Auto-login after registration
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

            if ($account !== false) {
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

                $this->setFlash('success', 'Votre compte client est créé. Vous pouvez maintenant vous connecter.');
                Flight::redirect('/connexion', 303);
            }
        } catch (\PDOException $exception) {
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

        $account = $this->userModel->findByEmail($email);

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
        $items = $this->cartModel->getItems();
        $formattedItems = [];

        foreach ($items as $productId => $quantity) {
            $product = $this->productModel->findById((int) $productId);
            $unitPrice = $product === null ? 0.0 : (float) $product['prix_final'];
            $formattedItems[] = [
                'produit_id' => (int) $productId,
                'produit' => $product,
                'quantite' => $quantity,
                'prix_unitaire' => $unitPrice,
                'sous_total' => round($unitPrice * $quantity, 2),
            ];
        }

        $this->renderPage('panier', 'Mon panier', [
            'articles' => $formattedItems,
            'total' => $this->itemsTotal($formattedItems),
            'checkoutEnabled' => $formattedItems !== [] && !$this->hasUnavailableProducts($formattedItems),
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
        $product = $productId === null ? null : $this->productModel->findById((int) $productId);

        if ($product === null || $quantity === null || $quantity > 99) {
            $this->setFlash('error', 'Choisissez un produit existant et une quantité comprise entre 1 et 99.', [
                'produit_id' => (string) ($productId ?? ''),
                'quantite' => $this->postString('quantite'),
            ]);
            Flight::redirect($product === null ? '/' : '/produits/' . $productId, 303);
            return;
        }

        $this->cartModel->add($productId, $product['nom'], (float) $product['prix_final'], $quantity);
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

        if (
            $productId === null
            || $quantity === null
            || $quantity > 99
            || !isset($_SESSION['panier'][$productId])
            || $this->productModel->findById((int) $productId) === null
        ) {
            $this->setFlash('error', 'Vérifiez le produit et indiquez une quantité comprise entre 1 et 99.', [
                'produit_id' => (string) ($productId ?? ''),
                'quantite' => $this->postString('quantite'),
            ]);
            Flight::redirect('/panier', 303);
            return;
        }

        $this->cartModel->update($productId, $quantity);
        $this->setFlash('success', 'La quantité du panier a été mise à jour.');
        Flight::redirect('/panier', 303);
    }

    public function removeFromCart(): void
    {
        if (!$this->requireCsrf('/panier')) {
            return;
        }

        $productId = $this->postPositiveInteger('produit_id');

        if (
            $productId === null
            || !isset($_SESSION['panier'][$productId])
            || $this->postString('confirmer') !== 'oui'
        ) {
            $this->setFlash('error', 'Confirmez la suppression de l\'article sélectionné.');
            Flight::redirect('/panier', 303);
            return;
        }

        $this->cartModel->remove($productId);
        $this->setFlash('success', 'L\'article a été supprimé du panier.');
        Flight::redirect('/panier', 303);
    }

    public function buyNow(): void
    {
        if (!$this->requireCsrf('/')) {
            return;
        }
        $productId = $this->postPositiveInteger('produit_id');
        $quantity = $this->postPositiveInteger('quantite');
        $product = $productId === null ? null : $this->productModel->findById((int) $productId);

        if (
            $product === null
            || $quantity === null
            || $quantity > 99
        ) {
            $productExists = $productId !== null && $product !== null;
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

        $cartItems = $this->cartModel->getItems();
        $articles = [];

        foreach ($cartItems as $productId => $quantity) {
            $product = $this->productModel->findById((int) $productId);
            if ($product === null) {
                $articles = [];
                break;
            }
            $articles[] = [
                'produit_id' => (int) $productId,
                'produit' => $product,
                'quantite' => $quantity,
                'prix_unitaire' => (float) $product['prix_final'],
                'sous_total' => round((float) $product['prix_final'] * $quantity, 2),
            ];
        }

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

        $cartItems = $this->cartModel->getItems();
        $articles = [];

        foreach ($cartItems as $productId => $quantity) {
            $product = $this->productModel->findById((int) $productId);
            if ($product === null) {
                $articles = [];
                break;
            }
            $articles[] = [
                'produit_id' => (int) $productId,
                'produit' => $product,
                'quantite' => $quantity,
                'prix_unitaire' => (float) $product['prix_final'],
                'sous_total' => round((float) $product['prix_final'] * $quantity, 2),
            ];
        }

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

        // Use OrderModel to create the order
        $orderModel = new OrderModel(
            $this->pdo,
            $this->config['paths']['orders'] ?? 'orders.json'
        );

        $reference = $orderModel->create(
            (int) $client['id'],
            $paymentMethod,
            $paymentReference === '' ? null : $paymentReference,
            $articles,
            (float) $this->itemsTotal($articles)
        );

        // Clear cart
        $this->cartModel->clear();

        // Remove direct purchase session
        unset($_SESSION['achat_direct']);

        $this->setFlash('success', 'Commande ' . $reference . ' enregistrée. Elle est en attente de traitement.');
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
            $orderModel = new OrderModel(
                $this->pdo,
                $this->config['paths']['orders'] ?? 'orders.json'
            );

            $allOrders = $orderModel->listAll('client');

            $clientOrders = array_filter($allOrders, fn ($order) => (int) ($order['client_id'] ?? 0) === (int) $client['id']);

            $orders = array_values($clientOrders);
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

    private function itemsTotal(array $items): float
    {
        return round(array_sum(array_column($items, 'sous_total')), 2);
    }

    private function hasUnavailableProducts(array $items): bool
    {
        foreach ($items as $item) {
            if ($item['produit'] === null) {
                return true;
            }
        }
        return false;
    }
}