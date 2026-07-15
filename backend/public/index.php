<?php

require_once dirname(__DIR__) . '/app/Utils/Autoload.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    Env::load();
    Env::require(['DATABASE_URL', 'DATABASE_USER', 'DATABASE_PASSWORD', 'JWT_SECRET']);

    $router = new Router();
    $auth = new AuthController();
    $users = new UserController();
    $groups = new GroupController();
    $files = new FileController();
    $audit = new AuditController();
    $chat = new ChatController();

    $router->add('POST', '/api/auth/login', [$auth, 'login']);
    $router->add('POST', '/api/auth/logout', [$auth, 'logout']);
    $router->add('GET', '/api/auth/me', [$auth, 'me']);

    $router->add('GET', '/api/users', [$users, 'index']);
    $router->add('POST', '/api/users', [$users, 'store']);
    $router->add('GET', '/api/users/:id', [$users, 'show']);
    $router->add('PUT', '/api/users/:id', [$users, 'update']);
    $router->add('POST', '/api/users/:id/change-password', [$users, 'changePassword']);
    $router->add('DELETE', '/api/users/:id', [$users, 'destroy']);
    $router->add('GET', '/api/users/:id/groups', [$users, 'groups']);
    $router->add('POST', '/api/users/:id/groups', [$users, 'addGroup']);
    $router->add('PUT', '/api/users/:id/groups/:groupId', [$users, 'updateGroup']);
    $router->add('DELETE', '/api/users/:id/groups/:groupId', [$users, 'removeGroup']);
    $router->add('GET', '/api/users/:id/permissions', [$users, 'permissions']);
    $router->add('PUT', '/api/users/:id/permissions', [$users, 'updatePermissions']);

    $router->add('GET', '/api/groups', [$groups, 'index']);
    $router->add('POST', '/api/groups', [$groups, 'store']);
    $router->add('GET', '/api/groups/:id', [$groups, 'show']);
    $router->add('PUT', '/api/groups/:id', [$groups, 'update']);
    $router->add('DELETE', '/api/groups/:id', [$groups, 'destroy']);
    $router->add('GET', '/api/groups/:id/users', [$groups, 'users']);

    $router->add('POST', '/api/files/upload', [$files, 'upload']);
    $router->add('GET', '/api/files', [$files, 'index']);
    $router->add('GET', '/api/files/:id', [$files, 'show']);
    $router->add('GET', '/api/files/:id/preview', [$files, 'preview']);
    $router->add('PUT', '/api/files/:id', [$files, 'update']);
    $router->add('POST', '/api/files/:id/replace', [$files, 'replace']);
    $router->add('POST', '/api/files/:id/process', [$files, 'processStub']);
    $router->add('POST', '/api/files/:id/reprocess', [$files, 'processStub']);
    $router->add('DELETE', '/api/files/:id', [$files, 'destroy']);
    $router->add('GET', '/api/files/:id/chunks', [$files, 'chunksStub']);
    $router->add('GET', '/api/files/:id/versions', [$files, 'versions']);
    $router->add('GET', '/api/files/:id/versions/:versionId', [$files, 'versionDetail']);
    $router->add('GET', '/api/files/:id/processing-status', [$files, 'show']);
    $router->add('POST', '/api/files/:id/versions/:versionId/activate', [$files, 'activateVersion']);
    $router->add('PUT', '/api/files/:id/policy-metadata', [$files, 'updatePolicy']);

    $router->add('GET', '/api/audit', [$audit, 'index']);

    $router->add('POST', '/api/chat/message', [$chat, 'message']);
    $router->add('GET', '/api/chat/sessions', [$chat, 'sessions']);
    $router->add('GET', '/api/chat/sessions/:id', [$chat, 'show']);
    $router->add('DELETE', '/api/chat/sessions/:id', [$chat, 'destroy']);

    $router->dispatch(new Request());
} catch (Throwable $exception) {
    error_log(sprintf(
        'SmartRAG backend error: %s in %s:%d',
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    ));
    $isDev = Env::get('APP_ENV', 'production') === 'development';
    Response::json([
        'error' => 'Error interno del servidor',
        'detail' => $isDev ? $exception->getMessage() : null,
    ], 500);
}
