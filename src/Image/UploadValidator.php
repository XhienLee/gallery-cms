<?php

declare(strict_types=1);

namespace Gallery\Image;

use finfo;

/**
 * Checks that an upload is a real JPEG, PNG or WebP image within the size and pixel limits.
 * The file's content decides the type; the name and the browser's claimed type are ignored.
 */
final class UploadValidator
{
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private const IMAGETYPE_TO_MIME = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    public function __construct(
        private readonly int $maxBytes,
        private readonly int $maxPixels,
        private readonly bool $requireHttpUpload = true,
    ) {
    }

    /**
     * @param array{name?: string, tmp_name?: string, error?: int, size?: int} $file One entry of $_FILES.
     * @return array{mime: string, ext: string, width: int, height: int}
     */
    public function validate(array $file): array
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new UploadException('Rejected: over the ' . $this->maxMegabytes() . ' MB limit.');
        }
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new UploadException('No file was received.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new UploadException('The upload did not finish. Try again.');
        }

        $path = (string) ($file['tmp_name'] ?? '');
        if ($path === '' || !is_file($path) || ($this->requireHttpUpload && !is_uploaded_file($path))) {
            throw new UploadException('The upload did not finish. Try again.');
        }

        $bytes = (int) filesize($path);
        if ($bytes === 0) {
            throw new UploadException('Rejected: the file is empty.');
        }
        if ($bytes > $this->maxBytes) {
            throw new UploadException('Rejected: over the ' . $this->maxMegabytes() . ' MB limit.');
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!str_starts_with($mime, 'image/')) {
            throw new UploadException('Rejected: the file is not really an image.');
        }
        if (!isset(self::TYPES[$mime])) {
            throw new UploadException('Rejected: only JPEG, PNG or WebP images are allowed.');
        }

        $info = @getimagesize($path);
        if ($info === false || (self::IMAGETYPE_TO_MIME[$info[2]] ?? null) !== $mime) {
            throw new UploadException('Rejected: the image could not be read. It may be damaged.');
        }

        [$width, $height] = $info;
        if ($width < 1 || $height < 1) {
            throw new UploadException('Rejected: the image could not be read. It may be damaged.');
        }
        if ($width * $height > $this->maxPixels) {
            throw new UploadException(sprintf(
                'Rejected: %s × %s px is over the %d megapixel limit.',
                number_format($width),
                number_format($height),
                intdiv($this->maxPixels, 1_000_000),
            ));
        }

        return ['mime' => $mime, 'ext' => self::TYPES[$mime], 'width' => $width, 'height' => $height];
    }

    private function maxMegabytes(): int
    {
        return (int) round($this->maxBytes / 1024 / 1024);
    }
}
