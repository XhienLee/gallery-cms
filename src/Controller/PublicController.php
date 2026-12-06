<?php

declare(strict_types=1);

namespace Gallery\Controller;

use Gallery\App;
use Gallery\Http\Request;
use Gallery\Http\Response;
use Gallery\Http\Router;

final class PublicController
{
    private const MAX_NAME = 100;
    private const MAX_MESSAGE = 5000;

    public function __construct(private readonly App $app)
    {
    }

    public function routes(Router $router): void
    {
        $router->add('GET', '/', $this->home(...));
        $router->add('GET', '/gallery', $this->gallery(...));
        $router->add('GET', '/about', $this->about(...));
        $router->add('POST', '/contact', $this->contact(...));
        $router->add('GET', '/sitemap.xml', $this->sitemap(...));
        $router->add('GET', '/robots.txt', $this->robots(...));
        $router->add('GET', '/privacy', $this->privacy(...));
        $router->add('GET', '/favicon.ico', $this->favicon(...));
    }

    public function home(Request $request): Response
    {
        $works = $this->app->works->forHome(5);
        $categories = array_values(array_filter($this->app->categories->all(), static fn (array $c): bool => (int) $c['visible_works'] > 0));
        $s = $this->app->settings;

        return $this->page('home', [
            'title' => $s->get('site_name'),
            'meta_description' => $s->get('search_description') ?: $s->get('intro'),
            'canonical' => '/',
            'og_work' => $works[0] ?? null,
            'hero' => $works[0] ?? null,
            'wall' => array_slice($works, 1, 4),
            'categories' => $categories,
            'jsonld' => [$this->graph($request, [[
                '@type' => 'WebSite',
                '@id' => $this->app->baseUrl($request) . '/#website',
                'name' => $s->get('site_name'),
                'url' => $this->app->baseUrl($request) . '/',
                'publisher' => ['@id' => $this->app->baseUrl($request) . '/#person'],
            ]])],
        ]);
    }

    public function gallery(Request $request): Response
    {
        $slug = $request->query('category');
        $category = null;
        if ($slug !== '') {
            $category = $this->app->categories->findBySlug($slug);
            if ($category === null) {
                return $this->app->notFound('Category not found', 'That category does not exist. It may have been renamed.');
            }
        }

        $all = $this->app->categories->all();
        $categories = array_values(array_filter($all, static fn (array $c): bool => (int) $c['visible_works'] > 0));
        $works = $this->app->works->visible($category === null ? null : (int) $category['id']);
        $total = array_sum(array_map(static fn (array $c): int => (int) $c['visible_works'], $all))
            + count(array_filter($this->app->works->visible(), static fn (array $w): bool => $w['category_id'] === null));
        $s = $this->app->settings;
        $name = $category === null ? 'Gallery' : (string) $category['name'];

        return $this->page('gallery', [
            'title' => $name . ' · ' . $s->get('site_name'),
            'meta_description' => $category === null
                ? ($s->get('search_description') ?: 'All work by ' . ($s->get('owner_name') ?: $s->get('site_name')) . '.')
                : $name . ' by ' . ($s->get('owner_name') ?: $s->get('site_name')) . '.',
            'canonical' => '/gallery' . ($category === null ? '' : '?category=' . rawurlencode((string) $category['slug'])),
            'og_work' => $works[0] ?? null,
            'works' => $works,
            'categories' => $categories,
            'current' => $category,
            'total' => $total,
            'jsonld' => [$this->graph($request, [$this->imageGallery($request, $name . ' · ' . $s->get('site_name'), '/gallery' . ($category === null ? '' : '?category=' . rawurlencode((string) $category['slug'])), $works)])],
        ]);
    }

