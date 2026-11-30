<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * OrderItem data model.
 */
class OrderItem
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Fetch all items belonging to an order.
     *
     * @return list<array{id: int, order_id: int, product_id: ?int, product_name: string, unit_price: float, quantity: int, row_total: float, created_at: string, updated_at: string}>
     */
    public function findByOrderId(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, order_id, product_id, product_name, unit_price, quantity, row_total, created_at, updated_at
             FROM order_items
             WHERE order_id = :order_id
             ORDER BY id ASC'
        );
        $stmt->execute([':order_id' => $orderId]);

        return array_map([$this, 'formatRow'], $stmt->fetchAll());
    }

    /**
     * Insert multiple order item rows for a given order.
     *
     * @param list<array{product_id: ?int, product_name: string, unit_price: float, quantity: int, row_total: float}> $items
     */
    public function insertMany(int $orderId, array $items): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity, row_total)
             VALUES (:order_id, :product_id, :product_name, :unit_price, :quantity, :row_total)'
        );

        foreach ($items as $item) {
            $stmt->execute([
                ':order_id' => $orderId,
                ':product_id' => $item['product_id'],
                ':product_name' => $item['product_name'],
                ':unit_price' => number_format($item['unit_price'], 2, '.', ''),
                ':quantity' => $item['quantity'],
                ':row_total' => number_format($item['row_total'], 2, '.', ''),
            ]);
        }
    }

    /**
     * Delete all items belonging to an order.
     */
    public function deleteByOrderId(int $orderId): void
    {
        $stmt = $this->db->prepare('DELETE FROM order_items WHERE order_id = :order_id');
        $stmt->execute([':order_id' => $orderId]);
    }

    /**
     * Normalize database row types.
     *
     * @param array<string, mixed> $row
     * @return array{id: int, order_id: int, product_id: ?int, product_name: string, unit_price: float, quantity: int, row_total: float, created_at: string, updated_at: string}
     */
    private function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'order_id' => (int) $row['order_id'],
            'product_id' => $row['product_id'] !== null ? (int) $row['product_id'] : null,
            'product_name' => (string) $row['product_name'],
            'unit_price' => round((float) $row['unit_price'], 2),
            'quantity' => (int) $row['quantity'],
            'row_total' => round((float) $row['row_total'], 2),
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}
