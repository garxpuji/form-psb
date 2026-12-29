<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\MikrotikProvisionerService;
use Mockery;
use RouterOS\Interfaces\ClientInterface;
use RouterOS\Interfaces\QueryInterface;
use RuntimeException;

/**
 * In-memory RouterOS with just the queue and ARP behaviour that ARP locking depends on.
 */
class FakeRouter
{
    /** @var array<string, string> IP => queue name */
    public array $queues = [];

    /** @var array<string, array<string, string>> */
    public array $arp = [];

    public int $calls = 0;

    private int $nextId = 1;

    public function provisioner(): MikrotikProvisionerService
    {
        $provisioner = Mockery::mock(MikrotikProvisionerService::class)->makePartial();
        $provisioner->shouldReceive('createClient')->andReturn(Mockery::mock(ClientInterface::class));
        $provisioner->shouldReceive('queryAndRead')->andReturnUsing(
            fn (ClientInterface $client, QueryInterface $query): array => $this->handle($query)
        );

        return $provisioner;
    }

    public function addArp(string $ip, string $mac, bool $dynamic, string $interface = 'lan', bool $complete = true): void
    {
        $id = '*'.$this->nextId++;
        $this->arp[$id] = [
            '.id' => $id,
            'address' => $ip,
            'mac-address' => $mac,
            'interface' => $interface,
            'dynamic' => $dynamic ? 'true' : 'false',
            'complete' => $complete ? 'true' : 'false',
        ];
    }

    /**
     * @return list<string> Static MACs for the IP.
     */
    public function staticMacs(string $ip): array
    {
        return array_values(array_map(
            static fn (array $arp): string => $arp['mac-address'],
            array_filter($this->arp, static fn (array $arp): bool => $arp['address'] === $ip && $arp['dynamic'] === 'false')
        ));
    }

    /**
     * @return list<array<string, string>>|array{}
     */
    private function handle(QueryInterface $query): array
    {
        $this->calls++;
        $set = [];
        $where = [];
        foreach ($query->getAttributes() as $attribute) {
            [$key, $value] = explode('=', substr($attribute, 1), 2) + [1 => ''];
            if (str_starts_with($attribute, '?')) {
                $where[$key] = $value;
            } else {
                $set[$key] = $value;
            }
        }

        switch ($query->getEndpoint()) {
            case '/queue/simple/print':
                $ip = explode('/', $where['target'])[0];

                return isset($this->queues[$ip])
                    ? [['.id' => "*Q{$ip}", 'name' => $this->queues[$ip], 'target' => "{$ip}/32"]]
                    : [];
            case '/queue/simple/set':
                $this->queues[substr($set['.id'], 2)] = $set['name'];

                return [];
            case '/ip/arp/print':
                return array_values(array_filter($this->arp, static function (array $arp) use ($where): bool {
                    foreach ($where as $key => $value) {
                        if ($arp[$key] !== $value) {
                            return false;
                        }
                    }

                    return true;
                }));
            case '/ip/arp/remove':
                unset($this->arp[$set['.id']]);

                return [];
            case '/ip/arp/add':
                foreach ($this->arp as $arp) {
                    if ($arp['address'] === $set['address']) {
                        throw new RuntimeException('RouterOS API Error: failure: already have such address');
                    }
                }
                $this->addArp($set['address'], $set['mac-address'], false, $set['interface']);

                return [];
            case '/ip/firewall/address-list/print':
                return [];
            default:
                throw new RuntimeException("Perintah tidak dikenal: {$query->getEndpoint()}");
        }
    }
}