    public function about(Request $request): Response
    {
        $s = $this->app->settings;
        $showForm = $s->get('contact_mode') === 'form' && $s->get('contact_email') !== '';
        $data = [
            'title' => 'About · ' . $s->get('site_name'),
            'meta_description' => mb_substr(implode(' ', paragraphs($s->get('about'))), 0, 160) ?: $s->get('search_description'),
            'canonical' => '/about',
            'og_work' => null,
            'social' => $s->socialLinks(),
            'show_form' => $showForm,
            'sent' => $request->query('sent') === '1',
            'errors' => [],
            'old' => ['name' => '', 'email' => '', 'message' => ''],
            'notice' => '',
            'jsonld' => [$this->graph($request, [[
                '@type' => 'ProfilePage',
                'url' => $this->app->baseUrl($request) . '/about',
                'mainEntity' => ['@id' => $this->app->baseUrl($request) . '/#person'],
            ]])],
        ];
        if ($showForm) {
            $data['csrf'] = $this->app->csrf()->field();
            $stash = $_SESSION['contact'] ?? null;
            unset($_SESSION['contact']);
            if (is_array($stash)) {
                $data['errors'] = $stash['errors'] ?? [];
                $data['old'] = array_replace($data['old'], $stash['old'] ?? []);
                $data['notice'] = (string) ($stash['notice'] ?? '');
            }
        }
        return $this->page('about', $data);
    }

