<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Order data model.
 */
class Order
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Fetch all orders ordered by newest first.
     *
     * @return list<array{id: int, order_number: string, total_products: int, total_quantity: int, grand_total: float, created_at: string, updated_at: string}>
     */
    public function all(): array
    {
        $stmt = $this->db->query(
            'SELECT id, order_number, total_products, total_quantity, grand_total, created_at, updated_at
             FROM orders
             ORDER BY created_at DESC, id DESC'
        );

        return array_map([$this, 'formatRow'], $stmt->fetchAll());
    }

    /**
     * Find a single order by ID.
     *
     * @return ?array{id: int, order_number: string, total_products: int, total_quantity: int, grand_total: float, created_at: string, updated_at: string}
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, order_number, total_products, total_quantity, grand_total, created_at, updated_at
             FROM orders
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $this->formatRow($row) : null;
    }

    /**
     * Create an order row with a temporary unique order number inside an active transaction.
     */
    public function create(int $totalProducts, int $totalQuantity, float $grandTotal): int
    {
        $tempOrderNumber = 'TMP-' . bin2hex(random_bytes(8));

        $stmt = $this->db->prepare(
            'INSERT INTO orders (order_number, total_products, total_quantity, grand_total)
             VALUES (:order_number, :total_products, :total_quantity, :grand_total)'
        );
        $stmt->execute([
            ':order_number' => $tempOrderNumber,
            ':total_products' => $totalProducts,
            ':total_quantity' => $totalQuantity,
            ':grand_total' => number_format($grandTotal, 2, '.', ''),
        ]);

        $orderId = (int) $this->db->lastInsertId();
        $orderNumber = sprintf('ORD-%d', 1000 + $orderId);

        $updateStmt = $this->db->prepare(
            'UPDATE orders SET order_number = :order_number WHERE id = :id'
        );
        $updateStmt->execute([
            ':order_number' => $orderNumber,
            ':id' => $orderId,
        ]);

        return $orderId;
    }

    /**
     * Update an existing order's summary totals while preserving its ID and order number.
     */
    public function updateSummary(int $id, int $totalProducts, int $totalQuantity, float $grandTotal): void
    {
        $stmt = $this->db->prepare(
            'UPDATE orders
             SET total_products = :total_products,
                 total_quantity = :total_quantity,
                 grand_total = :grand_total
             WHERE id = :id'
        );
        $stmt->execute([
            ':total_products' => $totalProducts,
            ':total_quantity' => $totalQuantity,
            ':grand_total' => number_format($grandTotal, 2, '.', ''),
            ':id' => $id,
        ]);
    }

    /**
     * Delete an order by ID.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM orders WHERE id = :id');
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Normalize database row types.
     *
     * @param array<string, mixed> $row
     * @return array{id: int, order_number: string, total_products: int, total_quantity: int, grand_total: float, created_at: string, updated_at: string}
     */
    private function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'order_number' => (string) $row['order_number'],
            'total_products' => (int) $row['total_products'],
            'total_quantity' => (int) $row['total_quantity'],
            'grand_total' => round((float) $row['grand_total'], 2),
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}
