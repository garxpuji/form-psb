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
            $table->index('created_at', 'psb_orders_created_at_idx');
            $table->index(['status_sync', 'created_at'], 'psb_orders_status_created_idx');
            $table->index(['tipe_koneksi', 'created_at'], 'psb_orders_koneksi_created_idx');
            $table->index(['sales_id', 'created_at'], 'psb_orders_sales_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('psb_orders', function (Blueprint $table): void {
            $table->dropIndex('psb_orders_created_at_idx');
            $table->dropIndex('psb_orders_status_created_idx');
            $table->dropIndex('psb_orders_koneksi_created_idx');
            $table->dropIndex('psb_orders_sales_created_idx');
        });
    }
};
