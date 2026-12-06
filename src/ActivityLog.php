<?php

declare(strict_types=1);

namespace Gallery;

use PDO;

final class ActivityLog
{
    public const KINDS = ['signin' => 'Sign-in', 'content' => 'Content', 'settings' => 'Settings'];
    public const KEEP_DAYS = 90;

    public function __construct(private readonly PDO $db)
    {
    }

    public function add(string $kind, string $event, string $detail = '', string $ip = ''): void
    {
        $this->db->prepare('INSERT INTO activity_log (at, kind, event, detail, ip) VALUES (?, ?, ?, ?, ?)')
            ->execute([time(), $kind, $event, mb_substr($detail, 0, 500), $ip]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(?string $kind = null, int $limit = 200): array
    {
        if ($kind !== null && isset(self::KINDS[$kind])) {
            $stmt = $this->db->prepare('SELECT * FROM activity_log WHERE kind = ? ORDER BY at DESC, id DESC LIMIT ?');
            $stmt->bindValue(1, $kind);
            $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        } else {
            $stmt = $this->db->prepare('SELECT * FROM activity_log ORDER BY at DESC, id DESC LIMIT ?');
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function prune(): void
    {
        $this->db->prepare('DELETE FROM activity_log WHERE at < ?')->execute([time() - self::KEEP_DAYS * 86400]);
    }
}
