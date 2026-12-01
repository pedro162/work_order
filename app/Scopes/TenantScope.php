<?php

namespace App\Scopes;

use App\Application\Services\IntegrationTenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use RuntimeException;

class TenantScope implements Scope
{
    public static function tenantId(): int|string|null
    {
        return IntegrationTenantContext::current()
            ?? auth()->user()?->tenant_id;
    }

    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = self::tenantId();

        if ($tenantId === null) {
            throw new RuntimeException(
                'Tenant not identified for this operation.'
            );
        }

        $builder->where(
            $model->qualifyColumn('tenant_id'),
            $tenantId
        );
    }
}
