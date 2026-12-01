<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('integration_work_order_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('producer', 100);
            $table->string('external_tenant_id', 100);
            $table->string('request_id', 100);
            $table->foreignId('local_tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('correlation_id');
            $table->char('payload_hash', 64);
            $table->string('status', 20);
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->restrictOnDelete();
            $table->string('error_code', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['producer', 'external_tenant_id', 'request_id'], 'integration_work_order_identity_unique');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('integration_work_order_requests');
    }
};
