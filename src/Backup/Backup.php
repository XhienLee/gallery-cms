<?php

declare(strict_types=1);

namespace Gallery\Backup;

use Closure;
use Gallery\Image\ImageProcessor;
use Gallery\Migrations;
use Gallery\Migrator;
use Gallery\Image\UploadException;
use PDO;
use Throwable;
use ZipArchive;

/**
 * Backup and restore of everything the site needs: the database, the private originals and,
 * optionally, the generated public image files.
 *
 * Zip layout:
 *   manifest.json     format version, date, counts and a SHA-256 checksum for every other file
 *   database.sqlite   works, categories, settings, the owner account and the activity log
 *   originals/        private originals, named <32 hex>.<jpg|png|webp>
 *   media/            optional: the public WebP sizes and site images, ready to serve
 *
 * Signed-in devices and rate-limit counters are left out of backups: they belong to this server.
 */
final class Backup
{
    public const FORMAT = 1;
    public const MEDIA_FILE = '#^(?:[a-f0-9]{32}-\d{1,5}\.webp|site-[a-f0-9]{32}-\d{1,4}\.png|share-[a-f0-9]{32}\.jpg)$#';
    private const ORIGINAL_FILE = '#^[a-f0-9]{32}\.(?:jpg|png|webp)$#';
    private const MAX_ENTRIES = 200_000;

    /** Restored in this order (parents before children); emptied in the reverse order. */
    private const TABLES = ['users', 'categories', 'works', 'settings', 'activity_log'];
    private const REQUIRED_TABLES = ['users', 'categories', 'works', 'settings'];

    /**
     * @param (Closure(bool): list<string>)|null $afterRestore Rebuilds extra generated files after a restore;
     *        receives whether media was included and returns notes for the owner.
     */
    public function __construct(
        private readonly PDO $db,
        private readonly string $storageDir,
        private readonly string $originalsDir,
        private readonly string $mediaDir,
        private readonly string $backupsDir,
        private readonly ImageProcessor $images,
        private readonly int $maxUnpackedBytes = 20 * 1024 * 1024 * 1024,
        private readonly ?Closure $afterRestore = null,
    ) {
    }

