<?php

declare(strict_types=1);

final class ClientController extends BaseController
{
    private UserModel $userModel;
    private CartModel $cartModel;
    private ProductModel $productModel;
    private EmailVerificationModel $emailVerificationModel;
    private PasswordResetModel $passwordResetModel;

    public function __construct(array $config, PDO $pdo)
    {
        parent::__construct($config, $pdo);
        $this->userModel = new UserModel($pdo);
        $this->cartModel = new CartModel();
        $this->productModel = new ProductModel($pdo);
        $this->emailVerificationModel = new EmailVerificationModel($pdo);
        $this->passwordResetModel = new PasswordResetModel($pdo);
    }

    private function sendVerificationMail(int $userId, string $targetEmail, string $purpose): void
    {
        $rawToken = $this->emailVerificationModel->createToken($userId, $targetEmail, $purpose);
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
        $verifyUrl = $scheme . '://' . $host . '/verifier-email?token=' . urlencode($rawToken);

        $logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0777, true);
        }

        $entry = sprintf(
            "[%s] TO: %s | PURPOSE: %s | VERIFY_URL: %s\n",
            gmdate('Y-m-d H:i:s'),
            $targetEmail,
            $purpose,
            $verifyUrl
        );
        file_put_contents($logDir . DIRECTORY_SEPARATOR . 'mails.log', $entry, FILE_APPEND | LOCK_EX);
    }

    public function verifyEmail(): void
    {
        $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
        $verified = $this->emailVerificationModel->verifyToken($token);

        if ($verified === null) {
            $this->setFlash('error', 'Ce lien de vérification est invalide ou a expiré.');
            Flight::redirect('/connexion', 303);
            return;
        }

        if (
            isset($_SESSION['client']['id'])
            && (int) $_SESSION['client']['id'] === (int) $verified['utilisateur_id']
        ) {
            if ($verified['purpose'] === 'change_email') {
                $_SESSION['client']['email'] = (string) $verified['target_email'];
            }
            $_SESSION['client']['email_verified'] = true;
        }

        $this->setFlash('success', 'Votre adresse e-mail est maintenant vérifiée.');
        Flight::redirect('/profil', 303);
    }

    public function resendVerification(): void
    {
        if (!$this->requireCsrf('/profil')) {
            return;
        }

        $client = $this->authenticatedIdentity();
        if (!is_array($client) || !isset($client['id'], $client['email'])) {
            $this->setFlash('error', 'Connectez-vous pour renvoyer le lien de vérification.');
            Flight::redirect('/connexion', 303);
            return;
        }

        $user = $this->userModel->findById((int) $client['id']);
        if ($user === null) {
            $this->setFlash('error', 'Compte introuvable.');
            Flight::redirect('/connexion', 303);
            return;
        }

        $this->sendVerificationMail((int) $user['id'], (string) $user['email'], 'register');
        $this->setFlash('success', 'Un nouveau lien de vérification a été envoyé.');
        Flight::redirect('/profil', 303);
    }

    private function currentClient(): ?array
    {
        $client = $_SESSION['client'] ?? null;

        return is_array($client) && isset($client['id'], $client['email'], $client['role']) ? $client : null;
    }

    private function ensureVerifiedEmailForOrder(int $userId): bool
    {
        if ($this->emailVerificationModel->isUserEmailVerified($userId)) {
            return true;
        }

        $this->setFlash(
            'error',
            'Veuillez vérifier votre adresse e-mail avant de valider une commande (consultez les logs e-mail ou demandez un renvoi depuis votre profil).'
        );
        Flight::redirect('/profil', 303);

        return false;
    }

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

        $fieldErrors = [];
        if ($name === '' || strlen($name) > 120) {
            $fieldErrors['nom'] = 'Saisissez un nom de 1 à 120 caractères.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 180) {
            $fieldErrors['email'] = 'Saisissez une adresse e-mail valide.';
        }
        if (strlen($telephone) > 40) {
            $fieldErrors['telephone'] = 'Le téléphone ne peut pas dépasser 40 caractères.';
        }
        if ($address === '' || strlen($address) > 65535) {
            $fieldErrors['adresse'] = 'Saisissez une adresse de livraison.';
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            $fieldErrors['mot_de_passe'] = 'Le mot de passe doit contenir 8 à 72 octets.';
        }
        if ($password !== $confirmation) {
            $fieldErrors['confirmation_mot_de_passe'] = 'Les deux mots de passe ne correspondent pas.';
        }
        if ($fieldErrors !== []) {
            $this->setFlash(
                'error',
                'Vérifiez les champs : nom, adresse e-mail valide, adresse de livraison et mot de passe (8 à 72 octets, confirmation identique).',
                $oldInput,
                $fieldErrors
            );
            Flight::redirect('/inscription', 303);
            return;
        }

        try {
            $this->userModel->create($name, $email, $telephone, $address, password_hash($password, PASSWORD_DEFAULT));
        } catch (\PDOException $exception) {
            if (
                ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062)
                || str_contains(strtolower($exception->getMessage()), 'unique constraint failed')
            ) {
                $this->setFlash(
                    'error',
                    'Cette adresse e-mail est déjà associée à un compte.',
                    $oldInput,
                    ['email' => 'Cette adresse e-mail est déjà utilisée.'],
                    ['email' => 'Cette adresse e-mail est déjà utilisée.']
                );
                Flight::redirect('/inscription', 303);
                return;
            }
            throw $exception;
        }

        $createdUser = $this->userModel->findByEmail($email);
        if ($createdUser !== null) {
            $this->sendVerificationMail((int) $createdUser['id'], $email, 'register');
        }

        $this->setFlash('success', 'Votre compte client est créé. Vérifiez votre adresse e-mail via le lien envoyé avant de commander.');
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

        $account = $this->userModel->findByEmail($email);

        if (
            is_array($account)
            && in_array($account['role'], ['client', 'utilisateur', 'gestionnaire', 'admin'], true)
            && (!in_array($account['role'], ['client', 'utilisateur'], true) || $account['client_id'] !== null)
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

        $this->setFlash(
            'error',
            'Adresse e-mail ou mot de passe incorrect.',
            ['email' => $email],
            [
                'email' => 'Vérifiez les identifiants saisis.',
                'mot_de_passe' => 'Vérifiez les identifiants saisis.',
            ]
        );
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
            $this->setFlash(
                'error',
                'Choisissez un produit existant et une quantité comprise entre 1 et 99.',
                [
                    'produit_id' => (string) ($productId ?? ''),
                    'quantite' => $this->postString('quantite'),
                ],
                ['quantite' => 'La quantité doit être comprise entre 1 et 99.']
            );
            Flight::redirect($product === null ? '/' : '/produits/' . $productId, 303);
            return;
        }

        $this->cartModel->add($productId, $quantity);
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
            $this->setFlash(
                'error',
                'Vérifiez le produit et indiquez une quantité comprise entre 1 et 99.',
                [
                    'produit_id' => (string) ($productId ?? ''),
                    'quantite' => $this->postString('quantite'),
                ],
                ['quantite' => 'La quantité doit être comprise entre 1 et 99.']
            );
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
            $this->setFlash(
                'error',
                'Choisissez un produit existant et une quantité comprise entre 1 et 99.',
                [
                    'produit_id' => (string) ($productId ?? ''),
                    'quantite' => $this->postString('quantite'),
                ],
                ['quantite' => 'La quantité doit être comprise entre 1 et 99.']
            );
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

        $client = $this->currentClient();
        if ($client === null || !$this->ensureVerifiedEmailForOrder((int) $client['id'])) {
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
            'client' => $client,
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

        $client = $this->currentClient();
        if ($client === null || !$this->ensureVerifiedEmailForOrder((int) $client['id'])) {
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
            $fieldErrors = [];
            if (!in_array($paymentMethod, ['mobile_money', 'cash'], true)) {
                $fieldErrors['mode_paiement'] = 'Choisissez un mode de paiement.';
            }
            if (strlen($paymentReference) > 100) {
                $fieldErrors['reference_paiement'] = 'La référence ne peut pas dépasser 100 caractères.';
            }
            $this->setFlash(
                'error',
                'Vérifiez les champs signalés.',
                [
                    'mode_paiement' => $paymentMethod,
                    'reference_paiement' => $paymentReference,
                ],
                $fieldErrors
            );
            Flight::redirect('/commande', 303);
            return;
        }

        if (trim((string) ($client['adresse'] ?? '')) === '') {
            $this->setFlash('error', 'Ajoutez une adresse de livraison dans votre profil avant de commander.');
            Flight::redirect('/profil', 303);
            return;
        }

        $orderModel = new OrderModel($this->pdo);

        try {
            $reference = $orderModel->create(
                (int) $client['id'],
                $paymentMethod,
                $paymentReference === '' ? null : $paymentReference,
                $articles
            );
        } catch (DomainException $exception) {
            $this->setFlash('error', $exception->getMessage());
            Flight::redirect('/panier', 303);
            return;
        }

        if (isset($_SESSION['achat_direct'])) {
            unset($_SESSION['achat_direct']);
        } else {
            $this->cartModel->clear();
        }

        $this->setFlash('success', 'Commande ' . $reference . ' enregistrée. Elle est en attente de traitement.');
        Flight::redirect('/profil', 303);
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
        $email = strtolower($this->postString('email'));
        $contact = $this->postString('contact');
        $address = $this->postString('adresse');
        $oldPassword = $this->postRawString('ancien_mot_de_passe');
        $newPassword = $this->postRawString('nouveau_mot_de_passe');
        $passwordConfirmation = $this->postRawString('confirmation_mot_de_passe');
        $oldInput = [
            'nom' => $name,
            'email' => $email,
            'contact' => $contact,
            'adresse' => $address,
        ];

        $fieldErrors = [];
        if ($name === '' || strlen($name) > 120) {
            $fieldErrors['nom'] = 'Saisissez un nom de 1 à 120 caractères.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 180) {
            $fieldErrors['email'] = 'Saisissez une adresse e-mail valide.';
        }
        if ($contact === '' || strlen($contact) > 40) {
            $fieldErrors['contact'] = 'Saisissez un contact de 1 à 40 caractères.';
        }
        if ($address === '' || strlen($address) > 500) {
            $fieldErrors['adresse'] = 'Saisissez une adresse de livraison valide.';
        }
        if ($fieldErrors !== []) {
            $this->setFlash(
                'error',
                'Vérifiez les champs signalés.',
                $oldInput,
                $fieldErrors
            );
            Flight::redirect($returnTo, 303);
            return;
        }

        $client = $this->currentClient();
        $clientId = filter_var($client['id'] ?? null, FILTER_VALIDATE_INT);
        $accountStatement = $this->pdo->prepare(
            'SELECT email, mot_de_passe, email_verified_at FROM utilisateurs
             WHERE id = :id AND deleted_at IS NULL LIMIT 1'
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
                $this->setFlash(
                    'error',
                    'Le mot de passe actuel est incorrect.',
                    $oldInput,
                    ['ancien_mot_de_passe' => 'Vérifiez votre mot de passe actuel.']
                );
                Flight::redirect($returnTo, 303);
                return;
            }
            if (
                strlen($newPassword) < 8
                || strlen($newPassword) > 72
                || $newPassword !== $passwordConfirmation
            ) {
                $passwordErrors = [];
                if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
                    $passwordErrors['nouveau_mot_de_passe'] = 'Le mot de passe doit contenir 8 à 72 octets.';
                }
                if ($newPassword !== $passwordConfirmation) {
                    $passwordErrors['confirmation_mot_de_passe'] = 'Les deux mots de passe ne correspondent pas.';
                }
                $this->setFlash(
                    'error',
                    'Vérifiez les champs signalés.',
                    $oldInput,
                    $passwordErrors
                );
                Flight::redirect($returnTo, 303);
                return;
            }
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        $currentEmail = strtolower((string) $account['email']);
        $emailToSave = $currentEmail;
        $emailChangeRequested = false;

        if ($email !== $currentEmail) {
            $existingUser = $this->userModel->findByEmail($email);
            if ($existingUser !== null && (int) $existingUser['id'] !== (int) $clientId) {
                $this->setFlash(
                    'error',
                    'Cette adresse e-mail est déjà associée à un compte.',
                    $oldInput,
                    ['email' => 'Cette adresse e-mail est déjà utilisée.']
                );
                Flight::redirect($returnTo, 303);
                return;
            }
            $emailChangeRequested = true;
            $this->sendVerificationMail((int) $clientId, $email, 'change_email');
        }

        $updateStatement = $this->pdo->prepare(
            'UPDATE utilisateurs
             SET nom = :nom, email = :email, telephone = :telephone,
                 adresse_livraison = :adresse, mot_de_passe = :mot_de_passe,
                 date_modification = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );
        try {
            $updateStatement->execute([
                'nom' => $name,
                'email' => $emailToSave,
                'telephone' => $contact,
                'adresse' => $address,
                'mot_de_passe' => $passwordHash,
                'id' => $clientId,
            ]);
        } catch (PDOException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique constraint failed')) {
                $this->setFlash('error', 'Cette adresse e-mail est déjà associée à un compte.', $oldInput);
                Flight::redirect($returnTo, 303);
                return;
            }
            throw $exception;
        }

        $_SESSION['client']['nom'] = $name;
        $_SESSION['client']['email'] = $emailToSave;
        $_SESSION['client']['contact'] = $contact;
        $_SESSION['client']['adresse'] = $address;

        if ($emailChangeRequested) {
            $this->setFlash(
                'info',
                'Votre profil a été mis à jour. Votre adresse actuelle reste active jusqu\'à confirmation du lien envoyé à ' . $email . '.'
            );
        } else {
            $this->setFlash('success', 'Votre profil a été mis à jour.');
        }
        Flight::redirect($returnTo, 303);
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
            $product = $this->productModel->findById($directPurchase['produit_id']);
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
                'nom' => (string) $product['nom'],
                'quantite' => $directPurchase['quantite'],
                'prix_unitaire' => $unitPrice,
                'sous_total' => round($unitPrice * $directPurchase['quantite'], 2),
            ]];
        }

        $items = [];
        foreach ($this->cartModel->getItems() as $productId => $quantity) {
            $product = $this->productModel->findById((int) $productId);
            $unitPrice = $product === null ? 0.0 : (float) $product['prix_final'];
            $items[] = [
                'produit_id' => (int) $productId,
                'produit' => $product,
                'nom' => $product === null ? '' : (string) $product['nom'],
                'quantite' => $quantity,
                'prix_unitaire' => $unitPrice,
                'sous_total' => round($unitPrice * $quantity, 2),
            ];
        }

        return $items;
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
            $orderModel = new OrderModel($this->pdo);
            $orders = $orderModel->listForUser((int) $client['id']);
        }

        $this->renderPage('profil', $showOrders ? 'Mon profil et mes commandes' : 'Mon compte', [
            'client' => $client,
            'commandes' => $orders,
            'showOrders' => $showOrders,
            'emailVerified' => $this->emailVerificationModel->isUserEmailVerified((int) $client['id']),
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
            'utilisateur', 'client' => '/profil',
            'gestionnaire', 'admin' => '/admin',
            default => '/',
        };
    }

    public function forgotPasswordForm(): void
    {
        if ($this->currentClient() !== null) {
            Flight::redirect($this->homeForRole($this->currentClient()['role']), 303);
            return;
        }

        $this->renderPage('mot_de_passe_oublie', 'Mot de passe oublié', [
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function sendResetLink(): void
    {
        if (!$this->requireCsrf('/mot-de-passe-oublie')) {
            return;
        }

        $email = strtolower($this->postString('email'));
        $genericMessage = 'Si un compte est associé à cette adresse e-mail, un lien de réinitialisation vient d\'être envoyé.';

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->setFlash(
                'error',
                'Saisissez une adresse e-mail valide.',
                ['email' => $email],
                ['email' => 'Adresse e-mail invalide.']
            );
            Flight::redirect('/mot-de-passe-oublie', 303);
            return;
        }

        $user = $this->userModel->findByEmail($email);
        if ($user !== null) {
            $rawToken = $this->passwordResetModel->createTokenForUser((int) $user['id']);
            if ($rawToken !== null) {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
                $resetUrl = $scheme . '://' . $host . '/reinitialiser-mot-de-passe?token=' . urlencode($rawToken);

                $logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
                if (!is_dir($logDir)) {
                    mkdir($logDir, 0777, true);
                }
                $entry = sprintf(
                    "[%s] TO: %s | RESET_URL: %s | EXPIRES_IN: 30min\n",
                    gmdate('Y-m-d H:i:s'),
                    $email,
                    $resetUrl
                );
                file_put_contents($logDir . DIRECTORY_SEPARATOR . 'mails.log', $entry, FILE_APPEND | LOCK_EX);
            }
        }

        $this->setFlash('success', $genericMessage);
        Flight::redirect('/mot-de-passe-oublie', 303);
    }

    public function resetPasswordForm(): void
    {
        $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
        $valid = $this->passwordResetModel->findValidToken($token);

        if ($valid === null) {
            $this->setFlash('error', 'Ce lien de réinitialisation est invalide, expiré ou déjà utilisé.');
            Flight::redirect('/mot-de-passe-oublie', 303);
            return;
        }

        $this->renderPage('reinitialiser_mot_de_passe', 'Nouveau mot de passe', [
            'token' => $token,
            'email' => (string) $valid['email'],
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function resetPassword(): void
    {
        $token = $this->postRawString('token');
        if (!$this->requireCsrf('/reinitialiser-mot-de-passe?token=' . urlencode($token))) {
            return;
        }

        $password = $this->postRawString('mot_de_passe');
        $confirmation = $this->postRawString('confirmation_mot_de_passe');

        $errors = [];
        if (strlen($password) < 8 || strlen($password) > 72) {
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir 8 à 72 octets.';
        }
        if ($password !== $confirmation) {
            $errors['confirmation_mot_de_passe'] = 'Les deux mots de passe ne correspondent pas.';
        }

        if ($errors !== []) {
            $this->setFlash('error', 'Vérifiez les champs du nouveau mot de passe.', [], $errors);
            Flight::redirect('/reinitialiser-mot-de-passe?token=' . urlencode($token), 303);
            return;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!$this->passwordResetModel->consumeTokenAndUpdatePassword($token, $hash)) {
            $this->setFlash('error', 'Ce lien de réinitialisation est invalide, expiré ou déjà utilisé.');
            Flight::redirect('/mot-de-passe-oublie', 303);
            return;
        }

        $this->setFlash('success', 'Votre mot de passe a été mis à jour. Vous pouvez maintenant vous connecter.');
        Flight::redirect('/connexion', 303);
    }
}
