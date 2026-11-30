<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Helpers/functions.php';

use App\Core\Database;
use App\Core\Response;
use App\Core\Validator;
use App\Services\OrderService;

handleApiRequest(static function (): void {
    Validator::requireMethod('GET');

    $orderId = Validator::validatePositiveInt($_GET['id'] ?? null, 'id', 'Order ID');
    $service = new OrderService(Database::getConnection());
    $details = $service->getOrderDetails($orderId);

    Response::success('Order details fetched successfully.', $details);
}, 'orders.details');
