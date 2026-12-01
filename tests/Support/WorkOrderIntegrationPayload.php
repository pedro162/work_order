<?php

declare(strict_types=1);

namespace Tests\Support;

final class WorkOrderIntegrationPayload
{
    public static function valid(): array
    {
        return [
            'request_id' => 'ERP-OS-1001',
            'customer' => [
                'first_name' => 'Jane',
                'last_name' => 'Silva'
            ],
            'address' => [
                'zip_code' => '01001000',
                'street' => 'Flower Street',
                'city' => 'São Paulo',
                'state' => 'SP'
            ],
            'work_order' => [
                'external_code' => 'OS-1001',
                'total_amount_cents' => 50000,
                'items' => [[
                    'service_name' => 'Installation',
                    'quantity' => 2,
                    'unit_amount_cents' => 25000
                ]],
                'installments' => [[
                    'payment_method' => 'PIX',
                    'amount_cents' => 50000
                ]],
            ],
        ];
    }
}
