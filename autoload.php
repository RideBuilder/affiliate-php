<?php

declare(strict_types=1);

// Minimal PSR-4 autoloader so the SDK runs with plain `php` (no Composer install needed) — the analog of
// running the Python SDK over PYTHONPATH. Real consumers get the same mapping via composer.json's autoload.
spl_autoload_register(static function (string $class): void {
    $prefix = 'RideBuilder\\Affiliate\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
});
