<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BillingPackageMap;
use App\Models\BillingTenant;
use App\Models\PsbOrder;
use App\Support\SsrfHostValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class Ci3BillingClient
{
    /**
     * Validate tenant base URL against SSRF targets (loopback, link-local metadata, invalid schemes/hosts).
     * Returns an Indonesian error message if invalid, or null if valid.
     */
    public static function validateTenantUrl(string $rawUrl): ?string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return 'URL tenant billing wajib diisi.';
        }

        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return 'Format URL tenant billing tidak valid.';
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $allowHttpLocal = app()->environment(['local', 'testing'])
            && (bool) config('services.billing.allow_http_in_local', true);

        if ($scheme !== 'https' && ! ($allowHttpLocal && $scheme === 'http')) {
            return 'URL tenant billing wajib menggunakan protokol HTTPS.';
        }

        if (isset($parsed['user']) || isset($parsed['pass'])) {
            return 'URL tenant billing tidak boleh menyertakan kredensial user/password.';
        }

        $host = strtolower(trim((string) ($parsed['host'] ?? '')));
        if ($host === '') {
            return 'Host domain tenant billing tidak ditemukan pada URL.';
        }

        return SsrfHostValidator::validateHost($host, 'tenant billing');
    }

    /**
     * Compute the HMAC-SHA256 signature verified by CI3 Psb_sync.
     */
    public static function buildSignature(string $secret, int $timestamp, string $rawBody): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
    }

    public static function formatCompactOdpTag(?string $odpName): string
    {
        $compact = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $odpName))) ?? '';

        if ($compact === '') {
            return '';
        }

        // Strip leading zeros after letters (GSMA01 -> GSMA1) while keeping trailing zeros (GSMA10).
        return preg_replace('/(?<=[A-Z])0+(?=[1-9])/', '', $compact) ?? $compact;
    }

    public static function formatBillingCustomerName(string $rawName, ?string $odpName): string
    {
        $cleanName = preg_replace('/\s+/', ' ', trim($rawName)) ?? trim($rawName);

        if ($cleanName === '' || ! (bool) config('services.billing.append_odp_to_customer_name', true)) {
            return $cleanName;
        }

        $rawOdp = trim((string) $odpName);
        if ($rawOdp === '') {
            return $cleanName;
        }

        $format = strtolower(trim((string) config('services.billing.odp_name_format', 'compact')));
        $compactTag = self::formatCompactOdpTag($rawOdp);
        $tag = $format === 'raw' ? strtoupper($rawOdp) : $compactTag;

        if ($tag === '') {
            return $cleanName;
        }

        // Avoid appending a duplicate tag when the technician already typed it in parentheses.
        if (preg_match_all('/\(([^)]+)\)/', $cleanName, $matches) > 0) {
            foreach ($matches[1] as $existingTag) {
                $existingCompact = self::formatCompactOdpTag($existingTag);
                if (
                    strcasecmp(trim($existingTag), $rawOdp) === 0
                    || ($compactTag !== '' && $existingCompact === $compactTag)
                ) {
                    return $cleanName;
                }
            }
        }

        return "{$cleanName} ({$tag})";
    }

    /**
     * Build the minimal JSON payload sent to CI3 (without KTP or installation photos).
     *
     * @return array<string, mixed>
     */
    public function buildCustomerPayload(PsbOrder $order, BillingTenant $tenant): array
    {
        $order->loadMissing(['odp', 'paket', 'sales', 'provisionedRouter', 'ipSlot']);

        $odpStatus = $order->odp?->status_upgrade
            ?? ($order->tipe_koneksi === 'pppoe' ? 'upgrade' : 'belum_upgrade');

        $isPppoe = $odpStatus === 'upgrade';
        $modeUser = $isPppoe ? 'PPPOE' : 'Static';

        if ($isPppoe) {
            $userMikrotik = trim((string) $order->hasil_poe_ip);
            if ($userMikrotik === '') {
                throw new RuntimeException('Username PPPoE belum tersedia pada order PSB ini.');
            }
            $userProfile = trim((string) ($order->paket?->pppoe_profile ?? ''));
            $ipAddress = '';
        } else {
            $userMikrotik = trim((string) ($order->queue_name ?: $order->ipSlot?->queue_name ?: ''));
            if ($userMikrotik === '') {
                throw new RuntimeException('Nama Simple Queue belum tersedia untuk order Static IP ini.');
            }
            $userProfile = '';
            $ipAddress = trim((string) $order->hasil_poe_ip);
        }

        $localPackageName = trim((string) $order->paket?->nama_paket);
        $billingPackageName = BillingPackageMap::resolveName($tenant->id, (int) $order->paket_id, $order->sales_id);

        // CI3 falls back to matching by speed, which can silently pick a package with the wrong price.
        if ($billingPackageName === null) {
            throw new RuntimeException(
                "Paket \"{$localPackageName}\" belum dipetakan untuk billing {$tenant->code}. Isi di menu Paket billing, lalu kirim ulang."
            );
        }

        return [
            'external_psb_id' => (int) $order->id,
            'customer' => [
                'name' => self::formatBillingCustomerName((string) $order->nama_pelanggan, $order->odp_label ?: $order->odp?->nama_odp),
                'phone' => trim((string) $order->no_tlp),
                'address' => trim((string) $order->alamat),
                'shareloc' => trim((string) $order->shareloc),
            ],
            'network' => [
                'odp_status' => $odpStatus,
                'mode_user' => $modeUser,
                'user_mikrotik' => $userMikrotik,
                'user_profile' => $userProfile,
                'ip_address' => $ipAddress,
                'router_name' => trim((string) ($order->provisionedRouter?->nama_router ?? '')),
                'router_ip' => trim((string) ($order->provisionedRouter?->ip_host ?? '')),
                'odp_name' => trim((string) ($order->odp_label ?: $order->odp?->nama_odp ?? '')),
                'odp_code' => trim((string) ($order->odp?->kode_odp ?? '')),
                'odp_port' => (int) $order->port,
                'mac_address' => trim((string) $order->mac_address),
            ],
            'package' => [
                'name' => $billingPackageName,
                'pppoe_profile' => trim((string) ($order->paket?->pppoe_profile ?? '')),
                'queue_max_limit' => trim((string) ($order->paket?->queue_max_limit ?? '')),
            ],
            'meta' => [
                'sales_name' => trim((string) ($order->sales?->nama_sales ?? 'Tanpa Sales')),
                'sales_code_ip' => trim((string) ($order->sales?->kode_sales_ip ?? '')),
                'sales_code_pppoe' => trim((string) ($order->sales?->kode_sales_pppoe ?? '')),
                'technician_name' => trim((string) $order->nama_teknisi),
                'installed_at' => ($order->created_at ?? now())->timezone((string) config('services.billing.timezone', 'Asia/Jakarta'))->format('Y-m-d'),
            ],
        ];
    }

    /**
     * Send a provisioned PSB order to the target CI3 billing tenant.
     *
     * @return array{ok: bool, permanent: bool, http_status: int, no_services: ?string, idempotent: bool, message: string}
     */
    public function syncCustomer(BillingTenant $tenant, PsbOrder $order): array
    {
        $urlError = self::validateTenantUrl($tenant->base_url);
        if ($urlError !== null) {
            return [
                'ok' => false,
                'permanent' => true,
                'http_status' => 0,
                'no_services' => null,
                'idempotent' => false,
                'message' => $urlError,
            ];
        }

        try {
            $payload = $this->buildCustomerPayload($order, $tenant);
        } catch (RuntimeException $e) {
            return [
                'ok' => false,
                'permanent' => true,
                'http_status' => 0,
                'no_services' => null,
                'idempotent' => false,
                'message' => $e->getMessage(),
            ];
        }

        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $timestamp = now()->timestamp;
        $signature = self::buildSignature((string) $tenant->api_secret, $timestamp, $rawBody);
        $timeout = max(3, min(60, (int) ($tenant->timeout_seconds ?: config('services.billing.timeout', 10))));

        try {
            $response = $this->newHttpClient($timeout)
                ->withHeaders([
                    'X-PSB-Tenant' => $tenant->code,
                    'X-PSB-Timestamp' => (string) $timestamp,
                    'X-PSB-Idempotency-Key' => 'psb-order-'.$order->id,
                    'X-PSB-Signature' => $signature,
                ])
                ->withBody($rawBody, 'application/json')
                ->post($tenant->customerEndpointUrl());
        } catch (ConnectionException $e) {
            return [
                'ok' => false,
                'permanent' => false,
                'http_status' => 0,
                'no_services' => null,
                'idempotent' => false,
                'message' => 'Gagal terhubung ke billing '.$tenant->code.': '.Str::limit($e->getMessage(), 300),
            ];
        }

        $httpStatus = $response->status();
        $json = $response->json();
        $data = is_array($json) ? $json : [];

        if (in_array($httpStatus, [200, 201], true) && ($data['status'] ?? false) === true) {
            $noServices = trim((string) ($data['no_services'] ?? ($data['data']['no_services'] ?? '')));

            if ($noServices !== '') {
                return [
                    'ok' => true,
                    'permanent' => false,
                    'http_status' => $httpStatus,
                    'no_services' => $noServices,
                    'idempotent' => (bool) ($data['idempotent'] ?? ($data['data']['idempotent'] ?? false)),
                    'message' => trim((string) ($data['message'] ?? 'Pelanggan berhasil disinkronkan.')),
                ];
            }
        }

        $remoteMessage = trim((string) ($data['message'] ?? ''));
        if ($remoteMessage === '') {
            $remoteMessage = 'Billing mengembalikan HTTP '.$httpStatus.' dengan respons tidak valid.';
        }

        $isPermanent = in_array($httpStatus, [400, 401, 403, 404, 405, 409, 422], true);

        return [
            'ok' => false,
            'permanent' => $isPermanent,
            'http_status' => $httpStatus,
            'no_services' => null,
            'idempotent' => false,
            'message' => Str::limit($remoteMessage, 500),
        ];
    }

    /**
     * Check connectivity and HMAC authentication against a CI3 billing tenant's health endpoint.
     *
     * @return array{ok: bool, http_status: int, message: string, data: array<string, mixed>}
     */
    public function checkHealth(BillingTenant $tenant, bool $persistResult = true): array
    {
        $urlError = self::validateTenantUrl($tenant->base_url);
        if ($urlError !== null) {
            if ($persistResult) {
                $tenant->update([
                    'last_health_check_at' => now(),
                    'last_health_status' => 'unhealthy',
                    'last_health_message' => Str::limit($urlError, 255),
                ]);
            }

            return [
                'ok' => false,
                'http_status' => 0,
                'message' => $urlError,
                'data' => [],
            ];
        }

        $timestamp = now()->timestamp;
        $signature = self::buildSignature((string) $tenant->api_secret, $timestamp, '');
        $timeout = max(3, min(30, (int) ($tenant->timeout_seconds ?: config('services.billing.timeout', 10))));

        try {
            $response = $this->newHttpClient($timeout)
                ->withHeaders([
                    'X-PSB-Tenant' => $tenant->code,
                    'X-PSB-Timestamp' => (string) $timestamp,
                    'X-PSB-Signature' => $signature,
                ])
                ->get($tenant->healthEndpointUrl());
        } catch (ConnectionException $e) {
            $msg = 'Koneksi timeout atau ditolak oleh server billing.';

            if ($persistResult) {
                $tenant->update([
                    'last_health_check_at' => now(),
                    'last_health_status' => 'unhealthy',
                    'last_health_message' => $msg,
                ]);
            }

            return [
                'ok' => false,
                'http_status' => 0,
                'message' => $msg,
                'data' => [],
            ];
        }

        $httpStatus = $response->status();
        $json = $response->json();
        $data = is_array($json) ? $json : [];

        if ($httpStatus === 200 && ($data['status'] ?? false) === true) {
            $packages = isset($data['active_packages']) ? (int) $data['active_packages'] : null;
            $routers = isset($data['routers']) ? (int) $data['routers'] : null;
            $summary = 'Terhubung & terautentikasi';
            if ($packages !== null && $routers !== null) {
                $summary .= " ({$routers} router, {$packages} paket aktif)";
            }

            if ($persistResult) {
                $tenant->update([
                    'last_health_check_at' => now(),
                    'last_health_status' => 'healthy',
                    'last_health_message' => Str::limit($summary, 255),
                ]);
            }

            return [
                'ok' => true,
                'http_status' => 200,
                'message' => $summary,
                'data' => $data,
            ];
        }

        $msg = trim((string) ($data['message'] ?? ''));
        if ($msg === '') {
            $msg = "Endpoint health mengembalikan HTTP {$httpStatus}.";
        }

        if ($persistResult) {
            $tenant->update([
                'last_health_check_at' => now(),
                'last_health_status' => 'unhealthy',
                'last_health_message' => Str::limit($msg, 255),
            ]);
        }

        return [
            'ok' => false,
            'http_status' => $httpStatus,
            'message' => $msg,
            'data' => $data,
        ];
    }

    /**
     * Check health for multiple active billing tenants concurrently in small HTTP pools.
     * Runs immediately (no queue worker required) and completes ~60 tenants in a few seconds.
     *
     * @param  Collection<int, BillingTenant>  $tenants
     * @return array{healthy: int, unhealthy: int, total: int}
     */
    public function checkHealthBatch(Collection $tenants, bool $persistResult = true, int $chunkSize = 15): array
    {
        $healthy = 0;
        $unhealthy = 0;
        $validTenants = [];

        foreach ($tenants as $tenant) {
            $urlError = self::validateTenantUrl($tenant->base_url);
            if ($urlError !== null) {
                if ($persistResult) {
                    $tenant->update([
                        'last_health_check_at' => now(),
                        'last_health_status' => 'unhealthy',
                        'last_health_message' => Str::limit($urlError, 255),
                    ]);
                }
                $unhealthy++;

                continue;
            }

            $validTenants[] = $tenant;
        }

        $caBundle = trim((string) config('services.billing.ca_bundle', ''));
        $verifyOption = ($caBundle !== '' && is_file($caBundle)) ? $caBundle : null;

        foreach (array_chunk($validTenants, max(1, $chunkSize)) as $chunk) {
            $timestamp = now()->timestamp;

            $responses = Http::pool(function (Pool $pool) use ($chunk, $timestamp, $verifyOption): array {
                $requests = [];

                foreach ($chunk as $tenant) {
                    $timeout = max(3, min(8, (int) ($tenant->timeout_seconds ?: config('services.billing.timeout', 10))));
                    $signature = self::buildSignature((string) $tenant->api_secret, $timestamp, '');

                    $pending = $pool->as((string) $tenant->id)
                        ->timeout($timeout)
                        ->connectTimeout(min($timeout, 4))
                        ->withoutRedirecting()
                        ->acceptJson()
                        ->withHeaders([
                            'X-PSB-Tenant' => $tenant->code,
                            'X-PSB-Timestamp' => (string) $timestamp,
                            'X-PSB-Signature' => $signature,
                        ]);

                    if ($verifyOption !== null) {
                        $pending = $pending->withOptions(['verify' => $verifyOption]);
                    }

                    $requests[] = $pending->get($tenant->healthEndpointUrl());
                }

                return $requests;
            });

            foreach ($chunk as $tenant) {
                $resp = $responses[(string) $tenant->id] ?? null;

                if ($resp instanceof Response) {
                    $httpStatus = $resp->status();
                    $json = $resp->json();
                    $data = is_array($json) ? $json : [];

                    if ($httpStatus === 200 && ($data['status'] ?? false) === true) {
                        $packages = isset($data['active_packages']) ? (int) $data['active_packages'] : null;
                        $routers = isset($data['routers']) ? (int) $data['routers'] : null;
                        $summary = 'Terhubung & terautentikasi';
                        if ($packages !== null && $routers !== null) {
                            $summary .= " ({$routers} router, {$packages} paket aktif)";
                        }

                        if ($persistResult) {
                            $tenant->update([
                                'last_health_check_at' => now(),
                                'last_health_status' => 'healthy',
                                'last_health_message' => Str::limit($summary, 255),
                            ]);
                        }
                        $healthy++;

                        continue;
                    }

                    $msg = trim((string) ($data['message'] ?? ''));
                    if ($msg === '') {
                        $msg = "Endpoint health mengembalikan HTTP {$httpStatus}.";
                    }

                    if ($persistResult) {
                        $tenant->update([
                            'last_health_check_at' => now(),
                            'last_health_status' => 'unhealthy',
                            'last_health_message' => Str::limit($msg, 255),
                        ]);
                    }
                    $unhealthy++;

                    continue;
                }

                $msg = ($resp instanceof Throwable)
                    ? 'Koneksi timeout atau ditolak oleh server billing.'
                    : 'Tidak ada respon dari server billing.';

                if ($persistResult) {
                    $tenant->update([
                        'last_health_check_at' => now(),
                        'last_health_status' => 'unhealthy',
                        'last_health_message' => $msg,
                    ]);
                }
                $unhealthy++;
            }
        }

        return [
            'healthy' => $healthy,
            'unhealthy' => $unhealthy,
            'total' => $tenants->count(),
        ];
    }

    private function newHttpClient(int $timeout): PendingRequest
    {
        $client = Http::timeout($timeout)
            ->connectTimeout(min($timeout, 5))
            ->withoutRedirecting()
            ->acceptJson();

        $caBundle = trim((string) config('services.billing.ca_bundle', ''));
        if ($caBundle !== '' && is_file($caBundle)) {
            $client = $client->withOptions(['verify' => $caBundle]);
        }

        return $client;
    }
}
