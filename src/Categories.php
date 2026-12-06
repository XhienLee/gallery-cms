<?php

declare(strict_types=1);

namespace Gallery;

use PDO;

final class Categories
{
    public const MATS = ['white' => 'White', 'ivory' => 'Ivory', 'black' => 'Black', 'grey' => 'Grey'];
    public const MAX_NAME = 40;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Categories in display order, with total and visible work counts.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->db->query(
            'SELECT c.*, COUNT(w.id) AS works, COALESCE(SUM(w.visible), 0) AS visible_works
             FROM categories c LEFT JOIN works w ON w.category_id = c.id
             GROUP BY c.id ORDER BY c.position, c.id'
        )->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM categories WHERE slug = ?');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return string|null Error message, or null on success.
     */
    public function add(string $name, string $mat = 'grey'): ?string
    {
        $name = trim($name);
        $error = $this->checkName($name, null);
        if ($error !== null) {
            return $error;
        }
        $position = (int) $this->db->query('SELECT COALESCE(MAX(position), -1) + 1 FROM categories')->fetchColumn();
        $this->db->prepare('INSERT INTO categories (name, slug, mat, position) VALUES (?, ?, ?, ?)')
            ->execute([$name, slugify($name), isset(self::MATS[$mat]) ? $mat : 'grey', $position]);
        return null;
    }

    /**
     * @return string|null Error message, or null on success.
     */
    public function update(int $id, string $name, string $mat): ?string
    {
        $name = trim($name);
        $error = $this->checkName($name, $id);
        if ($error !== null) {
            return $error;
        }
        $this->db->prepare('UPDATE categories SET name = ?, slug = ?, mat = ? WHERE id = ?')
            ->execute([$name, slugify($name), isset(self::MATS[$mat]) ? $mat : 'grey', $id]);
        return null;
    }

    public function move(int $id, int $direction): bool
    {
        $ids = array_map('intval', $this->db->query('SELECT id FROM categories ORDER BY position, id')->fetchAll(PDO::FETCH_COLUMN));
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
     * @return string|null Error message, or null on success.
     */
    public function delete(int $id): ?string
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM works WHERE category_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            return 'Move this category’s works to another category before deleting it.';
        }
        $this->db->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
        return null;
    }

    /**
     * @param list<int> $ids
     */
    private function saveOrder(array $ids): void
    {
        $stmt = $this->db->prepare('UPDATE categories SET position = ? WHERE id = ?');
        foreach ($ids as $position => $id) {
            $stmt->execute([$position, $id]);
        }
    }

    private function checkName(string $name, ?int $ignoreId): ?string
    {
        if ($name === '') {
            return 'Enter a name.';
        }
        if (mb_strlen($name) > self::MAX_NAME) {
            return 'Keep the name under ' . self::MAX_NAME . ' characters.';
        }
        $slug = slugify($name);
        if ($slug === '') {
            return 'Use at least one letter or number in the name.';
        }
        $existing = $this->findBySlug($slug);
        if ($existing !== null && (int) $existing['id'] !== $ignoreId) {
            return 'A category with that name already exists.';
        }
        return null;
    }
}
