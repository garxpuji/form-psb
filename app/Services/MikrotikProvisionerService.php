<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Odp;
use App\Models\PsbOrder;
use App\Models\Router;
use App\Models\RouterIpSlot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RouterOS\Client;
use RouterOS\Config;
use RouterOS\Interfaces\ClientInterface;
use RouterOS\Interfaces\QueryInterface;
use RouterOS\Query;
use RuntimeException;

class MikrotikProvisionerService
{
    /**
     * Values published in this public repository, so they must never reach a production router.
     */
    private const EXAMPLE_PPPOE_PASSWORDS = ['123456', 'GANTI_PASSWORD_PPPOE'];

    /**
     * A PPPoE number further than this above the last known one is treated as a typo on the router.
     */
    private const MAX_PPPOE_SEQ_JUMP = 1000;

    /**
     * @var array{router_id: int, queue_name: ?string}|null
     */
    private ?array $lastProvisionContext = null;

    public function __construct(
        private readonly ?PsbRoutingResolver $routingResolver = null,
    ) {}

    private function resolver(): PsbRoutingResolver
    {
        return $this->routingResolver ?? new PsbRoutingResolver;
    }

    public static function normalizeMacAddress(string $rawMac): string
    {
        $hexOnly = strtoupper((string) preg_replace('/[^0-9A-Fa-f]/', '', $rawMac));

        if (strlen($hexOnly) !== 12) {
            throw new InvalidArgumentException('MAC Address harus terdiri dari tepat 12 karakter heksadesimal.');
        }

        return implode(':', str_split($hexOnly, 2));
    }

    public static function normalizeSerialNumber(string $rawSn): string
    {
        $cleaned = strtoupper((string) preg_replace('/\s+/', '', trim($rawSn)));

        if (preg_match('/^[A-Z0-9][A-Z0-9\-_]{3,63}$/', $cleaned) !== 1) {
            throw new InvalidArgumentException('Serial Number (SN) ONT harus 4-64 karakter (huruf, angka, - atau _).');
        }

        return $cleaned;
    }

    public static function formatTechnicianName(string $userName, ?string $rekanTeknisi = null): string
    {
        $primary = trim($userName);
        $partner = trim((string) $rekanTeknisi);

        if ($partner === '') {
            return $primary;
        }

        return "{$primary}&{$partner}";
    }

    public static function formatDateComment(): string
    {
        return 'PSB '.now()->format('j-n-Y');
    }

    public function createClient(Router $router): ClientInterface
    {
        $timeout = (int) config('services.mikrotik.timeout', 10);
        $attempts = (int) config('services.mikrotik.attempts', 2);
        $port = (int) $router->api_port;
        $useSsl = $port === Config::PORT_SSL;

        $config = new Config([
            'host' => $router->ip_host,
            'port' => $port,
            'ssl' => $useSsl,
            'user' => $router->username,
            'pass' => (string) $router->password,
            'timeout' => $timeout,
            'socket_timeout' => $timeout,
            'attempts' => $attempts,
            'delay' => 1,
        ]);

        if (PHP_OS_FAMILY === 'Windows' && PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 4) {
            // A partial stream read can report a spurious timeout on PHP 8.4. The client still enforces socket_timeout.
            $config->set('throw_timeout_exception', false);
        }

        return new Client($config);
    }

    public function testConnection(Router $router): string
    {
        $client = $this->createClient($router);
        $query = (new Query('/system/resource/print'))->equal('.proplist', 'version');
        $version = $this->queryAndRead($client, $query)[0]['version'] ?? null;

        if (! is_string($version) || trim($version) === '') {
            throw new RuntimeException('RouterOS API tidak mengembalikan versi router.');
        }

        return $version;
    }

