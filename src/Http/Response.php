<?php

declare(strict_types=1);

namespace Gallery\Http;

final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $body = '',
        public readonly int $status = 200,
        public readonly array $headers = [],
        public readonly ?string $file = null,
        public readonly bool $deleteFileAfter = false,
    ) {
    }

    /**
     * Stream a file to the browser as a download without loading it into memory.
     */
    public static function download(string $path, string $filename, bool $deleteAfter = true): self
    {
        $safeName = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
        return new self('', 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="' . $safeName . '"',
            'Content-Length' => (string) filesize($path),
        ], $path, $deleteAfter);
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        return new self($this->body, $this->status, $headers, $this->file, $this->deleteFileAfter);
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function json(array $data, int $status = 200): self
    {
        return new self(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $status, [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    public static function redirect(string $location, int $status = 303): self
    {
        // Only same-site paths, so no open redirects.
        if (!str_starts_with($location, '/') || str_starts_with($location, '//')) {
            $location = '/';
        }
        return new self('', $status, ['Location' => $location]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->file !== null) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            readfile($this->file);
            if ($this->deleteFileAfter) {
                @unlink($this->file);
            }
            return;
        }
        echo $this->body;
    }
}
