<?php

class JwtService
{
    public static function generate(array $payload): string
    {
        $now = time();
        $expiresIn = (int) Env::get('JWT_EXPIRES_IN', '28800');
        $payload = array_merge($payload, [
            'iat' => $now,
            'exp' => $now + $expiresIn,
        ]);

        $header = self::base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
        $body = self::base64UrlEncode(json_encode($payload));
        $signature = self::sign("{$header}.{$body}");

        return "{$header}.{$body}.{$signature}";
    }

    public static function validate(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Token inválido');
        }

        [$header, $body, $signature] = $parts;
        $expected = self::sign("{$header}.{$body}");
        if (!hash_equals($expected, $signature)) {
            throw new RuntimeException('Firma de token inválida');
        }

        $payload = json_decode(self::base64UrlDecode($body), true);
        if (!is_array($payload) || empty($payload['exp']) || time() > (int) $payload['exp']) {
            throw new RuntimeException('Token expirado');
        }

        return $payload;
    }

    private static function sign(string $data): string
    {
        return self::base64UrlEncode(hash_hmac('sha256', $data, Env::get('JWT_SECRET'), true));
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
