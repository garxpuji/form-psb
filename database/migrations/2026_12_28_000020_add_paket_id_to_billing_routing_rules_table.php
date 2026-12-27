<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('billing_routing_rules', function (Blueprint $table): void {
            // Null applies to every paket. Cascade, because nulling it would route all customers to this tenant.
            $table->foreignId('paket_id')
                ->nullable()
                ->after('router_id')
                ->constrained('pakets')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Without the column these rules would match every paket.
        DB::table('billing_routing_rules')->whereNotNull('paket_id')->delete();

        Schema::table('billing_routing_rules', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('paket_id');
        });
    }
};
