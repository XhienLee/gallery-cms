<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\Database;
use Gallery\Migrations;
use Gallery\Migrator;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigrationsTest extends TestCase
{
    private function db(): PDO
    {
        return Database::connect(':memory:');
    }

    public function testAFreshDatabaseIsBroughtToTheLatestVersion(): void
    {
        $db = $this->db();
        Database::migrate($db);
        $migrator = new Migrator($db, Migrations::all());
        $this->assertSame($migrator->latestVersion(), $migrator->currentVersion());
        $this->assertSame([], $migrator->pending());
        $tables = $db->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['users', 'categories', 'works', 'settings', 'activity_log', 'throttle', 'devices'] as $table) {
            $this->assertContains($table, $tables);
        }
    }

    public function testAnInstallFromBeforeMigrationsUpgradesWithoutLosingData(): void
    {
        $db = $this->db();
        (Migrations::all()[1])($db);   // tables exist, but user_version is still 0
        $db->exec("INSERT INTO settings (key, value) VALUES ('site_name', 'Kept')");
        $this->assertSame(0, (int) $db->query('PRAGMA user_version')->fetchColumn());

        Database::migrate($db);
        $this->assertSame((new Migrator($db, Migrations::all()))->latestVersion(), (int) $db->query('PRAGMA user_version')->fetchColumn());
        $this->assertSame('Kept', $db->query("SELECT value FROM settings WHERE key = 'site_name'")->fetchColumn());
    }

    public function testNewMigrationsRunOnceInOrder(): void
    {
        $db = $this->db();
        $log = [];
        $migrations = [
            2 => function (PDO $db) use (&$log): void { $log[] = 2; $db->exec('ALTER TABLE t ADD COLUMN b TEXT'); },
            1 => function (PDO $db) use (&$log): void { $log[] = 1; $db->exec('CREATE TABLE t (a TEXT)'); },
        ];
        $this->assertSame([1, 2], (new Migrator($db, $migrations))->migrate());
        $this->assertSame([], (new Migrator($db, $migrations))->migrate(), 'Nothing runs twice.');
        $this->assertSame([1, 2], $log);
        $this->assertSame(['a', 'b'], array_column($db->query('PRAGMA table_info(t)')->fetchAll(), 'name'));
    }

    public function testAFailedMigrationIsUndoneCompletely(): void
    {
        $db = $this->db();
        $migrations = [
            1 => fn (PDO $db) => $db->exec('CREATE TABLE t (a TEXT)'),
            2 => function (PDO $db): void {
                $db->exec('CREATE TABLE half_done (x TEXT)');
                $db->exec('THIS IS NOT SQL');
            },
        ];
        try {
            (new Migrator($db, $migrations))->migrate();
            $this->fail('The broken migration should have thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('migration 2 failed and was undone', $e->getMessage());
        }
        $this->assertSame(1, (int) $db->query('PRAGMA user_version')->fetchColumn());
        $tables = $db->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertNotContains('half_done', $tables);
    }

    public function testRefusesADatabaseFromANewerVersionOfTheApp(): void
    {
        $db = $this->db();
        $db->exec('PRAGMA user_version = 99');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/version 99.*Update the app files/');
        Database::migrate($db);
    }
}
