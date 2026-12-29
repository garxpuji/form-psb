<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PsbOrder;
use Illuminate\Support\Str;
use RouterOS\Interfaces\ClientInterface;
use RouterOS\Query;
use RuntimeException;

/**
 * Locks a Static IP customer's ARP entry to the WAN MAC the router really sees.
 *
 * The sticker MAC typed in the PSB form can differ from the WAN MAC, so locking to it would keep the
 * customer offline.
 */
class ArpLockService
{
    /** After an ONT swap the old ONT may stay online for a while and must not be locked again. */
    public const IGNORE_OLD_MAC_HOURS = 24;

    public function __construct(
        private readonly MikrotikProvisionerService $mikrotik,
    ) {}

    /**
     * Read the router once and move the order to locked, conflict, or (still) waiting.
     */
    public function sync(PsbOrder $order, ClientInterface $client): string
    {
        $ownershipError = $this->ownershipError($order, $client);
        if ($ownershipError !== null) {
            return $this->markConflict($order, $ownershipError);
        }

        $ip = (string) $order->hasil_poe_ip;
        $entries = $this->arpEntries($client, 'address', $ip);

        // An entry made static by NOC in Winbox is adopted as it is.
        $staticMacs = $this->macs(array_filter($entries, self::isStatic(...)));
        if (count($staticMacs) > 1) {
            return $this->markConflict($order, "Ada lebih dari satu ARP static untuk {$ip}.");
        }
        if ($staticMacs !== []) {
            return $this->markLocked($order, $staticMacs[0]);
        }

        $interface = (string) $order->provisionedRouter?->lan_interface;
        $live = array_values(array_filter($entries, fn (array $arp): bool => self::isLive($arp)
            && ($arp['interface'] ?? '') === $interface
            && ! $this->isIgnored($order, self::mac($arp))));

        if ($live === []) {
            $order->update(['arp_status' => PsbOrder::ARP_STATUS_WAITING, 'arp_message' => null]);

            return PsbOrder::ARP_STATUS_WAITING;
        }

        $mac = self::mac($live[0]);
        foreach ($this->arpEntries($client, 'mac-address', $mac) as $other) {
            if (self::isStatic($other) && ($other['address'] ?? '') !== $ip) {
                return $this->markConflict($order, "MAC {$mac} sudah terkunci di IP {$other['address']}.");
            }
        }

        // RouterOS rejects a static entry while the dynamic one for the same IP exists.
        $this->mikrotik->queryAndRead($client, (new Query('/ip/arp/remove'))->equal('.id', (string) $live[0]['.id']));
        $this->addStatic($order, $client, $mac);

        return $this->markLocked($order, $mac);
    }

    /**
     * Remove the static entry so the router can learn the MAC of a new ONT.
     *
     * @return string|null The MAC that was locked, or null when the IP had no static entry.
     */
    public function release(PsbOrder $order): ?string
    {
        $client = $this->client($order);

        $ownershipError = $this->ownershipError($order, $client);
        if ($ownershipError !== null) {
            throw new RuntimeException($ownershipError);
        }

        $static = array_values(array_filter(
            $this->arpEntries($client, 'address', (string) $order->hasil_poe_ip),
            self::isStatic(...)
        ));

        if ($static === []) {
            return null;
        }

        if (count($static) > 1 || self::mac($static[0]) === '') {
            throw new RuntimeException("ARP static {$order->hasil_poe_ip} tidak wajar. Cek di Winbox.");
        }

        $this->mikrotik->queryAndRead($client, (new Query('/ip/arp/remove'))->equal('.id', (string) $static[0]['.id']));

        return self::mac($static[0]);
    }

    /**
     * Put back an entry removed by release().
     */
    public function restore(PsbOrder $order, string $mac): void
    {
        $client = $this->client($order);

        foreach ($this->arpEntries($client, 'address', (string) $order->hasil_poe_ip) as $arp) {
            if (! self::isStatic($arp) && isset($arp['.id'])) {
                $this->mikrotik->queryAndRead($client, (new Query('/ip/arp/remove'))->equal('.id', (string) $arp['.id']));
            }
        }

        $this->addStatic($order, $client, $mac);
    }

