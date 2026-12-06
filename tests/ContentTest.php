<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\Categories;
use Gallery\Controller\AdminController;
use Gallery\Database;
use Gallery\View;
use Gallery\Works;
use PDO;
use PHPUnit\Framework\TestCase;

final class ContentTest extends TestCase
{
    private PDO $db;
    private Works $works;
    private Categories $categories;

    protected function setUp(): void
    {
        $this->db = Database::connect(':memory:');
        Database::migrate($this->db);
        Database::seed($this->db);
        $this->works = new Works($this->db);
        $this->categories = new Categories($this->db);
    }

    private function add(string $title): int
    {
        return $this->works->create(['key' => bin2hex(random_bytes(16)), 'ext' => 'jpg', 'width' => 300, 'height' => 200, 'sizes' => [300]], $title, null);
    }

    public function testNewWorksAreHiddenAndGoToTheTop(): void
    {
        $a = $this->add('First');
        $b = $this->add('Second');
        $this->assertSame([$b, $a], array_column($this->works->all(), 'id'));
        $this->assertFalse($this->works->find($a)['visible']);
        $this->assertSame([], $this->works->visible());
    }

    public function testAltTextIsOptionalAndFallsBackToTheTitle(): void
    {
        $id = $this->add('Harbour');
        $this->assertNull($this->works->setVisible($id, true));
        $this->assertCount(1, $this->works->visible());
        $this->assertSame('Harbour', View::alt($this->works->find($id)));

        $data = ['title' => 'Harbour', 'caption' => '', 'alt' => 'Calm harbour at dawn', 'category_id' => null, 'featured' => false, 'visible' => true];
        $this->assertNull($this->works->update($id, $data));
        $this->assertSame('Calm harbour at dawn', View::alt($this->works->find($id)));

        $data['title'] = '';
        $this->assertNotNull($this->works->update($id, $data), 'A title is still required.');
    }

    public function testReorderingAndMovingKeepEveryWork(): void
    {
        $a = $this->add('A');
        $b = $this->add('B');
        $c = $this->add('C');
        $this->works->reorder([$a, $c, 9999]);
        $this->assertSame([$a, $c, $b], array_column($this->works->all(), 'id'));

        $this->assertTrue($this->works->move($b, -1));
        $this->assertSame([$a, $b, $c], array_column($this->works->all(), 'id'));
        $this->assertFalse($this->works->move($a, -1));
    }

    public function testCategoriesNeedUniqueNamesAndCannotBeDeletedWhileInUse(): void
    {
        $this->assertSame(['Design', 'Art', 'Photography'], array_column($this->categories->all(), 'name'));
        $this->assertNotNull($this->categories->add('design'));
        $this->assertNotNull($this->categories->add('   '));
        $this->assertNull($this->categories->add('Illustration', 'grey'));

        $photography = $this->categories->findBySlug('photography');
        $id = $this->add('Harbour');
        $this->works->update($id, ['title' => 'Harbour', 'caption' => '', 'alt' => 'x', 'category_id' => (int) $photography['id'], 'featured' => false, 'visible' => true]);
        $this->assertNotNull($this->categories->delete((int) $photography['id']));
        $this->assertNull($this->categories->delete((int) $this->categories->findBySlug('illustration')['id']));
    }

    public function testHelpers(): void
    {
        $this->assertSame('photography-2026', slugify(' Photography 2026! '));
        $this->assertSame(['One.', "Two\nlines."], paragraphs("One.\n\nTwo\nlines.\n\n\n"));
        $this->assertSame('IMG 4821', AdminController::titleFromFilename('IMG_4821.jpg'));
        $this->assertSame('Untitled', AdminController::titleFromFilename('.jpg'));
        $this->assertSame('3 : 2', View::ratio(['width' => 3000, 'height' => 2000]));
        $this->assertSame('16 : 9', View::ratio(['width' => 1920, 'height' => 1080]));
        $this->assertSame('512 bytes', format_bytes(512));
        $this->assertSame('1.5 MB', format_bytes(1572864));
        $this->assertSame('2.0 GB', format_bytes(2147483648.0));
    }

    public function testSrcsetListsEveryGeneratedSize(): void
    {
        $view = new View(__DIR__, '/media');
        $work = ['file_key' => 'abc', 'sizes' => [400, 1000, 2000]];
        $this->assertSame('/media/abc-400.webp 400w, /media/abc-1000.webp 1000w, /media/abc-2000.webp 2000w', $view->srcset($work));
        $this->assertSame('/media/abc-1000.webp', $view->src($work, 1200));
        $this->assertSame('/media/abc-2000.webp', $view->largest($work));
    }
}
