<?php

declare(strict_types=1);

namespace Gallery;

use PDO;

final class Database
{
    public static function connect(string $path): PDO
    {
        if ($path !== ':memory:') {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0750, true);
            }
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        if ($path !== ':memory:') {
            $pdo->exec('PRAGMA journal_mode = WAL');
        }
        return $pdo;
    }

    /**
     * Bring the database schema up to date by running any pending migrations.
     */
    public static function migrate(PDO $pdo): void
    {
        (new Migrator($pdo, Migrations::all()))->migrate();
    }

    /**
     * Default categories and settings for a new install. Safe to run more than once.
     */
    public static function seed(PDO $pdo): void
    {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
        if ($count === 0) {
            $insert = $pdo->prepare('INSERT INTO categories (name, slug, mat, position) VALUES (?, ?, ?, ?)');
            foreach ([['Design', 'design', 'white'], ['Art', 'art', 'ivory'], ['Photography', 'photography', 'black']] as $i => $row) {
                $insert->execute([$row[0], $row[1], $row[2], $i]);
            }
        }
        $insertSetting = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)');
        foreach (Settings::DEFAULTS as $key => $value) {
            $insertSetting->execute([$key, $value]);
        }
    }
}
