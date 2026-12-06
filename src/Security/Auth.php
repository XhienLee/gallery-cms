<?php

declare(strict_types=1);

namespace Gallery\Security;

use Gallery\ActivityLog;
use PDO;

/**
 * Owner sign-in with lockout, plus a server-side list of signed-in devices
 * so any session can be signed out from Settings.
 */
final class Auth
{
    public const MIN_PASSWORD_LENGTH = 8;
    private const IDLE_LIMIT = 30 * 86400;
    private const TOUCH_EVERY = 60;

    /** @var array<string, mixed> */
    private array $session;

    private static ?string $dummyHash = null;

    /**
     * @param array<string, mixed> $session Usually $_SESSION, passed by reference.
     */
    public function __construct(
        private readonly PDO $db,
        private readonly Throttle $throttle,
        private readonly ActivityLog $log,
        array &$session,
        private readonly int $maxAttempts = 5,
        private readonly int $windowSeconds = 900,
    ) {
        $this->session = &$session;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public function createUser(string $email, string $password): int
    {
        $this->db->prepare('INSERT INTO users (email, password_hash) VALUES (?, ?)')->execute([trim($email), self::hash($password)]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * @return array{ok: bool, locked: bool, remaining: int, retry_after: int}
     */
    public function attempt(string $email, string $password, string $ip, string $userAgent): array
    {
        $email = strtolower(trim($email));
        $emailBucket = 'login:email:' . hash('sha256', $email);
        $ipBucket = 'login:ip:' . $ip;
        $ipMax = $this->maxAttempts * 4;

        if ($this->throttle->tooMany($emailBucket, $this->maxAttempts, $this->windowSeconds)
            || $this->throttle->tooMany($ipBucket, $ipMax, $this->windowSeconds)) {
            $retry = max(
                $this->throttle->retryAfter($emailBucket, $this->maxAttempts, $this->windowSeconds),
                $this->throttle->retryAfter($ipBucket, $ipMax, $this->windowSeconds),
            );
            return ['ok' => false, 'locked' => true, 'remaining' => 0, 'retry_after' => $retry];
        }

        $stmt = $this->db->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Verify against a dummy hash when the email is unknown, so timing does not reveal it.
        $hash = is_array($user) ? (string) $user['password_hash'] : self::dummyHash();
        $valid = password_verify($password, $hash) && is_array($user);

        if (!$valid) {
            $this->throttle->hit($emailBucket);
            $this->throttle->hit($ipBucket);
            $failures = $this->throttle->count($emailBucket, $this->windowSeconds);
            $remaining = max(0, $this->maxAttempts - $failures);
            $this->log->add('signin', 'Failed sign-in', 'Attempt ' . $failures . ' of ' . $this->maxAttempts, $ip);
            if ($remaining === 0) {
                $minutes = (int) ceil($this->windowSeconds / 60);
                $this->log->add('signin', 'Locked', $this->maxAttempts . ' failed attempts · sign-in locked ' . $minutes . ' min', $ip);
                return ['ok' => false, 'locked' => true, 'remaining' => 0, 'retry_after' => $this->windowSeconds];
            }
            return ['ok' => false, 'locked' => false, 'remaining' => $remaining, 'retry_after' => 0];
        }

        $userId = (int) $user['id'];
        if (password_needs_rehash($hash, PASSWORD_ARGON2ID)) {
            $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([self::hash($password), $userId]);
        }
        $this->throttle->clear($emailBucket);
        $this->startSignedInSession($userId, $ip, $userAgent);
        $this->log->add('signin', 'Signed in', self::deviceLabel($userAgent), $ip);
        return ['ok' => true, 'locked' => false, 'remaining' => $this->maxAttempts, 'retry_after' => 0];
    }

    /**
     * The signed-in owner, or null. Signs the session out if its device was revoked or idle too long.
     *
     * @return array{id: int, email: string, device: string}|null
     */
    public function user(): ?array
    {
        $userId = $this->session['uid'] ?? null;
        $deviceId = $this->session['device'] ?? null;
        if (!is_int($userId) || !is_string($deviceId)) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT d.last_seen_at, u.email FROM devices d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND d.user_id = ?');
        $stmt->execute([$deviceId, $userId]);
        $row = $stmt->fetch();
        $now = time();
        if (!is_array($row) || $now - (int) $row['last_seen_at'] > self::IDLE_LIMIT) {
            $this->db->prepare('DELETE FROM devices WHERE id = ?')->execute([$deviceId]);
            $this->forgetSession();
            return null;
        }
        if ($now - (int) $row['last_seen_at'] > self::TOUCH_EVERY) {
            $this->db->prepare('UPDATE devices SET last_seen_at = ? WHERE id = ?')->execute([$now, $deviceId]);
        }
        return ['id' => $userId, 'email' => (string) $row['email'], 'device' => $deviceId];
    }

    public function logout(): void
    {
        $deviceId = $this->session['device'] ?? null;
        if (is_string($deviceId)) {
            $this->db->prepare('DELETE FROM devices WHERE id = ?')->execute([$deviceId]);
        }
        $this->forgetSession();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * @return list<array{id: string, label: string, phone: bool, ip: string, created_at: int, last_seen_at: int, current: bool}>
     */
    public function devices(int $userId, string $currentDevice): array
    {
        $stmt = $this->db->prepare('SELECT * FROM devices WHERE user_id = ? ORDER BY last_seen_at DESC');
        $stmt->execute([$userId]);
        $list = [];
        foreach ($stmt->fetchAll() as $row) {
            $list[] = [
                'id' => (string) $row['id'],
                'label' => self::deviceLabel((string) $row['user_agent']),
                'phone' => self::isPhone((string) $row['user_agent']),
                'ip' => (string) $row['ip'],
                'created_at' => (int) $row['created_at'],
                'last_seen_at' => (int) $row['last_seen_at'],
                'current' => hash_equals((string) $row['id'], $currentDevice),
            ];
        }
        usort($list, static fn (array $a, array $b): int => [$b['current'], $b['last_seen_at']] <=> [$a['current'], $a['last_seen_at']]);
        return $list;
    }

    /**
     * Sign out one device. Returns its label, or null when it does not exist.
     */
    public function revoke(int $userId, string $deviceId): ?string
    {
        $stmt = $this->db->prepare('SELECT user_agent FROM devices WHERE id = ? AND user_id = ?');
        $stmt->execute([$deviceId, $userId]);
        $ua = $stmt->fetchColumn();
        if ($ua === false) {
            return null;
        }
        $this->db->prepare('DELETE FROM devices WHERE id = ? AND user_id = ?')->execute([$deviceId, $userId]);
        return self::deviceLabel((string) $ua);
    }

    public function revokeOthers(int $userId, string $currentDevice): int
    {
        $stmt = $this->db->prepare('DELETE FROM devices WHERE user_id = ? AND id <> ?');
        $stmt->execute([$userId, $currentDevice]);
        return $stmt->rowCount();
    }

    /**
     * Re-check the owner's password before a sensitive action (backup, restore).
     * Failures count towards their own short lockout.
     */
    public function confirmPassword(int $userId, string $password, string $ip): bool
    {
        $bucket = 'confirm:' . $userId;
        if ($this->throttle->tooMany($bucket, $this->maxAttempts, $this->windowSeconds)) {
            return false;
        }
        $stmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();
        if (is_string($hash) && password_verify($password, $hash)) {
            $this->throttle->clear($bucket);
            return true;
        }
        $this->throttle->hit($bucket);
        $this->log->add('signin', 'Password check failed', 'Before backup or restore', $ip);
        return false;
    }

    /**
     * @return string|null An error message, or null on success.
     */
    public function changePassword(int $userId, string $current, string $new, string $repeat, string $currentDevice): ?string
    {
        $stmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();
        if (!is_string($hash) || !password_verify($current, $hash)) {
            return 'Your current password is not right.';
        }
        if (mb_strlen($new) < self::MIN_PASSWORD_LENGTH) {
            return 'Use at least ' . self::MIN_PASSWORD_LENGTH . ' characters for the new password.';
        }
        if (!hash_equals($new, $repeat)) {
            return 'The two new passwords do not match.';
        }
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([self::hash($new), $userId]);
        $this->revokeOthers($userId, $currentDevice);
        return null;
    }

    public static function deviceLabel(string $userAgent): string
    {
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Firefox/') || str_contains($userAgent, 'FxiOS') => 'Firefox',
            str_contains($userAgent, 'Chrome/') || str_contains($userAgent, 'CriOS') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS X') || str_contains($userAgent, 'Macintosh') => 'macOS',
            str_contains($userAgent, 'CrOS') => 'ChromeOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'unknown device',
        };
        return $browser . ' on ' . $os;
    }

    public static function isPhone(string $userAgent): bool
    {
        return str_contains($userAgent, 'iPhone') || (str_contains($userAgent, 'Android') && str_contains($userAgent, 'Mobile'));
    }

    private function startSignedInSession(int $userId, string $ip, string $userAgent): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $deviceId = bin2hex(random_bytes(24));
        $now = time();
        $this->db->prepare('INSERT INTO devices (id, user_id, user_agent, ip, created_at, last_seen_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$deviceId, $userId, mb_substr($userAgent, 0, 300), $ip, $now, $now]);
        $this->session['uid'] = $userId;
        $this->session['device'] = $deviceId;
    }

    private function forgetSession(): void
    {
        unset($this->session['uid'], $this->session['device']);
    }

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= password_hash(bin2hex(random_bytes(8)), PASSWORD_ARGON2ID);
    }
}
