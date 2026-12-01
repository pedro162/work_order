<?php

declare(strict_types=1);

namespace App\Application\Services\Contracts;

interface WorkOrderCreationGateway
{
    public function create(array $payload): int;
}
