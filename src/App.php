<?php

declare(strict_types=1);

namespace Gallery;

use Gallery\Backup\Backup;
use Gallery\Controller\AdminController;
use Gallery\Controller\PublicController;
use Gallery\Http\Request;
use Gallery\Http\Response;
use Gallery\Http\Router;
use Gallery\Image\ImageProcessor;
use Gallery\Image\SiteAssets;
use Gallery\Image\UploadException;
use Gallery\Image\UploadValidator;
use Gallery\Security\Auth;
use Gallery\Security\Csrf;
use Gallery\Security\Throttle;
use PDO;
use Throwable;

final class App
{
    public readonly PDO $db;
    public readonly Settings $settings;
    public readonly Works $works;
    public readonly Categories $categories;
    public readonly ActivityLog $log;
    public readonly Throttle $throttle;
    public readonly View $view;
    public readonly ImageProcessor $images;
    public readonly UploadValidator $validator;
    public readonly SiteAssets $siteAssets;

    private ?Csrf $csrf = null;
    private ?Auth $auth = null;
    private bool $secureCookies = false;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(public readonly array $config, ?PDO $db = null)
    {
        $this->db = $db ?? Database::connect((string) $config['database_path']);
        Database::migrate($this->db);
        Database::seed($this->db);

        $this->settings = new Settings($this->db);
        $this->works = new Works($this->db);
        $this->categories = new Categories($this->db);
        $this->log = new ActivityLog($this->db);
        $this->throttle = new Throttle($this->db);
        $this->view = new View(dirname(__DIR__) . '/templates', rtrim((string) $config['media_url'], '/'));
        $this->images = new ImageProcessor(
            (string) $config['media_path'],
            (string) $config['originals_path'],
            array_map('intval', (array) $config['image_widths']),
            (int) $config['webp_quality'],
        );
        $this->validator = new UploadValidator((int) $config['upload_max_bytes'], (int) $config['upload_max_pixels']);
        $this->siteAssets = new SiteAssets((string) $config['media_path'], (string) $config['originals_path']);
    }

    public static function create(string $root): self
    {
        return new self(Config::load($root));
    }

    public function handle(Request $request): Response
    {
        $this->secureCookies = is_bool($this->config['cookie_secure']) ? $this->config['cookie_secure'] : $request->isHttps();
        $this->view->share('settings', $this->settings);
        $this->view->share('path', $request->path);
        $this->view->share('site_url', $this->baseUrl($request));

        try {
            $response = $this->dispatch($request);
        } catch (Throwable $e) {
            error_log('[gallery] ' . $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $response = $this->error(500, 'Something went wrong', 'The page could not be shown. Try again in a moment.');
        }
        return $this->withSecurityHeaders($response, $request);
    }

    public function csrf(): Csrf
    {
        $this->startSession();
        return $this->csrf ??= new Csrf($_SESSION);
    }

    public function backup(): Backup
    {
        return new Backup(
            $this->db,
            rtrim((string) $this->config['storage_path'], '/'),
            (string) $this->config['originals_path'],
            (string) $this->config['media_path'],
            (string) $this->config['backups_path'],
            $this->images,
            (int) $this->config['backup_max_unpacked_bytes'],
            fn (bool $mediaIncluded): array => $mediaIncluded ? [] : $this->rebuildSiteAssets(),
        );
    }

    /**
     * Remake the site icon and share image files from their originals (after a restore).
     *
     * @return list<string> Notes for the owner about anything that could not be remade.
     */
    public function rebuildSiteAssets(): array
    {
        $fresh = new Settings($this->db);
        $notes = [];
        foreach (['icon' => 'site icon', 'share_image' => 'share image'] as $key => $label) {
            $ref = $fresh->get($key);
            if ($ref === '') {
                continue;
            }
            try {
                $this->siteAssets->render($key === 'icon' ? 'icon' : 'share', $ref);
            } catch (UploadException) {
                $notes[] = 'The ' . $label . ' could not be remade; upload it again in Settings.';
            }
        }
        return $notes;
    }

    public function demo(): Demo
    {
        return new Demo($this->works, $this->categories, $this->images, rtrim((string) $this->config['storage_path'], '/') . '/tmp-demo');
    }

    public function auth(): Auth
    {
        $this->startSession();
        return $this->auth ??= new Auth(
            $this->db,
            $this->throttle,
            $this->log,
            $_SESSION,
            (int) $this->config['login_max_attempts'],
            (int) $this->config['login_window_seconds'],
        );
    }

    public function flash(string $message, string $type = 'ok'): void
    {
        $this->startSession();
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    /**
     * @return list<array{type: string, message: string}>
     */
    public function takeFlash(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return [];
        }
        $messages = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return is_array($messages) ? array_values($messages) : [];
    }

    /**
     * The site's public address: site_url from config, else this request's host (validated).
     */
    public function baseUrl(Request $request): string
    {
        $configured = rtrim((string) $this->config['site_url'], '/');
        if ($configured !== '') {
            return $configured;
        }
        $host = (string) ($request->server['HTTP_HOST'] ?? 'localhost');
        if (preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $host) !== 1) {
            $host = 'localhost';
        }
        return ($request->isHttps() ? 'https://' : 'http://') . strtolower($host);
    }

