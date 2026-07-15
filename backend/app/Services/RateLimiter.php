<?php

class RateLimiter
{
    public static function hit(string $bucket, string $key, int $maxAttempts, int $windowSeconds): bool
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'smart_rag_rate_limits';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $file = preg_replace('/[^a-zA-Z0-9_-]/', '_', $bucket) . '_' . hash('sha256', $key) . '.json';
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        $now = time();
        $state = ['window_start' => $now, 'attempts' => 0];

        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $state = array_merge($state, $decoded);
            }
        }

        if (($now - (int) $state['window_start']) >= $windowSeconds) {
            $state = ['window_start' => $now, 'attempts' => 0];
        }

        $state['attempts'] = (int) $state['attempts'] + 1;
        file_put_contents($path, json_encode($state), LOCK_EX);

        return $state['attempts'] <= $maxAttempts;
    }

    public static function clientKey(?int $userId = null, string $suffix = ''): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $agent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 160);
        return implode('|', array_filter([$ip, $agent, $userId !== null ? "user:{$userId}" : '', $suffix]));
    }
}
