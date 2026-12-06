<?php

declare(strict_types=1);

namespace Gallery\Image;

use GdImage;

/**
 * Turns a validated upload into public WebP sizes and a private original.
 *
 * Order matters: the EXIF orientation is applied to the pixels first, then the image is
 * re-encoded. GD writes no metadata, so the public files carry no EXIF, GPS or camera data.
 */
final class ImageProcessor
{
    /**
     * @param list<int> $widths
     */
    public function __construct(
        private readonly string $mediaDir,
        private readonly string $originalsDir,
        private readonly array $widths = [400, 1000, 2000],
        private readonly int $quality = 82,
    ) {
    }

    /**
     * @return array{key: string, ext: string, width: int, height: int, sizes: list<int>}
     */
    public function store(string $sourcePath, string $mime): array
    {
        $ext = UploadValidator::TYPES[$mime] ?? throw new UploadException('Rejected: only JPEG, PNG or WebP images are allowed.');
        $this->ensureDir($this->originalsDir, 0750);
        $this->ensureDir($this->mediaDir, 0755);

        $key = bin2hex(random_bytes(16));
        $original = $this->originalPath($key, $ext);
        if (!copy($sourcePath, $original)) {
            throw new UploadException('The image could not be saved. Check that the storage folder is writable.');
        }
        @chmod($original, 0640);

        try {
            $result = $this->render($original, $mime, $key);
        } catch (\Throwable $e) {
            @unlink($original);
            throw $e instanceof UploadException ? $e : new UploadException('Rejected: the image could not be processed.', 0, $e);
        }

        return ['key' => $key, 'ext' => $ext] + $result;
    }

    /**
     * Rebuild the public sizes from the private original.
     *
     * @param list<int> $oldSizes
     * @return array{width: int, height: int, sizes: list<int>}
     */
    public function regenerate(string $key, string $ext, array $oldSizes = []): array
    {
        $this->assertKey($key);
        $mime = array_search($ext, UploadValidator::TYPES, true);
        $original = $this->originalPath($key, $ext);
        if ($mime === false || !is_file($original)) {
            throw new UploadException('The original file is missing, so new sizes cannot be made.');
        }
        $this->deleteSizes($key, $oldSizes);
        return $this->render($original, $mime, $key);
    }

    /**
     * @param list<int> $sizes
     */
    public function delete(string $key, string $ext, array $sizes): void
    {
        $this->assertKey($key);
        $this->deleteSizes($key, $sizes);
        $original = $this->originalPath($key, $ext);
        if (is_file($original)) {
            unlink($original);
        }
    }

    public function sizePath(string $key, int $width): string
    {
        return rtrim($this->mediaDir, '/') . '/' . $key . '-' . $width . '.webp';
    }

    public function originalPath(string $key, string $ext): string
    {
        return rtrim($this->originalsDir, '/') . '/' . $key . '.' . $ext;
    }

    /**
     * EXIF orientation (1-8) of a JPEG; 1 when absent or unreadable.
     */
    public static function orientation(string $path, string $mime): int
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return 1;
        }
        $exif = @exif_read_data($path, 'IFD0');
        $value = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        return $value >= 1 && $value <= 8 ? $value : 1;
    }

    /**
     * @return array{width: int, height: int, sizes: list<int>}
     */
    private function render(string $path, string $mime, string $key): array
    {
        $previousLimit = ini_get('memory_limit');
        if ($previousLimit !== '-1') {
            @ini_set('memory_limit', '1024M');
        }

        $image = self::load($path, $mime);
        $image = self::applyOrientation($image, self::orientation($path, $mime));
        $width = imagesx($image);
        $height = imagesy($image);

        $targets = array_values(array_unique(array_map(static fn (int $w): int => min($w, $width), $this->widths)));
        sort($targets);

        $written = [];
        foreach ($targets as $target) {
            $resized = $target === $width ? $image : self::resize($image, $target, max(1, (int) round($height * $target / $width)));
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $file = $this->sizePath($key, $target);
            if (!imagewebp($resized, $file, $this->quality)) {
                throw new UploadException('The image could not be saved. Check that the media folder is writable.');
            }
            @chmod($file, 0644);
            $written[] = $target;
        }

        if (is_string($previousLimit) && $previousLimit !== '-1') {
            @ini_set('memory_limit', $previousLimit);
        }

        return ['width' => $width, 'height' => $height, 'sizes' => $written];
    }

    /**
     * imagecopyresampled works on every GD build; imagescale(IMG_BICUBIC) fails on some shared hosts.
     */
    private static function resize(GdImage $image, int $width, int $height): GdImage
    {
        $resized = imagecreatetruecolor($width, $height);
        if (!$resized instanceof GdImage) {
            throw new UploadException('Rejected: the image could not be resized.');
        }
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagefill($resized, 0, 0, (int) imagecolorallocatealpha($resized, 0, 0, 0, 127));
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        return $resized;
    }

    public static function load(string $path, string $mime): GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$image instanceof GdImage) {
            throw new UploadException('Rejected: the image could not be read. It may be damaged.');
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        return $image;
    }

    /**
     * Rotate and flip pixels so the image displays the way the camera intended.
     * imagerotate() turns counter-clockwise, so a clockwise quarter turn is 270.
     */
    public static function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        $rotate = static function (GdImage $img, int $degrees) use ($transparent): GdImage {
            $out = imagerotate($img, $degrees, $transparent);
            if (!$out instanceof GdImage) {
                throw new UploadException('Rejected: the image could not be rotated.');
            }
            imagealphablending($out, false);
            imagesavealpha($out, true);
            return $out;
        };

        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return $image;
            case 3:
                return $rotate($image, 180);
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                return $image;
            case 5:
                $image = $rotate($image, 270);
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return $image;
            case 6:
                return $rotate($image, 270);
            case 7:
                $image = $rotate($image, 90);
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return $image;
            case 8:
                return $rotate($image, 90);
            default:
                return $image;
        }
    }

    /**
     * @param list<int> $sizes
     */
    private function deleteSizes(string $key, array $sizes): void
    {
        foreach ($sizes as $width) {
            $file = $this->sizePath($key, (int) $width);
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function assertKey(string $key): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $key) !== 1) {
            throw new UploadException('Invalid image key.');
        }
    }

    private function ensureDir(string $dir, int $mode): void
    {
        if (!is_dir($dir) && !mkdir($dir, $mode, true) && !is_dir($dir)) {
            throw new UploadException('The folder ' . basename($dir) . ' could not be created.');
        }
    }
}