    /**
     * Build a backup zip in the backups folder and return its path.
     */
    public function create(bool $includeMedia): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new BackupException('Backups need PHP’s zip extension, which is not installed on this server.');
        }
        @set_time_limit(0);
        $this->ensureDir($this->backupsDir, 0700);
        $work = $this->tempDir('backup');

        try {
            $snapshot = $work . '/database.sqlite';
            $this->snapshotDatabase($snapshot, true);

            $files = ['database.sqlite' => $snapshot];
            foreach ($this->listFiles($this->originalsDir, self::ORIGINAL_FILE) as $name => $path) {
                $files['originals/' . $name] = $path;
            }
            if ($includeMedia) {
                foreach ($this->listFiles($this->mediaDir, self::MEDIA_FILE) as $name => $path) {
                    $files['media/' . $name] = $path;
                }
            }

            $manifest = [
                'app' => 'gallery-cms',
                'format' => self::FORMAT,
                'created_at' => date(DATE_ATOM),
                'include_media' => $includeMedia,
                'schema_version' => (new Migrator($this->db, Migrations::all()))->currentVersion(),
                'counts' => [
                    'works' => (int) $this->db->query('SELECT COUNT(*) FROM works')->fetchColumn(),
                    'originals' => count(array_filter(array_keys($files), static fn (string $n): bool => str_starts_with($n, 'originals/'))),
                    'media' => count(array_filter(array_keys($files), static fn (string $n): bool => str_starts_with($n, 'media/'))),
                ],
                'files' => [],
            ];

            // Two backups in the same second (a double click, or cron at the same moment) get -2, -3, …
            $stem = $this->backupsDir . '/gallery-backup-' . date('Y-m-d-His') . ($includeMedia ? '-with-images' : '');
            $zipPath = $stem . '.zip';
            for ($n = 2; file_exists($zipPath); $n++) {
                $zipPath = $stem . '-' . $n . '.zip';
            }
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new BackupException('The backup file could not be created. Check that the storage folder is writable.');
            }
            foreach ($files as $name => $path) {
                $manifest['files'][$name] = ['size' => (int) filesize($path), 'sha256' => (string) hash_file('sha256', $path)];
                $zip->addFile($path, $name);
                // Images are already compressed; storing them is faster and the zip is no bigger.
                $zip->setCompressionName($name, $name === 'database.sqlite' ? ZipArchive::CM_DEFLATE : ZipArchive::CM_STORE);
            }
            $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            if (!$zip->close()) {
                @unlink($zipPath);
                throw new BackupException('The backup file could not be written. The disk may be full.');
            }
            @chmod($zipPath, 0600);
            return $zipPath;
        } finally {
            $this->removeDir($work);
        }
    }

    /**
     * Replace the site's content with a backup. Everything is checked before anything changes;
     * if the swap fails, the previous state is put back.
     *
     * @return array{works: int, originals: int, media_included: bool, regenerated: int, missing: list<string>, notes: list<string>, safety_copy: string}
     */
    public function restore(string $zipPath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new BackupException('Restoring needs PHP’s zip extension, which is not installed on this server.');
        }
        @set_time_limit(0);

        $zip = new ZipArchive();
        if (!is_file($zipPath) || $zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new BackupException('This is not a valid backup file: it could not be opened as a zip.');
        }

        $work = $this->tempDir('restore');
        $zipOpen = true;
        try {
            $manifest = $this->readAndCheckEntries($zip);
            $this->extractVerified($zip, $manifest, $work);
            $zip->close();
            $zipOpen = false;

            $columns = $this->checkRestoredDatabase($work . '/database.sqlite');
            $includeMedia = (bool) ($manifest['include_media'] ?? false);
            $safety = $this->swapIn($work, $columns, $includeMedia);
        } catch (Throwable $e) {
            if ($zipOpen) {
                $zip->close();
            }
            $this->removeDir($work);
            throw $e instanceof BackupException ? $e : new BackupException('The restore failed and nothing was changed: ' . $e->getMessage(), 0, $e);
        }
        $this->removeDir($work);

        // Rebuild the public image files when the backup did not carry them.
        $regenerated = 0;
        $missing = [];
        if (!$includeMedia) {
            foreach ($this->db->query('SELECT id, file_key, original_ext, title FROM works')->fetchAll() as $row) {
                try {
                    $result = $this->images->regenerate((string) $row['file_key'], (string) $row['original_ext']);
                    $this->db->prepare('UPDATE works SET width = ?, height = ?, sizes = ? WHERE id = ?')
                        ->execute([$result['width'], $result['height'], json_encode($result['sizes']), $row['id']]);
                    $regenerated++;
                } catch (UploadException) {
                    $missing[] = (string) $row['title'];
                }
            }
        }
        $notes = $this->afterRestore !== null ? ($this->afterRestore)($includeMedia) : [];

        return [
            'works' => (int) $this->db->query('SELECT COUNT(*) FROM works')->fetchColumn(),
            'originals' => count($this->listFiles($this->originalsDir, self::ORIGINAL_FILE)),
            'media_included' => $includeMedia,
            'regenerated' => $regenerated,
            'missing' => $missing,
            'notes' => $notes,
            'safety_copy' => $safety,
        ];
    }

    // ------------------------------------------------------------------ checks

    /**
     * @return array<string, mixed> The manifest.
     */
    private function readAndCheckEntries(ZipArchive $zip): array
    {
        if ($zip->numFiles < 2 || $zip->numFiles > self::MAX_ENTRIES) {
            throw new BackupException('This file does not look like a backup from this site.');
        }

        $entries = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = is_array($stat) ? (string) $stat['name'] : '';
            if ($name === 'originals/' || $name === 'media/') {
                continue;
            }
            if (!$this->isAllowedEntry($name)) {
                throw new BackupException('Rejected: the backup contains an unexpected file (' . mb_substr($name, 0, 80) . ').');
            }
            if (isset($entries[$name])) {
                throw new BackupException('Rejected: the backup lists the same file twice (' . $name . ').');
            }
            $entries[$name] = (int) $stat['size'];
            $total += (int) $stat['size'];
        }

        if ($total > $this->maxUnpackedBytes) {
            throw new BackupException('Rejected: the backup unpacks to ' . format_bytes($total) . ', more than the ' . format_bytes($this->maxUnpackedBytes) . ' limit.');
        }
        $free = @disk_free_space($this->storageDir);
        if (is_float($free) && $free < $total * 2.2) {
            throw new BackupException('There is not enough free disk space to restore this backup safely (' . format_bytes($total) . ' to unpack, plus a safety copy).');
        }

        if (!isset($entries['manifest.json']) || $entries['manifest.json'] > 50 * 1024 * 1024) {
            throw new BackupException('This file does not look like a backup from this site: manifest.json is missing.');
        }
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (!is_array($manifest) || ($manifest['app'] ?? null) !== 'gallery-cms' || !is_array($manifest['files'] ?? null)) {
            throw new BackupException('This file does not look like a backup from this site: manifest.json is not readable.');
        }
        if ((int) ($manifest['format'] ?? 0) !== self::FORMAT) {
            throw new BackupException('This backup was made by a different version of the app (format ' . (int) ($manifest['format'] ?? 0) . ') and cannot be restored here.');
        }

        $listed = $manifest['files'];
        unset($entries['manifest.json']);
        if (!isset($entries['database.sqlite'])) {
            throw new BackupException('Rejected: the backup has no database.');
        }
        foreach ($entries as $name => $size) {
            $info = $listed[$name] ?? null;
            if (!is_array($info) || (int) ($info['size'] ?? -1) !== $size || !is_string($info['sha256'] ?? null)) {
                throw new BackupException('Rejected: ' . $name . ' does not match the backup’s manifest. The file may have been changed or damaged.');
            }
        }
        foreach (array_keys($listed) as $name) {
            if (!isset($entries[$name])) {
                throw new BackupException('Rejected: ' . $name . ' is listed in the manifest but missing from the backup.');
            }
        }
        if ((bool) ($manifest['include_media'] ?? false) === false) {
            foreach (array_keys($entries) as $name) {
                if (str_starts_with($name, 'media/')) {
                    throw new BackupException('Rejected: the backup contains image files its manifest does not declare.');
                }
            }
        }
        return $manifest;
    }

    private function isAllowedEntry(string $name): bool
    {
        if ($name === 'manifest.json' || $name === 'database.sqlite') {
            return true;
        }
        if (str_contains($name, '\\') || str_contains($name, '..')) {
            return false;
        }
        if (str_starts_with($name, 'originals/')) {
            return preg_match(self::ORIGINAL_FILE, substr($name, 10)) === 1;
        }
        if (str_starts_with($name, 'media/')) {
            return preg_match(self::MEDIA_FILE, substr($name, 6)) === 1;
        }
        return false;
    }

    /**
     * Copy each file out of the zip while hashing it, so nothing unverified is ever used.
     *
     * @param array<string, mixed> $manifest
     */
    private function extractVerified(ZipArchive $zip, array $manifest, string $work): void
    {
        mkdir($work . '/originals', 0700);
        mkdir($work . '/media', 0700);
        foreach ($manifest['files'] as $name => $info) {
            $in = $zip->getStream((string) $name);
            if ($in === false) {
                throw new BackupException('Rejected: ' . $name . ' could not be read from the backup.');
            }
            $target = $work . '/' . $name;
            $out = fopen($target, 'wb');
            $hash = hash_init('sha256');
            $written = 0;
            while (!feof($in)) {
                $chunk = (string) fread($in, 1 << 20);
                $written += strlen($chunk);
                if ($written > (int) $info['size']) {
                    break;
                }
                hash_update($hash, $chunk);
                fwrite($out, $chunk);
            }
            fclose($in);
            fclose($out);
            if ($written !== (int) $info['size'] || !hash_equals((string) $info['sha256'], hash_final($hash))) {
                throw new BackupException('Rejected: ' . $name . ' failed its checksum. The backup is damaged or was changed.');
            }
        }
    }

    /**
     * @return array<string, list<string>> Columns to copy per table (present in both databases).
     */
    private function checkRestoredDatabase(string $path): array
    {
        try {
            $restored = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $check = (string) $restored->query('PRAGMA integrity_check')->fetchColumn();
        } catch (Throwable) {
            throw new BackupException('Rejected: the database in the backup could not be opened. It may be damaged.');
        }
        if ($check !== 'ok') {
            throw new BackupException('Rejected: the database in the backup is damaged (' . mb_substr($check, 0, 80) . ').');
        }

        // Bring an older backup up to this version of the app; refuse one from a newer version.
        $migrator = new Migrator($restored, Migrations::all());
        if ($migrator->currentVersion() > $migrator->latestVersion()) {
            throw new BackupException('This backup was made by a newer version of the app (database version ' . $migrator->currentVersion() . '). Update the app files first, then restore it.');
        }
        try {
            $migrator->migrate();
        } catch (Throwable) {
            throw new BackupException('Rejected: the database in the backup could not be upgraded to this version of the app.');
        }
        $tables = $restored->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (self::REQUIRED_TABLES as $table) {
            if (!in_array($table, $tables, true)) {
                throw new BackupException('Rejected: the database in the backup has no ' . $table . ' table.');
            }
        }
        if ((int) $restored->query('SELECT COUNT(*) FROM users')->fetchColumn() < 1) {
            throw new BackupException('Rejected: the backup has no owner account, so nobody could sign in after restoring it.');
        }

        $columns = [];
        foreach (self::TABLES as $table) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            $mine = array_column($this->db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
            $theirs = array_column($restored->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
            $columns[$table] = array_values(array_intersect($mine, $theirs));
        }
        unset($restored);
        return $columns;
    }

    // ------------------------------------------------------------------ swap

    /**
     * @param array<string, list<string>> $columns
     * @return string The folder holding the previous state.
     */
    private function swapIn(string $work, array $columns, bool $includeMedia): string
    {
        $safety = $this->storageDir . '/pre-restore-' . date('Y-m-d-His');
        $this->ensureDir($safety . '/media', 0700);
        $this->snapshotDatabase($safety . '/database.sqlite', false);

        // 1. Files: move the current ones aside, move the restored ones in.
        $movedMedia = [];
        $hadOriginals = is_dir($this->originalsDir);
        if ($hadOriginals && !rename($this->originalsDir, $safety . '/originals')) {
            throw new BackupException('The restore failed and nothing was changed: the originals folder could not be moved.');
        }
        try {
            if (!rename($work . '/originals', $this->originalsDir)) {
                throw new BackupException('the restored originals could not be moved into place');
            }
            $this->ensureDir($this->mediaDir, 0755);
            foreach ($this->listFiles($this->mediaDir, self::MEDIA_FILE) as $name => $path) {
                if (!rename($path, $safety . '/media/' . $name)) {
                    throw new BackupException('an image file could not be moved aside');
                }
                $movedMedia[] = $name;
            }
            if ($includeMedia) {
                foreach ($this->listFiles($work . '/media', self::MEDIA_FILE) as $name => $path) {
                    if (!rename($path, $this->mediaDir . '/' . $name)) {
                        throw new BackupException('an image file could not be moved into place');
                    }
                    @chmod($this->mediaDir . '/' . $name, 0644);
                }
            }

            // 2. Database: copy the restored rows in one transaction.
            $this->db->exec('ATTACH DATABASE ' . $this->db->quote($work . '/database.sqlite') . ' AS restored');
            try {
                $this->db->beginTransaction();
                foreach (['works', 'categories', 'activity_log', 'settings', 'devices', 'throttle', 'users'] as $table) {
                    $this->db->exec('DELETE FROM main.' . $table);
                }
                foreach ($columns as $table => $cols) {
                    if ($cols === []) {
                        continue;
                    }
                    $list = implode(', ', array_map(static fn (string $c): string => '"' . str_replace('"', '""', $c) . '"', $cols));
                    $this->db->exec('INSERT INTO main.' . $table . ' (' . $list . ') SELECT ' . $list . ' FROM restored.' . $table);
                }
                $this->db->commit();
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $e;
            } finally {
                $this->db->exec('DETACH DATABASE restored');
            }
        } catch (Throwable $e) {
            // Put the previous files back.
            foreach ($this->listFiles($this->mediaDir, self::MEDIA_FILE) as $path) {
                @unlink($path);
            }
            foreach ($movedMedia as $name) {
                @rename($safety . '/media/' . $name, $this->mediaDir . '/' . $name);
            }
            if (is_dir($this->originalsDir)) {
                $this->removeDir($this->originalsDir);
            }
            if ($hadOriginals) {
                @rename($safety . '/originals', $this->originalsDir);
            }
            throw new BackupException('The restore failed and your site was put back as it was: ' . $e->getMessage() . '.', 0, $e);
        }
        return $safety;
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A consistent copy of the live database. Backups leave out signed-in devices and rate-limit counters.
     */
    private function snapshotDatabase(string $target, bool $stripServerState): void
    {
        $this->ensureDir(dirname($target), 0700);
        $this->db->exec('VACUUM INTO ' . $this->db->quote($target));
        $copy = new PDO('sqlite:' . $target, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $copy->exec('PRAGMA journal_mode = DELETE');
        if ($stripServerState) {
            $copy->exec('DELETE FROM devices');
            $copy->exec('DELETE FROM throttle');
            $copy->exec('VACUUM');
        }
        unset($copy);
        @chmod($target, 0600);
    }

    /**
     * @return array<string, string> file name => full path, sorted by name
     */
    private function listFiles(string $dir, string $pattern): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        foreach (scandir($dir) ?: [] as $name) {
            if (preg_match($pattern, $name) === 1 && is_file($dir . '/' . $name)) {
                $files[$name] = $dir . '/' . $name;
            }
        }
        ksort($files);
        return $files;
    }

    private function tempDir(string $kind): string
    {
        $dir = $this->storageDir . '/tmp-' . $kind . '-' . bin2hex(random_bytes(6));
        $this->ensureDir($dir, 0700);
        return $dir;
    }

    private function ensureDir(string $dir, int $mode): void
    {
        if (!is_dir($dir) && !mkdir($dir, $mode, true) && !is_dir($dir)) {
            throw new BackupException('The folder ' . basename($dir) . ' could not be created. Check that the storage folder is writable.');
        }
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
