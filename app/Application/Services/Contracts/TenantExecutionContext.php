<?php

declare(strict_types=1);

namespace App\Application\Services\Contracts;

interface TenantExecutionContext
{
    public function run(int $tenantId, callable $operation): mixed;
}
