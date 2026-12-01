<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Services\Contracts\TenantExecutionContext;
use App\Application\Services\Contracts\WorkOrderCreationGateway;
use App\Application\Services\HandlerBasedWorkOrderCreationGateway;
use App\Application\Services\IntegrationTenantContext;
use Illuminate\Support\ServiceProvider;

final class WorkOrderIntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TenantExecutionContext::class, IntegrationTenantContext::class);
        $this->app->bind(WorkOrderCreationGateway::class, HandlerBasedWorkOrderCreationGateway::class);
    }
}
