<?php

require_once __DIR__ . '/bootstrap.php';

Env::require(['DATABASE_URL', 'DATABASE_USER', 'DATABASE_PASSWORD', 'JWT_SECRET']);
$pdo = Connection::get();
$migrationsDir = dirname(__DIR__, 2) . '/database/migrations';

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        id BIGSERIAL PRIMARY KEY,
        migration VARCHAR(255) NOT NULL UNIQUE,
        executed_at TIMESTAMPTZ NOT NULL DEFAULT now()
    )'
);

$files = glob($migrationsDir . '/*.sql') ?: [];
sort($files);

foreach ($files as $file) {
    $name = basename($file);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE migration = :migration');
    $stmt->execute([':migration' => $name]);
    if ((int) $stmt->fetchColumn() > 0) {
        echo "Saltando {$name}" . PHP_EOL;
        continue;
    }

    $pdo->beginTransaction();
    try {
        $pdo->exec(file_get_contents($file));
        $insert = $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (:migration)');
        $insert->execute([':migration' => $name]);
        $pdo->commit();
        echo "Migrada {$name}" . PHP_EOL;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}
