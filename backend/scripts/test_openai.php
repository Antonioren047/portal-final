<?php

require_once __DIR__ . '/bootstrap.php';

try {
    Env::require(['OPENAI_API_KEY']);
} catch (Throwable $exception) {
    echo 'No se pudo conectar con OpenAI. Verifica OPENAI_API_KEY, permisos, facturación o modelo configurado.' . PHP_EOL;
    exit(1);
}

echo 'OpenAI se validará en una fase posterior. La API key está configurada sin exponer su valor.' . PHP_EOL;
