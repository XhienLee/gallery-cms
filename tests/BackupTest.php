<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\ActivityLog;
use Gallery\Backup\Backup;
use Gallery\Backup\BackupException;
use Gallery\Database;
use Gallery\Image\ImageProcessor;
use Gallery\Security\Auth;
use Gallery\Security\Throttle;
use Gallery\Works;
use PDO;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class BackupTest extends TestCase
{
    private Fixtures $fx;
    private PDO $db;
    private string $storage;
    private string $media;
    private ImageProcessor $images;
    private Works $works;

    protected function setUp(): void
    {
        $this->fx = new Fixtures();
        $this->storage = $this->fx->dir('storage');
        $this->media = $this->fx->dir('media');
        $this->db = Database::connect($this->storage . '/database.sqlite');
        Database::migrate($this->db);
        Database::seed($this->db);
        $this->images = new ImageProcessor($this->media, $this->storage . '/originals', [400, 1000]);
        $this->works = new Works($this->db);

        $session = [];
        $auth = new Auth($this->db, new Throttle($this->db), new ActivityLog($this->db), $session);
        $auth->createUser('owner@example.com', 'a long enough password');
        $auth->attempt('owner@example.com', 'a long enough password', '203.0.113.9', 'test');
        $this->addWork('Harbour', 1200, 800);
        $this->addWork('Poster', 600, 900);
    }

    protected function tearDown(): void
    {
        unset($this->db);
        $this->fx->cleanup();
    }

    private function backup(int $maxBytes = 1 << 30): Backup
    {
        return new Backup($this->db, $this->storage, $this->storage . '/originals', $this->media, $this->storage . '/backups', $this->images, $maxBytes);
    }

    private function addWork(string $title, int $w, int $h): int
    {
        $image = $this->images->store($this->fx->png($w, $h), 'image/png');
        return $this->works->create($image, $title, null);
    }

    /**
     * @return list<string>
     */
    private function zipEntries(string $zip): array
    {
        $z = new ZipArchive();
        $z->open($zip);
        $names = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $names[] = (string) $z->getNameIndex($i);
        }
        $z->close();
        sort($names);
        return $names;
    }

    public function testBackupHasDatabaseOriginalsAndManifestButNoImageSizesByDefault(): void
    {
        $zip = $this->backup()->create(false);
        $entries = $this->zipEntries($zip);

        $this->assertContains('manifest.json', $entries);
        $this->assertContains('database.sqlite', $entries);
        $this->assertCount(2, array_filter($entries, static fn (string $e): bool => str_starts_with($e, 'originals/')));
        $this->assertSame([], array_filter($entries, static fn (string $e): bool => str_starts_with($e, 'media/')));
    }

    public function testBackupCanIncludeTheImageSizes(): void
    {
        $zip = $this->backup()->create(true);
        $media = array_filter($this->zipEntries($zip), static fn (string $e): bool => str_starts_with($e, 'media/'));
        // Harbour: 400 + 1000; Poster (600 wide): 400 + 600.
        $this->assertCount(4, $media);
        $this->assertStringContainsString('with-images', basename($zip));
    }

    public function testBackupLeavesOutSignedInDevicesButKeepsTheAccount(): void
    {
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) FROM devices')->fetchColumn());
        $zip = $this->backup()->create(false);

        $z = new ZipArchive();
        $z->open($zip);
        $copy = $this->storage . '/inspect.sqlite';
        file_put_contents($copy, $z->getFromName('database.sqlite'));
        $z->close();
        $inspect = new PDO('sqlite:' . $copy);
        $this->assertSame(0, (int) $inspect->query('SELECT COUNT(*) FROM devices')->fetchColumn());
        $this->assertSame(1, (int) $inspect->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame(2, (int) $inspect->query('SELECT COUNT(*) FROM works')->fetchColumn());
    }

    public function testRestoreBringsBackWorksAndRemakesImageSizes(): void
    {
        $zip = $this->backup()->create(false);

        // Change the site after the backup.
        $first = $this->works->all()[0];
        $this->images->delete($first['file_key'], $first['original_ext'], $first['sizes']);
        $this->works->delete($first['id']);
        $this->addWork('Added later', 500, 500);
        $this->db->exec("UPDATE settings SET value = 'Changed' WHERE key = 'site_name'");

        $result = $this->backup()->restore($zip);

        $this->assertSame(2, $result['works']);
        $this->assertFalse($result['media_included']);
        $this->assertSame(2, $result['regenerated']);
        $this->assertSame([], $result['missing']);
        $this->assertSame(['Poster', 'Harbour'], array_column($this->works->all(), 'title'), 'Same pieces, same order as when the backup was made.');
        $this->assertSame('The Gallery', (string) $this->db->query("SELECT value FROM settings WHERE key = 'site_name'")->fetchColumn());
        foreach ($this->works->all() as $work) {
            foreach ($work['sizes'] as $size) {
                $this->assertFileExists($this->images->sizePath($work['file_key'], $size));
            }
        }
        // The piece added after the backup is gone, files included; the old state is kept aside.
        $this->assertCount(4, glob($this->media . '/*.webp') ?: []);
        $this->assertDirectoryExists($result['safety_copy'] . '/originals');
        $this->assertFileExists($result['safety_copy'] . '/database.sqlite');
        // Everyone is signed out.
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) FROM devices')->fetchColumn());
    }

    public function testRestoreWithImageSizesNeedsNoRebuild(): void
    {
        $zip = $this->backup()->create(true);
        foreach (glob($this->media . '/*.webp') ?: [] as $file) {
            unlink($file);
        }
        $result = $this->backup()->restore($zip);
        $this->assertTrue($result['media_included']);
        $this->assertSame(0, $result['regenerated']);
        $this->assertCount(4, glob($this->media . '/*.webp') ?: []);
    }

    /**
     * Rebuild a backup with one file changed, keeping the manifest as it was.
     *
     * @param callable(ZipArchive): void $tamper
     */
    private function tampered(callable $tamper): string
    {
        $source = $this->backup()->create(false);
        $target = $this->storage . '/tampered-' . bin2hex(random_bytes(3)) . '.zip';
        copy($source, $target);
        $zip = new ZipArchive();
        $zip->open($target);
        $tamper($zip);
        $zip->close();
        return $target;
    }

    public function testTwoBackupsInTheSameSecondBothSucceed(): void
    {
        $first = $this->backup()->create(false);
        $second = $this->backup()->create(false);
        $this->assertNotSame($first, $second);
        $this->assertFileExists($first);
        $this->assertFileExists($second);
    }

    public function testRejectsAFileThatFailsItsChecksum(): void
    {
        $zip = $this->tampered(function (ZipArchive $z): void {
            $name = (string) $z->getNameIndex(array_values(array_filter(range(0, $z->numFiles - 1), fn (int $i): bool => str_starts_with((string) $z->getNameIndex($i), 'originals/')))[0]);
            $bytes = (string) $z->getFromName($name);
            $bytes[100] = $bytes[100] === 'A' ? 'B' : 'A';
            $z->addFromString($name, $bytes);
        });
        $this->expectException(BackupException::class);
        $this->expectExceptionMessageMatches('/checksum/');
        $this->backup()->restore($zip);
    }

    public function testRejectsZipSlipPaths(): void
    {
        $zip = $this->tampered(fn (ZipArchive $z) => $z->addFromString('originals/../../config.php', '<?php echo 1;'));
        $this->expectExceptionObject(new BackupException('Rejected: the backup contains an unexpected file (originals/../../config.php).'));
        $this->backup()->restore($zip);
    }

    public function testRejectsUnexpectedFilesSuchAsPhp(): void
    {
        $zip = $this->tampered(fn (ZipArchive $z) => $z->addFromString('media/shell.php', '<?php system($_GET["c"]);'));
        $this->expectException(BackupException::class);
        $this->expectExceptionMessageMatches('/unexpected file/');
        $this->backup()->restore($zip);
    }

    public function testRejectsFilesMissingFromTheManifest(): void
    {
        $zip = $this->tampered(fn (ZipArchive $z) => $z->addFromString('originals/' . str_repeat('a', 32) . '.png', 'extra'));
        $this->expectException(BackupException::class);
        $this->expectExceptionMessageMatches('/does not match the backup’s manifest/');
        $this->backup()->restore($zip);
    }

    public function testRejectsADamagedDatabase(): void
    {
        $zip = $this->tampered(function (ZipArchive $z): void {
            $db = 'not a database at all';
            $manifest = json_decode((string) $z->getFromName('manifest.json'), true);
            $manifest['files']['database.sqlite'] = ['size' => strlen($db), 'sha256' => hash('sha256', $db)];
            $z->addFromString('database.sqlite', $db);
            $z->addFromString('manifest.json', (string) json_encode($manifest));
        });
        $this->expectException(BackupException::class);
        $this->expectExceptionMessageMatches('/database in the backup/');
        $this->backup()->restore($zip);
    }

    public function testRejectsBackupsThatUnpackBeyondTheLimit(): void
    {
        $zip = $this->backup()->create(false);
        $this->expectException(BackupException::class);
        $this->expectExceptionMessageMatches('/unpacks to .* limit/');
        $this->backup(1024)->restore($zip);
    }

    public function testRejectsFilesThatAreNotZips(): void
    {
        $fake = $this->fx->write('backup.zip', 'just text');
        $this->expectExceptionObject(new BackupException('This is not a valid backup file: it could not be opened as a zip.'));
        $this->backup()->restore($fake);
    }

    public function testOlderBackupsAreUpgradedAndNewerOnesRefused(): void
    {
        $latest = (new \Gallery\Migrator($this->db, \Gallery\Migrations::all()))->latestVersion();

        // A backup made before migrations existed has user_version 0: it is upgraded on restore.
        $old = $this->tampered(function (ZipArchive $z) {
            $copy = $this->storage . '/old.sqlite';
            file_put_contents($copy, $z->getFromName('database.sqlite'));
            (new PDO('sqlite:' . $copy))->exec('PRAGMA user_version = 0');
            $bytes = (string) file_get_contents($copy);
            $manifest = json_decode((string) $z->getFromName('manifest.json'), true);
            $manifest['files']['database.sqlite'] = ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
            $z->addFromString('database.sqlite', $bytes);
            $z->addFromString('manifest.json', (string) json_encode($manifest));
        });
        $this->backup()->restore($old);
        $this->assertSame($latest, (int) $this->db->query('PRAGMA user_version')->fetchColumn());

        // A backup from a newer app version is refused before anything changes.
        $newer = $this->tampered(function (ZipArchive $z) {
            $copy = $this->storage . '/newer.sqlite';
            file_put_contents($copy, $z->getFromName('database.sqlite'));
            (new PDO('sqlite:' . $copy))->exec('PRAGMA user_version = 99');
            $bytes = (string) file_get_contents($copy);
            $manifest = json_decode((string) $z->getFromName('manifest.json'), true);
            $manifest['files']['database.sqlite'] = ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
            $z->addFromString('database.sqlite', $bytes);
            $z->addFromString('manifest.json', (string) json_encode($manifest));
        });
        $this->expectException(BackupException::class);
        $this->expectExceptionMessageMatches('/newer version of the app/');
        $this->backup()->restore($newer);
    }

    public function testManifestRecordsTheSchemaVersion(): void
    {
        $zip = new ZipArchive();
        $zip->open($this->backup()->create(false));
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->close();
        $this->assertSame((new \Gallery\Migrator($this->db, \Gallery\Migrations::all()))->latestVersion(), $manifest['schema_version']);
    }

    public function testAFailedRestoreChangesNothing(): void
    {
        $before = array_column($this->works->all(), 'title');
        $originals = glob($this->storage . '/originals/*') ?: [];
        $zip = $this->tampered(fn (ZipArchive $z) => $z->addFromString('evil.txt', 'x'));
        try {
            $this->backup()->restore($zip);
            $this->fail('Restore should have been rejected.');
        } catch (BackupException) {
        }
        $this->assertSame($before, array_column($this->works->all(), 'title'));
        $this->assertSame($originals, glob($this->storage . '/originals/*') ?: []);
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) FROM devices')->fetchColumn());
    }
}
