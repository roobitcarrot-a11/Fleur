<?php

declare(strict_types=1);

abstract class BaseController
{
    /**
     * @param array{name: string, paths: array<string, string>} $config
     */
    public function __construct(
        protected readonly array $config,
        protected readonly PDO $pdo
    ) {
    }

    /**
     * @param array<string, mixed> $details
     */
    protected function recordAudit(
        string $action,
        string $targetType,
        string|int|null $targetId = null,
        array $details = [],
        ?int $overrideActorId = null,
        ?string $overrideActorEmail = null,
        ?string $overrideActorRole = null
    ): void {
        $identity = $_SESSION['client'] ?? null;
        $actorId = $overrideActorId ?? (is_array($identity) && isset($identity['id']) ? (int) $identity['id'] : null);
        $actorEmail = $overrideActorEmail ?? (is_array($identity) && isset($identity['email']) ? (string) $identity['email'] : null);
        $actorRole = $overrideActorRole ?? (is_array($identity) && isset($identity['role']) ? (string) $identity['role'] : null);

        $auditModel = new AuditLogModel($this->pdo);
        $auditModel->log($actorId, $actorEmail, $actorRole, $action, $targetType, $targetId, $details);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function renderPage(string $view, string $title, array $data = []): void
    {
        $csrfToken = $this->csrfToken();
        $flash = $this->consumeFlash();
        $contentData = $data + [
            'csrfToken' => $csrfToken,
            'fieldErrors' => $flash['fieldErrors'] ?? [],
        ];
        $oldInput = is_array($data['oldInput'] ?? null) ? $data['oldInput'] : [];

        Flight::render('layout', [
            'title' => $title,
            'appName' => $this->config['name'],
            'content' => Flight::view()->fetch($view, $contentData),
            'client' => $_SESSION['client'] ?? null,
            'cartCount' => $this->cartCount(),
            'csrfToken' => $csrfToken,
            'flash' => $flash,
            'fieldErrorForm' => is_string($oldInput['form'] ?? null) ? $oldInput['form'] : '',
            'fieldErrorId' => is_scalar($oldInput['produit_id'] ?? null)
                ? (string) $oldInput['produit_id']
                : '',
        ]);
    }

    protected function csrfToken(): string
    {
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    protected function hasValidCsrfToken(): bool
    {
        $submittedToken = $_POST['csrf_token'] ?? null;

        return is_string($submittedToken)
            && hash_equals($this->csrfToken(), $submittedToken);
    }

    protected function requireCsrf(string $returnTo): bool
    {
        if ($this->hasValidCsrfToken()) {
            return true;
        }

        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse(419, [
                'ok' => false,
                'type' => 'error',
                'message' => 'Le formulaire a expiré. Actualisez la page et réessayez.',
            ]);
        }

        $this->setFlash('error', 'Le formulaire a expiré. Réessayez.');
        Flight::redirect($returnTo, 303);

        return false;
    }

    protected function requireClient(string $returnTo): bool
    {
        $client = $this->authenticatedIdentity();
        if (
            is_array($client)
            && isset($client['id'], $client['email'])
            && in_array($client['role'] ?? null, ['client', 'utilisateur'], true)
        ) {
            return true;
        }

        if (is_array($client) && isset($client['id'], $client['email'])) {
            if ($this->wantsJsonResponse()) {
                $this->sendJsonResponse(403, [
                    'ok' => false,
                    'type' => 'error',
                    'message' => 'Cette page est réservée aux comptes clients.',
                ]);
            }

            $this->setFlash('info', 'Cette page est réservée aux comptes clients.');
            Flight::redirect($this->staffHome($client['role'] ?? ''), 303);
            return false;
        }

        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse(401, [
                'ok' => false,
                'type' => 'error',
                'message' => 'Connectez-vous pour accéder à cette page.',
            ]);
        }

        $_SESSION['return_after_login'] = $returnTo;
        $this->setFlash('info', 'Connectez-vous pour accéder à cette page.');
        Flight::redirect('/connexion', 303);

        return false;
    }

    protected function requireAdmin(string $returnTo): bool
    {
        return $this->requireRoles(['admin'], $returnTo);
    }

    protected function requireManager(string $returnTo): bool
    {
        return $this->requireRoles(['gestionnaire', 'admin'], $returnTo);
    }

    /**
     * @param list<string> $roles
     */
    protected function requireOrderStaff(string $returnTo): bool
    {
        return $this->requireRoles(['gestionnaire', 'admin'], $returnTo);
    }

