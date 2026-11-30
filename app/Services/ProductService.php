<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ApiException;
use App\Core\Validator;
use App\Models\Product;
use PDO;

/**
 * Business logic for product management.
 */
class ProductService
{
    private Product $productModel;

    public function __construct(PDO $db)
    {
        $this->productModel = new Product($db);
    }

    /**
     * List all products.
     *
     * @return list<array{id: int, name: string, price: float, created_at: string, updated_at: string}>
     */
    public function listProducts(): array
    {
        return $this->productModel->all();
    }

    /**
     * Validate and create a new product.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, name: string, price: float, created_at: string, updated_at: string}
     */
    public function createProduct(array $input): array
    {
        $validated = Validator::validateProductInput($input);

        return $this->productModel->create($validated['name'], $validated['price']);
    }

    /**
     * Delete a product by ID. Existing order snapshots remain intact via ON DELETE SET NULL.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, name: string}
     */
    public function deleteProduct(array $input): array
    {
        $productId = Validator::validatePositiveInt($input['id'] ?? null, 'id', 'Product ID');
        $product = $this->productModel->findById($productId);

        if ($product === null) {
            throw ApiException::notFound('Product not found.');
        }

        $this->productModel->delete($productId);

        return [
            'id' => $product['id'],
            'name' => $product['name'],
        ];
    }
}
