<?php

declare(strict_types=1);

final class AdminAccessController extends BaseController
{
    private const STAFF_ROLES = ['gestionnaire', 'admin'];

    public function __construct(array $config, PDO $pdo)
    {
        parent::__construct($config, $pdo);
        $this->userModel = new UserModel($pdo);
    }

    private UserModel $userModel;

    public function index(): void
    {
        if (!$this->requireAdmin('/admin/acces')) {
            return;
        }

        $statement = $this->pdo->query(
            'SELECT id, nom, email, `role`, date_creation
             FROM utilisateurs
             WHERE `role` IN (\'gestionnaire\', \'admin\')
                   AND deleted_at IS NULL
             ORDER BY CASE `role` WHEN \'admin\' THEN 1 ELSE 2 END, nom, id'
        );

        $this->renderPage('admin_access', 'Comptes et rôles', [
            'comptes' => $statement->fetchAll(),
            'oldInput' => $this->consumeOldInput(),
        ]);
    }

    public function create(): void
    {
        if (!$this->requireAdmin('/admin/acces') || !$this->requireCsrf('/admin/acces')) {
            return;
        }

        $name = $this->postString('nom');
        $email = strtolower($this->postString('email'));
        $role = $this->postString('role');
        $password = $this->postRawString('mot_de_passe');

        $fieldErrors = [];
        if ($name === '' || strlen($name) > 120) {
            $fieldErrors['nom'] = 'Saisissez un nom de 1 à 120 caractères.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 180) {
            $fieldErrors['email'] = 'Saisissez une adresse e-mail valide.';
        }
        if (!in_array($role, self::STAFF_ROLES, true)) {
            $fieldErrors['role'] = 'Choisissez un rôle de gestionnaire ou administrateur.';
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            $fieldErrors['mot_de_passe'] = 'Le mot de passe doit contenir 8 à 72 octets.';
        }
        if ($fieldErrors !== []) {
            $this->finishAction(
                'error',
                'Vérifiez les champs signalés.',
                '/admin/acces',
                ['nom' => $name, 'email' => $email, 'role' => $role],
                $fieldErrors
            );
            return;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO utilisateurs (nom, email, telephone, adresse_livraison, mot_de_passe, `role`)
             VALUES (:nom, :email, \'\', \'\', :mot_de_passe, :role)'
        );
        try {
            $insert->execute([
                'nom' => $name,
                'email' => $email,
                'mot_de_passe' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
            ]);
        } catch (\PDOException $exception) {
            if ($this->isDuplicateEmail($exception)) {
                $this->finishAction(
                    'error',
                    'Cette adresse e-mail est déjà utilisée.',
                    '/admin/acces',
                    ['nom' => $name, 'email' => $email, 'role' => $role],
                    ['email' => 'Cette adresse e-mail est déjà utilisée.']
                );
                return;
            }
            throw $exception;
        }

        $newId = (int) $this->pdo->lastInsertId();
        $this->recordAudit('staff.create', 'utilisateur', $newId, [
            'email' => $email,
            'role' => $role,
        ]);

        $this->finishAction('success', 'Le compte du membre a été créé.', '/admin/acces');
    }

    public function updateRole(): void
    {
        if (!$this->requireAdmin('/admin/acces') || !$this->requireCsrf('/admin/acces')) {
            return;
        }

        $userId = $this->postPositiveInteger('utilisateur_id');
        $role = $this->postString('role');
        if ($userId === null || !in_array($role, self::STAFF_ROLES, true)) {
            $this->finishAction('error', 'Choisissez un compte et un rôle de membre valides.', '/admin/acces');
            return;
        }

        $currentRole = $this->pdo->prepare(
            'SELECT `role` FROM utilisateurs WHERE id = :id AND deleted_at IS NULL LIMIT 1'
        );
        $currentRole->execute(['id' => $userId]);
        $previousRole = $currentRole->fetchColumn();
        if (!is_string($previousRole) || !in_array($previousRole, self::STAFF_ROLES, true)) {
            $this->finishAction('error', 'Ce compte membre est introuvable.', '/admin/acces');
            return;
        }

        $currentUser = $_SESSION['client'] ?? [];
        if (
            (int) ($currentUser['id'] ?? 0) === $userId
            && $role !== 'admin'
        ) {
            $this->finishAction('error', 'Vous ne pouvez pas retirer votre propre rôle administrateur.', '/admin/acces');
            return;
        }

        if ($previousRole === 'admin' && $role !== 'admin') {
            $otherAdmins = $this->pdo->prepare(
                'SELECT COUNT(*) FROM utilisateurs
                 WHERE `role` = \'admin\' AND id <> :id AND deleted_at IS NULL'
            );
            $otherAdmins->execute(['id' => $userId]);
            if ((int) $otherAdmins->fetchColumn() === 0) {
                $this->finishAction('error', 'Le dernier compte administrateur doit être conservé.', '/admin/acces');
                return;
            }
        }

        $update = $this->pdo->prepare(
            'UPDATE utilisateurs
             SET `role` = :role, date_modification = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );
        $update->execute(['role' => $role, 'id' => $userId]);

        $this->recordAudit('staff.role_update', 'utilisateur', $userId, [
            'ancien_role' => $previousRole,
            'nouveau_role' => $role,
        ]);

        $this->finishAction('success', 'Les droits du compte ont été mis à jour.', '/admin/acces');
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
        array $fieldErrors = []
    ): void
    {
        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse($type === 'success' ? 200 : 422, [
                'ok' => $type === 'success',
                'type' => $type,
                'message' => $message,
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
