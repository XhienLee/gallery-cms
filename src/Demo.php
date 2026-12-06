<?php

declare(strict_types=1);

namespace Gallery;

use Gallery\Image\ImageProcessor;
use RuntimeException;

/**
 * Sample pieces for previewing the site before real work is uploaded.
 *
 * Every sample is flagged is_demo, captioned as a sample, and generated here (abstract
 * shapes, no outside images), so it can never be mistaken for real work and can be
 * removed in one go.
 */
final class Demo
{
    /** title, category slug, width, height, background, foreground, shape, alt text */
    private const PIECES = [
        ['Harbour, 6 a.m.', 'photography', 1800, 1200, [184, 196, 204], [31, 58, 95], 'band', 'A dark blue band across the lower part of a pale grey-blue field.'],
        ['Poster study 02', 'design', 1000, 1500, [232, 176, 74], [31, 58, 95], 'block', 'A tall navy rectangle on a golden yellow ground.'],
        ['Red field', 'art', 1200, 1500, [200, 85, 61], [242, 232, 220], 'circle', 'A pale cream circle on a brick-red field.'],
        ['Shoreline', 'photography', 1920, 1080, [138, 163, 155], [32, 48, 44], 'band', 'A dark green band along the bottom of a sage green field.'],
        ['Identity for a bakery', 'design', 1400, 1400, [237, 230, 218], [200, 85, 61], 'block', 'A terracotta rectangle on warm off-white.'],
        ['Night garden', 'art', 1200, 1600, [91, 75, 138], [237, 230, 218], 'circle', 'A cream circle on deep violet.'],
        ['Concrete stairs', 'photography', 1000, 1500, [217, 203, 184], [43, 43, 43], 'band', 'A charcoal band across a sand-coloured field.'],
        ['Type specimen', 'design', 1600, 1200, [43, 43, 43], [217, 203, 184], 'block', 'A sand-coloured rectangle on charcoal.'],
        ['Blue hour', 'photography', 1800, 1200, [31, 58, 95], [232, 176, 74], 'band', 'A golden band across the lower part of a deep blue field.'],
        ['Ochre study', 'art', 1400, 1400, [233, 223, 200], [61, 90, 64], 'circle', 'A forest green circle on pale ochre.'],
        ['Festival signage', 'design', 1200, 1600, [164, 74, 63], [242, 232, 220], 'block', 'A cream rectangle on rust red.'],
        ['Two chairs', 'photography', 1200, 1500, [242, 232, 220], [43, 43, 43], 'band', 'A charcoal band along the bottom of a cream field.'],
    ];
    public const CAPTION = 'Sample piece for previewing the site. Replace it with your own work.';

    public function __construct(
        private readonly Works $works,
        private readonly Categories $categories,
        private readonly ImageProcessor $images,
        private readonly string $scratchDir,
    ) {
    }

    public function count(): int
    {
        return count(array_filter($this->works->all(), static fn (array $w): bool => $w['is_demo']));
    }

    public function realWorkCount(): int
    {
        return count(array_filter($this->works->all(), static fn (array $w): bool => !$w['is_demo']));
    }

    /**
     * Add the sample pieces. Refuses when the site already has real work, unless forced.
     *
     * @return int Number of pieces added.
     */
    public function install(bool $force = false): int
    {
        if ($this->count() > 0) {
            throw new RuntimeException('Sample pieces are already installed. Remove them first with --remove.');
        }
        if (!$force && $this->realWorkCount() > 0) {
            throw new RuntimeException('This site already has real work, so no samples were added. Use --force to add them anyway; they can be removed again with --remove.');
        }
        if (!is_dir($this->scratchDir) && !mkdir($this->scratchDir, 0700, true) && !is_dir($this->scratchDir)) {
            throw new RuntimeException('The storage folder is not writable.');
        }

        $added = 0;
        // Created in reverse, because new pieces go to the top of the order.
        foreach (array_reverse(self::PIECES, true) as $index => [$title, $slug, $width, $height, $bg, $fg, $shape, $alt]) {
            $file = $this->scratchDir . '/demo-' . bin2hex(random_bytes(4)) . '.png';
            $this->draw($file, $width, $height, $bg, $fg, $shape, $index);
            try {
                $stored = $this->images->store($file, 'image/png');
            } finally {
                @unlink($file);
            }
            $category = $this->categories->findBySlug($slug);
            $id = $this->works->create($stored, $title, null);
            $this->works->update($id, [
                'title' => $title,
                'caption' => self::CAPTION,
                'alt' => 'Sample image: ' . lcfirst($alt),
                'category_id' => $category === null ? null : (int) $category['id'],
                'featured' => $index < 5,
                'visible' => true,
            ]);
            $this->works->setDemo($id, true);
            $added++;
        }
        return $added;
    }

    /**
     * Remove every sample piece and its image files. Real work is never touched.
     *
     * @return int Number of pieces removed.
     */
    public function remove(): int
    {
        $removed = 0;
        foreach ($this->works->all() as $work) {
            if (!$work['is_demo']) {
                continue;
            }
            $this->images->delete((string) $work['file_key'], (string) $work['original_ext'], $work['sizes']);
            $this->works->delete((int) $work['id']);
            $removed++;
        }
        return $removed;
    }

    /**
     * @param array{0: int, 1: int, 2: int} $bg
     * @param array{0: int, 1: int, 2: int} $fg
     */
    private function draw(string $file, int $w, int $h, array $bg, array $fg, string $shape, int $index): void
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$bg));
        $colour = imagecolorallocate($image, ...$fg);
        $offset = ($index % 3) * 0.08;
        match ($shape) {
            'band' => imagefilledrectangle($image, 0, (int) ($h * (0.56 + $offset / 2)), $w, $h, $colour),
            'circle' => imagefilledellipse($image, (int) ($w * (0.44 + $offset)), (int) ($h * (0.39 + $offset)), (int) ($w * 0.52), (int) ($h * 0.46), $colour),
            default => imagefilledrectangle($image, (int) ($w * (0.10 + $offset)), (int) ($h * 0.12), (int) ($w * (0.52 + $offset)), (int) ($h * 0.72), $colour),
        };
        imagepng($image, $file, 6);
    }
}
