<?php

declare(strict_types=1);

final class ClientManagementController extends BaseController
{
    private const PAGE_SIZE = 12;

    public function __construct(array $config, PDO $pdo)
    {
        parent::__construct($config, $pdo);
        $this->userModel = new UserModel($pdo);
        $this->orderModel = new OrderModel($pdo, $config['paths']['orders']);
    }

    private UserModel $userModel;
    private OrderModel $orderModel;

    public function index(): void
    {
        if (!$this->requireManager('/admin/clients')) {
            return;
        }

        $search = $this->queryString('q');
        $page = max(1, (int) ($this->queryString('page') ?: 1));
        $sort = $this->queryString('tri');
        $direction = strtolower($this->queryString('sens')) === 'desc' ? 'desc' : 'asc';
        if (!in_array($sort, ['nom', 'email', 'date', 'commandes'], true)) {
            $sort = 'nom';
        }
        $clients = $this->userModel->getClients('client');
        $orderCounts = [];
        foreach ($this->orderModel->loadOrders() as $order) {
            $orderClientId = (int) ($order['client_id'] ?? 0);
            $orderCounts[$orderClientId] = ($orderCounts[$orderClientId] ?? 0) + 1;
        }
        $clients = array_values(array_filter($clients, static function (array $customer) use ($search): bool {
            if ($search === '') {
                return true;
            }
            foreach (['nom', 'email', 'telephone'] as $field) {
                if (stripos((string) ($customer[$field] ?? ''), $search) !== false) {
                    return true;
                }
            }
            return false;
        }));
        foreach ($clients as &$customer) {
            $customer['nombre_commandes'] = $orderCounts[(int) $customer['id']] ?? 0;
        }
        unset($customer);
        $totalClients = count($clients);
        $totalPages = max(1, (int) ceil($totalClients / self::PAGE_SIZE));
        $page = min($page, $totalPages);
        $sortField = $sort === 'commandes' ? 'nombre_commandes' : ($sort === 'date' ? 'date_creation' : $sort);
        usort($clients, static function (array $left, array $right) use ($sortField, $direction): int {
            $comparison = $left[$sortField] <=> $right[$sortField];
            if ($comparison === 0) {
                $comparison = $right['id'] <=> $left['id'];
            }
            return $direction === 'desc' ? -$comparison : $comparison;
        });
        $clients = array_slice($clients, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);

        $this->renderPage('admin_clients', 'Gestion des clients', [
            'clients' => $clients,
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalClients' => $totalClients,
        ]);
    }

