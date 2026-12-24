<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StorePsbOrderRequest;
use App\Jobs\SyncPsbOrderToGoogleSheetJob;
use App\Models\Odp;
use App\Models\Paket;
use App\Models\PsbOrder;
use App\Models\Sale;
use App\Models\User;
use App\Services\BillingTenantResolver;
use App\Services\KtpOcrService;
use App\Services\MikrotikProvisionerService;
use App\Services\PsbRoutingResolver;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PsbOrderController extends Controller
{
    public function create(
        Request $request,
        TelegramService $telegramService,
        PsbRoutingResolver $routingResolver,
        KtpOcrService $ktpOcrService
    ): View {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('telegramGroup');

        $targetGroup = null;
        try {
            $targetGroup = $telegramService->resolveTargetGroup($user);
        } catch (\Throwable) {
            $targetGroup = $user->telegramGroup;
        }

        $odps = Odp::query()
            ->orderBy('nama_odp')
            ->get();

        $pakets = Paket::query()
            ->orderBy('id')
            ->get();

        $salesList = Sale::query()
            ->with('ipRouter')
            ->orderBy('kode_sales_ip')
            ->get();

        return view('psb.create', [
            'user' => $user,
            'targetGroup' => $targetGroup,
            'isNonTeam' => $telegramService->isNonTeamUser($user),
            'odps' => $odps,
            'pakets' => $pakets,
            'salesList' => $salesList,
            'clientRoutingConfig' => $routingResolver->clientRoutingConfig(),
            'ktpOcrEnabled' => $ktpOcrService->isEnabled(),
        ]);
    }

    public function scanKtp(Request $request, KtpOcrService $ktpOcrService): JsonResponse
    {
        if (! $ktpOcrService->isEnabled()) {
            return response()->json([
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'Layanan scan KTP belum diaktifkan.',
            ], 503);
        }

        $request->validate([
            'foto_ktp_pelanggan' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
        ], [
            'foto_ktp_pelanggan.required' => 'Foto KTP wajib dipilih untuk dipindai.',
            'foto_ktp_pelanggan.image' => 'File KTP harus berupa gambar (JPG, PNG, atau WEBP).',
            'foto_ktp_pelanggan.max' => 'Ukuran foto KTP maksimal 10 MB.',
        ]);

        /** @var UploadedFile $photo */
        $photo = $request->file('foto_ktp_pelanggan');
        $result = $ktpOcrService->extractName($photo);

        return response()->json($result);
    }

    public function scanOnt(Request $request, KtpOcrService $ktpOcrService): JsonResponse
    {
        if (! $ktpOcrService->isEnabled()) {
            return response()->json([
                'ok' => false,
                'value' => null,
                'type' => null,
                'mac' => null,
                'sn' => null,
                'confidence' => 0.0,
                'message' => 'Layanan OCR ONT belum diaktifkan.',
            ], 503);
        }

        $validated = $request->validate([
            'foto_mac_ont' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'mode' => ['nullable', 'in:mac,sn,auto'],
        ], [
            'foto_mac_ont.required' => 'Foto stiker ONT wajib dipilih untuk dipindai.',
            'foto_mac_ont.image' => 'File foto stiker ONT harus berupa gambar (JPG, PNG, atau WEBP).',
            'foto_mac_ont.max' => 'Ukuran foto stiker ONT maksimal 10 MB.',
        ]);

        /** @var UploadedFile $photo */
        $photo = $request->file('foto_mac_ont');
        $mode = (string) ($validated['mode'] ?? 'auto');
        $result = $ktpOcrService->extractOntIdentifier($photo, $mode);

        return response()->json($result);
    }

    public function store(
        StorePsbOrderRequest $request,
        MikrotikProvisionerService $provisioner,
        TelegramService $telegramService,
        BillingTenantResolver $billingResolver
    ): RedirectResponse|JsonResponse {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();

        /** @var Odp $odp */
        $odp = Odp::findOrFail((int) $validated['odp_id']);
        $odpLabel = PsbOrder::formatOdpLabel($odp->nama_odp, (string) $validated['odp_detail']);

        $isUpgradeOdp = $odp->status_upgrade === 'upgrade';
        $deviceIdentifier = $isUpgradeOdp
            ? MikrotikProvisionerService::normalizeSerialNumber((string) $validated['mac_address'])
            : MikrotikProvisionerService::normalizeMacAddress((string) $validated['mac_address']);
        $identifierLabel = $isUpgradeOdp ? 'SN ONT' : 'MAC Address';
        $namaTeknisi = MikrotikProvisionerService::formatTechnicianName(
            $user->name,
            $validated['rekan_teknisi'] ?? null
        );
        $tipeKoneksi = $isUpgradeOdp ? 'pppoe' : 'static_ip';

        $submitLock = Cache::lock("psb-submit:{$user->id}:{$deviceIdentifier}", 30);
        if (! $submitLock->get()) {
            return $this->duplicateSubmissionResponse($request, "Order PSB dengan {$identifierLabel} ini sedang diproses. Tunggu beberapa detik sebelum mengirim ulang.");
        }

        try {
            $recentDuplicate = PsbOrder::query()
                ->where('user_id', $user->id)
                ->where('mac_address', $deviceIdentifier)
                ->where('created_at', '>=', now()->subSeconds(30))
                ->exists();

            if ($recentDuplicate) {
                return $this->duplicateSubmissionResponse($request, "Order PSB dengan {$identifierLabel} ini baru saja dikirim dalam 30 detik terakhir.");
            }

            $storageDir = 'psb-photos/'.now()->format('Y-m');
            $storedPaths = [];

            // Store customer documents & KTP strictly on the private local disk with EXIF stripped.
            try {
                foreach (array_keys(PsbOrder::PHOTO_FIELDS) as $photoField) {
                    $storedPaths[$photoField] = $this->storePrivateSanitizedPhoto($request->file($photoField), $storageDir);
                }

                $order = PsbOrder::create([
                    'user_id' => $user->id,
                    'nama_pelanggan' => trim((string) $validated['nama_pelanggan']),
                    'alamat' => trim((string) $validated['alamat']),
                    'shareloc' => trim((string) $validated['shareloc']),
                    'no_tlp' => trim((string) $validated['no_tlp']),
                    'odp_id' => $odp->id,
                    'odp_label' => $odpLabel,
                    'port' => (int) $validated['port'],
                    'paket_id' => (int) $validated['paket_id'],
                    'mac_address' => $deviceIdentifier,
                    'brand_router' => trim((string) $validated['brand_router']),
                    'jarak_kabel' => trim((string) $validated['jarak_kabel']),
                    'signal_odp' => trim((string) $validated['signal_odp']),
                    'signal_ont' => trim((string) $validated['signal_ont']),
                    'sales_id' => ! empty($validated['sales_id']) ? (int) $validated['sales_id'] : null,
                    'nama_teknisi' => $namaTeknisi,
                    'foto_mac_ont' => $storedPaths['foto_mac_ont'],
                    'foto_odp' => $storedPaths['foto_odp'],
                    'foto_kertas_registrasi' => $storedPaths['foto_kertas_registrasi'],
                    'foto_ktp_pelanggan' => $storedPaths['foto_ktp_pelanggan'],
                    'foto_rumah_pelanggan' => $storedPaths['foto_rumah_pelanggan'],
                    'tipe_koneksi' => $tipeKoneksi,
                    'hasil_poe_ip' => null,
                    'status_sync' => 'pending',
                    'error_log' => null,
                ]);
            } catch (\Throwable $e) {
                foreach ($storedPaths as $orphanPath) {
                    Storage::disk('local')->delete($orphanPath);
                }

                throw $e;
            }

            // Save order as failed if RouterOS is unreachable so NOC still receives the Telegram alert.
            try {
                $provisioned = $provisioner->provisionOrderWithContext($order);

                $order->update([
                    'hasil_poe_ip' => $provisioned['poe_ip'],
                    'provisioned_router_id' => $provisioned['router_id'],
                    'queue_name' => $provisioned['queue_name'],
                    'status_sync' => 'success',
                    'error_log' => null,
                ]);

                $billingResolver->queueOrderIfMatched($order);
                SyncPsbOrderToGoogleSheetJob::queueOrderIfEnabled($order);
            } catch (\Throwable $e) {
                Log::warning('MikroTik auto-provisioning gagal saat submit PSB.', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);

                $order->update([
                    'hasil_poe_ip' => null,
                    'provisioned_router_id' => null,
                    'queue_name' => null,
                    'status_sync' => 'failed',
                    'error_log' => Str::limit($e->getMessage(), 1000),
                ]);
            }
        } finally {
            $submitLock->release();
        }

        $order->load(['odp', 'paket', 'sales', 'user.telegramGroup']);

        $telegramSent = $telegramService->sendPsbReport($order, $user);

        $psbResult = [
            'order_id' => $order->id,
            'status_sync' => $order->status_sync,
            'tipe_koneksi' => $order->tipe_koneksi,
            'hasil_poe_ip' => $order->status_sync === 'success'
                ? $order->hasil_poe_ip
                : TelegramService::FAILED_POE_IP_LABEL,
            'raw_poe_ip' => $order->hasil_poe_ip,
            'nama_pelanggan' => $order->nama_pelanggan,
            'shareloc' => $order->shareloc,
            'odp_nama' => $order->displayOdpName(),
            'port' => $order->port,
            'paket_nama' => $order->paket?->nama_paket,
            'mac_address' => $order->mac_address,
            'sales_kode' => $order->sales?->kode_sales_ip ?? 'TANPA SALES',
            'nama_teknisi' => $order->nama_teknisi,
            // Hide raw internal infrastructure errors from non-admin technicians.
            'error_log' => $user->isAdmin() ? $order->error_log : null,
            'telegram_sent' => $telegramSent,
        ];

        if ($request->wantsJson()) {
            $request->session()->flash('psb_result', $psbResult);

            return response()->json([
                'ok' => true,
                'redirect' => route('psb.create'),
            ]);
        }

        return redirect()
            ->route('psb.create')
            ->with('psb_result', $psbResult);
    }

    private function duplicateSubmissionResponse(StorePsbOrderRequest $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json([
                'ok' => false,
                'message' => $message,
            ], 409);
        }

        return redirect()
            ->route('psb.create')
            ->with('error', $message);
    }

    private function storePrivateSanitizedPhoto(UploadedFile $file, string $storageDir): string
    {
        $realPath = $file->getRealPath();

        if ($realPath !== false && function_exists('imagecreatefromstring')) {
            $imageInfo = @getimagesize($realPath);
            $width = is_array($imageInfo) ? (int) ($imageInfo[0] ?? 0) : 0;
            $height = is_array($imageInfo) ? (int) ($imageInfo[1] ?? 0) : 0;

            // Cap GD pixel decode to 4096x4096 to keep uncompressed buffers inside typical PHP-FPM memory limits.
            if ($width > 0 && $height > 0 && $width <= 4096 && $height <= 4096) {
                $rawBytes = @file_get_contents($realPath);
                $image = $rawBytes !== false ? @imagecreatefromstring($rawBytes) : false;

                if ($image !== false) {
                    $maxSide = 2048;
                    if ($width > $maxSide || $height > $maxSide) {
                        $scale = $maxSide / max($width, $height);
                        $newWidth = max(1, (int) round($width * $scale));
                        $newHeight = max(1, (int) round($height * $scale));
                        $resized = imagecreatetruecolor($newWidth, $newHeight);

                        if ($resized !== false) {
                            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                            $image = $resized;
                        }
                    }

                    ob_start();
                    $encoded = @imagejpeg($image, null, 85);
                    $cleanBytes = ob_get_clean();

                    if ($encoded && is_string($cleanBytes) && $cleanBytes !== '') {
                        $filename = $storageDir.'/'.Str::ulid()->toBase32().'.jpg';
                        Storage::disk('local')->put($filename, $cleanBytes);

                        return $filename;
                    }
                }
            }
        }

        return (string) $file->store($storageDir, 'local');
    }
}
