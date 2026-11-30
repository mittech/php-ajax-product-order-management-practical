<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Helpers/functions.php';

use App\Core\Database;
use App\Core\Response;
use App\Core\Validator;
use App\Services\ProductService;

handleApiRequest(static function (): void {
    Validator::requireMethod('GET');

    $service = new ProductService(Database::getConnection());
    $products = $service->listProducts();

    Response::success('Products fetched successfully.', [
        'products' => $products,
    ]);
}, 'products.list');