    public function createForm(): void
    {
        if (!$this->requireManager('/admin/clients/nouveau')) {
            return;
        }

        $this->renderPage('admin_client_form', 'Ajouter un client', [
            'client' => null,
            'isEdit' => false,
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function detail(string $id): void
    {
        if (!$this->requireManager('/admin/clients/' . rawurlencode($id))) {
            return;
        }

        $client = $this->userModel->findClient($id);
        if ($client === null) {
            Flight::response()->status(404);
        }

        // Load orders for this client from JSON store
        $orders = [];
        if ($client !== null) {
            $orders = array_values(array_filter(
                $this->orderModel->loadOrders(),
                static fn (array $order): bool => (int) ($order['client_id'] ?? 0) === (int) $client['id']
            ));
            usort(
                $orders,
                static fn (array $left, array $right): int =>
                    strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''))
            );
        }

        $this->renderPage('admin_client_detail', $client === null ? 'Client introuvable' : 'Fiche client', [
            'clientDetail' => $client,
            'commandes' => $orders,
        ]);
    }

    public function editForm(string $id): void
    {
        if (!$this->requireManager('/admin/clients/' . rawurlencode($id) . '/modifier')) {
            return;
        }

        $client = $this->userModel->findClient($id);
        if ($client === null) {
            Flight::response()->status(404);
        }

        $this->renderPage('admin_client_form', $client === null ? 'Client introuvable' : 'Modifier un client', [
            'client' => $client,
            'isEdit' => true,
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function create(): void
    {
        if (!$this->requireManager('/admin/clients/nouveau') || !$this->requireCsrf('/admin/clients/nouveau')) {
            return;
        }

        $values = $this->validatedInput(true);
        if ($values === null) {
            return;
        }

        try {
            $this->userModel->create(
                $values['nom'], $values['email'], $values['telephone'], $values['adresse'],
                password_hash($values['mot_de_passe'], PASSWORD_DEFAULT)
            );
        } catch (\PDOException $exception) {
            if ($this->isDuplicateEmail($exception)) {
                $this->finishAction(
                    'error',
                    'Cette adresse e-mail est déjà associée à un compte.',
                    '/admin/clients/nouveau',
                    $this->oldInput($values)
                );
                return;
            }
            throw $exception;
        }

        $this->finishAction(
            'success',
            'Le compte client a été créé.',
            '/admin/clients',
            [],
            true
        );
    }

    public function update(): void
    {
        $clientId = $this->postPositiveInteger('client_id');
        $returnTo = $clientId === null
            ? '/admin/clients'
            : '/admin/clients/' . $clientId . '/modifier';
        if (!$this->requireManager($returnTo) || !$this->requireCsrf($returnTo)) {
            return;
        }

        $values = $this->validatedInput(false);
        if ($values === null) {
            return;
        }

        if ($clientId === null || $this->userModel->findClient((string) $clientId) === null) {
            $this->finishAction('error', 'Ce client n\u2019existe plus.', '/admin/clients');
            return;
        }

        try {
            $passwordHash = $values['mot_de_passe'] === ''
                ? null
                : password_hash($values['mot_de_passe'], PASSWORD_DEFAULT);
            $this->userModel->updateClient(
                $clientId, $values['nom'], $values['email'], $values['telephone'],
                $values['adresse'], $passwordHash
            );
        } catch (\PDOException $exception) {
            if ($this->isDuplicateEmail($exception)) {
                $this->finishAction(
                    'error',
                    'Cette adresse e-mail est déjà associée à un autre compte.',
                    $returnTo,
                    $this->oldInput($values, $clientId)
                );
                return;
            }
            throw $exception;
        }

        $this->finishAction(
            'success',
            'Les informations du client ont été mises à jour.',
            '/admin/clients/' . $clientId,
            [],
            true
        );
    }

    public function delete(): void
    {
        $clientId = $this->postPositiveInteger('client_id');
        $returnTo = $clientId === null ? '/admin/clients' : '/admin/clients/' . $clientId;
        if (!$this->requireManager($returnTo) || !$this->requireCsrf($returnTo)) {
            return;
        }

        if ($clientId === null || $this->postString('confirmer') !== 'oui') {
            $this->finishAction('error', 'Confirmez la suppression du client.', $returnTo);
            return;
        }
        if ($this->userModel->findClient((string) $clientId) === null) {
            $this->finishAction('error', 'Ce client n\u2019existe plus.', '/admin/clients');
            return;
        }

        $hasDatabaseOrders = $this->userModel->hasOrders($clientId);
        $hasJsonOrders = false;
        foreach (JsonStore::readList($this->config['paths']['orders']) as $order) {
            if ((string) ($order['client_id'] ?? '') === (string) $clientId) {
                $hasJsonOrders = true;
                break;
            }
        }
        if ($hasDatabaseOrders || $hasJsonOrders) {
            $this->finishAction(
                'error',
                'Ce compte conserve un historique de commandes et ne peut pas être supprimé.',
                $returnTo
            );
            return;
        }

        try {
            $this->userModel->deleteClient($clientId);
        } catch (\PDOException $exception) {
            throw $exception;
        }

        $this->finishAction('success', 'Le compte client a été supprimé.', '/admin/clients', [], true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findClient(string $id): ?array
    {
        $validId = filter_var($id, FILTER_VALIDATE_INT);
        if ($validId === false || $validId < 1) {
            return null;
        }

        return $this->userModel->findClient((int) $validId);
    }

    /**
     * @return array{nom: string, email: string, telephone: string, adresse: string, mot_de_passe: string}|null
     */
    private function validatedInput(bool $requirePassword): ?array
    {
        $values = [
            'nom' => $this->postString('nom'),
            'email' => strtolower($this->postString('email')),
            'telephone' => $this->postString('telephone'),
            'adresse' => $this->postString('adresse'),
            'mot_de_passe' => $this->postRawString('mot_de_passe'),
        ];
        $passwordInvalid = $requirePassword
            ? strlen($values['mot_de_passe']) < 8 || strlen($values['mot_de_passe']) > 72
            : ($values['mot_de_passe'] !== ''
                && (strlen($values['mot_de_passe']) < 8 || strlen($values['mot_de_passe']) > 72));

        if (
            $values['nom'] === ''
            || strlen($values['nom']) > 120
            || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false
            || strlen($values['email']) > 180
            || strlen($values['telephone']) > 40
            || $values['adresse'] === ''
            || strlen($values['adresse']) > 65535
            || $passwordInvalid
        ) {
            $this->finishAction(
                'error',
                'Vérifiez le nom, l\u2019adresse e-mail, le contact, l\u2019adresse de livraison et le mot de passe demandé.',
                $requirePassword ? '/admin/clients/nouveau' : $this->formReturnUrl(),
                $this->oldInput($values, $this->postPositiveInteger('client_id'))
            );
            return null;
        }

        return $values;
    }

    private function formReturnUrl(): string
    {
        $clientId = $this->postPositiveInteger('client_id');

        return $clientId === null ? '/admin/clients' : '/admin/clients/' . $clientId . '/modifier';
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private function oldInput(array $values, ?int $clientId = null): array
    {
        unset($values['mot_de_passe']);
        $values['form'] = $clientId === null ? 'create' : 'edit';
        $values['client_id'] = (string) ($clientId ?? '');

        return $values;
    }

    private function isDuplicateEmail(PDOException $exception): bool
    {
        return ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062)
            || str_contains(strtolower($exception->getMessage()), 'unique constraint failed');
    }

    /**
     * @param array<string, string> $oldInput
     */
    private function finishAction(
        string $type,
        string $message,
        string $redirect,
        array $oldInput = [],
        bool $refresh = false
    ): void
    {
        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse($type === 'success' ? 200 : 422, [
                'ok' => $type === 'success',
                'type' => $type,
                'message' => $message,
                'refreshUrl' => $refresh ? $redirect : null,
            ]);
        }

        $this->setFlash($type, $message, $oldInput);
        Flight::redirect($redirect, 303);
    }

    private function bindSearch(PDOStatement $statement, string $search): void
    {
        if ($search === '') {
            return;
        }

        $pattern = '%' . $search . '%';
        $statement->bindValue(':nom', $pattern, PDO::PARAM_STR);
        $statement->bindValue(':email', $pattern, PDO::PARAM_STR);
        $statement->bindValue(':telephone', $pattern, PDO::PARAM_STR);
    }

    protected function queryString(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}
