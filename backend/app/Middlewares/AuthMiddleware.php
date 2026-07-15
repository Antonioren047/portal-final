<?php

class AuthMiddleware
{
    public static function user(Request $request): array
    {
        $token = $request->bearerToken();
        if (!$token) {
            Response::json(['error' => 'No autenticado'], 401);
            exit;
        }

        try {
            $payload = JwtService::validate($token);
        } catch (RuntimeException $exception) {
            Response::json(['error' => 'Token inválido o expirado'], 401);
            exit;
        }

        $stmt = Connection::get()->prepare(
            'SELECT id, name, email, global_role, active FROM users WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $payload['user_id'] ?? 0]);
        $user = $stmt->fetch();

        if (!$user || !$user['active']) {
            Response::json(['error' => 'Usuario inactivo o no encontrado'], 401);
            exit;
        }

        return $user;
    }

    public static function superuser(Request $request): array
    {
        $user = self::user($request);
        if ($user['global_role'] !== 'superuser') {
            Response::json(['error' => 'No autorizado'], 403);
            exit;
        }

        return $user;
    }
}
