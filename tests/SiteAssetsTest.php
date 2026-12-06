<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\App;
use Gallery\Config;
use Gallery\Database;
use Gallery\Http\Request;
use Gallery\Image\SiteAssets;
use Gallery\Security\Auth;
use PHPUnit\Framework\TestCase;

final class SiteAssetsTest extends TestCase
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
        $config['database_path'] = $config['storage_path'] . '/database.sqlite';
        $config['originals_path'] = $config['storage_path'] . '/originals';
        $config['backups_path'] = $config['storage_path'] . '/backups';
        $config['root'] = $root;
        $config['site_url'] = 'https://example.com';
        $this->app = new App($config);
    }

    protected function tearDown(): void
    {
        $this->fx->cleanup();
    }

    public function testIconIsFittedNeverCroppedAndMadeInEverySize(): void
    {
        // A wide 400×100 image: it must be letterboxed into the square, not cropped.
        $ref = $this->app->siteAssets->store('icon', $this->fx->png(400, 100), 'image/png');
        foreach (SiteAssets::ICON_SIZES as $size) {
            $file = $this->app->config['media_path'] . '/site-' . SiteAssets::parse($ref)[0] . '-' . $size . '.png';
            $this->assertFileExists($file);
            $this->assertSame([$size, $size], array_slice((array) getimagesize($file), 0, 2));
        }
        $icon = imagecreatefrompng($this->app->config['media_path'] . '/site-' . SiteAssets::parse($ref)[0] . '-512.png');
        $corner = imagecolorsforindex($icon, imagecolorat($icon, 5, 5));
        $centre = imagecolorsforindex($icon, imagecolorat($icon, 256, 256));
        $this->assertSame(127, $corner['alpha'], 'Padding is transparent.');
        $this->assertSame(0, $centre['alpha'], 'The image itself sits in the middle.');
        $this->assertFileExists($this->app->config['originals_path'] . '/' . $ref, 'The original is kept, so backups include it.');
    }

    public function testShareImageIs1200By630OnTheWallColour(): void
    {
        $ref = $this->app->siteAssets->store('share', $this->fx->png(500, 900), 'image/png');
        $file = $this->app->config['media_path'] . '/share-' . SiteAssets::parse($ref)[0] . '.jpg';
        $this->assertSame([1200, 630], array_slice((array) getimagesize($file), 0, 2));
        $image = imagecreatefromjpeg($file);
        $edge = imagecolorsforindex($image, imagecolorat($image, 10, 315));
        $this->assertEqualsWithDelta(236, $edge['red'], 3);
    }

    public function testDeleteRemovesTheOriginalAndEveryGeneratedFile(): void
    {
        $ref = $this->app->siteAssets->store('icon', $this->fx->png(600, 600), 'image/png');
        $this->app->siteAssets->delete($ref);
        $this->assertSame([], glob($this->app->config['media_path'] . '/site-*') ?: []);
        $this->assertFileDoesNotExist($this->app->config['originals_path'] . '/' . $ref);
    }

    public function testRestoringWithoutImageSizesRemakesTheSiteIcon(): void
    {
        $session = [];
        (new Auth($this->app->db, $this->app->throttle, $this->app->log, $session))->createUser('owner@example.com', 'a long enough password');
        $ref = $this->app->siteAssets->store('icon', $this->fx->png(600, 600), 'image/png');
        $this->app->settings->save(['icon' => $ref]);

        $zip = $this->app->backup()->create(false);
        foreach (glob($this->app->config['media_path'] . '/site-*') ?: [] as $file) {
            unlink($file);
        }
        $result = $this->app->backup()->restore($zip);
        $this->assertSame([], $result['notes']);
        $this->assertCount(count(SiteAssets::ICON_SIZES), glob($this->app->config['media_path'] . '/site-*') ?: []);
    }

    public function testIconAndPrivacyAppearOnPublicPagesOnlyWhenSet(): void
    {
        $get = fn (string $path) => $this->app->handle(new Request('GET', $path, [], [], [], ['HTTP_HOST' => 'example.com']));

        $this->assertSame(404, $get('/privacy')->status);
        $this->assertSame(404, $get('/favicon.ico')->status);
        $this->assertStringNotContainsString('rel="icon"', $get('/')->body);

        $ref = $this->app->siteAssets->store('icon', $this->fx->png(600, 600), 'image/png');
        $this->app->settings->save(['icon' => $ref, 'privacy' => "# Who runs this site\nMe.\n\nNo tracking <script>."]);

        $home = $get('/')->body;
        $this->assertStringContainsString('rel="apple-touch-icon"', $home);
        $this->assertStringContainsString('href="/privacy"', $home);
        $this->assertSame(301, $get('/favicon.ico')->status);

        $privacy = $get('/privacy');
        $this->assertSame(200, $privacy->status);
        $this->assertStringContainsString('<h2>Who runs this site</h2>', $privacy->body);
        $this->assertStringContainsString('No tracking &lt;script&gt;.', $privacy->body);
        $this->assertStringContainsString('<loc>https://example.com/privacy</loc>', $get('/sitemap.xml')->body);
    }
}
