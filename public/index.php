<?php

declare(strict_types=1);

// Built-in server (php -S): let it serve real files such as CSS, JS and media directly.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

$app = Gallery\App::create(dirname(__DIR__));
$app->handle(Gallery\Http\Request::fromGlobals())->send();
