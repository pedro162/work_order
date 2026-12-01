<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\RabbitMQ;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;

final class WorkOrderRequestsTopology
{
    public function declare(AMQPChannel $channel): void
    {
        $c = config('work_order_messaging');
        $channel->exchange_declare($c['exchange'], 'topic', false, true, false);
        $channel->exchange_declare($c['dlx'], 'direct', false, true, false);
        $channel->queue_declare($c['dlq'], false, true, false, false);
        $channel->queue_bind($c['dlq'], $c['dlx'], $c['dlq']);
        $channel->queue_declare($c['queue'], false, true, false, false, false, new AMQPTable([
            'x-dead-letter-exchange' => $c['dlx'], 'x-dead-letter-routing-key' => $c['dlq'],
        ]));
        foreach ($c['allowed_producers'] as $producer) {
            $channel->queue_bind($c['queue'], $c['exchange'], $producer . '.work_order.create_requested.v1');
        }
    }
}
