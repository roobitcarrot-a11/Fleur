<?php

declare(strict_types=1);

final class AdminAccessController extends BaseController
{
    private const STAFF_ROLES = ['utilisateur', 'gestionnaire', 'admin'];
    public function __construct(array $config, PDO $pdo)
    {
        parent::__construct($config, $pdo);
        $this->userModel = new UserModel($pdo);
        $this->auditLog = new AuditLogModel($pdo);
    }

    private UserModel $userModel;
    private AuditLogModel $auditLog;
    public function index(): void
    {
        if (!$this->requireAdmin('/admin/acces')) {
            return;
        }

        $statement = $this->pdo->query(
            "SELECT u.id_utilisateur AS id, u.nom, u.email, LOWER(r.code) AS role, u.date_creation
             FROM utilisateur AS u
             INNER JOIN role AS r ON r.id_role = u.id_role
             WHERE r.code IN ('UTILISATEUR', 'GESTIONNAIRE', 'ADMIN')
             ORDER BY CASE r.code WHEN 'ADMIN' THEN 1 WHEN 'GESTIONNAIRE' THEN 2 ELSE 3 END,
                      u.nom, u.id_utilisateur"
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
            'INSERT INTO utilisateur (id_role, nom, email, telephone, adresse_livraison, mot_de_passe)
             VALUES ((SELECT id_role FROM role WHERE code = :role), :nom, :email, \'\', \'\', :mot_de_passe)'
        );
        try {
            $insert->execute([
                'nom' => $name,
                'email' => $email,
                'mot_de_passe' => password_hash($password, PASSWORD_DEFAULT),
                'role' => strtoupper($role),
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
            'SELECT LOWER(r.code)
             FROM utilisateur AS u INNER JOIN role AS r ON r.id_role = u.id_role
             WHERE u.id_utilisateur = :id LIMIT 1'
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
                "SELECT COUNT(*) FROM utilisateur AS u
                 INNER JOIN role AS r ON r.id_role = u.id_role
                 WHERE r.code = 'ADMIN' AND u.id_utilisateur <> :id"
            );
            $otherAdmins->execute(['id' => $userId]);
            if ((int) $otherAdmins->fetchColumn() === 0) {
                $this->finishAction('error', 'Le dernier compte administrateur doit être conservé.', '/admin/acces');
                return;
            }
        }

        if ($previousRole === $role) {
            $this->finishAction('success', 'Ce compte a déjà ce rôle, rien n’a été modifié.', '/admin/acces');
            return;
        }

        $update = $this->pdo->prepare(
            'UPDATE utilisateur
     SET id_role = (SELECT id_role FROM role WHERE code = :role),
         date_modification = CURRENT_TIMESTAMP
     WHERE id_utilisateur = :id'
        );
        $update->execute(['role' => strtoupper($role), 'id' => $userId]);

        if ($update->rowCount() > 0) {
            $actorId = filter_var($_SESSION['client']['id'] ?? null, FILTER_VALIDATE_INT);

            $this->auditLog->log(
                'CHANGEMENT_ROLE',
                $actorId === false ? null : (int) $actorId,   // l'admin qui a fait le changement
                null,
                'utilisateur',
                $userId,                                       // le compte dont le rôle change
                $previousRole,                                 // ancienne valeur : ex. 'utilisateur'
                $role,                                         // nouvelle valeur : ex. 'gestionnaire'
                null
            );
        }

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
    ): void {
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
