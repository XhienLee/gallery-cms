<?php

declare(strict_types=1);

namespace Gallery\Http;

final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param array<string, mixed> $server
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $post,
        public readonly array $files,
        public readonly array $server,
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? rawurldecode($path) : '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }
        return new self(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), $path, $_GET, $_POST, $_FILES, $_SERVER);
    }

    public function input(string $key, string $default = ''): string
    {
        $value = $this->post[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    public function query(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    public function checked(string $key): bool
    {
        return isset($this->post[$key]) && $this->post[$key] !== '0';
    }

    public function ip(): string
    {
        // REMOTE_ADDR only: forwarded headers are trivially spoofed unless a trusted proxy is configured.
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return (string) ($this->server['HTTP_USER_AGENT'] ?? '');
    }

    public function wantsJson(): bool
    {
        return str_contains((string) ($this->server['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    public function csrfToken(): ?string
    {
        $header = $this->server['HTTP_X_CSRF_TOKEN'] ?? null;
        if (is_string($header) && $header !== '') {
            return $header;
        }
        $field = $this->post['_csrf'] ?? null;
        return is_string($field) ? $field : null;
    }

    public function isHttps(): bool
    {
        $https = $this->server['HTTPS'] ?? '';
        return ($https !== '' && $https !== 'off') || (int) ($this->server['SERVER_PORT'] ?? 0) === 443;
    }

    /**
     * True when the request body was larger than post_max_size, so PHP dropped $_POST and $_FILES.
     */
    public function bodyTooLarge(): bool
    {
        return $this->method === 'POST'
            && $this->post === []
            && $this->files === []
            && (int) ($this->server['CONTENT_LENGTH'] ?? 0) > 0;
    }

    /**
     * Normalise $_FILES[$key] into a list of single-file arrays, for both "file" and "files[]".
     *
     * @return list<array{name: string, tmp_name: string, error: int, size: int}>
     */
    public function uploadedFiles(string $key): array
    {
        $entry = $this->files[$key] ?? null;
        if (!is_array($entry) || !isset($entry['error'])) {
            return [];
        }
        if (!is_array($entry['error'])) {
            return [[
                'name' => (string) $entry['name'], 'tmp_name' => (string) $entry['tmp_name'],
                'error' => (int) $entry['error'], 'size' => (int) $entry['size'],
            ]];
        }
        $list = [];
        foreach (array_keys($entry['error']) as $i) {
            if ((int) $entry['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $list[] = [
                'name' => (string) $entry['name'][$i], 'tmp_name' => (string) $entry['tmp_name'][$i],
                'error' => (int) $entry['error'][$i], 'size' => (int) $entry['size'][$i],
            ];
        }
        return $list;
    }
}
