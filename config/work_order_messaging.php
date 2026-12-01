<?php

declare(strict_types=1);

return [
    'exchange' => 'work_order.commands',
    'queue' => 'work_order.create',
    'dlx' => 'work_order.commands.dead',
    'dlq' => 'work_order.create.dead',
    'allowed_producers' => ['erp_api'],
    'prefetch' => (int) env('WORK_ORDER_PREFETCH', 1),
];
