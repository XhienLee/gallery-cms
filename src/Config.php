<?php

declare(strict_types=1);

namespace Gallery;

final class Config
{
    /**
     * @return array<string, mixed>
     */
    public static function defaults(string $root): array
    {
        return [
            'site_url' => '',
            'storage_path' => $root . '/storage',
            'media_path' => $root . '/public/media',
            'media_url' => '/media',
            'upload_max_bytes' => 20 * 1024 * 1024,
            'upload_max_pixels' => 40_000_000,
            'image_widths' => [400, 1000, 2000],
            'webp_quality' => 82,
            'login_max_attempts' => 5,
            'login_window_seconds' => 900,
            'contact_max_per_hour' => 5,
            'mail_from' => 'no-reply@localhost',
            'cookie_secure' => null,
            'backup_max_unpacked_bytes' => 20 * 1024 * 1024 * 1024,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function load(string $root): array
    {
        $config = self::defaults($root);
        $file = $root . '/config.php';
        if (is_file($file)) {
            $local = require $file;
            if (is_array($local)) {
                $config = array_replace($config, $local);
            }
        }
        $config['root'] = $root;
        $config['database_path'] = rtrim((string) $config['storage_path'], '/') . '/database.sqlite';
        $config['originals_path'] = rtrim((string) $config['storage_path'], '/') . '/originals';
        $config['backups_path'] = rtrim((string) $config['storage_path'], '/') . '/backups';
        return $config;
    }
}
