<?php

declare(strict_types=1);

/*
 * Sample content for previewing the site, for example to show a client before their work is ready.
 *
 *   php bin/demo.php            add 12 sample pieces (only on a site with no real work yet)
 *   php bin/demo.php --force    add them even though the site has real work
 *   php bin/demo.php --remove   remove every sample piece and its images (real work is never touched)
 *
 * Samples are generated shapes, captioned as samples and marked "Sample" in the admin, which
 * can also remove them with one button on the Works page.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';

$app = Gallery\App::create($root);
$demo = $app->demo();

if (in_array('--remove', $argv, true)) {
    $removed = $demo->remove();
    if ($removed > 0) {
        $app->log->add('content', 'Sample content removed', $removed . ' sample pieces · command line', 'cli');
    }
    fwrite(STDOUT, $removed === 0 ? "There were no sample pieces to remove.\n" : "Removed {$removed} sample pieces.\n");
    exit(0);
}

try {
    $added = $demo->install(in_array('--force', $argv, true));
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
$app->log->add('content', 'Sample content added', $added . ' sample pieces · command line', 'cli');
fwrite(STDOUT, "Added {$added} sample pieces. Remove them later with: php bin/demo.php --remove\n");
