<?php

declare(strict_types=1);

/**
 * Escape a value for safe output in HTML text and attribute contexts.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/**
 * Human-readable size, for example "1.5 MB".
 */
function format_bytes(int|float $bytes): string
{
    $units = ['bytes', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return ($i === 0 ? (string) (int) $bytes : number_format($bytes, 1)) . ' ' . $units[$i];
}

/**
 * Turn a name into a URL slug: lower case, ASCII letters and digits, single hyphens.
 */
function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT', $text) : $text;
    $text = is_string($ascii) && $ascii !== '' ? strtolower($ascii) : $text;
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-');
}

/**
 * Split plain text into paragraphs on blank lines.
 *
 * @return list<string>
 */
function paragraphs(string $text): array
{
    $parts = preg_split('/\R\s*\R/', trim($text)) ?: [];
    return array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== ''));
}
