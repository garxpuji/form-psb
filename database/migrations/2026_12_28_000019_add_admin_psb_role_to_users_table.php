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
        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', ['admin', 'admin_psb', 'teknisi', 'umum'])->default('teknisi')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The old enum has no equivalent role, so keep these accounts but block their login.
        DB::table('users')->where('role', 'admin_psb')->update(['role' => 'umum', 'is_active' => false]);

        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', ['admin', 'teknisi', 'umum'])->default('teknisi')->change();
        });
    }
};
