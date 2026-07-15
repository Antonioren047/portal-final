<?php

require_once __DIR__ . '/bootstrap.php';

Env::require(['DATABASE_URL', 'DATABASE_USER', 'DATABASE_PASSWORD', 'JWT_SECRET']);

$pdo = Connection::get();
$pdo->exec('DROP TABLE IF EXISTS file_chunks, file_versions, files, audit_logs, user_groups, groups, users, schema_migrations CASCADE');
echo 'Base de datos reiniciada. Ejecuta migrate.php y seed.php.' . PHP_EOL;
