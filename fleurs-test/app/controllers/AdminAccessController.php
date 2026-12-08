<?php

declare(strict_types=1);

final class AdminAccessController extends BaseController
{
    private const STAFF_ROLES = ['utilisateur', 'gestionnaire', 'admin'];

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
             WHERE `role` IN (\'utilisateur\', \'gestionnaire\', \'admin\')
             ORDER BY CASE `role` WHEN \'admin\' THEN 1 WHEN \'gestionnaire\' THEN 2 ELSE 3 END, nom, id'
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

        if (
            $name === ''
            || strlen($name) > 120
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strlen($email) > 180
            || !in_array($role, self::STAFF_ROLES, true)
            || strlen($password) < 8
            || strlen($password) > 72
        ) {
            $this->finishAction(
                'error',
                'Vérifiez le nom, l\u2019adresse e-mail, le rôle et le mot de passe (8 à 72 octets).',
                '/admin/acces',
                ['nom' => $name, 'email' => $email, 'role' => $role]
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
                    ['nom' => $name, 'email' => $email, 'role' => $role]
                );
                return;
            }
            throw $exception;
        }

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
            'SELECT `role` FROM utilisateurs WHERE id = :id LIMIT 1'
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
                'SELECT COUNT(*) FROM utilisateurs WHERE `role` = \'admin\' AND id <> :id'
            );
            $otherAdmins->execute(['id' => $userId]);
            if ((int) $otherAdmins->fetchColumn() === 0) {
                $this->finishAction('error', 'Le dernier compte administrateur doit être conservé.', '/admin/acces');
                return;
            }
        }

        $update = $this->pdo->prepare(
            'UPDATE utilisateurs SET `role` = :role WHERE id = :id'
        );
        $update->execute(['role' => $role, 'id' => $userId]);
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
        array $oldInput = []
    ): void
    {
        if ($this->wantsJsonResponse()) {
            $this->sendJsonResponse($type === 'success' ? 200 : 422, [
                'ok' => $type === 'success',
                'type' => $type,
                'message' => $message,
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