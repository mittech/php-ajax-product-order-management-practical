<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Helpers/functions.php';

use App\Core\Database;
use App\Core\Response;
use App\Core\Validator;
use App\Services\OrderService;

handleApiRequest(static function (): void {
    Validator::requireMethod('POST');

    $input = getRequestInput();
    $service = new OrderService(Database::getConnection());
    $summary = $service->createOrder($input);

    Response::success('Order created successfully.', $summary, 201);
}, 'orders.create');