    public function notFound(string $title = 'Page not found', string $message = 'There is nothing at this address. It may have moved or been removed.'): Response
    {
        $links = [['/gallery', 'Gallery']];
        foreach ($this->categories->all() as $category) {
            if ((int) $category['visible_works'] > 0) {
                $links[] = ['/gallery?category=' . rawurlencode((string) $category['slug']), (string) $category['name']];
            }
        }
        $links[] = ['/about', 'About'];
        if ($this->settings->get('contact_email') !== '') {
            $links[] = ['/about#contact', 'Contact'];
        }
        return Response::html($this->view->page('layout', 'error', [
            'title' => $title,
            'message' => $message,
            'meta_description' => '',
            'links' => $links,
        ]), 404);
    }

    public function error(int $status, string $title, string $message): Response
    {
        return Response::html($this->view->page('layout', 'error', [
            'title' => $title,
            'message' => $message,
            'meta_description' => '',
        ]), $status);
    }

    private function dispatch(Request $request): Response
    {
        $router = new Router();
        (new PublicController($this))->routes($router);
        (new AdminController($this))->routes($router);

        $notAllowed = false;
        $match = $router->match($request->method, $request->path, $notAllowed);
        if ($match === null) {
            return $notAllowed
                ? $this->error(405, 'Not allowed', 'That address does not accept this kind of request.')
                : $this->notFound();
        }

        if ($request->method === 'POST') {
            if ($request->bodyTooLarge()) {
                $message = 'Rejected: the upload is larger than the server accepts. Upload fewer or smaller files at once.';
                if ($request->path === '/admin/restore') {
                    $message = 'Rejected: that backup is larger than this server accepts as an upload. Restore it from the command line instead: php bin/restore.php your-backup.zip';
                }
                if ($request->wantsJson()) {
                    return Response::json(['ok' => false, 'message' => $message], 413);
                }
                $this->flash($message, 'error');
                $back = match (true) {
                    $request->path === '/admin/restore' => '/admin/settings#backup',
                    str_starts_with($request->path, '/admin') => '/admin/works',
                    default => '/',
                };
                return Response::redirect($back);
            }
            if (!$this->csrf()->check($request->csrfToken())) {
                if ($request->wantsJson()) {
                    return Response::json(['ok' => false, 'message' => 'Your session expired. Reload the page and try again.'], 419);
                }
                return $this->error(419, 'This form expired', 'For your security, forms only work for a while. Go back, reload the page and try again.');
            }
        }

        [$handler, $params] = $match;
        return $handler($request, ...$params);
    }

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) (30 * 86400));
        session_name($this->secureCookies ? '__Host-gallery' : 'gallery');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $this->secureCookies,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        $savePath = rtrim((string) $this->config['storage_path'], '/') . '/sessions';
        if (!is_dir($savePath)) {
            @mkdir($savePath, 0700, true);
        }
        if (is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }
        session_start();
    }

    private function withSecurityHeaders(Response $response, Request $request): Response
    {
        // The chosen analytics host is allowed on public pages only; the admin never loads it.
        $analytics = str_starts_with($request->path, '/admin') ? null : $this->settings->analytics();
        $analyticsSource = $analytics === null ? '' : ' https://' . $analytics['host'];
        $headers = $response->headers + [
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src 'self'" . $analyticsSource,
                "style-src 'self' https://fonts.googleapis.com",
                'font-src https://fonts.gstatic.com',
                "img-src 'self' data:",
                "connect-src 'self'" . $analyticsSource,
                "form-action 'self'",
                "frame-ancestors 'none'",
                "base-uri 'self'",
                "object-src 'none'",
            ]),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        if ($request->isHttps()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        if (str_starts_with($request->path, '/admin')) {
            $headers['Cache-Control'] = 'no-store';
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }
        return $response->withHeaders($headers);
    }
}
