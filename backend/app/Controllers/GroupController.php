<?php

class GroupController
{
    public function index(Request $request): void
    {
        $user = AuthMiddleware::user($request);

        if ($user['global_role'] === 'superuser') {
            $stmt = Connection::get()->query(
                'SELECT g.id, g.name, g.description, g.active, g.created_by, creator.name AS created_by_name, g.created_at, g.updated_at
                 FROM groups g
                 LEFT JOIN users creator ON creator.id = g.created_by
                 WHERE g.deleted_at IS NULL ORDER BY g.name'
            );
            Response::json(['groups' => $stmt->fetchAll()]);
            return;
        }

        $stmt = Connection::get()->prepare(
            'SELECT g.id, g.name, g.description, g.active, g.created_by, creator.name AS created_by_name, g.created_at, g.updated_at, ug.role
             FROM user_groups ug
             JOIN groups g ON g.id = ug.group_id
             LEFT JOIN users creator ON creator.id = g.created_by
             WHERE ug.user_id = :user_id AND g.deleted_at IS NULL
             ORDER BY g.name'
        );
        $stmt->execute([':user_id' => $user['id']]);
        Response::json(['groups' => $stmt->fetchAll()]);
    }

    public function store(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $data = $request->json();
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');

        if ($name === '') {
            Response::json(['error' => 'El nombre del grupo es obligatorio'], 422);
            return;
        }

        try {
            $stmt = Connection::get()->prepare(
                'INSERT INTO groups (name, description, active, created_by)
                 VALUES (:name, :description, :active, :created_by)
                 RETURNING id, name, description, active, created_by, created_at, updated_at'
            );
            $stmt->execute([
                ':name' => $name,
                ':description' => $description,
                ':active' => (bool) ($data['active'] ?? true),
                ':created_by' => (int) $actor['id'],
            ]);
        } catch (PDOException $exception) {
            Response::json(['error' => 'Ya existe un grupo con ese nombre'], 409);
            return;
        }

        $group = $stmt->fetch();
        AuditService::log((int) $actor['id'], 'create_group', 'group', (int) $group['id']);
        Response::json(['group' => $this->publicGroup($group)], 201);
    }

    public function show(Request $request): void
    {
        AuthMiddleware::superuser($request);
        $group = $this->findGroup((int) $request->params['id']);
        if (!$group) {
            Response::json(['error' => 'Grupo no encontrado'], 404);
            return;
        }

        Response::json(['group' => $this->publicGroup($group)]);
    }

    public function update(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $id = (int) $request->params['id'];
        $data = $request->json();
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');

        if ($name === '') {
            Response::json(['error' => 'El nombre del grupo es obligatorio'], 422);
            return;
        }

        try {
            $stmt = Connection::get()->prepare(
                'UPDATE groups
                 SET name = :name, description = :description, active = :active, updated_at = now()
                 WHERE id = :id AND deleted_at IS NULL
                 RETURNING id, name, description, active, created_by, created_at, updated_at'
            );
            $stmt->execute([
                ':id' => $id,
                ':name' => $name,
                ':description' => $description,
                ':active' => (bool) ($data['active'] ?? true),
            ]);
        } catch (PDOException $exception) {
            Response::json(['error' => 'Ya existe un grupo con ese nombre'], 409);
            return;
        }

        $group = $stmt->fetch();
        if (!$group) {
            Response::json(['error' => 'Grupo no encontrado'], 404);
            return;
        }

        AuditService::log((int) $actor['id'], 'update_group', 'group', $id);
        Response::json(['group' => $this->publicGroup($group)]);
    }

    public function destroy(Request $request): void
    {
        $actor = AuthMiddleware::superuser($request);
        $id = (int) $request->params['id'];

        $stmt = Connection::get()->prepare(
            'UPDATE groups
             SET name = CONCAT(name, \' (eliminado \', id, \')\'),
                 deleted_at = now(),
                 active = false,
                 updated_at = now()
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            Response::json(['error' => 'Grupo no encontrado'], 404);
            return;
        }

        AuditService::log((int) $actor['id'], 'delete_group', 'group', $id);
        Response::json(['ok' => true]);
    }

    public function users(Request $request): void
    {
        AuthMiddleware::superuser($request);
        $stmt = Connection::get()->prepare(
            'SELECT u.id, u.name, u.email, u.global_role, u.active, ug.role
             FROM user_groups ug
             JOIN users u ON u.id = ug.user_id
             WHERE ug.group_id = :group_id AND u.deleted_at IS NULL
             ORDER BY u.name'
        );
        $stmt->execute([':group_id' => (int) $request->params['id']]);
        Response::json(['users' => $stmt->fetchAll()]);
    }

    private function findGroup(int $id): ?array
    {
        $stmt = Connection::get()->prepare(
            'SELECT id, name, description, active, created_by, created_at, updated_at
             FROM groups WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id]);
        $group = $stmt->fetch();
        return $group ?: null;
    }

    private function publicGroup(array $group): array
    {
        return [
            'id' => (int) $group['id'],
            'name' => $group['name'],
            'description' => $group['description'],
            'active' => (bool) $group['active'],
            'createdAt' => $group['created_at'] ?? null,
            'updatedAt' => $group['updated_at'] ?? null,
            'createdBy' => isset($group['created_by']) ? (int) $group['created_by'] : null,
            'createdByName' => $group['created_by_name'] ?? null,
        ];
    }
}
