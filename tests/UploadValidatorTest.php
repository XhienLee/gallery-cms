<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\Image\UploadException;
use Gallery\Image\UploadValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UploadValidatorTest extends TestCase
{
    private Fixtures $fx;
    private UploadValidator $validator;

    protected function setUp(): void
    {
        $this->fx = new Fixtures();
        $this->validator = new UploadValidator(2 * 1024 * 1024, 4_000_000, requireHttpUpload: false);
    }

    protected function tearDown(): void
    {
        $this->fx->cleanup();
    }

    public function testAcceptsJpegPngAndWebp(): void
    {
        $this->assertSame('image/jpeg', $this->validator->validate(Fixtures::upload($this->fx->jpeg(120, 80)))['mime']);
        $this->assertSame('png', $this->validator->validate(Fixtures::upload($this->fx->png(50, 60)))['ext']);
        $webp = $this->validator->validate(Fixtures::upload($this->fx->webp(30, 40)));
        $this->assertSame(['image/webp', 'webp', 30, 40], [$webp['mime'], $webp['ext'], $webp['width'], $webp['height']]);
    }

    public function testRejectsAFileThatOnlyClaimsToBeAnImage(): void
    {
        $fake = $this->fx->write('invoice.jpg', "%PDF-1.4\n% definitely not a JPEG\n");
        $this->expectExceptionObject(new UploadException('Rejected: the file is not really an image.'));
        $this->validator->validate(Fixtures::upload($fake));
    }

    public function testRejectsPhpDisguisedAsAnImage(): void
    {
        $shell = $this->fx->write('shell.php.jpg', "<?php system(\$_GET['c']); ?>");
        $this->expectException(UploadException::class);
        $this->validator->validate(Fixtures::upload($shell));
    }

    public function testRejectsImageTypesThatAreNotAllowed(): void
    {
        $this->expectExceptionObject(new UploadException('Rejected: only JPEG, PNG or WebP images are allowed.'));
        $this->validator->validate(Fixtures::upload($this->fx->gif()));
    }

    public function testRejectsTruncatedImages(): void
    {
        $good = (string) file_get_contents($this->fx->jpeg(200, 200));
        $broken = $this->fx->write('broken.jpg', substr($good, 0, 40));
        $this->expectException(UploadException::class);
        $this->validator->validate(Fixtures::upload($broken));
    }

    public function testRejectsFilesOverTheSizeLimit(): void
    {
        $validator = new UploadValidator(1024, 4_000_000, requireHttpUpload: false);
        $this->expectExceptionObject(new UploadException('Rejected: over the 0 MB limit.'));
        $validator->validate(Fixtures::upload($this->fx->png(400, 400)));
    }

    public function testRejectsImagesOverThePixelLimit(): void
    {
        $validator = new UploadValidator(10 * 1024 * 1024, 1_000_000, requireHttpUpload: false);
        $this->expectException(UploadException::class);
        $this->expectExceptionMessageMatches('/over the 1 megapixel limit/');
        $validator->validate(Fixtures::upload($this->fx->png(1200, 1000)));
    }

    public function testRejectsEmptyFiles(): void
    {
        $this->expectExceptionObject(new UploadException('Rejected: the file is empty.'));
        $this->validator->validate(Fixtures::upload($this->fx->write('empty.jpg', '')));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function uploadErrors(): iterable
    {
        yield 'too large for php.ini' => [UPLOAD_ERR_INI_SIZE, 'Rejected: over the 2 MB limit.'];
        yield 'no file' => [UPLOAD_ERR_NO_FILE, 'No file was received.'];
        yield 'partial' => [UPLOAD_ERR_PARTIAL, 'The upload did not finish. Try again.'];
    }

    #[DataProvider('uploadErrors')]
    public function testReportsPhpUploadErrors(int $error, string $message): void
    {
        $this->expectExceptionObject(new UploadException($message));
        $this->validator->validate(Fixtures::upload($this->fx->png(10, 10), $error));
    }

    public function testRequiresARealHttpUploadByDefault(): void
    {
        $strict = new UploadValidator(2 * 1024 * 1024, 4_000_000);
        $this->expectException(UploadException::class);
        $strict->validate(Fixtures::upload($this->fx->png(10, 10)));
    }
}
