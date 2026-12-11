<?php

declare(strict_types=1);

final class ClientManagementController extends BaseController
{
    private const PAGE_SIZE = 12;

    public function __construct(array $config, PDO $pdo)
    {
        parent::__construct($config, $pdo);
        $this->userModel = new UserModel($pdo);
    }

    private UserModel $userModel;

    public function index(): void
    {
        if (!$this->requireManager('/admin/clients')) {
            return;
        }

        $search = $this->queryString('q');
        $page = max(1, (int) ($this->queryString('page') ?: 1));
        $sort = $this->queryString('tri');
        $direction = strtolower($this->queryString('sens')) === 'desc' ? 'desc' : 'asc';
        $sortColumns = [
            'nom' => 'u.nom',
            'email' => 'u.email',
            'date' => 'u.date_creation',
            'commandes' => 'nombre_commandes',
        ];
        if (!isset($sortColumns[$sort])) {
            $sort = 'nom';
        }

        $searchSql = $search === ''
            ? ''
            : ' AND (u.nom LIKE :nom OR u.email LIKE :email OR u.telephone LIKE :telephone)';
        $countStatement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM utilisateurs AS u
             WHERE u.`role` IN (\'client\', \'utilisateur\') AND u.deleted_at IS NULL' . $searchSql
        );
        $this->bindSearch($countStatement, $search);
        $countStatement->execute();
        $totalClients = (int) $countStatement->fetchColumn();
        $totalPages = max(1, (int) ceil($totalClients / self::PAGE_SIZE));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * self::PAGE_SIZE;

        $clientsStatement = $this->pdo->prepare(
            'SELECT u.id, u.nom, u.email, u.telephone, u.adresse_livraison,
                    u.date_creation, COUNT(DISTINCT co.id) AS nombre_commandes
             FROM utilisateurs AS u
             LEFT JOIN commandes AS co
                    ON co.utilisateur_id = u.id AND co.deleted_at IS NULL
             WHERE u.`role` IN (\'client\', \'utilisateur\') AND u.deleted_at IS NULL' . $searchSql . '
             GROUP BY u.id, u.nom, u.email, u.telephone, u.adresse_livraison, u.date_creation
             ORDER BY ' . $sortColumns[$sort] . ' ' . strtoupper($direction) . ', u.id DESC
             LIMIT :limit OFFSET :offset'
        );
        $this->bindSearch($clientsStatement, $search);
        $clientsStatement->bindValue(':limit', self::PAGE_SIZE, PDO::PARAM_INT);
        $clientsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $clientsStatement->execute();
        $clients = $clientsStatement->fetchAll(\PDO::FETCH_ASSOC);
        $isAdmin = ($_SESSION['client']['role'] ?? '') === 'admin';
        $archivedClients = [];
        if ($isAdmin) {
            $archivedClients = $this->pdo->query(
                'SELECT id, nom, email FROM utilisateurs
                 WHERE role IN (\'client\', \'utilisateur\') AND deleted_at IS NOT NULL
                 ORDER BY nom, id'
            )->fetchAll(PDO::FETCH_ASSOC);
        }

        $this->renderPage('admin_clients', 'Gestion des clients', [
            'clients' => $clients,
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalClients' => $totalClients,
            'isAdmin' => $isAdmin,
            'archivedClients' => $archivedClients,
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

        $orders = [];
        if ($client !== null) {
            $databaseOrders = $this->pdo->prepare(
                'SELECT reference AS id, montant_total AS total, statut,
                        paiement_mode AS mode_paiement, date_creation AS created_at
                 FROM commandes
                 WHERE utilisateur_id = :id AND deleted_at IS NULL
                 ORDER BY date_creation DESC'
            );
            $databaseOrders->execute(['id' => (int) $client['id']]);
            $orders = $databaseOrders->fetchAll();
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
            $this->pdo->beginTransaction();
            $insertUser = $this->pdo->prepare(
                'INSERT INTO utilisateurs
                    (nom, email, telephone, adresse_livraison, mot_de_passe, role)
                 VALUES (:nom, :email, :telephone, :adresse, :mot_de_passe, \'client\')'
            );
            $insertUser->execute([
                'nom' => $values['nom'],
                'email' => $values['email'],
                'telephone' => $values['telephone'],
                'adresse' => $values['adresse'],
                'mot_de_passe' => password_hash($values['mot_de_passe'], PASSWORD_DEFAULT),
            ]);
            $newId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (\PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($this->isDuplicateEmail($exception)) {
                $this->finishAction(
                    'error',
                    'Cette adresse e-mail est déjà associée à un compte.',
                    '/admin/clients/nouveau',
                    $this->oldInput($values),
                    false,
                    ['email' => 'Cette adresse e-mail est déjà utilisée.']
                );
                return;
            }
            throw $exception;
        }

        $this->recordAudit('client.create', 'client', $newId, [
            'email' => $values['email'],
        ]);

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
            $this->finishAction('error', 'Ce client n’existe plus.', '/admin/clients');
            return;
        }

        try {
            $this->pdo->beginTransaction();
            $sql = 'UPDATE utilisateurs
                    SET nom = :nom, email = :email, telephone = :telephone,
                        adresse_livraison = :adresse';
            $parameters = [
                'nom' => $values['nom'],
                'email' => $values['email'],
                'telephone' => $values['telephone'],
                'adresse' => $values['adresse'],
                'id' => $clientId,
            ];
            if ($values['mot_de_passe'] !== '') {
                $sql .= ', mot_de_passe = :mot_de_passe';
                $parameters['mot_de_passe'] = password_hash($values['mot_de_passe'], PASSWORD_DEFAULT);
            }
            $sql .= ', date_modification = CURRENT_TIMESTAMP
                     WHERE id = :id AND role IN (\'client\', \'utilisateur\') AND deleted_at IS NULL';
            $update = $this->pdo->prepare($sql);
            $update->execute($parameters);
            $this->pdo->commit();
        } catch (\PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($this->isDuplicateEmail($exception)) {
                $this->finishAction(
                    'error',
                    'Cette adresse e-mail est déjà associée à un autre compte.',
                    $returnTo,
                    $this->oldInput($values, $clientId),
                    false,
                    ['email' => 'Cette adresse e-mail est déjà utilisée.']
                );
                return;
            }
            throw $exception;
        }

        $this->recordAudit('client.update', 'client', $clientId, [
            'email' => $values['email'],
            'password_changed' => $values['mot_de_passe'] !== '',
        ]);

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
            $this->finishAction('error', 'Ce client n’existe plus.', '/admin/clients');
            return;
        }

        $archive = $this->pdo->prepare(
            'UPDATE utilisateurs
             SET deleted_at = CURRENT_TIMESTAMP, date_modification = CURRENT_TIMESTAMP
             WHERE id = :id AND role IN (\'client\', \'utilisateur\') AND deleted_at IS NULL'
        );
        $archive->execute(['id' => $clientId]);

        $this->recordAudit('client.archive', 'client', $clientId);

        $this->finishAction('success', 'Le compte client a été archivé.', '/admin/clients', [], true);
    }

    public function hardDelete(): void
    {
        $clientId = $this->postPositiveInteger('client_id');
        $returnTo = $clientId === null ? '/admin/clients' : '/admin/clients/' . $clientId;
        if (!$this->requireAdmin($returnTo) || !$this->requireCsrf($returnTo)) {
            return;
        }
        if ($clientId === null || $this->postString('confirmer') !== 'oui') {
            $this->finishAction('error', 'Confirmez la suppression définitive.', $returnTo);
            return;
        }

        $orders = $this->pdo->prepare(
            'SELECT COUNT(*) FROM commandes WHERE utilisateur_id = :id'
        );
        $orders->execute(['id' => $clientId]);
        if ((int) $orders->fetchColumn() > 0) {
            $this->finishAction(
                'error',
                'La suppression définitive est impossible : ce compte possède un historique de commandes.',
                $returnTo
            );
            return;
        }

        $delete = $this->pdo->prepare(
            'DELETE FROM utilisateurs
             WHERE id = :id AND role IN (\'client\', \'utilisateur\') AND deleted_at IS NOT NULL'
        );
        $delete->execute(['id' => $clientId]);
        if ($delete->rowCount() === 0) {
            $this->finishAction(
                'error',
                'Archivez d’abord le compte avant sa suppression définitive.',
                $returnTo
            );
            return;
        }

        $this->recordAudit('client.hard_delete', 'client', $clientId);

        $this->finishAction('success', 'Le compte client a été supprimé définitivement.', '/admin/clients', [], true);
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

        $fieldErrors = [];
        if ($values['nom'] === '' || strlen($values['nom']) > 120) {
            $fieldErrors['nom'] = 'Saisissez un nom de 1 à 120 caractères.';
        }
        if (filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false || strlen($values['email']) > 180) {
            $fieldErrors['email'] = 'Saisissez une adresse e-mail valide.';
        }
        if (strlen($values['telephone']) > 40) {
            $fieldErrors['telephone'] = 'Le contact ne peut pas dépasser 40 caractères.';
        }
        if ($values['adresse'] === '' || strlen($values['adresse']) > 65535) {
            $fieldErrors['adresse'] = 'Saisissez une adresse de livraison valide.';
        }
        if ($passwordInvalid) {
            $fieldErrors['mot_de_passe'] = 'Le mot de passe doit contenir 8 à 72 octets.';
        }
        if ($fieldErrors !== []) {
            $this->finishAction(
                'error',
                'Vérifiez les champs signalés.',
                $requirePassword ? '/admin/clients/nouveau' : $this->formReturnUrl(),
                $this->oldInput($values, $this->postPositiveInteger('client_id')),
                false,
                $fieldErrors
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
        bool $refresh = false,
        array $fieldErrors = []
    ): void
    {
        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse($type === 'success' ? 200 : 422, [
                'ok' => $type === 'success',
                'type' => $type,
                'message' => $message,
                'refreshUrl' => $refresh ? $redirect : null,
                'errors' => $fieldErrors,
            ]);
        }

        $this->setFlash($type, $message, $oldInput, $fieldErrors);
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