    /**
     * Provision the order and return router & queue metadata needed for CI3 billing sync.
     *
     * @return array{poe_ip: string, router_id: ?int, queue_name: ?string}
     */
    public function provisionOrderWithContext(PsbOrder $order): array
    {
        $this->lastProvisionContext = null;

        $poeIp = $this->provisionOrder($order);

        if ($this->lastProvisionContext !== null) {
            return [
                'poe_ip' => $poeIp,
                'router_id' => $this->lastProvisionContext['router_id'],
                'queue_name' => $this->lastProvisionContext['queue_name'],
            ];
        }

        // Fallback when provisionOrder() is mocked in tests or overridden by subclasses.
        $order->loadMissing(['odp', 'paket', 'sales.ipRouter']);

        if ($order->odp?->status_upgrade === 'upgrade') {
            $routerId = Router::where('is_pppoe_server', true)->value('id');

            return [
                'poe_ip' => $poeIp,
                'router_id' => $routerId !== null ? (int) $routerId : null,
                'queue_name' => null,
            ];
        }

        $slot = RouterIpSlot::where('psb_order_id', $order->id)->first();
        if ($slot !== null) {
            return [
                'poe_ip' => $poeIp,
                'router_id' => (int) $slot->router_id,
                'queue_name' => $slot->queue_name,
            ];
        }

        $routing = $this->resolveRoutingContext($order);

        return [
            'poe_ip' => $poeIp,
            'router_id' => (int) $routing['router']->id,
            'queue_name' => null,
        ];
    }

    public function provisionOrder(PsbOrder $order): string
    {
        $order->loadMissing(['odp', 'paket', 'sales.ipRouter']);

        if ($order->odp === null) {
            throw new RuntimeException('Data ODP tidak ditemukan untuk order PSB ini.');
        }

        if ($order->odp->status_upgrade === 'upgrade') {
            return $this->provisionPppoe($order);
        }

        return $this->provisionStaticIp($order);
    }

    protected function provisionPppoe(PsbOrder $order): string
    {
        $pppoeRouter = Router::where('is_pppoe_server', true)->first();

        if ($pppoeRouter === null) {
            throw new RuntimeException('Router PPPoE Server utama (is_pppoe_server = true) belum dikonfigurasi.');
        }

        $defaultPassword = $this->pppoeDefaultPassword();
        $client = $this->createClient($pppoeRouter);

        // Serialize per-ODP PPPoE allocation via cache lock instead of holding an InnoDB row lock across network I/O.
        $lock = Cache::lock("mikrotik-pppoe-odp-{$order->odp_id}", 20);
        $lock->block(5);

        try {
            $odp = Odp::find($order->odp_id);

            if ($odp === null) {
                throw new RuntimeException('ODP tidak ditemukan saat mengalokasikan sequence PPPoE.');
            }

            $secretsQuery = (new Query('/ppp/secret/print'))
                ->equal('.proplist', 'name');
            $secrets = $this->queryAndRead($client, $secretsQuery);

            $prefix = "{$odp->kode_odp}_01_";
            // ODPs with the same code share one number range, so the highest last_seq among them is the reference.
            $knownSeq = (int) Odp::where('kode_odp', $odp->kode_odp)->max('last_seq');
            $mikrotikMaxSeq = 0;

            foreach ($secrets as $secret) {
                if (! is_array($secret) || ! isset($secret['name'])) {
                    continue;
                }

                $secretName = (string) $secret['name'];
                if (! str_starts_with($secretName, $prefix)) {
                    continue;
                }

                $segments = explode('_', $secretName);
                if (isset($segments[3]) && is_numeric($segments[3])) {
                    $seqVal = (int) $segments[3];

                    // Without a last_seq there is nothing to compare with, so every number counts.
                    if ($knownSeq > 0 && $seqVal > $knownSeq + self::MAX_PPPOE_SEQ_JUMP) {
                        Log::warning('Nomor PPPoE di MikroTik diabaikan karena lompat terlalu jauh dari last seq.', [
                            'odp' => $odp->nama_odp,
                            'last_seq' => $knownSeq,
                            'nomor_diabaikan' => $seqVal,
                        ]);

                        continue;
                    }

                    if ($seqVal > $mikrotikMaxSeq) {
                        $mikrotikMaxSeq = $seqVal;
                    }
                }
            }

            $nextSeq = max($mikrotikMaxSeq, $knownSeq) + 1;
            $paddedSeq = str_pad((string) $nextSeq, 5, '0', STR_PAD_LEFT);

            $cleanCustomerName = $this->cleanCustomerNameForPppoe($order->nama_pelanggan);
            $kodeSalesPppoe = $this->resolver()->defaultPppoeSalesCode($order->sales);

            $pppoeUsername = "{$odp->kode_odp}_01_{$kodeSalesPppoe}_{$paddedSeq}_{$cleanCustomerName}";
            $comment = self::formatDateComment()." | ODP:{$order->displayOdpName()} P:{$order->port}";

            $addQuery = (new Query('/ppp/secret/add'))
                ->equal('name', $pppoeUsername)
                ->equal('password', $defaultPassword)
                ->equal('service', 'pppoe')
                ->equal('profile', $order->paket->pppoe_profile)
                ->equal('comment', $comment);

            $this->queryAndRead($client, $addQuery);

            DB::transaction(function () use ($odp, $nextSeq): void {
                $lockedOdp = Odp::where('id', $odp->id)
                    ->lockForUpdate()
                    ->first();

                if ($lockedOdp !== null) {
                    $lockedOdp->update([
                        'last_seq' => max((int) $lockedOdp->last_seq, $nextSeq),
                    ]);
                }
            });

            $this->lastProvisionContext = [
                'router_id' => (int) $pppoeRouter->id,
                'queue_name' => null,
            ];

            return $pppoeUsername;
        } finally {
            $lock->release();
        }
    }

