<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Helpers/functions.php';

use App\Core\Database;
use App\Core\Response;
use App\Core\Validator;
use App\Services\OrderService;

handleApiRequest(static function (): void {
    Validator::requireMethod('GET');

    $service = new OrderService(Database::getConnection());
    $orders = $service->listOrders();

    Response::success('Orders fetched successfully.', [
        'orders' => $orders,
    ]);
}, 'orders.list');
