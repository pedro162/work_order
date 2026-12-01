<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\Messaging\IntegrationEvent;
use App\Application\Messaging\OutboxRecorder;
use App\Application\Services\Contracts\TenantExecutionContext;
use App\Application\Services\Contracts\WorkOrderCreationGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class ProcessWorkOrderCreationService
{
    public function __construct(
        private WorkOrderPayloadValidator $validator,
        private WorkOrderCreationGateway $gateway,
        private TenantExecutionContext $context,
        private OutboxRecorder $outbox,
    ) {
    }

    public function process(IntegrationEvent $event): bool
    {
        $requestId = $event->payload['request_id'] ?? null;

        if (
            $event->eventType !== 'work_order.create_requested'
            || !in_array($event->producer, config('work_order_messaging.allowed_producers', []), true)
            || !is_string($requestId) || trim($requestId) === '' || strlen($requestId) > 100
            || !Str::isUuid($event->correlationId ?? '')
        ) {
            throw new InvalidArgumentException('Invalid work order command identity.');
        }

        $hash = hash(
            'sha256',
            json_encode(
                self::canonical($event->payload),
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION
            )
        );

        return DB::transaction(function ()
 use ($event, $requestId, $hash): bool {
            // Serialize requests for this external tenant mapping. No lock is held over AMQP I/O.
            $mapping = DB::table('integration_tenant_mappings')
                ->where('producer', $event->producer)
                ->where('external_tenant_id', $event->tenantId)
                ->lockForUpdate()->first();

            if ($mapping === null) {
                throw new InvalidArgumentException('Unmapped integration tenant.');
            }

            $tenantId = (int) $mapping->local_tenant_id;
            $key = [
                'producer' => $event->producer,
                'external_tenant_id' => $event->tenantId,
                'request_id' => $requestId
            ];

            $previous = DB::table('integration_work_order_requests')
                ->where($key)->first();

            if ($previous !== null) {
                if (
                    !hash_equals($previous->payload_hash, $hash)
                    || $previous->correlation_id !== $event->correlationId
                    || (int) $previous->local_tenant_id !== $tenantId
                ) {
                    throw new InvalidArgumentException('Conflicting work order request identity.');
                }

                return false;
            }

            try {
                // Nested transaction creates a savepoint on MySQL; business rejection rolls back domain writes.
                $orderId = DB::transaction(
                    fn(): int => $this->context->run(
                        $tenantId,
                        fn(): int => $this->gateway->create(
                            $this->validator->validate($event->payload)
                        )
                    )
                );

                $type = 'work_order.created';
                $result = ['request_id' => $requestId, 'status' => 'COMPLETED', 'work_order_id' => $orderId];
            } catch (WorkOrderCreationRejected $exception) {
                $type = 'work_order.creation_rejected';
                $result = ['request_id' => $requestId, 'status' => 'REJECTED', 'error' => [
                    'code' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                    'retryable' => false,
                ]];
            }

            DB::table('integration_work_order_requests')
                ->insert([
                    ...$key,
                    'local_tenant_id' => $tenantId,
                    'correlation_id' => $event->correlationId,
                    'payload_hash' => $hash,
                    'status' => $result['status'],
                    'work_order_id' => $result['work_order_id'] ?? null,
                    'error_code' => $result['error']['code'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->outbox->record(new IntegrationEvent(
                eventId: (string) Str::uuid(),
                eventType: $type,
                eventVersion: 1,
                occurredAt: now()->toIso8601String(),
                producer: 'work_order',
                tenantId: (string) $tenantId,
                payload: $result,
                correlationId: $event->correlationId,
            ));

            return true;
        }, 3);
    }

    private static function canonical(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = self::canonical($item);
            }
        }

        return $value;
    }
}
