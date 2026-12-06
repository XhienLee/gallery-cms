<?php

declare(strict_types=1);

namespace Gallery;

use PDO;

/**
 * Every change to the database schema, in order. Never edit a migration that has shipped:
 * add a new one with the next number instead. The database stores the number of the last
 * migration it ran (PRAGMA user_version), so each one runs exactly once.
 */
final class Migrations
{
    /**
     * @return array<int, callable(PDO): void>
     */
    public static function all(): array
    {
        return [
            // 1: the original V1 schema. "IF NOT EXISTS" lets installs made before
            //    migrations existed (version 0, tables already there) pass straight through.
            1 => static function (PDO $db): void {
                $db->exec(<<<'SQL'
                    CREATE TABLE IF NOT EXISTS users (
                        id INTEGER PRIMARY KEY,
                        email TEXT NOT NULL UNIQUE COLLATE NOCASE,
                        password_hash TEXT NOT NULL,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    );

                    CREATE TABLE IF NOT EXISTS categories (
                        id INTEGER PRIMARY KEY,
                        name TEXT NOT NULL,
                        slug TEXT NOT NULL UNIQUE,
                        mat TEXT NOT NULL DEFAULT 'grey',
                        position INTEGER NOT NULL DEFAULT 0
                    );

                    CREATE TABLE IF NOT EXISTS works (
                        id INTEGER PRIMARY KEY,
                        file_key TEXT NOT NULL UNIQUE,
                        original_ext TEXT NOT NULL,
                        width INTEGER NOT NULL,
                        height INTEGER NOT NULL,
                        sizes TEXT NOT NULL,
                        title TEXT NOT NULL DEFAULT '',
                        caption TEXT NOT NULL DEFAULT '',
                        alt TEXT NOT NULL DEFAULT '',
                        category_id INTEGER REFERENCES categories(id) ON DELETE SET NULL,
                        featured INTEGER NOT NULL DEFAULT 0,
                        visible INTEGER NOT NULL DEFAULT 0,
                        position INTEGER NOT NULL DEFAULT 0,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE INDEX IF NOT EXISTS works_position ON works (position);

                    CREATE TABLE IF NOT EXISTS settings (
                        key TEXT PRIMARY KEY,
                        value TEXT NOT NULL
                    );

                    CREATE TABLE IF NOT EXISTS activity_log (
                        id INTEGER PRIMARY KEY,
                        at INTEGER NOT NULL,
                        kind TEXT NOT NULL,
                        event TEXT NOT NULL,
                        detail TEXT NOT NULL DEFAULT '',
                        ip TEXT NOT NULL DEFAULT ''
                    );
                    CREATE INDEX IF NOT EXISTS activity_at ON activity_log (at);

                    CREATE TABLE IF NOT EXISTS throttle (
                        id INTEGER PRIMARY KEY,
                        bucket TEXT NOT NULL,
                        at INTEGER NOT NULL
                    );
                    CREATE INDEX IF NOT EXISTS throttle_bucket ON throttle (bucket, at);

                    CREATE TABLE IF NOT EXISTS devices (
                        id TEXT PRIMARY KEY,
                        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                        user_agent TEXT NOT NULL DEFAULT '',
                        ip TEXT NOT NULL DEFAULT '',
                        created_at INTEGER NOT NULL,
                        last_seen_at INTEGER NOT NULL
                    );
                    SQL);
            },

            // 2: mark sample pieces made by bin/demo.php, so they can be removed in one go.
            2 => static function (PDO $db): void {
                if (!self::hasColumn($db, 'works', 'is_demo')) {
                    $db->exec('ALTER TABLE works ADD COLUMN is_demo INTEGER NOT NULL DEFAULT 0');
                }
            },
        ];
    }

    /**
     * For migrations that add a column: safe to run on a database that already has it.
     */
    public static function hasColumn(PDO $db, string $table, string $column): bool
    {
        $columns = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC), 'name');
        return in_array($column, $columns, true);
    }
}