    /**
     * @param list<string> $roles
     */
    private function requireRoles(array $roles, string $returnTo): bool
    {
        $client = $this->authenticatedIdentity();
        if (
            is_array($client)
            && isset($client['id'], $client['email'])
            && in_array($client['role'] ?? null, $roles, true)
        ) {
            return true;
        }

        if (is_array($client) && isset($client['id'], $client['email'])) {
            if ($this->wantsJsonResponse()) {
                $this->sendJsonResponse(403, [
                    'ok' => false,
                    'type' => 'error',
                    'message' => 'Accès refusé : cette page est réservée à l’administration.',
                ]);
            }

            $this->setFlash('error', 'Accès refusé : cette page est réservée à l’administration.');
            Flight::redirect($this->staffHome($client['role'] ?? ''), 303);
            return false;
        }

        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse(401, [
                'ok' => false,
                'type' => 'error',
                'message' => 'Connectez-vous pour accéder à cette page.',
            ]);
        }

        $_SESSION['return_after_login'] = $returnTo;
        $this->setFlash('info', 'Connectez-vous avec un compte administrateur pour continuer.');
        Flight::redirect('/connexion', 303);

        return false;
    }

    private function staffHome(mixed $role): string
    {
        return match ($role) {
            'client', 'utilisateur' => '/profil',
            'gestionnaire', 'admin' => '/admin',
            default => '/',
        };
    }

    /**
     * Reloads role and profile data so changed or deleted accounts cannot keep stale session rights.
     *
     * @return array{id: int, nom: string, email: string, contact: string, adresse: string, role: string}|null
     */
    private function authenticatedIdentity(): ?array
    {
        $sessionUser = $_SESSION['client'] ?? null;
        if (!is_array($sessionUser) || !isset($sessionUser['id'], $sessionUser['email'])) {
            return null;
        }

        $userId = filter_var($sessionUser['id'], FILTER_VALIDATE_INT);
        if ($userId === false || $userId < 1 || !is_string($sessionUser['email'])) {
            unset($_SESSION['client']);
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT u.id_utilisateur AS id, u.nom, u.email, u.telephone,
                    u.adresse_livraison, LOWER(r.code) AS role
             FROM utilisateur AS u
             INNER JOIN role AS r ON r.id_role = u.id_role
             WHERE u.id_utilisateur = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch();
        if ($user === false || !hash_equals((string) $user['email'], $sessionUser['email'])) {
            unset($_SESSION['client']);
            return null;
        }

        $_SESSION['client'] = [
            'id' => (int) $user['id'],
            'nom' => (string) $user['nom'],
            'email' => (string) $user['email'],
            'contact' => (string) $user['telephone'],
            'adresse' => (string) $user['adresse_livraison'],
            'role' => (string) $user['role'],
        ];

        return $_SESSION['client'];
    }

    /**
     * @param array<string, string> $oldInput
     */
    protected function setFlash(
        string $type,
        string $message,
        array $oldInput = [],
        array $fieldErrors = []
    ): void
    {
        $_SESSION['flash'] = [
            'type' => $type,
            'message' => $message,
            'fieldErrors' => $fieldErrors,
        ];
        if ($oldInput !== []) {
            $_SESSION['old_input'] = $oldInput;
        }
    }

    /**
     * @return array{type: string, message: string, fieldErrors?: array<string, string>}|null
     */
    private function consumeFlash(): ?array
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return is_array($flash) ? $flash : null;
    }

    protected function consumeOldInput(): array
    {
        $oldInput = $_SESSION['old_input'] ?? [];
        unset($_SESSION['old_input']);

        return is_array($oldInput) ? $oldInput : [];
    }

    protected function postString(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    protected function postRawString(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    protected function postPositiveInteger(string $key): ?int
    {
        $value = $_POST[$key] ?? null;
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer !== false && $integer > 0 ? $integer : null;
    }

    protected function cartCount(): int
    {
        $cart = $_SESSION['panier'] ?? [];
        if (!is_array($cart)) {
            return 0;
        }

        $count = 0;
        foreach ($cart as $quantity) {
            if (is_int($quantity) && $quantity > 0) {
                $count += $quantity;
            }
        }

        return $count;
    }

    protected function productImagePath(mixed $path): ?string
    {
        if (!is_string($path) || !str_starts_with($path, 'uploads/produits/')) {
            return null;
        }

        $fileName = basename($path);
        if ($fileName === '' || $path !== 'uploads/produits/' . $fileName) {
            return null;
        }

        $fullPath = $this->config['paths']['product_uploads'] . DIRECTORY_SEPARATOR . $fileName;

        return is_file($fullPath) ? $path : null;
    }

    protected function wantsJsonResponse(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';

        return str_contains($accept, 'application/json')
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    protected function queryString(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @param array{ok: bool, type: string, message: string, refresh?: bool, refreshUrl?: string|null, errors?: array<string, string>} $payload
     */
    protected function sendJsonResponse(int $status, array $payload): never
    {
        Flight::response()
            ->status($status)
            ->header('Content-Type', 'application/json; charset=utf-8')
            ->header('Cache-Control', 'no-store')
            ->write(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))
            ->send();

        exit;
    }
}
