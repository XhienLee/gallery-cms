<?php

declare(strict_types=1);

// Works with or without Composer: production needs no third-party packages.
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Gallery\\')) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen('Gallery\\'))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require_once __DIR__ . '/helpers.php';
