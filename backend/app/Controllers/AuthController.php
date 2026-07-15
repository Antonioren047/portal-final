<?php

class AuthController
{
    public function login(Request $request): void
    {
        $data = $request->json();
        $email = strtolower(trim($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if (!RateLimiter::hit('login', RateLimiter::clientKey(null, $email), 8, 300)) {
            Response::json(['error' => 'Demasiados intentos. Espera unos minutos antes de volver a intentar.'], 429);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            Response::json(['error' => 'Credenciales inválidas'], 422);
            return;
        }

        $stmt = Connection::get()->prepare(
            'SELECT id, name, email, password_hash, global_role, active
             FROM users WHERE email = :email AND deleted_at IS NULL'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !$user['active'] || !password_verify($password, $user['password_hash'])) {
            Response::json(['error' => 'Credenciales inválidas'], 401);
            return;
        }

        $token = JwtService::generate([
            'user_id' => (int) $user['id'],
            'email' => $user['email'],
        ]);

        AuditService::log((int) $user['id'], 'login', 'auth', (int) $user['id']);
        Response::json([
            'token' => $token,
            'user' => $this->publicUser($user),
        ]);
    }

    public function me(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $groups = $this->groupsForUser((int) $user['id']);
        Response::json(['user' => $this->publicUser($user), 'groups' => $groups]);
    }

    public function logout(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        AuditService::log((int) $user['id'], 'logout', 'auth', (int) $user['id']);
        Response::json(['ok' => true]);
    }

    private function groupsForUser(int $userId): array
    {
        $stmt = Connection::get()->prepare(
            'SELECT g.id, g.name, g.description, ug.role
             FROM user_groups ug
             JOIN groups g ON g.id = ug.group_id
             WHERE ug.user_id = :user_id AND g.active = true AND g.deleted_at IS NULL
             ORDER BY g.name'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    private function publicUser(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'globalRole' => $user['global_role'],
        ];
    }
}
