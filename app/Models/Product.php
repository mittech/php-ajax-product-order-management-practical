<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Product data model.
 */
class Product
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Fetch all products ordered by newest first.
     *
     * @return list<array{id: int, name: string, price: float, created_at: string, updated_at: string}>
     */
    public function all(): array
    {
        $stmt = $this->db->query(
            'SELECT id, name, price, created_at, updated_at
             FROM products
             ORDER BY created_at DESC, id DESC'
        );

        $rows = $stmt->fetchAll();

        return array_map([$this, 'formatRow'], $rows);
    }

    /**
     * Find a single product by ID.
     *
     * @return ?array{id: int, name: string, price: float, created_at: string, updated_at: string}
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, price, created_at, updated_at
             FROM products
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $this->formatRow($row) : null;
    }

    /**
     * Fetch multiple products by IDs, keyed by product ID.
     *
     * @param list<int> $ids
     * @return array<int, array{id: int, name: string, price: float, created_at: string, updated_at: string}>
     */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT id, name, price, created_at, updated_at
             FROM products
             WHERE id IN ({$placeholders})"
        );
        $stmt->execute(array_values($ids));

        $indexed = [];
        foreach ($stmt->fetchAll() as $row) {
            $formatted = $this->formatRow($row);
            $indexed[$formatted['id']] = $formatted;
        }

        return $indexed;
    }

    /**
     * Insert a new product and return the created record.
     *
     * @return array{id: int, name: string, price: float, created_at: string, updated_at: string}
     */
    public function create(string $name, float $price): array
    {
        $stmt = $this->db->prepare(
            'INSERT INTO products (name, price) VALUES (:name, :price)'
        );
        $stmt->execute([
            ':name' => $name,
            ':price' => number_format($price, 2, '.', ''),
        ]);

        $id = (int) $this->db->lastInsertId();

        return $this->findById($id) ?? [
            'id' => $id,
            'name' => $name,
            'price' => round($price, 2),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Delete a product by ID.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Normalize database row types.
     *
     * @param array<string, mixed> $row
     * @return array{id: int, name: string, price: float, created_at: string, updated_at: string}
     */
    private function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'price' => round((float) $row['price'], 2),
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}
