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
        Schema::create('ont_replacements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('psb_order_id')->constrained('psb_orders')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('old_identifier', 64);
            $table->string('new_identifier', 64);
            // WAN MAC that was locked on the router. It can differ from the sticker MAC in old_identifier.
            $table->string('old_router_mac', 17)->nullable();
            $table->string('old_brand', 100)->nullable();
            $table->string('new_brand', 100);
            $table->string('old_signal_ont', 50)->nullable();
            $table->string('new_signal_ont', 50);
            $table->string('old_photo')->nullable();
            $table->string('new_photo');
            $table->string('reason', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ont_replacements');
    }
};
