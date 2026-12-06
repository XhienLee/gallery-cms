<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\Image\ImageProcessor;
use Gallery\Image\UploadException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageProcessorTest extends TestCase
{
    private Fixtures $fx;
    private ImageProcessor $processor;
    private string $media;
    private string $originals;

    protected function setUp(): void
    {
        $this->fx = new Fixtures();
        $this->media = $this->fx->dir('media');
        $this->originals = $this->fx->dir('originals');
        $this->processor = new ImageProcessor($this->media, $this->originals, [400, 1000, 2000], 80);
    }

    protected function tearDown(): void
    {
        $this->fx->cleanup();
    }

    public function testMakesThreeWebpSizesAndKeepsThePrivateOriginal(): void
    {
        $result = $this->processor->store($this->fx->png(2400, 1600), 'image/png');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $result['key']);
        $this->assertSame([400, 1000, 2000], $result['sizes']);
        $this->assertSame([2400, 1600], [$result['width'], $result['height']]);
        foreach ($result['sizes'] as $width) {
            $file = $this->processor->sizePath($result['key'], $width);
            $info = getimagesize($file);
            $this->assertNotFalse($info);
            $this->assertSame('image/webp', $info['mime']);
            $this->assertSame($width, $info[0]);
            $this->assertSame((int) round(1600 * $width / 2400), $info[1]);
        }
        $this->assertFileExists($this->originals . '/' . $result['key'] . '.png');
    }

    public function testNeverUpscalesSmallImages(): void
    {
        $result = $this->processor->store($this->fx->png(640, 480), 'image/png');
        $this->assertSame([400, 640], $result['sizes']);
        $this->assertFileDoesNotExist($this->processor->sizePath($result['key'], 1000));
    }

    public function testAppliesExifRotationBeforeStrippingMetadata(): void
    {
        // 300×200, red on the left. Orientation 6 means "rotate 90° clockwise to display".
        $source = $this->fx->jpeg(300, 200, 6);
        $this->assertSame(6, ImageProcessor::orientation($source, 'image/jpeg'));

        $result = $this->processor->store($source, 'image/jpeg');
        $this->assertSame([200, 300], [$result['width'], $result['height']]);

        $file = $this->processor->sizePath($result['key'], 200);
        $image = imagecreatefromwebp($file);
        $top = imagecolorsforindex($image, imagecolorat($image, 100, 40));
        $bottom = imagecolorsforindex($image, imagecolorat($image, 100, 260));
        $this->assertGreaterThan(150, $top['red'], 'The red half should now be on top.');
        $this->assertGreaterThan(150, $bottom['blue'], 'The blue half should now be at the bottom.');
    }

    public function testPublicFilesCarryNoExifOrGpsData(): void
    {
        $source = $this->fx->jpeg(300, 200, 1);
        $this->assertStringContainsString('Exif', (string) file_get_contents($source));

        $result = $this->processor->store($source, 'image/jpeg');
        $bytes = (string) file_get_contents($this->processor->sizePath($result['key'], 300));
        $this->assertStringNotContainsString('Exif', $bytes);
        $this->assertStringNotContainsString('EXIF', $bytes);
        $this->assertStringNotContainsString('XMP ', $bytes);
    }

    /**
     * @return iterable<string, array{int, array{int, int}}>
     */
    public static function orientations(): iterable
    {
        yield 'normal' => [1, [300, 200]];
        yield 'mirrored' => [2, [300, 200]];
        yield 'upside down' => [3, [300, 200]];
        yield 'flipped vertically' => [4, [300, 200]];
        yield 'transposed' => [5, [200, 300]];
        yield 'rotated clockwise' => [6, [200, 300]];
        yield 'transversed' => [7, [200, 300]];
        yield 'rotated counter-clockwise' => [8, [200, 300]];
    }

    /**
     * @param array{int, int} $expected
     */
    #[DataProvider('orientations')]
    public function testEveryExifOrientationProducesTheRightShape(int $orientation, array $expected): void
    {
        $result = $this->processor->store($this->fx->jpeg(300, 200, $orientation), 'image/jpeg');
        $this->assertSame($expected, [$result['width'], $result['height']]);
    }

    public function testKeepsTransparency(): void
    {
        $result = $this->processor->store($this->fx->png(500, 500, transparent: true), 'image/png');
        $image = imagecreatefromwebp($this->processor->sizePath($result['key'], 400));
        $pixel = imagecolorsforindex($image, imagecolorat($image, 10, 10));
        $this->assertSame(127, $pixel['alpha']);
    }

    public function testRegeneratesSizesFromTheOriginal(): void
    {
        $result = $this->processor->store($this->fx->png(1200, 800), 'image/png');
        unlink($this->processor->sizePath($result['key'], 400));

        $again = $this->processor->regenerate($result['key'], 'png', $result['sizes']);
        $this->assertSame($result['sizes'], $again['sizes']);
        $this->assertFileExists($this->processor->sizePath($result['key'], 400));
    }

    public function testDeleteRemovesEverySizeAndTheOriginal(): void
    {
        $result = $this->processor->store($this->fx->png(1200, 800), 'image/png');
        $this->processor->delete($result['key'], 'png', $result['sizes']);

        $this->assertSame([], glob($this->media . '/*') ?: []);
        $this->assertSame([], glob($this->originals . '/*') ?: []);
    }

    public function testRejectsKeysThatCouldEscapeTheMediaFolder(): void
    {
        $this->expectException(UploadException::class);
        $this->processor->delete('../../config', 'php', [400]);
    }

    public function testFilenamesAreRandomAndNeverReuseTheUploadName(): void
    {
        $a = $this->processor->store($this->fx->png(100, 100), 'image/png');
        $b = $this->processor->store($this->fx->png(100, 100), 'image/png');
        $this->assertNotSame($a['key'], $b['key']);
        foreach (glob($this->media . '/*') ?: [] as $file) {
            $this->assertMatchesRegularExpression('#/[a-f0-9]{32}-\d+\.webp$#', $file);
        }
    }
}
