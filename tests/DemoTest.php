<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\Categories;
use Gallery\Database;
use Gallery\Demo;
use Gallery\Image\ImageProcessor;
use Gallery\Works;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DemoTest extends TestCase
{
    private Fixtures $fx;
    private PDO $db;
    private Works $works;
    private ImageProcessor $images;
    private Demo $demo;

    protected function setUp(): void
    {
        $this->fx = new Fixtures();
        $this->db = Database::connect(':memory:');
        Database::migrate($this->db);
        Database::seed($this->db);
        $this->works = new Works($this->db);
        $this->images = new ImageProcessor($this->fx->dir('media'), $this->fx->dir('originals'), [400]);
        $this->demo = new Demo($this->works, new Categories($this->db), $this->images, $this->fx->dir('scratch'));
    }

    protected function tearDown(): void
    {
        $this->fx->cleanup();
    }

    public function testInstallsTwelveVisibleLabelledSamples(): void
    {
        $this->assertSame(12, $this->demo->install());
        $all = $this->works->all();
        $this->assertCount(12, $all);
        $this->assertSame('Harbour, 6 a.m.', $all[0]['title'], 'Samples keep their intended order.');
        foreach ($all as $work) {
            $this->assertTrue($work['is_demo']);
            $this->assertTrue($work['visible']);
            $this->assertSame(Demo::CAPTION, $work['caption']);
            $this->assertStringStartsWith('Sample image: ', $work['alt']);
            $this->assertNotNull($work['category_id']);
        }
        $this->assertSame(5, count(array_filter($all, static fn (array $w): bool => $w['featured'])));
    }

    public function testRefusesWhenTheSiteAlreadyHasRealWork(): void
    {
        $this->works->create($this->images->store($this->fx->png(300, 200), 'image/png'), 'Real piece', null);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/already has real work/');
        $this->demo->install();
    }

    public function testRefusesToInstallTwice(): void
    {
        $this->demo->install();
        $this->expectException(RuntimeException::class);
        $this->demo->install(true);
    }

    public function testRemoveTakesOutSamplesAndTheirFilesButNeverRealWork(): void
    {
        $this->demo->install();
        $real = $this->works->create($this->images->store($this->fx->png(300, 200), 'image/png'), 'Real piece', null);

        $this->assertSame(12, $this->demo->remove());
        $left = $this->works->all();
        $this->assertCount(1, $left);
        $this->assertSame($real, $left[0]['id']);
        $this->assertCount(1, glob($this->fx->dir('originals') . '/*') ?: [], 'Only the real original remains.');
        $this->assertCount(1, glob($this->fx->dir('media') . '/*.webp') ?: []);
    }

    public function testMigrationTwoAddsTheSampleFlagToExistingSites(): void
    {
        $db = Database::connect(':memory:');
        (\Gallery\Migrations::all()[1])($db);
        $db->exec('PRAGMA user_version = 1');
        $db->exec("INSERT INTO works (file_key, original_ext, width, height, sizes, title) VALUES ('" . str_repeat('a', 32) . "', 'jpg', 10, 10, '[]', 'Old piece')");

        Database::migrate($db);
        $this->assertSame(0, (int) $db->query("SELECT is_demo FROM works WHERE title = 'Old piece'")->fetchColumn());
    }
}
