<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\Services\Contracts\TenantExecutionContext;
use RuntimeException;

final class IntegrationTenantContext implements TenantExecutionContext
{
    private static ?int $tenantId = null;

    public static function current(): ?int
    {
        return self::$tenantId;
    }

    public function run(int $tenantId, callable $operation): mixed
    {
        if (!app()->runningInConsole() || $tenantId < 1 || self::$tenantId !== null) {
            throw new RuntimeException('Invalid integration tenant context.');
        }
        self::$tenantId = $tenantId;
        try {
            return $operation();
        } finally {
            self::$tenantId = null;
        }
    }
}
