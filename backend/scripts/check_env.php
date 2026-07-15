<?php

require_once __DIR__ . '/bootstrap.php';

$checks = [
    'DATABASE_URL' => fn() => Env::get('DATABASE_URL') !== null && Env::get('DATABASE_URL') !== '',
    'DATABASE_USER' => fn() => Env::get('DATABASE_USER') !== null && Env::get('DATABASE_USER') !== '',
    'DATABASE_PASSWORD' => fn() => Env::get('DATABASE_PASSWORD') !== null && Env::get('DATABASE_PASSWORD') !== '',
    'JWT_SECRET' => fn() => Env::get('JWT_SECRET') !== null && Env::get('JWT_SECRET') !== '',
    'OPENAI_API_KEY' => fn() => Env::get('OPENAI_API_KEY') !== null && Env::get('OPENAI_API_KEY') !== '',
    'STORAGE_PATH' => function () {
        $path = Env::get('STORAGE_PATH', '../storage');
        $absolute = realpath(dirname(__DIR__) . '/' . $path) ?: dirname(__DIR__) . '/' . $path;
        return is_dir($absolute) || mkdir($absolute, 0775, true);
    },
    'MAX_UPLOAD_MB' => fn() => is_numeric(Env::get('MAX_UPLOAD_MB')),
    'POLICY_EXPIRATION_WARNING_DAYS' => fn() => is_numeric(Env::get('POLICY_EXPIRATION_WARNING_DAYS')),
    'POPPLER_BIN_PATH' => function () {
        $path = Env::get('POPPLER_BIN_PATH', '');
        if ($path === '') {
            return true;
        }
        return is_file(rtrim($path, '/\\') . DIRECTORY_SEPARATOR . (stripos(PHP_OS, 'WIN') === 0 ? 'pdftotext.exe' : 'pdftotext'));
    },
];

$failed = false;
foreach ($checks as $name => $check) {
    $ok = $check();
    echo $name . ': ' . ($ok ? 'configurado' : 'faltante') . PHP_EOL;
    if (!$ok) {
        $failed = true;
    }
}

exit($failed ? 1 : 0);