    private function pppoeDefaultPassword(): string
    {
        $password = (string) config('services.mikrotik.pppoe_default_password');

        if (! app()->isProduction()) {
            return $password;
        }

        if (trim($password) === '') {
            throw new RuntimeException('PPPOE_DEFAULT_PASSWORD belum diisi di .env. Isi lalu jalankan php artisan config:cache.');
        }

        if (in_array(strtoupper(trim($password)), self::EXAMPLE_PPPOE_PASSWORDS, true)) {
            throw new RuntimeException('PPPOE_DEFAULT_PASSWORD masih memakai nilai contoh. Ganti di .env lalu jalankan php artisan config:cache.');
        }

        return $password;
    }

    /**
     * Resolve target router and simple queue prefix dynamically based on order sales, package speed, and ODP.
     *
     * @return array{router: Router, queue_prefix: string}
     */
    public function resolveRoutingContext(PsbOrder $order): array
    {
        return $this->resolver()->resolveStaticIpContext($order);
    }

    protected function provisionStaticIp(PsbOrder $order): string
    {
        $routing = $this->resolveRoutingContext($order);
        $router = $routing['router'];
        $salesPrefix = $routing['queue_prefix'];

        if (empty($router->lan_interface)) {
            throw new RuntimeException("Interface LAN (lan_interface) belum diatur pada router {$router->nama_router}.");
        }

        $formattedMac = self::normalizeMacAddress($order->mac_address);
        $client = $this->createClient($router);

        while (true) {
            // Claim candidate slot inside a sub-millisecond DB transaction so no row locks stay open over network I/O.
            $slot = DB::transaction(function () use ($router): ?RouterIpSlot {
                $candidate = RouterIpSlot::where('router_id', $router->id)
                    ->where('status', 'available')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->first();

                if ($candidate === null) {
                    return null;
                }

                $candidate->update(['status' => 'used']);

                return $candidate;
            });

            if ($slot === null) {
                throw new RuntimeException("Slot Simple Queue kosong habis pada router {$router->nama_router}");
            }

            $ip = $slot->ip_address;
            $queueSetSucceeded = false;

            try {
                $queueQuery = (new Query('/queue/simple/print'))
                    ->equal('.proplist', '.id,name,target')
                    ->where('target', "{$ip}/32");
                $queues = $this->queryAndRead($client, $queueQuery);

                $liveQueue = null;
                foreach ($queues as $q) {
                    if (is_array($q) && isset($q['.id'], $q['name'])) {
                        $liveQueue = $q;
                        break;
                    }
                }

                $queueValid = $liveQueue !== null
                    && preg_match('/^CLIENT-\d+$/i', (string) $liveQueue['name']) === 1;

                $arpQuery = (new Query('/ip/arp/print'))
                    ->equal('.proplist', '.id,address,dynamic')
                    ->where('address', $ip);
                $arpEntries = $this->queryAndRead($client, $arpQuery);

                $hasStaticArp = false;
                $dynamicArpIds = [];

                foreach ($arpEntries as $arp) {
                    if (! is_array($arp)) {
                        continue;
                    }

                    $isDynamic = strtolower((string) ($arp['dynamic'] ?? 'false')) === 'true';
                    if (! $isDynamic) {
                        $hasStaticArp = true;
                    } elseif (isset($arp['.id'])) {
                        $dynamicArpIds[] = (string) $arp['.id'];
                    }
                }

                $expiredQuery = (new Query('/ip/firewall/address-list/print'))
                    ->equal('.proplist', 'disabled')
                    ->where('list', 'EXPIRED')
                    ->where('address', $ip);
                $expiredEntries = $this->queryAndRead($client, $expiredQuery);

                $isIsolated = false;
                foreach ($expiredEntries as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }

                    $isDisabled = strtolower((string) ($entry['disabled'] ?? 'false')) === 'true';
                    if (! $isDisabled) {
                        $isIsolated = true;
                        break;
                    }
                }

                // Skip slots that were manually assigned in Winbox or isolated since the last background sync.
                if (! $queueValid || $hasStaticArp || $isIsolated) {
                    $slot->update([
                        'status' => 'used',
                        'queue_name' => $liveQueue['name'] ?? $slot->queue_name,
                    ]);

                    continue;
                }

                $octets = explode('.', $ip);
                if (count($octets) !== 4) {
                    throw new RuntimeException("Format IP address tidak valid pada slot: {$ip}");
                }
                $octet34 = $octets[2].$octets[3];

                $cleanName = $this->cleanCustomerNameForQueue($order->nama_pelanggan);
                $queueName = "{$salesPrefix}-{$octet34}-{$cleanName}";

                $queueId = (string) $liveQueue['.id'];
                $setQueueQuery = (new Query('/queue/simple/set'))
                    ->equal('.id', $queueId)
                    ->equal('name', $queueName)
                    ->equal('max-limit', $order->paket->queue_max_limit)
                    ->equal('comment', self::formatDateComment())
                    ->equal('disabled', 'no');

                $this->queryAndRead($client, $setQueueQuery);
                $queueSetSucceeded = true;

                // Remove dynamic ARP entries first so RouterOS does not reject the static ARP as a duplicate.
                foreach ($dynamicArpIds as $dynamicArpId) {
                    $removeArpQuery = (new Query('/ip/arp/remove'))
                        ->equal('.id', $dynamicArpId);
                    $this->queryAndRead($client, $removeArpQuery);
                }

                $addArpQuery = (new Query('/ip/arp/add'))
                    ->equal('address', $ip)
                    ->equal('mac-address', $formattedMac)
                    ->equal('interface', (string) $router->lan_interface)
                    ->equal('comment', $queueName);

                $this->queryAndRead($client, $addArpQuery);

                $slot->update([
                    'queue_mk_id' => $queueId,
                    'queue_name' => $queueName,
                    'status' => 'used',
                    'psb_order_id' => $order->id,
                ]);

                $this->lastProvisionContext = [
                    'router_id' => (int) $router->id,
                    'queue_name' => $queueName,
                ];

                return $ip;
            } catch (\Throwable $e) {
                // If RouterOS failed before queue configuration changed, release the reserved slot back to available.
                if (! $queueSetSucceeded) {
                    $slot->update(['status' => 'available']);
                }

                throw $e;
            }
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    public function queryAndRead(ClientInterface $client, QueryInterface $query): array
    {
        $response = $client->query($query)->read();

        if (! is_array($response)) {
            throw new RuntimeException('Respons tidak valid dari RouterOS API.');
        }

        if (isset($response['after']['message']) && is_string($response['after']['message'])) {
            throw new RuntimeException('RouterOS API Error: '.$response['after']['message']);
        }

        return $response;
    }

    /**
     * Point the order's static ARP entry at another ONT.
     *
     * Ownership of the IP is proven by the live queue name. The MAC cannot prove it: NOC often re-creates the
     * entry in Winbox with the WAN MAC, which differs from the sticker MAC stored in the order.
     *
     * @return string|null The MAC the router used before, or null when it already uses the new MAC.
     */
    public function replaceStaticArpMac(PsbOrder $order, string $newMac): ?string
    {
        $router = $order->provisionedRouter;
        $ip = trim((string) $order->hasil_poe_ip);
        $queueName = trim((string) $order->queue_name);

        if ($router === null || $queueName === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw new RuntimeException('Router, IP, atau nama queue order ini tidak tercatat, jadi ARP tidak bisa diubah otomatis.');
        }

        $client = $this->createClient($router);

        $queues = $this->queryAndRead($client, (new Query('/queue/simple/print'))
            ->equal('.proplist', 'name,target')
            ->where('target', "{$ip}/32"));
        $liveQueueNames = array_map(
            static fn (mixed $queue): string => is_array($queue) ? trim((string) ($queue['name'] ?? '')) : '',
            array_values($queues)
        );

        if ($liveQueueNames !== [$queueName]) {
            $found = $liveQueueNames === [] ? 'tidak ada' : implode(', ', $liveQueueNames);

            throw new RuntimeException("Queue {$ip} di {$router->nama_router} adalah {$found}, bukan {$queueName}. IP ini mungkin sudah dipakai pelanggan lain. Cek di Winbox.");
        }

        $arpEntries = $this->queryAndRead($client, (new Query('/ip/arp/print'))
            ->equal('.proplist', '.id,address,mac-address,dynamic')
            ->where('address', $ip));
        $staticEntries = array_values(array_filter(
            $arpEntries,
            static fn (mixed $arp): bool => is_array($arp)
                && isset($arp['.id'], $arp['mac-address'])
                && strtolower((string) ($arp['dynamic'] ?? 'false')) !== 'true'
        ));

        if (count($staticEntries) !== 1) {
            throw new RuntimeException('Ditemukan '.count($staticEntries)." ARP static untuk {$ip} di {$router->nama_router}, seharusnya 1. Cek di Winbox.");
        }

        $previousMac = strtoupper(trim((string) $staticEntries[0]['mac-address']));
        if ($previousMac === strtoupper($newMac)) {
            return null;
        }

        $this->queryAndRead($client, (new Query('/ip/arp/set'))
            ->equal('.id', (string) $staticEntries[0]['.id'])
            ->equal('mac-address', $newMac));

        return $previousMac;
    }

    public function cleanCustomerNameForPppoe(string $rawName): string
    {
        $alnumSpaces = (string) preg_replace('/[^A-Za-z0-9 ]/', '', str_replace('.', ' ', $rawName));
        $normalized = (string) preg_replace('/\s+/', '_', trim($alnumSpaces));

        return $normalized !== '' ? strtoupper($normalized) : 'PELANGGAN';
    }

    public function cleanCustomerNameForQueue(string $rawName): string
    {
        // Dots stay and always end a word, so "MOH.AHMAD" becomes "MOH. AHMAD".
        $allowedChars = (string) preg_replace('/[^A-Za-z0-9. ]/', '', $rawName);
        $spacedDots = (string) preg_replace('/\s*\.[\s.]*/', '. ', $allowedChars);
        $normalized = trim((string) preg_replace('/\s+/', ' ', $spacedDots), ' .');

        return $normalized !== '' ? strtoupper($normalized) : 'PELANGGAN';
    }
}