    public function contact(Request $request): Response
    {
        // Contact rate-limit entries hold IP addresses: keep them no longer than a day.
        $this->app->throttle->prune(86400);
        $s = $this->app->settings;
        $to = $s->get('contact_email');
        if ($s->get('contact_mode') !== 'form' || $to === '') {
            return Response::redirect('/about');
        }

        // Bots fill the hidden field; pretend it worked and drop the message.
        if ($request->input('website') !== '') {
            return Response::redirect('/about?sent=1#contact');
        }

        $old = [
            'name' => trim($request->input('name')),
            'email' => trim($request->input('email')),
            'message' => trim($request->input('message')),
        ];
        $errors = [];
        if ($old['name'] === '' || mb_strlen($old['name']) > self::MAX_NAME) {
            $errors['name'] = 'Add your name so I know who is writing.';
        }
        if (filter_var($old['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'That email does not look complete. Check for the @ and the domain.';
        }
        if ($old['message'] === '' || mb_strlen($old['message']) > self::MAX_MESSAGE) {
            $errors['message'] = $old['message'] === '' ? 'Write a few words about what you have in mind.' : 'Keep the message under 5,000 characters.';
        }

        $bucket = 'contact:' . $request->ip();
        $max = (int) $this->app->config['contact_max_per_hour'];
        if ($errors === [] && $this->app->throttle->tooMany($bucket, $max, 3600)) {
            return $this->backToForm($old, [], 'You have sent several messages in the last hour. Please try again later or email directly.');
        }
        if ($errors !== []) {
            return $this->backToForm($old, $errors, '');
        }

        $this->app->throttle->hit($bucket);
        $name = str_replace(["\r", "\n"], ' ', $old['name']);
        $subject = '=?UTF-8?B?' . base64_encode('Message from ' . $name . ' via ' . $s->get('site_name')) . '?=';
        $body = 'From: ' . $name . ' <' . $old['email'] . ">\r\n\r\n" . str_replace(["\r\n", "\r"], "\n", $old['message']);
        $headers = implode("\r\n", [
            'From: ' . $this->app->config['mail_from'],
            'Reply-To: ' . $old['email'],
            'Content-Type: text/plain; charset=UTF-8',
            'MIME-Version: 1.0',
        ]);
        if (!@mail($to, $subject, $body, $headers)) {
            error_log('[gallery] contact mail could not be sent');
            return $this->backToForm($old, [], 'The message could not be sent right now. Please email directly instead.');
        }
        return Response::redirect('/about?sent=1#contact');
    }

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    private function backToForm(array $old, array $errors, string $notice): Response
    {
        $_SESSION['contact'] = ['old' => $old, 'errors' => $errors, 'notice' => $notice];
        return Response::redirect('/about#contact');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(string $template, array $data): Response
    {
        $data['social'] ??= $this->app->settings->socialLinks();
        return Response::html($this->app->view->page('layout', $template, $data));
    }

    // ---------------------------------------------------------------- search engines

    public function sitemap(Request $request): Response
    {
        $base = $this->app->baseUrl($request);
        $works = $this->app->works->visible();
        $lastmod = $works === [] ? date('Y-m-d') : substr((string) max(array_column($works, 'updated_at')), 0, 10);
        $x = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $urls = [['/', $lastmod, []], ['/gallery', $lastmod, $works]];
        foreach ($this->app->categories->all() as $category) {
            if ((int) $category['visible_works'] > 0) {
                $urls[] = ['/gallery?category=' . rawurlencode((string) $category['slug']), $lastmod, []];
            }
        }
        $urls[] = ['/about', $lastmod, []];
        if ($this->app->settings->get('privacy') !== '') {
            $urls[] = ['/privacy', $lastmod, []];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        foreach ($urls as [$path, $date, $images]) {
            $xml .= '  <url>' . "\n" . '    <loc>' . $x($base . $path) . '</loc>' . "\n" . '    <lastmod>' . $x($date) . '</lastmod>' . "\n";
            foreach (array_slice($images, 0, 1000) as $work) {
                if ($work['sizes'] !== []) {
                    $xml .= '    <image:image><image:loc>' . $x($base . $this->app->view->largest($work)) . '</image:loc></image:image>' . "\n";
                }
            }
            $xml .= '  </url>' . "\n";
        }
        $xml .= '</urlset>' . "\n";
        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function robots(Request $request): Response
    {
        $body = "User-agent: *\nDisallow: /admin\n\nSitemap: " . $this->app->baseUrl($request) . "/sitemap.xml\n";
        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function privacy(Request $request): Response
    {
        $text = $this->app->settings->get('privacy');
        if ($text === '') {
            return $this->app->notFound();
        }
        $blocks = [];
        foreach (paragraphs($text) as $paragraph) {
            // "# Heading" on its own line; any text below it in the same paragraph stays a paragraph.
            if (str_starts_with($paragraph, '# ')) {
                $lines = preg_split('/\R/', $paragraph, 2) ?: [$paragraph];
                $blocks[] = ['h', trim(substr($lines[0], 2))];
                if (isset($lines[1]) && trim($lines[1]) !== '') {
                    $blocks[] = ['p', trim($lines[1])];
                }
                continue;
            }
            $blocks[] = ['p', $paragraph];
        }
        return $this->page('privacy', [
            'title' => 'Privacy · ' . $this->app->settings->get('site_name'),
            'meta_description' => 'How ' . $this->app->settings->get('site_name') . ' handles personal information.',
            'canonical' => '/privacy',
            'og_work' => null,
            'blocks' => $blocks,
        ]);
    }

    public function favicon(Request $request): Response
    {
        $icon = $this->app->settings->get('icon');
        if ($icon === '') {
            return new Response('', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        return Response::redirect(\Gallery\Image\SiteAssets::iconUrl((string) $this->app->config['media_url'], $icon, 32), 301);
    }

    /**
     * A schema.org graph that always includes the site owner as a Person.
     *
     * @param list<array<string, mixed>> $nodes
     * @return array<string, mixed>
     */
    private function graph(Request $request, array $nodes): array
    {
        $s = $this->app->settings;
        $base = $this->app->baseUrl($request);
        $person = [
            '@type' => 'Person',
            '@id' => $base . '/#person',
            'name' => $s->get('owner_name') !== '' ? $s->get('owner_name') : $s->get('site_name'),
            'url' => $base . '/',
        ];
        if ($s->get('intro') !== '') {
            $person['description'] = $s->get('intro');
        }
        $profiles = array_column($s->socialLinks(), 'url');
        if ($profiles !== []) {
            $person['sameAs'] = $profiles;
        }
        return ['@context' => 'https://schema.org', '@graph' => array_merge($nodes, [$person])];
    }

    /**
     * @param list<array<string, mixed>> $works
     * @return array<string, mixed>
     */
    private function imageGallery(Request $request, string $name, string $path, array $works): array
    {
        $base = $this->app->baseUrl($request);
        $images = [];
        foreach (array_slice($works, 0, 100) as $work) {
            if ($work['sizes'] === []) {
                continue;
            }
            $image = [
                '@type' => 'ImageObject',
                'contentUrl' => $base . $this->app->view->largest($work),
                'name' => (string) $work['title'],
                'width' => (int) $work['width'],
                'height' => (int) $work['height'],
                'creator' => ['@id' => $base . '/#person'],
            ];
            if ((string) $work['caption'] !== '') {
                $image['caption'] = (string) $work['caption'];
            }
            if (trim((string) $work['alt']) !== '') {
                $image['description'] = (string) $work['alt'];
            }
            $images[] = $image;
        }
        return [
            '@type' => 'ImageGallery',
            'name' => $name,
            'url' => $base . $path,
            'author' => ['@id' => $base . '/#person'],
            'image' => $images,
        ];
    }
}
