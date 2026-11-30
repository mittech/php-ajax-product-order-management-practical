<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ApiException;
use App\Core\Validator;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use PDO;
use Throwable;

/**
 * Business logic and transactional orchestration for orders.
 */
class OrderService
{
    private PDO $db;
    private Order $orderModel;
    private OrderItem $orderItemModel;
    private Product $productModel;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->orderModel = new Order($db);
        $this->orderItemModel = new OrderItem($db);
        $this->productModel = new Product($db);
    }

    /**
     * List all completed orders.
     *
     * @return list<array{id: int, order_number: string, total_products: int, total_quantity: int, grand_total: float, created_at: string, updated_at: string}>
     */
    public function listOrders(): array
    {
        return $this->orderModel->all();
    }

    /**
     * Get a single order and its item snapshots.
     *
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>}
     */
    public function getOrderDetails(int $orderId): array
    {
        $order = $this->orderModel->findById($orderId);
        if ($order === null) {
            throw ApiException::notFound('Order not found.');
        }

        $items = $this->orderItemModel->findByOrderId($orderId);

        return [
            'order' => $order,
            'items' => $items,
        ];
    }

    /**
     * Validate items, fetch authoritative prices from MySQL, compute totals server-side,
     * and persist the new order within a transaction.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createOrder(array $input): array
    {
        $validatedItems = Validator::validateOrderItems($input['items'] ?? null, false);

        $this->db->beginTransaction();

        try {
            $productIds = array_values(array_filter(array_map(
                static fn (array $item): ?int => $item['product_id'],
                $validatedItems
            )));
            $productsById = $this->productModel->findByIds($productIds);

            $prepared = $this->prepareOrderCalculation($validatedItems, $productsById, []);

            $orderId = $this->orderModel->create(
                $prepared['total_products'],
                $prepared['total_quantity'],
                $prepared['grand_total']
            );

            $this->orderItemModel->insertMany($orderId, $prepared['items']);

            $this->db->commit();

            $createdOrder = $this->orderModel->findById($orderId);

            return [
                'order_id' => $orderId,
                'order_number' => $createdOrder['order_number'] ?? sprintf('ORD-%d', 1000 + $orderId),
                'total_products' => $prepared['total_products'],
                'total_quantity' => $prepared['total_quantity'],
                'grand_total' => $prepared['grand_total'],
                'created_at' => $createdOrder['created_at'] ?? date('Y-m-d H:i:s'),
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update an existing order inside a database transaction while preserving order ID,
     * order number, and existing item price snapshots.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateOrder(array $input): array
    {
        $orderId = Validator::validatePositiveInt($input['order_id'] ?? null, 'order_id', 'Order ID');
        $validatedItems = Validator::validateOrderItems($input['items'] ?? null, true);

        $this->db->beginTransaction();

        try {
            $existingOrder = $this->orderModel->findById($orderId);
            if ($existingOrder === null) {
                throw ApiException::notFound('Order not found.');
            }

            $existingItems = $this->orderItemModel->findByOrderId($orderId);
            $existingByItemId = [];
            foreach ($existingItems as $existingItem) {
                $existingByItemId[$existingItem['id']] = $existingItem;
            }

            // Collect product IDs that need fresh lookup from the products catalog.
            $lookupProductIds = [];
            foreach ($validatedItems as $item) {
                $orderItemId = $item['order_item_id'];
                if ($orderItemId !== null && isset($existingByItemId[$orderItemId])) {
                    continue;
                }
                if ($item['product_id'] !== null) {
                    $lookupProductIds[] = $item['product_id'];
                }
            }

            $productsById = $this->productModel->findByIds(array_values(array_unique($lookupProductIds)));
            $prepared = $this->prepareOrderCalculation($validatedItems, $productsById, $existingByItemId);

            // Ensure no duplicate product_ids sneak in when mixing existing and newly added items.
            $seenProducts = [];
            foreach ($prepared['items'] as $preparedItem) {
                if ($preparedItem['product_id'] !== null) {
                    if (isset($seenProducts[$preparedItem['product_id']])) {
                        throw ApiException::validation([
                            'items' => 'Duplicate products are not allowed in the same order.',
                        ]);
                    }
                    $seenProducts[$preparedItem['product_id']] = true;
                }
            }

            $this->orderItemModel->deleteByOrderId($orderId);
            $this->orderItemModel->insertMany($orderId, $prepared['items']);
            $this->orderModel->updateSummary(
                $orderId,
                $prepared['total_products'],
                $prepared['total_quantity'],
                $prepared['grand_total']
            );

            $this->db->commit();

            $updatedOrder = $this->orderModel->findById($orderId);

            return [
                'order_id' => $orderId,
                'order_number' => $existingOrder['order_number'],
                'total_products' => $prepared['total_products'],
                'total_quantity' => $prepared['total_quantity'],
                'grand_total' => $prepared['grand_total'],
                'updated_at' => $updatedOrder['updated_at'] ?? date('Y-m-d H:i:s'),
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Delete an order by ID.
     *
     * @param array<string, mixed> $input
     * @return array{order_id: int, order_number: string}
     */
    public function deleteOrder(array $input): array
    {
        $orderId = Validator::validatePositiveInt($input['id'] ?? null, 'id', 'Order ID');
        $order = $this->orderModel->findById($orderId);

        if ($order === null) {
            throw ApiException::notFound('Order not found.');
        }

        $this->orderModel->delete($orderId);

        return [
            'order_id' => $order['id'],
            'order_number' => $order['order_number'],
        ];
    }

    /**
     * Compute authoritative order item snapshots and summary totals on the server.
     *
     * @param list<array{product_id: ?int, order_item_id: ?int, quantity: int}> $validatedItems
     * @param array<int, array<string, mixed>> $productsById
     * @param array<int, array<string, mixed>> $existingByItemId
     * @return array{
     *     items: list<array{product_id: ?int, product_name: string, unit_price: float, quantity: int, row_total: float}>,
     *     total_products: int,
     *     total_quantity: int,
     *     grand_total: float
     * }
     */
    private function prepareOrderCalculation(
        array $validatedItems,
        array $productsById,
        array $existingByItemId
    ): array {
        $preparedItems = [];
        $totalQuantity = 0;
        $grandTotal = 0.0;

        foreach ($validatedItems as $item) {
            $orderItemId = $item['order_item_id'];
            $productId = $item['product_id'];
            $quantity = $item['quantity'];

            if ($orderItemId !== null) {
                if (!isset($existingByItemId[$orderItemId])) {
                    throw ApiException::validation([
                        'items' => 'One or more referenced order items no longer exist on this order.',
                    ]);
                }

                // Preserve original order item snapshot even if product was renamed, repriced, or deleted.
                $snapshot = $existingByItemId[$orderItemId];
                $resolvedProductId = $snapshot['product_id'];
                $productName = (string) $snapshot['product_name'];
                $unitPrice = round((float) $snapshot['unit_price'], 2);
            } else {
                if ($productId === null || !isset($productsById[$productId])) {
                    throw ApiException::validation([
                        'items' => 'One or more selected products do not exist or were deleted.',
                    ]);
                }

                $product = $productsById[$productId];
                $resolvedProductId = (int) $product['id'];
                $productName = (string) $product['name'];
                $unitPrice = round((float) $product['price'], 2);
            }

            $rowTotal = round($unitPrice * $quantity, 2);
            $totalQuantity += $quantity;
            $grandTotal = round($grandTotal + $rowTotal, 2);

            $preparedItems[] = [
                'product_id' => $resolvedProductId,
                'product_name' => $productName,
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'row_total' => $rowTotal,
            ];
        }

        return [
            'items' => $preparedItems,
            'total_products' => count($preparedItems),
            'total_quantity' => $totalQuantity,
            'grand_total' => $grandTotal,
        ];
    }
}
