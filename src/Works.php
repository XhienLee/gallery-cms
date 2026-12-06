<?php

declare(strict_types=1);

namespace Gallery;

use PDO;

final class Works
{
    public const MAX_TITLE = 120;
    public const MAX_CAPTION = 600;
    public const MAX_ALT = 250;

    private const SELECT = 'SELECT w.*, c.name AS category_name, c.slug AS category_slug, c.mat AS mat
                            FROM works w LEFT JOIN categories c ON c.id = w.category_id';

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return array_map([$this, 'hydrate'], $this->db->query(self::SELECT . ' ORDER BY w.position, w.id')->fetchAll());
    }

    /**
     * Public works, optionally in one category.
     *
     * @return list<array<string, mixed>>
     */
    public function visible(?int $categoryId = null): array
    {
        if ($categoryId === null) {
            $rows = $this->db->query(self::SELECT . ' WHERE w.visible = 1 ORDER BY w.position, w.id')->fetchAll();
        } else {
            $stmt = $this->db->prepare(self::SELECT . ' WHERE w.visible = 1 AND w.category_id = ? ORDER BY w.position, w.id');
            $stmt->execute([$categoryId]);
            $rows = $stmt->fetchAll();
        }
        return array_map([$this, 'hydrate'], $rows);
    }

    /**
     * Featured public works first, then other public works, up to $limit.
     *
     * @return list<array<string, mixed>>
     */
    public function forHome(int $limit = 5): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE w.visible = 1 ORDER BY w.featured DESC, w.position, w.id LIMIT ?');
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map([$this, 'hydrate'], $stmt->fetchAll());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE w.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * New works go to the top of the order and start hidden.
     *
     * @param array{key: string, ext: string, width: int, height: int, sizes: list<int>} $image
     */
    public function create(array $image, string $title, ?int $categoryId): int
    {
        $position = (int) $this->db->query('SELECT COALESCE(MIN(position), 1) - 1 FROM works')->fetchColumn();
        $this->db->prepare(
            'INSERT INTO works (file_key, original_ext, width, height, sizes, title, category_id, position)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $image['key'], $image['ext'], $image['width'], $image['height'],
            json_encode($image['sizes'], JSON_THROW_ON_ERROR), mb_substr($title, 0, self::MAX_TITLE), $categoryId, $position,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array{title: string, caption: string, alt: string, category_id: ?int, featured: bool, visible: bool} $data
     * @return string|null Error message, or null on success.
     */
    public function update(int $id, array $data): ?string
    {
        $title = trim($data['title']);
        $alt = trim($data['alt']);
        if ($title === '') {
            return 'Add a title.';
        }
        if (mb_strlen($title) > self::MAX_TITLE || mb_strlen($data['caption']) > self::MAX_CAPTION || mb_strlen($alt) > self::MAX_ALT) {
            return 'One of the fields is too long.';
        }
        $this->db->prepare(
            'UPDATE works SET title = ?, caption = ?, alt = ?, category_id = ?, featured = ?, visible = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([$title, trim($data['caption']), $alt, $data['category_id'], (int) $data['featured'], (int) $data['visible'], $id]);
        return null;
    }

    /**
     * @param list<int> $sizes
     */
    public function updateImage(int $id, int $width, int $height, array $sizes): void
    {
        $this->db->prepare('UPDATE works SET width = ?, height = ?, sizes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$width, $height, json_encode($sizes, JSON_THROW_ON_ERROR), $id]);
    }

    public function setDemo(int $id, bool $demo): void
    {
        $this->db->prepare('UPDATE works SET is_demo = ? WHERE id = ?')->execute([(int) $demo, $id]);
    }

    public function setFeatured(int $id, bool $featured): void
    {
        $this->db->prepare('UPDATE works SET featured = ? WHERE id = ?')->execute([(int) $featured, $id]);
    }

    /**
     * @return string|null Error message, or null on success.
     */
    public function setVisible(int $id, bool $visible): ?string
    {
        $work = $this->find($id);
        if ($work === null) {
            return 'That piece no longer exists.';
        }
        $this->db->prepare('UPDATE works SET visible = ? WHERE id = ?')->execute([(int) $visible, $id]);
        return null;
    }

    public function move(int $id, int $direction): bool
    {
        $ids = $this->orderedIds();
        $index = array_search($id, $ids, true);
        $target = $index === false ? -1 : $index + ($direction < 0 ? -1 : 1);
        if ($index === false || $target < 0 || $target >= count($ids)) {
            return false;
        }
        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
        $this->saveOrder($ids);
        return true;
    }

    /**
     * Apply a full new order. Unknown ids are ignored; missing ones keep their relative order at the end.
     *
     * @param list<int> $ids
     */
    public function reorder(array $ids): void
    {
        $current = $this->orderedIds();
        $wanted = array_values(array_unique(array_filter($ids, static fn (int $id): bool => in_array($id, $current, true))));
        $rest = array_values(array_diff($current, $wanted));
        $this->saveOrder(array_merge($wanted, $rest));
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM works WHERE id = ?')->execute([$id]);
    }

    /**
     * @return array{total: int, featured: int, hidden: int}
     */
    public function counts(): array
    {
        $row = $this->db->query('SELECT COUNT(*) AS total, COALESCE(SUM(featured), 0) AS featured, COALESCE(SUM(1 - visible), 0) AS hidden FROM works')->fetch();
        return ['total' => (int) $row['total'], 'featured' => (int) $row['featured'], 'hidden' => (int) $row['hidden']];
    }

    /**
     * @return list<int>
     */
    private function orderedIds(): array
    {
        return array_map('intval', $this->db->query('SELECT id FROM works ORDER BY position, id')->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param list<int> $ids
     */
    private function saveOrder(array $ids): void
    {
        $this->db->beginTransaction();
        $stmt = $this->db->prepare('UPDATE works SET position = ? WHERE id = ?');
        foreach ($ids as $position => $id) {
            $stmt->execute([$position, $id]);
        }
        $this->db->commit();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $sizes = json_decode((string) $row['sizes'], true);
        $row['sizes'] = is_array($sizes) ? array_map('intval', $sizes) : [];
        $row['id'] = (int) $row['id'];
        $row['width'] = (int) $row['width'];
        $row['height'] = (int) $row['height'];
        $row['featured'] = (bool) $row['featured'];
        $row['visible'] = (bool) $row['visible'];
        $row['is_demo'] = (bool) ($row['is_demo'] ?? false);
        $row['category_id'] = $row['category_id'] === null ? null : (int) $row['category_id'];
        $row['mat'] = $row['mat'] ?? 'grey';
        return $row;
    }
}
