<?php

declare(strict_types=1);

namespace Gallery;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Runs pending migrations. Each one runs in its own transaction together with the version
 * bump, so a failed migration leaves the database exactly as it was.
 */
final class Migrator
{
    /** @var array<int, callable(PDO): void> */
    private array $migrations;

    /**
     * @param array<int, callable(PDO): void> $migrations
     */
    public function __construct(private readonly PDO $db, array $migrations)
    {
        ksort($migrations);
        $this->migrations = $migrations;
    }

    public function currentVersion(): int
    {
        return (int) $this->db->query('PRAGMA user_version')->fetchColumn();
    }

    public function latestVersion(): int
    {
        return $this->migrations === [] ? 0 : (int) array_key_last($this->migrations);
    }

    /**
     * @return list<int> Versions that have not run yet.
     */
    public function pending(): array
    {
        $current = $this->currentVersion();
        return array_values(array_filter(array_keys($this->migrations), static fn (int $v): bool => $v > $current));
    }

    /**
     * @return list<int> Versions that were applied now.
     */
    public function migrate(): array
    {
        $latest = $this->latestVersion();
        if ($this->currentVersion() > $latest) {
            throw new RuntimeException(sprintf(
                'The database is at version %d, but this copy of the app only knows up to version %d. Update the app files before using this database.',
                $this->currentVersion(),
                $latest,
            ));
        }

        $applied = [];
        foreach ($this->pending() as $version) {
            // IMMEDIATE takes the write lock first, so two requests cannot run the same migration.
            $this->db->exec('BEGIN IMMEDIATE');
            try {
                if ($this->currentVersion() >= $version) {
                    $this->db->exec('COMMIT');
                    continue;
                }
                ($this->migrations[$version])($this->db);
                $this->db->exec('PRAGMA user_version = ' . $version);
                $this->db->exec('COMMIT');
                $applied[] = $version;
            } catch (Throwable $e) {
                $this->db->exec('ROLLBACK');
                throw new RuntimeException('Database migration ' . $version . ' failed and was undone: ' . $e->getMessage(), 0, $e);
            }
        }
        return $applied;
    }
}
