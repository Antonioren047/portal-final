<?php

require_once __DIR__ . '/bootstrap.php';

Env::require(['DATABASE_URL', 'DATABASE_USER', 'DATABASE_PASSWORD', 'JWT_SECRET']);

$pdo = Connection::get();
$name = Env::get('SUPERUSER_NAME', 'Super Usuario');
$email = strtolower(Env::get('SUPERUSER_EMAIL', 'admin@example.com'));
$password = Env::get('SUPERUSER_PASSWORD', 'ChangeThisPassword123');

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, global_role, active)
         VALUES (:name, :email, :password_hash, :global_role, true)
         ON CONFLICT (email) DO UPDATE SET
            name = EXCLUDED.name,
            global_role = EXCLUDED.global_role,
            active = true,
            updated_at = now()
         RETURNING id'
    );
    $stmt->execute([
        ':name' => $name,
        ':email' => $email,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ':global_role' => 'superuser',
    ]);
    $userId = (int) $stmt->fetchColumn();

    $groupStmt = $pdo->prepare(
        'INSERT INTO groups (name, description, active)
         VALUES (:name, :description, true)
         ON CONFLICT DO NOTHING
         RETURNING id'
    );
    $groupStmt->execute([
        ':name' => 'General',
        ':description' => 'Grupo inicial para validar la Fase 1.',
    ]);
    $groupId = (int) ($groupStmt->fetchColumn() ?: 0);

    if ($groupId === 0) {
        $existing = $pdo->prepare('SELECT id FROM groups WHERE name = :name AND deleted_at IS NULL LIMIT 1');
        $existing->execute([':name' => 'General']);
        $groupId = (int) $existing->fetchColumn();
    }

    $link = $pdo->prepare(
        'INSERT INTO user_groups (user_id, group_id, role)
         VALUES (:user_id, :group_id, :role)
         ON CONFLICT (user_id, group_id) DO UPDATE SET role = EXCLUDED.role, updated_at = now()'
    );
    $link->execute([
        ':user_id' => $userId,
        ':group_id' => $groupId,
        ':role' => 'admin',
    ]);

    AuditService::log($userId, 'seed_phase1', 'system', null, ['group_id' => $groupId]);
    $pdo->commit();
    echo 'Seed ejecutado. Superusuario listo: ' . $email . PHP_EOL;
} catch (Throwable $exception) {
    $pdo->rollBack();
    throw $exception;
}
