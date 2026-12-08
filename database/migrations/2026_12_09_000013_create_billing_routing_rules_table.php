<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('billing_routing_rules', function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->id();
            $table->foreignId('billing_tenant_id')
                ->constrained('billing_tenants')
                ->cascadeOnDelete();
            $table->foreignId('sales_id')
                ->nullable()
                ->constrained('sales')
                ->nullOnDelete();
            $table->boolean('match_tanpa_sales')->default(false);
            $table->foreignId('router_id')
                ->nullable()
                ->constrained('routers')
                ->nullOnDelete();
            $table->enum('odp_status', ['any', 'upgrade', 'belum_upgrade'])->default('any');
            $table->string('odp_prefix', 50)->nullable();
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['is_active', 'priority']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_routing_rules');
    }
};
