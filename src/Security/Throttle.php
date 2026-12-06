<?php

declare(strict_types=1);

namespace Gallery\Security;

use Closure;
use PDO;

/**
 * Sliding-window counter stored in SQLite, used for sign-in lockout and rate limits.
 */
final class Throttle
{
    /** @var Closure(): int */
    private Closure $clock;

    /**
     * @param (Closure(): int)|null $clock
     */
    public function __construct(private readonly PDO $db, ?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function now(): int
    {
        return ($this->clock)();
    }

    public function hit(string $bucket): void
    {
        $this->db->prepare('INSERT INTO throttle (bucket, at) VALUES (?, ?)')->execute([$bucket, $this->now()]);
    }

    public function count(string $bucket, int $windowSeconds): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM throttle WHERE bucket = ? AND at > ?');
        $stmt->execute([$bucket, $this->now() - $windowSeconds]);
        return (int) $stmt->fetchColumn();
    }

    public function tooMany(string $bucket, int $max, int $windowSeconds): bool
    {
        return $this->count($bucket, $windowSeconds) >= $max;
    }

    /**
     * Seconds until the bucket drops below $max again (0 when it already is).
     */
    public function retryAfter(string $bucket, int $max, int $windowSeconds): int
    {
        if (!$this->tooMany($bucket, $max, $windowSeconds)) {
            return 0;
        }
        $stmt = $this->db->prepare('SELECT at FROM throttle WHERE bucket = ? AND at > ? ORDER BY at DESC LIMIT 1 OFFSET ?');
        $stmt->execute([$bucket, $this->now() - $windowSeconds, $max - 1]);
        $at = (int) $stmt->fetchColumn();
        return max(1, $at + $windowSeconds - $this->now());
    }

    public function clear(string $bucket): void
    {
        $this->db->prepare('DELETE FROM throttle WHERE bucket = ?')->execute([$bucket]);
    }

    public function prune(int $olderThanSeconds = 86400): void
    {
        $this->db->prepare('DELETE FROM throttle WHERE at < ?')->execute([$this->now() - $olderThanSeconds]);
    }
}
