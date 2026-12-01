<?php

namespace App\Traits;

use App\Scopes\TenantScope;
use RuntimeException;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function ($model): void {
            $tenantId = TenantScope::tenantId();

            if ($tenantId === null) {
                throw new RuntimeException(
                    'Tenant not identified for this operation.'
                );
            }

            if (
                $model->tenant_id !== null
                && (string) $model->tenant_id !== (string) $tenantId
            ) {
                throw new RuntimeException(
                    'Tenant mismatch.'
                );
            }

            $model->tenant_id = $tenantId;
        });
    }
}
