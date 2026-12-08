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
        Schema::create('billing_tenants', function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->id();
            $table->string('code', 120)->unique();
            $table->string('name', 150);
            $table->string('base_url', 255);
            $table->string('endpoint_path', 120)->default('/api/psb/customers');
            $table->string('health_path', 120)->default('/api/psb/health');
            $table->text('api_secret');
            $table->unsignedSmallInteger('timeout_seconds')->default(10);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_health_check_at')->nullable();
            $table->string('last_health_status', 30)->nullable();
            $table->string('last_health_message', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_tenants');
    }
};
