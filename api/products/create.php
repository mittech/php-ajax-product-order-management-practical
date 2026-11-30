<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Helpers/functions.php';

use App\Core\Database;
use App\Core\Response;
use App\Core\Validator;
use App\Services\ProductService;

handleApiRequest(static function (): void {
    Validator::requireMethod('POST');

    $input = getRequestInput();
    $service = new ProductService(Database::getConnection());
    $product = $service->createProduct($input);

    Response::success('Product created successfully.', [
        'product' => $product,
    ], 201);
}, 'products.create');
