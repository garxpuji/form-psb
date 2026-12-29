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
        Schema::table('psb_orders', function (Blueprint $table): void {
            // mac_address holds the sticker MAC. The WAN MAC seen by the router can differ from it.
            $table->string('wan_mac', 17)->nullable()->after('mac_address');
            $table->string('arp_status', 20)->nullable()->index();
            $table->string('arp_message', 255)->nullable();
            $table->timestamp('arp_locked_at')->nullable();
            $table->string('arp_ignored_mac', 17)->nullable();
            $table->timestamp('arp_ignored_until')->nullable();
        });

        // Lets mikrotik:lock-arp record the MAC of the ARP entries that already exist.
        DB::table('psb_orders')
            ->where('tipe_koneksi', 'static_ip')
            ->where('status_sync', 'success')
            ->whereNotNull('provisioned_router_id')
            ->whereNotNull('queue_name')
            ->update(['arp_status' => 'waiting']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('psb_orders', function (Blueprint $table): void {
            $table->dropIndex(['arp_status']);
            $table->dropColumn([
                'wan_mac', 'arp_status', 'arp_message', 'arp_locked_at', 'arp_ignored_mac', 'arp_ignored_until',
            ]);
        });
    }
};
