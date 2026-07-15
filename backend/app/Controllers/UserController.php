<?php

class UserController
{
    public function index(Request $request): void
    {
        AuthMiddleware::superuser($request);
        $stmt = Connection::get()->query(
            'SELECT u.id, u.name, u.email, u.global_role, u.active, u.created_at, u.updated_at,
                    u.created_by, creator.name AS created_by_name
             FROM users u
             LEFT JOIN users creator ON creator.id = u.created_by
             WHERE u.deleted_at IS NULL ORDER BY u.name'
        );
        Response::json(['users' => array_map([$this, 'publicUser'], $stmt->fetchAll())]);
    }

    public function store(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $data = $request->json();
        $name = trim($data['name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $globalRole = $this->normalizeGlobalRole($data['globalRole'] ?? 'none');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            Response::json(['error' => 'Nombre, correo y contraseña mínima de 8 caracteres son obligatorios'], 422);
            return;
        }

        try {
            $stmt = Connection::get()->prepare(
                'INSERT INTO users (name, email, password_hash, global_role, active, created_by)
                 VALUES (:name, :email, :password_hash, :global_role, :active, :created_by)
                 RETURNING id, name, email, global_role, active, created_by, created_at, updated_at'
            );
            $stmt->execute([
                ':name' => $name,
                ':email' => $email,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ':global_role' => $globalRole,
                ':active' => (bool) ($data['active'] ?? true),
                ':created_by' => (int) $actor['id'],
            ]);
        } catch (PDOException $exception) {
            Response::json(['error' => 'El correo ya está registrado'], 409);
            return;
        }

        $user = $stmt->fetch();
        AuditService::log((int) $actor['id'], 'create_user', 'user', (int) $user['id']);
        Response::json(['user' => $this->publicUser($user)], 201);
    }

    public function show(Request $request): void
    {
        AuthMiddleware::superuser($request);
        $user = $this->findUser((int) $request->params['id']);
        if (!$user) {
            Response::json(['error' => 'Usuario no encontrado'], 404);
            return;
        }

        Response::json(['user' => $this->publicUser($user)]);
    }

    public function update(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $id = (int) $request->params['id'];
        $data = $request->json();
        $name = trim($data['name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $globalRole = $this->normalizeGlobalRole($data['globalRole'] ?? 'none');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::json(['error' => 'Nombre y correo válido son obligatorios'], 422);
            return;
        }

        try {
            $stmt = Connection::get()->prepare(
                'UPDATE users
                 SET name = :name, email = :email, global_role = :global_role, active = :active, updated_at = now()
                 WHERE id = :id AND deleted_at IS NULL
                 RETURNING id, name, email, global_role, active, created_by, created_at, updated_at'
            );
            $stmt->execute([
                ':id' => $id,
                ':name' => $name,
                ':email' => $email,
                ':global_role' => $globalRole,
                ':active' => (bool) ($data['active'] ?? true),
            ]);
        } catch (PDOException $exception) {
            Response::json(['error' => 'El correo ya está registrado'], 409);
            return;
        }

        $user = $stmt->fetch();
        if (!$user) {
            Response::json(['error' => 'Usuario no encontrado'], 404);
            return;
        }

        AuditService::log((int) $actor['id'], 'update_user', 'user', $id);
        Response::json(['user' => $this->publicUser($user)]);
    }

    public function changePassword(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $id = (int) $request->params['id'];
        $password = (string) $request->input('password', '');
        if (strlen($password) < 8) {
            Response::json(['error' => 'La contraseña debe tener al menos 8 caracteres'], 422);
            return;
        }

        $stmt = Connection::get()->prepare(
            'UPDATE users SET password_hash = :password_hash, updated_at = now()
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id, ':password_hash' => password_hash($password, PASSWORD_DEFAULT)]);

        if ($stmt->rowCount() === 0) {
            Response::json(['error' => 'Usuario no encontrado'], 404);
            return;
        }

        AuditService::log((int) $actor['id'], 'change_user_password', 'user', $id);
        Response::json(['ok' => true]);
    }

    public function destroy(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $id = (int) $request->params['id'];

        if ($id === (int) $actor['id']) {
            Response::json(['error' => 'No puedes eliminar tu propio usuario'], 422);
            return;
        }

        $stmt = Connection::get()->prepare(
            'UPDATE users
             SET email = CONCAT(email, \'.deleted.\', id),
                 deleted_at = now(),
                 active = false,
                 updated_at = now()
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            Response::json(['error' => 'Usuario no encontrado'], 404);
            return;
        }

        AuditService::log((int) $actor['id'], 'delete_user', 'user', $id);
        Response::json(['ok' => true]);
    }

    public function groups(Request $request): void
    {
        AuthMiddleware::superuser($request);
        $stmt = Connection::get()->prepare(
            'SELECT g.id, g.name, g.description, g.active, ug.role
             FROM user_groups ug
             JOIN groups g ON g.id = ug.group_id
             WHERE ug.user_id = :user_id AND g.deleted_at IS NULL
             ORDER BY g.name'
        );
        $stmt->execute([':user_id' => (int) $request->params['id']]);
        Response::json(['groups' => $stmt->fetchAll()]);
    }

    public function addGroup(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $userId = (int) $request->params['id'];
        $groupId = (int) $request->input('groupId', 0);
        $role = $this->normalizeGroupRole($request->input('role', 'basic'));

        if (!$this->findUser($userId) || !$this->groupExists($groupId)) {
            Response::json(['error' => 'Usuario o grupo no encontrado'], 404);
            return;
        }

        $stmt = Connection::get()->prepare(
            'INSERT INTO user_groups (user_id, group_id, role)
             VALUES (:user_id, :group_id, :role)
             ON CONFLICT (user_id, group_id) DO UPDATE SET role = EXCLUDED.role, updated_at = now()'
        );
        $stmt->execute([':user_id' => $userId, ':group_id' => $groupId, ':role' => $role]);
        AuditService::log((int) $actor['id'], 'assign_user_group', 'user', $userId, ['group_id' => $groupId, 'role' => $role]);
        Response::json(['ok' => true]);
    }

    public function updateGroup(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $userId = (int) $request->params['id'];
        $groupId = (int) $request->params['groupId'];
        $role = $this->normalizeGroupRole($request->input('role', 'basic'));

        $stmt = Connection::get()->prepare(
            'UPDATE user_groups SET role = :role, updated_at = now()
             WHERE user_id = :user_id AND group_id = :group_id'
        );
        $stmt->execute([':user_id' => $userId, ':group_id' => $groupId, ':role' => $role]);

        if ($stmt->rowCount() === 0) {
            Response::json(['error' => 'Asignación no encontrada'], 404);
            return;
        }

        AuditService::log((int) $actor['id'], 'update_user_group_role', 'user', $userId, ['group_id' => $groupId, 'role' => $role]);
        Response::json(['ok' => true]);
    }

    public function removeGroup(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $userId = (int) $request->params['id'];
        $groupId = (int) $request->params['groupId'];

        $stmt = Connection::get()->prepare('DELETE FROM user_groups WHERE user_id = :user_id AND group_id = :group_id');
        $stmt->execute([':user_id' => $userId, ':group_id' => $groupId]);

        AuditService::log((int) $actor['id'], 'remove_user_group', 'user', $userId, ['group_id' => $groupId]);
        Response::json(['ok' => true]);
    }

    public function permissions(Request $request): void
    {
        AuthMiddleware::superuser($request);
        $userId = (int) $request->params['id'];
        if (!$this->findUser($userId)) {
            Response::json(['error' => 'Usuario no encontrado'], 404);
            return;
        }

        $files = Connection::get()->prepare(
            'SELECT ufp.file_id
             FROM user_file_permissions ufp
             JOIN files f ON f.id = ufp.file_id
             WHERE ufp.user_id = :user_id AND f.deleted_at IS NULL'
        );
        $files->execute([':user_id' => $userId]);

        $groups = Connection::get()->prepare(
            'SELECT ug.group_id
             FROM user_groups ug
             JOIN groups g ON g.id = ug.group_id
             WHERE ug.user_id = :user_id AND g.deleted_at IS NULL'
        );
        $groups->execute([':user_id' => $userId]);

        Response::json([
            'groupIds' => array_map('intval', array_column($groups->fetchAll(), 'group_id')),
            'fileIds' => array_map('intval', array_column($files->fetchAll(), 'file_id')),
        ]);
    }

    public function updatePermissions(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $userId = (int) $request->params['id'];
        if (!$this->findUser($userId)) {
            Response::json(['error' => 'Usuario no encontrado'], 404);
            return;
        }

        $data = $request->json();
        $groupIds = $this->validIds($data['groupIds'] ?? []);
        $fileIds = $this->validIds($data['fileIds'] ?? []);

        $pdo = Connection::get();
        $pdo->beginTransaction();
        try {
            $existingGroupIds = $this->existingIds('groups', $groupIds);
            if ($existingGroupIds) {
                $params = [':user_id' => $userId];
                $placeholders = [];
                foreach ($existingGroupIds as $index => $groupId) {
                    $key = ':group_' . $index;
                    $params[$key] = $groupId;
                    $placeholders[] = $key;
                }
                $delete = $pdo->prepare(
                    'DELETE FROM user_groups
                     WHERE user_id = :user_id
                       AND group_id NOT IN (' . implode(',', $placeholders) . ')'
                );
                $delete->execute($params);
            } else {
                $pdo->prepare('DELETE FROM user_groups WHERE user_id = :user_id')->execute([':user_id' => $userId]);
            }

            $insertGroup = $pdo->prepare(
                'INSERT INTO user_groups (user_id, group_id, role)
                 VALUES (:user_id, :group_id, :role)
                 ON CONFLICT (user_id, group_id) DO NOTHING'
            );
            foreach ($existingGroupIds as $groupId) {
                $insertGroup->execute([':user_id' => $userId, ':group_id' => $groupId, ':role' => 'basic']);
            }

            $pdo->prepare('DELETE FROM user_file_permissions WHERE user_id = :user_id')->execute([':user_id' => $userId]);

            if ($fileIds) {
                $existingFileIds = $this->existingIds('files', $fileIds);
                $insertFile = $pdo->prepare(
                    'INSERT INTO user_file_permissions (user_id, file_id, created_by)
                     VALUES (:user_id, :file_id, :created_by)
                     ON CONFLICT DO NOTHING'
                );
                foreach ($existingFileIds as $fileId) {
                    $insertFile->execute([':user_id' => $userId, ':file_id' => $fileId, ':created_by' => (int) $actor['id']]);
                }
            }

            AuditService::log((int) $actor['id'], 'update_user_permissions', 'user', $userId, [
                'groups' => count($groupIds),
                'files' => count($fileIds),
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Response::json(['error' => 'No se pudieron guardar los permisos'], 500);
            return;
        }

        Response::json(['ok' => true]);
    }

    private function findUser(int $id): ?array
    {
        $stmt = Connection::get()->prepare(
            'SELECT id, name, email, global_role, active, created_at, updated_at
             FROM users WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    private function groupExists(int $id): bool
    {
        $stmt = Connection::get()->prepare('SELECT COUNT(*) FROM groups WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute([':id' => $id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function normalizeGlobalRole(string $role): string
    {
        return $role === 'superuser' ? 'superuser' : 'none';
    }

    private function normalizeGroupRole(string $role): string
    {
        return $role === 'admin' ? 'admin' : 'basic';
    }

    private function validIds(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id): bool => $id > 0)));
    }

    private function existingIds(string $table, array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $params = [];
        $placeholders = [];
        foreach ($ids as $index => $id) {
            $key = ':id_' . $index;
            $params[$key] = $id;
            $placeholders[] = $key;
        }

        $deletedFilter = in_array($table, ['files', 'groups'], true) ? ' AND deleted_at IS NULL' : '';
        $stmt = Connection::get()->prepare("SELECT id FROM {$table} WHERE id IN (" . implode(',', $placeholders) . "){$deletedFilter}");
        $stmt->execute($params);
        return array_map('intval', array_column($stmt->fetchAll(), 'id'));
    }

    private function publicUser(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'globalRole' => $user['global_role'],
            'active' => (bool) $user['active'],
            'createdAt' => $user['created_at'] ?? null,
            'updatedAt' => $user['updated_at'] ?? null,
            'createdBy' => isset($user['created_by']) ? (int) $user['created_by'] : null,
            'createdByName' => $user['created_by_name'] ?? null,
        ];
    }
}
