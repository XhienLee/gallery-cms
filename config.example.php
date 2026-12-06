<?php

/*
 * Copy this file to config.php and adjust it. config.php is not committed.
 * Every key is optional: anything left out falls back to the default in src/Config.php.
 */

return [
    // Public address of the site, without a trailing slash. Used for canonical URLs and share previews.
    'site_url' => 'https://example.com',

    // Private data: SQLite database and original uploads. Keep this outside the web root.
    'storage_path' => __DIR__ . '/storage',

    // Generated WebP sizes. This folder is public; PHP execution is disabled in it.
    'media_path' => __DIR__ . '/public/media',
    'media_url' => '/media',

    // Upload limits. PHP's upload_max_filesize and post_max_size must be at least this large.
    'upload_max_bytes' => 20 * 1024 * 1024,
    'upload_max_pixels' => 40_000_000,

    // Widths generated for every image (never upscaled) and WebP quality (0-100).
    'image_widths' => [400, 1000, 2000],
    'webp_quality' => 82,

    // Sign-in lockout: this many failures within the window locks the account for the window.
    'login_max_attempts' => 5,
    'login_window_seconds' => 900,

    // Contact form: messages allowed per IP address per hour.
    'contact_max_per_hour' => 5,

    // Sender address for contact form mail. Must be allowed to send from your server.
    'mail_from' => 'no-reply@example.com',

    // null = detect HTTPS automatically. Set true behind a TLS-terminating proxy.
    'cookie_secure' => null,
];
