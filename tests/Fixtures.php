<?php

declare(strict_types=1);

namespace Gallery\Tests;

/**
 * Builds test images on the fly so the suite needs no binary fixtures.
 */
final class Fixtures
{
    private string $dir;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/gallery-tests-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
    }

    public function dir(string $sub = ''): string
    {
        $path = $this->dir . ($sub === '' ? '' : '/' . $sub);
        if (!is_dir($path)) {
            mkdir($path, 0700, true);
        }
        return $path;
    }

    /**
     * A JPEG whose left half is red and right half is blue.
     * With $orientation set, an EXIF block carrying that orientation and a GPS tag is inserted.
     */
    public function jpeg(int $width, int $height, ?int $orientation = null): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, imagecolorallocate($image, 220, 30, 30));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, imagecolorallocate($image, 30, 30, 220));
        ob_start();
        imagejpeg($image, null, 92);
        $jpeg = (string) ob_get_clean();

        if ($orientation !== null) {
            $ifd0 = pack('v', 2)
                . pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
                . pack('vvVV', 0x8825, 4, 1, 38)
                . pack('V', 0);
            $gps = pack('v', 1) . pack('vvVa4', 0x0001, 2, 2, "N\0\0\0") . pack('V', 0);
            $app1 = "Exif\0\0II*\0" . pack('V', 8) . $ifd0 . $gps;
            $jpeg = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
        }
        return $this->write('photo.jpg', $jpeg);
    }

    public function png(int $width, int $height, bool $transparent = false): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, $transparent ? imagecolorallocatealpha($image, 0, 0, 0, 127) : imagecolorallocate($image, 232, 176, 74));
        $path = $this->dir . '/' . bin2hex(random_bytes(4)) . '.png';
        imagepng($image, $path);
        return $path;
    }

    public function webp(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $path = $this->dir . '/' . bin2hex(random_bytes(4)) . '.webp';
        imagewebp($image, $path);
        return $path;
    }

    public function gif(): string
    {
        $image = imagecreate(10, 10);
        imagecolorallocate($image, 0, 0, 0);
        $path = $this->dir . '/' . bin2hex(random_bytes(4)) . '.gif';
        imagegif($image, $path);
        return $path;
    }

    public function write(string $name, string $bytes): string
    {
        $path = $this->dir . '/' . bin2hex(random_bytes(4)) . '-' . $name;
        file_put_contents($path, $bytes);
        return $path;
    }

    /**
     * @return array{name: string, tmp_name: string, error: int, size: int}
     */
    public static function upload(string $path, int $error = UPLOAD_ERR_OK): array
    {
        return ['name' => basename($path), 'tmp_name' => $path, 'error' => $error, 'size' => is_file($path) ? (int) filesize($path) : 0];
    }

    public function cleanup(): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->dir);
    }
}
