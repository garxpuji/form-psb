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
        Schema::table('psb_orders', function (Blueprint $table): void {
            $table->foreignId('provisioned_router_id')
                ->nullable()
                ->after('hasil_poe_ip')
                ->constrained('routers')
                ->nullOnDelete();
            $table->string('queue_name', 150)
                ->nullable()
                ->after('provisioned_router_id');
            $table->foreignId('billing_tenant_id')
                ->nullable()
                ->after('error_log')
                ->constrained('billing_tenants')
                ->nullOnDelete();
            $table->string('billing_status', 20)
                ->default('skipped')
                ->after('billing_tenant_id')
                ->index();
            $table->string('billing_customer_id', 50)
                ->nullable()
                ->after('billing_status');
            $table->timestamp('billing_synced_at')
                ->nullable()
                ->after('billing_customer_id');
            $table->text('billing_error_log')
                ->nullable()
                ->after('billing_synced_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('psb_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('billing_tenant_id');
            $table->dropConstrainedForeignId('provisioned_router_id');
            $table->dropColumn([
                'queue_name',
                'billing_status',
                'billing_customer_id',
                'billing_synced_at',
                'billing_error_log',
            ]);
        });
    }
};
