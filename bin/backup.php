<?php

declare(strict_types=1);

/*
 * Make a backup from the command line (also works from cron).
 *
 *   php bin/backup.php                       database + originals
 *   php bin/backup.php --with-images         also the resized images (best for moving servers)
 *   php bin/backup.php --keep=7              then delete all but the 7 newest backups
 *
 * Backups are written to storage/backups/. Copy them somewhere off the server too.
 * Nightly at 03:15, keeping a week:   15 3 * * * cd /path/to/gallery-cms && php bin/backup.php --keep=7
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';

$options = getopt('', ['with-images', 'keep:', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "Usage: php bin/backup.php [--with-images] [--keep=N]\n");
    exit(0);
}

$app = Gallery\App::create($root);
try {
    $path = $app->backup()->create(isset($options['with-images']));
} catch (Gallery\Backup\BackupException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
$app->settings->save(['last_backup_at' => (string) time()]);
$app->log->add('settings', 'Backup made', (isset($options['with-images']) ? 'With image sizes' : 'Without image sizes') . ' · command line', 'cli');
fwrite(STDOUT, 'Backup written: ' . $path . ' (' . format_bytes((int) filesize($path)) . ")\n");

if (isset($options['keep'])) {
    $keep = max(1, (int) $options['keep']);
    $all = glob(rtrim((string) $app->config['backups_path'], '/') . '/gallery-backup-*.zip') ?: [];
    usort($all, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
    foreach (array_slice($all, $keep) as $old) {
        unlink($old);
        fwrite(STDOUT, 'Removed old backup: ' . basename($old) . "\n");
    }
}
