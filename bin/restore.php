<?php

declare(strict_types=1);

/*
 * Restore a backup from the command line. Use this for backups too big to upload.
 *
 *   php bin/restore.php path/to/gallery-backup.zip
 *   php bin/restore.php path/to/gallery-backup.zip --yes     skip the confirmation question
 *
 * Everything is checked before anything changes. The current site is kept in
 * storage/pre-restore-<date>/ in case you need it back. Everyone is signed out.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';

$args = array_values(array_filter(array_slice($argv, 1), static fn (string $a): bool => !str_starts_with($a, '--')));
$yes = in_array('--yes', $argv, true);
if (count($args) !== 1) {
    fwrite(STDOUT, "Usage: php bin/restore.php path/to/gallery-backup.zip [--yes]\n");
    exit(1);
}
$zip = $args[0];
if (!is_file($zip)) {
    fwrite(STDERR, "File not found: {$zip}\n");
    exit(1);
}

if (!$yes) {
    fwrite(STDOUT, "This replaces all works, categories, settings and the owner account with the backup.\nType restore to continue: ");
    if (trim((string) fgets(STDIN)) !== 'restore') {
        fwrite(STDOUT, "Cancelled. Nothing was changed.\n");
        exit(1);
    }
}

$app = Gallery\App::create($root);
try {
    $result = $app->backup()->restore($zip);
} catch (Gallery\Backup\BackupException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$detail = $result['works'] . ' works · ' . ($result['media_included'] ? 'image sizes included' : $result['regenerated'] . ' image sizes remade');
$app->log->add('settings', 'Restored from backup', $detail . ' · command line', 'cli');
fwrite(STDOUT, "Restored: {$detail}.\n");
foreach ($result['missing'] as $title) {
    fwrite(STDOUT, "  No original, images not remade: {$title}\n");
}
foreach ($result['notes'] as $note) {
    fwrite(STDOUT, "  {$note}\n");
}
fwrite(STDOUT, "Previous site kept in: {$result['safety_copy']}\nEveryone has been signed out. Sign in with the password from the backup.\n");
