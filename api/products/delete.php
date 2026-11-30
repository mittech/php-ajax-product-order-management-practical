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
    $deleted = $service->deleteProduct($input);

    Response::success('Product deleted successfully.', $deleted);
}, 'products.delete');
