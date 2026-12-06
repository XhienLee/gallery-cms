<?php

declare(strict_types=1);

namespace Gallery;

use PDO;

final class Settings
{
    public const DEFAULTS = [
        'site_name' => 'The Gallery',
        'owner_name' => '',
        'intro' => '',
        'search_description' => '',
        'about' => '',
        'contact_email' => '',
        'contact_mode' => 'form',
        'social_links' => '[]',
        'last_backup_at' => '',
        'icon' => '',
        'share_image' => '',
        'privacy' => '',
        'analytics_provider' => '',
        'analytics_site' => '',
        'analytics_host' => '',
    ];

    /** Cookieless analytics only: no consent banner is needed for these. */
    public const ANALYTICS = [
        'plausible' => ['name' => 'Plausible', 'host' => 'plausible.io', 'script' => '/js/script.js'],
        'umami' => ['name' => 'Umami', 'host' => 'cloud.umami.is', 'script' => '/script.js'],
    ];

    public const PLATFORMS = ['Instagram', 'Facebook', 'Behance', 'LinkedIn', 'Dribbble', 'X', 'GitHub', 'YouTube', 'Vimeo', 'WhatsApp', 'Website'];
    public const MAX_SOCIAL_LINKS = 8;

    /** @var array<string, string>|null */
    private ?array $cache = null;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        if ($this->cache === null) {
            $rows = $this->db->query('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
            $this->cache = array_replace(self::DEFAULTS, $rows);
        }
        return $this->cache;
    }

    public function get(string $key): string
    {
        return $this->all()[$key] ?? '';
    }

    /**
     * @param array<string, string> $values
     */
    public function save(array $values): void
    {
        $stmt = $this->db->prepare('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                $stmt->execute([$key, $value]);
            }
        }
        $this->cache = null;
    }

    /**
     * @return list<array{platform: string, url: string}>
     */
    public function socialLinks(): array
    {
        $decoded = json_decode($this->get('social_links'), true);
        return is_array($decoded) ? self::cleanSocialLinks($decoded) : [];
    }

    /**
     * Keep only well-formed https links on known platforms, in order, up to the limit.
     *
     * @param array<mixed> $rows
     * @return list<array{platform: string, url: string}>
     */
    public static function cleanSocialLinks(array $rows): array
    {
        $clean = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $platform = is_string($row['platform'] ?? null) ? $row['platform'] : '';
            $url = is_string($row['url'] ?? null) ? trim($row['url']) : '';
            if ($url === '' || !in_array($platform, self::PLATFORMS, true)) {
                continue;
            }
            if (!self::isHttpsUrl($url)) {
                continue;
            }
            $clean[] = ['platform' => $platform, 'url' => $url];
            if (count($clean) >= self::MAX_SOCIAL_LINKS) {
                break;
            }
        }
        return $clean;
    }

    /**
     * The analytics script to load, or null when analytics is off or misconfigured.
     *
     * @return array{provider: string, name: string, host: string, src: string, site: string}|null
     */
    public function analytics(): ?array
    {
        $provider = $this->get('analytics_provider');
        $site = $this->get('analytics_site');
        if (!isset(self::ANALYTICS[$provider]) || self::analyticsSiteError($provider, $site) !== null) {
            return null;
        }
        $host = self::normaliseHost($this->get('analytics_host')) ?? self::ANALYTICS[$provider]['host'];
        return [
            'provider' => $provider,
            'name' => self::ANALYTICS[$provider]['name'],
            'host' => $host,
            'src' => 'https://' . $host . self::ANALYTICS[$provider]['script'],
            'site' => $site,
        ];
    }

    /**
     * A bare hostname from "stats.example.com" or "https://stats.example.com/", or null if not valid.
     */
    public static function normaliseHost(string $value): ?string
    {
        $value = strtolower(trim($value));
        $value = (string) preg_replace('#^https://#', '', $value);
        $value = rtrim($value, '/');
        if ($value === '' || preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $value) !== 1) {
            return null;
        }
        return $value;
    }

    public static function analyticsSiteError(string $provider, string $site): ?string
    {
        if ($provider === 'plausible' && self::normaliseHost($site) !== $site) {
            return 'For Plausible, enter your site’s domain as it appears in Plausible, for example example.com.';
        }
        if ($provider === 'umami' && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $site) !== 1) {
            return 'For Umami, enter the website ID from Umami’s settings. It looks like 4f2c1d3e-1a2b-4c5d-8e9f-0a1b2c3d4e5f.';
        }
        return null;
    }

    public static function isHttpsUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}
