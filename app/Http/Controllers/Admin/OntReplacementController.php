<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReplaceOntRequest;
use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\PsbOrder;
use App\Services\ArpLockService;
use App\Support\AuditLogger;
use App\Support\PsbPhotoStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class OntReplacementController extends Controller
{
    /**
     * Replace the ONT of an existing order without creating a second customer.
     */
    public function __invoke(
        ReplaceOntRequest $request,
        PsbOrder $order,
        ArpLockService $arpLock
    ): RedirectResponse {
        // Shared with the provisioning retry and mikrotik:lock-arp.
        $lock = Cache::lock("psb-retry-order-{$order->id}", 60);
        if (! $lock->get()) {
            return back()->with('error', "Order PSB #{$order->id} sedang diproses. Tunggu beberapa detik lalu coba lagi.");
        }

        try {
            $order->refresh();
            $oldIdentifier = (string) $order->mac_address;
            $newIdentifier = $request->newIdentifier();
            $label = $order->deviceIdentifierLabel();

            if (! in_array($order->status_sync, ['success', 'failed'], true)) {
                return back()->with('error', "Order PSB #{$order->id} belum selesai diproses ke MikroTik. Jalankan Retry dulu, lalu ganti ONT.");
            }

            if (strcasecmp($oldIdentifier, $newIdentifier) === 0) {
                return back()->with('error', "ONT order PSB #{$order->id} sudah memakai {$label} tersebut.");
            }

            /** @var UploadedFile $photo */
            $photo = $request->file('foto_mac_ont');
            $newPhoto = PsbPhotoStorage::store($photo, 'psb-photos/'.now()->format('Y-m'));
            $isLiveStatic = $order->status_sync === 'success' && ! $order->usesSerialNumber();
            $previousRouterMac = null;

            try {
                if ($isLiveStatic) {
                    $previousRouterMac = $arpLock->release($order);
                }

                DB::transaction(function () use ($request, $order, $oldIdentifier, $newIdentifier, $newPhoto, $previousRouterMac, $isLiveStatic): void {
                    $order->ontReplacements()->create([
                        'user_id' => $request->user()?->id,
                        'old_identifier' => $oldIdentifier,
                        'new_identifier' => $newIdentifier,
                        'old_router_mac' => $previousRouterMac,
                        'old_brand' => $order->brand_router,
                        'new_brand' => trim((string) $request->validated('brand_router')),
                        'old_signal_ont' => $order->signal_ont,
                        'new_signal_ont' => trim((string) $request->validated('signal_ont')),
                        'old_photo' => $order->foto_mac_ont,
                        'new_photo' => $newPhoto,
                        'reason' => $request->validated('alasan'),
                    ]);

                    $order->update([
                        'mac_address' => $newIdentifier,
                        'brand_router' => trim((string) $request->validated('brand_router')),
                        'signal_ont' => trim((string) $request->validated('signal_ont')),
                        'foto_mac_ont' => $newPhoto,
                    ]);

                    if ($isLiveStatic) {
                        $order->update([
                            'wan_mac' => null,
                            'arp_status' => PsbOrder::ARP_STATUS_WAITING,
                            'arp_message' => null,
                            'arp_locked_at' => null,
                            'arp_ignored_mac' => $previousRouterMac ?? $order->arp_ignored_mac,
                            'arp_ignored_until' => now()->addHours(ArpLockService::IGNORE_OLD_MAC_HOURS),
                        ]);
                    }
                });
            } catch (Throwable $e) {
                Storage::disk('local')->delete($newPhoto);
                $message = "Ganti ONT order PSB #{$order->id} gagal: {$e->getMessage()}";

                if ($previousRouterMac !== null) {
                    $message = $this->restoreRouter($arpLock, $order, $previousRouterMac);
                }

                Log::warning('Ganti ONT gagal.', ['order_id' => $order->id, 'error' => $e->getMessage()]);

                return back()->with('error', $message);
            }

            AuditLogger::record('psb_orders.ont_replaced', [
                'order_id' => $order->id,
                'old_identifier' => $oldIdentifier,
                'new_identifier' => $newIdentifier,
                'old_router_mac' => $previousRouterMac,
            ], $request);

            if ($order->status_sync === 'success' && (bool) config('services.google_sheets.enabled', false)) {
                SyncPsbOrderToGoogleSheetJob::queueOrderIfEnabled($order);
            }

            return back()->with('success', $this->successMessage($order, $label, $newIdentifier));
        } finally {
            $lock->release();
        }
    }

    private function restoreRouter(ArpLockService $arpLock, PsbOrder $order, string $previousMac): string
    {
        try {
            $arpLock->restore($order, $previousMac);

            return "Ganti ONT order PSB #{$order->id} gagal disimpan. ARP di MikroTik sudah dikembalikan ke {$previousMac}.";
        } catch (Throwable $e) {
            Log::error('ARP gagal dikembalikan setelah ganti ONT gagal.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return "Ganti ONT order PSB #{$order->id} gagal disimpan, dan ARP di MikroTik terlanjur dilepas. Kunci lagi ARP {$order->hasil_poe_ip} ke {$previousMac} di Winbox.";
        }
    }

    private function successMessage(PsbOrder $order, string $label, string $newIdentifier): string
    {
        $parts = ["ONT order PSB #{$order->id} diganti ke {$label} {$newIdentifier}."];

        if ($order->status_sync === 'failed') {
            $parts[] = 'Order ini belum masuk MikroTik, jadi lanjutkan dengan Retry.';
        } elseif ($order->usesSerialNumber()) {
            $parts[] = 'MikroTik tidak perlu diubah. Daftarkan SN baru di OLT dan isi username serta password PPPoE yang sama di ONT baru.';
        } else {
            $parts[] = "Kunci ARP {$order->hasil_poe_ip} sudah dilepas. Setelah ONT baru online di IP itu, MAC WAN-nya dibaca dan dikunci otomatis.";
        }

        if ($order->billing_status === PsbOrder::BILLING_STATUS_SUCCESS) {
            $parts[] = "Perbarui juga {$label} di keterangan pelanggan {$order->billing_customer_id} di billing {$order->billingTenant?->code}.";
        }

        return implode(' ', $parts);
    }
}
