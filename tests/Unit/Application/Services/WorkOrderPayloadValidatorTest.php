<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Services;

use App\Application\Services\WorkOrderCreationRejected;
use App\Application\Services\WorkOrderPayloadValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WorkOrderIntegrationPayload;
use Tests\TestCase;

final class WorkOrderPayloadValidatorTest extends TestCase
{
    public static function invalidPayloads(): array
    {
        return [
            'item total' => ['work_order.items.0.quantity', 3, 'INVALID_ITEMS_TOTAL'],
            'installment total' => ['work_order.installments.0.amount_cents', 100, 'INVALID_INSTALLMENTS_TOTAL'],
            'negative cents' => ['work_order.items.0.unit_amount_cents', -1, 'INVALID_PAYLOAD'],
            'numeric string' => ['work_order.total_amount_cents', '50000', 'INVALID_PAYLOAD'],
            'empty name' => ['customer.first_name', '', 'INVALID_PAYLOAD'],
            'injected tenant' => ['customer.tenant_id', 99, 'INVALID_PAYLOAD'],
        ];
    }

    public function testAcceptsValidPayload(): void
    {
        $payload = WorkOrderIntegrationPayload::valid();
        $this->assertEquals($payload, app(WorkOrderPayloadValidator::class)->validate($payload));
    }

    #[DataProvider('invalidPayloads')]
    public function testRejectsInvalidPayload(string $path, mixed $value, string $code): void
    {
        $payload = WorkOrderIntegrationPayload::valid();
        data_set($payload, $path, $value);
        try {
            app(WorkOrderPayloadValidator::class)->validate($payload);
            $this->fail('Expected business rejection.');
        } catch (WorkOrderCreationRejected $exception) {
            $this->assertSame($code, $exception->errorCode);
        }
    }
}
