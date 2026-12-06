<?php

declare(strict_types=1);

namespace Gallery;

/**
 * Plain PHP templates. Every value is printed through e(); templates never echo raw input.
 */
final class View
{
    /**
     * @param array<string, mixed> $shared Variables available to every template.
     */
    public function __construct(
        private readonly string $directory,
        private readonly string $mediaUrl,
        private array $shared = [],
    ) {
    }

    public function mediaUrl(): string
    {
        return $this->mediaUrl;
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $file = $this->directory . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Missing template ' . $template);
        }
        $view = $this;
        extract($this->shared + $data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /**
     * Render a page template inside a layout.
     *
     * @param array<string, mixed> $data
     */
    public function page(string $layout, string $template, array $data = []): string
    {
        return $this->render($layout, $data + ['content' => $this->render($template, $data)]);
    }

    /**
     * @param array<string, mixed> $work
     */
    public function src(array $work, int $preferred = 1000): string
    {
        $sizes = $work['sizes'];
        if ($sizes === []) {
            return '';
        }
        $best = $sizes[0];
        foreach ($sizes as $w) {
            if ($w <= $preferred) {
                $best = $w;
            }
        }
        return $this->mediaUrl . '/' . $work['file_key'] . '-' . $best . '.webp';
    }

    /**
     * @param array<string, mixed> $work
     */
    public function srcset(array $work): string
    {
        return implode(', ', array_map(
            fn (int $w): string => $this->mediaUrl . '/' . $work['file_key'] . '-' . $w . '.webp ' . $w . 'w',
            $work['sizes'],
        ));
    }

    /**
     * Largest available size, for the lightbox and the no-JavaScript link.
     *
     * @param array<string, mixed> $work
     */
    public function largest(array $work): string
    {
        return $work['sizes'] === [] ? '' : $this->mediaUrl . '/' . $work['file_key'] . '-' . max($work['sizes']) . '.webp';
    }

    /**
     * Alt text for a public image: the owner's description, or the title when there is none.
     *
     * @param array<string, mixed> $work
     */
    public static function alt(array $work): string
    {
        $alt = trim((string) ($work['alt'] ?? ''));
        return $alt !== '' ? $alt : trim((string) ($work['title'] ?? ''));
    }

    /**
     * Aspect ratio as "3 : 2" style text.
     *
     * @param array<string, mixed> $work
     */
    public static function ratio(array $work): string
    {
        $w = (int) $work['width'];
        $h = (int) $work['height'];
        if ($w < 1 || $h < 1) {
            return '';
        }
        $gcd = static function (int $a, int $b) use (&$gcd): int {
            return $b === 0 ? $a : $gcd($b, $a % $b);
        };
        $d = $gcd($w, $h);
        $rw = intdiv($w, $d);
        $rh = intdiv($h, $d);
        if ($rw > 32 || $rh > 32) {
            return number_format($w / $h, 2) . ' : 1';
        }
        return $rw . ' : ' . $rh;
    }

    public static function icon(string $name, int $size = 18): string
    {
        $paths = [
            'arrow-left' => '<path d="M19 12H5"/><path d="M11 6l-6 6 6 6"/>',
            'external' => '<path d="M7 17L17 7"/><path d="M8 7h9v9"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
            'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/>',
            'linkedin' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 10.5V17"/><path d="M8 7.2v.01"/><path d="M12 17v-6.5"/><path d="M12 13.5a2.8 2.8 0 0 1 5.6 0V17"/>',
            'behance' => '<path d="M3 6v12"/><path d="M3 6h4.2a3 3 0 0 1 0 6H3"/><path d="M3 12h5a3 3 0 0 1 0 6H3"/><path d="M14.5 8h5.5"/><path d="M14 14.6h7a3.5 3.5 0 1 0-1.1 2.6"/>',
            'facebook' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M15.5 8H14a2 2 0 0 0-2 2v11"/><path d="M9 13h6"/>',
            'whatsapp' => '<path d="M4 20l1.3-3.9A8 8 0 1 1 8 18.8z"/><path d="M9.5 9c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 1c-1-.5-2-1.5-2.5-2.5l1-1-1-2z"/>',
            'github' => '<path d="M9 19c-4 1.3-4-2-6-2.5"/><path d="M15 21v-3.5c0-1 .1-1.4-.5-2 2.8-.3 5.5-1.4 5.5-6a4.6 4.6 0 0 0-1.3-3.2 4.2 4.2 0 0 0-.1-3.2s-1.1-.3-3.5 1.3a12 12 0 0 0-6.2 0C6.5 2.8 5.4 3.1 5.4 3.1a4.2 4.2 0 0 0-.1 3.2A4.6 4.6 0 0 0 4 9.5c0 4.6 2.7 5.7 5.5 6-.6.6-.6 1.2-.5 2V21"/>',
            'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
            'x-logo' => '<path d="M4 4h4.6L20 20h-4.6z"/><path d="M19.5 4l-6.6 7.4"/><path d="M4.5 20l6.6-7.4"/>',
            'youtube' => '<rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path d="M10 9.5v5l4.5-2.5z"/>',
            'dribbble' => '<circle cx="12" cy="12" r="9"/><path d="M8.6 3.7c3.4 4 5.6 9.3 6.4 16.6"/><path d="M3.1 10.4c5.8.4 11.5-1 15.3-4.6"/><path d="M5.6 18.4c3.4-4.3 8.8-6 15.3-4.4"/>',
            'vimeo' => '<path d="M3 8.5l1.2 1.4c1.4-1 2.2-1.4 2.6-.4.7 2 1.6 6.2 2.6 8.2.8 1.6 2 1.9 3.3 1 2.5-1.8 6.2-6.6 7.6-10.4 1-2.7-.3-4.6-3.6-3.5-1.4.5-2.6 1.8-3.3 3.5 2-1 3.3-.3 2.2 2-.9 1.8-2.5 3.6-3 2.6-.6-1.2-1.2-5.6-2-7.2-.8-1.8-2.6-1.4-4.4.1z"/>',
            'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18"/><path d="M12 3a14 14 0 0 0 0 18"/>',
            'close' => '<path d="M6 6l12 12"/><path d="M18 6L6 18"/>',
            'menu' => '<path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h16"/>',
            'chevron-left' => '<path d="M15 6l-6 6 6 6"/>',
            'chevron-right' => '<path d="M9 6l6 6-6 6"/>',
            'chevron-up' => '<path d="M6 15l6-6 6 6"/>',
            'chevron-down' => '<path d="M6 9l6 6 6-6"/>',
            'upload' => '<path d="M12 15V3"/><path d="M7 8l5-5 5 5"/><path d="M20 15v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-4"/>',
            'star' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
            'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
            'eye-off' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path d="M3 3l18 18"/>',
            'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
            'trash' => '<path d="M4 7h16"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>',
            'grip' => '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>',
            'desktop' => '<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8"/><path d="M12 16v4"/>',
            'phone' => '<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/>',
            'plus' => '<path d="M12 5v14"/><path d="M5 12h14"/>',
            'works' => '<rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/>',
            'categories' => '<path d="M3 12l9-9 9 9-9 9z"/>',
            'settings' => '<path d="M4 6h10"/><path d="M18 6h2"/><circle cx="16" cy="6" r="2"/><path d="M4 12h4"/><path d="M12 12h8"/><circle cx="10" cy="12" r="2"/><path d="M4 18h12"/><circle cx="18" cy="18" r="2"/>',
            'activity' => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/>',
            'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
            'check' => '<path d="M5 12l5 5 9-10"/>',
            'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 0 1 4.9.7c0 1.7-2.4 2.2-2.4 3.8"/><path d="M12 17h.01"/>',
        ];
        $body = $paths[$name] ?? $paths['link'];
        return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
    }

    public static function platformIcon(string $platform): string
    {
        return self::icon(match ($platform) {
            'Instagram' => 'instagram',
            'LinkedIn' => 'linkedin',
            'Behance' => 'behance',
            'Facebook' => 'facebook',
            'X' => 'x-logo',
            'GitHub' => 'github',
            'WhatsApp' => 'whatsapp',
            'YouTube' => 'youtube',
            'Dribbble' => 'dribbble',
            'Vimeo' => 'vimeo',
            'Website' => 'globe',
            default => 'link',
        });
    }

    /**
     * Display name for a social platform. "X" alone is easy to confuse with a close button.
     */
    public static function platformLabel(string $platform): string
    {
        return $platform === 'X' ? 'X (Twitter)' : $platform;
    }

    public static function timeAgo(int $timestamp): string
    {
        $diff = time() - $timestamp;
        return match (true) {
            $diff < 90 => 'just now',
            $diff < 3600 => intdiv($diff, 60) . ' min ago',
            $diff < 86400 => intdiv($diff, 3600) . ' h ago',
            $diff < 172800 => 'yesterday at ' . date('H:i', $timestamp),
            default => date('j M Y, H:i', $timestamp),
        };
    }
}
