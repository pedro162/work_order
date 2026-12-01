<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Infrastructure\Messaging\RabbitMQ\RabbitMQConnectionFactory;
use App\Infrastructure\Messaging\RabbitMQ\WorkOrderRequestsTopology;
use Illuminate\Console\Command;

final class DeclareWorkOrderRequestsTopology extends Command
{
    protected $signature = 'integration:declare-work-order-topology';
    protected $description = 'Declare work order command topology';

    public function handle(RabbitMQConnectionFactory $factory, WorkOrderRequestsTopology $topology): int
    {
        $connection = $factory->connect();
        try {
            $channel = $connection->channel();
            try {
                $topology->declare($channel);
            } finally {
                $channel->close();
            }
        } finally {
            $connection->close();
        }
        $this->info('Work order topology declared.');
        return self::SUCCESS;
    }
}