    /**
     * True when a device is really answering on the IP, not just a failed or incomplete lookup.
     *
     * @param  array<string, mixed>  $arp
     */
    public static function isLive(array $arp): bool
    {
        return ! self::isStatic($arp)
            && isset($arp['.id'])
            && strtolower((string) ($arp['complete'] ?? 'false')) === 'true'
            && ! in_array(self::mac($arp), ['', '00:00:00:00:00:00'], true);
    }

    private function client(PsbOrder $order): ClientInterface
    {
        if ($order->provisionedRouter === null) {
            throw new RuntimeException('Router order ini tidak tercatat, jadi ARP tidak bisa diubah otomatis.');
        }

        return $this->mikrotik->createClient($order->provisionedRouter);
    }

    /**
     * The live queue name proves that the IP still belongs to this order. The MAC cannot prove it.
     */
    private function ownershipError(PsbOrder $order, ClientInterface $client): ?string
    {
        $ip = trim((string) $order->hasil_poe_ip);
        $queueName = trim((string) $order->queue_name);

        if ($queueName === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return 'IP atau nama queue order ini tidak tercatat.';
        }

        $queues = $this->mikrotik->queryAndRead($client, (new Query('/queue/simple/print'))
            ->equal('.proplist', 'name,target')
            ->where('target', "{$ip}/32"));
        $names = array_map(
            static fn (mixed $queue): string => is_array($queue) ? trim((string) ($queue['name'] ?? '')) : '',
            array_values($queues)
        );

        if ($names === [$queueName]) {
            return null;
        }

        $found = $names === [] ? 'tidak ada' : implode(', ', $names);

        return "Queue {$ip} di router adalah {$found}, bukan {$queueName}. IP ini mungkin sudah dipakai pelanggan lain.";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function arpEntries(ClientInterface $client, string $field, string $value): array
    {
        $entries = $this->mikrotik->queryAndRead($client, (new Query('/ip/arp/print'))
            ->equal('.proplist', '.id,address,mac-address,dynamic,complete,interface')
            ->where($field, $value));

        return array_values(array_filter($entries, is_array(...)));
    }

    private function addStatic(PsbOrder $order, ClientInterface $client, string $mac): void
    {
        $interface = trim((string) $order->provisionedRouter?->lan_interface);
        if ($interface === '') {
            throw new RuntimeException('Interface LAN router belum diatur.');
        }

        $this->mikrotik->queryAndRead($client, (new Query('/ip/arp/add'))
            ->equal('address', (string) $order->hasil_poe_ip)
            ->equal('mac-address', $mac)
            ->equal('interface', $interface)
            ->equal('comment', (string) $order->queue_name));
    }

    private function isIgnored(PsbOrder $order, string $mac): bool
    {
        return $order->arp_ignored_mac !== null
            && strcasecmp($order->arp_ignored_mac, $mac) === 0
            && ($order->arp_ignored_until?->isFuture() ?? false);
    }

    private function markLocked(PsbOrder $order, string $mac): string
    {
        $order->update([
            'wan_mac' => $mac,
            'arp_status' => PsbOrder::ARP_STATUS_LOCKED,
            'arp_message' => null,
            'arp_locked_at' => now(),
            'arp_ignored_mac' => null,
            'arp_ignored_until' => null,
        ]);

        return PsbOrder::ARP_STATUS_LOCKED;
    }

    private function markConflict(PsbOrder $order, string $message): string
    {
        $order->update([
            'arp_status' => PsbOrder::ARP_STATUS_CONFLICT,
            'arp_message' => Str::limit($message, 250),
        ]);

        return PsbOrder::ARP_STATUS_CONFLICT;
    }

    /**
     * @param  array<string, mixed>  $arp
     */
    private static function isStatic(array $arp): bool
    {
        return strtolower((string) ($arp['dynamic'] ?? 'false')) !== 'true';
    }

    /**
     * @param  array<string, mixed>  $arp
     */
    private static function mac(array $arp): string
    {
        return strtoupper(trim((string) ($arp['mac-address'] ?? '')));
    }

    /**
     * @param  array<array<string, mixed>>  $entries
     * @return list<string>
     */
    private function macs(array $entries): array
    {
        return array_values(array_filter(array_map(self::mac(...), $entries)));
    }
}
