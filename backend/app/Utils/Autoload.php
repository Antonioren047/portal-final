<?php

spl_autoload_register(function (string $class): void {
    $base = dirname(__DIR__);
    $paths = [
        "{$base}/Config/{$class}.php",
        "{$base}/Core/{$class}.php",
        "{$base}/Database/{$class}.php",
        "{$base}/Controllers/{$class}.php",
        "{$base}/Middlewares/{$class}.php",
        "{$base}/Services/{$class}.php",
        "{$base}/Rag/{$class}.php",
    ];

    foreach ($paths as $path) {
        if (is_file($path)) {
            require_once $path;
            return;
        }
    }
});
