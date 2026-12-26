<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('billing_package_maps', function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->id();
            $table->foreignId('billing_tenant_id')
                ->constrained('billing_tenants')
                ->cascadeOnDelete();
            $table->foreignId('paket_id')
                ->constrained('pakets')
                ->cascadeOnDelete();
            // Null applies to every sales. Cascade, because nulling it would turn a sales override into the default.
            $table->foreignId('sales_id')
                ->nullable()
                ->constrained('sales')
                ->cascadeOnDelete();
            $table->string('package_name', 150);
            $table->timestamps();

            $table->unique(['billing_tenant_id', 'paket_id', 'sales_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_package_maps');
    }
};
