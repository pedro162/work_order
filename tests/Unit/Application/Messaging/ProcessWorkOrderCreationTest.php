<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Application\Messaging\IntegrationEvent;
use App\Application\Services\Contracts\WorkOrderCreationGateway;
use App\Application\Services\IntegrationTenantContext;
use App\Application\Services\ProcessWorkOrderCreationService;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\WorkOrderIntegrationPayload;
use Tests\TestCase;

final class ProcessWorkOrderCreationTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantId = (int) Tenant::factory()->create()->getKey();
        DB::table('integration_tenant_mappings')->insert([
            'producer' => 'erp_api',
            'external_tenant_id' => 'external-1',
            'local_tenant_id' => $this->tenantId,
        ]);

        config([
            'work_order_messaging.allowed_producers' => [
                'erp_api'
            ]
        ]);
    }

    public function testCreatesAggregateAndOutboxOnlyOnce(): void
    {
        $event = $this->event();
        $service = app(ProcessWorkOrderCreationService::class);
        $this->assertTrue($service->process($event));
        $this->assertFalse($service->process($event));
        $this->assertFalse($service->process($this->event($event->payload, $event->correlationId)));
        foreach (['people', 'addresses', 'work_orders', 'work_order_items', 'work_order_installments'] as $table) {
            $this->assertDatabaseCount($table, 1);
            $this->assertDatabaseHas($table, ['tenant_id' => $this->tenantId]);
        }
        $this->assertDatabaseHas('integration_work_order_requests', ['status' => 'COMPLETED']);
        $this->assertDatabaseCount('integration_outbox', 1);
        $result = IntegrationEvent::fromJson(DB::table('integration_outbox')->value('body'));
        $this->assertSame('work_order.created', $result->eventType);
        $this->assertSame($event->correlationId, $result->correlationId);
        $this->assertNull(IntegrationTenantContext::current());
    }

    public function testRejectsInvalidTotalWithoutDomainWrites(): void
    {
        $payload = WorkOrderIntegrationPayload::valid();
        $payload['work_order']['installments'][0]['amount_cents'] = 1;
        $event = $this->event($payload);
        $service = app(ProcessWorkOrderCreationService::class);
        $this->assertTrue($service->process($event));
        $this->assertFalse($service->process($event));
        $this->assertDatabaseCount('work_orders', 0);
        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseHas(
            'integration_work_order_requests',
            [
                'status' => 'REJECTED',
                'error_code' => 'INVALID_INSTALLMENTS_TOTAL'
            ]
        );
        $this->assertDatabaseCount('integration_outbox', 1);
    }

    public function testRollsBackOnTechnicalFailure(): void
    {
        $this->mock(WorkOrderCreationGateway::class)
            ->shouldReceive('create')
            ->once()
            ->andReturnUsing(function (): int {
                DB::table('people')->insert([
                    'first_name' => 'Temporary',
                    'tenant_id' => $this->tenantId
                ]);

                throw new RuntimeException('Technical failure');
            });

        try {
            app(ProcessWorkOrderCreationService::class)
                ->process($this->event());
            $this->fail('Expected technical failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Technical failure',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseCount('integration_work_order_requests', 0);
        $this->assertDatabaseCount('integration_outbox', 0);
        $this->assertNull(IntegrationTenantContext::current());
    }

    public function testRejectsUnknownTenant(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(ProcessWorkOrderCreationService::class)
            ->process($this->event(tenant: 'unknown'));
    }

    private function event(
        ?array $payload = null,
        ?string $correlation = null,
        string $tenant = 'external-1'
    ): IntegrationEvent {
        return new IntegrationEvent(
            (string) Str::uuid(),
            'work_order.create_requested',
            1,
            now()->toIso8601String(),
            'erp_api',
            $tenant,
            $payload ?? WorkOrderIntegrationPayload::valid(),
            $correlation ?? (string) Str::uuid()
        );
    }
}
