<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Centralized request and input validator.
 */
class Validator
{
    public const PRODUCT_NAME_MIN_LENGTH = 2;
    public const PRODUCT_NAME_MAX_LENGTH = 150;
    public const PRODUCT_PRICE_MAX = 99999999.99;
    public const ORDER_ITEM_MAX_QTY = 100000;

    /**
     * Ensure the HTTP request method matches the expected method.
     *
     * @throws ApiException
     */
    public static function requireMethod(string $expectedMethod): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== strtoupper($expectedMethod)) {
            throw ApiException::methodNotAllowed(strtoupper($expectedMethod));
        }
    }

    /**
     * Validate product creation payload.
     *
     * @param array<string, mixed> $input
     * @return array{name: string, price: float}
     * @throws ApiException
     */
    public static function validateProductInput(array $input): array
    {
        $errors = [];

        $rawName = $input['name'] ?? '';
        $name = is_string($rawName) ? trim(preg_replace('/\s+/', ' ', $rawName) ?? '') : '';

        if ($name === '') {
            $errors['name'] = 'Product name is required.';
        } else {
            $length = mb_strlen($name, 'UTF-8');
            if ($length < self::PRODUCT_NAME_MIN_LENGTH) {
                $errors['name'] = sprintf(
                    'Product name must be at least %d characters.',
                    self::PRODUCT_NAME_MIN_LENGTH
                );
            } elseif ($length > self::PRODUCT_NAME_MAX_LENGTH) {
                $errors['name'] = sprintf(
                    'Product name cannot exceed %d characters.',
                    self::PRODUCT_NAME_MAX_LENGTH
                );
            }
        }

        $rawPrice = $input['price'] ?? null;
        $priceValue = null;

        if ($rawPrice === null || $rawPrice === '') {
            $errors['price'] = 'Product price is required.';
        } elseif (!is_numeric($rawPrice)) {
            $errors['price'] = 'Product price must be a valid number.';
        } else {
            $priceValue = round((float) $rawPrice, 2);
            if ($priceValue <= 0) {
                $errors['price'] = 'Product price must be greater than 0.';
            } elseif ($priceValue > self::PRODUCT_PRICE_MAX) {
                $errors['price'] = 'Product price exceeds the maximum allowed amount.';
            }
        }

        if ($errors !== []) {
            throw ApiException::validation($errors);
        }

        return [
            'name' => $name,
            'price' => (float) $priceValue,
        ];
    }

    /**
     * Validate a positive integer ID.
     *
     * @throws ApiException
     */
    public static function validatePositiveInt(mixed $value, string $field, string $label): int
    {
        $filtered = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($filtered === false) {
            throw ApiException::validation([
                $field => "{$label} must be a valid positive integer.",
            ]);
        }

        return (int) $filtered;
    }

    /**
     * Validate order items payload and prevent duplicate product entries.
     *
     * @param mixed $rawItems
     * @return list<array{product_id: ?int, order_item_id: ?int, quantity: int}>
     * @throws ApiException
     */
    public static function validateOrderItems(mixed $rawItems, bool $allowOrderItemId = false): array
    {
        if (!is_array($rawItems) || $rawItems === []) {
            throw ApiException::validation([
                'items' => 'Order must contain at least one product.',
            ]);
        }

        $validated = [];
        $seenProductIds = [];
        $seenOrderItemIds = [];

        foreach ($rawItems as $index => $item) {
            if (!is_array($item)) {
                throw ApiException::validation([
                    'items' => "Item at position {$index} is malformed.",
                ]);
            }

            $rawProductId = $item['product_id'] ?? null;
            $rawOrderItemId = $allowOrderItemId ? ($item['order_item_id'] ?? null) : null;

            $productId = null;
            if ($rawProductId !== null && $rawProductId !== '') {
                $parsedProductId = filter_var($rawProductId, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($parsedProductId === false) {
                    throw ApiException::validation([
                        'product_id' => 'Invalid product ID provided in order items.',
                    ]);
                }
                $productId = (int) $parsedProductId;
            }

            $orderItemId = null;
            if ($rawOrderItemId !== null && $rawOrderItemId !== '') {
                $parsedOrderItemId = filter_var($rawOrderItemId, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($parsedOrderItemId === false) {
                    throw ApiException::validation([
                        'order_item_id' => 'Invalid order item ID provided.',
                    ]);
                }
                $orderItemId = (int) $parsedOrderItemId;
            }

            if ($productId === null && $orderItemId === null) {
                throw ApiException::validation([
                    'product_id' => 'Each order item must specify a valid product ID.',
                ]);
            }

            if ($productId !== null) {
                if (isset($seenProductIds[$productId])) {
                    throw ApiException::validation([
                        'items' => 'Duplicate products are not allowed in the same order.',
                    ]);
                }
                $seenProductIds[$productId] = true;
            }

            if ($orderItemId !== null) {
                if (isset($seenOrderItemIds[$orderItemId])) {
                    throw ApiException::validation([
                        'items' => 'Duplicate order items are not allowed in the same order.',
                    ]);
                }
                $seenOrderItemIds[$orderItemId] = true;
            }

            $rawQty = $item['quantity'] ?? null;
            $qty = filter_var($rawQty, FILTER_VALIDATE_INT, [
                'options' => [
                    'min_range' => 1,
                    'max_range' => self::ORDER_ITEM_MAX_QTY,
                ],
            ]);

            if ($qty === false) {
                throw ApiException::validation([
                    'quantity' => sprintf(
                        'Quantity must be a whole number between 1 and %d.',
                        self::ORDER_ITEM_MAX_QTY
                    ),
                ]);
            }

            $validated[] = [
                'product_id' => $productId,
                'order_item_id' => $orderItemId,
                'quantity' => (int) $qty,
            ];
        }

        return $validated;
    }
}
