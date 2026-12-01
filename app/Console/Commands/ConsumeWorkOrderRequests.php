<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Messaging\IntegrationEvent;
use App\Application\Services\ProcessWorkOrderCreationService;
use App\Infrastructure\Messaging\RabbitMQ\RabbitMQConnectionFactory;
use App\Infrastructure\Messaging\RabbitMQ\WorkOrderRequestsTopology;
use Illuminate\Console\Command;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

final class ConsumeWorkOrderRequests extends Command
{
    protected $signature = 'integration:consume-work-order-requests';
    protected $description = 'Consume work order creation commands with ACK after commit';
    private bool $running = true;

    public function handle(
        RabbitMQConnectionFactory $factory,
        WorkOrderRequestsTopology $topology,
        ProcessWorkOrderCreationService $processor
    ): int {
        if (!extension_loaded('pcntl')) {
            $this->error('The pcntl extension is required.');
            return self::FAILURE;
        }

        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, function (): void {
            $this->running = false;
        });
        pcntl_signal(SIGINT, function (): void {
            $this->running = false;
        });

        $connection = $factory->connect();

        try {
            $channel = $connection->channel();

            try {
                $topology->declare($channel);
                $channel->basic_qos(0, max(
                    1,
                    (int) config('work_order_messaging.prefetch', 1)
                ), false);

                $channel->basic_consume(
                    config('work_order_messaging.queue'),
                    '',
                    false,
                    false,
                    false,
                    false,
                    function (AMQPMessage $message) use ($processor, $channel): void {
                        $tag = $message?->delivery_info['delivery_tag'];

                        try {
                            $event = IntegrationEvent::fromJson($message->getBody());

                            if (
                                ($message?->delivery_info['routing_key'] ?? null)
                                !== $event->routingKey()
                            ) {
                                throw new \InvalidArgumentException('Routing key mismatch.');
                            }

                            $processed = $processor->process($event);
                        } catch (Throwable $exception) {
                            report($exception);
                            $this->error('Work order processing failed; routing to DLQ.');
                            $channel->basic_nack($tag, false, false);
                            return;
                        }

                        // ACK failures must escape so the connection closes and RabbitMQ can redeliver.
                        $channel->basic_ack($tag);
                        $this->info($processed ?
                            'Work order request processed.'
                            : 'Duplicate work order request ignored.');
                    }
                );

                $this->info('Consuming work order creation requests.');

                while ($this->running && count($channel->callbacks) > 0) {
                    try {
                        $channel->wait(null, false, 1);
                    } catch (AMQPTimeoutException) {
                        // Idle poll: allow signal handling without treating inactivity as failure.
                    }
                }
            } finally {
                $channel->close();
            }
        } finally {
            $connection->close();
        }

        return self::SUCCESS;
    }
}
