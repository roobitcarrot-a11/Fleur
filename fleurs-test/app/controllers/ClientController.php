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
        $this->auditLog = new AuditLogModel($pdo);
        $this->passwordResetModel = new PasswordResetModel($pdo);
        $this->emailVerificationModel = new EmailVerificationModel($pdo);
        $this->userPreferenceModel = new UserPreferenceModel($pdo);
    }


    private UserModel $userModel;
    private CartModel $cartModel;
    private ProductModel $productModel;

    private AuditLogModel $auditLog;
    private PasswordResetModel $passwordResetModel;
    private EmailVerificationModel $emailVerificationModel;
    private UserPreferenceModel $userPreferenceModel;
    private function currentClient(): ?array
    {
        $client = $_SESSION['client'] ?? null;

        return is_array($client) && isset($client['id'], $client['email'], $client['role']) ? $client : null;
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
            $account = $this->userModel->create($name, $email, $telephone, $address, password_hash($password, PASSWORD_DEFAULT));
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

        $_SESSION['pending_email_verification'] = ['id' => (int) $account['id'], 'email' => $email];
        $this->sendVerificationLink($account, true);
        $this->setFlash('success', 'Votre compte est créé. Vérifiez votre adresse e-mail avant de vous connecter.');
        Flight::redirect('/verification-email', 303);
    }

    public function emailVerificationForm(): void
    {
        $developmentUrl = $_SESSION['development_verification_url'] ?? null;
        $developmentMessage = $_SESSION['development_verification_message'] ?? null;
        unset($_SESSION['development_verification_url'], $_SESSION['development_verification_message']);
        $this->renderPage('verification_email', 'Vérifier votre adresse e-mail', [
            'email' => (string) ($_SESSION['pending_email_verification']['email'] ?? ''),
            'developmentVerificationUrl' => is_string($developmentUrl) ? $developmentUrl : null,
            'developmentVerificationMessage' => is_string($developmentMessage) ? $developmentMessage : null,
        ]);
    }

    public function resendEmailVerification(): void
    {
        if (!$this->requireCsrf('/verification-email')) {
            return;
        }

        $email = strtolower($this->postString('email'));
        if ($email === '') {
            $email = strtolower((string) ($_SESSION['pending_email_verification']['email'] ?? ''));
        }
        $host = strtolower((string) parse_url('http://' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
        $local = PHP_SAPI === 'cli-server' || getenv('APP_ENV') === 'development'
            || in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.localhost');
        unset($_SESSION['development_verification_message']);

        try {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 180) {
                $account = $this->userModel->findByEmail($email);
                if ($account !== null && $account['role'] === 'client' && $account['email_verified_at'] === null) {
                    $_SESSION['pending_email_verification'] = ['id' => (int) $account['id'], 'email' => $email];
                    $this->sendVerificationLink($account, true);
                }
            }
        } catch (Throwable $exception) {
            error_log('Renvoi du lien de vérification impossible : ' . $exception->getMessage());
            if ($local) {
                $_SESSION['development_verification_message'] = 'Erreur locale : ' . $exception->getMessage();
            }
        }

        $this->setFlash('success', 'Si cette adresse correspond à un compte client non vérifié, un nouveau lien a été préparé ou envoyé.');
        Flight::redirect('/verification-email', 303);
    }

    public function verifyEmail(): void
    {
        $token = $this->queryString('token');
        try {
            $changeResult = $this->emailVerificationModel->confirmEmailChange($token);
            if ($changeResult === 'verified') {
                $identity = $_SESSION['client'] ?? null;
                if (is_array($identity) && isset($identity['id'])) {
                    $updatedAccount = $this->userModel->findById((int) $identity['id']);
                    if ($updatedAccount !== null) {
                        $_SESSION['client']['email'] = (string) $updatedAccount['email'];
                    }
                }
                unset($_SESSION['development_email_change_url']);
                $this->setFlash('success', 'Votre nouvelle adresse e-mail est confirmée et remplace maintenant l’ancienne.');
                Flight::redirect('/profil', 303);
                return;
            }
            if ($changeResult === 'taken') {
                $this->setFlash('error', 'Cette adresse e-mail a été prise entre-temps. Demandez un nouveau changement avec une autre adresse.');
                Flight::redirect('/profil', 303);
                return;
            }

            if ($this->emailVerificationModel->verifyToken($token)) {
                unset($_SESSION['pending_email_verification'], $_SESSION['development_verification_url']);
                $this->setFlash('success', 'Votre adresse e-mail est vérifiée. Vous pouvez maintenant vous connecter.');
                Flight::redirect('/connexion', 303);
                return;
            }
        } catch (Throwable $exception) {
            error_log('Vérification de courriel impossible : ' . $exception->getMessage());
        }

        $this->setFlash('error', 'Ce lien de vérification est invalide, expiré ou déjà utilisé. Demandez-en un nouveau.');
        Flight::redirect('/verification-email', 303);
    }

    private function sendVerificationLink(array $account, bool $enforceRateLimit): void
    {
        $token = $this->emailVerificationModel->createToken((int) $account['id'], $enforceRateLimit);
        if ($token === null) {
            $_SESSION['development_verification_message'] = 'Trop de demandes. Réessayez dans 15 minutes.';
            return;
        }

        $baseUrl = rtrim((string) ($this->config['base_url'] ?? ''), '/');
        if ($baseUrl === '') {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            if (!preg_match('/^[A-Za-z0-9.:[\]-]+$/', $host)) {
                $host = 'localhost';
            }
            $scheme = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
            $baseUrl = $scheme . '://' . $host;
        }
        $url = $baseUrl . '/verifier-email?token=' . rawurlencode($token);
        $hostName = strtolower((string) parse_url('http://' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
        $local = PHP_SAPI === 'cli-server' || getenv('APP_ENV') === 'development'
            || in_array($hostName, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($hostName, '.localhost');
        if ($local) {
            $_SESSION['development_verification_url'] = $url;
        }
        $message = "Bonjour {$account['nom']},\n\nConfirmez votre adresse e-mail dans les 24 heures en ouvrant ce lien :\n{$url}\n\nSi vous n’êtes pas à l’origine de cette demande, ignorez ce message.";
        $from = str_replace(["\r", "\n"], '', (string) ($this->config['mail_from'] ?? 'no-reply@localhost'));
        // Le serveur PHP local n'a généralement pas de sendmail : conserver le lien
        // dans la session pour l'afficher dans la page, sans appeler mail().
        if ($local) {
            return;
        }

        try {
            if (
                !mail(
                    (string) $account['email'],
                    'Vérification de votre adresse e-mail',
                    $message,
                    "From: {$from}\r\nContent-Type: text/plain; charset=UTF-8"
                )
            ) {
                error_log('Échec de l’envoi du courriel de vérification pour le compte ' . (int) $account['id']);
            }
        } catch (Throwable $exception) {
            error_log('Échec de l’envoi du courriel de vérification pour le compte ' . (int) $account['id'] . ' : ' . $exception->getMessage());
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

    public function preferencesForm(): void
    {
        if ($this->authenticatedIdentity() === null) {
            $_SESSION['return_after_login'] = '/preferences';
            $this->setFlash('info', 'Connectez-vous pour gérer vos préférences.');
            Flight::redirect('/connexion', 303);
            return;
        }

        $userId = (int) $_SESSION['client']['id'];
        $this->renderPage('preferences', t('preferences.title'), [
            'preferences' => $this->userPreferenceModel->find($userId),
        ]);
    }

    public function savePreferences(): void
    {
        if (!$this->requireCsrf('/preferences')) {
            return;
        }
        if ($this->authenticatedIdentity() === null) {
            Flight::redirect('/connexion', 303);
            return;
        }

        $language = $this->postString('langue');
        if (!in_array($language, ['fr', 'en'], true)) {
            $this->setFlash('error', 'Choisissez une langue proposée.');
            Flight::redirect('/preferences', 303);
            return;
        }

        $notificationsEnabled = $this->postString('notifications_active') === '1';
        $userId = (int) $_SESSION['client']['id'];
        $this->userPreferenceModel->save($userId, $language, $notificationsEnabled);
        $_SESSION['user_preferences'] = [
            'langue' => $language,
            'notifications_active' => $notificationsEnabled,
        ];
        $this->setFlash('success', t('preferences.saved'));
        Flight::redirect('/preferences', 303);
    }

    public function forgotPasswordForm(): void
    {
        $developmentResetUrl = $_SESSION['development_reset_url'] ?? null;
        $developmentResetMessage = $_SESSION['development_reset_message'] ?? null;
        unset($_SESSION['development_reset_url']);
        unset($_SESSION['development_reset_message']);
        $this->renderPage('mot_de_passe_oublie', 'Mot de passe oublié', [
            'oldInput' => $this->consumeOldInput(),
            'developmentResetUrl' => is_string($developmentResetUrl) ? $developmentResetUrl : null,
            'developmentResetMessage' => is_string($developmentResetMessage) ? $developmentResetMessage : null,
        ]);
    }

    public function requestPasswordReset(): void
    {
        if (!$this->requireCsrf('/mot-de-passe-oublie')) {
            return;
        }

        $email = strtolower($this->postString('email'));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 180) {
            $this->setFlash('error', 'Saisissez une adresse e-mail valide.', ['email' => $email]);
            Flight::redirect('/mot-de-passe-oublie', 303);
            return;
        }

        $developmentResetUrl = null;
        $requestHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $requestHostname = strtolower((string) parse_url('http://' . $requestHost, PHP_URL_HOST));
        $isLocalHost = in_array($requestHostname, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with($requestHostname, '.localhost');
        $localDevelopment = PHP_SAPI === 'cli-server'
            || getenv('APP_ENV') === 'development'
            || $isLocalHost;
        unset($_SESSION['development_reset_message']);
        try {
            $account = $this->userModel->findByEmail($email);
            if ($account !== null) {
                $token = $this->passwordResetModel->createToken((int) $account['id'], !$localDevelopment);
                if ($token !== null) {
                    $baseUrl = rtrim((string) ($this->config['base_url'] ?? ''), '/');
                    if ($baseUrl === '') {
                        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
                        if (!preg_match('/^[A-Za-z0-9.:[\]-]+$/', $host)) {
                            $host = 'localhost';
                        }
                        $scheme = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
                        $baseUrl = $scheme . '://' . $host;
                    }
                    $resetUrl = $baseUrl . '/reinitialiser-mot-de-passe?token=' . rawurlencode($token);
                    if ($localDevelopment) {
                        $developmentResetUrl = $resetUrl;
                    }
                    $message = "Bonjour {$account['nom']},\n\n"
                        . "Pour choisir un nouveau mot de passe, ouvrez ce lien dans les 30 minutes :\n"
                        . $resetUrl . "\n\nSi vous n’avez pas demandé cette réinitialisation, ignorez ce message.";
                    $from = str_replace(["\r", "\n"], '', (string) ($this->config['mail_from'] ?? 'no-reply@localhost'));
                    if (
                        !mail(
                            $email,
                            'Réinitialisation de votre mot de passe',
                            $message,
                            "From: {$from}\r\nContent-Type: text/plain; charset=UTF-8"
                        )
                    ) {
                        error_log('Échec de l’envoi du courriel de réinitialisation pour le compte ' . (int) $account['id']);
                    }
                }
            } elseif ($localDevelopment) {
                $_SESSION['development_reset_message'] = 'Cette adresse n’a pas été trouvée dans la base SQLite utilisée par le serveur.';
            }
        } catch (Throwable $exception) {
            error_log('Demande de réinitialisation impossible : ' . $exception->getMessage());
            if ($localDevelopment) {
                $_SESSION['development_reset_message'] = 'Erreur locale : ' . $exception->getMessage();
            }
        }

        if ($developmentResetUrl !== null) {
            $_SESSION['development_reset_url'] = $developmentResetUrl;
        } else {
            unset($_SESSION['development_reset_url']);
        }

        $this->setFlash(
            'success',
            'Si un compte correspond à cette adresse, un lien de réinitialisation lui a été envoyé.'
        );
        Flight::redirect('/mot-de-passe-oublie', 303);
    }

    public function resetPasswordForm(): void
    {
        $token = $this->queryString('token');
        if (!$this->passwordResetModel->isValid($token)) {
            $this->setFlash('error', 'Ce lien est invalide ou expiré. Demandez un nouveau lien.');
            Flight::redirect('/mot-de-passe-oublie', 303);
            return;
        }

        $this->renderPage('reinitialiser_mot_de_passe', 'Choisir un nouveau mot de passe', [
            'token' => $token,
        ]);
    }

    public function resetPassword(): void
    {
        if (!$this->requireCsrf('/mot-de-passe-oublie')) {
            return;
        }

        $token = $this->postString('token');
        $password = $this->postRawString('mot_de_passe');
        $confirmation = $this->postRawString('confirmation_mot_de_passe');
        if (strlen($password) < 8 || strlen($password) > 72 || $password !== $confirmation) {
            $this->setFlash('error', 'Le mot de passe doit contenir 8 à 72 octets et les deux saisies doivent correspondre.');
            Flight::redirect('/reinitialiser-mot-de-passe?token=' . rawurlencode($token), 303);
            return;
        }

        if (!$this->passwordResetModel->resetPassword($token, password_hash($password, PASSWORD_DEFAULT))) {
            $this->setFlash('error', 'Ce lien a déjà été utilisé ou a expiré. Demandez-en un nouveau.');
            Flight::redirect('/mot-de-passe-oublie', 303);
            return;
        }

        $this->setFlash('success', 'Votre mot de passe a été modifié. Vous pouvez vous connecter.');
        Flight::redirect('/connexion', 303);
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
            if ($account['role'] === 'client' && $account['email_verified_at'] === null) {
                session_regenerate_id(true);
                unset($_SESSION['csrf_token']);
                $_SESSION['pending_email_verification'] = ['id' => (int) $account['id'], 'email' => (string) $account['email']];
                $this->setFlash('info', 'Vérifiez votre adresse e-mail avant d’accéder à votre compte.');
                Flight::redirect('/verification-email', 303);
                return;
            }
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

        $this->auditLog->log(
            'CONNEXION_ECHOUEE',
            null,
            mb_substr($email, 0, 180),
            is_array($account) ? 'utilisateur' : null,
            is_array($account) ? (int) $account['id'] : null,
            null,
            null,
            is_array($account) ? 'mot_de_passe_incorrect' : 'email_inconnu'
        );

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

    public function requestEmailChange(): void
    {
        if (!$this->requireCsrf('/profil') || !$this->requireClient('/profil')) {
            return;
        }

        $newEmail = strtolower($this->postString('nouvelle_adresse_email'));
        $client = $this->currentClient();
        if (filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false || strlen($newEmail) > 180) {
            $this->setFlash('error', 'Saisissez une adresse e-mail valide.');
            Flight::redirect('/profil', 303);
            return;
        }
        if (strtolower((string) $client['email']) === $newEmail) {
            $this->setFlash('error', 'Cette adresse est déjà celle de votre compte.');
            Flight::redirect('/profil', 303);
            return;
        }

        try {
            $token = $this->emailVerificationModel->createEmailChangeToken((int) $client['id'], $newEmail);
            if ($token === null) {
                $this->setFlash('error', 'Trop de demandes de changement. Réessayez dans 15 minutes.');
                Flight::redirect('/profil', 303);
                return;
            }

            $baseUrl = rtrim((string) ($this->config['base_url'] ?? ''), '/');
            if ($baseUrl === '') {
                $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
                if (!preg_match('/^[A-Za-z0-9.:[\]-]+$/', $host)) {
                    $host = 'localhost';
                }
                $scheme = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
                $baseUrl = $scheme . '://' . $host;
            }
            $url = $baseUrl . '/verifier-email?token=' . rawurlencode($token);
            $hostName = strtolower((string) parse_url('http://' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
            $local = PHP_SAPI === 'cli-server' || getenv('APP_ENV') === 'development'
                || in_array($hostName, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($hostName, '.localhost');
            if ($local) {
                $_SESSION['development_email_change_url'] = $url;
            } else {
                $from = str_replace(["\r", "\n"], '', (string) ($this->config['mail_from'] ?? 'no-reply@localhost'));
                $body = "Bonjour {$client['nom']},\n\nPour confirmer votre nouvelle adresse e-mail, ouvrez ce lien dans les 24 heures :\n{$url}\n\nVotre adresse actuelle reste inchangée jusqu’à cette confirmation.";
                try {
                    if (
                        !mail(
                            $newEmail,
                            'Confirmez votre nouvelle adresse e-mail',
                            $body,
                            "From: {$from}\r\nContent-Type: text/plain; charset=UTF-8"
                        )
                    ) {
                        error_log('Échec de l’envoi du lien de changement d’adresse au compte ' . (int) $client['id']);
                    }
                } catch (Throwable $exception) {
                    error_log('Échec de l’envoi du lien de changement d’adresse : ' . $exception->getMessage());
                }
            }
            $this->setFlash('success', 'Un lien de confirmation a été préparé pour la nouvelle adresse. Votre adresse actuelle reste active jusque-là.');
        } catch (DomainException $exception) {
            $this->setFlash('error', $exception->getMessage());
        } catch (Throwable $exception) {
            error_log('Demande de changement d’adresse impossible : ' . $exception->getMessage());
            $this->setFlash('error', 'La demande de changement d’adresse n’a pas pu être enregistrée.');
        }

        Flight::redirect('/profil', 303);
    }

    public function cart(): void
    {
        // Visiting the cart means checkout must use its contents, not a stale
        // "buy now" item left in the session from an earlier product page.
        unset($_SESSION['achat_direct']);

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

        $this->cartModel->add($productId, $quantity);
        $this->setFlash('success', $product['nom'] . ' a été ajouté au panier.');
        Flight::redirect('/panier', 303);
    }

    public function updateCart(): void
    {
        if (!$this->requireCsrf('/panier')) {
            return;
        }

        // An explicit cart edit switches the checkout source back to the cart.
        unset($_SESSION['achat_direct']);

        $productId = $this->postPositiveInteger('produit_id');
        $quantity = $this->postPositiveInteger('quantite');

        if (
            $productId === null
            || $quantity === null
            || $quantity > 99
            || !isset($_SESSION['panier'][$productId])
        ) {
            if ($this->wantsJsonResponse()) {
                $this->sendJsonResponse(422, [
                    'ok' => false,
                    'type' => 'error',
                    'message' => 'Vérifiez le produit et indiquez une quantité comprise entre 1 et 99.',
                ]);
            }
            $this->setFlash('error', 'Vérifiez le produit et indiquez une quantité comprise entre 1 et 99.', [
                'produit_id' => (string) ($productId ?? ''),
                'quantite' => $this->postString('quantite'),
            ]);
            Flight::redirect('/panier', 303);
            return;
        }

        $product = $this->productModel->findById((int) $productId);
        if ($product === null) {
            if ($this->wantsJsonResponse()) {
                $this->sendJsonResponse(422, [
                    'ok' => false,
                    'type' => 'error',
                    'message' => 'Ce produit est indisponible.',
                ]);
            }
            $this->setFlash('error', 'Vérifiez le produit et indiquez une quantité comprise entre 1 et 99.', [
                'produit_id' => (string) $productId,
                'quantite' => $this->postString('quantite'),
            ]);
            Flight::redirect('/panier', 303);
            return;
        }

        $this->cartModel->update($productId, $quantity);
        if ($this->wantsJsonResponse()) {
            $items = [];
            foreach ($this->cartModel->getItems() as $itemProductId => $itemQuantity) {
                $itemProduct = $this->productModel->findById((int) $itemProductId);
                if ($itemProduct !== null) {
                    $items[] = [
                        'produit_id' => (int) $itemProductId,
                        'quantite' => $itemQuantity,
                        'prix_unitaire' => (float) $itemProduct['prix_final'],
                        'sous_total' => round((float) $itemProduct['prix_final'] * $itemQuantity, 2),
                    ];
                }
            }

            $this->sendJsonResponse(200, [
                'ok' => true,
                'type' => 'success',
                'message' => 'Quantité mise à jour.',
                'produit_id' => (int) $productId,
                'quantite' => $quantity,
                'sous_total' => round((float) $product['prix_final'] * $quantity, 2),
                'total' => $this->itemsTotal($items),
                'cart_count' => array_sum($this->cartModel->getItems()),
            ]);
        }

        $this->setFlash('success', 'La quantité du panier a été mise à jour.');
        Flight::redirect('/panier', 303);
    }

    public function removeFromCart(): void
    {
        if (!$this->requireCsrf('/panier')) {
            return;
        }

        unset($_SESSION['achat_direct']);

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

        $articles = $this->checkoutItems();
        if ($articles === [] || $this->hasUnavailableProducts($articles)) {
            $this->setFlash('info', 'Votre panier est vide ou contient un produit indisponible.');
            Flight::redirect('/panier', 303);
            return;
        }

        // A checkout token can be used for only one order submission.
        $_SESSION['order_submission_token'] = bin2hex(random_bytes(32));

        $this->renderPage('commande', 'Valider ma commande', [
            'articles' => $articles,
            'total' => $this->itemsTotal($articles),
            'client' => $this->currentClient(),
            'orderSubmissionToken' => $_SESSION['order_submission_token'],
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

        $submittedOrderToken = $_POST['order_token'] ?? null;
        $sessionOrderToken = $_SESSION['order_submission_token'] ?? null;
        if (
            !is_string($submittedOrderToken)
            || !is_string($sessionOrderToken)
            || !hash_equals($sessionOrderToken, $submittedOrderToken)
        ) {
            $this->setFlash('error', 'Ce formulaire de commande a déjà été envoyé ou a expiré. Vérifiez votre commande et réessayez.');
            Flight::redirect('/commande', 303);
            return;
        }

        // Consume before creating the order. PHP's session lock serializes requests
        // for this session, so a concurrent replay will see the token as consumed.
        unset($_SESSION['order_submission_token']);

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
            (float) $this->itemsTotal($articles),
            (int) $client['id']
        );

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
        $account = $clientId === false ? null : $this->userModel->findById((int) $clientId);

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

        $this->userModel->updateProfile((int) $clientId, $name, $contact, $address);
        if ($changingPassword) {
            $this->userModel->updatePassword((int) $clientId, $passwordHash);
        }

        $_SESSION['client']['nom'] = $name;
        $_SESSION['client']['contact'] = $contact;
        $_SESSION['client']['adresse'] = $address;
        $this->setFlash('success', 'Votre profil a été mis à jour.');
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
                return [
                    [
                        'produit_id' => $directPurchase['produit_id'],
                        'produit' => null,
                        'quantite' => $directPurchase['quantite'],
                        'prix_unitaire' => 0.0,
                        'sous_total' => 0.0,
                    ]
                ];
            }

            $unitPrice = (float) $product['prix_final'];
            return [
                [
                    'produit_id' => $directPurchase['produit_id'],
                    'nom' => (string) $product['nom'],
                    'produit' => $product,
                    'quantite' => $directPurchase['quantite'],
                    'prix_unitaire' => $unitPrice,
                    'sous_total' => round($unitPrice * $directPurchase['quantite'], 2),
                ]
            ];
        }

        $items = [];
        foreach ($this->cartModel->getItems() as $productId => $quantity) {
            $product = $this->productModel->findById((int) $productId);
            $unitPrice = $product === null ? 0.0 : (float) $product['prix_final'];
            $items[] = [
                'produit_id' => (int) $productId,
                'nom' => $product === null ? '' : (string) $product['nom'],
                'produit' => $product,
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
            $orderModel = new OrderModel(
                $this->pdo,
                $this->config['paths']['orders'] ?? 'orders.json'
            );

            $allOrders = $orderModel->listAll('client');

            $clientOrders = array_filter($allOrders, fn($order) => (int) ($order['client_id'] ?? 0) === (int) $client['id']);

            $orders = array_values($clientOrders);
            usort(
                $orders,
                static fn(array $left, array $right): int =>
                    (strtotime((string) ($right['created_at'] ?? '')) ?: 0)
                    <=> (strtotime((string) ($left['created_at'] ?? '')) ?: 0)
            );
        }

        $this->renderPage('profil', $showOrders ? 'Mon profil et mes commandes' : 'Mon compte', [
            'client' => $client,
            'commandes' => $orders,
            'showOrders' => $showOrders,
            'oldInput' => $this->consumeOldInput(),
            'developmentEmailChangeUrl' => $_SESSION['development_email_change_url'] ?? null,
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
            'utilisateur' => '/admin/commandes',
            'gestionnaire', 'admin' => '/admin',
            default => '/profil',
        };
    }
}
