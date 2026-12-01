<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\Services\Contracts\WorkOrderCreationGateway;
use App\Application\Commands\V1\Person\CreatePersonCommand;
use App\Application\Commands\V1\Address\CreateAddressCommand;
use App\Application\Commands\V1\WorkOrder\CreateWorkOrderCommand;
use App\Application\Commands\V1\WorkOrderItem\CreateWorkOrderItemCommand;
use App\Application\Commands\V1\WorkOrderInstallment\CreateWorkOrderInstallmentCommand;
use App\Application\Handlers\V1\Person\CreatePersonHandler;
use App\Application\Handlers\V1\Address\CreateAddressHandler;
use App\Application\Handlers\V1\WorkOrder\CreateWorkOrderHandler;
use App\Application\Handlers\V1\WorkOrderItem\CreateWorkOrderItemHandler;
use App\Application\Handlers\V1\WorkOrderInstallment\CreateWorkOrderInstallmentHandler;
use RuntimeException;

final readonly class HandlerBasedWorkOrderCreationGateway implements WorkOrderCreationGateway
{
    public function __construct(
        private CreatePersonHandler $people,
        private CreateAddressHandler $addresses,
        private CreateWorkOrderHandler $orders,
        private CreateWorkOrderItemHandler $items,
        private CreateWorkOrderInstallmentHandler $installments,
    ) {
    }

    public function create(array $payload): int
    {
        $person = $this->people->handler(CreatePersonCommand::build($payload['customer']));
        $personId = (int) (string) $person->getId();
        if ($personId < 1) {
            throw new RuntimeException('Missing persisted person ID.');
        }
        $this->addresses->handler(CreateAddressCommand::build([
            ...$payload['address'], 'person_id' => $personId, 'is_primary' => true,
        ]));
        $data = $payload['work_order'];
        $total = self::decimal($data['total_amount_cents']);
        $order = $this->orders->handler(CreateWorkOrderCommand::build([
            'person_id' => $personId,
            'external_code' => $data['external_code'],
            'total_amount' => $total, 'final_amount' => $total,
            'status' => 'PENDING',
            ...isset($data['notes']) ? ['notes' => $data['notes']] : [],
        ]));
        $id = (int) (string) $order->getId();
        if ($id < 1) {
            throw new RuntimeException('Missing persisted work order ID.');
        }
        foreach ($data['items'] as $item) {
            $line = self::decimal($item['quantity'] * $item['unit_amount_cents']);
            $this->items->handler(CreateWorkOrderItemCommand::build([
                'work_order_id' => $id, 'service_name' => $item['service_name'],
                ...isset($item['external_code']) ? ['external_code' => $item['external_code']] : [],
                'quantity' => (string) $item['quantity'],
                'item_amount' => self::decimal($item['unit_amount_cents']),
                'gross_item_amount' => $line, 'total_amount' => $line, 'final_amount' => $line,
            ]));
        }
        foreach ($data['installments'] as $installment) {
            $amount = self::decimal($installment['amount_cents']);
            $this->installments->handler(CreateWorkOrderInstallmentCommand::build([
                'work_order_id' => $id, 'payment_method' => $installment['payment_method'],
                'charge_amount' => $amount, 'final_amount' => $amount,
            ]));
        }
        return $id;
    }

    private static function decimal(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
