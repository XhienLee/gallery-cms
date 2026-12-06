<?php

declare(strict_types=1);

/*
 * Show the database version and apply pending migrations.
 * Migrations also run automatically on the first request after an update;
 * this is for running them on purpose, for example right after deploying.
 *
 *   php bin/migrate.php            apply pending migrations
 *   php bin/migrate.php --status   only show the current and latest version
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';

$config = Gallery\Config::load($root);
$db = Gallery\Database::connect($config['database_path']);
$migrator = new Gallery\Migrator($db, Gallery\Migrations::all());

fwrite(STDOUT, 'Database version: ' . $migrator->currentVersion() . ' · latest: ' . $migrator->latestVersion() . "\n");
if (in_array('--status', $argv, true)) {
    $pending = $migrator->pending();
    fwrite(STDOUT, $pending === [] ? "Up to date.\n" : 'Pending: ' . implode(', ', $pending) . "\n");
    exit(0);
}

try {
    $applied = $migrator->migrate();
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
fwrite(STDOUT, $applied === [] ? "Nothing to do. The database is up to date.\n" : 'Applied migrations: ' . implode(', ', $applied) . "\n");
