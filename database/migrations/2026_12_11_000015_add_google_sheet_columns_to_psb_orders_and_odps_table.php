<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('psb_orders', function (Blueprint $table): void {
            $table->string('gsheet_status', 20)->nullable()->index()->after('billing_error_log');
            $table->string('gsheet_tab_name', 100)->nullable()->after('gsheet_status');
            $table->string('gsheet_row_range', 80)->nullable()->after('gsheet_tab_name');
            $table->timestamp('gsheet_synced_at')->nullable()->after('gsheet_row_range');
            $table->text('gsheet_error_log')->nullable()->after('gsheet_synced_at');
        });

        Schema::table('odps', function (Blueprint $table): void {
            $table->string('google_spreadsheet_id', 128)->nullable()->after('last_seq');
            $table->string('google_sheet_tab_name', 100)->nullable()->after('google_spreadsheet_id');
        });
    }

    public function down(): void
    {
        Schema::table('psb_orders', function (Blueprint $table): void {
            $table->dropIndex(['gsheet_status']);
            $table->dropColumn([
                'gsheet_status',
                'gsheet_tab_name',
                'gsheet_row_range',
                'gsheet_synced_at',
                'gsheet_error_log',
            ]);
        });

        Schema::table('odps', function (Blueprint $table): void {
            $table->dropColumn([
                'google_spreadsheet_id',
                'google_sheet_tab_name',
            ]);
        });
    }
};
