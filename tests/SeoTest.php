<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\App;
use Gallery\Config;
use Gallery\Database;
use Gallery\Http\Request;
use Gallery\Http\Response;
use PHPUnit\Framework\TestCase;

final class SeoTest extends TestCase
{
    private Fixtures $fx;
    private App $app;

    protected function setUp(): void
    {
        $this->fx = new Fixtures();
        $root = $this->fx->dir('site');
        $config = Config::defaults($root) + [];
        $config['storage_path'] = $this->fx->dir('storage');
        $config['media_path'] = $this->fx->dir('media');
        $config['database_path'] = ':memory:';
        $config['originals_path'] = $config['storage_path'] . '/originals';
        $config['backups_path'] = $config['storage_path'] . '/backups';
        $config['root'] = $root;
        $config['site_url'] = 'https://example.com';
        $this->app = new App($config, Database::connect(':memory:'));

        $photography = $this->app->categories->findBySlug('photography');
        $image = $this->app->images->store($this->fx->png(1200, 800), 'image/png');
        $id = $this->app->works->create($image, 'Harbour', null);
        $this->app->works->update($id, [
            'title' => 'Harbour </script><script>alert(1)</script>',
            'caption' => 'Dawn',
            'alt' => 'Calm harbour',
            'category_id' => (int) $photography['id'],
            'featured' => true,
            'visible' => true,
        ]);
        $hidden = $this->app->images->store($this->fx->png(300, 300), 'image/png');
        $this->app->works->create($hidden, 'Hidden draft', null);
    }

    protected function tearDown(): void
    {
        $this->fx->cleanup();
    }

    private function get(string $path, array $server = []): Response
    {
        $query = [];
        parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
        return $this->app->handle(new Request('GET', (string) parse_url($path, PHP_URL_PATH), $query, [], [], $server + ['HTTP_HOST' => 'example.com']));
    }

    public function testRobotsBlocksAdminAndPointsToTheSitemap(): void
    {
        $response = $this->get('/robots.txt');
        $this->assertSame(200, $response->status);
        $this->assertStringContainsString("Disallow: /admin\n", $response->body);
        $this->assertStringContainsString('Sitemap: https://example.com/sitemap.xml', $response->body);
    }

    public function testSitemapListsPublicPagesAndImagesOnly(): void
    {
        $response = $this->get('/sitemap.xml');
        $xml = simplexml_load_string($response->body);
        $this->assertNotFalse($xml);
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->registerXPathNamespace('i', 'http://www.google.com/schemas/sitemap-image/1.1');
        $locs = array_map('strval', $xml->xpath('//s:loc'));

        $this->assertContains('https://example.com/gallery?category=photography', $locs);
        $this->assertNotContains('https://example.com/gallery?category=design', $locs, 'Empty categories are left out.');
        $this->assertSame([], array_filter($locs, static fn (string $l): bool => str_contains($l, '/admin')));
        $this->assertCount(1, $xml->xpath('//i:loc'), 'Hidden pieces are not listed.');
    }

    public function testStructuredDataDescribesTheGalleryAndCannotBreakOutOfItsScriptTag(): void
    {
        $html = $this->get('/gallery')->body;
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m));
        $this->assertStringNotContainsString('<script>alert', $m[1]);
        $data = json_decode($m[1], true);
        $types = array_column($data['@graph'], '@type');
        $this->assertSame(['ImageGallery', 'Person'], $types);
        $image = $data['@graph'][0]['image'][0];
        $this->assertSame('ImageObject', $image['@type']);
        $this->assertStringStartsWith('https://example.com/media/', $image['contentUrl']);
        $this->assertSame('Calm harbour', $image['description']);
    }

    public function testNotFoundPageLinksToTheGalleryCategoriesAndAbout(): void
    {
        $response = $this->get('/no-such-page');
        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('href="/gallery?category=photography"', $response->body);
        $this->assertStringContainsString('href="/about"', $response->body);
    }

    public function testEveryPublicPageCarriesTheDeveloperCredit(): void
    {
        $body = $this->get('/')->body;
        $this->assertMatchesRegularExpression('/^<!doctype html>\n<!-- Built by Ninth Life Labs/', $body);
        $this->assertStringContainsString('class="dev-credit"', $body);
    }

    public function testBaseUrlIgnoresForgedHostHeaders(): void
    {
        $config = $this->app->config;
        $config['site_url'] = '';
        $app = new App($config, Database::connect(':memory:'));
        $forged = new Request('GET', '/robots.txt', [], [], [], ['HTTP_HOST' => 'evil.example/"><script>']);
        $this->assertSame('http://localhost', $app->baseUrl($forged));
        $normal = new Request('GET', '/robots.txt', [], [], [], ['HTTP_HOST' => 'Gallery.Example.com:8080']);
        $this->assertSame('http://gallery.example.com:8080', $app->baseUrl($normal));
    }
}
