<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\App;
use Gallery\Config;
use Gallery\Database;
use Gallery\Http\Request;
use Gallery\Settings;
use PHPUnit\Framework\TestCase;

final class AnalyticsTest extends TestCase
{
    private Fixtures $fx;
    private App $app;

    protected function setUp(): void
    {
        $this->fx = new Fixtures();
        $root = $this->fx->dir('site');
        $config = Config::defaults($root);
        $config['storage_path'] = $this->fx->dir('storage');
        $config['media_path'] = $this->fx->dir('media');
        $config['database_path'] = ':memory:';
        $config['originals_path'] = $config['storage_path'] . '/originals';
        $config['backups_path'] = $config['storage_path'] . '/backups';
        $config['root'] = $root;
        $config['site_url'] = 'https://example.com';
        $this->app = new App($config, Database::connect(':memory:'));
    }

    protected function tearDown(): void
    {
        // Visiting an admin page starts a session; close it before its folder is removed.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];
        $this->fx->cleanup();
    }

    private function get(string $path): \Gallery\Http\Response
    {
        return $this->app->handle(new Request('GET', $path, [], [], [], ['HTTP_HOST' => 'example.com']));
    }

    public function testOffByDefault(): void
    {
        $response = $this->get('/');
        $this->assertStringNotContainsString('data-domain', $response->body);
        $this->assertStringContainsString("script-src 'self';", $response->headers['Content-Security-Policy']);
    }

    public function testPlausibleAddsItsScriptAndOnlyItsHostToThePolicy(): void
    {
        $this->app->settings->save(['analytics_provider' => 'plausible', 'analytics_site' => 'example.com']);
        $response = $this->get('/gallery');
        $this->assertStringContainsString('<script defer data-domain="example.com" src="https://plausible.io/js/script.js"></script>', $response->body);
        $csp = $response->headers['Content-Security-Policy'];
        $this->assertStringContainsString("script-src 'self' https://plausible.io;", $csp);
        $this->assertStringContainsString("connect-src 'self' https://plausible.io;", $csp);
    }

    public function testSelfHostedUmamiUsesYourServer(): void
    {
        $this->app->settings->save([
            'analytics_provider' => 'umami',
            'analytics_site' => '4f2c1d3e-1a2b-4c5d-8e9f-0a1b2c3d4e5f',
            'analytics_host' => 'stats.example.com',
        ]);
        $response = $this->get('/');
        $this->assertStringContainsString('data-website-id="4f2c1d3e-1a2b-4c5d-8e9f-0a1b2c3d4e5f" src="https://stats.example.com/script.js"', $response->body);
        $this->assertStringContainsString('https://stats.example.com', $response->headers['Content-Security-Policy']);
    }

    public function testTheAdminNeverLoadsAnalytics(): void
    {
        $this->app->settings->save(['analytics_provider' => 'plausible', 'analytics_site' => 'example.com']);
        $response = $this->get('/admin/login');
        $this->assertStringNotContainsString('plausible', $response->body);
        $this->assertStringNotContainsString('plausible', $response->headers['Content-Security-Policy']);
    }

    public function testInvalidSettingsLoadNothing(): void
    {
        $this->app->settings->save(['analytics_provider' => 'umami', 'analytics_site' => 'not-a-uuid']);
        $this->assertNull($this->app->settings->analytics());
        $this->app->settings->save(['analytics_provider' => 'google', 'analytics_site' => 'G-XXXX']);
        $this->assertNull($this->app->settings->analytics());
    }

    public function testHostsAreReducedToABareServerName(): void
    {
        $this->assertSame('stats.example.com', Settings::normaliseHost(' https://Stats.Example.com/ '));
        $this->assertNull(Settings::normaliseHost('http://stats.example.com'));
        $this->assertNull(Settings::normaliseHost('stats.example.com/path'));
        $this->assertNull(Settings::normaliseHost("evil.com; script-src *"));
        $this->assertNull(Settings::normaliseHost('localhost'));
    }

    public function testSiteIdentifiersAreChecked(): void
    {
        $this->assertNull(Settings::analyticsSiteError('plausible', 'example.com'));
        $this->assertNotNull(Settings::analyticsSiteError('plausible', 'https://example.com'));
        $this->assertNull(Settings::analyticsSiteError('umami', '4F2C1D3E-1A2B-4C5D-8E9F-0A1B2C3D4E5F'));
        $this->assertNotNull(Settings::analyticsSiteError('umami', '"><script>'));
    }
}
