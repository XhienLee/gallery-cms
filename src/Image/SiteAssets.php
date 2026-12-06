<?php

declare(strict_types=1);

namespace Gallery\Image;

use GdImage;

/**
 * The site icon (favicon and home-screen icons) and the default share image.
 *
 * Both are fitted inside their shape with padding, never cropped. The uploaded original is kept
 * with the other originals (<32 hex>.<ext>), so backups include it and the generated files can
 * always be remade.
 */
final class SiteAssets
{
    public const ICON_SIZES = [32, 180, 192, 512];
    public const SHARE_WIDTH = 1200;
    public const SHARE_HEIGHT = 630;
    private const SHARE_BACKGROUND = [236, 232, 223];
    private const SHARE_PADDING = 48;

    public function __construct(
        private readonly string $mediaDir,
        private readonly string $originalsDir,
    ) {
    }

    /**
     * @param 'icon'|'share' $kind
     * @return string The stored reference, "<key>.<ext>".
     */
    public function store(string $kind, string $sourcePath, string $mime): string
    {
        $ext = UploadValidator::TYPES[$mime] ?? throw new UploadException('Rejected: only JPEG, PNG or WebP images are allowed.');
        foreach ([$this->originalsDir, $this->mediaDir] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new UploadException('The image could not be saved. Check that the storage folder is writable.');
            }
        }
        $key = bin2hex(random_bytes(16));
        $original = $this->originalsDir . '/' . $key . '.' . $ext;
        if (!copy($sourcePath, $original)) {
            throw new UploadException('The image could not be saved. Check that the storage folder is writable.');
        }
        @chmod($original, 0640);
        $ref = $key . '.' . $ext;
        try {
            $this->render($kind, $ref);
        } catch (\Throwable $e) {
            @unlink($original);
            throw $e instanceof UploadException ? $e : new UploadException('Rejected: the image could not be processed.', 0, $e);
        }
        return $ref;
    }

    /**
     * (Re)build the public files for a stored icon or share image.
     *
     * @param 'icon'|'share' $kind
     */
    public function render(string $kind, string $ref): void
    {
        [$key, $ext] = self::parse($ref);
        $mime = (string) array_search($ext, UploadValidator::TYPES, true);
        $original = $this->originalsDir . '/' . $key . '.' . $ext;
        if (!is_file($original)) {
            throw new UploadException('The original of the ' . ($kind === 'icon' ? 'site icon' : 'share image') . ' is missing.');
        }
        $source = ImageProcessor::applyOrientation(ImageProcessor::load($original, $mime), ImageProcessor::orientation($original, $mime));

        if ($kind === 'icon') {
            foreach (self::ICON_SIZES as $size) {
                $canvas = $this->canvas($size, $size, null);
                $this->fit($source, $canvas, 0);
                if (!imagepng($canvas, $this->mediaDir . '/site-' . $key . '-' . $size . '.png', 9)) {
                    throw new UploadException('The site icon could not be saved.');
                }
            }
            return;
        }

        $canvas = $this->canvas(self::SHARE_WIDTH, self::SHARE_HEIGHT, self::SHARE_BACKGROUND);
        $this->fit($source, $canvas, self::SHARE_PADDING);
        if (!imagejpeg($canvas, $this->mediaDir . '/share-' . $key . '.jpg', 86)) {
            throw new UploadException('The share image could not be saved.');
        }
    }

    /**
     * Remove a stored icon or share image: its original and every generated file.
     */
    public function delete(string $ref): void
    {
        [$key, $ext] = self::parse($ref);
        @unlink($this->originalsDir . '/' . $key . '.' . $ext);
        foreach (self::ICON_SIZES as $size) {
            @unlink($this->mediaDir . '/site-' . $key . '-' . $size . '.png');
        }
        @unlink($this->mediaDir . '/share-' . $key . '.jpg');
    }

    public static function iconUrl(string $mediaUrl, string $ref, int $size): string
    {
        return rtrim($mediaUrl, '/') . '/site-' . self::parse($ref)[0] . '-' . $size . '.png';
    }

    public static function shareUrl(string $mediaUrl, string $ref): string
    {
        return rtrim($mediaUrl, '/') . '/share-' . self::parse($ref)[0] . '.jpg';
    }

    /**
     * @return array{0: string, 1: string} key and extension
     */
    public static function parse(string $ref): array
    {
        if (preg_match('/^([a-f0-9]{32})\.(jpg|png|webp)$/', $ref, $m) !== 1) {
            throw new UploadException('Invalid image reference.');
        }
        return [$m[1], $m[2]];
    }

    /**
     * @param array{0: int, 1: int, 2: int}|null $background null for transparent
     */
    private function canvas(int $width, int $height, ?array $background): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $fill = $background === null
            ? imagecolorallocatealpha($canvas, 0, 0, 0, 127)
            : imagecolorallocate($canvas, $background[0], $background[1], $background[2]);
        imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, $fill);
        imagealphablending($canvas, true);
        return $canvas;
    }

    /**
     * Scale the source to fit inside the canvas (minus padding), centred, never cropped.
     */
    private function fit(GdImage $source, GdImage $canvas, int $padding): void
    {
        $cw = imagesx($canvas) - 2 * $padding;
        $ch = imagesy($canvas) - 2 * $padding;
        $sw = imagesx($source);
        $sh = imagesy($source);
        $scale = min($cw / $sw, $ch / $sh);
        $w = max(1, (int) round($sw * $scale));
        $h = max(1, (int) round($sh * $scale));
        imagecopyresampled($canvas, $source, (int) floor((imagesx($canvas) - $w) / 2), (int) floor((imagesy($canvas) - $h) / 2), 0, 0, $w, $h, $sw, $sh);
    }
}
